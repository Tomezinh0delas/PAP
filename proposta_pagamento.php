<?php
/**
 * OBJETIVO: Página de pagamento de uma proposta aceite.
 * Mostra timer de 48h, detalhes da proposta e seleção de método de pagamento.
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/app.php';
require_login();

$me = current_user_id();
$idProp = (int)($_GET['id'] ?? 0);
if ($idProp <= 0) { header('Location: /PAP/mensagens.php'); exit; }

// ── Carregar proposta ─────────────────────────────────────────────
$prop = null;
if ($db) {
    $st = $db->prepare(
        'SELECT pp.*, p.titulo AS produto_titulo, p.moeda,
                (SELECT url_imagem
                   FROM produto_imagens
                  WHERE id_produto = pp.id_produto
                  ORDER BY ordem ASC, id_imagem ASC
                  LIMIT 1) AS url_imagem,
                uv.nome AS vendedor_nome, uv.username AS vendedor_username, uv.id_utilizador AS id_vendedor
         FROM propostas pp
         LEFT JOIN produtos p ON p.id_produto = pp.id_produto
         LEFT JOIN utilizadores uv ON uv.id_utilizador = pp.id_vendedor
         WHERE pp.id_proposta = ? LIMIT 1'
    );
    $st->bind_param('i', $idProp);
    $st->execute();
    $prop = $st->get_result()->fetch_assoc() ?: null;
}

if (!$prop) { http_response_code(404); echo 'Proposta não encontrada.'; exit; }
try {
    $snapSt = $db->prepare(
        "SELECT mensagem
           FROM mensagens
          WHERE id_conversa = ?
            AND tipo = 'sistema'
            AND JSON_UNQUOTE(JSON_EXTRACT(mensagem,'$.kind')) = 'proposta'
            AND JSON_UNQUOTE(JSON_EXTRACT(mensagem,'$.id_proposta')) = ?
          ORDER BY id_mensagem DESC
          LIMIT 1"
    );
    $idPropStr = (string)$idProp;
    $convForSnap = (int)$prop['id_conversa'];
    $snapSt->bind_param('is', $convForSnap, $idPropStr);
    $snapSt->execute();
    $snap = json_decode((string)($snapSt->get_result()->fetch_assoc()['mensagem'] ?? ''), true);
    if (is_array($snap)) {
        if (array_key_exists('produto_titulo', $snap)) $prop['produto_titulo'] = $snap['produto_titulo'];
        if (array_key_exists('produto_moeda', $snap))  $prop['moeda'] = $snap['produto_moeda'];
        if (array_key_exists('produto_imagem', $snap)) $prop['url_imagem'] = $snap['produto_imagem'];
    }
} catch (Throwable) {}
if ((int)$prop['id_comprador'] !== $me) {
    http_response_code(403);
    echo 'Apenas o comprador pode aceder a esta página.';
    exit;
}
$minorPagamentoBlock = user_action_block_reason($db, $me, 'pagamento');

// ── Marcar como expirada se passou de 48h ─────────────────────────
$expirou = false;
if ($prop['estado'] === 'aceite' && !empty($prop['prazo_pagamento'])) {
    $agora = new DateTime();
    $prazo = new DateTime($prop['prazo_pagamento']);
    if ($agora > $prazo) {
        $expirou = true;
        $up = $db->prepare("UPDATE propostas SET estado='expirada' WHERE id_proposta=?");
        $up->bind_param('i', $idProp);
        $up->execute();
        $prop['estado'] = 'expirada';
    }
}

// ── Processar pagamento (POST) ────────────────────────────────────
$flashOk = '';
$flashErr = '';
$metodos = [
    'paypal'      => 'PayPal',
    'cartao'      => 'Cartão',
    'mbway'       => 'MB Way',
    'multibanco'  => 'Referência Multibanco',
    'skrill'      => 'Skrill',
    'paysafe'     => 'Paysafe',
    'cripto'      => 'Criptomoeda',
];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $prop['estado'] === 'aceite') {
    $metodo = trim((string)($_POST['metodo'] ?? ''));
    if ($minorPagamentoBlock !== null) {
        $flashErr = $minorPagamentoBlock;
    } elseif (!isset($metodos[$metodo])) {
        $flashErr = 'Escolhe um método de pagamento válido.';
    } else {
        try {
            $db->begin_transaction();
            if (!empty($prop['id_produto'])) {
                $idProdCheck = (int)$prop['id_produto'];
                $sold = $db->prepare("UPDATE produtos SET estado_anuncio='vendido' WHERE id_produto=? AND estado_anuncio='ativo'");
                $sold->bind_param('i', $idProdCheck);
                $sold->execute();
                if ($sold->affected_rows <= 0) {
                    $db->rollback();
                    $flashErr = 'Este produto ja nao esta disponivel.';
                    throw new RuntimeException('produto_indisponivel');
                }
            }

            $upd = $db->prepare(
                "UPDATE propostas SET estado='pago', metodo_pagamento=?, pago_em=NOW()
                  WHERE id_proposta=? AND estado='aceite'"
            );
            $upd->bind_param('si', $metodo, $idProp);
            $upd->execute();

            if ($upd->affected_rows > 0) {
                // Mensagem de sistema na conversa
                $convId = (int)$prop['id_conversa'];
                $json = json_encode([
                    'kind'        => 'pagamento_efetuado',
                    'id_proposta' => $idProp,
                    'metodo'      => $metodos[$metodo],
                    'preco'       => (float)$prop['preco_proposto'],
                ], JSON_UNESCAPED_UNICODE);
                $tipo = 'sistema';
                $ins = $db->prepare('INSERT INTO mensagens (id_conversa, id_remetente, tipo, mensagem) VALUES (?,?,?,?)');
                $ins->bind_param('iiss', $convId, $me, $tipo, $json);
                $ins->execute();

                // RESET do contexto do produto na conversa:
                // depois da compra, a conversa fica "limpa" — sem header,
                // sem botão de proposta, sem cálculos sobre o produto.
                // O comprador só volta a personalizar a conversa se clicar
                // em "Contactar" a partir de outro produto.
                $updC = $db->prepare(
                    "UPDATE conversas
                        SET id_produto = NULL,
                            ultima_mensagem_em = NOW()
                      WHERE id_conversa = ?"
                );
                $updC->bind_param('i', $convId);
                $updC->execute();

                create_notification(
                    $db,
                    (int)$prop['id_vendedor'],
                    'pagamento',
                    'Pagamento recebido para ' . ($prop['produto_titulo'] ?? 'produto'),
                    $convId,
                    !empty($prop['id_produto']) ? (int)$prop['id_produto'] : null
                );
                if (!empty($prop['id_produto'])) {
                    notify_product_favorited_sold(
                        $db,
                        (int)$prop['id_produto'],
                        (string)($prop['produto_titulo'] ?? 'produto'),
                        [$me, (int)$prop['id_vendedor']]
                    );
                }
                $db->commit();
                gamification_sync_user($db, $me);
                gamification_sync_user($db, (int)$prop['id_vendedor']);
                header('Location: /PAP/proposta_pagamento.php?id=' . $idProp . '&pago=1');
                exit;
            } else {
                $db->rollback();
                $flashErr = 'Não foi possível processar o pagamento (já paga ou expirada).';
            }
        } catch (Throwable $e) {
            try { $db->rollback(); } catch (Throwable) {}
            if ($flashErr === '') {
                $flashErr = 'Erro ao processar o pagamento.';
            }
        }
    }
}

$pagoFlash = isset($_GET['pago']);

$pageTitle = 'Pagamento da proposta';
$bodyClass = 'pg-proposta';
require_once __DIR__ . '/includes/header.php';
?>
<style>
  .pp-wrap {
    max-width: 760px; margin: 40px auto; padding: 0 24px 60px;
    display: flex; flex-direction: column; gap: 24px;
  }
  .pp-hd h1 { margin: 0 0 6px; font-size: 28px; }
  .pp-hd p  { margin: 0; color: var(--muted); }

  .pp-product-card {
    display: flex; gap: 18px; align-items: center;
    background: var(--card); border: 1px solid var(--border);
    border-radius: 18px; padding: 18px;
  }
  .pp-thumb {
    width: 96px; height: 96px; border-radius: 14px;
    background: var(--bg-2); overflow: hidden; flex-shrink: 0;
    display: grid; place-items: center;
  }
  .pp-thumb img { width:100%; height:100%; object-fit: cover; }
  .pp-info { flex: 1; min-width: 0; }
  .pp-info h3 { margin: 0 0 6px; font-size: 18px; }
  .pp-info p  { margin: 0; color: var(--muted); font-size: 14px; }
  .pp-price-big {
    font-size: 28px; font-weight: 700; color: var(--accent); margin-top: 6px;
  }

  /* Timer card */
  .pp-timer-card {
    background: linear-gradient(135deg, #fff7e6, #fff1d4);
    border: 1px solid #f6b04c40;
    border-radius: 18px; padding: 22px;
    display: flex; align-items: center; justify-content: space-between;
    gap: 14px; flex-wrap: wrap;
  }
  [data-theme="dark"] .pp-timer-card {
    background: linear-gradient(135deg, rgba(246,176,76,.12), rgba(246,176,76,.06));
  }
  .pp-timer-card.is-expired {
    background: linear-gradient(135deg, rgba(224,80,80,.12), rgba(224,80,80,.06));
    border-color: rgba(224,80,80,.4);
  }
  .pp-timer-card.is-paid {
    background: linear-gradient(135deg, rgba(34,181,115,.14), rgba(34,181,115,.06));
    border-color: rgba(34,181,115,.4);
  }
  .pp-timer-label { font-size: 13px; color: var(--muted); margin: 0 0 6px; font-weight: 600; }
  .pp-timer { font-size: 36px; font-weight: 700; letter-spacing: -.02em; color: var(--fg); font-variant-numeric: tabular-nums; }

  /* Métodos */
  .pp-methods {
    display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr));
    gap: 10px;
  }
  .pp-method {
    position: relative;
    padding: 16px 14px; border: 1.5px solid var(--border);
    border-radius: 14px; cursor: pointer;
    background: var(--card);
    display: flex; flex-direction: column; align-items: center; gap: 8px;
    transition: border-color .18s, box-shadow .18s, transform .12s;
    text-align: center; font-weight: 600; font-size: 14px; color: var(--fg);
  }
  .pp-method:hover { border-color: var(--accent); transform: translateY(-1px); }
  .pp-method input { position: absolute; opacity: 0; pointer-events: none; }
  .pp-method.is-active {
    border-color: var(--accent);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 18%, transparent);
    background: color-mix(in srgb, var(--accent) 6%, var(--card));
  }
  .pp-method .pp-method-ic { font-size: 24px; }

  .pp-pay-btn {
    width: 100%; padding: 14px; border-radius: 12px;
    background: var(--fg); color: var(--bg-1); border: none;
    font-size: 15px; font-weight: 700; cursor: pointer;
  }
  .pp-pay-btn:disabled { opacity: .5; cursor: not-allowed; }

  .pp-alert {
    padding: 12px 16px; border-radius: 12px; font-size: 14px; font-weight: 500;
  }
  .pp-alert-ok  { background: rgba(34,181,115,.12); color: #047857; border: 1px solid rgba(34,181,115,.3); }
  .pp-alert-err { background: rgba(224,80,80,.10); color: #b91c1c; border: 1px solid rgba(224,80,80,.30); }
</style>

<div class="pp-wrap">
  <div class="pp-hd">
    <h1>Pagamento da proposta</h1>
    <p>Conclui a compra para finalizar o negócio com o vendedor.</p>
  </div>

  <?php if ($pagoFlash): ?>
    <div class="pp-alert pp-alert-ok">✓ Pagamento efetuado com sucesso! O vendedor foi notificado.</div>
  <?php endif; ?>
  <?php if ($flashErr): ?>
    <div class="pp-alert pp-alert-err"><?= esc($flashErr) ?></div>
  <?php endif; ?>

  <!-- Produto -->
  <div class="pp-product-card">
    <div class="pp-thumb">
      <?php if (!empty($prop['url_imagem'])): ?>
        <img src="<?= esc($prop['url_imagem']) ?>" alt="">
      <?php else: ?>
        <span style="font-size:32px;color:var(--muted)">📦</span>
      <?php endif; ?>
    </div>
    <div class="pp-info">
      <h3><?= esc($prop['produto_titulo'] ?? 'Produto') ?></h3>
      <p>Vendedor: <a href="/PAP/perfil.php?id=<?= (int)$prop['id_vendedor'] ?>" style="color:var(--accent);text-decoration:none">@<?= esc($prop['vendedor_nome'] ?? '') ?></a></p>
      <div class="pp-price-big"><?= format_price((float)$prop['preco_proposto'], $prop['moeda'] ?? 'EUR') ?></div>
    </div>
  </div>

  <!-- Timer / Estado -->
  <?php if ($prop['estado'] === 'aceite' && !empty($prop['prazo_pagamento'])): ?>
    <div class="pp-timer-card" id="ppTimerCard">
      <div>
        <p class="pp-timer-label">Tempo restante para pagar</p>
        <div class="pp-timer" id="ppTimer" data-deadline="<?= esc($prop['prazo_pagamento']) ?>">--:--:--</div>
      </div>
      <div style="text-align:right">
        <p class="pp-timer-label">Prazo</p>
        <strong><?= date('d/m/Y H:i', strtotime($prop['prazo_pagamento'])) ?></strong>
      </div>
    </div>
  <?php elseif ($prop['estado'] === 'pago'): ?>
    <div class="pp-timer-card is-paid">
      <div>
        <p class="pp-timer-label">Estado</p>
        <strong style="font-size:18px">✓ Pago via <?= esc($metodos[$prop['metodo_pagamento']] ?? $prop['metodo_pagamento']) ?></strong>
      </div>
      <div style="text-align:right">
        <p class="pp-timer-label">Pago em</p>
        <strong><?= !empty($prop['pago_em']) ? date('d/m/Y H:i', strtotime($prop['pago_em'])) : '—' ?></strong>
      </div>
    </div>
  <?php elseif ($prop['estado'] === 'expirada'): ?>
    <div class="pp-timer-card is-expired">
      <div>
        <p class="pp-timer-label">Estado</p>
        <strong style="font-size:18px;color:#b91c1c">✗ Proposta expirada</strong>
        <p class="pp-timer-label" style="margin-top:6px">Não pagaste dentro do prazo de 48h.</p>
      </div>
    </div>
  <?php else: ?>
    <div class="pp-alert pp-alert-err">Esta proposta está no estado "<?= esc($prop['estado']) ?>" e não pode ser paga.</div>
  <?php endif; ?>

  <!-- Método de pagamento -->
  <?php if ($prop['estado'] === 'aceite'): ?>
    <form method="post" id="ppPayForm">
      <h2 style="margin:0 0 14px;font-size:18px">Método de pagamento</h2>
      <?php if ($minorPagamentoBlock !== null): ?>
        <div class="pp-alert pp-alert-err"><?= esc($minorPagamentoBlock) ?></div>
      <?php endif; ?>
      <div class="pp-methods">
        <?php foreach ($metodos as $val => $label):
          $ic = match($val) {
              'paypal'     => '🅿️',
              'cartao'     => '💳',
              'mbway'      => '📱',
              'multibanco' => '🏦',
              'skrill'     => 'S',
              'paysafe'    => '🔐',
              'cripto'     => '₿',
              default      => '•',
          }; ?>
          <label class="pp-method">
            <input type="radio" name="metodo" value="<?= esc($val) ?>" required>
            <span class="pp-method-ic"><?= $ic ?></span>
            <span><?= esc($label) ?></span>
          </label>
        <?php endforeach; ?>
      </div>
      <button type="submit" class="pp-pay-btn" id="ppPayBtn" style="margin-top:18px" disabled data-minor-block="<?= $minorPagamentoBlock !== null ? '1' : '0' ?>">
        <?= $minorPagamentoBlock !== null ? 'Pagamento bloqueado' : 'Pagar ' . format_price((float)$prop['preco_proposto'], $prop['moeda'] ?? 'EUR') ?>
      </button>
    </form>
  <?php endif; ?>

  <p style="text-align:center"><a href="/PAP/mensagens.php?conversa=<?= (int)$prop['id_conversa'] ?>" style="color:var(--muted)">← Voltar à conversa</a></p>
</div>

<script>
(function(){
  // Timer
  var timer = document.getElementById('ppTimer');
  var card  = document.getElementById('ppTimerCard');
  if (timer) {
    var deadline = new Date(timer.dataset.deadline.replace(' ', 'T')).getTime();
    function tick() {
      var diff = deadline - Date.now();
      if (diff <= 0) {
        timer.textContent = 'EXPIRADO';
        card.classList.add('is-expired');
        var btn = document.getElementById('ppPayBtn');
        if (btn) btn.disabled = true;
        clearInterval(iv);
        return;
      }
      var h = Math.floor(diff / 3600000);
      var m = Math.floor((diff % 3600000) / 60000);
      var s = Math.floor((diff % 60000) / 1000);
      timer.textContent = String(h).padStart(2,'0') + ':' +
                          String(m).padStart(2,'0') + ':' +
                          String(s).padStart(2,'0');
    }
    tick();
    var iv = setInterval(tick, 1000);
  }

  // Métodos: ativar visualmente + enable botão
  var methods = document.querySelectorAll('.pp-method input[type=radio]');
  var btn = document.getElementById('ppPayBtn');
  methods.forEach(function (r) {
    r.addEventListener('change', function () {
      document.querySelectorAll('.pp-method').forEach(function (l) { l.classList.remove('is-active'); });
      r.parentElement.classList.add('is-active');
      if (btn && btn.dataset.minorBlock !== '1') btn.disabled = false;
    });
  });
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
