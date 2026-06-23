<?php
/**
 * OBJETIVO: Submeter avaliação a um vendedor.
 * REGRA: Só permite avaliar se o avaliador já comprou ao vendedor
 *        (proposta com estado='pago' OU encomenda concluída).
 */
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/app.php';

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'err' => 'auth']);
    exit;
}

$me        = current_user_id();
$vendedor  = (int)($_POST['vendedor'] ?? 0);
$nota      = (int)($_POST['nota'] ?? 0);
$comentario = trim((string)($_POST['comentario'] ?? ''));
$produto   = (int)($_POST['produto'] ?? 0);

if (!$db || $vendedor <= 0 || $vendedor === $me) {
    echo json_encode(['ok' => false, 'err' => 'Vendedor inválido.']);
    exit;
}
if ($nota < 1 || $nota > 5) {
    echo json_encode(['ok' => false, 'err' => 'A nota tem de ser entre 1 e 5.']);
    exit;
}
if (mb_strlen($comentario) > 500) {
    $comentario = mb_substr($comentario, 0, 500);
}

try {
    // ── Gate: tem de ter comprado ao vendedor ─────────────────
    $comprou = false;

    // Via propostas pagas
    $q1 = $db->prepare(
        "SELECT COUNT(*) AS c FROM propostas
          WHERE id_comprador=? AND id_vendedor=? AND estado='pago'"
    );
    $q1->bind_param('ii', $me, $vendedor);
    $q1->execute();
    if ((int)($q1->get_result()->fetch_assoc()['c'] ?? 0) > 0) {
        $comprou = true;
    }

    // Via encomendas concluídas (se a tabela existir)
    if (!$comprou && $db->query("SHOW TABLES LIKE 'encomendas'")->num_rows > 0) {
        try {
            $q2 = $db->prepare(
                "SELECT COUNT(*) AS c
                   FROM encomenda_itens ei
                   JOIN encomendas e ON e.id_encomenda = ei.id_encomenda
                   JOIN produtos p ON p.id_produto = ei.id_produto
                  WHERE e.id_comprador=? AND p.id_vendedor=? AND e.estado='concluida'"
            );
            $q2->bind_param('ii', $me, $vendedor);
            $q2->execute();
            if ((int)($q2->get_result()->fetch_assoc()['c'] ?? 0) > 0) {
                $comprou = true;
            }
        } catch (Throwable) {}
    }

    if (!$comprou) {
        echo json_encode([
            'ok'  => false,
            'err' => 'Só podes avaliar um vendedor após uma compra concluída.'
        ]);
        exit;
    }

    // ── Não permitir avaliar duas vezes o mesmo vendedor ──────
    $avaliadorCol = db_column_exists($db, 'avaliacoes', 'id_avaliador') ? 'id_avaliador' : 'id_comprador';
    $avaliadoCol = db_column_exists($db, 'avaliacoes', 'id_avaliado') ? 'id_avaliado' : 'id_vendedor';
    $notaCol = db_column_exists($db, 'avaliacoes', 'estrelas') ? 'estrelas' : 'nota';
    $produtoCol = db_column_exists($db, 'avaliacoes', 'id_produto') ? 'id_produto' : null;

    $dupe = $db->prepare(
        "SELECT id_avaliacao FROM avaliacoes
          WHERE `$avaliadorCol`=? AND `$avaliadoCol`=?
          LIMIT 1"
    );
    $dupe->bind_param('ii', $me, $vendedor);
    $dupe->execute();
    $existing = $dupe->get_result()->fetch_assoc();

    if ($existing) {
        // Atualiza em vez de criar nova
        $upd = $db->prepare(
            "UPDATE avaliacoes SET `$notaCol`=?, comentario=?, criado_em=CURRENT_TIMESTAMP
              WHERE id_avaliacao=?"
        );
        $rid = (int)$existing['id_avaliacao'];
        $upd->bind_param('isi', $nota, $comentario, $rid);
        $upd->execute();
        gamification_sync_user($db, $vendedor);
        echo json_encode(['ok' => true, 'atualizada' => true]);
        exit;
    }

    $prodId = $produto > 0 ? $produto : null;
    $cols = [$avaliadorCol, $avaliadoCol, $notaCol, 'comentario'];
    $vals = ['?', '?', '?', '?'];
    $types = 'iiis';
    $params = [$me, $vendedor, $nota, $comentario];
    if ($produtoCol !== null) {
        array_splice($cols, 2, 0, [$produtoCol]);
        array_splice($vals, 2, 0, ['?']);
        $types = 'iiiis';
        $params = [$me, $vendedor, $prodId, $nota, $comentario];
    }
    $ins = $db->prepare(
        'INSERT INTO avaliacoes (`' . implode('`, `', $cols) . '`)
         VALUES (' . implode(',', $vals) . ')'
    );
    $ins->bind_param($types, ...$params);
    $ins->execute();
    gamification_sync_user($db, $vendedor);

    echo json_encode(['ok' => true, 'criada' => true]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'err' => 'Erro de servidor.']);
}
