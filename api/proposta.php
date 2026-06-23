<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/app.php';

if (!is_logged_in()) { echo json_encode(['ok' => false, 'err' => 'auth']); exit; }

$me     = current_user_id();
$acao   = $_POST['acao']      ?? '';
$convId = (int)($_POST['conversa'] ?? 0);

if (!$db || $convId <= 0 || !can_access_conversation($db, $convId, $me)) {
    echo json_encode(['ok' => false, 'err' => 'acesso negado']); exit;
}

// Dados da conversa. O produto pode mudar dentro da mesma conversa entre dois users,
// por isso a proposta deve usar o produto enviado pelo chat, não só o contexto antigo.
$cv = $db->prepare(
    'SELECT c.*
     FROM conversas c
     WHERE c.id_conversa = ? LIMIT 1'
);
$cv->bind_param('i', $convId);
$cv->execute();
$conv = $cv->get_result()->fetch_assoc();
if (!$conv) { echo json_encode(['ok' => false, 'err' => 'conversa não encontrada']); exit; }

$expire = $db->prepare(
    "UPDATE propostas
        SET estado='expirada'
      WHERE id_conversa=?
        AND estado='aceite'
        AND prazo_pagamento IS NOT NULL
        AND prazo_pagamento < NOW()"
);
$expire->bind_param('i', $convId);
$expire->execute();

// ── CRIAR PROPOSTA ────────────────────────────────────────────────
if ($acao === 'criar') {
    $minorBlock = user_action_block_reason($db, $me, 'proposta');
    if ($minorBlock !== null) { echo json_encode(['ok'=>false,'err'=>$minorBlock]); exit; }

    $preco = (float)str_replace(',', '.', $_POST['preco'] ?? '0');
    $idProd = (int)($_POST['produto'] ?? $conv['id_produto'] ?? 0);

    if ($preco <= 0)          { echo json_encode(['ok'=>false,'err'=>'Preço inválido.']); exit; }
    if ($idProd <= 0)         { echo json_encode(['ok'=>false,'err'=>'Sem produto ligado à conversa.']); exit; }

    $prodSt = $db->prepare(
        'SELECT id_produto, id_vendedor, preco, moeda, titulo, estado_anuncio
           FROM produtos
          WHERE id_produto=? LIMIT 1'
    );
    $prodSt->bind_param('i', $idProd);
    $prodSt->execute();
    $produto = $prodSt->get_result()->fetch_assoc();

    if (!$produto) { echo json_encode(['ok'=>false,'err'=>'Produto não encontrado.']); exit; }
    if (($produto['estado_anuncio'] ?? '') !== 'ativo') {
        echo json_encode(['ok'=>false,'err'=>'Este produto já não está disponível.']); exit;
    }

    $idVendedor = (int)$produto['id_vendedor'];
    if ($me === $idVendedor)  { echo json_encode(['ok'=>false,'err'=>'O vendedor não pode propor compra do próprio produto.']); exit; }
    if ($idVendedor !== (int)$conv['id_utilizador1'] && $idVendedor !== (int)$conv['id_utilizador2']) {
        echo json_encode(['ok'=>false,'err'=>'Este produto não pertence a esta conversa.']); exit;
    }

    $produtoImagem = null;
    try {
        $imgSt = $db->prepare('SELECT url_imagem FROM produto_imagens WHERE id_produto=? ORDER BY ordem ASC, id_imagem ASC LIMIT 1');
        $imgSt->bind_param('i', $idProd);
        $imgSt->execute();
        $produtoImagem = $imgSt->get_result()->fetch_assoc()['url_imagem'] ?? null;
    } catch (Throwable) {}

    if ((int)($conv['id_produto'] ?? 0) !== $idProd) {
        $ctx = $db->prepare("UPDATE conversas SET tipo='produto', id_produto=? WHERE id_conversa=?");
        $ctx->bind_param('ii', $idProd, $convId);
        $ctx->execute();
    }

    // Cancelar apenas propostas pendentes anteriores deste mesmo produto.
    $cancel = $db->prepare("UPDATE propostas SET estado='cancelada' WHERE id_conversa=? AND id_produto=? AND estado='pendente'");
    $cancel->bind_param('ii', $convId, $idProd);
    $cancel->execute();

    // Inserir proposta
    $ins = $db->prepare('INSERT INTO propostas (id_conversa,id_comprador,id_vendedor,id_produto,preco_proposto) VALUES (?,?,?,?,?)');
    $ins->bind_param('iiiid', $convId, $me, $idVendedor, $idProd, $preco);
    $ins->execute();
    $idProposta = (int)$ins->insert_id;

    // Mensagem de sistema
    $json = json_encode([
        'kind'           => 'proposta',
        'id_proposta'    => $idProposta,
        'id_produto'     => $idProd,
        'id_vendedor'    => $idVendedor,
        'preco'          => $preco,
        'estado'         => 'pendente',
        'produto_titulo' => $produto['titulo'],
        'produto_preco'  => (float)$produto['preco'],
        'produto_moeda'  => $produto['moeda'] ?? 'EUR',
        'produto_imagem' => $produtoImagem,
    ], JSON_UNESCAPED_UNICODE);
    $tipo = 'sistema';
    $si = $db->prepare('INSERT INTO mensagens (id_conversa,id_remetente,tipo,mensagem) VALUES (?,?,?,?)');
    $si->bind_param('iiss', $convId, $me, $tipo, $json);
    $si->execute();

    $updC1 = $db->prepare('UPDATE conversas SET ultima_mensagem_em=NOW() WHERE id_conversa=?');
    $updC1->bind_param('i', $convId);
    $updC1->execute();
    create_notification($db, $idVendedor, 'mensagem', 'Nova proposta de compra para ' . $produto['titulo'], $convId, $idProd);
    echo json_encode(['ok' => true]);

// ── ACEITAR / RECUSAR ─────────────────────────────────────────────
} elseif ($acao === 'aceitar' || $acao === 'recusar') {
    if ($acao === 'aceitar') {
        $minorBlock = user_action_block_reason($db, $me, 'proposta');
        if ($minorBlock !== null) { echo json_encode(['ok'=>false,'err'=>$minorBlock]); exit; }
    }

    $idProposta = (int)($_POST['id_proposta'] ?? 0);
    if ($idProposta <= 0) { echo json_encode(['ok'=>false,'err'=>'proposta inválida']); exit; }

    $pq = $db->prepare('SELECT * FROM propostas WHERE id_proposta=? AND id_conversa=? LIMIT 1');
    $pq->bind_param('ii', $idProposta, $convId);
    $pq->execute();
    $prop = $pq->get_result()->fetch_assoc();

    if (!$prop)                               { echo json_encode(['ok'=>false,'err'=>'Proposta não encontrada.']); exit; }
    if ($prop['estado'] !== 'pendente')       { echo json_encode(['ok'=>false,'err'=>'Proposta já foi respondida.']); exit; }
    if ((int)$prop['id_vendedor'] !== $me)    { echo json_encode(['ok'=>false,'err'=>'Só o vendedor pode responder.']); exit; }

    $novoEstado = $acao === 'aceitar' ? 'aceite' : 'recusada';

    if ($acao === 'aceitar') {
        if (!empty($prop['id_produto'])) {
            $ps = $db->prepare('SELECT estado_anuncio FROM produtos WHERE id_produto=? LIMIT 1');
            $pid = (int)$prop['id_produto'];
            $ps->bind_param('i', $pid);
            $ps->execute();
            $estadoProduto = $ps->get_result()->fetch_assoc()['estado_anuncio'] ?? '';
            if ($estadoProduto !== 'ativo') {
                echo json_encode(['ok'=>false,'err'=>'Este produto já não está disponível.']); exit;
            }
        }

        // Define prazo de pagamento = agora + 48h
        $prazo = (new DateTime('+48 hours'))->format('Y-m-d H:i:s');
        $upd = $db->prepare('UPDATE propostas SET estado=?, prazo_pagamento=? WHERE id_proposta=?');
        $upd->bind_param('ssi', $novoEstado, $prazo, $idProposta);
        $upd->execute();

        // NÃO marcamos o produto como vendido aqui — só após pagamento confirmado.
        // (Antes marcava-se logo. Agora espera o pagamento dentro das 48h.)
        $prop['prazo_pagamento'] = $prazo;
    } else {
        $upd = $db->prepare('UPDATE propostas SET estado=? WHERE id_proposta=?');
        $upd->bind_param('si', $novoEstado, $idProposta);
        $upd->execute();
    }

    $preco = (float)$prop['preco_proposto'];
    $json  = json_encode([
        'kind'           => 'proposta_resposta',
        'id_proposta'    => $idProposta,
        'estado'         => $novoEstado,
        'preco'          => $preco,
        'prazo_pagamento'=> $prop['prazo_pagamento'] ?? null,
    ], JSON_UNESCAPED_UNICODE);
    $tipo  = 'sistema';
    $si = $db->prepare('INSERT INTO mensagens (id_conversa,id_remetente,tipo,mensagem) VALUES (?,?,?,?)');
    $si->bind_param('iiss', $convId, $me, $tipo, $json);
    $si->execute();

    $updC2 = $db->prepare('UPDATE conversas SET ultima_mensagem_em=NOW() WHERE id_conversa=?');
    $updC2->bind_param('i', $convId);
    $updC2->execute();
    $buyerId = (int)$prop['id_comprador'];
    $notifText = $acao === 'aceitar' ? 'A tua proposta foi aceite.' : 'A tua proposta foi recusada.';
    create_notification($db, $buyerId, 'mensagem', $notifText, $convId, !empty($prop['id_produto']) ? (int)$prop['id_produto'] : null);
    echo json_encode(['ok' => true]);

} else {
    echo json_encode(['ok' => false, 'err' => 'ação inválida']);
}
