<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/app.php';
require_admin();

$tables = [];
$totalTables = 0;
$filter = trim((string) ($_GET['t'] ?? ''));
$filterError = '';
$fks = [];

if ($db) {
    $result = $db->query(
        "SELECT t.TABLE_NAME,
                t.TABLE_ROWS,
                (
                    SELECT COUNT(*)
                    FROM INFORMATION_SCHEMA.COLUMNS c
                    WHERE c.TABLE_SCHEMA = t.TABLE_SCHEMA AND c.TABLE_NAME = t.TABLE_NAME
                ) AS total_colunas
         FROM INFORMATION_SCHEMA.TABLES t
         WHERE t.TABLE_SCHEMA = DATABASE() AND t.TABLE_TYPE='BASE TABLE'
         ORDER BY t.TABLE_NAME"
    );
    if ($result) {
        $tables = $result->fetch_all(MYSQLI_ASSOC);
        $totalTables = count($tables);
    }

    $rFk = $db->query(
        "SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
         FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE()
           AND REFERENCED_TABLE_NAME IS NOT NULL
         ORDER BY TABLE_NAME"
    );
    if ($rFk) {
        $fks = $rFk->fetch_all(MYSQLI_ASSOC);
    }
}

if ($filter !== '' && $tables) {
    foreach ($tables as $table) {
        if ($table['TABLE_NAME'] === $filter) {
            header('Location: /PAP/pages/' . rawurlencode($filter) . '.php');
            exit;
        }
    }
    $filterError = 'A tabela pedida não existe: ' . $filter;
}

$searchQ = trim((string) ($_GET['q'] ?? ''));
$filteredTables = $tables;
if ($searchQ !== '') {
    $needle = mb_strtolower($searchQ);
    $filteredTables = array_filter($tables, static function ($t) use ($needle) {
        return str_contains(mb_strtolower($t['TABLE_NAME']), $needle)
            || str_contains(mb_strtolower(table_label($t['TABLE_NAME'])), $needle);
    });
}

$domainMap = [
    'utilizadores'        => 'users',
    'roles'               => 'users',
    'enderecos'           => 'users',
    'sessoes'             => 'users',
    'utilizador_seguranca'=> 'users',
    'gamificacao_perfil'  => 'users',
    'badges'              => 'users',
    'utilizador_badges'   => 'users',
    'amizades'            => 'users',

    'produtos'            => 'products',
    'categorias'          => 'products',
    'marcas'              => 'products',
    'tags'                => 'products',
    'produto_tags'        => 'products',
    'produto_imagens'     => 'products',
    'produto_variacoes'   => 'products',
    'favoritos'           => 'products',

    'carrinhos'           => 'commerce',
    'carrinho_itens'      => 'commerce',
    'encomendas'          => 'commerce',
    'encomenda_itens'     => 'commerce',
    'envios'              => 'commerce',
    'pagamentos'          => 'commerce',
    'reembolsos'          => 'commerce',
    'transacoes_vendedor' => 'commerce',

    'conversas'           => 'messaging',
    'mensagens'           => 'messaging',
    'mensagem_anexos'     => 'messaging',
    'mensagem_lidas'      => 'messaging',
    'notificacoes'        => 'messaging',

    'avaliacoes'          => 'moderation',
    'denuncias'           => 'moderation',
    'moderacao_acoes'     => 'moderation',
    'audit_log'           => 'moderation',
];

$domains = [
    'users'      => ['label' => 'Utilizadores', 'icon' => '👤', 'color' => '#7891f5'],
    'products'   => ['label' => 'Produtos',     'icon' => '📦', 'color' => '#22b573'],
    'commerce'   => ['label' => 'Comércio',     'icon' => '💳', 'color' => '#f59a20'],
    'messaging'  => ['label' => 'Mensagens',    'icon' => '💬', 'color' => '#9b59b6'],
    'moderation' => ['label' => 'Moderação',    'icon' => '🛡',  'color' => '#e05050'],
    'misc'       => ['label' => 'Outras',       'icon' => '🧩', 'color' => '#888888'],
];

$tablesByDomain = array_fill_keys(array_keys($domains), []);
foreach ($tables as $t) {
    $d = $domainMap[$t['TABLE_NAME']] ?? 'misc';
    $tablesByDomain[$d][] = $t;
}
?>
<?php
$pageTitle = 'Tabelas BD';
$bodyClass = 'pg-admin pg-tabelas';
ob_start(); ?>
<div class="pbh">
  <span class="adm-badge">⚙ Base de Dados</span>
  <h1 class="pbh-title" style="margin-top:12px">Tabelas da Base de Dados</h1>
  <p class="pbh-sub"><?= (int) $totalTables ?> tabelas · <?= count($fks) ?> relações · Estrutura da plataforma.</p>
  <div class="pbh-acts">
    <a class="btn-p" href="/PAP/admin/index.php"><span>← Dashboard</span></a>
    <a class="btn-g" href="/PAP/admin/utilizadores.php">Utilizadores</a>
  </div>
</div>
<?php $bannerContent = ob_get_clean();
require_once __DIR__ . '/../includes/header.php'; ?>

<style>
.tabelas-wrap { max-width: 1320px; margin: 0 auto; padding: 28px 24px 80px; }

.tab-switch {
  display: inline-flex; padding: 4px;
  background: var(--bg-2); border: 1px solid var(--border);
  border-radius: 14px; gap: 4px;
  margin-bottom: 20px;
}
.tab-switch button {
  background: transparent; border: 0;
  padding: 8px 18px; border-radius: 10px;
  font-size: 13px; font-weight: 600; color: var(--muted);
  cursor: pointer; transition: all .15s;
  display: inline-flex; align-items: center; gap: 6px;
}
.tab-switch button:hover { color: var(--fg); }
.tab-switch button.is-active {
  background: var(--card); color: var(--accent);
  box-shadow: 0 1px 4px rgba(16,28,60,.08);
}

.view-panel { display: none; }
.view-panel.is-active { display: block; }

/* ── Grid view ─────────────────────────────────────────── */
.tabelas-toolbar {
  display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 22px; align-items: center;
}
.tabelas-search {
  flex: 1; min-width: 220px;
  display: flex; align-items: center; gap: 10px;
  padding: 10px 16px;
  background: var(--card); border: 1px solid var(--border);
  border-radius: 14px;
}
.tabelas-search input {
  flex: 1; border: 0; outline: 0; background: transparent;
  font-size: 14px; color: var(--fg);
}
.tabelas-count {
  font-size: 13px; color: var(--muted);
  padding: 10px 16px;
  background: var(--bg-2); border-radius: 14px;
}
.tabelas-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
  gap: 14px;
}
.tbl-card {
  background: var(--card); border: 1px solid var(--border);
  border-radius: 16px; padding: 18px;
  text-decoration: none; color: var(--fg);
  display: flex; flex-direction: column; gap: 8px;
  transition: transform .15s, box-shadow .15s, border-color .15s;
}
.tbl-card:hover {
  transform: translateY(-2px);
  box-shadow: 0 8px 24px rgba(16,28,60,.10);
  border-color: var(--accent);
}
.tbl-card-icon { font-size: 22px; opacity: .8; }
.tbl-card-name {
  font-weight: 700; font-size: 15px; color: var(--fg);
  letter-spacing: -.01em;
}
.tbl-card-meta {
  font-size: 12px; color: var(--muted);
  display: flex; gap: 8px; flex-wrap: wrap;
}
.tbl-card-meta span {
  padding: 3px 8px; background: var(--bg-2); border-radius: 999px;
}

/* ── ER diagram view ───────────────────────────────────── */
.er-toolbar {
  display: flex; gap: 12px; flex-wrap: wrap;
  align-items: center; margin-bottom: 20px;
}
.er-legend {
  display: flex; gap: 8px; flex-wrap: wrap;
}
.er-legend-item {
  display: inline-flex; align-items: center; gap: 6px;
  padding: 6px 12px;
  background: var(--card); border: 1px solid var(--border);
  border-radius: 999px;
  font-size: 12px; font-weight: 600;
  cursor: pointer;
  transition: transform .15s;
}
.er-legend-item:hover { transform: translateY(-1px); }
.er-legend-item .dot {
  width: 10px; height: 10px; border-radius: 50%;
}
.er-legend-item.is-dimmed { opacity: .35; }

.er-canvas {
  position: relative;
  background:
    radial-gradient(circle at 20% 30%, rgba(120,145,245,.06), transparent 40%),
    radial-gradient(circle at 80% 70%, rgba(34,181,115,.05), transparent 45%),
    var(--card);
  border: 1px solid var(--border);
  border-radius: 22px;
  padding: 28px;
  overflow: hidden;
}
[data-theme="dark"] .er-canvas {
  background:
    radial-gradient(circle at 20% 30%, rgba(120,145,245,.10), transparent 40%),
    radial-gradient(circle at 80% 70%, rgba(34,181,115,.08), transparent 45%),
    var(--card);
}

.er-grid {
  position: relative;
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
  gap: 20px;
  z-index: 2;
}

.er-cluster {
  background: var(--bg-2);
  border: 1px solid var(--border);
  border-radius: 18px;
  padding: 16px;
  position: relative;
}
[data-theme="dark"] .er-cluster { background: rgba(255,255,255,.02); }
.er-cluster::before {
  content: '';
  position: absolute;
  top: 0; left: 16px; right: 16px;
  height: 3px;
  border-radius: 0 0 99px 99px;
  background: var(--cluster-color, var(--accent));
}
.er-cluster-hd {
  display: flex; align-items: center; gap: 8px;
  margin-bottom: 12px;
  font-weight: 700; font-size: 13px;
  color: var(--cluster-color, var(--fg));
  letter-spacing: .02em;
  text-transform: uppercase;
}
.er-cluster-hd .er-cluster-icon { font-size: 16px; }
.er-cluster-hd .er-cluster-count {
  margin-left: auto;
  background: var(--card); color: var(--muted);
  padding: 2px 8px; border-radius: 999px;
  font-size: 11px; font-weight: 600;
}

.er-tables {
  display: flex; flex-direction: column; gap: 6px;
}
.er-table {
  display: flex; align-items: center; gap: 8px;
  padding: 9px 12px;
  background: var(--card); border: 1px solid var(--border);
  border-radius: 10px;
  text-decoration: none; color: var(--fg);
  font-size: 13px; font-weight: 500;
  transition: transform .12s, border-color .12s, box-shadow .12s;
  position: relative;
}
.er-table:hover {
  transform: translateX(3px);
  border-color: var(--cluster-color, var(--accent));
  box-shadow: 0 4px 12px rgba(16,28,60,.06);
}
.er-table.is-highlighted {
  border-color: var(--cluster-color, var(--accent));
  background: color-mix(in srgb, var(--cluster-color, var(--accent)) 8%, var(--card));
}
.er-table.is-dimmed { opacity: .25; }
.er-table-name { flex: 1; }
.er-table-meta {
  font-size: 10px; color: var(--muted);
  padding: 2px 7px; background: var(--bg-2); border-radius: 999px;
  font-weight: 600;
}
.er-table-arrow {
  display: inline-block;
  font-size: 11px; color: var(--cluster-color, var(--accent));
  opacity: .6;
}

/* SVG overlay for FK lines — ABOVE clusters so lines are visible */
.er-lines {
  position: absolute; inset: 0;
  pointer-events: none;
  z-index: 5;
}
.er-line {
  fill: none;
  color: var(--accent);
  stroke: currentColor;
  stroke-width: 2;
  stroke-linecap: round;
  opacity: .9;
  filter: drop-shadow(0 0 6px color-mix(in srgb, var(--accent) 45%, transparent));
}

.er-fk-card {
  margin-top: 22px;
  padding: 16px 18px;
  background: var(--bg-2);
  border-radius: 14px;
  font-size: 12px;
  color: var(--muted);
  line-height: 1.6;
}
.er-fk-card strong { color: var(--fg); font-weight: 600; }
.er-fk-card code {
  background: var(--card); padding: 1px 6px;
  border-radius: 5px; font-family: 'SF Mono', Consolas, monospace;
  color: var(--accent); font-size: 11px;
}

@media (max-width: 720px) {
  .tabelas-wrap { padding: 20px 16px 60px; }
  .tabelas-grid { grid-template-columns: repeat(2, 1fr); gap: 10px; }
  .tbl-card { padding: 14px; border-radius: 14px; }
  .tbl-card-name { font-size: 13px; }
  .tabelas-count { padding: 8px 12px; font-size: 12px; }
  .er-canvas { padding: 16px; border-radius: 16px; }
  .er-grid { grid-template-columns: 1fr; gap: 14px; }
  .er-cluster { padding: 14px; }
}
</style>

<div class="tabelas-wrap">
  <?php if (!empty($db_error)): ?><div class="alert-box alert-e"><?= esc($db_error) ?></div><?php endif; ?>
  <?php if (!empty($filterError)): ?><div class="alert-box alert-w"><?= esc($filterError) ?></div><?php endif; ?>

  <div class="tab-switch" role="tablist">
    <button type="button" data-view="grid" class="is-active">📋 Grelha</button>
    <button type="button" data-view="er">🗺 Diagrama ER</button>
  </div>

  <!-- ───────── GRID VIEW ───────── -->
  <div class="view-panel is-active" data-panel="grid">
    <form method="get" class="tabelas-toolbar" action="/PAP/admin/tabelas.php">
      <div class="tabelas-search">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>
        </svg>
        <input type="search" name="q" value="<?= esc($searchQ) ?>" placeholder="Procurar tabela…" aria-label="Procurar tabela">
      </div>
      <div class="tabelas-count"><?= count($filteredTables) ?> de <?= $totalTables ?></div>
    </form>

    <?php if ($filteredTables): ?>
      <div class="tabelas-grid">
        <?php foreach ($filteredTables as $t): ?>
          <a class="tbl-card" href="/PAP/pages/<?= esc($t['TABLE_NAME']) ?>.php">
            <span class="tbl-card-icon">🗃️</span>
            <span class="tbl-card-name"><?= esc(table_label($t['TABLE_NAME'])) ?></span>
            <div class="tbl-card-meta">
              <span><?= (int) $t['total_colunas'] ?> col.</span>
              <span>~<?= (int) $t['TABLE_ROWS'] ?> linhas</span>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="empty-state">
        <h4>Nenhuma tabela encontrada</h4>
        <p><?= $searchQ !== '' ? 'Ajusta o termo de pesquisa.' : 'Confirma config/db.php.' ?></p>
      </div>
    <?php endif; ?>
  </div>

  <!-- ───────── ER DIAGRAM VIEW ───────── -->
  <div class="view-panel" data-panel="er">
    <div class="er-toolbar">
      <div class="er-legend" id="erLegend">
        <?php foreach ($domains as $key => $info): if (empty($tablesByDomain[$key])) continue; ?>
          <button type="button" class="er-legend-item" data-domain="<?= esc($key) ?>">
            <span class="dot" style="background:<?= esc($info['color']) ?>"></span>
            <?= esc($info['icon']) ?> <?= esc($info['label']) ?>
          </button>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="er-canvas">
      <svg class="er-lines" id="erLines" aria-hidden="true">
        <defs>
          <marker id="erArrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse">
            <path d="M 0 0 L 10 5 L 0 10 z" fill="currentColor"/>
          </marker>
        </defs>
      </svg>

      <div class="er-grid" id="erGrid">
        <?php foreach ($domains as $key => $info): ?>
          <?php if (empty($tablesByDomain[$key])) continue; ?>
          <div class="er-cluster" data-cluster="<?= esc($key) ?>" style="--cluster-color:<?= esc($info['color']) ?>">
            <div class="er-cluster-hd">
              <span class="er-cluster-icon"><?= esc($info['icon']) ?></span>
              <span><?= esc($info['label']) ?></span>
              <span class="er-cluster-count"><?= count($tablesByDomain[$key]) ?></span>
            </div>
            <div class="er-tables">
              <?php foreach ($tablesByDomain[$key] as $t): ?>
                <?php
                  $tName = $t['TABLE_NAME'];
                  $hasFkOut = false;
                  foreach ($fks as $fk) {
                      if ($fk['TABLE_NAME'] === $tName) { $hasFkOut = true; break; }
                  }
                ?>
                <a class="er-table" href="/PAP/pages/<?= esc($tName) ?>.php" data-table="<?= esc($tName) ?>">
                  <span class="er-table-name"><?= esc(table_label($tName)) ?></span>
                  <span class="er-table-meta"><?= (int) $t['total_colunas'] ?>c</span>
                  <?php if ($hasFkOut): ?><span class="er-table-arrow">↗</span><?php endif; ?>
                </a>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="er-fk-card">
      <strong>Como ler:</strong> Cada bloco representa um domínio. Passa o rato sobre uma tabela para destacar as suas relações.
      As setas <code>↗</code> indicam tabelas que dependem de outras via foreign key.
      Total: <strong><?= count($fks) ?></strong> relações entre <strong><?= $totalTables ?></strong> tabelas.
    </div>
  </div>

  <?php require_once __DIR__ . '/../includes/footer.php'; ?>
</div>

<script id="erFkData" type="application/json"><?= json_encode($fks, JSON_UNESCAPED_UNICODE) ?></script>
<script>
(function () {
  // ─── Tab switching ───
  const tabs   = document.querySelectorAll('.tab-switch button');
  const panels = document.querySelectorAll('.view-panel');
  tabs.forEach(b => b.addEventListener('click', () => {
    const view = b.dataset.view;
    tabs.forEach(x => x.classList.toggle('is-active', x === b));
    panels.forEach(p => p.classList.toggle('is-active', p.dataset.panel === view));
    if (view === 'er') requestAnimationFrame(drawLines);
  }));

  // ─── ER hover highlight ───
  const fks    = JSON.parse(document.getElementById('erFkData').textContent || '[]');
  const grid   = document.getElementById('erGrid');
  const svg    = document.getElementById('erLines');
  const tables = grid.querySelectorAll('.er-table');

  function relatedOf(tableName) {
    const out = new Set();
    fks.forEach(f => {
      if (f.TABLE_NAME === tableName) out.add(f.REFERENCED_TABLE_NAME);
      if (f.REFERENCED_TABLE_NAME === tableName) out.add(f.TABLE_NAME);
    });
    return out;
  }

  function highlightTable(tableName) {
    if (!tableName) {
      tables.forEach(t => { t.classList.remove('is-highlighted','is-dimmed'); });
      drawLines();
      return;
    }
    const related = relatedOf(tableName);
    tables.forEach(t => {
      const n = t.dataset.table;
      if (n === tableName) {
        t.classList.add('is-highlighted');
        t.classList.remove('is-dimmed');
      } else if (related.has(n)) {
        t.classList.add('is-highlighted');
        t.classList.remove('is-dimmed');
      } else {
        t.classList.add('is-dimmed');
        t.classList.remove('is-highlighted');
      }
    });
    drawLines(tableName);
  }

  tables.forEach(t => {
    t.addEventListener('mouseenter', () => highlightTable(t.dataset.table));
    t.addEventListener('mouseleave', () => highlightTable(null));
    t.addEventListener('focus',      () => highlightTable(t.dataset.table));
    t.addEventListener('blur',       () => highlightTable(null));
  });

  // ─── Legend filter ───
  const legend = document.querySelectorAll('.er-legend-item');
  legend.forEach(btn => btn.addEventListener('click', () => {
    btn.classList.toggle('is-dimmed');
    const active = Array.from(legend).filter(b => !b.classList.contains('is-dimmed')).map(b => b.dataset.domain);
    document.querySelectorAll('.er-cluster').forEach(c => {
      c.style.display = active.includes(c.dataset.cluster) ? '' : 'none';
    });
    requestAnimationFrame(() => drawLines());
  }));

  // ─── SVG connection lines ───
  // Keep <defs> so marker survives redraws
  const defs = svg.querySelector('defs');

  function drawLines(focusTable = null) {
    if (!grid || !svg) return;
    const canvasEl = grid.parentElement;
    const canvas = canvasEl.getBoundingClientRect();
    svg.setAttribute('viewBox', `0 0 ${canvas.width} ${canvas.height}`);
    svg.setAttribute('width', canvas.width);
    svg.setAttribute('height', canvas.height);

    // Clear previous paths but keep <defs>
    while (svg.lastChild && svg.lastChild !== defs) svg.removeChild(svg.lastChild);

    if (!focusTable) return; // No lines when nothing is hovered — keep it clean

    const cache = {};
    tables.forEach(t => {
      const n = t.dataset.table;
      if (t.offsetParent === null) return;
      const r = t.getBoundingClientRect();
      cache[n] = {
        left:   r.left   - canvas.left,
        right:  r.right  - canvas.left,
        top:    r.top    - canvas.top,
        bottom: r.bottom - canvas.top,
        y:      r.top    - canvas.top + r.height / 2,
      };
    });

    const NS = 'http://www.w3.org/2000/svg';
    fks.forEach(f => {
      const isActive = (f.TABLE_NAME === focusTable || f.REFERENCED_TABLE_NAME === focusTable);
      if (!isActive) return;
      const a = cache[f.TABLE_NAME];
      const b = cache[f.REFERENCED_TABLE_NAME];
      if (!a || !b) return;

      const aLeftCloser = Math.abs(a.left - b.right) < Math.abs(a.right - b.left);
      const ax = aLeftCloser ? a.left : a.right;
      const bx = aLeftCloser ? b.right : b.left;
      // pull line just inside the box edge so arrow tip sits at the card
      const inset = 6;
      const ax2 = aLeftCloser ? ax - inset : ax + inset;
      const bx2 = aLeftCloser ? bx + inset : bx - inset;
      const ay = a.y, by = b.y;
      const dx = Math.abs(bx2 - ax2);
      const curve = Math.min(120, Math.max(40, dx * 0.45));
      const c1x = aLeftCloser ? ax2 - curve : ax2 + curve;
      const c2x = aLeftCloser ? bx2 + curve : bx2 - curve;
      const path = `M ${ax2} ${ay} C ${c1x} ${ay}, ${c2x} ${by}, ${bx2} ${by}`;

      const p = document.createElementNS(NS, 'path');
      p.setAttribute('d', path);
      p.setAttribute('class', 'er-line is-active');
      p.setAttribute('marker-end', 'url(#erArrow)');
      svg.appendChild(p);
    });
  }

  // Redraw on resize
  let to;
  window.addEventListener('resize', () => {
    clearTimeout(to);
    to = setTimeout(drawLines, 100);
  });

  // Initial draw if ER is opened from URL hash
  if (location.hash === '#er') {
    document.querySelector('.tab-switch button[data-view="er"]').click();
  }
})();
</script>
