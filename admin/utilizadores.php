<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/app.php';
require_admin();

$user = current_user($db);
$flash = trim((string) ($_GET['msg'] ?? ''));
$errors = [];

$roles = [];
$users = [];
$stats = [
    'total' => 0,
    'ativos' => 0,
    'suspensos' => 0,
    'admins' => 0,
];

$validStates = ['ativa', 'suspensa', 'banida', 'apagada'];
$adminRoleId = null;

if ($db) {
    try {
        $roleResult = $db->query('SELECT id_role, nome FROM roles ORDER BY id_role');
        if ($roleResult) {
            $roles = $roleResult->fetch_all(MYSQLI_ASSOC);
        }

        foreach ($roles as $roleRow) {
            if (strtolower((string) $roleRow['nome']) === 'admin') {
                $adminRoleId = (int) $roleRow['id_role'];
                break;
            }
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $action = (string) ($_POST['_action'] ?? '');
            if ($action === 'update_user') {
                $targetId = (int) ($_POST['id_utilizador'] ?? 0);
                $newRoleId = (int) ($_POST['id_role'] ?? 0);
                $newState = trim((string) ($_POST['estado_conta'] ?? ''));

                $validRoleIds = array_map(static fn ($r) => (int) $r['id_role'], $roles);

                if ($targetId <= 0) {
                    $errors[] = 'Utilizador invalido.';
                }
                if (!in_array($newRoleId, $validRoleIds, true)) {
                    $errors[] = 'Role invalida.';
                }
                if (!in_array($newState, $validStates, true)) {
                    $errors[] = 'Estado de conta invalido.';
                }

                if (!$errors) {
                    $currentStmt = $db->prepare('SELECT id_role FROM utilizadores WHERE id_utilizador = ? LIMIT 1');
                    $currentStmt->bind_param('i', $targetId);
                    $currentStmt->execute();
                    $targetRow = $currentStmt->get_result()->fetch_assoc();

                    if (!$targetRow) {
                        $errors[] = 'Utilizador nao encontrado.';
                    } else {
                        $currentRoleId = (int) $targetRow['id_role'];

                        if ($adminRoleId !== null && $currentRoleId === $adminRoleId && $newRoleId !== $adminRoleId) {
                            $countStmt = $db->prepare('SELECT COUNT(*) AS total FROM utilizadores WHERE id_role = ?');
                            $countStmt->bind_param('i', $adminRoleId);
                            $countStmt->execute();
                            $adminCount = (int) ($countStmt->get_result()->fetch_assoc()['total'] ?? 0);

                            if ($adminCount <= 1) {
                                $errors[] = 'Nao podes remover a ultima conta admin. Promove outra conta primeiro.';
                            }
                        }
                    }
                }

                if (!$errors) {
                    $update = $db->prepare(
                        'UPDATE utilizadores
                         SET id_role = ?, estado_conta = ?
                         WHERE id_utilizador = ?
                         LIMIT 1'
                    );
                    $update->bind_param('isi', $newRoleId, $newState, $targetId);
                    $update->execute();

                    header('Location: /PAP/admin/utilizadores.php?msg=updated');
                    exit;
                }
            }
        }

        $statsQueries = [
            'total' => 'SELECT COUNT(*) AS total FROM utilizadores',
            'ativos' => 'SELECT COUNT(*) AS total FROM utilizadores WHERE estado_conta = "ativa"',
            'suspensos' => 'SELECT COUNT(*) AS total FROM utilizadores WHERE estado_conta IN ("suspensa", "banida")',
        ];
        foreach ($statsQueries as $key => $sql) {
            $result = $db->query($sql);
            if ($result) {
                $stats[$key] = (int) ($result->fetch_assoc()['total'] ?? 0);
            }
        }
        if ($adminRoleId !== null) {
            $stmt = $db->prepare('SELECT COUNT(*) AS total FROM utilizadores WHERE id_role = ?');
            $stmt->bind_param('i', $adminRoleId);
            $stmt->execute();
            $stats['admins'] = (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);
        }

        $userResult = $db->query(
            'SELECT
                u.id_utilizador,
                u.nome,
                u.username,
                u.email,
                u.foto_perfil,
                u.estado_conta,
                u.id_role,
                u.criado_em,
                r.nome AS role_nome,
                COALESCE(prod.total_produtos, 0) AS total_produtos,
                COALESCE(ordc.total_encomendas, 0) AS total_encomendas
             FROM utilizadores u
             LEFT JOIN roles r ON r.id_role = u.id_role
             LEFT JOIN (
                SELECT id_vendedor, COUNT(*) AS total_produtos
                FROM produtos
                GROUP BY id_vendedor
             ) prod ON prod.id_vendedor = u.id_utilizador
             LEFT JOIN (
                SELECT id_comprador, COUNT(*) AS total_encomendas
                FROM encomendas
                GROUP BY id_comprador
             ) ordc ON ordc.id_comprador = u.id_utilizador
             ORDER BY u.criado_em DESC, u.id_utilizador DESC'
        );
        if ($userResult) {
            $users = $userResult->fetch_all(MYSQLI_ASSOC);
        }
    } catch (Throwable $e) {
        $errors[] = 'Erro ao carregar utilizadores: ' . $e->getMessage();
    }
}

$bootstrapMode = is_bootstrap_admin($db);
?>
<?php
$pageTitle='Utilizadores'; $bodyClass='pg-admin';
ob_start(); ?>
<div class="pbh">
  <span class="adm-badge">⚙ Admin</span>
  <h1 class="pbh-title" style="margin-top:12px">Gestão de Utilizadores</h1>
  <p class="pbh-sub">Aplica roles, gere estados e acede aos perfis da plataforma.</p>
  <div class="pbh-acts">
    <a class="btn-p" href="/PAP/admin/index.php"><span>← Dashboard</span></a>
    <a class="btn-g" href="/PAP/admin/tabelas.php">Tabelas BD</a>
  </div>
</div>
<?php $bannerContent=ob_get_clean();
require_once __DIR__.'/../includes/header.php'; ?>

<div class="admin-wrap">
  <?php if(!empty($db_error)): ?><div class="alert-box alert-e"><?=esc($db_error)?></div><?php endif; ?>
  <?php if($bootstrapMode): ?><div class="alert-box alert-w">Modo bootstrap: promove um utilizador a <strong>admin</strong>.</div><?php endif; ?>
  <?php if($errors): ?><div class="alert-box alert-e"><?=esc(implode(' ',$errors))?></div><?php endif; ?>

  <section class="section sr">
    <div class="stat-grid">
      <div class="stat-card"><div class="st-l">Total</div><div class="st-v"><?=(int)$stats['total']?></div><div class="st-s">registados</div></div>
      <div class="stat-card"><div class="st-l">Ativas</div><div class="st-v"><?=(int)$stats['ativos']?></div><div class="st-s">disponíveis</div></div>
      <div class="stat-card"><div class="st-l">Suspensas</div><div class="st-v"><?=(int)$stats['suspensos']?></div><div class="st-s">a rever</div></div>
      <div class="stat-card"><div class="st-l">Admins</div><div class="st-v"><?=(int)$stats['admins']?></div><div class="st-s">acesso total</div></div>
    </div>
  </section>

  <section class="section sr">
    <div class="sec-hd"><div><span class="sec-tag">Gestão</span><h2>Roles e estados</h2></div><a class="sec-more" href="/PAP/pages/roles.php">Gerir roles →</a></div>

    <div class="users-toolbar">
      <div class="users-search">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>
        </svg>
        <input type="search" id="usersSearch" placeholder="Procurar nome, email, username…" aria-label="Pesquisar">
      </div>
      <select id="usersFilterRole" class="users-filter">
        <option value="">Todas as roles</option>
        <?php foreach ($roles as $r): ?>
          <option value="<?= (int) $r['id_role'] ?>"><?= esc($r['nome']) ?></option>
        <?php endforeach; ?>
      </select>
      <select id="usersFilterState" class="users-filter">
        <option value="">Todos os estados</option>
        <?php foreach ($validStates as $st): ?>
          <option value="<?= esc($st) ?>"><?= esc($st) ?></option>
        <?php endforeach; ?>
      </select>
      <div class="users-count" id="usersCount"><?= count($users) ?> utilizadores</div>
    </div>

    <?php if($users): ?>
    <div class="users-table-wrap">
      <table class="users-table" id="usersTable">
        <thead><tr><th>Utilizador</th><th>Contacto</th><th>Atividade</th><th>Role</th><th>Estado</th><th>Ações</th></tr></thead>
        <tbody>
        <?php foreach($users as $row): $fid='uf-'.(int)$row['id_utilizador']; ?>
          <tr data-role-id="<?= (int) $row['id_role'] ?>" data-state="<?= esc($row['estado_conta']) ?>" data-search="<?= esc(mb_strtolower($row['nome'].' '.$row['email'].' '.($row['username'] ?? ''))) ?>">
            <td data-label="Utilizador">
              <div class="ut-user">
                <div class="mini-ava">
                  <?php if(!empty($row['foto_perfil'])): ?><img src="<?=esc((string)$row['foto_perfil'])?>" alt="">
                  <?php else: ?><span><?=esc(strtoupper(substr((string)$row['nome'],0,2)))?></span><?php endif; ?>
                </div>
                <div class="ut-user-info">
                  <strong><?=esc((string)$row['nome'])?></strong>
                  <span>#<?=(int)$row['id_utilizador']?><?php if((int)$row['id_utilizador']===(int)($user['id_utilizador']??0)): ?> · <em>tu</em><?php endif; ?></span>
                </div>
              </div>
            </td>
            <td data-label="Contacto">
              <div class="ut-stack">
                <strong><?=esc((string)$row['email'])?></strong>
                <span><?=esc((string)($row['username']?:'—'))?></span>
              </div>
            </td>
            <td data-label="Atividade">
              <div class="ut-stack">
                <strong><?=(int)$row['total_produtos']?> prod.</strong>
                <span><?=(int)$row['total_encomendas']?> enc.</span>
              </div>
            </td>
            <td data-label="Role">
              <select name="id_role" form="<?=esc($fid)?>" class="ut-sel">
                <?php foreach($roles as $r): ?><option value="<?=(int)$r['id_role']?>" <?=(int)$row['id_role']===(int)$r['id_role']?'selected':''?>><?=esc((string)$r['nome'])?></option><?php endforeach; ?>
              </select>
            </td>
            <td data-label="Estado">
              <select name="estado_conta" form="<?=esc($fid)?>" class="ut-sel">
                <?php foreach($validStates as $st): ?><option value="<?=esc($st)?>" <?=(string)$row['estado_conta']===$st?'selected':''?>><?=esc($st)?></option><?php endforeach; ?>
              </select>
            </td>
            <td data-label="Ações" class="ut-actions">
              <form id="<?=esc($fid)?>" method="post" class="ut-form">
                <input type="hidden" name="_action" value="update_user">
                <input type="hidden" name="id_utilizador" value="<?=(int)$row['id_utilizador']?>">
                <button class="btn-sm btn-sm-s" type="submit">Guardar</button>
              </form>
              <a class="btn-sm btn-sm-g" href="/PAP/perfil.php?id=<?=(int)$row['id_utilizador']?>">Perfil</a>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <div class="users-empty" id="usersEmpty" hidden>
        <p>Nenhum utilizador corresponde aos filtros.</p>
      </div>
    </div>
    <?php else: ?><div class="empty-state"><h4>Sem utilizadores</h4></div><?php endif; ?>
  </section>

  <style>
  .admin-wrap { max-width: 1280px; margin: 0 auto; padding: 0 24px 80px; }
  .stat-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 14px;
    margin-bottom: 24px;
  }
  .stat-card {
    background: var(--card); border: 1px solid var(--border);
    border-radius: 16px; padding: 18px;
    display: flex; flex-direction: column; gap: 4px;
  }
  .stat-card .st-l { font-size: 11px; color: var(--muted); text-transform: uppercase; letter-spacing: .08em; font-weight: 600; }
  .stat-card .st-v { font-size: 28px; font-weight: 800; color: var(--fg); letter-spacing: -.02em; font-family: 'Sora', 'DM Sans', sans-serif; }
  .stat-card .st-s { font-size: 12px; color: var(--muted); }
  @media (max-width: 760px) {
    .admin-wrap { padding: 0 16px 60px; }
    .stat-grid { grid-template-columns: repeat(2, 1fr); gap: 10px; }
    .stat-card { padding: 14px; border-radius: 14px; }
    .stat-card .st-v { font-size: 22px; }
  }

  .btn-sm {
    padding: 7px 12px; border-radius: 10px; font-size: 12px; font-weight: 600;
    text-decoration: none; cursor: pointer; border: 1px solid var(--border);
    transition: transform .15s;
  }
  .btn-sm:hover { transform: translateY(-1px); }
  .btn-sm-s { background: var(--accent); color: #fff; border-color: var(--accent); }
  .btn-sm-g { background: var(--bg-2); color: var(--fg); }

  .sec-hd { display: flex; align-items: flex-end; justify-content: space-between; gap: 12px; margin-bottom: 16px; flex-wrap: wrap; }
  .sec-hd h2 { margin: 0; font-size: 22px; font-weight: 700; color: var(--fg); }
  .sec-tag { display: inline-block; font-size: 11px; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: var(--accent); margin-bottom: 4px; }
  .sec-more { font-size: 13px; color: var(--muted); text-decoration: none; }
  .sec-more:hover { color: var(--accent); }

  .users-toolbar {
    display: flex; gap: 10px; flex-wrap: wrap; align-items: center;
    margin: 8px 0 18px;
  }
  .users-search {
    flex: 1; min-width: 220px;
    display: flex; align-items: center; gap: 8px;
    padding: 10px 14px;
    background: var(--card); border: 1px solid var(--border);
    border-radius: 12px;
  }
  .users-search input {
    flex: 1; border: 0; outline: 0; background: transparent;
    font-size: 14px; color: var(--fg);
  }
  .users-filter {
    padding: 10px 12px;
    background: var(--card); border: 1px solid var(--border);
    border-radius: 12px; font-size: 13px; color: var(--fg);
    min-width: 150px; cursor: pointer;
  }
  .users-count {
    padding: 10px 14px; background: var(--bg-2);
    border-radius: 12px; font-size: 13px; color: var(--muted);
  }

  .users-table-wrap {
    background: var(--card); border: 1px solid var(--border);
    border-radius: 16px; overflow: hidden;
  }
  .users-table { width: 100%; border-collapse: collapse; font-size: 13px; }
  .users-table th, .users-table td {
    padding: 14px 16px; border-bottom: 1px solid var(--border);
    text-align: left; vertical-align: middle;
  }
  .users-table thead th {
    font-weight: 600; color: var(--muted);
    text-transform: uppercase; font-size: 11px; letter-spacing: .06em;
    background: var(--bg-2);
  }
  .users-table tbody tr:last-child td { border-bottom: 0; }
  .users-table tbody tr.is-hidden { display: none; }
  .users-table tbody tr:hover { background: rgba(120, 145, 245, .04); }

  .ut-user { display: flex; align-items: center; gap: 10px; }
  .mini-ava {
    width: 36px; height: 36px; border-radius: 50%;
    background: var(--bg-2); color: var(--accent);
    display: grid; place-items: center;
    font-weight: 700; font-size: 13px; overflow: hidden;
    flex-shrink: 0;
  }
  .mini-ava img { width: 100%; height: 100%; object-fit: cover; }
  .ut-user-info strong { display: block; font-size: 14px; color: var(--fg); }
  .ut-user-info span { font-size: 12px; color: var(--muted); }
  .ut-stack { display: flex; flex-direction: column; gap: 2px; }
  .ut-stack strong { font-size: 13px; color: var(--fg); }
  .ut-stack span { font-size: 12px; color: var(--muted); }
  .ut-sel {
    padding: 7px 10px; border: 1px solid var(--border);
    border-radius: 10px; background: var(--card); color: var(--fg);
    font-size: 13px; cursor: pointer;
    min-width: 120px;
  }
  .ut-actions { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
  .ut-form { display: inline; margin: 0; }

  .users-empty { padding: 40px 24px; text-align: center; color: var(--muted); }

  /* Tablet: tighten */
  @media (max-width: 1024px) {
    .users-table th, .users-table td { padding: 12px 12px; }
    .ut-sel { min-width: 100px; font-size: 12px; }
  }

  /* Mobile: convert to cards */
  @media (max-width: 760px) {
    .users-toolbar { gap: 8px; }
    .users-search, .users-filter, .users-count { min-width: 0; }
    .users-search { flex: 1 1 100%; }
    .users-filter { flex: 1; }
    .users-count { flex: 1 1 100%; text-align: center; }

    .users-table thead { display: none; }
    .users-table, .users-table tbody, .users-table tr, .users-table td { display: block; width: 100%; }
    .users-table tbody tr {
      background: var(--card);
      border: 1px solid var(--border);
      border-radius: 14px;
      margin-bottom: 12px;
      padding: 14px 16px;
    }
    .users-table tbody tr:hover { background: var(--card); }
    .users-table td {
      padding: 8px 0;
      border-bottom: 1px dashed var(--border);
      display: flex; justify-content: space-between; align-items: center;
      gap: 12px;
    }
    .users-table td:last-child { border-bottom: 0; }
    .users-table td::before {
      content: attr(data-label);
      font-weight: 600; font-size: 11px;
      text-transform: uppercase; letter-spacing: .06em;
      color: var(--muted);
      flex-shrink: 0;
    }
    .users-table td[data-label="Utilizador"] { flex-direction: column; align-items: flex-start; gap: 8px; }
    .users-table td[data-label="Utilizador"]::before { display: none; }
    .ut-user { width: 100%; }
    .ut-actions { justify-content: flex-end; }
    .ut-sel { width: auto; }

    .users-table-wrap {
      background: transparent;
      border: 0;
      padding: 0;
    }
  }
  </style>

  <script>
  (function () {
    const tbl     = document.getElementById('usersTable');
    if (!tbl) return;
    const search  = document.getElementById('usersSearch');
    const fRole   = document.getElementById('usersFilterRole');
    const fState  = document.getElementById('usersFilterState');
    const count   = document.getElementById('usersCount');
    const empty   = document.getElementById('usersEmpty');
    const rows    = Array.from(tbl.querySelectorAll('tbody tr'));

    function apply() {
      const q       = (search.value || '').trim().toLowerCase();
      const roleId  = fRole.value;
      const state   = fState.value;
      let shown = 0;
      rows.forEach(r => {
        const okSearch = !q || (r.dataset.search || '').includes(q);
        const okRole   = !roleId || r.dataset.roleId === roleId;
        const okState  = !state || r.dataset.state === state;
        const ok = okSearch && okRole && okState;
        r.classList.toggle('is-hidden', !ok);
        if (ok) shown++;
      });
      if (count) count.textContent = shown + ' utilizadores';
      if (empty) empty.hidden = shown !== 0;
    }
    [search, fRole, fState].forEach(el => el && el.addEventListener('input', apply));
  })();
  </script>
  <?php require_once __DIR__.'/../includes/footer.php'; ?>
</div>
