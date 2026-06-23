<?php
/**
 * OBJETIVO: Toggle seguir/deixar de seguir um utilizador (AJAX).
 * Retorna JSON { ok, seguindo, total_seguidores }.
 */
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/app.php';

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'err' => 'auth']);
    exit;
}

$me     = current_user_id();
$target = (int)($_POST['utilizador'] ?? 0);

if (!$db || $target <= 0 || $target === $me) {
    echo json_encode(['ok' => false, 'err' => 'pedido inválido']);
    exit;
}

try {
    $chk = $db->prepare('SELECT 1 FROM seguidores WHERE id_seguidor=? AND id_seguido=? LIMIT 1');
    $chk->bind_param('ii', $me, $target);
    $chk->execute();
    $exists = (bool) $chk->get_result()->fetch_assoc();

    if ($exists) {
        $del = $db->prepare('DELETE FROM seguidores WHERE id_seguidor=? AND id_seguido=?');
        $del->bind_param('ii', $me, $target);
        $del->execute();
        $seguindo = false;
    } else {
        $ins = $db->prepare('INSERT IGNORE INTO seguidores (id_seguidor, id_seguido) VALUES (?,?)');
        $ins->bind_param('ii', $me, $target);
        $ins->execute();
        $seguindo = true;
    }

    $cnt = $db->prepare('SELECT COUNT(*) AS c FROM seguidores WHERE id_seguido=?');
    $cnt->bind_param('i', $target);
    $cnt->execute();
    $total = (int) ($cnt->get_result()->fetch_assoc()['c'] ?? 0);

    echo json_encode(['ok' => true, 'seguindo' => $seguindo, 'total_seguidores' => $total]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'err' => 'erro de servidor']);
}
