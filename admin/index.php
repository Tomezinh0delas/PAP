<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/app.php';
require_admin();

$user = current_user($db);

$stats = [
    'utilizadores'    => 0,
    'produtos'        => 0,
    'produtos_ativos' => 0,
    'encomendas'      => 0,
    'encomendas_pagas'=> 0,
    'favoritos'       => 0,
    'avaliacoes'      => 0,
    'receita_total'   => 0.0,
];

$roleBreakdown  = [];
$recentUsers    = [];
$recentProducts = [];
$recentOrders   = [];
$adminAlert     = '';

if ($db) {
    try {
        $countQueries = [
            'utilizadores'     => 'SELECT COUNT(*) AS total FROM utilizadores',
            'produtos'         => 'SELECT COUNT(*) AS total FROM produtos',
            'produtos_ativos'  => 'SELECT COUNT(*) AS total FROM produtos WHERE estado_anuncio = "ativo"',
            'encomendas'       => 'SELECT COUNT(*) AS total FROM encomendas',
            'encomendas_pagas' => 'SELECT COUNT(*) AS total FROM encomendas WHERE estado IN ("paga","em_preparacao","enviada","concluida")',
            'favoritos'        => 'SELECT COUNT(*) AS total FROM favoritos',
            'avaliacoes'       => 'SELECT COUNT(*) AS total FROM avaliacoes',
        ];
        foreach ($countQueries as $key => $sql) {
            $r = $db->query($sql);
            if ($r) $stats[$key] = (int)($r->fetch_assoc()['total'] ?? 0);
        }

        $rv = $db->query('SELECT COALESCE(SUM(total),0) AS total FROM encomendas WHERE estado IN ("paga","em_preparacao","enviada","concluida")');
        if ($rv) $stats['receita_total'] = (float)($rv->fetch_assoc()['total'] ?? 0);

        $rr = $db->query('SELECT r.nome AS role_nome, COUNT(u.id_utilizador) AS total FROM roles r LEFT JOIN utilizadores u ON u.id_role=r.id_role GROUP BY r.id_role,r.nome ORDER BY total DESC');
        if ($rr) $roleBreakdown = $rr->fetch_all(MYSQLI_ASSOC);

        $ru = $db->query('SELECT u.id_utilizador,u.nome,u.email,u.foto_perfil,u.estado_conta,u.criado_em,r.nome AS role_nome FROM utilizadores u LEFT JOIN roles r ON r.id_role=u.id_role ORDER BY u.criado_em DESC,u.id_utilizador DESC LIMIT 6');
        if ($ru) $recentUsers = $ru->fetch_all(MYSQLI_ASSOC);

        $rp = $db->query('SELECT p.id_produto,p.titulo,p.preco,p.moeda,p.estado_anuncio,p.criado_em,c.nome AS categoria_nome,u.nome AS vendedor_nome,img.url_imagem FROM produtos p JOIN utilizadores u ON u.id_utilizador=p.id_vendedor JOIN categorias c ON c.id_categoria=p.id_categoria LEFT JOIN (SELECT id_produto,MIN(url_imagem) AS url_imagem FROM produto_imagens GROUP BY id_produto) img ON img.id_produto=p.id_produto ORDER BY p.criado_em DESC,p.id_produto DESC LIMIT 5');
        if ($rp) $recentProducts = $rp->fetch_all(MYSQLI_ASSOC);

        $ro = $db->query('SELECT e.id_encomenda,e.total,e.moeda,e.estado,e.criado_em,u.nome AS comprador_nome FROM encomendas e JOIN utilizadores u ON u.id_utilizador=e.id_comprador ORDER BY e.criado_em DESC,e.id_encomenda DESC LIMIT 6');
        if ($ro) $recentOrders = $ro->fetch_all(MYSQLI_ASSOC);

    } catch (Throwable $e) {
        $adminAlert = 'Erro ao carregar dashboard: ' . $e->getMessage();
    }
}

$bootstrapMode = is_bootstrap_admin($db);

$orderStateLabel = [
    'pendente'       => ['Pendente',    '#f59a20'],
    'paga'           => ['Paga',        '#22b573'],
    'em_preparacao'  => ['Preparação',  '#4898d4'],
    'enviada'        => ['Enviada',     '#9b59b6'],
    'concluida'      => ['Concluída',   '#22b573'],
    'cancelada'      => ['Cancelada',   '#e05050'],
    'reembolsada'    => ['Reembolsada', '#e05050'],
];
$productStateLabel = [
    'ativo'     => ['Ativo',    '#22b573'],
    'inativo'   => ['Inativo',  '#aaa'],
    'vendido'   => ['Vendido',  '#4898d4'],
    'removido'  => ['Removido', '#e05050'],
];
?>
<?php
$pageTitle = 'Painel Gestor';
$bodyClass = 'pg-admin';
ob_start(); ?>
<div class="pbh adm-hero">
  <div class="adm-hero-left">
    <span class="adm-chip">
      <svg width="13" height="13" viewBox="0 0 20 20" fill="none"><path d="M10 2a8 8 0 100 16A8 8 0 0010 2zm0 3.5a2.5 2.5 0 110 5 2.5 2.5 0 010-5zM5.2 15a5.5 5.5 0 009.6 0H5.2z" fill="currentColor"/></svg>
      Área Gestor
    </span>
    <h1 class="pbh-title" style="margin-top:10px">Olá, <?=esc($user['nome']??'Gestor')?></h1>
    <p class="pbh-sub">Bem-vindo ao painel de controlo. Aqui tens uma visão geral da plataforma.</p>
    <div class="pbh-acts" style="margin-top:20px">
      <a class="btn-p" href="/PAP/admin/utilizadores.php">Gerir Utilizadores</a>
      <a class="btn-g" href="/PAP/admin/tabelas.php">Base de Dados</a>
    </div>
  </div>
  <div class="adm-hero-chips">
    <div class="adm-hero-chip"><span><?=(int)$stats['utilizadores']?></span>Utilizadores</div>
    <div class="adm-hero-chip"><span><?=(int)$stats['produtos_ativos']?></span>Produtos ativos</div>
    <div class="adm-hero-chip"><span><?=(int)$stats['encomendas']?></span>Encomendas</div>
    <div class="adm-hero-chip adm-hero-chip--green"><span><?=format_price($stats['receita_total'],'EUR')?></span>Receita</div>
  </div>
</div>
<?php $bannerContent = ob_get_clean();
require_once __DIR__ . '/../includes/header.php'; ?>

<style>
/* ── Admin Dashboard Styles ──────────────────────────────────── */
.pg-admin .admin-wrap { max-width: 1280px; margin: 0 auto; padding: 0 32px 100px; }

/* Hero banner extras */
.adm-hero { display: flex; align-items: flex-end; justify-content: space-between; flex-wrap: wrap; gap: 24px; }
.adm-chip {
  display: inline-flex; align-items: center; gap: 6px;
  background: rgba(255,255,255,.18); color: #fff;
  border: 1px solid rgba(255,255,255,.3); border-radius: 999px;
  padding: 5px 14px; font-size: .72rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase;
  backdrop-filter: blur(4px);
}
.adm-hero-chips { display: flex; gap: 12px; flex-wrap: wrap; }
.adm-hero-chip {
  background: rgba(255,255,255,.15); border: 1px solid rgba(255,255,255,.25);
  border-radius: 16px; padding: 12px 20px; text-align: center;
  backdrop-filter: blur(6px); min-width: 110px;
  color: rgba(255,255,255,.9); font-size: .72rem; font-weight: 600; letter-spacing: .04em;
}
.adm-hero-chip span {
  display: block; font-family: 'Sora', sans-serif; font-size: 1.45rem; font-weight: 800;
  color: #fff; margin-bottom: 2px;
}
.adm-hero-chip--green { background: rgba(34,181,115,.22); border-color: rgba(34,181,115,.35); }

/* Alerts */
.adm-alert { border-radius: 12px; padding: 14px 18px; margin-bottom: 16px; font-size: .88rem; font-weight: 500; }
.adm-alert-w { background: rgba(245,160,32,.08); color: #a06500; border: 1px solid rgba(245,160,32,.25); }
.adm-alert-e { background: rgba(224,80,80,.08);  color: #b02020; border: 1px solid rgba(224,80,80,.25); }

/* Section title */
.adm-sec { margin: 48px 0 20px; }
.adm-sec-row { display: flex; align-items: flex-end; justify-content: space-between; margin-bottom: 18px; }
.adm-sec-tag { display: block; font-size: .68rem; font-weight: 700; letter-spacing: .2em; text-transform: uppercase; color: var(--teal); margin-bottom: 5px; }
.adm-sec-title { font-size: 1.3rem; font-weight: 700; color: var(--navy); letter-spacing: -.02em; margin: 0; }
.adm-sec-link { font-size: .82rem; font-weight: 600; color: var(--text2); text-decoration: none; transition: color .2s; }
.adm-sec-link:hover { color: var(--teal); }

/* ── Stat cards ──────────────────────────────────────────────── */
.stat-row { display: grid; grid-template-columns: repeat(6, 1fr); gap: 16px; margin-top: 48px; }
@media (max-width: 1100px) { .stat-row { grid-template-columns: repeat(3, 1fr); } }
@media (max-width: 640px)  { .stat-row { grid-template-columns: repeat(2, 1fr); } }

.sc {
  background: var(--card); border-radius: 18px; border: 1px solid var(--line);
  padding: 22px 20px 18px; position: relative; overflow: hidden;
  box-shadow: 0 2px 10px rgba(0,20,60,.055);
  transition: transform .2s, box-shadow .2s;
}
.sc:hover { transform: translateY(-3px); box-shadow: 0 8px 28px rgba(0,20,60,.10); }
.sc::before {
  content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px;
  border-radius: 18px 18px 0 0;
  background: var(--sc-color, var(--teal));
}
.sc-icon {
  width: 38px; height: 38px; border-radius: 10px;
  display: flex; align-items: center; justify-content: center;
  background: color-mix(in srgb, var(--sc-color, var(--teal)) 12%, transparent);
  margin-bottom: 14px;
}
.sc-icon svg { width: 18px; height: 18px; color: var(--sc-color, var(--teal)); }
.sc-val { font-family: 'Sora', sans-serif; font-size: 2rem; font-weight: 800; color: var(--navy); line-height: 1; }
.sc-label { font-size: .75rem; font-weight: 600; color: var(--text2); margin-top: 4px; text-transform: uppercase; letter-spacing: .08em; }
.sc-sub { font-size: .78rem; color: var(--text2); margin-top: 6px; }
.sc-sub strong { color: var(--sc-color, var(--teal)); font-weight: 600; }

/* ── Quick actions ───────────────────────────────────────────── */
.qa-grid { display: grid; grid-template-columns: repeat(6, 1fr); gap: 14px; }
@media (max-width: 1100px) { .qa-grid { grid-template-columns: repeat(3, 1fr); } }
@media (max-width: 640px)  { .qa-grid { grid-template-columns: repeat(2, 1fr); } }

.qa {
  display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 10px;
  background: var(--card); border: 1px solid var(--line); border-radius: 16px;
  padding: 22px 12px; text-decoration: none; color: var(--navy);
  transition: transform .2s, box-shadow .2s, border-color .2s;
  text-align: center;
}
.qa:hover {
  transform: translateY(-3px); box-shadow: 0 8px 28px rgba(0,20,60,.10);
  border-color: color-mix(in srgb, var(--qa-color, var(--teal)) 40%, transparent);
}
.qa-icon {
  width: 46px; height: 46px; border-radius: 13px;
  display: flex; align-items: center; justify-content: center;
  background: color-mix(in srgb, var(--qa-color, var(--teal)) 12%, transparent);
  transition: background .2s;
}
.qa:hover .qa-icon { background: color-mix(in srgb, var(--qa-color, var(--teal)) 20%, transparent); }
.qa-icon svg { width: 22px; height: 22px; color: var(--qa-color, var(--teal)); }
.qa-label { font-size: .82rem; font-weight: 700; color: var(--navy); }
.qa-desc { font-size: .7rem; color: var(--text2); line-height: 1.4; }

/* ── Two-col layout ──────────────────────────────────────────── */
.adm-cols { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
.adm-cols-3 { display: grid; grid-template-columns: 2fr 1fr; gap: 20px; }
@media (max-width: 860px) { .adm-cols, .adm-cols-3 { grid-template-columns: 1fr; } }

/* ── Panel card ──────────────────────────────────────────────── */
.adm-card {
  background: var(--card); border: 1px solid var(--line); border-radius: 18px;
  box-shadow: 0 2px 10px rgba(0,20,60,.055); overflow: hidden;
}
.adm-card-hd {
  display: flex; align-items: center; justify-content: space-between;
  padding: 18px 22px 14px; border-bottom: 1px solid var(--line);
}
.adm-card-hd h3 { font-size: 1rem; font-weight: 700; color: var(--navy); margin: 0; }
.adm-card-hd a  { font-size: .78rem; font-weight: 600; color: var(--teal); text-decoration: none; }
.adm-card-hd a:hover { text-decoration: underline; }
.adm-card-body { padding: 8px 0; }

/* ── Row inside panel ────────────────────────────────────────── */
.adm-row {
  display: flex; align-items: center; gap: 12px;
  padding: 11px 22px; transition: background .15s;
}
.adm-row:hover { background: rgba(72,152,212,.04); }
.adm-row-av {
  width: 36px; height: 36px; border-radius: 50%; flex-shrink: 0;
  object-fit: cover; background: var(--sky-mid);
  display: flex; align-items: center; justify-content: center;
  font-size: .82rem; font-weight: 700; color: #fff;
  font-family: 'Sora', sans-serif;
}
.adm-row-av img { width: 36px; height: 36px; border-radius: 50%; object-fit: cover; display: block; }
.adm-row-info { flex: 1; min-width: 0; }
.adm-row-name { font-size: .87rem; font-weight: 600; color: var(--navy); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.adm-row-sub  { font-size: .75rem; color: var(--text2); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.adm-row-right { flex-shrink: 0; text-align: right; }

/* ── Badge / pill ────────────────────────────────────────────── */
.adm-pill {
  display: inline-block; padding: 3px 10px; border-radius: 999px;
  font-size: .68rem; font-weight: 700; letter-spacing: .04em; text-transform: capitalize;
  background: rgba(72,152,212,.10); color: #1a5090;
}
.adm-val { font-size: .88rem; font-weight: 700; color: var(--navy); }

/* ── Role bar ────────────────────────────────────────────────── */
.role-row { padding: 12px 22px; }
.role-row + .role-row { border-top: 1px solid var(--line); }
.role-row-top { display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px; }
.role-name { font-size: .85rem; font-weight: 600; color: var(--navy); text-transform: capitalize; }
.role-count { font-size: .82rem; font-weight: 700; color: var(--teal); }
.role-bar { height: 5px; background: var(--line); border-radius: 99px; overflow: hidden; }
.role-bar-fill { height: 100%; border-radius: 99px; background: linear-gradient(90deg, var(--teal), #4898d4); transition: width .6s ease; }

/* ── Empty ───────────────────────────────────────────────────── */
.adm-empty { padding: 32px 22px; text-align: center; color: var(--text2); font-size: .88rem; }
.adm-empty svg { width: 36px; height: 36px; opacity: .3; margin-bottom: 8px; }
</style>

<div class="admin-wrap">
  <?php if (!empty($db_error)):   ?><div class="adm-alert adm-alert-e"><?=esc($db_error)?></div><?php endif; ?>
  <?php if ($bootstrapMode):      ?><div class="adm-alert adm-alert-w">Modo bootstrap ativo — promove um utilizador a <strong>admin</strong> para começar.</div><?php endif; ?>
  <?php if ($adminAlert !== ''):  ?><div class="adm-alert adm-alert-e"><?=esc($adminAlert)?></div><?php endif; ?>

  <!-- ── Stat cards ──────────────────────────────────────────── -->
  <div class="stat-row">

    <div class="sc" style="--sc-color:#4898d4">
      <div class="sc-icon">
        <svg viewBox="0 0 20 20" fill="none"><path d="M10 11a4 4 0 100-8 4 4 0 000 8zm-7 7a7 7 0 0114 0" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
      </div>
      <div class="sc-val"><?=(int)$stats['utilizadores']?></div>
      <div class="sc-label">Utilizadores</div>
      <div class="sc-sub">registados na plataforma</div>
    </div>

    <div class="sc" style="--sc-color:#0cb8a8">
      <div class="sc-icon">
        <svg viewBox="0 0 20 20" fill="none"><rect x="3" y="3" width="14" height="14" rx="2" stroke="currentColor" stroke-width="1.7"/><path d="M7 8h6M7 12h4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
      </div>
      <div class="sc-val"><?=(int)$stats['produtos']?></div>
      <div class="sc-label">Produtos</div>
      <div class="sc-sub"><strong><?=(int)$stats['produtos_ativos']?></strong> ativos</div>
    </div>

    <div class="sc" style="--sc-color:#f59a20">
      <div class="sc-icon">
        <svg viewBox="0 0 20 20" fill="none"><path d="M3 4h14l-1.5 8H4.5L3 4z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><circle cx="8" cy="17" r="1.2" fill="currentColor"/><circle cx="13" cy="17" r="1.2" fill="currentColor"/></svg>
      </div>
      <div class="sc-val"><?=(int)$stats['encomendas']?></div>
      <div class="sc-label">Encomendas</div>
      <div class="sc-sub"><strong><?=(int)$stats['encomendas_pagas']?></strong> pagas</div>
    </div>

    <div class="sc" style="--sc-color:#22b573">
      <div class="sc-icon">
        <svg viewBox="0 0 20 20" fill="none"><path d="M10 3v14M6 7c0-1.1.9-2 2-2h4a2 2 0 010 4H8a2 2 0 000 4h4a2 2 0 002-2" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
      </div>
      <div class="sc-val" style="font-size:1.35rem"><?=format_price($stats['receita_total'],'EUR')?></div>
      <div class="sc-label">Receita</div>
      <div class="sc-sub">encomendas pagas</div>
    </div>

    <div class="sc" style="--sc-color:#e05050">
      <div class="sc-icon">
        <svg viewBox="0 0 20 20" fill="none"><path d="M10 17S3 12.5 3 7.5A4.5 4.5 0 0110 4a4.5 4.5 0 017 3.5C17 12.5 10 17 10 17z" stroke="currentColor" stroke-width="1.7"/></svg>
      </div>
      <div class="sc-val"><?=(int)$stats['favoritos']?></div>
      <div class="sc-label">Favoritos</div>
      <div class="sc-sub">interações totais</div>
    </div>

    <div class="sc" style="--sc-color:#9b59b6">
      <div class="sc-icon">
        <svg viewBox="0 0 20 20" fill="none"><path d="M10 2l2.4 4.9 5.4.8-3.9 3.8.9 5.3L10 14.3l-4.8 2.5.9-5.3L2.2 7.7l5.4-.8L10 2z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>
      </div>
      <div class="sc-val"><?=(int)$stats['avaliacoes']?></div>
      <div class="sc-label">Avaliações</div>
      <div class="sc-sub">publicadas</div>
    </div>

  </div><!-- /stat-row -->

  <!-- ── Acesso rápido ────────────────────────────────────────── -->
  <div class="adm-sec">
    <div class="adm-sec-row">
      <div><span class="adm-sec-tag">Gestão</span><h2 class="adm-sec-title">Acesso rápido</h2></div>
      <a class="adm-sec-link" href="/PAP/admin/tabelas.php">Ver base de dados →</a>
    </div>
    <div class="qa-grid">

      <a class="qa" href="/PAP/admin/utilizadores.php" style="--qa-color:#4898d4">
        <div class="qa-icon">
          <svg viewBox="0 0 22 22" fill="none"><path d="M11 12a4 4 0 100-8 4 4 0 000 8zm-7 8a7 7 0 0114 0" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
        </div>
        <span class="qa-label">Utilizadores</span>
        <span class="qa-desc">Gerir contas e roles</span>
      </a>

      <a class="qa" href="/PAP/pages/produtos.php" style="--qa-color:#0cb8a8">
        <div class="qa-icon">
          <svg viewBox="0 0 22 22" fill="none"><rect x="3" y="3" width="16" height="16" rx="2.5" stroke="currentColor" stroke-width="1.7"/><path d="M8 9h6M8 13h4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
        </div>
        <span class="qa-label">Produtos</span>
        <span class="qa-desc">Ver e moderar anúncios</span>
      </a>

      <a class="qa" href="/PAP/pages/encomendas.php" style="--qa-color:#f59a20">
        <div class="qa-icon">
          <svg viewBox="0 0 22 22" fill="none"><path d="M4 5h14l-1.7 9H5.7L4 5z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><circle cx="9" cy="19" r="1.4" fill="currentColor"/><circle cx="14" cy="19" r="1.4" fill="currentColor"/></svg>
        </div>
        <span class="qa-label">Encomendas</span>
        <span class="qa-desc">Acompanhar pedidos</span>
      </a>

      <a class="qa" href="/PAP/pages/pagamentos.php" style="--qa-color:#22b573">
        <div class="qa-icon">
          <svg viewBox="0 0 22 22" fill="none"><rect x="2" y="5" width="18" height="13" rx="2.5" stroke="currentColor" stroke-width="1.7"/><path d="M2 9h18" stroke="currentColor" stroke-width="1.5"/><rect x="5" y="13" width="4" height="2" rx="1" fill="currentColor"/></svg>
        </div>
        <span class="qa-label">Pagamentos</span>
        <span class="qa-desc">Histórico financeiro</span>
      </a>

      <a class="qa" href="/PAP/pages/envios.php" style="--qa-color:#9b59b6">
        <div class="qa-icon">
          <svg viewBox="0 0 22 22" fill="none"><path d="M2 7l9-4 9 4v8l-9 4-9-4V7z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M11 3v16M2 7l9 4 9-4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
        </div>
        <span class="qa-label">Envios</span>
        <span class="qa-desc">Rastrear expedições</span>
      </a>

      <a class="qa" href="/PAP/pages/denuncias.php" style="--qa-color:#e05050">
        <div class="qa-icon">
          <svg viewBox="0 0 22 22" fill="none"><path d="M11 2L4 7v5c0 5 7 8 7 8s7-3 7-8V7L11 2z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M11 10v3M11 15h.01" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
        </div>
        <span class="qa-label">Moderação</span>
        <span class="qa-desc">Gerir denúncias</span>
      </a>

    </div>
  </div>

  <!-- ── Utilizadores recentes + Encomendas recentes ─────────── -->
  <div class="adm-cols-3" style="margin-top:48px">

    <div class="adm-card">
      <div class="adm-card-hd">
        <h3>Utilizadores recentes</h3>
        <a href="/PAP/admin/utilizadores.php">Ver todos →</a>
      </div>
      <div class="adm-card-body">
        <?php if ($recentUsers): foreach ($recentUsers as $u): ?>
          <?php
            $initials = strtoupper(mb_substr($u['nome'] ?? '?', 0, 1));
            $roleColors = ['admin'=>'#f59a20','moderador'=>'#9b59b6','moderator'=>'#9b59b6'];
            $role = strtolower($u['role_nome'] ?? 'user');
            $roleColor = $roleColors[$role] ?? '#4898d4';
          ?>
          <div class="adm-row">
            <div class="adm-row-av" style="background:<?=$roleColor?>">
              <?php if (!empty($u['foto_perfil'])): ?>
                <img src="<?=esc($u['foto_perfil'])?>" alt="">
              <?php else: ?>
                <?=$initials?>
              <?php endif; ?>
            </div>
            <div class="adm-row-info">
              <div class="adm-row-name"><?=esc($u['nome'])?></div>
              <div class="adm-row-sub"><?=esc($u['email'])?></div>
            </div>
            <div class="adm-row-right">
              <span class="adm-pill" style="background:<?=$roleColor?>18;color:<?=$roleColor?>"><?=esc($u['role_nome']??'user')?></span>
            </div>
          </div>
        <?php endforeach; else: ?>
          <div class="adm-empty">
            <svg viewBox="0 0 20 20" fill="none"><path d="M10 12a4 4 0 100-8 4 4 0 000 8zm-7 7a7 7 0 0114 0" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
            <p>Sem utilizadores registados</p>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="adm-card">
      <div class="adm-card-hd">
        <h3>Distribuição de roles</h3>
      </div>
      <div class="adm-card-body">
        <?php if ($roleBreakdown):
          $maxRole = max(array_column($roleBreakdown, 'total')) ?: 1;
          $roleColorMap = ['admin'=>'#f59a20','moderador'=>'#9b59b6','moderator'=>'#9b59b6','user'=>'#4898d4','utilizador'=>'#4898d4','cliente'=>'#22b573'];
          foreach ($roleBreakdown as $r):
            $rn = strtolower($r['role_nome'] ?? '');
            $rc = $roleColorMap[$rn] ?? '#4898d4';
            $pct = round((int)$r['total'] / $maxRole * 100);
          ?>
          <div class="role-row">
            <div class="role-row-top">
              <span class="role-name" style="color:<?=$rc?>"><?=esc($r['role_nome'])?></span>
              <span class="role-count"><?=(int)$r['total']?></span>
            </div>
            <div class="role-bar">
              <div class="role-bar-fill" style="width:<?=$pct?>%;background:<?=$rc?>"></div>
            </div>
          </div>
        <?php endforeach; else: ?>
          <div class="adm-empty"><p>Sem roles configuradas</p></div>
        <?php endif; ?>
      </div>
    </div>

  </div>

  <!-- ── Produtos + Encomendas ────────────────────────────────── -->
  <div class="adm-cols" style="margin-top:20px">

    <div class="adm-card">
      <div class="adm-card-hd">
        <h3>Produtos recentes</h3>
        <a href="/PAP/pages/produtos.php">Ver todos →</a>
      </div>
      <div class="adm-card-body">
        <?php if ($recentProducts): foreach ($recentProducts as $p):
          $st = strtolower($p['estado_anuncio'] ?? '');
          [$stLabel, $stColor] = $productStateLabel[$st] ?? ['—', '#aaa'];
        ?>
          <div class="adm-row">
            <?php if (!empty($p['url_imagem'])): ?>
              <img class="adm-row-av" src="<?=esc($p['url_imagem'])?>" alt="" style="border-radius:10px">
            <?php else: ?>
              <div class="adm-row-av" style="background:rgba(12,184,168,.15);color:var(--teal);border-radius:10px">
                <svg width="16" height="16" viewBox="0 0 20 20" fill="none"><rect x="3" y="3" width="14" height="14" rx="2" stroke="currentColor" stroke-width="1.5"/></svg>
              </div>
            <?php endif; ?>
            <div class="adm-row-info">
              <div class="adm-row-name"><?=esc($p['titulo'])?></div>
              <div class="adm-row-sub"><?=esc($p['vendedor_nome'])?> · <?=esc($p['categoria_nome'])?></div>
            </div>
            <div class="adm-row-right">
              <div class="adm-val"><?=format_price((float)$p['preco'], (string)($p['moeda']??'EUR'))?></div>
              <span class="adm-pill" style="background:<?=$stColor?>18;color:<?=$stColor?>"><?=$stLabel?></span>
            </div>
          </div>
        <?php endforeach; else: ?>
          <div class="adm-empty"><p>Sem produtos</p></div>
        <?php endif; ?>
      </div>
    </div>

    <div class="adm-card">
      <div class="adm-card-hd">
        <h3>Encomendas recentes</h3>
        <a href="/PAP/pages/encomendas.php">Ver todas →</a>
      </div>
      <div class="adm-card-body">
        <?php if ($recentOrders): foreach ($recentOrders as $o):
          $st = strtolower($o['estado'] ?? '');
          [$stLabel, $stColor] = $orderStateLabel[$st] ?? ['—', '#aaa'];
        ?>
          <div class="adm-row">
            <div class="adm-row-av" style="background:<?=$stColor?>18;color:<?=$stColor?>">
              <svg width="16" height="16" viewBox="0 0 20 20" fill="none"><path d="M3 4h14l-1.5 8H4.5L3 4z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><circle cx="8" cy="17" r="1.2" fill="currentColor"/><circle cx="13" cy="17" r="1.2" fill="currentColor"/></svg>
            </div>
            <div class="adm-row-info">
              <div class="adm-row-name">#<?=(int)$o['id_encomenda']?> · <?=esc($o['comprador_nome'])?></div>
              <div class="adm-row-sub"><?=esc(format_datetime($o['criado_em']))?></div>
            </div>
            <div class="adm-row-right">
              <div class="adm-val"><?=format_price((float)$o['total'], (string)($o['moeda']??'EUR'))?></div>
              <span class="adm-pill" style="background:<?=$stColor?>18;color:<?=$stColor?>"><?=$stLabel?></span>
            </div>
          </div>
        <?php endforeach; else: ?>
          <div class="adm-empty"><p>Sem encomendas</p></div>
        <?php endif; ?>
      </div>
    </div>

  </div>

  <?php require_once __DIR__ . '/../includes/footer.php'; ?>
</div>
