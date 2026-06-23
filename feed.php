<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/app.php';
require_once __DIR__ . '/includes/feed_card.php';

$viewer      = current_user($db);
$isAdminUser = is_admin($db);
$viewerId    = $viewer ? (int) $viewer['id_utilizador'] : 0;

$prefs       = feed_user_preferences($db, $viewerId);
$initialBatch = $db ? feed_products($db, $prefs, $viewerId, 0, 6) : [];
$hasPrefs    = ($prefs['interesses'] !== [] || $prefs['estilo'] !== '' || $prefs['genero'] !== '');

$pageTitle = 'Para ti';
$bodyClass = 'pg-feed';
require_once __DIR__ . '/includes/header.php';
?>

<section class="feed-shell">
  <div class="feed-hd">
    <div>
      <span class="feed-tag">☁ Para ti</span>
      <h1>Descobre — feed infinito</h1>
      <p class="feed-sub">
        <?php if ($hasPrefs): ?>
          Produtos escolhidos com base nas tuas preferências
          <?php if ($prefs['interesses']): ?>
            · <strong><?= esc(implode(', ', $prefs['interesses'])) ?></strong>
          <?php endif; ?>
        <?php elseif ($viewer): ?>
          Define <a href="/PAP/perfil.php?tab=prefs">preferências no teu perfil</a> para receberes recomendações personalizadas.
        <?php else: ?>
          <a href="/PAP/login.php">Entra</a> para receberes recomendações personalizadas.
        <?php endif; ?>
      </p>
    </div>
    <a class="feed-keyhint" href="/PAP/catalogo.php">Ver catálogo completo →</a>
  </div>

  <div class="feed-scroller" id="feedScroller" data-offset="<?= count($initialBatch) ?>">
    <?php if (!$initialBatch): ?>
      <div class="feed-empty">
        <div class="feed-empty-card">
          <h3>Ainda não há produtos para mostrar</h3>
          <p>Volta mais tarde ou sê tu o primeiro a publicar.</p>
          <a class="btn-p" href="/PAP/sell.php">Publicar produto</a>
        </div>
      </div>
    <?php else: ?>
      <?php foreach ($initialBatch as $p): ?>
        <?php echo render_feed_card($p, $viewerId); ?>
      <?php endforeach; ?>
      <div class="feed-sentinel" id="feedSentinel">
        <div class="feed-loader" aria-hidden="true">
          <span></span><span></span><span></span>
        </div>
        <p class="feed-loader-text">A carregar mais…</p>
      </div>
      <div class="feed-end" id="feedEnd" hidden>
        <div class="feed-end-card">
          <h4>Chegaste ao fim ☁</h4>
          <p>Por agora não há mais produtos. Volta mais tarde.</p>
          <a class="btn-g" href="/PAP/catalogo.php">Explorar catálogo</a>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>

<script>
(function () {
  const scroller = document.getElementById('feedScroller');
  if (!scroller) return;

  const sentinel = document.getElementById('feedSentinel');
  const endCard  = document.getElementById('feedEnd');
  if (!sentinel) return;

  let offset  = parseInt(scroller.dataset.offset || '0', 10);
  let loading = false;
  let done    = false;

  async function loadMore() {
    if (loading || done) return;
    loading = true;
    try {
      const res = await fetch('/PAP/api/feed.php?offset=' + offset + '&limit=4', { credentials: 'same-origin' });
      const data = await res.json();
      if (!data.ok || !Array.isArray(data.html) || data.html.length === 0) {
        done = true;
        sentinel.hidden = true;
        if (endCard) endCard.hidden = false;
        return;
      }
      for (const html of data.html) {
        sentinel.insertAdjacentHTML('beforebegin', html);
      }
      offset += data.html.length;
      if (data.hasMore === false) {
        done = true;
        sentinel.hidden = true;
        if (endCard) endCard.hidden = false;
      }
    } catch (err) {
      console.error('feed load error', err);
      done = true;
      sentinel.hidden = true;
      if (endCard) endCard.hidden = false;
    } finally {
      loading = false;
    }
  }

  const obs = new IntersectionObserver((entries) => {
    entries.forEach((e) => { if (e.isIntersecting) loadMore(); });
  }, { root: scroller, rootMargin: '200px 0px', threshold: 0.01 });
  obs.observe(sentinel);
})();

// Like toggle (delegação para apanhar também cards carregados via scroll)
document.addEventListener('click', async function (ev) {
  const btn = ev.target.closest('.feed-like-btn');
  if (!btn || btn.classList.contains('is-static')) return;
  ev.preventDefault();
  const pid = btn.dataset.produto;
  if (!pid) return;
  const fd = new FormData();
  fd.append('produto', pid);
  try {
    const r = await fetch('/PAP/api/favorito_toggle.php', { method: 'POST', body: fd, credentials: 'same-origin' });
    const d = await r.json();
    if (!d.ok) {
      if (r.status === 401) location.href = '/PAP/login.php';
      return;
    }
    btn.classList.toggle('is-liked', d.liked);
    const svg = btn.querySelector('svg');
    if (svg) svg.setAttribute('fill', d.liked ? '#e0506a' : 'none');
    const cnt = btn.querySelector('.feed-like-count');
    if (cnt) cnt.textContent = d.count;
  } catch (e) { /* ignore */ }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
