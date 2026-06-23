<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/app.php';

function home_product_card(array $product): string
{
    $productId   = (int) ($product['id_produto'] ?? 0);
    $sellerId    = (int) ($product['id_vendedor'] ?? ($product['vendedor_id'] ?? 0));
    $sellerName  = (string) ($product['vendedor_nome'] ?? 'Utilizador');
    $sellerPhoto = (string) ($product['foto_perfil'] ?? ($product['vendedor_foto'] ?? ''));
    $image       = (string) ($product['url_imagem'] ?? '');
    $category    = (string) ($product['categoria_nome'] ?? '');
    $condition   = condition_info((string) ($product['condicao'] ?? ''));
    $title       = esc(mb_strimwidth((string) ($product['titulo'] ?? ''), 0, 52, '...'));
    $sellerMark  = $sellerPhoto !== ''
        ? '<img src="' . esc($sellerPhoto) . '" alt="">'
        : '<span>' . esc(strtoupper(mb_substr($sellerName, 0, 1))) . '</span>';

    ob_start();
    ?>
    <article class="product-card">
      <a class="pc-img" href="/PAP/produto.php?id=<?= $productId ?>">
        <?php if ($image !== ''): ?>
          <img src="<?= esc($image) ?>" alt="<?= esc((string) ($product['titulo'] ?? 'Produto')) ?>" loading="lazy">
        <?php else: ?>
          <div class="pc-noimg">
            <svg viewBox="0 0 48 48" fill="none" aria-hidden="true">
              <rect x="8" y="12" width="32" height="26" rx="4" stroke="currentColor" stroke-width="1.5"></rect>
              <circle cx="18" cy="22" r="4" stroke="currentColor" stroke-width="1.5"></circle>
              <path d="M8 34l10-8 8 6 6-5 8 7" stroke="currentColor" stroke-width="1.5"></path>
            </svg>
          </div>
        <?php endif; ?>
        <span class="pc-badge"><?= esc((string) ($condition['label'] ?? '')) ?></span>
      </a>
      <div class="pc-body">
        <h3><a href="/PAP/produto.php?id=<?= $productId ?>"><?= $title ?></a></h3>
        <div class="pc-row">
          <span class="pc-price"><?= format_price($product['preco'] ?? 0, (string) ($product['moeda'] ?? 'EUR')) ?></span>
          <?php if ($category !== ''): ?><span class="pc-cat"><?= esc($category) ?></span><?php endif; ?>
        </div>
        <div class="pc-sel">
          <a class="pc-ava" href="/PAP/perfil.php?id=<?= $sellerId ?>"><?= $sellerMark ?></a>
          <span><a href="/PAP/perfil.php?id=<?= $sellerId ?>"><?= esc($sellerName) ?></a></span>
          <a class="pc-view" href="/PAP/produto.php?id=<?= $productId ?>">Ver -&gt;</a>
        </div>
      </div>
    </article>
    <?php
    return (string) ob_get_clean();
}

$user        = current_user($db);
$isAdminUser = is_admin($db);
$viewerId    = $user ? (int) $user['id_utilizador'] : 0;
$forbidden   = (($_GET['forbidden'] ?? '') === '1');

$categories = [];
$products = [];
$trendings = [];
$sellers = [];
$heroPicks = [];
$personalizedProducts = [];
$totalAtivos = 0;
$totalVendedores = 0;
$totalNovos = 0;
$favoritesTotal = 0;
$messagesTotal = 0;
$friendsTotal = 0;
$pendingFriends = 0;
$profileCompletion = ['percent' => 0, 'complete' => false, 'items' => []];
$prefs = ['interesses' => [], 'estilo' => '', 'genero' => ''];
$hasPrefs = false;

if ($db) {
    $catResult = $db->query(
        'SELECT c.id_categoria, c.nome, COUNT(p.id_produto) AS total_produtos
           FROM categorias c
           LEFT JOIN produtos p
             ON p.id_categoria = c.id_categoria
            AND p.estado_anuncio = "ativo"
          WHERE c.ativa = 1
          GROUP BY c.id_categoria, c.nome
          ORDER BY total_produtos DESC, c.nome ASC
          LIMIT 6'
    );
    if ($catResult) {
        $categories = $catResult->fetch_all(MYSQLI_ASSOC);
    }

    $countResult = $db->query('SELECT COUNT(*) AS n FROM produtos WHERE estado_anuncio = "ativo"');
    if ($countResult) {
        $totalAtivos = (int) ($countResult->fetch_assoc()['n'] ?? 0);
    }

    $sellerCountResult = $db->query('SELECT COUNT(DISTINCT id_vendedor) AS n FROM produtos WHERE estado_anuncio = "ativo"');
    if ($sellerCountResult) {
        $totalVendedores = (int) ($sellerCountResult->fetch_assoc()['n'] ?? 0);
    }

    $recentCountResult = $db->query('SELECT COUNT(*) AS n FROM produtos WHERE estado_anuncio = "ativo" AND criado_em >= (NOW() - INTERVAL 7 DAY)');
    if ($recentCountResult) {
        $totalNovos = (int) ($recentCountResult->fetch_assoc()['n'] ?? 0);
    }

    $baseSql = 'SELECT
            p.id_produto,
            p.id_vendedor,
            p.titulo,
            p.preco,
            p.moeda,
            p.condicao,
            u.nome AS vendedor_nome,
            u.foto_perfil,
            c.nome AS categoria_nome,
            m.nome AS marca_nome,
            img.url_imagem
        FROM produtos p
        JOIN utilizadores u ON u.id_utilizador = p.id_vendedor
        JOIN categorias c ON c.id_categoria = p.id_categoria
        LEFT JOIN marcas m ON m.id_marca = p.id_marca
        LEFT JOIN (
            SELECT id_produto, MIN(url_imagem) AS url_imagem
            FROM produto_imagens
            GROUP BY id_produto
        ) img ON img.id_produto = p.id_produto
        WHERE p.estado_anuncio = "ativo"';

    if ($viewerId > 0) {
        $stmt = $db->prepare($baseSql . ' AND p.id_vendedor <> ? ORDER BY p.criado_em DESC LIMIT 12');
        $stmt->bind_param('i', $viewerId);
        $stmt->execute();
        $products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    } else {
        $listResult = $db->query($baseSql . ' ORDER BY p.criado_em DESC LIMIT 12');
        if ($listResult) {
            $products = $listResult->fetch_all(MYSQLI_ASSOC);
        }
    }

    $pickResult = $db->query(
        'SELECT
            p.id_produto,
            p.id_vendedor,
            p.titulo,
            p.preco,
            p.moeda,
            p.condicao,
            c.nome AS categoria_nome,
            m.nome AS marca_nome,
            img.url_imagem
         FROM produtos p
         JOIN categorias c ON c.id_categoria = p.id_categoria
         LEFT JOIN marcas m ON m.id_marca = p.id_marca
         LEFT JOIN (
            SELECT id_produto, MIN(url_imagem) AS url_imagem
            FROM produto_imagens
            GROUP BY id_produto
         ) img ON img.id_produto = p.id_produto
         WHERE p.estado_anuncio = "ativo"
         ORDER BY p.visualizacoes DESC, p.criado_em DESC
         LIMIT 5'
    );
    if ($pickResult) {
        $heroPicks = $pickResult->fetch_all(MYSQLI_ASSOC);
    }

    $trendingResult = $db->query(
        'SELECT
            p.id_produto,
            p.id_vendedor,
            p.titulo,
            p.preco,
            p.moeda,
            p.condicao,
            m.nome AS marca_nome,
            c.nome AS categoria_nome,
            img.url_imagem
         FROM produtos p
         JOIN categorias c ON c.id_categoria = p.id_categoria
         LEFT JOIN marcas m ON m.id_marca = p.id_marca
         LEFT JOIN (
            SELECT id_produto, MIN(url_imagem) AS url_imagem
            FROM produto_imagens
            GROUP BY id_produto
         ) img ON img.id_produto = p.id_produto
         WHERE p.estado_anuncio = "ativo"
         ORDER BY p.visualizacoes DESC, p.criado_em DESC
         LIMIT 4'
    );
    if ($trendingResult) {
        $trendings = $trendingResult->fetch_all(MYSQLI_ASSOC);
    }

    $sellerResult = $db->query(
        'SELECT
            u.id_utilizador,
            u.nome,
            u.foto_perfil,
            COUNT(p.id_produto) AS total_produtos
         FROM utilizadores u
         LEFT JOIN produtos p
           ON p.id_vendedor = u.id_utilizador
          AND p.estado_anuncio = "ativo"
         GROUP BY u.id_utilizador, u.nome, u.foto_perfil
         HAVING total_produtos > 0
         ORDER BY total_produtos DESC, u.nome ASC
         LIMIT 4'
    );
    if ($sellerResult) {
        $sellers = $sellerResult->fetch_all(MYSQLI_ASSOC);
    }

    foreach ($sellers as &$seller) {
        $stats = get_seller_stats($db, (int) $seller['id_utilizador']);
        $seller['trust_score'] = $stats['trust_score'];
        $seller['total_reviews'] = $stats['total_reviews'];
        $seller['total_vendas'] = $stats['total_vendas'];
    }
    unset($seller);

    if ($viewerId > 0) {
        $prefs = feed_user_preferences($db, $viewerId);
        $hasPrefs = ($prefs['interesses'] !== [] || $prefs['estilo'] !== '' || $prefs['genero'] !== '');
        $favoritesTotal = favorite_count($db, $viewerId);
        $messagesTotal = unread_message_count($db, $viewerId);
        $friendsTotal = count(get_friends($db, $viewerId));
        $pendingFriends = pending_friend_count($db, $viewerId);
        $profileCompletion = user_profile_completion($db, $viewerId, $user);
        $personalizedProducts = feed_products($db, $prefs, $viewerId, 0, 4);
    }
}

if ($heroPicks === [] && $products !== []) {
    $heroPicks = array_slice($products, 0, 5);
}
if ($viewerId > 0 && $personalizedProducts === [] && $products !== []) {
    $personalizedProducts = array_slice($products, 0, 4);
}

$userName = trim((string) ($user['nome'] ?? ''));
$firstName = $userName !== '' ? (preg_split('/\s+/u', $userName)[0] ?? 'Loona') : 'Loona';
$catTones = ['cat-sneakers', 'cat-streetwear', 'cat-vintage', 'cat-denim', 'cat-y2k', 'cat-outerwear'];
$pageTitle = 'Inicio';
$bodyClass = 'home-page';

require_once __DIR__ . '/includes/header.php';
?>

<section class="hero">
  <div class="clouds" aria-hidden="true">
    <div class="cloud cloud-1"></div>
    <div class="cloud cloud-2"></div>
    <div class="cloud cloud-3"></div>
    <div class="cloud cloud-4"></div>
    <div class="cloud cloud-5"></div>
  </div>

  <div class="hero-grid">
    <div>
      <div class="hero-eyebrow">
        <span class="hero-dot"></span>
        <?php if ($viewerId > 0): ?>
          <?= (int) $profileCompletion['percent'] ?>% do perfil pronto para vender melhor
        <?php elseif ($totalAtivos > 0): ?>
          <?= number_format($totalAtivos, 0, ',', '.') ?> produtos publicados por pessoas reais
        <?php else: ?>
          Marketplace social para comprar e vender
        <?php endif; ?>
      </div>

      <h1 class="hero-title">
        Mercado bonito.<br>
        Pessoas reais.<br>
        <span class="hero-accent">Compra e vende.</span>
      </h1>

      <p class="hero-text">
        A Loona junta anuncios, mensagens, favoritos e descoberta num unico sitio. Aqui os produtos entram por utilizadores reais e nao por catalogos falsos.
      </p>

      <div class="hero-buttons">
        <a class="btn-p" href="<?= $viewerId > 0 ? '/PAP/feed.php' : '/PAP/catalogo.php' ?>">
          <?= $viewerId > 0 ? 'Abrir o teu feed' : 'Explorar catalogo' ?>
          <svg viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
        </a>
        <a class="btn-g" href="<?= $viewerId > 0 ? '/PAP/sell.php' : '/PAP/signup.php' ?>">
          <?= $viewerId > 0 ? 'Publicar produto' : 'Criar conta' ?>
        </a>
      </div>

      <div class="hero-stats">
        <div><span class="hero-stat-num"><?= number_format($totalAtivos, 0, ',', '.') ?></span>ativos</div>
        <div><span class="hero-stat-num"><?= number_format($totalVendedores, 0, ',', '.') ?></span>vendedores</div>
        <div><span class="hero-stat-num"><?= number_format($totalNovos, 0, ',', '.') ?></span>novos esta semana</div>
      </div>
    </div>

    <div class="hero-side">
      <div class="carousel" id="carousel" aria-label="Produtos em destaque">
        <?php if ($heroPicks): ?>
          <?php foreach ($heroPicks as $index => $pick): ?>
            <?php $tag = $index === 0 ? 'HOT' : ($index === 1 ? 'NOVO' : ($index === 2 ? 'TRENDING' : '')); ?>
            <a class="carousel-card" data-idx="<?= $index ?>" href="/PAP/produto.php?id=<?= (int) $pick['id_produto'] ?>">
              <div class="card-inner">
                <div class="card-image" <?= !empty($pick['url_imagem']) ? 'style="background-image:url(\'' . esc((string) $pick['url_imagem']) . '\')"' : '' ?>>
                  <?php if ($tag !== ''): ?><div class="card-tag tag-hot"><?= esc($tag) ?></div><?php endif; ?>
                  <span class="card-like" aria-hidden="true">+</span>
                </div>
                <div class="card-body">
                  <div>
                    <div class="card-brand"><?= esc((string) ($pick['marca_nome'] ?: $pick['categoria_nome'])) ?></div>
                    <div class="card-title"><?= esc(mb_strimwidth((string) $pick['titulo'], 0, 58, '...')) ?></div>
                  </div>
                  <div class="card-row">
                    <span class="card-price"><?= format_price($pick['preco'] ?? 0, (string) ($pick['moeda'] ?? 'EUR')) ?></span>
                    <span class="card-meta"><?= esc((string) (condition_info((string) $pick['condicao'])['label'] ?? '')) ?></span>
                  </div>
                </div>
              </div>
            </a>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="carousel-card pos-center">
            <div class="card-inner">
              <div class="card-image"></div>
              <div class="card-body">
                <div class="card-brand">Sem destaque</div>
                <div class="card-title">Publica os primeiros produtos para a home ganhar vida.</div>
                <div class="card-row">
                  <span class="card-price">Loona</span>
                  <span class="card-meta">Home</span>
                </div>
              </div>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <aside class="hero-panel">
        <?php if ($viewerId > 0): ?>
          <div class="hero-panel-head">
            <span class="hero-panel-kicker">Conta ativa</span>
            <h2>Boas, <?= esc($firstName) ?>.</h2>
            <p>
              <?= !empty($profileCompletion['complete'])
                  ? 'O teu perfil esta pronto para aparecer melhor no marketplace.'
                  : 'Completa o teu perfil para desbloquear recomendacoes mais certeiras e mais confianca na tua conta.' ?>
            </p>
          </div>

          <div class="hero-panel-metrics">
            <div class="hpm-card"><strong><?= $favoritesTotal ?></strong><span>Favoritos</span></div>
            <div class="hpm-card"><strong><?= $messagesTotal ?></strong><span>Mensagens novas</span></div>
            <div class="hpm-card"><strong><?= $friendsTotal ?></strong><span>Amigos</span></div>
            <div class="hpm-card"><strong><?= (int) $profileCompletion['percent'] ?>%</strong><span>Perfil</span></div>
          </div>

          <?php if ($hasPrefs): ?>
            <div class="hero-panel-tags">
              <?php foreach (array_slice($prefs['interesses'], 0, 4) as $interest): ?>
                <span class="hero-chip"><?= esc($interest) ?></span>
              <?php endforeach; ?>
              <?php if ($prefs['estilo'] !== ''): ?><span class="hero-chip"><?= esc($prefs['estilo']) ?></span><?php endif; ?>
              <?php if ($prefs['genero'] !== ''): ?><span class="hero-chip"><?= esc($prefs['genero']) ?></span><?php endif; ?>
            </div>
          <?php endif; ?>

          <div class="hero-panel-actions">
            <a class="btn-p" href="/PAP/feed.php">Ver recomendacoes</a>
            <a class="btn-g" href="/PAP/perfil.php"><?= $pendingFriends > 0 ? 'Responder pedidos' : 'Editar perfil' ?></a>
          </div>
        <?php else: ?>
          <div class="hero-panel-head">
            <span class="hero-panel-kicker">Comeca aqui</span>
            <h2>Cria conta e entra na comunidade.</h2>
            <p>Guarda favoritos, fala com vendedores, personaliza o feed e publica os teus proprios anuncios sem depender de dados ficticios.</p>
          </div>

          <div class="hero-panel-list">
            <div><strong>1.</strong><span>Crias conta e montas o teu perfil.</span></div>
            <div><strong>2.</strong><span>Exploras produtos ou segues o teu gosto.</span></div>
            <div><strong>3.</strong><span>Publicas, conversas e fechas negocio.</span></div>
          </div>

          <div class="hero-panel-actions">
            <a class="btn-p" href="/PAP/signup.php">Criar conta</a>
            <a class="btn-g" href="/PAP/login.php">Entrar</a>
          </div>
        <?php endif; ?>
      </aside>
    </div>
  </div>
</section>

<div class="wrap" style="padding-top:0">
  <?php if (!empty($db_error)): ?>
    <div class="alert-box alert-w" style="margin:24px auto;max-width:1300px"><?= esc((string) $db_error) ?></div>
  <?php endif; ?>
  <?php if ($forbidden): ?>
    <div class="alert-box alert-w" style="margin:24px auto;max-width:1300px">Area privada. Foste redirecionado.</div>
  <?php endif; ?>

  <?php if ($viewerId > 0): ?>
    <section class="section home-dashboard" style="padding-top:28px">
      <div class="sec-hd">
        <div>
          <span class="sec-tag">A tua atividade</span>
          <h2>Home mais pessoal</h2>
        </div>
        <a class="sec-more" href="/PAP/perfil.php">Abrir perfil -&gt;</a>
      </div>

      <div class="dashboard-grid">
        <article class="dashboard-main">
          <div class="dashboard-main-copy">
            <span class="sec-tag">Resumo rapido</span>
            <h2>O teu perfil esta a <?= !empty($profileCompletion['complete']) ? 'render' : 'crescer' ?>.</h2>
            <p>
              <?= !empty($profileCompletion['complete'])
                  ? 'Ja tens a base pronta para vender, conversar e aparecer melhor nas recomendacoes.'
                  : 'Ainda tens margem para melhorar a confianca da conta e a qualidade do feed com mais informacao no perfil.' ?>
            </p>
          </div>

          <div class="dashboard-progress">
            <div class="dashboard-progress-track"><span style="width: <?= (int) $profileCompletion['percent'] ?>%"></span></div>
            <small><?= (int) $profileCompletion['percent'] ?>% do perfil preenchido</small>
          </div>

          <?php if ($hasPrefs): ?>
            <div class="hero-panel-tags">
              <?php foreach (array_slice($prefs['interesses'], 0, 5) as $interest): ?>
                <span class="hero-chip"><?= esc($interest) ?></span>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <p class="footer-note">Adiciona interesses no perfil para puxar produtos mais alinhados com o teu gosto.</p>
          <?php endif; ?>

          <div class="dashboard-inline-stats">
            <div class="dashboard-stat"><strong><?= $favoritesTotal ?></strong><span>favoritos guardados</span></div>
            <div class="dashboard-stat"><strong><?= $messagesTotal ?></strong><span>mensagens por ler</span></div>
            <div class="dashboard-stat"><strong><?= $pendingFriends ?></strong><span>pedidos pendentes</span></div>
          </div>
        </article>

        <div class="dashboard-stack">
          <article class="dashboard-mini">
            <span class="sec-tag">Atalhos</span>
            <h3>Entra onde interessa.</h3>
            <div class="dashboard-linklist">
              <a class="dashboard-link" href="/PAP/feed.php"><strong>Feed personalizado</strong><span>Produtos pensados para o teu perfil.</span></a>
              <a class="dashboard-link" href="/PAP/mensagens.php"><strong>Mensagens</strong><span>Responde rapido aos contactos recebidos.</span></a>
              <a class="dashboard-link" href="/PAP/pages/favoritos.php"><strong>Favoritos</strong><span>Volta aos produtos que marcaste.</span></a>
            </div>
          </article>

          <article class="dashboard-mini">
            <span class="sec-tag">Proximo passo</span>
            <h3><?= $hasPrefs ? 'Mantem a conta viva.' : 'Afina a descoberta.' ?></h3>
            <p><?= $hasPrefs ? 'Publica algo novo ou continua a explorar produtos e vendedores ativos.' : 'Sem preferencias, o feed perde precisao. Vale a pena tratares disso no perfil.' ?></p>
            <div class="hero-panel-actions">
              <a class="btn-p" href="/PAP/sell.php">Publicar</a>
              <a class="btn-g" href="/PAP/perfil.php">Atualizar perfil</a>
            </div>
          </article>
        </div>
      </div>
    </section>

    <section class="section">
      <div class="sec-hd">
        <div>
          <span class="sec-tag">Para ti</span>
          <h2>Escolhas puxadas pelo teu perfil</h2>
        </div>
        <a class="sec-more" href="/PAP/feed.php">Abrir feed -&gt;</a>
      </div>
      <div class="product-grid">
        <?php if ($personalizedProducts): ?>
          <?php foreach ($personalizedProducts as $product): ?>
            <?= home_product_card($product) ?>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="empty-state">
            <h4>Sem recomendacoes personalizadas</h4>
            <p>Adiciona interesses no perfil ou espera por mais produtos publicados pelos utilizadores.</p>
            <a class="btn-p" href="/PAP/perfil.php">Melhorar perfil</a>
          </div>
        <?php endif; ?>
      </div>
    </section>
  <?php else: ?>
    <section class="section home-dashboard" style="padding-top:28px">
      <div class="sec-hd">
        <div>
          <span class="sec-tag">Primeiros passos</span>
          <h2>O que ganhas ao entrar</h2>
        </div>
        <a class="sec-more" href="/PAP/signup.php">Criar conta -&gt;</a>
      </div>

      <div class="guest-grid">
        <article class="guest-card">
          <span class="guest-card-num">01</span>
          <h3>Feed mais inteligente</h3>
          <p>Quando tiveres conta, a Loona pode adaptar produtos ao teu estilo, interesses e medidas.</p>
        </article>
        <article class="guest-card">
          <span class="guest-card-num">02</span>
          <h3>Favoritos e conversas</h3>
          <p>Guardas produtos, falas com vendedores e acompanhas tudo sem perder contexto.</p>
        </article>
        <article class="guest-card">
          <span class="guest-card-num">03</span>
          <h3>Publicacao real</h3>
          <p>Os produtos da plataforma entram por utilizadores autenticados e nao por seeds artificiais.</p>
        </article>
      </div>
    </section>
  <?php endif; ?>

  <section class="section">
    <div class="sec-hd">
      <div>
        <span class="sec-tag">Explora por categorias</span>
        <h2>Comeca por uma vibe</h2>
      </div>
      <a class="sec-more" href="/PAP/catalogo.php">Ver todas -&gt;</a>
    </div>

    <div class="cat-grid">
      <?php if ($categories): ?>
        <?php foreach ($categories as $index => $category): ?>
          <a class="cat-card <?= esc($catTones[$index % count($catTones)]) ?>" href="/PAP/catalogo.php?categoria=<?= (int) $category['id_categoria'] ?>">
            <span class="cat-icon">0<?= ($index + 1) ?></span>
            <div>
              <div class="cat-name"><?= esc((string) $category['nome']) ?></div>
              <div class="category-count"><?= (int) $category['total_produtos'] ?> ativos</div>
            </div>
          </a>
        <?php endforeach; ?>
      <?php else: ?>
        <div class="empty-state"><h4>Sem categorias</h4><p>Ativa categorias para guiar a descoberta.</p></div>
      <?php endif; ?>
    </div>
  </section>

  <section class="section">
    <div class="sec-hd">
      <div>
        <span class="sec-tag">Comunidade</span>
        <h2>Vendedores em destaque</h2>
      </div>
      <a class="sec-more" href="/PAP/catalogo.php">Ver anuncios -&gt;</a>
    </div>

    <div class="seller-grid">
      <?php if ($sellers): ?>
        <?php foreach ($sellers as $seller): ?>
          <article class="seller-card">
            <div class="sc-top">
              <a class="sc-ava" href="/PAP/perfil.php?id=<?= (int) $seller['id_utilizador'] ?>">
                <?php if (!empty($seller['foto_perfil'])): ?>
                  <img src="<?= esc((string) $seller['foto_perfil']) ?>" alt="<?= esc((string) $seller['nome']) ?>">
                <?php else: ?>
                  <?= esc(strtoupper(mb_substr((string) $seller['nome'], 0, 1))) ?>
                <?php endif; ?>
              </a>
              <div class="sc-info">
                <strong><?= esc((string) $seller['nome']) ?></strong>
                <span><?= (int) $seller['total_produtos'] ?> anuncios ativos</span>
              </div>
            </div>

            <p>Conta com <?= (int) $seller['total_vendas'] ?> vendas registadas e score medio de <?= number_format((float) $seller['trust_score'], 1, ',', '.') ?>.</p>

            <div class="seller-metrics">
              <span><?= (int) $seller['total_produtos'] ?> anuncios</span>
              <span><?= (int) $seller['total_vendas'] ?> vendas</span>
              <span><?= (int) $seller['total_reviews'] ?> reviews</span>
            </div>

            <div class="sc-btns">
              <a class="sc-ghost" href="/PAP/perfil.php?id=<?= (int) $seller['id_utilizador'] ?>">Ver perfil</a>
              <a class="sc-solid" href="/PAP/catalogo.php?vendedor=<?= (int) $seller['id_utilizador'] ?>">Ver anuncios</a>
            </div>
          </article>
        <?php endforeach; ?>
      <?php else: ?>
        <div class="empty-state"><h4>Sem vendedores em destaque</h4><p>Assim que houver mais anuncios ativos, esta area ganha vida.</p></div>
      <?php endif; ?>
    </div>
  </section>

  <section class="section section-trending" id="produtos">
    <div class="sec-hd">
      <div>
        <span class="sec-tag">Novidades</span>
        <h2>Produtos frescos a entrar</h2>
      </div>
      <a class="sec-more" href="/PAP/catalogo.php">Ver tudo -&gt;</a>
    </div>

    <div class="product-grid">
      <?php if ($products): ?>
        <?php foreach (array_slice($products, 0, 8) as $product): ?>
          <?= home_product_card($product) ?>
        <?php endforeach; ?>
      <?php else: ?>
        <div class="empty-state">
          <h4>Sem produtos ativos</h4>
          <p>Ainda nao ha anuncios ativos publicados por utilizadores.</p>
          <a class="btn-p" href="/PAP/sell.php">Publicar o primeiro</a>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <section class="section section-split">
    <div class="split-l">
      <span class="sec-tag">Como funciona</span>
      <h2>Compra, fala e vende sem sair da mesma experiencia.</h2>
      <p>A Loona esta a puxar mais para marketplace social: home bonita, produtos reais, mensagens diretas e caminho curto entre descoberta e publicacao.</p>
      <div class="steps">
        <div class="step"><div class="step-n">01</div><div><strong>Explora</strong><span>Entra pelo catalogo ou pelo feed e descobre o que esta ativo.</span></div></div>
        <div class="step"><div class="step-n">02</div><div><strong>Fala</strong><span>Usa mensagens para tirar duvidas e fechar o interesse.</span></div></div>
        <div class="step"><div class="step-n">03</div><div><strong>Publica</strong><span>Cria anuncios teus e transforma o perfil numa montra viva.</span></div></div>
      </div>
    </div>

    <div class="trending-box">
      <span class="sec-tag">Mais vistos</span>
      <h3>O que esta a puxar cliques</h3>
      <div class="mini-grid">
        <?php if ($trendings): ?>
          <?php foreach ($trendings as $trend): ?>
            <a class="mini-card" href="/PAP/produto.php?id=<?= (int) $trend['id_produto'] ?>">
              <div class="mini-img">
                <?php if (!empty($trend['url_imagem'])): ?>
                  <img src="<?= esc((string) $trend['url_imagem']) ?>" alt="<?= esc((string) $trend['titulo']) ?>" loading="lazy">
                <?php endif; ?>
              </div>
              <div class="mini-info">
                <span><?= esc(mb_strimwidth((string) $trend['titulo'], 0, 28, '...')) ?></span>
                <strong><?= format_price($trend['preco'] ?? 0, (string) ($trend['moeda'] ?? 'EUR')) ?></strong>
              </div>
            </a>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="empty-state" style="grid-column:1/-1"><p>Sem destaques ainda.</p></div>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <div class="cta-band">
    <div class="cta-band-clouds"><div class="cbc cbc1"></div><div class="cbc cbc2"></div><div class="cbc cbc3"></div></div>
    <div class="cta-inner">
      <h2>
        <?php if ($isAdminUser): ?>
          Painel interno pronto para gerir.
        <?php elseif ($viewerId > 0): ?>
          Tens algo parado em casa?
        <?php else: ?>
          Entra e constroi a tua montra.
        <?php endif; ?>
      </h2>
      <p>
        <?php if ($isAdminUser): ?>
          Revendo contas, anuncios e operacao consegues dar robustez ao projeto inteiro.
        <?php elseif ($viewerId > 0): ?>
          Publica hoje um produto e faz a home parecer mais viva com conteudo real.
        <?php else: ?>
          Cria conta para guardar favoritos, receber recomendacoes e publicar os teus proprios anuncios.
        <?php endif; ?>
      </p>
      <a class="cta-btn" href="<?= $isAdminUser ? '/PAP/admin/index.php' : ($viewerId > 0 ? '/PAP/sell.php' : '/PAP/signup.php') ?>">
        <?= $isAdminUser ? 'Abrir painel' : ($viewerId > 0 ? 'Vender agora' : 'Criar conta') ?>
      </a>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>