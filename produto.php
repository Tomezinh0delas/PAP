<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/app.php';

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) { header('Location: /PAP/catalogo.php'); exit; }

$viewer      = current_user($db);
$viewerId    = current_user_id();
$isAdminUser = is_admin($db);

// ── Carregar produto ─────────────────────────────────────────────
$product = null;
if ($db) {
    $st = $db->prepare(
        'SELECT p.*, u.nome AS vendedor_nome, u.username AS vendedor_username,
                u.foto_perfil AS vendedor_foto, u.bio AS vendedor_bio,
                u.pais AS vendedor_pais, u.cidade AS vendedor_cidade,
                c.nome AS categoria_nome, m.nome AS marca_nome
         FROM produtos p
         JOIN utilizadores u ON u.id_utilizador = p.id_vendedor
         JOIN categorias c ON c.id_categoria = p.id_categoria
         LEFT JOIN marcas m ON m.id_marca = p.id_marca
         WHERE p.id_produto = ? LIMIT 1'
    );
    $st->bind_param('i', $id);
    $st->execute();
    $product = $st->get_result()->fetch_assoc() ?: null;
}

if (!$product) { http_response_code(404); echo '404 — Produto não encontrado.'; exit; }
if ($product['estado_anuncio'] !== 'ativo' && $viewerId !== (int)$product['id_vendedor'] && !$isAdminUser) {
    http_response_code(403); echo 'Este produto não está disponível.'; exit;
}

// ── Contagem de visualizações ────────────────────────────────────
if ($db && $viewerId !== (int)$product['id_vendedor']) {
    $db->query('UPDATE produtos SET visualizacoes = visualizacoes + 1 WHERE id_produto = ' . $id);
}

// ── Imagens ──────────────────────────────────────────────────────
$images = [];
if ($db) {
    $imgSt = $db->prepare('SELECT url_imagem FROM produto_imagens WHERE id_produto = ? ORDER BY id_imagem ASC');
    $imgSt->bind_param('i', $id);
    $imgSt->execute();
    $images = array_column($imgSt->get_result()->fetch_all(MYSQLI_ASSOC), 'url_imagem');
}

// ── Stats do vendedor ─────────────────────────────────────────────
$sellerId    = (int)$product['id_vendedor'];
$sellerStats = get_seller_stats($db, $sellerId);
$sellerLevel = user_level($sellerStats['total_vendas']);
$minorCompraBlock = is_logged_in() ? user_action_block_reason($db, $viewerId, 'compra') : null;
$sellerLocation = [
    'pais' => $product['vendedor_pais'] ?? '',
    'cidade' => $product['vendedor_cidade'] ?? '',
];
$sellerLocationLabel = user_location_label($sellerLocation);
$shippingEstimate = shipping_estimate_between($viewer, $sellerLocation);

// ── Favorito ──────────────────────────────────────────────────────
$isFav = product_is_favorite($db, $id, $viewerId ?: null);

// ── Contagem total de likes neste produto ─────────────────────────
$likeCount = 0;
if ($db) {
    try {
        $lc = $db->prepare('SELECT COUNT(*) AS c FROM favoritos WHERE id_produto=?');
        $lc->bind_param('i', $id);
        $lc->execute();
        $likeCount = (int)($lc->get_result()->fetch_assoc()['c'] ?? 0);
    } catch (Throwable) {}
}

// ── Ações POST ────────────────────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && is_logged_in()) {
    $action = $_POST['action'] ?? '';

    // Toggle favorito
    if ($action === 'fav' && $db) {
        if ($isFav) {
            $f = $db->prepare('DELETE FROM favoritos WHERE id_utilizador=? AND id_produto=?');
            $f->bind_param('ii', $viewerId, $id);
            $f->execute();
            $isFav = false;
        } else {
            $f = $db->prepare('INSERT IGNORE INTO favoritos (id_utilizador, id_produto) VALUES (?,?)');
            $f->bind_param('ii', $viewerId, $id);
            $f->execute();
            $isFav = true;
        }
    }

    // Denúncia
    if ($action === 'denunciar' && $db) {
        $motivo = trim($_POST['motivo'] ?? '');
        $desc   = trim($_POST['descricao'] ?? '');
        if ($motivo !== '') {
            $den = $db->prepare(
                'INSERT INTO denuncias (id_denunciante, tipo, id_alvo, motivo, descricao)
                 VALUES (?, "produto", ?, ?, ?)'
            );
            $den->bind_param('iiss', $viewerId, $id, $motivo, $desc);
            $den->execute();
            $denounced = true;
        }
    }

    // Comprar agora: abre a conversa e cria proposta pendente pelo preco atual.
    if ($action === 'comprar_agora' && $db && $viewerId !== $sellerId) {
        if ($minorCompraBlock !== null) {
            $buyError = $minorCompraBlock;
        } else {
        try {
            $prodBuySt = $db->prepare(
                'SELECT id_produto, id_vendedor, titulo, preco, moeda, estado_anuncio
                   FROM produtos
                  WHERE id_produto=? LIMIT 1'
            );
            $prodBuySt->bind_param('i', $id);
            $prodBuySt->execute();
            $prodBuy = $prodBuySt->get_result()->fetch_assoc();

            if (!$prodBuy || (int)$prodBuy['id_vendedor'] !== $sellerId || ($prodBuy['estado_anuncio'] ?? '') !== 'ativo') {
                $buyError = 'Este produto ja nao esta disponivel.';
            } else {
                $convId = get_or_create_conversation($db, $viewerId, $sellerId, $id);
                if (!$convId) {
                    $buyError = 'Nao foi possivel iniciar a compra.';
                } else {
                    $imgUrl = null;
                    try {
                        $imgSt = $db->prepare('SELECT url_imagem FROM produto_imagens WHERE id_produto=? ORDER BY ordem ASC, id_imagem ASC LIMIT 1');
                        $imgSt->bind_param('i', $id);
                        $imgSt->execute();
                        $imgUrl = $imgSt->get_result()->fetch_assoc()['url_imagem'] ?? null;
                    } catch (Throwable) {}

                    $cancel = $db->prepare("UPDATE propostas SET estado='cancelada' WHERE id_conversa=? AND id_produto=? AND estado='pendente'");
                    $cancel->bind_param('ii', $convId, $id);
                    $cancel->execute();

                    $precoDireto = (float)$prodBuy['preco'];
                    $ins = $db->prepare(
                        "INSERT INTO propostas
                            (id_conversa, id_comprador, id_vendedor, id_produto, preco_proposto)
                         VALUES (?, ?, ?, ?, ?)"
                    );
                    $ins->bind_param('iiiid', $convId, $viewerId, $sellerId, $id, $precoDireto);
                    $ins->execute();
                    $idProposta = (int)$ins->insert_id;

                    $json = json_encode([
                        'kind'             => 'proposta',
                        'id_proposta'      => $idProposta,
                        'id_produto'       => $id,
                        'id_vendedor'      => $sellerId,
                        'preco'            => $precoDireto,
                        'estado'           => 'pendente',
                        'origem'           => 'comprar_agora',
                        'produto_titulo'   => $prodBuy['titulo'],
                        'produto_preco'    => $precoDireto,
                        'produto_moeda'    => $prodBuy['moeda'] ?? 'EUR',
                        'produto_imagem'   => $imgUrl,
                    ], JSON_UNESCAPED_UNICODE);
                    $tipo = 'sistema';
                    $msg = $db->prepare('INSERT INTO mensagens (id_conversa, id_remetente, tipo, mensagem) VALUES (?,?,?,?)');
                    $msg->bind_param('iiss', $convId, $viewerId, $tipo, $json);
                    $msg->execute();

                    $updC = $db->prepare("UPDATE conversas SET tipo='produto', id_produto=?, ultima_mensagem_em=NOW() WHERE id_conversa=?");
                    $updC->bind_param('ii', $id, $convId);
                    $updC->execute();

                    create_notification($db, $sellerId, 'mensagem', 'Nova proposta direta para ' . $prodBuy['titulo'], $convId, $id);

                    header('Location: /PAP/mensagens.php?conversa=' . $convId);
                    exit;
                }
            }
        } catch (Throwable) {
            $buyError = 'Erro ao iniciar a compra.';
        }
        }
    }

    // Contactar vendedor
    if ($action === 'contactar' && $db && $viewerId !== $sellerId) {
        $convId = get_or_create_conversation($db, $viewerId, $sellerId, $id);
        if ($convId) {
            header("Location: /PAP/mensagens.php?conversa=$convId&produto=$id");
            exit;
        }
    }
}

$cond         = condition_info($product['condicao'] ?? '');
$pageTitle    = esc($product['titulo']);
$bodyClass    = 'pg-produto';
ob_start(); ?>
<div class="pbh">
  <span class="pbh-tag"><?= esc($product['categoria_nome']) ?></span>
  <h1 class="pbh-title prod-banner-title"><?= esc($product['titulo']) ?></h1>
  <p class="pbh-sub"><?= format_price($product['preco'], $product['moeda'] ?? 'EUR') ?></p>
</div>
<?php $bannerContent = ob_get_clean();
require_once __DIR__ . '/includes/header.php'; ?>

<div class="prod-wrap">
  <?php if (isset($denounced)): ?>
    <div class="alert-box alert-s" style="margin-bottom:20px">✓ Denúncia submetida. Obrigado por ajudares a manter a comunidade segura.</div>
  <?php endif; ?>

  <?php if (!empty($buyError)): ?>
    <div class="alert-box alert-e" style="margin-bottom:20px"><?= esc($buyError) ?></div>
  <?php endif; ?>

  <div class="prod-layout">

    <!-- ── GALERIA ── -->
    <div class="prod-gallery">
      <div class="prod-main-img" id="main-img">
        <?php if (!empty($images)): ?>
          <img src="<?= esc($images[0]) ?>" alt="<?= esc($product['titulo']) ?>" id="gallery-main" loading="eager">
        <?php else: ?>
          <div class="prod-noimg">
            <svg viewBox="0 0 64 64" fill="none"><rect x="8" y="14" width="48" height="36" rx="6" stroke="currentColor" stroke-width="1.8"/><circle cx="24" cy="28" r="5" stroke="currentColor" stroke-width="1.8"/><path d="M8 44l14-10 10 8 8-6 14 8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
            <span>Sem imagem</span>
          </div>
        <?php endif; ?>
      </div>

      <?php if (count($images) > 1): ?>
        <div class="prod-thumbs">
          <?php foreach ($images as $idx => $img): ?>
            <div class="prod-thumb <?= $idx === 0 ? 'active' : '' ?>"
                 onclick="setGalleryImg(this,'<?= esc($img) ?>')">
              <img src="<?= esc($img) ?>" alt="" loading="lazy">
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <!-- Partilhar / Favorito rápido (abaixo da galeria) -->
      <?php if ($viewerId !== $sellerId): ?>
        <div class="prod-quick-acts">
          <?php if (is_logged_in()): ?>
            <button type="button" id="prodFavBtn"
                    class="feed-like-btn<?= $isFav ? ' is-liked' : '' ?>"
                    data-produto="<?= (int)$id ?>"
                    style="flex:1;justify-content:center;padding:12px 18px;font-size:14px;">
              <svg viewBox="0 0 24 24" width="20" height="20"
                   fill="<?= $isFav ? '#e0506a' : 'none' ?>" stroke="currentColor" stroke-width="2">
                <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z" stroke-linecap="round" stroke-linejoin="round"/>
              </svg>
              <span id="prodFavLabel"><?= $isFav ? 'Nos favoritos' : 'Adicionar favorito' ?></span>
              <span class="feed-like-count" id="prodLikeCount" style="margin-left:6px;opacity:.85;">·&nbsp;<?= $likeCount ?></span>
            </button>
          <?php else: ?>
            <a href="/PAP/login.php" class="feed-like-btn" style="flex:1;justify-content:center;padding:12px 18px;text-decoration:none;font-size:14px;">
              ♡ Entrar para gostar <?php if ($likeCount > 0): ?>· <?= $likeCount ?><?php endif; ?>
            </a>
          <?php endif; ?>
        </div>
        <script>
        (function(){
          var btn = document.getElementById('prodFavBtn');
          if (!btn) return;
          btn.addEventListener('click', async function(){
            var fd = new FormData();
            fd.append('produto', btn.dataset.produto);
            try {
              var r = await fetch('/PAP/api/favorito_toggle.php', { method:'POST', body:fd, credentials:'same-origin' });
              var d = await r.json();
              if (!d.ok) { if (r.status === 401) location.href = '/PAP/login.php'; return; }
              btn.classList.toggle('is-liked', d.liked);
              var svg = btn.querySelector('svg'); if (svg) svg.setAttribute('fill', d.liked ? '#e0506a' : 'none');
              var lbl = document.getElementById('prodFavLabel'); if (lbl) lbl.textContent = d.liked ? 'Nos favoritos' : 'Adicionar favorito';
              var cnt = document.getElementById('prodLikeCount'); if (cnt) cnt.textContent = '· ' + d.count;
            } catch(e){}
          });
        })();
        </script>
      <?php endif; ?>
    </div>

    <!-- ── INFO ── -->
    <div class="prod-info">

      <!-- Título + condição -->
      <div>
        <div class="prod-badges" style="margin-bottom:12px">
          <span class="cond-badge <?= esc($cond['class']) ?>"><?= esc($cond['label']) ?></span>
          <?php if (!empty($product['marca_nome'])): ?>
            <span class="prod-tag"><?= esc($product['marca_nome']) ?></span>
          <?php endif; ?>
          <span class="prod-tag"><?= esc($product['categoria_nome']) ?></span>
        </div>
        <h1 class="prod-title"><?= esc($product['titulo']) ?></h1>
        <p class="prod-price"><?= format_price($product['preco'], $product['moeda'] ?? 'EUR') ?></p>
      </div>

      <!-- Descrição -->
      <?php if (!empty($product['descricao'])): ?>
        <div class="prod-desc-box">
          <h3 class="prod-section-title">Descrição</h3>
          <p class="prod-desc"><?= nl2br(esc($product['descricao'])) ?></p>
        </div>
      <?php endif; ?>

      <!-- Card do vendedor -->
      <div class="seller-box">
        <p class="prod-section-title" style="margin-bottom:14px">Vendedor</p>
        <div class="seller-box-hd">
          <a href="/PAP/perfil.php?id=<?= $sellerId ?>" class="seller-ava">
            <?php if (!empty($product['vendedor_foto'])): ?>
              <img src="<?= esc($product['vendedor_foto']) ?>" alt="">
            <?php else: ?>
              <?= esc(strtoupper(mb_substr($product['vendedor_nome'], 0, 1))) ?>
            <?php endif; ?>
          </a>
          <div class="seller-box-details">
            <a href="/PAP/perfil.php?id=<?= $sellerId ?>" class="seller-box-name">
              <?= esc($product['vendedor_nome']) ?>
            </a>
            <span class="seller-box-meta">@<?= esc($product['vendedor_username'] ?? '') ?></span>
            <div class="seller-trust-row">
              <?= trust_stars_html($sellerStats['trust_score']) ?>
              <span class="trust-label"><?= number_format($sellerStats['trust_score'], 1) ?></span>
            </div>
          </div>
          <div class="seller-level-pin" style="background:<?= esc($sellerLevel['cor']) ?>20;color:<?= esc($sellerLevel['cor']) ?>">
            Nv.<?= $sellerLevel['nivel'] ?><br>
            <small><?= esc($sellerLevel['nome']) ?></small>
          </div>
        </div>
        <div class="seller-meta-row">
          <span>💼 <?= (int)$sellerStats['total_vendas'] ?> vendas</span>
          <span>⭐ <?= (int)$sellerStats['total_reviews'] ?> avaliações</span>
          <a href="/PAP/catalogo.php?vendedor=<?= $sellerId ?>">Ver todos os produtos →</a>
        </div>

        <div style="margin:12px 0 14px;padding:13px 14px;border:1px solid var(--line);border-radius:12px;background:var(--sky-foam)">
          <div style="display:flex;justify-content:space-between;gap:12px;align-items:flex-start;flex-wrap:wrap">
            <div>
              <strong style="display:block;color:var(--navy);font-size:.88rem"><?= esc($shippingEstimate['title']) ?></strong>
              <span style="display:block;color:var(--text3);font-size:.8rem;margin-top:3px"><?= esc($shippingEstimate['text']) ?></span>
              <?php if ($sellerLocationLabel !== ''): ?>
                <span style="display:block;color:var(--text2);font-size:.76rem;margin-top:6px">Origem: <?= esc($sellerLocationLabel) ?></span>
              <?php endif; ?>
            </div>
            <?php if (!empty($shippingEstimate['available'])): ?>
              <div style="text-align:right;min-width:130px">
                <strong style="display:block;color:var(--teal);font-size:.95rem"><?= esc($shippingEstimate['price']) ?></strong>
                <span style="display:block;color:var(--text2);font-size:.8rem"><?= esc($shippingEstimate['days']) ?></span>
                <small style="display:block;color:var(--text3);font-size:.7rem;margin-top:3px"><?= esc($shippingEstimate['distance']) ?></small>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <!-- Botão CONTACTAR VENDEDOR — destaque máximo -->
        <?php if (!is_logged_in()): ?>
          <a href="/PAP/login.php" class="btn-contact">
            <svg viewBox="0 0 20 20" fill="none"><path d="M3 3h14v11H11.5L8 17v-3H3z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>
            Entra para contactar o vendedor
          </a>
        <?php elseif ($viewerId !== $sellerId && $product['estado_anuncio'] === 'ativo'): ?>
          <form method="post">
            <input type="hidden" name="action" value="contactar">
            <button type="submit" class="btn-contact">
              <svg viewBox="0 0 20 20" fill="none"><path d="M3 3h14v11H11.5L8 17v-3H3z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>
              Contactar Vendedor
            </button>
          </form>
          <form method="post" style="margin-top:10px">
            <input type="hidden" name="action" value="comprar_agora">
            <button type="submit" class="btn-contact" style="background:var(--teal)"<?= $minorCompraBlock !== null ? ' disabled title="' . esc($minorCompraBlock) . '"' : '' ?>>
              <?= $minorCompraBlock !== null ? 'Compra bloqueada' : 'Comprar agora' ?>
            </button>
          </form>
        <?php elseif ($viewerId === $sellerId): ?>
          <a href="/PAP/sell.php?editar=<?= $id ?>" class="btn-contact" style="background:var(--teal)">
            Editar este anúncio
          </a>
        <?php else: ?>
          <span class="btn-contact" style="background:var(--muted);cursor:not-allowed;box-shadow:none">
            Produto indisponivel
          </span>
        <?php endif; ?>
      </div>

      <!-- Denunciar -->
      <?php if (is_logged_in() && $viewerId !== $sellerId): ?>
        <details class="report-details">
          <summary>⚑ Denunciar anúncio</summary>
          <form method="post" class="report-form">
            <input type="hidden" name="action" value="denunciar">
            <div class="ff">
              <label>Motivo</label>
              <select name="motivo" required>
                <option value="">Seleciona um motivo…</option>
                <option>Produto falso ou enganoso</option>
                <option>Conteúdo inapropriado</option>
                <option>Fraude / Scam</option>
                <option>Item proibido</option>
                <option>Spam</option>
                <option>Outro</option>
              </select>
            </div>
            <div class="ff">
              <label>Descrição (opcional)</label>
              <textarea name="descricao" rows="3" placeholder="Mais detalhes…"></textarea>
            </div>
            <button type="submit" class="btn-p" style="font-size:.83rem;padding:9px 18px;background:var(--red)">
              Enviar denúncia
            </button>
          </form>
        </details>
      <?php endif; ?>

      <!-- Meta (data, vistas) -->
      <div class="prod-meta-row">
        <span>📅 Publicado <?= format_relative_time($product['criado_em']) ?></span>
        <span>👁 <?= (int)($product['visualizacoes'] ?? 0) ?> visualizações</span>
      </div>

    </div><!-- /prod-info -->
  </div><!-- /prod-layout -->
</div>

<script>
function setGalleryImg(el, src) {
  document.getElementById('gallery-main').src = src;
  document.querySelectorAll('.prod-thumb').forEach(t => t.classList.remove('active'));
  el.classList.add('active');
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
