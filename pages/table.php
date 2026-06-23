<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/app.php';
require_admin();

// $table is set by the calling file (e.g. produtos.php sets $table = 'produtos')
$table = preg_replace('/[^a-z0-9_]/i', '', (string) ($table ?? ''));
if ($table === '') {
    http_response_code(400);
    die('Tabela não especificada.');
}

$perPage   = 50;
$page      = max(1, (int) ($_GET['p'] ?? 1));
$search    = trim((string) ($_GET['s'] ?? ''));
$deleteId  = (int) ($_POST['_delete_id'] ?? 0);
$pkCol     = '';
$columns   = [];
$rows      = [];
$total     = 0;
$flashMsg  = '';
$errors    = [];

if ($db) {
    try {
        // Verify table exists in this DB to prevent SQL injection
        $tableCheck = $db->prepare(
            "SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1"
        );
        $tableCheck->bind_param('s', $table);
        $tableCheck->execute();
        if (!$tableCheck->get_result()->fetch_assoc()) {
            http_response_code(404);
            die('Tabela não encontrada: ' . htmlspecialchars($table, ENT_QUOTES));
        }

        // Get columns
        $colResult = $db->query("SHOW COLUMNS FROM `$table`");
        if ($colResult) {
            $columns = $colResult->fetch_all(MYSQLI_ASSOC);
            // Use first PRIMARY KEY column as the pk
            foreach ($columns as $col) {
                if ($col['Key'] === 'PRI') {
                    $pkCol = $col['Field'];
                    break;
                }
            }
            if ($pkCol === '') {
                $pkCol = $columns[0]['Field'] ?? '';
            }
        }

        // Delete row
        if ($deleteId > 0 && $pkCol !== '' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $del = $db->prepare("DELETE FROM `$table` WHERE `$pkCol` = ? LIMIT 1");
            $del->bind_param('s', $deleteId);
            $del->execute();
            $flashMsg = 'Linha #' . $deleteId . ' apagada.';
        }

        // Build search WHERE across all text-like columns
        $searchWhere = '';
        $searchParams = [];
        $searchTypes  = '';
        if ($search !== '' && $columns) {
            $likeCols = [];
            foreach ($columns as $col) {
                $t = strtolower($col['Type']);
                if (str_contains($t, 'char') || str_contains($t, 'text') || str_contains($t, 'enum')) {
                    $likeCols[] = '`' . $col['Field'] . '` LIKE ?';
                    $searchParams[] = '%' . $search . '%';
                    $searchTypes   .= 's';
                }
            }
            if ($likeCols) {
                $searchWhere = ' WHERE ' . implode(' OR ', $likeCols);
            }
        }

        // Count
        $countSql = "SELECT COUNT(*) AS total FROM `$table`" . $searchWhere;
        $countStmt = $db->prepare($countSql);
        if ($searchTypes !== '') {
            $countStmt->bind_param($searchTypes, ...$searchParams);
        }
        $countStmt->execute();
        $total = (int) ($countStmt->get_result()->fetch_assoc()['total'] ?? 0);

        $pagesTotal = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pagesTotal);
        $offset = ($page - 1) * $perPage;

        // Fetch rows
        $listSql = "SELECT * FROM `$table`" . $searchWhere . " ORDER BY `$pkCol` DESC LIMIT ? OFFSET ?";
        $listStmt = $db->prepare($listSql);
        $listTypes  = $searchTypes . 'ii';
        $listParams = array_merge($searchParams, [$perPage, $offset]);
        $listStmt->bind_param($listTypes, ...$listParams);
        $listStmt->execute();
        $rows = $listStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    } catch (Throwable $e) {
        $errors[] = 'Erro: ' . $e->getMessage();
    }
}

$pageTitle = table_label($table);
$bodyClass = 'pg-admin';
ob_start();
?>
<div class="pbh">
  <span class="adm-badge">⚙ Base de Dados</span>
  <h1 class="pbh-title" style="margin-top:12px"><?= esc(table_label($table)) ?></h1>
  <p class="pbh-sub"><?= (int)$total ?> linha(s) · <?= count($columns) ?> colunas</p>
  <div class="pbh-acts">
    <a class="btn-p" href="/PAP/admin/tabelas.php"><span>← Tabelas</span></a>
    <a class="btn-g" href="/PAP/admin/index.php">Dashboard</a>
  </div>
</div>
<?php $bannerContent = ob_get_clean();
require_once __DIR__ . '/../includes/header.php'; ?>

<div class="admin-wrap">
  <?php if (!empty($db_error)): ?><div class="alert-box alert-e"><?= esc($db_error) ?></div><?php endif; ?>
  <?php foreach ($errors as $err): ?><div class="alert-box alert-e"><?= esc($err) ?></div><?php endforeach; ?>
  <?php if ($flashMsg !== ''): ?><div class="alert-box alert-s"><?= esc($flashMsg) ?></div><?php endif; ?>

  <section class="section sr">
    <div class="sec-hd">
      <div><span class="sec-tag">Tabela</span><h2><?= esc(table_label($table)) ?></h2></div>
    </div>

    <form method="get" style="display:flex;gap:10px;margin-bottom:18px">
      <input type="hidden" name="p" value="1">
      <input type="search" name="s" value="<?= esc($search) ?>" placeholder="Pesquisar…"
             style="padding:8px 14px;border:1px solid var(--border);border-radius:10px;background:var(--card);color:var(--fg);font-size:.88rem;flex:1;max-width:360px">
      <button type="submit" class="btn-sm btn-sm-s">Filtrar</button>
      <?php if ($search !== ''): ?><a class="btn-sm btn-sm-g" href="?">Limpar</a><?php endif; ?>
    </form>

    <?php if ($rows && $columns): ?>
    <div class="admin-table-wrap" style="overflow-x:auto">
      <table class="admin-table" style="font-size:.78rem;min-width:600px">
        <thead>
          <tr>
            <?php foreach ($columns as $col): ?>
              <th style="white-space:nowrap"><?= esc($col['Field']) ?></th>
            <?php endforeach; ?>
            <?php if ($pkCol !== ''): ?><th>Ações</th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
          <tr>
            <?php foreach ($columns as $col): ?>
              <td style="max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?= esc((string)($row[$col['Field']] ?? '')) ?>">
                <?php
                $val = $row[$col['Field']] ?? null;
                if ($val === null) {
                    echo '<span style="color:var(--muted);font-style:italic">NULL</span>';
                } elseif (strlen((string)$val) > 60) {
                    echo esc(substr((string)$val, 0, 60)) . '…';
                } else {
                    echo esc((string)$val);
                }
                ?>
              </td>
            <?php endforeach; ?>
            <?php if ($pkCol !== ''): ?>
            <td>
              <form method="post" onsubmit="return confirm('Apagar esta linha?')">
                <input type="hidden" name="_delete_id" value="<?= esc((string)($row[$pkCol] ?? '')) ?>">
                <button class="btn-sm" style="background:#fee2e2;color:#b91c1c;border:none;padding:4px 10px;border-radius:6px;cursor:pointer;font-size:.75rem" type="submit">Apagar</button>
              </form>
            </td>
            <?php endif; ?>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($total > $perPage): ?>
    <div class="pagination-bar" style="margin-top:16px">
      <span>Página <?= (int)$page ?> de <?= (int)$pagesTotal ?></span>
      <div class="pg-acts">
        <?php if ($page > 1): ?>
          <a class="pg-btn pg-prev" href="?p=<?= $page-1 ?>&s=<?= urlencode($search) ?>">← Anterior</a>
        <?php endif; ?>
        <?php if ($page < $pagesTotal): ?>
          <a class="pg-btn pg-next" href="?p=<?= $page+1 ?>&s=<?= urlencode($search) ?>">Seguinte →</a>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <?php else: ?>
    <div class="empty-state"><h4>Sem dados<?= $search !== '' ? ' para "' . esc($search) . '"' : '' ?></h4></div>
    <?php endif; ?>
  </section>

  <?php require_once __DIR__ . '/../includes/footer.php'; ?>
</div>
