<?php
/**
 * OBJETIVO: Toggle de favorito/like num produto (AJAX).
 * Retorna JSON { ok, liked, count }.
 */
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/app.php';

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'err' => 'auth']);
    exit;
}

$me  = current_user_id();
$pid = (int)($_POST['produto'] ?? 0);

if (!$db || $pid <= 0) {
    echo json_encode(['ok' => false, 'err' => 'pedido inválido']);
    exit;
}

try {
    $chk = $db->prepare('SELECT 1 FROM favoritos WHERE id_utilizador=? AND id_produto=? LIMIT 1');
    $chk->bind_param('ii', $me, $pid);
    $chk->execute();
    $exists = (bool) $chk->get_result()->fetch_assoc();

    if ($exists) {
        $del = $db->prepare('DELETE FROM favoritos WHERE id_utilizador=? AND id_produto=?');
        $del->bind_param('ii', $me, $pid);
        $del->execute();
        $liked = false;
    } else {
        $ins = $db->prepare('INSERT IGNORE INTO favoritos (id_utilizador, id_produto) VALUES (?,?)');
        $ins->bind_param('ii', $me, $pid);
        $ins->execute();
        $liked = true;
    }

    // Conta total de likes deste produto
    $cnt = $db->prepare('SELECT COUNT(*) AS c FROM favoritos WHERE id_produto=?');
    $cnt->bind_param('i', $pid);
    $cnt->execute();
    $count = (int) ($cnt->get_result()->fetch_assoc()['c'] ?? 0);

    echo json_encode(['ok' => true, 'liked' => $liked, 'count' => $count]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'err' => 'erro de servidor']);
}
