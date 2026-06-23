<?php
declare(strict_types=1);

if (!function_exists('render_feed_card')) {
    function render_feed_card(array $p, int $viewerId): string
    {
        global $db;
        $imgUrl       = !empty($p['url_imagem']) ? $p['url_imagem'] : '';
        $vendedorFoto = !empty($p['vendedor_foto']) ? $p['vendedor_foto'] : '';

        // Likes (favoritos) — contagem total e estado para o viewer
        $likeCount = 0;
        $userLiked = false;
        if ($db) {
            try {
                $idp = (int)$p['id_produto'];
                $r = $db->query("SELECT COUNT(*) AS c FROM favoritos WHERE id_produto=$idp");
                $likeCount = (int)($r->fetch_assoc()['c'] ?? 0);
                if ($viewerId > 0) {
                    $userLiked = product_is_favorite($db, $idp, $viewerId);
                }
            } catch (Throwable) {}
        }
        $condicaoLabel = [
            'novo'       => 'Novo',
            'como_novo'  => 'Como novo',
            'bom'        => 'Bom estado',
            'razoavel'   => 'Razoável',
            'para_pecas' => 'Para peças',
        ][$p['condicao'] ?? ''] ?? ($p['condicao'] ?? '');

        $idP   = (int) $p['id_produto'];
        $idV   = (int) $p['id_vendedor'];
        $price = format_price($p['preco'], $p['moeda'] ?? 'EUR');
        $desc  = (string) ($p['descricao'] ?? '');
        $short = mb_strimwidth($desc, 0, 240, '…');

        ob_start();
        ?>
        <article class="feed-card" data-id="<?= $idP ?>">
          <div class="feed-card-inner">
            <a class="feed-img" href="/PAP/produto.php?id=<?= $idP ?>">
              <?php if ($imgUrl !== ''): ?>
                <img src="<?= esc($imgUrl) ?>" alt="<?= esc($p['titulo']) ?>" loading="lazy">
              <?php else: ?>
                <div class="feed-noimg">
                  <svg viewBox="0 0 64 64" fill="none">
                    <rect x="10" y="14" width="44" height="36" rx="6" stroke="currentColor" stroke-width="2"/>
                    <circle cx="24" cy="28" r="5" stroke="currentColor" stroke-width="2"/>
                    <path d="M10 44l14-12 10 8 8-6 12 10" stroke="currentColor" stroke-width="2"/>
                  </svg>
                </div>
              <?php endif; ?>
              <span class="feed-cond"><?= esc($condicaoLabel) ?></span>
              <?php if (!empty($p['negociavel'])): ?>
                <span class="feed-neg">Negociável</span>
              <?php endif; ?>
            </a>

            <div class="feed-info">
              <div class="feed-info-top">
                <a class="feed-seller" href="/PAP/perfil.php?id=<?= $idV ?>">
                  <span class="feed-avatar">
                    <?php if ($vendedorFoto !== ''): ?>
                      <img src="<?= esc($vendedorFoto) ?>" alt="">
                    <?php else: ?>
                      <?= esc(mb_strtoupper(mb_substr((string) ($p['vendedor_nome'] ?? '?'), 0, 1))) ?>
                    <?php endif; ?>
                  </span>
                  <span class="feed-seller-name"><?= esc($p['vendedor_nome'] ?? '') ?></span>
                </a>
                <span class="feed-cat"><?= esc($p['categoria_nome'] ?? '') ?><?php if (!empty($p['marca_nome'])): ?> · <?= esc($p['marca_nome']) ?><?php endif; ?></span>
              </div>

              <h2 class="feed-title"><?= esc($p['titulo'] ?? '') ?></h2>

              <p class="feed-desc"><?= esc($short !== '' ? $short : 'Sem descrição.') ?></p>

              <div class="feed-meta">
                <?php if (!empty($p['localizacao'])): ?>
                  <span class="feed-meta-it">📍 <?= esc($p['localizacao']) ?></span>
                <?php endif; ?>
                <span class="feed-meta-it">👁 <?= (int) ($p['visualizacoes'] ?? 0) ?></span>
                <span class="feed-meta-it"><?= esc(format_relative_time($p['criado_em'] ?? null)) ?></span>
              </div>

              <div class="feed-cta">
                <div class="feed-price"><?= $price ?></div>
                <div class="feed-cta-btns">
                  <?php if ($viewerId > 0): ?>
                    <button type="button"
                            class="feed-like-btn<?= $userLiked ? ' is-liked' : '' ?>"
                            data-produto="<?= $idP ?>"
                            aria-label="Gosto">
                      <svg viewBox="0 0 24 24" width="18" height="18"
                           fill="<?= $userLiked ? '#e0506a' : 'none' ?>"
                           stroke="currentColor" stroke-width="2">
                        <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z" stroke-linecap="round" stroke-linejoin="round"/>
                      </svg>
                      <span class="feed-like-count"><?= $likeCount ?></span>
                    </button>
                  <?php elseif ($likeCount > 0): ?>
                    <span class="feed-like-btn is-static" title="Gostos">
                      <svg viewBox="0 0 24 24" width="18" height="18" fill="#e0506a" stroke="#e0506a" stroke-width="2"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z" stroke-linecap="round" stroke-linejoin="round"/></svg>
                      <span class="feed-like-count"><?= $likeCount ?></span>
                    </span>
                  <?php endif; ?>
                  <a class="feed-btn feed-btn-ghost" href="/PAP/produto.php?id=<?= $idP ?>">Ver detalhes</a>
                  <?php if ($viewerId > 0 && $viewerId !== $idV): ?>
                    <a class="feed-btn feed-btn-solid" href="/PAP/mensagens.php?produto=<?= $idP ?>&destinatario=<?= $idV ?>">💬 Contactar</a>
                  <?php elseif ($viewerId === 0): ?>
                    <a class="feed-btn feed-btn-solid" href="/PAP/login.php">Entrar para contactar</a>
                  <?php endif; ?>
                </div>
              </div>

              <?php if (isset($p['score']) && (float) $p['score'] > 0): ?>
                <div class="feed-score" title="Pontuação calculada com base nas tuas preferências">
                  ✦ match: <?= number_format((float) $p['score'], 0) ?>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </article>
        <?php
        return (string) ob_get_clean();
    }
}
