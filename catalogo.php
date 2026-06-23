<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/app.php';

function bind_dynamic(mysqli_stmt $stmt, string $types, array &$values): void
{
    if ($types === '' || $values === []) {
        return;
    }

    $params = [$types];
    foreach ($values as $key => &$value) {
        $params[] = &$values[$key];
    }

    call_user_func_array([$stmt, 'bind_param'], $params);
}

$viewer = current_user($db);
$isAdminUser = is_admin($db);

$q = trim((string) ($_GET['q'] ?? ''));
$categoriaFilter = (int) ($_GET['categoria'] ?? 0);
$vendedorFilter = (int) ($_GET['vendedor'] ?? 0);
$condicaoFilter = trim((string) ($_GET['condicao'] ?? ''));
$page = max(1, (int) ($_GET['p'] ?? 1));
$perPage = 12;
$offset = ($page - 1) * $perPage;

$validCondicoes = ['novo', 'como_novo', 'bom', 'razoavel', 'para_pecas'];
if (!in_array($condicaoFilter, $validCondicoes, true)) {
    $condicaoFilter = '';
}

$categories = [];
$products = [];
$totalProducts = 0;
$dbNotice = '';

if ($db) {
    try {
        $catResult = $db->query(
            'SELECT c.id_categoria, c.nome, COUNT(p.id_produto) AS total
             FROM categorias c
             LEFT JOIN produtos p
                ON p.id_categoria = c.id_categoria
                AND p.estado_anuncio = "ativo"
             WHERE c.ativa = 1
             GROUP BY c.id_categoria, c.nome
             ORDER BY c.nome ASC'
        );
        if ($catResult) {
            $categories = $catResult->fetch_all(MYSQLI_ASSOC);
        }

        $where = ['p.estado_anuncio = "ativo"'];
        $types = '';
        $params = [];

        if ($categoriaFilter > 0) {
            $where[] = 'p.id_categoria = ?';
            $types .= 'i';
            $params[] = $categoriaFilter;
        }

        if ($vendedorFilter > 0) {
            $where[] = 'p.id_vendedor = ?';
            $types .= 'i';
            $params[] = $vendedorFilter;
        }

        if ($condicaoFilter !== '') {
            $where[] = 'p.condicao = ?';
            $types .= 's';
            $params[] = $condicaoFilter;
        }

        if ($q !== '') {
            $where[] = '(p.titulo LIKE ? OR p.descricao LIKE ? OR c.nome LIKE ? OR u.nome LIKE ?)';
            $types .= 'ssss';
            $needle = '%' . $q . '%';
            $params[] = $needle;
            $params[] = $needle;
            $params[] = $needle;
            $params[] = $needle;
        }

        $whereSql = ' WHERE ' . implode(' AND ', $where);

        $countSql = '
            SELECT COUNT(*) AS total
            FROM produtos p
            JOIN categorias c ON c.id_categoria = p.id_categoria
            JOIN utilizadores u ON u.id_utilizador = p.id_vendedor' . $whereSql;

        $countStmt = $db->prepare($countSql);
        $countParams = $params;
        bind_dynamic($countStmt, $types, $countParams);
        $countStmt->execute();
        $totalProducts = (int) ($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
        $pagesTotalLocal = max(1, (int) ceil($totalProducts / $perPage));
        if ($page > $pagesTotalLocal) {
            $page = $pagesTotalLocal;
            $offset = ($page - 1) * $perPage;
        }

        $listSql = '
            SELECT
                p.id_produto,
                p.titulo,
                p.preco,
                p.moeda,
                p.condicao,
                p.tipo,
                p.localizacao,
                p.negociavel,
                p.visualizacoes,
                p.criado_em,
                c.id_categoria,
                c.nome AS categoria_nome,
                m.nome AS marca_nome,
                u.id_utilizador AS vendedor_id,
                u.nome AS vendedor_nome,
                u.foto_perfil AS vendedor_foto,
                img.url_imagem
            FROM produtos p
            JOIN categorias c ON c.id_categoria = p.id_categoria
            JOIN utilizadores u ON u.id_utilizador = p.id_vendedor
            LEFT JOIN marcas m ON m.id_marca = p.id_marca
            LEFT JOIN (
                SELECT id_produto, MIN(url_imagem) AS url_imagem
                FROM produto_imagens
                GROUP BY id_produto
            ) img ON img.id_produto = p.id_produto' .
            $whereSql .
            ' ORDER BY p.criado_em DESC, p.id_produto DESC LIMIT ? OFFSET ?';

        $listStmt = $db->prepare($listSql);
        $listTypes = $types . 'ii';
        $listParams = $params;
        $listParams[] = $perPage;
        $listParams[] = $offset;
        bind_dynamic($listStmt, $listTypes, $listParams);
        $listStmt->execute();
        $products = $listStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable $e) {
        $dbNotice = 'Erro ao carregar catalogo: ' . $e->getMessage();
    }
}

$pagesTotal = max(1, (int) ceil($totalProducts / $perPage));

$selectedCategoryName = '';
foreach ($categories as $cat) {
    if ((int) $cat['id_categoria'] === $categoriaFilter) {
        $selectedCategoryName = (string) $cat['nome'];
        break;
    }
}

function catalog_query(array $overrides = []): string
{
    $params = $_GET;
    foreach ($overrides as $key => $value) {
        if ($value === null || $value === '') {
            unset($params[$key]);
        } else {
            $params[$key] = $value;
        }
    }

    $query = http_build_query($params);
    return '/PAP/catalogo.php' . ($query !== '' ? '?' . $query : '');
}
?>
<?php
$pageTitle='Catálogo'; $bodyClass='pg-catalog';
ob_start(); ?>
<div class="pbh">
  <span class="pbh-tag">Catálogo</span>
  <h1 class="pbh-title">Explora todos os produtos</h1>
  <p class="pbh-sub"><?=(int)$totalProducts?> produto(s) ativo(s)<?php if($selectedCategoryName!==''): ?> · <strong><?=esc($selectedCategoryName)?></strong><?php endif; ?><?php if($q!==''): ?> · "<strong><?=esc($q)?></strong>"<?php endif; ?></p>
  <div class="pbh-acts">
    <a class="btn-p" href="/PAP/sell.php"><span>Publicar produto</span></a>
    <a class="btn-g" href="/PAP/index.php">Voltar ao início</a>
  </div>
</div>
<?php $bannerContent=ob_get_clean();
require_once __DIR__.'/includes/header.php'; ?>

<div class="catalog-wrap">
  <?php if(!empty($db_error)): ?><div class="alert-box alert-w"><?=esc($db_error)?></div><?php endif; ?>
  <?php if($dbNotice!==''): ?><div class="alert-box alert-w"><?=esc($dbNotice)?></div><?php endif; ?>

  <div class="catalog-layout">
    <aside class="filter-panel">
      <div class="filter-card">
        <h2>Filtros</h2>
        <form method="get" action="/PAP/catalogo.php" class="filter-form">
          <div class="ff"><label>Pesquisa</label><input type="search" name="q" value="<?=esc($q)?>" placeholder="Ex: teclado"></div>
          <div class="ff">
            <label>Categoria</label>
            <select name="categoria">
              <option value="">Todas</option>
              <?php foreach($categories as $cat): ?>
              <option value="<?=(int)$cat['id_categoria']?>" <?=$categoriaFilter===(int)$cat['id_categoria']?'selected':''?>><?=esc($cat['nome'])?> (<?=(int)$cat['total']?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="ff">
            <label>Condição</label>
            <select name="condicao">
              <option value="">Qualquer</option>
              <?php foreach(['novo'=>'Novo','como_novo'=>'Como novo','bom'=>'Bom','razoavel'=>'Razoável','para_pecas'=>'Para peças'] as $v=>$l): ?>
              <option value="<?=$v?>" <?=$condicaoFilter===$v?'selected':''?>><?=$l?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="filter-acts">
            <button class="btn-apply" type="submit">Filtrar</button>
            <a class="btn-clear" href="/PAP/catalogo.php">Limpar</a>
          </div>
        </form>
      </div>
    </aside>

    <div class="catalog-results">
      <div class="results-bar"><p><?=(int)$totalProducts?> resultado(s)</p></div>
      <div class="product-grid">
        <?php if($products): foreach($products as $p): ?>
          <article class="product-card src">
            <a class="pc-img" href="/PAP/produto.php?id=<?=(int)$p['id_produto']?>">
              <?php if(!empty($p['url_imagem'])): ?><img src="<?=esc($p['url_imagem'])?>" alt="<?=esc($p['titulo'])?>" loading="lazy">
              <?php else: ?><div class="pc-noimg"><svg viewBox="0 0 48 48" fill="none"><rect x="8" y="12" width="32" height="26" rx="4" stroke="currentColor" stroke-width="1.5"/><circle cx="18" cy="22" r="4" stroke="currentColor" stroke-width="1.5"/></svg></div>
              <?php endif; ?>
              <span class="pc-badge"><?=esc($p['condicao'])?></span>
            </a>
            <div class="pc-body">
              <h3><a href="/PAP/produto.php?id=<?=(int)$p['id_produto']?>"><?=esc($p['titulo'])?></a></h3>
              <div class="pc-row"><span class="pc-price"><?=format_price($p['preco'],$p['moeda']??'EUR')?></span><span class="pc-cat"><?=esc($p['categoria_nome'])?></span></div>
              <div class="pc-sel">
                <a class="pc-ava" href="/PAP/perfil.php?id=<?=(int)$p['vendedor_id']?>">
                  <?php if(!empty($p['vendedor_foto'])): ?><img src="<?=esc($p['vendedor_foto'])?>" alt="">
                  <?php else: ?><span><?=esc(strtoupper(substr($p['vendedor_nome'],0,1)))?></span><?php endif; ?>
                </a>
                <span><a href="/PAP/perfil.php?id=<?=(int)$p['vendedor_id']?>"><?=esc($p['vendedor_nome'])?></a></span>
                <a class="pc-view" href="/PAP/produto.php?id=<?=(int)$p['id_produto']?>">Ver →</a>
              </div>
            </div>
          </article>
        <?php endforeach; else: ?>
          <div class="empty-state"><h4>Nenhum produto encontrado</h4><p>Ajusta os filtros.</p></div>
        <?php endif; ?>
      </div>
      <?php if($totalProducts>0): ?>
      <div class="pagination-bar">
        <span>Página <?=(int)$page?> de <?=(int)$pagesTotal?></span>
        <div class="pg-acts">
          <?php if($page>1): ?><a class="pg-btn pg-prev" href="<?=esc(catalog_query(['p'=>$page-1]))?>">← Anterior</a><?php endif; ?>
          <?php if($page<$pagesTotal): ?><a class="pg-btn pg-next" href="<?=esc(catalog_query(['p'=>$page+1]))?>">Seguinte →</a><?php endif; ?>
        </div>
      </div>
      <?php endif; ?>
    </div>
  </div>
  <?php require_once __DIR__.'/includes/footer.php'; ?>
</div>
