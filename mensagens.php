<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/app.php';
require_login();

$me          = current_user_id();
$isAdminUser = is_admin($db);

// ── Criar/obter conversa via GET ──────────────────────────────────
if (!isset($_GET['conversa']) && $db) {
    $dest   = (int)($_GET['destinatario'] ?? 0);
    $prodId = (int)($_GET['produto']      ?? 0);
    if ($dest > 0 && $dest !== $me) {
        $convId = get_or_create_conversation($db, $me, $dest, $prodId > 0 ? $prodId : null);
        if ($convId) {
            $qs = $prodId > 0 ? "?conversa=$convId&produto=$prodId" : "?conversa=$convId";
            header("Location: /PAP/mensagens.php$qs");
            exit;
        }
    }
}

$activeConvId  = (int)($_GET['conversa'] ?? 0);
$contextProdId = (int)($_GET['produto']  ?? 0);
if ($activeConvId > 0 && !can_access_conversation($db, $activeConvId, $me)) {
    $activeConvId = 0;
}

// Carrega produto de contexto (quando vêm de uma página de produto)
$contextProduct = null;
if ($contextProdId > 0 && $db) {
    try {
        $cpStmt = $db->prepare('SELECT id_produto, titulo, preco, moeda, id_vendedor FROM produtos WHERE id_produto=? LIMIT 1');
        $cpStmt->bind_param('i', $contextProdId);
        $cpStmt->execute();
        $contextProduct = $cpStmt->get_result()->fetch_assoc() ?: null;
    } catch (Throwable) {}
}

// ── Listar conversas ──────────────────────────────────────────────
$conversations = [];
if ($db) {
    // Um chat por par: agrupa conversas duplicadas entre os mesmos dois utilizadores
    // mantendo apenas a que tem a última mensagem mais recente.
    $r = $db->prepare(
        'SELECT
            c.id_conversa, c.id_produto,
            IF(c.id_utilizador1=?,c.id_utilizador2,c.id_utilizador1) AS outro_id,
            u.nome AS outro_nome, u.foto_perfil AS outro_foto,
            p.titulo AS produto_titulo, p.id_vendedor AS produto_vendedor_id, p.preco AS produto_preco,
            (SELECT mensagem FROM mensagens m2
             WHERE m2.id_conversa=c.id_conversa ORDER BY m2.criado_em DESC LIMIT 1) AS ultima_msg,
            (SELECT criado_em FROM mensagens m3
             WHERE m3.id_conversa=c.id_conversa ORDER BY m3.criado_em DESC LIMIT 1) AS ultima_em,
            (SELECT COUNT(*) FROM mensagens m4
             LEFT JOIN mensagem_lidas ml ON ml.id_mensagem=m4.id_mensagem AND ml.id_utilizador=?
             WHERE m4.id_conversa=c.id_conversa AND m4.id_remetente<>? AND ml.id_mensagem IS NULL
            ) AS nao_lidas
         FROM conversas c
         JOIN utilizadores u ON u.id_utilizador=IF(c.id_utilizador1=?,c.id_utilizador2,c.id_utilizador1)
         LEFT JOIN produtos p ON p.id_produto=c.id_produto
         WHERE c.id_utilizador1=? OR c.id_utilizador2=?
         ORDER BY ultima_em DESC'
    );
    $r->bind_param('iiiiii', $me, $me, $me, $me, $me, $me);
    $r->execute();
    $rawConvs = $r->get_result()->fetch_all(MYSQLI_ASSOC);

    // Deduplica: mantém apenas a conversa mais recente por outro utilizador
    $seenUsers = [];
    $conversations = [];
    foreach ($rawConvs as $conv) {
        $outroId = (int)$conv['outro_id'];
        if (isset($seenUsers[$outroId])) continue;
        $seenUsers[$outroId] = true;
        $conversations[] = $conv;
    }
}

// ── Conversa ativa ────────────────────────────────────────────────
$messages       = [];
$messageAttachments = [];
$activeConvInfo = null;
$propostas      = [];
$activeProposta = null;

if ($activeConvId > 0 && $db) {
    mark_conversation_read($db, $activeConvId, $me);
    foreach ($conversations as &$convReadState) {
        if ((int)$convReadState['id_conversa'] === $activeConvId) {
            $convReadState['nao_lidas'] = 0;
            break;
        }
    }
    unset($convReadState);

    foreach ($conversations as $c) {
        if ((int)$c['id_conversa'] === $activeConvId) { $activeConvInfo = $c; break; }
    }

    if (!$activeConvInfo) {
        $info = $db->prepare(
            'SELECT
                c.id_conversa, c.id_produto,
                IF(c.id_utilizador1=?,c.id_utilizador2,c.id_utilizador1) AS outro_id,
                u.nome AS outro_nome, u.foto_perfil AS outro_foto,
                p.titulo AS produto_titulo, p.id_vendedor AS produto_vendedor_id, p.preco AS produto_preco,
                (SELECT mensagem FROM mensagens m2
                 WHERE m2.id_conversa=c.id_conversa ORDER BY m2.criado_em DESC LIMIT 1) AS ultima_msg,
                (SELECT criado_em FROM mensagens m3
                 WHERE m3.id_conversa=c.id_conversa ORDER BY m3.criado_em DESC LIMIT 1) AS ultima_em,
                0 AS nao_lidas
             FROM conversas c
             JOIN utilizadores u ON u.id_utilizador=IF(c.id_utilizador1=?,c.id_utilizador2,c.id_utilizador1)
             LEFT JOIN produtos p ON p.id_produto=c.id_produto
             WHERE c.id_conversa=? AND (c.id_utilizador1=? OR c.id_utilizador2=?)
             LIMIT 1'
        );
        $info->bind_param('iiiii', $me, $me, $activeConvId, $me, $me);
        $info->execute();
        $activeConvInfo = $info->get_result()->fetch_assoc() ?: null;
    }

    // ── Atualizar contexto da conversa quando o user volta com novo produto ──
    if ($contextProduct && $activeConvInfo) {
        $contextSellerId = (int)($contextProduct['id_vendedor'] ?? 0);
        $conversationOtherId = (int)($activeConvInfo['outro_id'] ?? 0);
        if ($contextSellerId !== $me && $contextSellerId !== $conversationOtherId) {
            if ((int)($activeConvInfo['id_produto'] ?? 0) === (int)$contextProduct['id_produto']) {
                try {
                    $clearCtx = $db->prepare("UPDATE conversas SET tipo='geral', id_produto=NULL WHERE id_conversa=?");
                    $clearCtx->bind_param('i', $activeConvId);
                    $clearCtx->execute();
                } catch (Throwable) {}
                $activeConvInfo['id_produto'] = null;
                $activeConvInfo['produto_titulo'] = null;
                $activeConvInfo['produto_preco'] = null;
                $activeConvInfo['produto_vendedor_id'] = null;
            }
            $contextProduct = null;
        }
    }

    if ($contextProduct && $activeConvId > 0) {
        $ctxProdId = (int)$contextProduct['id_produto'];
        try {
            // Estado real do produto
            $estadoSt = $db->prepare('SELECT estado_anuncio FROM produtos WHERE id_produto=? LIMIT 1');
            $estadoSt->bind_param('i', $ctxProdId);
            $estadoSt->execute();
            $estadoProd = $estadoSt->get_result()->fetch_assoc()['estado_anuncio'] ?? '';

            $needReload = false;
            if ($estadoProd === 'ativo') {
                // Produto vivo: só faz algo se MUDOU o produto da conversa
                $curId = (int)($activeConvInfo['id_produto'] ?? 0);
                $lc = $db->prepare(
                    "SELECT JSON_UNQUOTE(JSON_EXTRACT(mensagem,'$.id_produto')) AS id_produto
                       FROM mensagens
                      WHERE id_conversa=? AND tipo='sistema'
                        AND JSON_UNQUOTE(JSON_EXTRACT(mensagem,'$.kind')) IN ('novo_contexto','contexto_produto')
                      ORDER BY id_mensagem DESC
                      LIMIT 1"
                );
                $lc->bind_param('i', $activeConvId);
                $lc->execute();
                $lastCtx = (int)($lc->get_result()->fetch_assoc()['id_produto'] ?? 0);

                if ($lastCtx !== $ctxProdId) {
                    $json = json_encode([
                        'kind'       => 'novo_contexto',
                        'id_produto' => $ctxProdId,
                        'titulo'     => $contextProduct['titulo'],
                        'preco'      => (float)$contextProduct['preco'],
                        'moeda'      => $contextProduct['moeda'] ?? 'EUR',
                    ], JSON_UNESCAPED_UNICODE);
                    $tipo = 'sistema';
                    $ins = $db->prepare('INSERT INTO mensagens (id_conversa, id_remetente, tipo, mensagem) VALUES (?,?,?,?)');
                    $ins->bind_param('iiss', $activeConvId, $me, $tipo, $json);
                    $ins->execute();
                    $touchCtx = $db->prepare('UPDATE conversas SET ultima_mensagem_em=NOW() WHERE id_conversa=?');
                    $touchCtx->bind_param('i', $activeConvId);
                    $touchCtx->execute();
                    $needReload = true;
                }

                if ($curId !== $ctxProdId) {
                    $upd2 = $db->prepare("UPDATE conversas SET tipo='produto', id_produto=?, ultima_mensagem_em=NOW() WHERE id_conversa=?");
                    $upd2->bind_param('ii', $ctxProdId, $activeConvId);
                    $upd2->execute();
                }
                if ($activeConvInfo) {
                    $activeConvInfo['id_produto'] = $ctxProdId;
                    $activeConvInfo['produto_titulo'] = $contextProduct['titulo'];
                    $activeConvInfo['produto_preco'] = $contextProduct['preco'];
                    $activeConvInfo['produto_vendedor_id'] = $contextProduct['id_vendedor'];
                }
            } else {
                // Produto NÃO está ativo (vendido/inativo): NÃO atualizar id_produto.
                // Apenas inserir aviso (uma vez por sessão de visita a este produto).
                $chk = $db->prepare(
                    "SELECT id_mensagem FROM mensagens
                      WHERE id_conversa=? AND tipo='sistema'
                        AND JSON_UNQUOTE(JSON_EXTRACT(mensagem,'$.id_produto'))=?
                        AND JSON_UNQUOTE(JSON_EXTRACT(mensagem,'$.kind')) IN ('aviso_vendido','aviso_indisponivel')
                        AND criado_em > (NOW() - INTERVAL 1 HOUR)
                      LIMIT 1"
                );
                $sp = (string)$ctxProdId;
                $chk->bind_param('is', $activeConvId, $sp);
                $chk->execute();
                $alreadyWarned = (bool)$chk->get_result()->fetch_assoc();

                if (!$alreadyWarned) {
                    // Este user comprou este produto?
                    $cp = $db->prepare(
                        "SELECT pago_em FROM propostas
                          WHERE id_comprador=? AND id_produto=? AND estado='pago'
                          ORDER BY pago_em DESC LIMIT 1"
                    );
                    $cp->bind_param('ii', $me, $ctxProdId);
                    $cp->execute();
                    $compra = $cp->get_result()->fetch_assoc();

                    $kind = $compra ? 'aviso_vendido' : 'aviso_indisponivel';
                    $json = json_encode([
                        'kind'       => $kind,
                        'id_produto' => $ctxProdId,
                        'titulo'     => $contextProduct['titulo'],
                        'pago_em'    => $compra['pago_em'] ?? null,
                    ], JSON_UNESCAPED_UNICODE);
                    $tipo = 'sistema';
                    $ins = $db->prepare('INSERT INTO mensagens (id_conversa, id_remetente, tipo, mensagem) VALUES (?,?,?,?)');
                    $ins->bind_param('iiss', $activeConvId, $me, $tipo, $json);
                    $ins->execute();

                    $updC = $db->prepare('UPDATE conversas SET ultima_mensagem_em=NOW() WHERE id_conversa=?');
                    $updC->bind_param('i', $activeConvId);
                    $updC->execute();
                    $needReload = true;
                }

                // IMPORTANTE: limpa o contexto local para não personalizar nada
                $contextProduct = null;
            }

            if ($needReload) {
                $ms = $db->prepare(
                    'SELECT m.id_mensagem, m.id_remetente, m.tipo, m.mensagem, m.criado_em,
                            u.nome, u.foto_perfil
                       FROM mensagens m
                       JOIN utilizadores u ON u.id_utilizador=m.id_remetente
                      WHERE m.id_conversa=?
                      ORDER BY m.criado_em ASC'
                );
                $ms->bind_param('i', $activeConvId);
                $ms->execute();
                $messages = $ms->get_result()->fetch_all(MYSQLI_ASSOC);
            }
        } catch (Throwable) {}
    }

    $ms = $db->prepare(
        'SELECT m.id_mensagem, m.id_remetente, m.tipo, m.mensagem, m.criado_em,
                u.nome, u.foto_perfil
         FROM mensagens m
         JOIN utilizadores u ON u.id_utilizador=m.id_remetente
         WHERE m.id_conversa=?
         ORDER BY m.criado_em ASC'
    );
    $ms->bind_param('i', $activeConvId);
    $ms->execute();
    $messages = $ms->get_result()->fetch_all(MYSQLI_ASSOC);
    $messageAttachments = loona_fetch_message_attachments($db, array_column($messages, 'id_mensagem'));

    try {
        $expire = $db->prepare(
            "UPDATE propostas
                SET estado='expirada'
              WHERE id_conversa=?
                AND estado='aceite'
                AND prazo_pagamento IS NOT NULL
                AND prazo_pagamento < NOW()"
        );
        $expire->bind_param('i', $activeConvId);
        $expire->execute();

        $pq = $db->prepare('SELECT * FROM propostas WHERE id_conversa=? ORDER BY criado_em DESC');
        $pq->bind_param('i', $activeConvId);
        $pq->execute();
        foreach ($pq->get_result()->fetch_all(MYSQLI_ASSOC) as $p) {
            $propostas[(int)$p['id_proposta']] = $p;
            if ($p['estado'] === 'pendente' && !$activeProposta) $activeProposta = $p;
        }
    } catch (Throwable) {}
}

// ── Determinar isSeller/isBuyer pelo produto atual da conversa ────
// Prioridade: produto vindo de ?produto=X, senão produto guardado na conversa.
$ctxProdVendedor = 0;
if ($contextProduct) {
    $ctxProdVendedor = (int)$contextProduct['id_vendedor'];
} elseif ($activeConvInfo) {
    $ctxProdVendedor = (int)($activeConvInfo['produto_vendedor_id'] ?? 0);
}
$hasContextProduto = $ctxProdVendedor > 0;
$isSeller = $hasContextProduto && $ctxProdVendedor === $me;
$isBuyer  = $hasContextProduto && $ctxProdVendedor !== $me;

$lastMsgId = !empty($messages) ? (int)end($messages)['id_mensagem'] : 0;

// ── Produto a mostrar como "contexto" no topo da conversa ─────────
// 1º o que veio em ?produto=X (mais recente)
// 2º senão, o id_produto associado à conversa
$headerProduct = null;
if ($contextProduct) {
    // Já temos titulo/preco/moeda/id_vendedor — falta imagem
    $headerProduct = [
        'id_produto'   => (int)$contextProduct['id_produto'],
        'titulo'       => $contextProduct['titulo'],
        'preco'        => (float)$contextProduct['preco'],
        'moeda'        => $contextProduct['moeda'] ?? 'EUR',
        'id_vendedor'  => (int)$contextProduct['id_vendedor'],
        'url_imagem'   => null,
    ];
} elseif ($activeConvInfo && !empty($activeConvInfo['id_produto'])) {
    // Só personaliza se o produto continua ATIVO
    try {
        $hpId = (int)$activeConvInfo['id_produto'];
        $hpEst = $db->prepare('SELECT estado_anuncio FROM produtos WHERE id_produto=? LIMIT 1');
        $hpEst->bind_param('i', $hpId);
        $hpEst->execute();
        $hpState = $hpEst->get_result()->fetch_assoc()['estado_anuncio'] ?? '';
        if ($hpState === 'ativo') {
            $headerProduct = [
                'id_produto'  => $hpId,
                'titulo'      => $activeConvInfo['produto_titulo'] ?? 'Produto',
                'preco'       => (float)($activeConvInfo['produto_preco'] ?? 0),
                'moeda'       => 'EUR',
                'id_vendedor' => (int)($activeConvInfo['produto_vendedor_id'] ?? 0),
                'url_imagem'  => null,
            ];
        }
    } catch (Throwable) {}
}
// Carrega imagem do produto se temos id
if ($headerProduct && $db) {
    try {
        $imgSt = $db->prepare('SELECT url_imagem FROM produto_imagens WHERE id_produto=? ORDER BY ordem ASC, id_imagem ASC LIMIT 1');
        $imgSt->bind_param('i', $headerProduct['id_produto']);
        $imgSt->execute();
        $headerProduct['url_imagem'] = $imgSt->get_result()->fetch_assoc()['url_imagem'] ?? null;
    } catch (Throwable) {}
}

// ── Renderizar mensagem de sistema (proposta / pagamento) ─────────
$activeProposta = null;
if ($headerProduct) {
    $activeProductId = (int)$headerProduct['id_produto'];
    foreach ($propostas as $p) {
        if ($p['estado'] === 'pendente' && (int)($p['id_produto'] ?? 0) === $activeProductId) {
            $activeProposta = $p;
            break;
        }
    }
} else {
    foreach ($propostas as $p) {
        if ($p['estado'] === 'pendente') {
            $activeProposta = $p;
            break;
        }
    }
}

function render_sistema(
    array $data,
    array $propostas,
    bool $isSeller,
    bool $isBuyer = false,
    ?array $headerProduct = null,
    ?mysqli $db = null
): string {
    $kind       = $data['kind'] ?? '';
    $idProposta = (int)($data['id_proposta'] ?? 0);
    $prop       = $propostas[$idProposta] ?? null;
    $estado     = $prop ? $prop['estado'] : ($data['estado'] ?? 'pendente');
    $preco      = (float)($prop['preco_proposto'] ?? $data['preco'] ?? 0);
    $prazo      = $prop['prazo_pagamento'] ?? null;

    if ($kind === 'contexto_produto' || $kind === 'novo_contexto') {
        $idProd = (int)($data['id_produto'] ?? 0);
        $tituloRaw = (string)($data['titulo'] ?? 'Produto');
        $precoCtx = (float)($data['preco'] ?? 0);
        $moedaCtx = (string)($data['moeda'] ?? 'EUR');
        $img = null;

        if ($idProd > 0 && $db) {
            try {
                $ctx = $db->prepare(
                    'SELECT p.titulo, p.preco, p.moeda,
                            (SELECT url_imagem
                               FROM produto_imagens
                              WHERE id_produto = p.id_produto
                              ORDER BY ordem ASC, id_imagem ASC
                              LIMIT 1) AS url_imagem
                       FROM produtos p
                      WHERE p.id_produto = ? LIMIT 1'
                );
                $ctx->bind_param('i', $idProd);
                $ctx->execute();
                $row = $ctx->get_result()->fetch_assoc();
                if ($row) {
                    $tituloRaw = $row['titulo'];
                    $precoCtx = (float)$row['preco'];
                    $moedaCtx = $row['moeda'] ?? 'EUR';
                    $img = $row['url_imagem'] ?? null;
                }
            } catch (Throwable) {}
        }

        $titulo = htmlspecialchars($tituloRaw, ENT_QUOTES, 'UTF-8');
        $link   = $idProd > 0 ? '/PAP/produto.php?id='.$idProd : '#';
        $thumb  = $img
            ? '<img src="'.htmlspecialchars($img, ENT_QUOTES, 'UTF-8').'" alt="">'
            : '<span>📦</span>';
        $price  = $precoCtx > 0
            ? '<span class="lc-context-price">'.htmlspecialchars(format_price($precoCtx, $moedaCtx), ENT_QUOTES, 'UTF-8').'</span>'
            : '';

        $chip = '<div class="lc-context-chip">'
              .   '<a class="lc-context-thumb" href="'.$link.'">'.$thumb.'</a>'
              .   '<a class="lc-context-name" href="'.$link.'">'.$titulo.'</a>'
              .   $price
              . '</div>';

        if ($kind === 'novo_contexto') {
            return '<div class="lc-sys-banner lc-sys-info">'
                 . 'Conversa agora sobre: <a href="'.$link.'">'.$titulo.'</a>'
                 . '</div>' . $chip;
        }

        return $chip;
    }

    // contexto_produto deixou de ser renderizado inline — header fixo no topo
    // ── Aviso quando o cliente clica Contactar de um NOVO produto ─
    if ($kind === 'novo_contexto') {
        $titulo = htmlspecialchars((string)($data['titulo'] ?? 'produto'), ENT_QUOTES, 'UTF-8');
        $idProd = (int)($data['id_produto'] ?? 0);
        $link   = $idProd > 0 ? '/PAP/produto.php?id='.$idProd : '#';
        return '<div class="lc-sys-banner lc-sys-info">'
             . '📦 Conversa sobre: <a href="'.$link.'">'.$titulo.'</a>'
             . '</div>';
    }

    // ── Aviso quando o cliente já comprou este produto ────────────
    if ($kind === 'aviso_vendido') {
        $titulo = htmlspecialchars((string)($data['titulo'] ?? 'este produto'), ENT_QUOTES, 'UTF-8');
        $data_pago = !empty($data['pago_em']) ? date('d/m/Y', strtotime($data['pago_em'])) : null;
        $extra = $data_pago ? ' em '.$data_pago : '';
        return '<div class="lc-sys-banner lc-sys-ok">'
             . '✓ Já compraste <strong>'.$titulo.'</strong>'.$extra.'. Já não podes propor compra sobre este produto.'
             . '</div>';
    }

    // ── Aviso quando o produto já foi vendido a outra pessoa ──────
    if ($kind === 'aviso_indisponivel') {
        $titulo = htmlspecialchars((string)($data['titulo'] ?? 'este produto'), ENT_QUOTES, 'UTF-8');
        return '<div class="lc-sys-banner lc-sys-warn">'
             . '⚠ <strong>'.$titulo.'</strong> já não está disponível.'
             . '</div>';
    }

    // ── Proposta de compra (visual novo) ──────────────────────────
    if ($kind === 'proposta') {
        $viewerId = current_user_id();
        $propIsSeller = $prop ? ((int)$prop['id_vendedor'] === $viewerId) : $isSeller;
        $propIsBuyer  = $prop ? ((int)$prop['id_comprador'] === $viewerId) : $isBuyer;

        // Resolver dados do produto da proposta — preferir o id_produto da proposta
        $prodTitulo = (string)($data['produto_titulo'] ?? ($headerProduct['titulo'] ?? 'Produto'));
        $prodImg    = $data['produto_imagem'] ?? ($headerProduct['url_imagem'] ?? null);
        $prodMoeda  = (string)($data['produto_moeda'] ?? ($headerProduct['moeda'] ?? 'EUR'));
        $precoOrig  = (float)($data['produto_preco'] ?? ($headerProduct['preco'] ?? 0));
        $propProdId = $prop && !empty($prop['id_produto'])
            ? (int)$prop['id_produto']
            : (int)($data['id_produto'] ?? 0);
        $hasProductSnapshot = array_key_exists('produto_titulo', $data)
            || array_key_exists('produto_preco', $data)
            || array_key_exists('produto_imagem', $data);

        if (!$hasProductSnapshot && $propProdId > 0 && $db) {
            try {
                $pq = $db->prepare(
                    'SELECT p.titulo, p.preco, p.moeda,
                            (SELECT url_imagem
                               FROM produto_imagens
                              WHERE id_produto = p.id_produto
                              ORDER BY ordem ASC, id_imagem ASC
                              LIMIT 1) AS url_imagem
                       FROM produtos p
                      WHERE p.id_produto = ? LIMIT 1'
                );
                $pq->bind_param('i', $propProdId);
                $pq->execute();
                $row = $pq->get_result()->fetch_assoc();
                if ($row) {
                    $prodTitulo = $row['titulo'];
                    $prodImg    = $row['url_imagem'];
                    $prodMoeda  = $row['moeda'] ?? 'EUR';
                    $precoOrig  = (float)$row['preco'];
                }
            } catch (Throwable) {}
        }

        $sym = $prodMoeda === 'EUR' ? '€' : htmlspecialchars($prodMoeda, ENT_QUOTES, 'UTF-8');
        $fmt = static fn(float $v) => number_format($v, 2, ',', ' ') . ' ' . $sym;

        // Cor do preço proposto vs original
        $precoClass = 'lc-pp-equal';
        $diffLabel  = '';
        if ($precoOrig > 0 && abs($preco - $precoOrig) > 0.01) {
            if ($preco > $precoOrig) {
                $precoClass = 'lc-pp-up';
                $diffLabel  = '+' . number_format($preco - $precoOrig, 2, ',', ' ') . ' ' . $sym;
            } else {
                $precoClass = 'lc-pp-down';
                $diffLabel  = '−' . number_format($precoOrig - $preco, 2, ',', ' ') . ' ' . $sym;
            }
        }
        $showRiscado = $precoOrig > 0 && abs($preco - $precoOrig) > 0.01;

        // Badge de estado
        $badgeMap = [
            'pendente'  => ['Pendente',  'lc-prop-wait'],
            'aceite'    => ['Aceite',    'lc-prop-ok'],
            'recusada'  => ['Recusada',  'lc-prop-no'],
            'cancelada' => ['Substituída','lc-prop-cancel'],
            'pago'      => ['Paga',      'lc-prop-ok'],
            'expirada'  => ['Expirou',   'lc-prop-no'],
        ];
        [$badgeText, $badgeCls] = $badgeMap[$estado] ?? ['—', ''];

        // Ações por estado
        $actions = '';
        if ($estado === 'pendente' && $propIsSeller) {
            $actions = '<div class="lc-prop-acts">'
                . '<button class="lc-prop-yes" onclick="responderProposta('.$idProposta.',\'aceitar\')">Aceitar</button>'
                . '<button class="lc-prop-no-btn" onclick="responderProposta('.$idProposta.',\'recusar\')">Recusar</button>'
                . '</div>';
        } elseif ($estado === 'pendente' && $propIsBuyer) {
            $actions = '<p class="lc-prop-info">A aguardar resposta do vendedor…</p>';
        } elseif ($estado === 'aceite') {
            if ($propIsBuyer) {
                $actions = '<div class="lc-pp-pay-block">'
                    . '<p class="lc-pp-pay-label">Pagamento:</p>'
                    . '<p class="lc-pp-methods">PayPal, Cartão, MB Way, Referência Multibanco, Skrill, Paysafe e Criptomoeda</p>'
                    . '<a class="lc-prop-yes lc-pp-pay-btn" href="/PAP/proposta_pagamento.php?id='.$idProposta.'">'
                    . '💳 Escolher método e pagar</a>'
                    . ($prazo ? '<small class="lc-pp-deadline" data-deadline="'.htmlspecialchars($prazo, ENT_QUOTES, 'UTF-8').'">⏱ a calcular…</small>' : '')
                    . '</div>';
            } elseif ($propIsSeller) {
                $actions = '<div class="lc-pp-pending-block">'
                    . '<p class="lc-pp-pending-label">⏳ Pagamento pendente</p>'
                    . ($prazo ? '<p class="lc-pp-deadline lc-pp-deadline-sm" data-deadline="'.htmlspecialchars($prazo, ENT_QUOTES, 'UTF-8').'">Tempo restante: a calcular…</p>' : '')
                    . '</div>';
            } else {
                $actions = '<p class="lc-prop-info">Proposta aceite.</p>';
            }
        } elseif ($estado === 'pago') {
            $actions = '<p class="lc-pp-ok-msg">✓ Pagamento realizado com sucesso</p>';
        } elseif ($estado === 'recusada') {
            $actions = '<p class="lc-prop-info">Proposta recusada pelo vendedor.</p>';
        } elseif ($estado === 'expirada') {
            $actions = '<p class="lc-prop-info" style="color:#b91c1c">⏱ Expirou — não foi paga em 48h.</p>';
        } elseif ($estado === 'cancelada') {
            $actions = '<p class="lc-prop-info">Substituída por uma proposta mais recente.</p>';
        }

        $imgHtml = '<div class="lc-pp-thumb">'
            . ($prodImg ? '<img src="'.htmlspecialchars($prodImg, ENT_QUOTES, 'UTF-8').'" alt="">' : '<span>📦</span>')
            . '</div>';

        $precosHtml = '<div class="lc-pp-prices">';
        if ($showRiscado) {
            $precosHtml .= '<span class="lc-pp-orig">'.$fmt($precoOrig).'</span>';
        }
        $precosHtml .= '<span class="lc-pp-new '.$precoClass.'">'.$fmt($preco).'</span>';
        if ($diffLabel !== '') {
            $precosHtml .= '<span class="lc-pp-diff '.$precoClass.'">'.$diffLabel.'</span>';
        }
        $precosHtml .= '</div>';

        return '<div class="lc-pp-card">'
             . '<div class="lc-pp-head">'
             .   '<span class="lc-pp-title-tag">💰 Proposta de compra</span>'
             .   '<span class="lc-prop-badge '.$badgeCls.'">'.$badgeText.'</span>'
             . '</div>'
             . '<div class="lc-pp-body">'
             .   $imgHtml
             .   '<div class="lc-pp-info">'
             .     '<div class="lc-pp-name">'.htmlspecialchars($prodTitulo, ENT_QUOTES, 'UTF-8').'</div>'
             .     $precosHtml
             .   '</div>'
             . '</div>'
             . $actions
             . '</div>';
    }

    // ── Pagamento efetuado ────────────────────────────────────────
    if ($kind === 'pagamento_efetuado') {
        if ($prop && ($prop['estado'] ?? '') === 'pago') {
            return '';
        }
        $metodo   = htmlspecialchars((string)($data['metodo'] ?? '—'), ENT_QUOTES, 'UTF-8');
        $precoFmt = number_format((float)($data['preco'] ?? 0), 2, ',', ' ') . ' €';
        return '<div class="lc-pp-card lc-pp-card-paid">'
             . '<div class="lc-pp-head">'
             .   '<span class="lc-pp-title-tag">💳 Pagamento realizado com sucesso</span>'
             . '</div>'
             . '<div class="lc-pp-body" style="align-items:center">'
             .   '<div class="lc-pp-info">'
             .     '<div class="lc-pp-name">Método: '.$metodo.'</div>'
             .     '<div class="lc-pp-prices"><span class="lc-pp-new">'.$precoFmt.'</span></div>'
             .   '</div>'
             . '</div></div>';
    }

    // ── proposta_resposta antigo (retrocompat) — esconde-se em silêncio
    if ($kind === 'proposta_resposta') {
        return ''; // o estado real é mostrado no próprio cartão da proposta
    }

    return '<em style="color:var(--text3);font-size:.82rem">Mensagem do sistema</em>';
}

function render_chat_attachments(array $attachments): string
{
    if ($attachments === []) {
        return '';
    }

    $html = '<div class="lc-attachments">';
    foreach ($attachments as $att) {
        $name = esc((string)($att['nome'] ?? 'Anexo'));
        $size = esc((string)($att['tamanho_fmt'] ?? ''));
        $download = esc((string)($att['download_url'] ?? '#'));
        $view = esc((string)($att['view_url'] ?? $download));

        if (!empty($att['is_image'])) {
            $html .= '<a class="lc-att lc-att-img" href="' . $download . '" download>'
                  .  '<img src="' . $view . '" alt="' . $name . '">'
                  .  '<span><strong>' . $name . '</strong>'
                  .  ($size !== '' ? '<small>' . $size . '</small>' : '')
                  .  '</span></a>';
        } else {
            $html .= '<a class="lc-att lc-att-file" href="' . $download . '" download>'
                  .  '<span class="lc-att-ic">📎</span>'
                  .  '<span><strong>' . $name . '</strong>'
                  .  ($size !== '' ? '<small>' . $size . '</small>' : '')
                  .  '</span></a>';
        }
    }
    $html .= '</div>';

    return $html;
}

$pageTitle = 'Mensagens';
$bodyClass = 'pg-msgs';
require_once __DIR__ . '/includes/header.php';
?>

<style>
/* ═══════════════════════════════════════════════════════════════
   LOONA CHAT (LC) — mensagens.php
   CSS isolado com prefixo lc-* para não colidir com nada.
   ═══════════════════════════════════════════════════════════════ */

.pg-msgs .site-footer { display: none; }
.pg-msgs main         { padding-bottom: 0 !important; }

.lc-wrap   { max-width: 1300px; width: calc(100vw - 40px); margin: 0 auto; padding: 14px 0 0; }
.lc-app    { display: grid; grid-template-columns: 320px 1fr; height: calc(100vh - 110px); border: 1px solid var(--line); border-radius: var(--r-l); overflow: hidden; background: var(--card); box-shadow: var(--sh-m); }

/* ─── SIDEBAR ─── */
.lc-side       { display: flex; flex-direction: column; border-right: 1px solid var(--line); min-width: 0; }
.lc-side-head  { padding: 18px 20px 14px; border-bottom: 1px solid var(--line); display: flex; align-items: baseline; justify-content: space-between; gap: 10px; }
.lc-side-head h2 { font-family: 'Sora', sans-serif; font-size: 1.1rem; color: var(--navy); margin: 0; font-weight: 700; }
.lc-side-head span { font-size: .76rem; color: var(--text3); }
.lc-side-list  { flex: 1; overflow-y: auto; }
.lc-conv       { display: flex; gap: 12px; padding: 13px 18px; border-bottom: 1px solid var(--line); text-decoration: none; color: inherit; transition: background .15s; align-items: flex-start; }
.lc-conv:hover { background: var(--sky-foam); }
.lc-conv.is-active { background: var(--sky-foam); }
.lc-conv-ava   { width: 42px; height: 42px; border-radius: 11px; background: var(--sky-soft); display: grid; place-items: center; font-family: 'Sora', sans-serif; font-weight: 700; font-size: .92rem; color: var(--navy2); overflow: hidden; flex-shrink: 0; }
.lc-conv-ava img { width: 100%; height: 100%; object-fit: cover; }
.lc-conv-body  { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
.lc-conv-name  { display: flex; justify-content: space-between; gap: 6px; align-items: baseline; }
.lc-conv-name strong { font-size: .92rem; font-weight: 700; color: var(--navy); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.lc-conv-name time   { font-size: .7rem; color: var(--text3); font-weight: 500; flex-shrink: 0; }
.lc-conv-prod  { font-size: .76rem; color: var(--teal); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.lc-conv-prev-line { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.lc-conv-prev  { font-size: .78rem; color: var(--text3); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.lc-conv-unread { background: var(--teal); color: #fff; border-radius: 999px; font-size: .66rem; font-weight: 800; padding: 1px 7px; min-width: 18px; text-align: center; flex-shrink: 0; }
.lc-side-empty { padding: 30px 24px; text-align: center; color: var(--text3); }

/* ─── MAIN ─── */
.lc-main       { display: flex; flex-direction: column; min-width: 0; min-height: 0; }
.lc-main-head  { display: flex; align-items: center; gap: 14px; padding: 14px 22px; border-bottom: 1px solid var(--line); background: var(--card); flex-shrink: 0; }
.lc-main-head .lc-conv-ava { width: 40px; height: 40px; }
.lc-main-head-info  { flex: 1; min-width: 0; }
.lc-main-head-info strong { font-family: 'Sora', sans-serif; color: var(--navy); display: block; font-size: 1rem; font-weight: 700; }
.lc-main-head-info a { font-size: .78rem; color: var(--teal); text-decoration: none; }
.lc-main-head-info a:hover { text-decoration: underline; }
.lc-main-head-actions { display: flex; gap: 8px; align-items: center; }
.lc-prop-pending-tag  { font-size: .76rem; color: #b45309; font-weight: 700; background: rgba(217,119,6,.13); padding: 5px 10px; border-radius: 999px; }

/* ─── FEED ─── */
.lc-feed   { flex: 1; overflow-y: auto; padding: 22px 26px; background: var(--sky-foam); display: flex; flex-direction: column; gap: 6px; min-height: 0; }
.lc-day    { align-self: center; font-size: .72rem; color: var(--text3); background: var(--card); border: 1px solid var(--line); padding: 3px 12px; border-radius: 999px; margin: 8px 0; }

/* ROW: flex row, justifies left/right based on mine/theirs */
.lc-row    { display: flex; gap: 8px; align-items: flex-end; }
.lc-row.is-mine  { justify-content: flex-end; }
.lc-row.is-they  { justify-content: flex-start; }
.lc-ava    { width: 30px; height: 30px; border-radius: 9px; background: var(--sky-soft); display: grid; place-items: center; font-size: .72rem; font-weight: 700; color: var(--navy2); flex-shrink: 0; overflow: hidden; margin-bottom: 18px; }
.lc-ava img { width: 100%; height: 100%; object-fit: cover; }

/* CONTENT: flex column, max 70%, align self */
.lc-content { display: flex; flex-direction: column; max-width: 70%; min-width: 0; }
.lc-row.is-mine .lc-content { align-items: flex-end; }
.lc-row.is-they .lc-content { align-items: flex-start; }

/* BUBBLE: sized exactly to text content (key: max-content + max-width: 100%) */
.lc-bubble {
  width: max-content;
  max-width: 100%;
  padding: 9px 13px;
  border-radius: 16px;
  font-size: .9rem;
  line-height: 1.45;
  word-break: break-word;
  overflow-wrap: break-word;
  white-space: pre-wrap;
  text-align: left;
  box-sizing: border-box;
}
.lc-bubble.is-mine  { background: var(--teal); color: #fff; border-bottom-right-radius: 5px; }
.lc-bubble.is-they  { background: var(--card); border: 1px solid var(--line); color: var(--text); border-bottom-left-radius: 5px; }
.lc-msg-text + .lc-attachments { margin-top: 8px; }
.lc-attachments { display: grid; gap: 8px; min-width: 220px; max-width: 340px; white-space: normal; }
.lc-att {
  display: grid;
  grid-template-columns: 44px minmax(0, 1fr);
  gap: 10px;
  align-items: center;
  color: inherit;
  text-decoration: none;
  border-radius: 12px;
  padding: 7px;
  background: rgba(255,255,255,.18);
  border: 1px solid rgba(255,255,255,.25);
}
.lc-bubble.is-they .lc-att { background: var(--sky-foam); border-color: var(--line); }
.lc-att:hover { filter: brightness(.98); }
.lc-att img { width: 44px; height: 44px; object-fit: cover; border-radius: 9px; background: rgba(255,255,255,.4); }
.lc-att-ic { width: 44px; height: 44px; border-radius: 9px; display: grid; place-items: center; background: rgba(255,255,255,.22); font-size: 1.15rem; }
.lc-att strong { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: .82rem; }
.lc-att small { display: block; opacity: .75; font-size: .72rem; margin-top: 2px; }
.lc-time   { font-size: .68rem; color: var(--text3); margin-top: 3px; padding: 0 6px; }

/* SISTEMA (proposta) */
.lc-sys    { align-self: center; max-width: 380px; width: 100%; margin: 6px 0; }
.lc-prop   { background: var(--card); border: 1px solid var(--line); border-radius: var(--r-m); padding: 14px 16px; box-shadow: 0 1px 3px rgba(0,0,0,.04); }
.lc-prop-head { font-family: 'Sora', sans-serif; font-weight: 600; color: var(--navy); display: flex; align-items: center; gap: 8px; font-size: .9rem; }
.lc-prop-icon { font-size: 1.1rem; }
.lc-prop-badge { margin-left: auto; font-size: .7rem; padding: 3px 9px; border-radius: 999px; font-weight: 700; }
.lc-prop-wait  { background: rgba(217,119,6,.13); color: #b45309; }
.lc-prop-ok    { background: rgba(34,181,115,.15); color: #047857; }
.lc-prop-no    { background: rgba(224,80,80,.13); color: #b91c1c; }
.lc-prop-cancel{ background: var(--sky-foam); color: var(--text3); }
.lc-prop-price { font-family: 'Sora', sans-serif; font-size: 1.5rem; font-weight: 700; color: var(--teal); margin: 8px 0 4px; letter-spacing: -.02em; }
.lc-prop-info  { font-size: .82rem; color: var(--text3); margin: 8px 0 0; line-height: 1.45; }
.lc-prop-acts  { display: flex; gap: 8px; margin-top: 12px; }
.lc-prop-yes   { flex: 1; padding: 8px 14px; background: var(--teal); color: #fff; border: none; border-radius: var(--r-s); font-weight: 700; cursor: pointer; font-size: .84rem; font-family: 'DM Sans', sans-serif; }
.lc-prop-yes:hover { opacity: .9; }
.lc-prop-no-btn { flex: 1; padding: 8px 14px; background: transparent; color: var(--text2); border: 1px solid var(--line); border-radius: var(--r-s); font-weight: 600; cursor: pointer; font-size: .84rem; font-family: 'DM Sans', sans-serif; }
.lc-prop-no-btn:hover { background: var(--sky-foam); }
.lc-prop-resp-ok { background: rgba(34,181,115,.08); border-color: rgba(34,181,115,.3); }
.lc-prop-resp-no { background: rgba(224,80,80,.05); border-color: rgba(224,80,80,.25); }

/* PROPOSAL PANEL */
.lc-proppanel { display: none; padding: 14px 22px; border-bottom: 1px solid var(--line); background: var(--sky-foam); flex-wrap: wrap; gap: 10px; align-items: center; flex-shrink: 0; }
.lc-proppanel.is-open { display: flex; }
.lc-proppanel label { font-weight: 600; font-size: .86rem; color: var(--navy); }
.lc-proppanel input { padding: 8px 12px; border: 1px solid var(--line); border-radius: var(--r-s); font-size: .9rem; background: var(--card); width: 140px; outline: none; font-family: 'DM Sans', sans-serif; }
.lc-proppanel input:focus { border-color: var(--teal); }
.lc-proppanel button { padding: 8px 16px; border-radius: var(--r-s); font-size: .82rem; font-weight: 700; cursor: pointer; border: 1px solid transparent; font-family: 'DM Sans', sans-serif; }
.lc-proppanel .lc-pp-send  { background: var(--teal); color: #fff; border-color: var(--teal); }
.lc-proppanel .lc-pp-cancel{ background: transparent; color: var(--text2); border-color: var(--line); }
.lc-proppanel small { width: 100%; font-size: .72rem; color: var(--text3); }

/* INPUT */
.lc-input-wrap { padding: 12px 22px 14px; border-top: 1px solid var(--line); background: var(--card); flex-shrink: 0; }
.lc-input      { display: flex; gap: 10px; align-items: flex-end; }
.lc-input textarea {
  flex: 1;
  resize: none;
  border: 1px solid var(--line);
  border-radius: 20px;
  padding: 11px 16px;
  font-family: 'DM Sans', sans-serif;
  font-size: .92rem;
  line-height: 1.45;
  background: var(--sky-foam);
  outline: none;
  transition: border-color .15s, background .15s;
  field-sizing: content;
  min-height: 44px;
  max-height: 160px;
  box-sizing: border-box;
}
.lc-input textarea:focus { border-color: var(--teal); background: #fff; }
.lc-attach-btn { width: 44px; height: 44px; border-radius: 50%; border: 1px solid var(--line); background: var(--sky-foam); color: var(--text2); cursor: pointer; display: grid; place-items: center; flex-shrink: 0; transition: background .15s, color .15s; }
.lc-attach-btn:hover { background: var(--teal); color: #fff; border-color: var(--teal); }
.lc-attach-btn svg { width: 18px; height: 18px; }
.lc-send       { width: 44px; height: 44px; border-radius: 50%; background: var(--teal); color: #fff; border: none; cursor: pointer; display: grid; place-items: center; flex-shrink: 0; transition: opacity .15s, transform .1s; }
.lc-send:hover    { opacity: .92; }
.lc-send:active   { transform: scale(.95); }
.lc-send:disabled { opacity: .55; cursor: wait; }
.lc-send svg   { width: 18px; height: 18px; }
.lc-file-list { display: none; flex-wrap: wrap; gap: 6px; margin: 8px 4px 0; }
.lc-file-list.is-open { display: flex; }
.lc-file-chip { max-width: 230px; border: 1px solid var(--line); background: var(--sky-foam); color: var(--text2); border-radius: 999px; padding: 5px 9px; font-size: .74rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.lc-counter    { display: flex; justify-content: flex-end; margin-top: 6px; padding: 0 6px; font-size: .68rem; color: var(--text3); transition: color .2s; }
.lc-counter.is-warn { color: var(--amber); }
.lc-counter.is-over { color: var(--red); font-weight: 700; }

/* EMPTY */
.lc-empty       { flex: 1; display: grid; place-items: center; background: var(--sky-foam); color: var(--text3); padding: 24px; }
.lc-empty-inner { text-align: center; max-width: 340px; }
.lc-empty-inner h3 { font-family: 'Sora', sans-serif; color: var(--navy); margin-bottom: 10px; font-size: 1.2rem; }
.lc-empty-inner p  { line-height: 1.55; margin-bottom: 18px; font-size: .92rem; }

/* DARK MODE */
:root[data-theme="dark"] .lc-app { background: #0a1628; border-color: rgba(80,140,210,.15); }
:root[data-theme="dark"] .lc-side, :root[data-theme="dark"] .lc-side-head { border-color: rgba(80,140,210,.15); }
:root[data-theme="dark"] .lc-conv { border-color: rgba(80,140,210,.1); }
:root[data-theme="dark"] .lc-conv:hover, :root[data-theme="dark"] .lc-conv.is-active { background: rgba(255,255,255,.05); }
:root[data-theme="dark"] .lc-main-head { background: #0a1628; border-color: rgba(80,140,210,.15); }
:root[data-theme="dark"] .lc-feed { background: rgba(6,21,37,.55); }
:root[data-theme="dark"] .lc-day  { background: rgba(6,21,37,.7); border-color: rgba(80,140,210,.12); color: var(--text2); }
:root[data-theme="dark"] .lc-bubble.is-they { background: rgba(255,255,255,.07); border-color: rgba(80,140,210,.2); color: #ddeeff; }
:root[data-theme="dark"] .lc-prop { background: rgba(6,21,37,.7); border-color: rgba(80,140,210,.22); }
:root[data-theme="dark"] .lc-prop-head { color: #ddeeff; }
:root[data-theme="dark"] .lc-proppanel { background: rgba(6,21,37,.5); border-color: rgba(80,140,210,.15); }
:root[data-theme="dark"] .lc-proppanel input { background: rgba(255,255,255,.05); border-color: rgba(80,140,210,.2); color: #ddeeff; }
:root[data-theme="dark"] .lc-input-wrap { background: #0a1628; border-color: rgba(80,140,210,.15); }
:root[data-theme="dark"] .lc-input textarea { background: rgba(255,255,255,.05); border-color: rgba(80,140,210,.2); color: #ddeeff; }
:root[data-theme="dark"] .lc-input textarea:focus { background: rgba(255,255,255,.08); border-color: var(--teal); }
:root[data-theme="dark"] .lc-attach-btn, :root[data-theme="dark"] .lc-file-chip { background: rgba(255,255,255,.05); border-color: rgba(80,140,210,.2); color: #ddeeff; }
:root[data-theme="dark"] .lc-bubble.is-they .lc-att { background: rgba(255,255,255,.05); border-color: rgba(80,140,210,.2); }
:root[data-theme="dark"] .lc-empty { background: rgba(6,21,37,.45); }

/* RESPONSIVE */
@media (max-width: 768px) {
  .lc-wrap { width: 100%; padding: 0; }
  .lc-app  { grid-template-columns: 1fr; height: calc(100vh - 80px); border-radius: 0; border-left: none; border-right: none; }
  .lc-app.lc-show-thread .lc-side { display: none; }
  .lc-app:not(.lc-show-thread) .lc-main { display: none; }
}

/* ANIMATIONS */
@keyframes lc-spin { to { transform: rotate(360deg); } }
.lc-send svg.is-spin { animation: lc-spin .7s linear infinite; }
.lc-bubble.is-failed { opacity: .65; border: 1.5px dashed var(--red) !important; }
</style>

<div class="lc-wrap">
  <div class="lc-app <?= $activeConvId > 0 ? 'lc-show-thread' : '' ?>">

    <!-- ═══ SIDEBAR ═══ -->
    <aside class="lc-side">
      <header class="lc-side-head">
        <h2>Mensagens</h2>
        <?php if ($conversations): ?><span><?= count($conversations) ?> conversas</span><?php endif; ?>
      </header>
      <div class="lc-side-list">
        <?php if ($conversations): ?>
          <?php foreach ($conversations as $conv):
            $isActive = (int)$conv['id_conversa'] === $activeConvId;
            $pm = $conv['ultima_msg'] ?? '';
            if ($pm !== '' && $pm[0] === '{') {
                $pd = json_decode($pm, true);
                $pm = match($pd['kind'] ?? '') {
                    'contexto_produto', 'novo_contexto' => '📦 '.mb_strimwidth($pd['titulo'] ?? 'Produto', 0, 30, '…'),
                    'proposta'           => '💰 Proposta: '.number_format((float)($pd['preco']??0),2,',','.').' €',
                    'proposta_resposta'  => ($pd['estado']==='aceite' ? '✅ Proposta aceite' : '❌ Proposta recusada'),
                    'pagamento_efetuado' => '💳 Pagamento efetuado',
                    default              => 'Mensagem do sistema',
                };
            }
          ?>
            <a href="/PAP/mensagens.php?conversa=<?= (int)$conv['id_conversa'] ?>"
               class="lc-conv <?= $isActive ? 'is-active' : '' ?>">
              <div class="lc-conv-ava">
                <?php if (!empty($conv['outro_foto'])): ?>
                  <img src="<?= esc($conv['outro_foto']) ?>" alt="">
                <?php else: ?>
                  <?= esc(strtoupper(mb_substr($conv['outro_nome'], 0, 1))) ?>
                <?php endif; ?>
              </div>
              <div class="lc-conv-body">
                <div class="lc-conv-name">
                  <strong><?= esc($conv['outro_nome']) ?></strong>
                  <time><?= format_relative_time($conv['ultima_em'] ?? null) ?></time>
                </div>
                <?php if (!empty($conv['produto_titulo'])): ?>
                  <span class="lc-conv-prod">📦 <?= esc(mb_strimwidth($conv['produto_titulo'], 0, 26, '…')) ?></span>
                <?php endif; ?>
                <div class="lc-conv-prev-line">
                  <span class="lc-conv-prev"><?= esc(mb_strimwidth($pm ?: '…', 0, 36, '…')) ?></span>
                  <?php if ((int)$conv['nao_lidas'] > 0): ?>
                    <span class="lc-conv-unread"><?= (int)$conv['nao_lidas'] ?></span>
                  <?php endif; ?>
                </div>
              </div>
            </a>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="lc-side-empty">
            <p style="font-size:.9rem;margin-bottom:8px">Ainda não tens conversas.</p>
            <a href="/PAP/catalogo.php" style="color:var(--teal);font-size:.84rem;font-weight:600;text-decoration:none">Explorar catálogo →</a>
          </div>
        <?php endif; ?>
      </div>
    </aside>

    <!-- ═══ MAIN ═══ -->
    <section class="lc-main">
      <?php if ($activeConvId > 0 && $activeConvInfo): ?>

        <!-- HEAD -->
        <header class="lc-main-head">
          <div class="lc-conv-ava">
            <?php if (!empty($activeConvInfo['outro_foto'])): ?>
              <img src="<?= esc($activeConvInfo['outro_foto']) ?>" alt="">
            <?php else: ?>
              <?= esc(strtoupper(mb_substr($activeConvInfo['outro_nome'], 0, 1))) ?>
            <?php endif; ?>
          </div>
          <div class="lc-main-head-info">
            <strong><?= esc($activeConvInfo['outro_nome']) ?></strong>
            <?php if ($contextProduct): ?>
              <a href="/PAP/produto.php?id=<?= (int)$contextProduct['id_produto'] ?>">
                📦 <?= esc(mb_strimwidth($contextProduct['titulo'], 0, 40, '…')) ?> — <?= format_price($contextProduct['preco'], $contextProduct['moeda'] ?? 'EUR') ?>
              </a>
            <?php elseif (!empty($activeConvInfo['produto_titulo'])): ?>
              <a href="/PAP/produto.php?id=<?= (int)$activeConvInfo['id_produto'] ?>">
                📦 <?= esc($activeConvInfo['produto_titulo']) ?>
              </a>
            <?php endif; ?>
          </div>
          <div class="lc-main-head-actions">
            <?php if ($isBuyer && $headerProduct): ?>
              <button onclick="togglePropPanel()" class="btn-g" style="font-size:.8rem;padding:8px 14px">
                💰 <?= $activeProposta && $activeProposta['estado']==='pendente' ? 'Nova proposta' : 'Propor compra' ?>
              </button>
            <?php endif; ?>
            <?php if ($isBuyer && $activeProposta && $activeProposta['estado']==='pendente'): ?>
              <span class="lc-prop-pending-tag">⏳ Proposta pendente</span>
            <?php elseif ($isSeller && $activeProposta && $activeProposta['estado']==='pendente'): ?>
              <span class="lc-prop-pending-tag">⏳ Por responder</span>
            <?php endif; ?>
            <a href="/PAP/perfil.php?id=<?= (int)$activeConvInfo['outro_id'] ?>" class="btn-g" style="font-size:.8rem;padding:8px 14px">Ver perfil</a>
          </div>
        </header>

        <!-- PROPOSAL PANEL — disponível sempre que sou comprador e há produto na conversa -->
        <?php if ($isBuyer && $headerProduct): ?>
        <div class="lc-proppanel" id="lc-proppanel">
          <label for="lc-proppreco">Preço a propor (€):</label>
          <input type="number" id="lc-proppreco" min="0.01" step="0.01"
                 value="<?= number_format((float)($contextProduct['preco'] ?? $headerProduct['preco'] ?? 0), 2, '.', '') ?>"
                 placeholder="0.00">
          <button class="lc-pp-send" onclick="enviarProposta()">Enviar proposta</button>
          <button class="lc-pp-cancel" onclick="togglePropPanel()">Cancelar</button>
          <small>Se já tens uma proposta pendente para este produto, esta substitui a anterior.</small>
        </div>
        <?php endif; ?>

        <!-- FEED -->
        <div class="lc-feed" id="lc-feed">
          <?php if ($messages):
            $prevDate = null;
            foreach ($messages as $msg):
              $isMine  = (int)$msg['id_remetente'] === $me;
              $msgDate = (new DateTimeImmutable($msg['criado_em']))->format('d/m/Y');
              if ($msgDate !== $prevDate) {
                  echo '<div class="lc-day">'.esc($msgDate).'</div>';
                  $prevDate = $msgDate;
              }
              if ($msg['tipo'] === 'sistema') {
                  $sysData = json_decode($msg['mensagem'], true) ?? [];
                  $html = render_sistema($sysData, $propostas, $isSeller, $isBuyer, $headerProduct, $db);
                  if ($html !== '') {
                      echo '<div class="lc-sys">' . $html . '</div>';
                  }
                  continue;
              }
              $attachments = $messageAttachments[(int)$msg['id_mensagem']] ?? [];
          ?>
            <div class="lc-row <?= $isMine ? 'is-mine' : 'is-they' ?>">
              <?php if (!$isMine): ?>
                <div class="lc-ava">
                  <?php if (!empty($msg['foto_perfil'])): ?>
                    <img src="<?= esc($msg['foto_perfil']) ?>" alt="">
                  <?php else: ?>
                    <?= esc(strtoupper(mb_substr($msg['nome'], 0, 1))) ?>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
              <div class="lc-content">
                <div class="lc-bubble <?= $isMine ? 'is-mine' : 'is-they' ?>">
                  <?php if (trim((string)$msg['mensagem']) !== ''): ?>
                    <div class="lc-msg-text"><?= esc($msg['mensagem']) ?></div>
                  <?php endif; ?>
                  <?= render_chat_attachments($attachments) ?>
                </div>
                <span class="lc-time"><?= format_datetime($msg['criado_em'], 'H:i') ?></span>
              </div>
            </div>
          <?php endforeach; else: ?>
            <div class="lc-empty">
              <div class="lc-empty-inner">
                <div style="font-size:2.5rem;margin-bottom:12px">💬</div>
                <p>Começa a conversa enviando uma mensagem.</p>
              </div>
            </div>
          <?php endif; ?>
          <div id="lc-bottom"></div>
        </div>

        <!-- INPUT -->
        <div class="lc-input-wrap">
          <div class="lc-input">
            <textarea id="lc-ta" placeholder="Escreve uma mensagem… (Shift+Enter para nova linha)" rows="1" maxlength="2000"></textarea>
            <button type="button" id="lc-file-btn" class="lc-attach-btn" aria-label="Anexar ficheiros">
              <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M21 11.5 12.1 20.4a6 6 0 0 1-8.5-8.5l9.2-9.2a4 4 0 0 1 5.7 5.7L9.1 17.8a2 2 0 0 1-2.8-2.8l8.7-8.7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
              </svg>
            </button>
            <input type="file" id="lc-file-input" multiple
                   accept="image/jpeg,image/png,image/webp,image/gif,application/pdf,text/plain,text/csv,.csv,.zip,.docx,.xlsx"
                   style="display:none">
            <button type="button" id="lc-send-btn" class="lc-send" aria-label="Enviar mensagem">
              <svg id="lc-send-icon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M22 2 11 13M22 2l-7 20-4-9-9-4 20-7z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
              </svg>
            </button>
          </div>
          <div class="lc-file-list" id="lc-file-list"></div>
          <div class="lc-counter" id="lc-counter">0 / 2000</div>
        </div>

      <?php else: ?>
        <div class="lc-empty">
          <div class="lc-empty-inner">
            <div style="font-size:3rem;margin-bottom:14px">✉️</div>
            <h3>As tuas mensagens</h3>
            <p>Seleciona uma conversa à esquerda ou contacta um vendedor a partir de um produto.</p>
            <a href="/PAP/catalogo.php" class="btn-p" style="display:inline-flex">Explorar catálogo</a>
          </div>
        </div>
      <?php endif; ?>
    </section>

  </div>
</div>

<script>
const convId   = <?= $activeConvId ?>;
const productId = <?= (int)($headerProduct['id_produto'] ?? 0) ?>;
const feed     = document.getElementById('lc-feed');
const ta       = document.getElementById('lc-ta');
const sendBtn  = document.getElementById('lc-send-btn');
const counter  = document.getElementById('lc-counter');
const sendIcon = document.getElementById('lc-send-icon');
const fileBtn  = document.getElementById('lc-file-btn');
const fileInput = document.getElementById('lc-file-input');
const fileList = document.getElementById('lc-file-list');
let lastMsgId  = <?= $lastMsgId ?>;
let sending    = false;
let polling    = true;

// Auto-scroll inicial até ao fim
if (feed) feed.scrollTop = feed.scrollHeight;

// ── Helpers ───────────────────────────────────────────────────────
function escHtml(s) {
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
function now() {
    return new Date().toLocaleTimeString('pt-PT', { hour: '2-digit', minute: '2-digit' });
}
function smoothReload() {
    document.body.style.transition = 'opacity .2s';
    document.body.style.opacity = '0';
    setTimeout(() => location.reload(), 200);
}
function formatBytes(bytes) {
    if (!bytes) return '';
    if (bytes >= 1048576) return (bytes / 1048576).toFixed(1).replace('.', ',') + ' MB';
    if (bytes >= 1024) return (bytes / 1024).toFixed(1).replace('.', ',') + ' KB';
    return bytes + ' B';
}
function selectedFiles() {
    return fileInput?.files ? Array.from(fileInput.files) : [];
}
function updateFileList() {
    if (!fileList) return;
    const files = selectedFiles();
    fileList.innerHTML = files.map(f => `<span class="lc-file-chip">${escHtml(f.name)}${f.size ? ' · ' + escHtml(formatBytes(f.size)) : ''}</span>`).join('');
    fileList.classList.toggle('is-open', files.length > 0);
}
fileBtn?.addEventListener('click', () => fileInput?.click());
fileInput?.addEventListener('change', updateFileList);

// ── Contador de caracteres ────────────────────────────────────────
function updateCounter() {
    if (!counter || !ta) return;
    const n = ta.value.length;
    counter.textContent = n + ' / 2000';
    counter.className = 'lc-counter' + (n > 1900 ? ' is-over' : n > 1700 ? ' is-warn' : '');
}

// ── Textarea auto-resize (com fallback para browsers sem field-sizing) ──
const hasFieldSizing = (window.CSS && CSS.supports && CSS.supports('field-sizing', 'content'));
function growTa() {
    if (!ta || hasFieldSizing) return;
    ta.style.height = 'auto';
    ta.style.height = Math.min(ta.scrollHeight, 160) + 'px';
}
if (ta) {
    ta.addEventListener('input', () => { growTa(); updateCounter(); });
    growTa();
    updateCounter();
}

// ── Botão de envio: spinner ───────────────────────────────────────
function setSending(on) {
    sending = on;
    if (!sendBtn) return;
    sendBtn.disabled = on;
    sendIcon?.classList.toggle('is-spin', on);
}

// ── Enviar mensagem ───────────────────────────────────────────────
async function sendMsg() {
    if (sending || !convId) return;
    const texto = ta?.value?.trim();
    const files = selectedFiles();
    if (!texto && files.length === 0) return;

    ta.value = '';
    if (fileInput) fileInput.disabled = true;
    growTa();
    updateCounter();

    const pendingAttachments = files.map(f => ({
        nome: f.name,
        tamanho_fmt: formatBytes(f.size),
        mime: f.type,
        is_image: f.type.startsWith('image/'),
        pending: true
    }));
    const tmp = appendMsg({ meu: true, texto, anexos: pendingAttachments, hora: now(), foto: '', inicial: '' }, true);
    setSending(true);

    const fd = new FormData();
    fd.append('conversa', convId);
    fd.append('texto', texto);
    files.forEach(file => fd.append('anexos[]', file));

    try {
        const res  = await fetch('/PAP/api/msgs_send.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (data.ok) {
            lastMsgId = Math.max(lastMsgId, data.msg.id);
            if (fileInput) {
                fileInput.value = '';
                fileInput.disabled = false;
                updateFileList();
            }
            if (tmp) {
                tmp.style.opacity = '1';
                const bubble = tmp.querySelector('.lc-bubble');
                if (bubble) bubble.innerHTML = renderMsgContent(data.msg);
                const t = tmp.querySelector('.lc-time');
                if (t) t.textContent = data.msg.hora || now();
            }
        } else {
            if (data.err) alert(data.err);
            markFailed(tmp);
        }
    } catch {
        markFailed(tmp);
    } finally {
        setSending(false);
        if (fileInput) fileInput.disabled = false;
        ta?.focus();
    }
}
function markFailed(div) {
    if (!div) return;
    div.style.opacity = '1';
    div.querySelector('.lc-bubble')?.classList.add('is-failed');
}
sendBtn?.addEventListener('click', sendMsg);
ta?.addEventListener('keydown', e => {
    if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMsg(); }
});

// ── Append mensagem ao feed ───────────────────────────────────────
function renderAttachments(anexos = []) {
    if (!anexos.length) return '';
    return `<div class="lc-attachments">` + anexos.map(att => {
        const name = escHtml(att.nome || 'Anexo');
        const size = att.tamanho_fmt ? `<small>${escHtml(att.tamanho_fmt)}</small>` : '';
        if (att.pending) {
            return `<div class="lc-att lc-att-file"><span class="lc-att-ic">📎</span><span><strong>${name}</strong>${size}</span></div>`;
        }
        const id = Number(att.id || 0);
        const download = id > 0 ? `/PAP/api/msg_attachment.php?id=${id}` : '#';
        const view = id > 0 ? `/PAP/api/msg_attachment.php?id=${id}&view=1` : download;
        if (att.is_image) {
            return `<a class="lc-att lc-att-img" href="${download}" download><img src="${view}" alt="${name}"><span><strong>${name}</strong>${size}</span></a>`;
        }
        return `<a class="lc-att lc-att-file" href="${download}" download><span class="lc-att-ic">📎</span><span><strong>${name}</strong>${size}</span></a>`;
    }).join('') + `</div>`;
}
function renderMsgContent(msg) {
    const text = msg.texto ? `<div class="lc-msg-text">${escHtml(msg.texto)}</div>` : '';
    return text + renderAttachments(msg.anexos || []);
}
function appendMsg(msg, pending = false) {
    const bottom = document.getElementById('lc-bottom');
    if (!bottom) return null;

    const row = document.createElement('div');
    row.className = 'lc-row ' + (msg.meu ? 'is-mine' : 'is-they');
    if (pending) row.style.opacity = '.7';
    row.style.transition = 'opacity .2s';

    const ava = msg.meu ? '' :
        `<div class="lc-ava">${msg.foto ? `<img src="${escHtml(msg.foto)}" alt="">` : escHtml(msg.inicial)}</div>`;

    row.innerHTML = ava + `
        <div class="lc-content">
          <div class="lc-bubble ${msg.meu ? 'is-mine' : 'is-they'}">${renderMsgContent(msg)}</div>
          <span class="lc-time">${msg.hora}</span>
        </div>`;

    bottom.before(row);
    feed.scrollTop = feed.scrollHeight;
    return row;
}

// ── Polling de novas mensagens ────────────────────────────────────
document.addEventListener('visibilitychange', () => { polling = !document.hidden; });
async function pollMsgs() {
    if (!convId || !polling) return;
    try {
        const res  = await fetch(`/PAP/api/msgs_poll.php?conversa=${convId}&since=${lastMsgId}`);
        const data = await res.json();
        if (typeof window.loonaUpdateMessageBadge === 'function' && data.mensagens_nao_lidas !== undefined) {
            window.loonaUpdateMessageBadge(data.mensagens_nao_lidas);
        }
        if (!data.msgs?.length) return;
        let hasSystem = false;
        for (const m of data.msgs) {
            lastMsgId = Math.max(lastMsgId, m.id);
            if (m.tipo === 'sistema') { hasSystem = true; continue; }
            if (!m.meu) appendMsg(m);
        }
        if (hasSystem) smoothReload();
    } catch {}
}
if (convId) setInterval(pollMsgs, 2500);

// ── Painel de proposta ────────────────────────────────────────────
function togglePropPanel() {
    document.getElementById('lc-proppanel')?.classList.toggle('is-open');
}
async function enviarProposta() {
    const input = document.getElementById('lc-proppreco');
    const preco = parseFloat(input?.value || '0');
    if (!preco || preco <= 0) { alert('Insere um preço válido.'); return; }
    const fd = new FormData();
    fd.append('acao', 'criar'); fd.append('conversa', convId); fd.append('preco', preco);
    if (productId > 0) fd.append('produto', productId);
    try {
        const data = await (await fetch('/PAP/api/proposta.php', { method: 'POST', body: fd })).json();
        if (data.ok) smoothReload(); else alert(data.err || 'Erro ao enviar proposta.');
    } catch { alert('Erro de rede.'); }
}
async function responderProposta(idProposta, acao) {
    if (!confirm(acao === 'aceitar' ? 'Aceitar esta proposta?' : 'Recusar esta proposta?')) return;
    const fd = new FormData();
    fd.append('acao', acao); fd.append('id_proposta', idProposta); fd.append('conversa', convId);
    try {
        const data = await (await fetch('/PAP/api/proposta.php', { method: 'POST', body: fd })).json();
        if (data.ok) smoothReload(); else alert(data.err || 'Erro.');
    } catch { alert('Erro de rede.'); }
}

// ── Timers de proposta aceite (48h) ───────────────────────────────
(function () {
    function tickTimer(el) {
        var raw = el.dataset.deadline;
        if (!raw) return;
        var deadline = new Date(raw.replace(' ', 'T')).getTime();
        var diff = deadline - Date.now();
        var prefix = el.classList.contains('lc-pp-deadline-sm') ? 'Tempo restante: ' : '⏱ ';
        if (diff <= 0) {
            el.textContent = prefix + 'expirou';
            el.style.color = '#b91c1c';
            return;
        }
        var h = Math.floor(diff / 3600000);
        var m = Math.floor((diff % 3600000) / 60000);
        var s = Math.floor((diff % 60000) / 1000);
        var parts = [];
        if (h > 0) parts.push(h + 'h');
        parts.push(String(m).padStart(2,'0') + 'm');
        if (h < 1) parts.push(String(s).padStart(2,'0') + 's');
        el.textContent = prefix + parts.join(' ') + ' restantes';
    }
    function startAll() {
        document.querySelectorAll('.lc-pp-deadline[data-deadline]').forEach(function (el) {
            tickTimer(el);
        });
    }
    startAll();
    setInterval(startAll, 1000);
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
