<?php
$_t   = $pageTitle ?? 'Loona';
$_c   = $bodyClass ?? '';
$_uri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';
function _nav_a(string $path): string
{
    global $_uri;
    return str_contains($_uri, $path) ? ' active' : '';
}

global $db;
$_unreadMsgs   = is_logged_in() ? unread_message_count($db) : 0;
$_unreadNotifs = is_logged_in() ? unread_notification_count($db) : 0;
$_navUser      = is_logged_in() ? current_user($db) : null;
$_navPhoto     = !empty($_navUser['foto_perfil']) ? $_navUser['foto_perfil'] : null;
$_navInitial   = $_navUser ? mb_strtoupper(mb_substr($_navUser['nome'] ?? 'U', 0, 1)) : '';
$_navSearchQ   = isset($_GET['q']) ? (string) $_GET['q'] : '';
$_adminVisible = !empty($isAdminUser);
?>
<!DOCTYPE html>
<html lang="pt">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($_t, ENT_QUOTES) ?> | Loona</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600;9..40,700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/PAP/assets/css/loona.css?v=<?= time() ?>">
</head>
<body class="<?= htmlspecialchars($_c, ENT_QUOTES) ?>">

<?php $_freshLogin = !empty($_SESSION['fresh_login']); ?>
<?php if ($_freshLogin) { unset($_SESSION['fresh_login']); } ?>
<script>
  (function () {
    var freshLogin = <?= $_freshLogin ? 'true' : 'false' ?>;
    try {
      if (freshLogin) {
        sessionStorage.removeItem('loona-seen');
      }
      if (sessionStorage.getItem('loona-seen') === '1') {
        document.documentElement.classList.add('ll-skip');
      } else {
        sessionStorage.setItem('loona-seen', '1');
      }
    } catch (e) {
      return;
    }
  })();
</script>
<div id="loona-loader" class="loona-loader" aria-hidden="true">
  <div class="ll-curtain ll-cl"><div class="ll-half"></div></div>
  <div class="ll-curtain ll-cr"><div class="ll-half"></div></div>
</div>
<script>
  (function () {
    var loader = document.getElementById('loona-loader');
    if (!loader) return;
    if (document.documentElement.classList.contains('ll-skip')) {
      loader.parentNode.removeChild(loader);
      return;
    }
    setTimeout(function () {
      if (loader && loader.parentNode) loader.parentNode.removeChild(loader);
    }, 2800);
  })();
</script>

<nav class="nav">
  <div class="nav-left">
    <a href="/PAP/index.php" class="logo" aria-label="Loona">
      <img src="/PAP/outro.png" alt="" class="logo-img" aria-hidden="true">
      <span class="logo-text">loona</span>
    </a>

    <form class="search" method="get" action="/PAP/catalogo.php" role="search">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <circle cx="11" cy="11" r="7"></circle>
        <path d="m21 21-4.3-4.3"></path>
      </svg>
      <input type="search" name="q" value="<?= esc($_navSearchQ) ?>" placeholder="Pesquisar produtos e marcas" aria-label="Pesquisar">
    </form>
  </div>

  <button class="nav-burger" type="button" id="navBurger" aria-label="Abrir menu" aria-expanded="false" aria-controls="navMobilePanel">
    <span></span><span></span><span></span>
  </button>

  <div class="nav-right" id="navRight">
    <a href="/PAP/feed.php" class="nav-link<?= _nav_a('feed') ?>" data-nav-tab>Para ti</a>
    <a href="/PAP/catalogo.php" class="nav-link<?= _nav_a('catalogo') ?>" data-nav-tab>Catalogo</a>

    <?php if (is_logged_in()): ?>
      <a href="/PAP/pages/favoritos.php" class="nav-link<?= _nav_a('favoritos') ?>" data-nav-tab>Favoritos</a>
      <a href="/PAP/mensagens.php" class="nav-link with-badge<?= _nav_a('mensagens') ?>" data-nav-tab>
        Mensagens
        <span class="badge-pill" data-msg-badge <?= $_unreadMsgs > 0 ? '' : 'hidden' ?>><?= (int) $_unreadMsgs ?></span>
      </a>
      <a href="/PAP/notificacoes.php" class="nav-link with-badge<?= _nav_a('notificacoes') ?>" data-nav-tab>
        Notificacoes
        <span class="badge-pill" data-notif-badge <?= $_unreadNotifs > 0 ? '' : 'hidden' ?>><?= (int) $_unreadNotifs ?></span>
      </a>
      <a href="/PAP/amigos.php" class="nav-link<?= _nav_a('amigos') ?>" data-nav-tab>Amigos</a>
      <a href="/PAP/ia_chat.php" class="nav-link<?= _nav_a('ia_chat') ?>" data-nav-tab>Assistente IA</a>
      <a href="/PAP/sell.php" class="btn-p nav-sell">Vender</a>
      <a href="/PAP/perfil.php" class="nav-avatar" aria-label="Perfil">
        <?php if ($_navPhoto): ?>
          <img src="<?= esc($_navPhoto) ?>" alt="Perfil">
        <?php else: ?>
          <?= esc($_navInitial) ?>
        <?php endif; ?>
      </a>
    <?php else: ?>
      <a href="/PAP/login.php" class="btn-g">Entrar</a>
      <a href="/PAP/signup.php" class="btn-p nav-sell">Criar conta</a>
    <?php endif; ?>

    <?php if ($_adminVisible): ?>
      <a href="/PAP/admin/index.php" class="nav-link<?= _nav_a('admin') ?>" data-nav-tab>Admin</a>
    <?php endif; ?>

    <button class="theme-toggle" data-theme-toggle="true" type="button" aria-label="Trocar tema">
      <span class="ttb-orb" aria-hidden="true">&#9728;</span>
    </button>
  </div>
</nav>

<div class="nav-mobile-panel" id="navMobilePanel" hidden>
  <a href="/PAP/feed.php" class="nav-m-link<?= _nav_a('feed') ?>">Para ti</a>
  <a href="/PAP/catalogo.php" class="nav-m-link<?= _nav_a('catalogo') ?>">Catalogo</a>
  <?php if (is_logged_in()): ?>
    <a href="/PAP/pages/favoritos.php" class="nav-m-link<?= _nav_a('favoritos') ?>">Favoritos</a>
    <a href="/PAP/mensagens.php" class="nav-m-link<?= _nav_a('mensagens') ?>">
      Mensagens
      <span class="badge-pill" data-msg-badge <?= $_unreadMsgs > 0 ? '' : 'hidden' ?>><?= (int) $_unreadMsgs ?></span>
    </a>
    <a href="/PAP/notificacoes.php" class="nav-m-link<?= _nav_a('notificacoes') ?>">
      Notificacoes
      <span class="badge-pill" data-notif-badge <?= $_unreadNotifs > 0 ? '' : 'hidden' ?>><?= (int) $_unreadNotifs ?></span>
    </a>
    <a href="/PAP/amigos.php" class="nav-m-link<?= _nav_a('amigos') ?>">Amigos</a>
    <a href="/PAP/ia_chat.php" class="nav-m-link<?= _nav_a('ia_chat') ?>">Assistente IA</a>
    <a href="/PAP/sell.php" class="nav-m-link<?= _nav_a('sell') ?>">Vender</a>
    <a href="/PAP/perfil.php" class="nav-m-link<?= _nav_a('perfil') ?>">Perfil</a>
  <?php else: ?>
    <a href="/PAP/login.php" class="nav-m-link">Entrar</a>
    <a href="/PAP/signup.php" class="nav-m-link">Criar conta</a>
  <?php endif; ?>
  <?php if ($_adminVisible): ?>
    <a href="/PAP/admin/index.php" class="nav-m-link<?= _nav_a('admin') ?>">Admin</a>
  <?php endif; ?>
</div>

<script>
(function () {
  const burger = document.getElementById('navBurger');
  const panel = document.getElementById('navMobilePanel');
  if (!burger || !panel) return;

  function closePanel() {
    panel.hidden = true;
    burger.classList.remove('is-open');
    burger.setAttribute('aria-expanded', 'false');
    document.body.classList.remove('nav-mobile-open');
  }

  function openPanel() {
    panel.hidden = false;
    burger.classList.add('is-open');
    burger.setAttribute('aria-expanded', 'true');
    document.body.classList.add('nav-mobile-open');
  }

  burger.addEventListener('click', function () {
    panel.hidden ? openPanel() : closePanel();
  });

  panel.addEventListener('click', function (event) {
    if (event.target.closest('a')) closePanel();
  });

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') closePanel();
  });

  window.addEventListener('resize', function () {
    if (window.innerWidth > 1024) closePanel();
  });

  document.querySelectorAll('[data-nav-tab]').forEach(function (tab) {
    tab.addEventListener('mouseenter', function () { tab.classList.add('is-hovered'); });
    tab.addEventListener('mouseleave', function () { tab.classList.remove('is-hovered'); });
    tab.addEventListener('focus', function () { tab.classList.add('is-hovered'); });
    tab.addEventListener('blur', function () { tab.classList.remove('is-hovered'); });
  });
})();
</script>

<?php if (!empty($bannerContent)): ?>
<header class="page-header">
  <?= $bannerContent ?>
</header>
<?php endif; ?>