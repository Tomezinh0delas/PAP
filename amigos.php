<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/app.php';
require_login();

$me          = current_user_id();
$isAdminUser = is_admin($db);

// ── POST handler (PRG pattern) ────────────────────────────────────
$flashOk  = '';
$flashErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $db) {
    $action = trim($_POST['_action'] ?? '');

    try {
        switch ($action) {
            case 'enviar':
                $dest = (int)($_POST['destinatario'] ?? 0);
                if ($dest > 0 && $dest !== $me) {
                    if (send_friend_request($db, $me, $dest)) {
                        $flashOk = 'Pedido de amizade enviado.';
                    } else {
                        $flashErr = 'Não foi possível enviar o pedido.';
                    }
                }
                break;

            case 'aceitar':
                $rid = (int)($_POST['id_amizade'] ?? 0);
                if ($rid > 0) {
                    if (respond_friend_request($db, $rid, $me, 'aceitar')) {
                        $flashOk = 'Pedido aceite. São agora amigos!';
                    } else {
                        $flashErr = 'Não foi possível aceitar o pedido.';
                    }
                }
                break;

            case 'recusar':
                $rid = (int)($_POST['id_amizade'] ?? 0);
                if ($rid > 0) {
                    respond_friend_request($db, $rid, $me, 'recusar');
                    $flashOk = 'Pedido recusado.';
                }
                break;

            case 'cancelar':
                $rid = (int)($_POST['id_amizade'] ?? 0);
                if ($rid > 0) {
                    respond_friend_request($db, $rid, $me, 'recusar');
                    $flashOk = 'Pedido cancelado.';
                }
                break;

            case 'remover':
                $other = (int)($_POST['outro'] ?? 0);
                if ($other > 0 && $other !== $me) {
                    if (remove_friendship($db, $me, $other)) {
                        $flashOk = 'Amizade removida.';
                    } else {
                        $flashErr = 'Não foi possível remover a amizade.';
                    }
                }
                break;
        }
    } catch (Throwable $e) {
        $flashErr = 'Ocorreu um erro. Tenta novamente.';
    }

    // PRG: preserve flash + query string
    $qs    = isset($_GET['q']) && $_GET['q'] !== '' ? '?q=' . urlencode($_GET['q']) : '';
    $sep   = $qs !== '' ? '&' : '?';
    $ok    = $flashOk  !== '' ? $sep . 'flash_ok='  . urlencode($flashOk)  : '';
    $err   = $flashErr !== '' ? $sep . 'flash_err=' . urlencode($flashErr) : '';
    $token = $ok !== '' ? $ok : $err;
    header('Location: /PAP/amigos.php' . $qs . $token);
    exit;
}

// ── Flash messages from redirect ─────────────────────────────────
$flashOk  = trim((string)($_GET['flash_ok']  ?? ''));
$flashErr = trim((string)($_GET['flash_err'] ?? ''));

// ── Search ────────────────────────────────────────────────────────
$query       = trim((string)($_GET['q'] ?? ''));
$searchResults = [];

if ($query !== '' && $db) {
    try {
        $like = '%' . $query . '%';
        $stmt = $db->prepare(
            'SELECT id_utilizador, nome, username, foto_perfil
             FROM utilizadores
             WHERE estado_conta = "ativa"
               AND id_utilizador <> ?
               AND (nome LIKE ? OR username LIKE ?)
             ORDER BY nome ASC
             LIMIT 30'
        );
        $stmt->bind_param('iss', $me, $like, $like);
        $stmt->execute();
        $searchResults = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable) {
        $searchResults = [];
    }
}

// ── Friends, pending, sent ─────────────────────────────────────────
$friends         = [];
$pendingRequests = [];
$sentRequests    = [];

if ($db) {
    try { $friends         = get_friends($db, $me);          } catch (Throwable) {}
    try { $pendingRequests = get_pending_requests($db, $me); } catch (Throwable) {}
    try { $sentRequests    = get_sent_requests($db, $me);    } catch (Throwable) {}
}

// ── Helper: URL da página com query string preservada ─────────────
$selfUrl = '/PAP/amigos.php' . ($query !== '' ? '?q=' . urlencode($query) : '');

// ── Page setup ────────────────────────────────────────────────────
$pageTitle    = 'Amigos';
$bodyClass    = 'pg-friends';

ob_start();
?>
<div class="pg-friends-banner">
  <div class="pg-friends-banner-inner">
    <h1>Amigos</h1>
    <p>Liga-te a outros utilizadores, envia pedidos de amizade e mantém contacto.</p>
  </div>
</div>
<?php
$bannerContent = ob_get_clean();
require_once __DIR__ . '/includes/header.php';
?>

<style>
/* ═══════════════════════════════════════════════
   PÁGINA AMIGOS — estilos inline
   ═══════════════════════════════════════════════ */
.pg-friends-banner {
  background: linear-gradient(135deg, var(--bg-1) 0%, var(--bg-2) 100%);
  border-bottom: 1px solid var(--border);
  padding: 40px 48px 32px;
}
.pg-friends-banner-inner { max-width: 1200px; margin: 0 auto; }
.pg-friends-banner h1 {
  font-size: 36px; font-weight: 700; letter-spacing: -0.03em;
  margin: 0 0 6px; color: var(--fg);
}
.pg-friends-banner p { color: var(--muted); font-size: 15px; margin: 0; }

/* Layout principal */
.friends-wrap {
  max-width: 1200px; margin: 0 auto;
  padding: 32px 48px 80px;
  display: flex; flex-direction: column; gap: 40px;
}

/* ── Alertas ── */
.af-alert {
  padding: 12px 18px; border-radius: 12px;
  font-size: 14px; font-weight: 500;
  display: flex; align-items: center; gap: 10px;
}
.af-alert-ok  {
  background: rgba(34, 181, 115, 0.12);
  border: 1px solid rgba(34, 181, 115, 0.30);
  color: #047857;
}
.af-alert-err {
  background: rgba(224, 80, 80, 0.10);
  border: 1px solid rgba(224, 80, 80, 0.30);
  color: #b91c1c;
}
[data-theme="dark"] .af-alert-ok  { color: #6ee7b7; }
[data-theme="dark"] .af-alert-err { color: #fca5a5; }

/* ── Barra de pesquisa ── */
.friends-search-box {
  background: var(--card);
  border: 1px solid var(--border);
  border-radius: 20px;
  padding: 24px 28px;
  box-shadow: var(--sh-s);
}
.friends-search-box h2 {
  font-size: 18px; font-weight: 700; margin: 0 0 14px; color: var(--fg);
}
.friends-search-form {
  display: flex; gap: 10px; align-items: center;
}
.friends-search-input {
  flex: 1; padding: 12px 18px;
  border: 1.5px solid var(--border); border-radius: 999px;
  background: var(--bg-1); color: var(--fg); font-size: 14px;
  outline: none; transition: border-color .18s;
}
.friends-search-input:focus { border-color: var(--accent); }
[data-theme="dark"] .friends-search-input { background: rgba(255,255,255,.06); }
.friends-search-btn {
  padding: 12px 24px; border-radius: 999px;
  background: var(--fg); color: var(--bg-1);
  border: none; font-size: 14px; font-weight: 600;
  cursor: pointer; transition: transform .15s;
  white-space: nowrap;
}
.friends-search-btn:hover { transform: translateY(-1px); }

/* ── Resultados de pesquisa ── */
.search-results-list {
  margin-top: 20px;
  display: flex; flex-direction: column; gap: 10px;
}
.search-results-empty {
  margin-top: 20px; text-align: center;
  padding: 28px; border: 1px dashed var(--border);
  border-radius: 14px; color: var(--muted); font-size: 14px;
}

/* ── User row (pesquisa + pedidos) ── */
.user-row {
  display: flex; align-items: center; gap: 14px;
  padding: 14px 18px;
  background: var(--bg-1);
  border: 1px solid var(--border);
  border-radius: 16px;
  transition: box-shadow .18s;
}
.user-row:hover { box-shadow: var(--sh-m); }
[data-theme="dark"] .user-row { background: rgba(255,255,255,.03); }

.user-row-avatar {
  width: 46px; height: 46px; border-radius: 50%;
  background: var(--accent); color: #fff;
  display: grid; place-items: center;
  font-weight: 700; font-size: 17px;
  flex-shrink: 0; overflow: hidden;
  border: 2px solid var(--border);
  text-decoration: none;
}
.user-row-avatar img { width: 100%; height: 100%; object-fit: cover; }

.user-row-info { flex: 1; min-width: 0; }
.user-row-name {
  font-weight: 600; font-size: 15px; color: var(--fg);
  text-decoration: none; display: inline-block;
}
.user-row-name:hover { color: var(--accent); }
.user-row-username { font-size: 12px; color: var(--muted); margin-top: 2px; }

.user-row-meta { font-size: 12px; color: var(--muted); margin-top: 3px; }

.user-row-actions { display: flex; gap: 8px; flex-shrink: 0; align-items: center; }

/* ── Status badges ── */
.fs-badge {
  display: inline-flex; align-items: center; gap: 5px;
  padding: 5px 12px; border-radius: 999px;
  font-size: 12px; font-weight: 600;
}
.fs-badge-friends   { background: rgba(34,181,115,.12); color: #047857; border: 1px solid rgba(34,181,115,.3); }
.fs-badge-sent      { background: rgba(74,152,212,.12); color: #1d4ed8; border: 1px solid rgba(74,152,212,.3); }
.fs-badge-received  { background: rgba(255,107,74,.12); color: #b45309; border: 1px solid rgba(255,107,74,.3); }
[data-theme="dark"] .fs-badge-friends  { color: #6ee7b7; }
[data-theme="dark"] .fs-badge-sent     { color: #93c5fd; }
[data-theme="dark"] .fs-badge-received { color: #fcd34d; }

/* ── Botões de ação ── */
.btn-af {
  padding: 8px 18px; border-radius: 999px;
  font-size: 13px; font-weight: 600;
  border: none; cursor: pointer; line-height: 1;
  text-decoration: none; display: inline-flex; align-items: center; gap: 6px;
  transition: transform .15s, opacity .15s;
}
.btn-af:hover { transform: translateY(-1px); }
.btn-af-primary   { background: var(--fg); color: var(--bg-1); }
.btn-af-green     { background: rgba(34,181,115,.15); color: #047857; border: 1.5px solid rgba(34,181,115,.35); }
.btn-af-red       { background: rgba(224,80,80,.10); color: #b91c1c; border: 1.5px solid rgba(224,80,80,.30); }
.btn-af-ghost     { background: transparent; color: var(--muted); border: 1.5px solid var(--border); }
.btn-af-msg       { background: var(--bg-1); color: var(--fg); border: 1.5px solid var(--border); }
[data-theme="dark"] .btn-af-green { color: #6ee7b7; }
[data-theme="dark"] .btn-af-red   { color: #fca5a5; }
[data-theme="dark"] .btn-af-msg   { background: rgba(255,255,255,.06); }

/* ── Secções ── */
.friends-section { display: flex; flex-direction: column; gap: 14px; }
.friends-section-hd {
  display: flex; align-items: center; gap: 12px; margin-bottom: 4px;
}
.friends-section-hd h2 {
  font-size: 20px; font-weight: 700; color: var(--fg); margin: 0;
}
.friends-count-pill {
  background: var(--bg-1); border: 1px solid var(--border);
  color: var(--muted); font-size: 12px; font-weight: 700;
  padding: 2px 10px; border-radius: 999px;
}
[data-theme="dark"] .friends-count-pill { background: rgba(255,255,255,.06); }

/* ── Grelha de amigos ── */
.friends-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
  gap: 14px;
}
.friend-card {
  background: var(--card);
  border: 1px solid var(--border);
  border-radius: 18px; padding: 20px 18px;
  display: flex; flex-direction: column; align-items: center; gap: 10px;
  text-align: center; box-shadow: var(--sh-xs);
  transition: transform .2s, box-shadow .2s;
}
.friend-card:hover { transform: translateY(-2px); box-shadow: var(--sh-m); }

.friend-card-ava {
  width: 62px; height: 62px; border-radius: 50%;
  background: var(--accent); color: #fff;
  display: grid; place-items: center;
  font-weight: 700; font-size: 22px;
  overflow: hidden; text-decoration: none;
  border: 2.5px solid var(--border);
}
.friend-card-ava img { width: 100%; height: 100%; object-fit: cover; }

.friend-card-name {
  font-weight: 700; font-size: 15px; color: var(--fg);
  text-decoration: none;
}
.friend-card-name:hover { color: var(--accent); }
.friend-card-username { font-size: 12px; color: var(--muted); margin-top: -6px; }
.friend-card-since    { font-size: 11px; color: var(--muted); }

.friend-card-actions {
  display: flex; gap: 7px; margin-top: 4px; flex-wrap: wrap; justify-content: center;
}

/* ── Lista compacta (pedidos enviados) ── */
.sent-list { display: flex; flex-direction: column; gap: 10px; }

/* ── Estado vazio ── */
.friends-empty {
  padding: 36px 24px; text-align: center;
  border: 1px dashed var(--border); border-radius: 16px;
  background: rgba(255,255,255,.35); color: var(--muted);
}
[data-theme="dark"] .friends-empty { background: rgba(255,255,255,.03); }
.friends-empty-icon { font-size: 32px; margin-bottom: 10px; }
.friends-empty h4 { font-size: 16px; font-weight: 600; color: var(--fg); margin: 0 0 6px; }
.friends-empty p  { font-size: 13px; margin: 0; }

/* ── Responsive ── */
@media (max-width: 700px) {
  .friends-wrap { padding: 20px 16px 60px; gap: 28px; }
  .pg-friends-banner { padding: 28px 16px 20px; }
  .friends-search-form { flex-wrap: wrap; }
  .friends-search-btn { width: 100%; justify-content: center; }
  .friends-grid { grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); }
  .user-row-actions { flex-wrap: wrap; }
}
</style>

<div class="friends-wrap">

  <?php if ($flashOk !== ''): ?>
    <div class="af-alert af-alert-ok">
      <svg width="16" height="16" viewBox="0 0 16 16" fill="none"><path d="M2.5 8l4 4 7-7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
      <?= esc($flashOk) ?>
    </div>
  <?php endif; ?>

  <?php if ($flashErr !== ''): ?>
    <div class="af-alert af-alert-err">
      <svg width="16" height="16" viewBox="0 0 16 16" fill="none"><circle cx="8" cy="8" r="6" stroke="currentColor" stroke-width="1.5"/><path d="M8 5v3M8 10.5v.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
      <?= esc($flashErr) ?>
    </div>
  <?php endif; ?>

  <!-- ════════════════════════════════════════════
       PESQUISA DE UTILIZADORES
       ════════════════════════════════════════════ -->
  <div class="friends-search-box">
    <h2>Encontrar utilizadores</h2>
    <form class="friends-search-form" method="get" action="/PAP/amigos.php" role="search">
      <input
        type="search"
        name="q"
        class="friends-search-input"
        value="<?= esc($query) ?>"
        placeholder="Pesquisar por nome ou username…"
        aria-label="Pesquisar utilizadores"
        autocomplete="off"
      >
      <button type="submit" class="friends-search-btn">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;margin-right:4px"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
        Pesquisar
      </button>
      <?php if ($query !== ''): ?>
        <a href="/PAP/amigos.php" class="btn-af btn-af-ghost">Limpar</a>
      <?php endif; ?>
    </form>

    <?php if ($query !== ''): ?>
      <?php if ($searchResults): ?>
        <div class="search-results-list">
          <?php foreach ($searchResults as $u):
            $uid    = (int)$u['id_utilizador'];
            $status = 'none';
            $reqId  = 0;
            try {
                $status = friendship_status($db, $me, $uid);
                // Obter id_amizade se pendente (para aceitar/recusar inline)
                if ($status === 'pending_received') {
                    $stReq = $db->prepare(
                        'SELECT id_amizade FROM amizades
                         WHERE id_remetente = ? AND id_destinatario = ? AND estado = "pendente"
                         LIMIT 1'
                    );
                    $stReq->bind_param('ii', $uid, $me);
                    $stReq->execute();
                    $rowReq = $stReq->get_result()->fetch_assoc();
                    $reqId  = $rowReq ? (int)$rowReq['id_amizade'] : 0;
                } elseif ($status === 'pending_sent') {
                    $stReq = $db->prepare(
                        'SELECT id_amizade FROM amizades
                         WHERE id_remetente = ? AND id_destinatario = ? AND estado = "pendente"
                         LIMIT 1'
                    );
                    $stReq->bind_param('ii', $me, $uid);
                    $stReq->execute();
                    $rowReq = $stReq->get_result()->fetch_assoc();
                    $reqId  = $rowReq ? (int)$rowReq['id_amizade'] : 0;
                }
            } catch (Throwable) {}
            $initial = mb_strtoupper(mb_substr((string)$u['nome'], 0, 1));
          ?>
          <div class="user-row">
            <!-- Avatar -->
            <a href="/PAP/perfil.php?id=<?= $uid ?>" class="user-row-avatar" aria-label="Ver perfil de <?= esc($u['nome']) ?>">
              <?php if (!empty($u['foto_perfil'])): ?>
                <img src="<?= esc($u['foto_perfil']) ?>" alt="">
              <?php else: ?>
                <?= esc($initial) ?>
              <?php endif; ?>
            </a>

            <!-- Info -->
            <div class="user-row-info">
              <a href="/PAP/perfil.php?id=<?= $uid ?>" class="user-row-name"><?= esc($u['nome']) ?></a>
              <?php if (!empty($u['username'])): ?>
                <div class="user-row-username">@<?= esc($u['username']) ?></div>
              <?php endif; ?>
            </div>

            <!-- Ações consoante estado -->
            <div class="user-row-actions">
              <?php if ($status === 'amigos'): ?>
                <span class="fs-badge fs-badge-friends">
                  <svg width="12" height="12" viewBox="0 0 16 16" fill="none"><path d="M2.5 8l4 4 7-7" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                  Amigos
                </span>
                <a href="/PAP/mensagens.php?destinatario=<?= $uid ?>" class="btn-af btn-af-msg">Mensagem</a>

              <?php elseif ($status === 'pending_sent'): ?>
                <span class="fs-badge fs-badge-sent">Pedido enviado</span>
                <?php if ($reqId > 0): ?>
                  <form method="post" action="<?= esc($selfUrl) ?>">
                    <input type="hidden" name="_action"    value="cancelar">
                    <input type="hidden" name="id_amizade" value="<?= $reqId ?>">
                    <button type="submit" class="btn-af btn-af-ghost">Cancelar</button>
                  </form>
                <?php endif; ?>

              <?php elseif ($status === 'pending_received'): ?>
                <span class="fs-badge fs-badge-received">Quer ser amigo</span>
                <?php if ($reqId > 0): ?>
                  <form method="post" action="<?= esc($selfUrl) ?>" style="display:inline-flex;gap:6px">
                    <input type="hidden" name="id_amizade" value="<?= $reqId ?>">
                    <button type="submit" name="_action" value="aceitar" class="btn-af btn-af-green">Aceitar</button>
                    <button type="submit" name="_action" value="recusar" class="btn-af btn-af-red">Recusar</button>
                  </form>
                <?php endif; ?>

              <?php elseif ($status === 'bloqueada'): ?>
                <span class="fs-badge" style="background:rgba(100,100,100,.1);color:var(--muted);border:1px solid var(--border)">Bloqueado</span>

              <?php else: /* none */ ?>
                <form method="post" action="<?= esc($selfUrl) ?>">
                  <input type="hidden" name="_action"      value="enviar">
                  <input type="hidden" name="destinatario" value="<?= $uid ?>">
                  <button type="submit" class="btn-af btn-af-primary">
                    <svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M8 3v10M3 8h10" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                    Adicionar
                  </button>
                </form>
              <?php endif; ?>
            </div>
          </div>
          <?php endforeach; ?>
        </div>

      <?php else: ?>
        <div class="search-results-empty">
          Nenhum utilizador encontrado para "<strong><?= esc($query) ?></strong>".
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div><!-- /friends-search-box -->


  <!-- ════════════════════════════════════════════
       PEDIDOS RECEBIDOS
       ════════════════════════════════════════════ -->
  <?php if ($pendingRequests): ?>
  <div class="friends-section">
    <div class="friends-section-hd">
      <h2>Pedidos recebidos</h2>
      <span class="friends-count-pill"><?= count($pendingRequests) ?></span>
    </div>

    <div class="sent-list">
      <?php foreach ($pendingRequests as $req):
        $rid     = (int)$req['id_amizade'];
        $uid     = (int)$req['id_remetente'];
        $initial = mb_strtoupper(mb_substr((string)$req['nome'], 0, 1));
      ?>
      <div class="user-row">
        <a href="/PAP/perfil.php?id=<?= $uid ?>" class="user-row-avatar" aria-label="Ver perfil de <?= esc($req['nome']) ?>">
          <?php if (!empty($req['foto_perfil'])): ?>
            <img src="<?= esc($req['foto_perfil']) ?>" alt="">
          <?php else: ?>
            <?= esc($initial) ?>
          <?php endif; ?>
        </a>

        <div class="user-row-info">
          <a href="/PAP/perfil.php?id=<?= $uid ?>" class="user-row-name"><?= esc($req['nome']) ?></a>
          <?php if (!empty($req['username'])): ?>
            <div class="user-row-username">@<?= esc($req['username']) ?></div>
          <?php endif; ?>
          <div class="user-row-meta">Há <?= format_relative_time($req['criado_em'] ?? null) ?></div>
        </div>

        <div class="user-row-actions">
          <form method="post" action="<?= esc($selfUrl) ?>" style="display:inline-flex;gap:6px">
            <input type="hidden" name="id_amizade" value="<?= $rid ?>">
            <button type="submit" name="_action" value="aceitar" class="btn-af btn-af-green">
              <svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M2.5 8l4 4 7-7" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
              Aceitar
            </button>
            <button type="submit" name="_action" value="recusar" class="btn-af btn-af-red">Recusar</button>
          </form>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>


  <!-- ════════════════════════════════════════════
       OS MEUS AMIGOS
       ════════════════════════════════════════════ -->
  <div class="friends-section">
    <div class="friends-section-hd">
      <h2>Os meus amigos</h2>
      <span class="friends-count-pill"><?= count($friends) ?></span>
    </div>

    <?php if ($friends): ?>
    <div class="friends-grid">
      <?php foreach ($friends as $f):
        $uid     = (int)$f['id_utilizador'];
        $initial = mb_strtoupper(mb_substr((string)$f['nome'], 0, 1));
      ?>
      <div class="friend-card">
        <!-- Avatar -->
        <a href="/PAP/perfil.php?id=<?= $uid ?>" class="friend-card-ava" aria-label="Perfil de <?= esc($f['nome']) ?>">
          <?php if (!empty($f['foto_perfil'])): ?>
            <img src="<?= esc($f['foto_perfil']) ?>" alt="">
          <?php else: ?>
            <?= esc($initial) ?>
          <?php endif; ?>
        </a>

        <!-- Nome / username -->
        <a href="/PAP/perfil.php?id=<?= $uid ?>" class="friend-card-name"><?= esc($f['nome']) ?></a>
        <?php if (!empty($f['username'])): ?>
          <div class="friend-card-username">@<?= esc($f['username']) ?></div>
        <?php endif; ?>
        <?php if (!empty($f['amizade_desde'])): ?>
          <div class="friend-card-since">Amigos desde <?= esc(format_relative_time($f['amizade_desde'])) ?></div>
        <?php endif; ?>

        <!-- Ações -->
        <div class="friend-card-actions">
          <a href="/PAP/mensagens.php?destinatario=<?= $uid ?>" class="btn-af btn-af-msg">
            <svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M2 2h12v10H9l-3 2v-2H2z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
            Mensagem
          </a>
          <a href="/PAP/perfil.php?id=<?= $uid ?>" class="btn-af btn-af-ghost">Perfil</a>
          <form method="post" action="<?= esc($selfUrl) ?>" onsubmit="return confirm('Remover <?= esc(addslashes($f['nome'])) ?> dos teus amigos?')">
            <input type="hidden" name="_action" value="remover">
            <input type="hidden" name="outro"   value="<?= $uid ?>">
            <button type="submit" class="btn-af btn-af-red" title="Remover amigo">
              <svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M3 8h10" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
            </button>
          </form>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <?php else: ?>
    <div class="friends-empty">
      <div class="friends-empty-icon">👋</div>
      <h4>Ainda não tens amigos</h4>
      <p>Usa a pesquisa acima para encontrar utilizadores e enviar pedidos de amizade.</p>
    </div>
    <?php endif; ?>
  </div>


  <!-- ════════════════════════════════════════════
       PEDIDOS ENVIADOS
       ════════════════════════════════════════════ -->
  <?php if ($sentRequests): ?>
  <div class="friends-section">
    <div class="friends-section-hd">
      <h2>Pedidos enviados</h2>
      <span class="friends-count-pill"><?= count($sentRequests) ?></span>
    </div>

    <div class="sent-list">
      <?php foreach ($sentRequests as $req):
        $rid     = (int)$req['id_amizade'];
        $uid     = (int)$req['id_destinatario'];
        $initial = mb_strtoupper(mb_substr((string)$req['nome'], 0, 1));
      ?>
      <div class="user-row">
        <a href="/PAP/perfil.php?id=<?= $uid ?>" class="user-row-avatar" aria-label="Ver perfil de <?= esc($req['nome']) ?>">
          <?php if (!empty($req['foto_perfil'])): ?>
            <img src="<?= esc($req['foto_perfil']) ?>" alt="">
          <?php else: ?>
            <?= esc($initial) ?>
          <?php endif; ?>
        </a>

        <div class="user-row-info">
          <a href="/PAP/perfil.php?id=<?= $uid ?>" class="user-row-name"><?= esc($req['nome']) ?></a>
          <?php if (!empty($req['username'])): ?>
            <div class="user-row-username">@<?= esc($req['username']) ?></div>
          <?php endif; ?>
          <div class="user-row-meta">Enviado há <?= format_relative_time($req['criado_em'] ?? null) ?></div>
        </div>

        <div class="user-row-actions">
          <span class="fs-badge fs-badge-sent">Pendente</span>
          <form method="post" action="<?= esc($selfUrl) ?>">
            <input type="hidden" name="_action"    value="cancelar">
            <input type="hidden" name="id_amizade" value="<?= $rid ?>">
            <button type="submit" class="btn-af btn-af-ghost">Cancelar</button>
          </form>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

</div><!-- /friends-wrap -->

<?php require_once __DIR__ . '/includes/footer.php'; ?>
