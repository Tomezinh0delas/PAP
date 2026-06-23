<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/app.php';

// ── Quem é o perfil ─────────────────────────────────────────────
$viewId  = isset($_GET['id']) ? (int)$_GET['id'] : current_user_id();
if ($viewId <= 0) { header('Location: /PAP/login.php'); exit; }

$isOwn       = is_logged_in() && $viewId === current_user_id();
$isAdminUser = is_admin($db);
$welcome     = ($isOwn && ($_GET['welcome'] ?? '') === '1');

// ── Utilizador do perfil ─────────────────────────────────────────
$profileUser = null;
if ($db) {
    $st = $db->prepare('SELECT u.*, r.nome AS role_nome FROM utilizadores u LEFT JOIN roles r ON r.id_role=u.id_role WHERE u.id_utilizador=? LIMIT 1');
    $st->bind_param('i', $viewId);
    $st->execute();
    $profileUser = $st->get_result()->fetch_assoc() ?: null;
}
if (!$profileUser) { http_response_code(404); echo 'Utilizador não encontrado.'; exit; }
if (($profileUser['estado_conta'] ?? '') === 'banida' && !$isOwn && !$isAdminUser) {
    http_response_code(403); echo 'Conta suspensa.'; exit;
}

$viewerUser = current_user($db);
$profileLocation = user_location_label($profileUser);
$profileShipping = shipping_estimate_between($viewerUser, $profileUser);

// ── Stats & nível ────────────────────────────────────────────────
$stats = get_seller_stats($db, $viewId);
$gamification = gamification_sync_user($db, $viewId);
$stats['total_vendas'] = (int)$gamification['total_vendas'];
$stats['trust_score'] = (float)$gamification['trust_score'];
$stats['total_reviews'] = (int)$gamification['total_reviews'];
$level = [
    'nivel' => (int)$gamification['nivel'],
    'nome' => (string)$gamification['nivel_nome'],
    'cor' => (string)$gamification['cor'],
];

// ── Seguidores ───────────────────────────────────────────────────
$followersCount = 0;
$followingCount = 0;
$iAmFollowing   = false;
if ($db) {
    try {
        if ($db->query("SHOW TABLES LIKE 'seguidores'")->num_rows > 0) {
            $r = $db->prepare('SELECT COUNT(*) c FROM seguidores WHERE id_seguido=?');
            $r->bind_param('i', $viewId); $r->execute();
            $followersCount = (int)($r->get_result()->fetch_assoc()['c'] ?? 0);
            $r->close();

            $r = $db->prepare('SELECT COUNT(*) c FROM seguidores WHERE id_seguidor=?');
            $r->bind_param('i', $viewId); $r->execute();
            $followingCount = (int)($r->get_result()->fetch_assoc()['c'] ?? 0);
            $r->close();

            if (is_logged_in() && !$isOwn) {
                $me = current_user_id();
                $r = $db->prepare('SELECT 1 FROM seguidores WHERE id_seguidor=? AND id_seguido=? LIMIT 1');
                $r->bind_param('ii', $me, $viewId); $r->execute();
                $iAmFollowing = (bool)$r->get_result()->fetch_assoc();
                $r->close();
            }
        }
    } catch (Throwable) {}
}

// ── Produtos que o utilizador deu like (favoritos do dono do perfil)
// Servem para mostrar "produtos que interessaram" agrupados por vendedor.
$userFavorites = [];
if ($db) {
    try {
        $st = $db->prepare(
            'SELECT p.id_produto, p.titulo, p.preco, p.moeda, p.id_vendedor,
                    img.url_imagem, u.nome AS vendedor_nome
             FROM favoritos f
             JOIN produtos p ON p.id_produto = f.id_produto
             JOIN utilizadores u ON u.id_utilizador = p.id_vendedor
             LEFT JOIN (SELECT id_produto, MIN(url_imagem) AS url_imagem FROM produto_imagens GROUP BY id_produto) img
                    ON img.id_produto = p.id_produto
             WHERE f.id_utilizador = ?
             ORDER BY f.criado_em DESC LIMIT 24'
        );
        $st->bind_param('i', $viewId);
        $st->execute();
        $userFavorites = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable) {}
}

$nextT = (int)($gamification['xp_proximo'] ?? 0);
$lvlPct = (int)($gamification['progresso'] ?? 0);

// ── Produtos ─────────────────────────────────────────────────────
$userProducts = [];
if ($db) {
    try {
        $st2 = $db->prepare(
            'SELECT p.id_produto,p.titulo,p.preco,p.moeda,p.condicao,p.estado_anuncio,p.criado_em,img.url_imagem
             FROM produtos p
             LEFT JOIN (SELECT id_produto,MIN(url_imagem) AS url_imagem FROM produto_imagens GROUP BY id_produto) img ON img.id_produto=p.id_produto
             WHERE p.id_vendedor=?
             ORDER BY p.criado_em DESC LIMIT 24'
        );
        $st2->bind_param('i', $viewId);
        $st2->execute();
        $userProducts = $st2->get_result()->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable) {}
}
$activeCount = count(array_filter($userProducts, fn($p) => ($p['estado_anuncio'] ?? '') === 'ativo'));

// ── Avaliações ───────────────────────────────────────────────────
$reviews = [];
if ($db) {
    try {
        $st3 = $db->prepare(
            'SELECT a.estrelas AS nota,a.comentario,a.criado_em,
                    u.nome AS avaliador,u.foto_perfil AS avaliador_foto,u.id_utilizador AS avaliador_id
             FROM avaliacoes a
             JOIN utilizadores u ON u.id_utilizador=a.id_avaliador
             WHERE a.id_avaliado=? ORDER BY a.criado_em DESC LIMIT 30'
        );
        $st3->bind_param('i', $viewId);
        $st3->execute();
        $reviews = $st3->get_result()->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable) {}
}
// Distribuição de estrelas
$revDist = array_fill(1, 5, 0);
foreach ($reviews as $r) { $s = min(5,max(1,(int)($r['nota']??0))); $revDist[$s]++; }
$totalRevs = array_sum($revDist);

// ── Sugestões ────────────────────────────────────────────────────
$suggestions = [];
if ($db) {
    try {
        $sug = $db->prepare(
            'SELECT p.id_produto,p.titulo,p.preco,p.moeda,p.condicao,
                    img.url_imagem,u.nome AS vendedor_nome,u.id_utilizador AS id_vendedor
             FROM produtos p
             JOIN utilizadores u ON u.id_utilizador=p.id_vendedor
             LEFT JOIN (SELECT id_produto,MIN(url_imagem) AS url_imagem FROM produto_imagens GROUP BY id_produto) img ON img.id_produto=p.id_produto
             WHERE p.estado_anuncio="ativo" AND p.id_vendedor<>?
             ORDER BY RAND() LIMIT 8'
        );
        $sug->bind_param('i', $viewId);
        $sug->execute();
        $suggestions = $sug->get_result()->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable) {}
}

// ── Guardar definições ───────────────────────────────────────────
$saved = false; $saveErrors = [];
if ($isOwn && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $db) {
    $action = $_POST['action'] ?? '';

    if ($action === 'perfil') {
        $nome     = trim($_POST['nome']     ?? '');
        $username = trim($_POST['username'] ?? '');
        $bio      = trim($_POST['bio']      ?? '');
        $pais     = normalize_location_value($_POST['pais'] ?? '');
        $cidade   = normalize_location_value($_POST['cidade'] ?? '');
        $dataNascimento = trim($_POST['data_nascimento'] ?? '');
        $responsavelNome = trim($_POST['responsavel_nome'] ?? '');
        $responsavelEmail = trim($_POST['responsavel_email'] ?? '');
        $responsavelContacto = trim($_POST['responsavel_contacto'] ?? '');
        minority_ensure_schema($db);
        $idade = $dataNascimento !== '' ? user_age_from_birthdate($dataNascimento) : null;
        $menor = $idade !== null && $idade < 18;

        // Upload de foto de perfil
        $foto = $profileUser['foto_perfil'] ?? '';
        if (!empty($_FILES['foto_file']['tmp_name']) && $_FILES['foto_file']['error'] === UPLOAD_ERR_OK) {
            $allowed = ['image/jpeg','image/png','image/webp','image/gif'];
            $mime    = mime_content_type($_FILES['foto_file']['tmp_name']);
            if (in_array($mime, $allowed, true)) {
                $ext     = match($mime) { 'image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif', default=>'jpg' };
                $dir     = __DIR__ . '/uploads/avatars/';
                if (!is_dir($dir)) @mkdir($dir, 0755, true);
                $fname   = 'u' . $viewId . '_' . uniqid() . '.' . $ext;
                if (move_uploaded_file($_FILES['foto_file']['tmp_name'], $dir . $fname)) {
                    $foto = '/PAP/uploads/avatars/' . $fname;
                }
            } else {
                $saveErrors[] = 'Formato de imagem inválido (JPEG, PNG, WebP ou GIF).';
            }
        }

        if ($nome === '') $saveErrors[] = 'Nome obrigatório.';
        if ($username !== '' && !preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username))
            $saveErrors[] = 'Username inválido (3-30 chars, letras/números/_).';
        if ($dataNascimento !== '' && $idade === null)
            $saveErrors[] = 'Data de nascimento invalida.';
        elseif ($idade !== null && $idade < 13)
            $saveErrors[] = 'Tens de ter pelo menos 13 anos para usar a Loona.';
        if ($menor) {
            if ($responsavelNome === '')
                $saveErrors[] = 'Indica o nome do responsavel.';
            if ($responsavelEmail === '' && $responsavelContacto === '')
                $saveErrors[] = 'Indica email ou contacto do responsavel.';
            if ($responsavelEmail !== '' && !filter_var($responsavelEmail, FILTER_VALIDATE_EMAIL))
                $saveErrors[] = 'Email do responsavel invalido.';
        }
        if (empty($saveErrors)) {
            $chk = $db->prepare('SELECT id_utilizador FROM utilizadores WHERE username=? AND id_utilizador<>? LIMIT 1');
            $chk->bind_param('si', $username, $viewId);
            $chk->execute();
            if ($chk->get_result()->fetch_assoc()) $saveErrors[] = 'Username já em uso.';
        }
        if (empty($saveErrors)) {
            $sets = ['nome=?', 'username=?', 'bio=?', 'foto_perfil=?'];
            $types = 'ssss';
            $params = [$nome, $username, $bio, $foto];
            if (db_column_exists($db, 'utilizadores', 'pais')) {
                $sets[] = 'pais=?';
                $types .= 's';
                $params[] = $pais;
            }
            if (db_column_exists($db, 'utilizadores', 'cidade')) {
                $sets[] = 'cidade=?';
                $types .= 's';
                $params[] = $cidade;
            }
            if (db_column_exists($db, 'utilizadores', 'data_nascimento')) {
                $menorInt = $menor ? 1 : 0;
                $sets[] = 'data_nascimento=?';
                $sets[] = 'menor=?';
                $sets[] = 'responsavel_nome=?';
                $sets[] = 'responsavel_email=?';
                $sets[] = 'responsavel_contacto=?';
                if (!$menor) {
                    $sets[] = 'responsavel_aprovado=0';
                    $responsavelNome = $responsavelEmail = $responsavelContacto = '';
                }
                $types .= 'sisss';
                $params[] = $dataNascimento !== '' ? $dataNascimento : null;
                $params[] = $menorInt;
                $params[] = $menor ? $responsavelNome : null;
                $params[] = $menor && $responsavelEmail !== '' ? $responsavelEmail : null;
                $params[] = $menor && $responsavelContacto !== '' ? $responsavelContacto : null;
            }
            $types .= 'i';
            $params[] = $viewId;
            $upd = $db->prepare('UPDATE utilizadores SET ' . implode(',', $sets) . ' WHERE id_utilizador=?');
            $upd->bind_param($types, ...$params);
            $upd->execute();
            $saved = true;
            $profileUser['nome']=$nome; $profileUser['username']=$username;
            $profileUser['bio']=$bio;   $profileUser['pais']=$pais; $profileUser['cidade']=$cidade; $profileUser['foto_perfil']=$foto?:null;
            $profileUser['data_nascimento']=$dataNascimento !== '' ? $dataNascimento : null;
            $profileUser['menor']=$menor ? 1 : 0;
            $profileUser['responsavel_nome']=$menor ? $responsavelNome : null;
            $profileUser['responsavel_email']=$menor ? $responsavelEmail : null;
            $profileUser['responsavel_contacto']=$menor ? $responsavelContacto : null;
            $profileLocation = user_location_label($profileUser);
            $profileShipping = shipping_estimate_between($viewerUser, $profileUser);
            $gamification = gamification_sync_user($db, $viewId);
            $stats['total_vendas'] = (int)$gamification['total_vendas'];
            $stats['trust_score'] = (float)$gamification['trust_score'];
            $stats['total_reviews'] = (int)$gamification['total_reviews'];
            $level = ['nivel' => (int)$gamification['nivel'], 'nome' => (string)$gamification['nivel_nome'], 'cor' => (string)$gamification['cor']];
        }
    }

    if ($action === 'upload_capa') {
        if (!empty($_FILES['capa_file']['tmp_name']) && $_FILES['capa_file']['error'] === UPLOAD_ERR_OK) {
            $allowed = ['image/jpeg','image/png','image/webp'];
            $mime    = mime_content_type($_FILES['capa_file']['tmp_name']);
            if (in_array($mime, $allowed, true)) {
                $ext   = match($mime) { 'image/png'=>'png','image/webp'=>'webp', default=>'jpg' };
                $dir   = __DIR__ . '/uploads/capas/';
                if (!is_dir($dir)) @mkdir($dir, 0755, true);
                $fname = 'capa_' . $viewId . '_' . uniqid() . '.' . $ext;
                if (move_uploaded_file($_FILES['capa_file']['tmp_name'], $dir . $fname)) {
                    $capaUrl = '/PAP/uploads/capas/' . $fname;
                    $upd = $db->prepare('UPDATE utilizadores SET foto_capa=? WHERE id_utilizador=?');
                    $upd->bind_param('si', $capaUrl, $viewId);
                    $upd->execute();
                    $profileUser['foto_capa'] = $capaUrl;
                    $saved = true;
                }
            } else {
                $saveErrors[] = 'Formato inválido (JPEG, PNG, WebP).';
            }
        }
    }

    if ($action === 'remove_capa') {
        $upd = $db->prepare('UPDATE utilizadores SET foto_capa=NULL WHERE id_utilizador=?');
        $upd->bind_param('i', $viewId);
        $upd->execute();
        $profileUser['foto_capa'] = null;
        $saved = true;
    }

    if ($action === 'preferencias') {
        $lingua   = $_POST['lingua']          ?? 'pt';
        $moeda    = $_POST['moeda_preferida'] ?? 'EUR';
        $genero   = $_POST['genero']          ?? '';
        $calcas   = trim($_POST['tamanho_calcas']   ?? '');
        $camisola = trim($_POST['tamanho_camisola'] ?? '');
        $sapatos  = trim($_POST['tamanho_sapatos']  ?? '');
        $estilo   = trim($_POST['estilo_roupa']     ?? '');
        $inter    = $_POST['interesses'] ?? [];
        $interStr = is_array($inter) ? implode(',', array_map('trim', $inter)) : '';
        $upd = $db->prepare('UPDATE utilizadores SET lingua=?,moeda_preferida=?,genero=?,tamanho_calcas=?,tamanho_camisola=?,tamanho_sapatos=?,estilo_roupa=?,interesses=? WHERE id_utilizador=?');
        $upd->bind_param('ssssssssi', $lingua, $moeda, $genero, $calcas, $camisola, $sapatos, $estilo, $interStr, $viewId);
        $upd->execute();
        $saved = true;
        $profileUser['lingua']=$lingua; $profileUser['moeda_preferida']=$moeda;
        $profileUser['genero']=$genero; $profileUser['tamanho_calcas']=$calcas;
        $profileUser['tamanho_camisola']=$camisola; $profileUser['tamanho_sapatos']=$sapatos;
        $profileUser['estilo_roupa']=$estilo; $profileUser['interesses']=$interStr;
    }
}

// ── Tabs & interesses ────────────────────────────────────────────
$tab = $_GET['tab'] ?? 'produtos';
if (!in_array($tab, ['produtos','avaliacoes','sobre','definicoes','preferencias'], true)) $tab = 'produtos';
if (!$isOwn && in_array($tab, ['definicoes','preferencias'], true)) $tab = 'produtos';

$interestsMeta = [
    // ── Existentes (preservam marcações já guardadas) ────────────────
    'jogos'        => ['Jogos',        '🎮','#7c3aed','#f3eeff'],
    'decoracao'    => ['Decoração',    '🏠','#db2777','#fff0f7'],
    'carros'       => ['Carros',       '🚗','#dc2626','#fff0f0'],
    'tecnologia'   => ['Tecnologia',   '📱','#2563eb','#eff4ff'],
    'moda'         => ['Moda',         '👗','#9333ea','#f5f0ff'],
    'desporto'     => ['Desporto',     '⚽','#16a34a','#f0fdf4'],
    'musica'       => ['Música',       '🎸','#4f46e5','#eef2ff'],
    'livros'       => ['Livros',       '📚','#d97706','#fffbeb'],
    'arte'         => ['Arte',         '🎨','#ea580c','#fff7ed'],
    'viagens'      => ['Viagens',      '✈️','#0891b2','#ecfeff'],
    'animais'      => ['Animais',      '🐾','#65a30d','#f7fee7'],
    'colecoes'     => ['Colecionismo', '✨','#ca8a04','#fefce8'],

    // ── Novos: cobrir todas as categorias do site ────────────────────
    'eletronica'   => ['Eletrónica',   '🔌','#0ea5e9','#f0f9ff'],
    'computadores' => ['Computadores', '💻','#6366f1','#eef2ff'],
    'telemoveis'   => ['Telemóveis',   '📞','#1d4ed8','#dbeafe'],
    'sapatos'      => ['Sapatos',      '👟','#0d9488','#f0fdfa'],
    'jardim'       => ['Jardim',       '🌱','#15803d','#ecfdf5'],
    'brinquedos'   => ['Brinquedos',   '🧸','#f59e0b','#fffbeb'],
    'beleza'       => ['Beleza',       '💄','#e11d48','#fff0f3'],
    'saude'        => ['Saúde',        '💊','#10b981','#d1fae5'],
];
$userInterests = array_filter(explode(',', $profileUser['interesses'] ?? ''));

// Completeness (owner)
$completionItems = [
    'Foto de perfil'   => !empty($profileUser['foto_perfil']),
    'Bio'              => !empty($profileUser['bio']),
    'Localizacao'      => $profileLocation !== '',
    'Interesses'       => !empty($profileUser['interesses']),
    'Data de nascimento' => !empty($profileUser['data_nascimento']),
    'Género'           => !empty($profileUser['genero']),
    'Produto publicado' => count($userProducts) > 0,
];
$completionPct = (int)round(array_sum($completionItems) / count($completionItems) * 100);

// Member since
$memberSince = !empty($profileUser['criado_em']) ? date('M Y', strtotime($profileUser['criado_em'])) : '—';

// ── Render ───────────────────────────────────────────────────────
$pageTitle    = esc($profileUser['nome']) . ' — Perfil';
$bodyClass    = 'pg-profile';
$bannerContent = '';
require_once __DIR__ . '/includes/header.php';
?>
<link rel="stylesheet" href="/PAP/assets/css/profile.css">

<?php
$_hasCover  = !empty($profileUser['foto_capa']);
$_coverStyle = '--accent:' . esc($level['cor']) . ($_hasCover ? ';background-image:url(\'' . esc($profileUser['foto_capa']) . '\')' : '');
?>
<!-- ══ COVER ══════════════════════════════════════════════════ -->
<div class="prf-cover" style="<?= $_coverStyle ?>"<?= $_hasCover ? ' data-has-cover="1"' : '' ?>>
  <div class="prf-cover-glow"></div>
  <div class="prf-cover-glow2"></div>
  <div class="prf-cover-dots"></div>
  <div class="prf-cover-circ"></div>
  <?php if ($isOwn): ?>
  <label class="prf-cover-upload-btn" title="<?= $_hasCover ? 'Alterar' : 'Adicionar' ?> imagem de capa">
    <svg viewBox="0 0 16 16" fill="none" style="width:13px;height:13px"><path d="M11 2l3 3L5 14H2v-3L11 2z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
    <span class="prf-cover-btn-text"><?= $_hasCover ? 'Alterar capa' : 'Adicionar capa' ?></span>
    <input type="file" id="capa-input" accept="image/*" style="display:none" onchange="uploadCapa(this)">
  </label>
  <?php endif; ?>
</div>

<!-- ══ PROFILE BLOCK ══════════════════════════════════════════ -->
<div class="prf-block">
  <div class="prf-block-inner">

    <?php if ($welcome): ?>
      <div class="alert-box alert-s" style="margin:16px 0 0">
        🎉 Bem-vindo à Loona, <?= esc($profileUser['nome']) ?>! O teu perfil está pronto.
      </div>
    <?php endif; ?>
    <?php if ($saved): ?>
      <div class="alert-box alert-s" style="margin:16px 0 0">✓ Definições guardadas com sucesso.</div>
    <?php endif; ?>
    <?php if ($saveErrors): ?>
      <div class="alert-box alert-e" style="margin:16px 0 0"><?= esc(implode(' ', $saveErrors)) ?></div>
    <?php endif; ?>

    <div class="prf-header-row" style="--accent:<?= esc($level['cor']) ?>">

      <!-- Avatar -->
      <div class="prf-ava-outer" style="--accent:<?= esc($level['cor']) ?>">
        <div class="prf-ava-ring"></div>
        <?php if (!empty($profileUser['foto_perfil'])): ?>
          <img src="<?= esc($profileUser['foto_perfil']) ?>" alt="" class="prf-ava-img">
        <?php else: ?>
          <div class="prf-ava-letter"><?= esc(strtoupper(mb_substr($profileUser['nome'],0,1))) ?></div>
        <?php endif; ?>
      </div>

      <!-- Info -->
      <div class="prf-header-info">
        <div class="prf-name-row">
          <span class="prf-name"><?= esc($profileUser['nome']) ?></span>
          <span class="prf-lvl-badge" style="background:<?= esc($level['cor']) ?>18;color:<?= esc($level['cor']) ?>;border-color:<?= esc($level['cor']) ?>40">
            Nv.<?= $level['nivel'] ?> <?= esc($level['nome']) ?>
          </span>
          <?php if (($profileUser['estado_conta']??'') === 'banida'): ?>
            <span class="prf-suspended-badge">Suspensa</span>
          <?php endif; ?>
        </div>
        <div class="prf-username">@<?= esc($profileUser['username'] ?? '') ?></div>
        <?php if ($profileLocation !== ''): ?>
          <div class="prf-username" style="margin-top:4px;color:var(--text2)">Localizacao: <?= esc($profileLocation) ?></div>
        <?php endif; ?>
        <?php if (!empty($profileUser['bio'])): ?>
          <p class="prf-bio"><?= nl2br(esc($profileUser['bio'])) ?></p>
        <?php endif; ?>
        <div class="prf-trust-row">
          <?= trust_stars_html($stats['trust_score']) ?>
          <span class="prf-trust-score"><?= number_format($stats['trust_score'],1) ?></span>
          <span class="prf-trust-count">(<?= (int)$stats['total_reviews'] ?> avaliações)</span>
        </div>
      </div>

      <!-- Actions -->
      <div class="prf-header-acts">
        <?php if (!$isOwn && is_logged_in()):
          $fStatus = friendship_status($db, current_user_id(), $viewId); ?>
          <?php if ($fStatus === 'none'): ?>
            <button class="prf-btn-add" onclick="friendAction('enviar', <?= $viewId ?>)">+ Adicionar amigo</button>
          <?php elseif ($fStatus === 'pending_sent'): ?>
            <button class="prf-btn-add prf-btn-pending" onclick="friendAction('cancelar_envio', <?= $viewId ?>)" title="Cancelar pedido">Pedido enviado ✓</button>
          <?php elseif ($fStatus === 'pending_received'): ?>
            <button class="prf-btn-add prf-btn-ok" onclick="friendAction('aceitar_recebido', <?= $viewId ?>)">Aceitar pedido</button>
          <?php elseif ($fStatus === 'amigos'): ?>
            <span class="prf-btn-add prf-btn-ok">✓ Amigos</span>
          <?php endif; ?>

          <!-- Botão Seguir (independente da amizade) -->
          <button class="prf-btn-follow<?= $iAmFollowing ? ' is-following' : '' ?>"
                  id="prfFollowBtn" data-utilizador="<?= (int)$viewId ?>">
            <?= $iAmFollowing ? '✓ A seguir' : '+ Seguir' ?>
          </button>
        <?php endif; ?>
        <?php if (!$isOwn && is_logged_in()): ?>
          <a href="/PAP/mensagens.php?destinatario=<?= $viewId ?>" class="prf-btn-msg">
            <svg viewBox="0 0 16 16" fill="none" style="width:15px;height:15px"><path d="M2 2h12v10H9l-3 2v-2H2z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
            Enviar mensagem
          </a>
        <?php elseif (!$isOwn): ?>
          <a href="/PAP/login.php" class="prf-btn-msg">Entrar para contactar</a>
        <?php endif; ?>
        <?php if ($isOwn): ?>
          <a href="?id=<?= $viewId ?>&tab=definicoes" class="prf-btn-sec">
            <svg viewBox="0 0 16 16" fill="none" style="width:14px;height:14px"><path d="M11 2l3 3L5 14H2v-3L11 2z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
            Editar perfil
          </a>
          <a href="/PAP/sell.php" class="prf-btn-sec">
            <svg viewBox="0 0 16 16" fill="none" style="width:14px;height:14px"><path d="M8 2v12M2 8h12" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
            Publicar produto
          </a>
        <?php endif; ?>
      </div>

    </div><!-- /prf-header-row -->

    <?php if (!$isOwn): ?>
      <div class="prf-shipping-note" style="margin:16px 0 0;padding:14px 16px;border:1px solid var(--line);border-radius:14px;background:var(--sky-foam);display:flex;justify-content:space-between;gap:14px;flex-wrap:wrap">
        <div>
          <strong style="display:block;color:var(--navy);font-size:.92rem"><?= esc($profileShipping['title']) ?></strong>
          <span style="display:block;color:var(--text3);font-size:.82rem;margin-top:3px"><?= esc($profileShipping['text']) ?></span>
          <?php if (!empty($profileShipping['seller_label'])): ?>
            <span style="display:block;color:var(--text2);font-size:.78rem;margin-top:6px">Vendedor: <?= esc($profileShipping['seller_label']) ?></span>
          <?php endif; ?>
        </div>
        <?php if (!empty($profileShipping['available'])): ?>
          <div style="text-align:right;min-width:150px">
            <strong style="display:block;color:var(--teal);font-size:1rem"><?= esc($profileShipping['price']) ?></strong>
            <span style="display:block;color:var(--text2);font-size:.82rem"><?= esc($profileShipping['days']) ?></span>
            <small style="display:block;color:var(--text3);font-size:.72rem;margin-top:3px"><?= esc($profileShipping['distance']) ?></small>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div><!-- /prf-block-inner -->
</div><!-- /prf-block -->

<?php
  $anunciosCount = count(array_filter($userProducts, fn($p) => ($p['estado_anuncio'] ?? '') === 'ativo'));
  $vendasUserCount = count(array_filter($userProducts, fn($p) => ($p['estado_anuncio'] ?? '') === 'vendido'));
?>
<!-- ══ STATS STRIP ═══════════════════════════════════════════ -->
<div class="prf-stats-strip">
  <div class="prf-stat-pill">
    <strong><?= $anunciosCount ?></strong>
    <span>Anúncios</span>
  </div>
  <div class="prf-stat-pill">
    <strong><?= $vendasUserCount ?></strong>
    <span>Vendas</span>
  </div>
  <div class="prf-stat-pill" id="prfFollowersPill">
    <strong id="prfFollowersCount"><?= (int)$followersCount ?></strong>
    <span>Seguidores</span>
  </div>
  <div class="prf-stat-pill">
    <strong><?= (int)$followingCount ?></strong>
    <span>A seguir</span>
  </div>
  <div class="prf-stat-pill">
    <strong><?= number_format($stats['trust_score'],1) ?>★</strong>
    <span>Confiança</span>
  </div>
  <div class="prf-stat-pill">
    <strong><?= esc($memberSince) ?></strong>
    <span>Membro desde</span>
  </div>
  <div class="prf-level-pill">
    <div class="prf-level-pill-labels">
      <span class="prf-level-pill-name">
        <svg viewBox="0 0 16 16" fill="none" style="width:13px;height:13px"><polygon points="8,1 10,6 15,6 11,9.5 12.5,15 8,12 3.5,15 5,9.5 1,6 6,6" stroke="<?= esc($level['cor']) ?>" fill="<?= esc($level['cor']) ?>" stroke-width=".5"/></svg>
        Nível <?= $level['nivel'] ?>: <?= esc($level['nome']) ?>
      </span>
      <span class="prf-level-pill-next">
        <?php if ($nextT === PHP_INT_MAX): ?>
          Nível máximo 🏆
        <?php else: ?>
          <?= (int)$gamification['xp'] ?> / <?= $nextT ?> XP
        <?php endif; ?>
      </span>
    </div>
    <div class="prf-level-bar">
      <div class="prf-level-bar-fill" style="width:<?= $lvlPct ?>%;background:<?= esc($level['cor']) ?>"></div>
    </div>
  </div>
</div>

<div class="prf-gamification-panel" style="max-width:1120px;margin:18px auto 0;padding:0 24px;display:grid;grid-template-columns:minmax(0,1.2fr) minmax(280px,.8fr);gap:16px">
  <section style="background:var(--card);border:1px solid var(--border);border-radius:18px;padding:18px;box-shadow:var(--shadow-sm)">
    <div style="display:flex;justify-content:space-between;gap:16px;align-items:flex-start;flex-wrap:wrap">
      <div>
        <div style="font-size:.78rem;font-weight:800;color:var(--muted);text-transform:uppercase;letter-spacing:.04em">Gamificacao</div>
        <h3 style="margin:4px 0 4px;color:var(--navy);font-size:1.15rem">Nivel <?= (int)$gamification['nivel'] ?> <?= esc((string)$gamification['nivel_nome']) ?></h3>
        <p style="margin:0;color:var(--text3);font-size:.9rem"><?= (int)$gamification['xp'] ?> XP<?= $nextT > 0 ? ' / ' . (int)$nextT . ' XP' : '' ?></p>
      </div>
      <div style="text-align:right">
        <strong style="display:block;font-size:1.6rem;color:<?= esc($level['cor']) ?>"><?= (int)$gamification['trust_percent'] ?>%</strong>
        <span style="font-size:.78rem;color:var(--muted);font-weight:700">trust score</span>
      </div>
    </div>
    <div class="prf-level-bar" style="margin-top:14px">
      <div class="prf-level-bar-fill" style="width:<?= $lvlPct ?>%;background:<?= esc($level['cor']) ?>"></div>
    </div>
  </section>
  <section style="background:var(--card);border:1px solid var(--border);border-radius:18px;padding:18px;box-shadow:var(--shadow-sm)">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:12px">
      <h3 style="margin:0;color:var(--navy);font-size:1.05rem">Badges</h3>
      <span style="font-size:.78rem;color:var(--muted);font-weight:700"><?= count($gamification['badges']) ?> ganhos</span>
    </div>
    <?php if (!empty($gamification['badges'])): ?>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <?php foreach (array_slice($gamification['badges'], 0, 6) as $badge): ?>
          <span title="<?= esc($badge['descricao'] ?? '') ?>" style="display:inline-flex;align-items:center;gap:6px;padding:8px 10px;border-radius:999px;background:<?= esc($level['cor']) ?>14;border:1px solid <?= esc($level['cor']) ?>36;color:var(--navy);font-size:.82rem;font-weight:800">
            <span><?= esc($badge['icon_url'] ?? 'badge') === 'star' ? '★' : (esc($badge['icon_url'] ?? '') === '5' ? '5' : '✓') ?></span>
            <?= esc($badge['nome'] ?? '') ?>
          </span>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <p style="margin:0;color:var(--text3);font-size:.88rem">Ainda sem badges.</p>
    <?php endif; ?>
  </section>
</div>

<?php
  // Aceita as novas tabs: anuncios, vendas, interessou (favoritos)
  if (!in_array($tab, ['produtos','anuncios','vendas','interessou','avaliacoes','sobre','definicoes','preferencias'], true)) {
    $tab = 'anuncios';
  }
  if ($tab === 'produtos') $tab = 'anuncios'; // retrocompat
?>
<!-- ══ TABS ════════════════════════════════════════════════════ -->
<div class="prf-tabs-wrap">
  <div class="prf-tabs-inner">
    <a href="?id=<?= $viewId ?>&tab=anuncios" data-tab="anuncios" class="prf-tab<?= $tab==='anuncios'?' active':'' ?>">
      Anúncios <span class="prf-tab-count"><?= $anunciosCount ?></span>
    </a>
    <a href="?id=<?= $viewId ?>&tab=vendas" data-tab="vendas" class="prf-tab<?= $tab==='vendas'?' active':'' ?>">
      Vendas <span class="prf-tab-count"><?= $vendasUserCount ?></span>
    </a>
    <a href="?id=<?= $viewId ?>&tab=interessou" data-tab="interessou" class="prf-tab<?= $tab==='interessou'?' active':'' ?>">
      Interessou <span class="prf-tab-count"><?= count($userFavorites) ?></span>
    </a>
    <a href="?id=<?= $viewId ?>&tab=avaliacoes" data-tab="avaliacoes" class="prf-tab<?= $tab==='avaliacoes'?' active':'' ?>">
      Avaliações <span class="prf-tab-count"><?= (int)$stats['total_reviews'] ?></span>
    </a>
    <a href="?id=<?= $viewId ?>&tab=sobre" data-tab="sobre" class="prf-tab<?= $tab==='sobre'?' active':'' ?>">
      Sobre
    </a>
    <?php if ($isOwn): ?>
      <a href="?id=<?= $viewId ?>&tab=definicoes" data-tab="definicoes" class="prf-tab<?= $tab==='definicoes'?' active':'' ?>">
        Definições
      </a>
      <a href="?id=<?= $viewId ?>&tab=preferencias" data-tab="preferencias" class="prf-tab<?= $tab==='preferencias'?' active':'' ?>">
        Preferências
      </a>
    <?php endif; ?>
  </div>
</div>

<!-- ══ TAB CONTENT ═════════════════════════════════════════════ -->
<style>
  .prf-tab-panel { display: none; }
  .prf-tab-panel.is-active { display: block; }
  .prf-suggestions { display: none; }
  .prf-suggestions.is-active { display: block; }
  .prf-btn-add { padding:9px 18px; border-radius:999px; border:1.5px solid var(--accent); color:var(--accent); background:transparent; font-weight:600; font-size:.84rem; cursor:pointer; transition:.2s; }
  .prf-btn-add:hover { background:var(--accent); color:#fff; }
  .prf-btn-pending { border-color:var(--muted); color:var(--muted); }
  .prf-btn-ok { border-color:#22c55e; color:#22c55e; }
  .prf-btn-follow {
    padding:9px 18px; border-radius:999px;
    border:1.5px solid #e0506a; color:#e0506a;
    background:transparent; font-weight:600; font-size:.84rem;
    cursor:pointer; transition:.2s; font-family:inherit;
  }
  .prf-btn-follow:hover { background:#e0506a; color:#fff; }
  .prf-btn-follow.is-following { background:#e0506a; color:#fff; }
  .prf-btn-follow.is-following:hover { background:#c93a55; border-color:#c93a55; }

  /* Cards de "favoritos" do utilizador agrupados por vendedor */
  .prf-fav-vendor-block { margin-top:14px; }
  .prf-fav-vendor-hd {
    display:flex; align-items:center; gap:10px;
    margin: 18px 0 10px; padding-bottom:8px;
    border-bottom:1px dashed var(--border);
  }
  .prf-fav-vendor-hd a {
    font-weight:700; color:var(--fg); text-decoration:none;
  }
  .prf-fav-vendor-hd a:hover { color:var(--accent); }
  .prf-fav-vendor-hd .prf-fav-pill {
    font-size:11px; padding:2px 10px; border-radius:999px;
    background:var(--bg-2); color:var(--muted); border:1px solid var(--border);
  }
</style>
<div class="prf-content" data-active-tab="<?= esc($tab) ?>">

<?php
  // Helper local para renderizar um card de produto
  $renderProductCard = function(array $p) use ($isOwn) {
      $cond = condition_info($p['condicao'] ?? '');
      $isActive = ($p['estado_anuncio'] ?? '') === 'ativo';
      ob_start(); ?>
      <article class="prf-product-card">
        <a href="/PAP/produto.php?id=<?= (int)$p['id_produto'] ?>" class="prf-product-link">
          <?php if (!empty($p['url_imagem'])): ?>
            <img src="<?= esc($p['url_imagem']) ?>" alt="<?= esc($p['titulo']) ?>" loading="lazy">
          <?php else: ?>
            <div class="prf-product-noimg">
              <svg viewBox="0 0 48 48" fill="none"><rect x="8" y="12" width="32" height="26" rx="4" stroke="currentColor" stroke-width="1.5"/><circle cx="18" cy="22" r="4" stroke="currentColor" stroke-width="1.5"/><path d="M8 34l10-8 8 6 6-5 8 7" stroke="currentColor" stroke-width="1.5"/></svg>
            </div>
          <?php endif; ?>
          <span class="pc-badge cond-badge <?= esc($cond['class']) ?>" style="position:absolute;top:10px;left:10px"><?= esc($cond['label']) ?></span>
          <?php if (!$isActive && ($p['estado_anuncio'] ?? '') !== ''): ?>
            <div class="prf-prod-overlay"><?= esc($p['estado_anuncio']) ?></div>
          <?php endif; ?>
        </a>
        <div class="prf-product-body">
          <a href="/PAP/produto.php?id=<?= (int)$p['id_produto'] ?>" class="prf-product-title"><?= esc($p['titulo']) ?></a>
          <div class="prf-product-price"><?= format_price($p['preco'], $p['moeda'] ?? 'EUR') ?></div>
          <div class="prf-product-foot">
            <span class="prf-product-age"><?= format_relative_time($p['criado_em'] ?? null) ?></span>
          </div>
        </div>
        <?php if ($isOwn && !empty($p['criado_em'])): // só mostra editar nos próprios produtos ?>
          <a href="/PAP/sell.php?editar=<?= (int)$p['id_produto'] ?>" class="prf-product-edit-link">✏ Editar anúncio</a>
        <?php endif; ?>
      </article>
      <?php return ob_get_clean();
  };

  $produtosAnuncios = array_values(array_filter($userProducts, fn($p) => ($p['estado_anuncio'] ?? '') === 'ativo'));
  $produtosVendas   = array_values(array_filter($userProducts, fn($p) => ($p['estado_anuncio'] ?? '') === 'vendido'));
?>

<!-- ── PANEL: Anúncios (produtos ativos) ─────────────────── -->
<div class="prf-tab-panel" data-panel="anuncios">
  <?php if ($isOwn && $completionPct < 100): ?>
    <div class="prf-complete-card">
      <div class="prf-complete-pct"><?= $completionPct ?>%</div>
      <div class="prf-complete-body">
        <h4>Completa o teu perfil para venderes mais</h4>
        <div class="prf-complete-bar-track">
          <div class="prf-complete-bar-fill" style="width:<?= $completionPct ?>%"></div>
        </div>
        <div class="prf-complete-chips">
          <?php foreach ($completionItems as $label => $done): ?>
            <span class="prf-complete-chip <?= $done ? 'done' : 'todo' ?>">
              <?= $done ? '✓' : '○' ?> <?= esc($label) ?>
            </span>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($produtosAnuncios): ?>
    <div class="prf-product-grid">
      <?php foreach ($produtosAnuncios as $p) echo $renderProductCard($p); ?>
    </div>
  <?php else: ?>
    <div class="prf-empty">
      <div class="prf-empty-icon">📦</div>
      <h4>Sem anúncios ativos</h4>
      <?php if ($isOwn): ?>
        <p>Publica o teu primeiro produto e começa a vender!</p>
        <a href="/PAP/sell.php" class="btn-p" style="margin-top:20px;display:inline-flex;padding:12px 28px">Publicar agora</a>
      <?php else: ?>
        <p>Este utilizador ainda não tem produtos à venda.</p>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div><!-- /panel anuncios -->

<!-- ── PANEL: Vendas (produtos vendidos) ──────────────────── -->
<div class="prf-tab-panel" data-panel="vendas">
  <?php if ($produtosVendas): ?>
    <div class="prf-product-grid">
      <?php foreach ($produtosVendas as $p) echo $renderProductCard($p); ?>
    </div>
  <?php else: ?>
    <div class="prf-empty">
      <div class="prf-empty-icon">💰</div>
      <h4>Sem vendas ainda</h4>
      <p><?= $isOwn ? 'Quando vendes um anúncio aparece aqui.' : 'Este utilizador ainda não vendeu nada.' ?></p>
    </div>
  <?php endif; ?>
</div><!-- /panel vendas -->

<!-- ── PANEL: Interessou (favoritos do utilizador) ───────── -->
<div class="prf-tab-panel" data-panel="interessou">
  <?php if ($userFavorites): ?>
    <?php
      // Agrupar favoritos por vendedor para mostrar "produto X que o vendedor Y postou e que interessou"
      $grouped = [];
      foreach ($userFavorites as $f) {
          $vid = (int)$f['id_vendedor'];
          if (!isset($grouped[$vid])) {
              $grouped[$vid] = ['nome' => $f['vendedor_nome'], 'produtos' => []];
          }
          $grouped[$vid]['produtos'][] = $f;
      }
    ?>
    <?php foreach ($grouped as $vid => $g): ?>
      <div class="prf-fav-vendor-block">
        <div class="prf-fav-vendor-hd">
          <a href="/PAP/perfil.php?id=<?= (int)$vid ?>">@<?= esc($g['nome']) ?></a>
          <span class="prf-fav-pill"><?= count($g['produtos']) ?> produto<?= count($g['produtos']) > 1 ? 's' : '' ?></span>
        </div>
        <div class="prf-product-grid">
          <?php foreach ($g['produtos'] as $p) echo $renderProductCard($p); ?>
        </div>
      </div>
    <?php endforeach; ?>
  <?php else: ?>
    <div class="prf-empty">
      <div class="prf-empty-icon">💖</div>
      <h4>Sem produtos favoritados</h4>
      <p><?= $isOwn ? 'Clica no coração nos anúncios que gostares para guardares aqui.' : 'Este utilizador ainda não favoritou nenhum produto.' ?></p>
    </div>
  <?php endif; ?>
</div><!-- /panel interessou -->

<?php
  // ── Pode avaliar este vendedor? (só se comprou)
  $podeAvaliar = false;
  $jaAvaliou   = false;
  if (!$isOwn && is_logged_in() && $db) {
      try {
          $me = current_user_id();
          // Procurar proposta paga
          $q = $db->prepare(
              "SELECT COUNT(*) c FROM propostas
                WHERE id_comprador=? AND id_vendedor=? AND estado='pago'"
          );
          $q->bind_param('ii', $me, $viewId);
          $q->execute();
          if ((int)($q->get_result()->fetch_assoc()['c'] ?? 0) > 0) $podeAvaliar = true;
          $q->close();

          // ou encomenda concluída
          if (!$podeAvaliar && $db->query("SHOW TABLES LIKE 'encomendas'")->num_rows > 0) {
              try {
                  $q2 = $db->prepare(
                      "SELECT COUNT(*) c FROM encomenda_itens ei
                         JOIN encomendas e ON e.id_encomenda = ei.id_encomenda
                         JOIN produtos p ON p.id_produto = ei.id_produto
                        WHERE e.id_comprador=? AND p.id_vendedor=? AND e.estado='concluida'"
                  );
                  $q2->bind_param('ii', $me, $viewId);
                  $q2->execute();
                  if ((int)($q2->get_result()->fetch_assoc()['c'] ?? 0) > 0) $podeAvaliar = true;
              } catch (Throwable) {}
          }

          if ($podeAvaliar) {
              $jaq = $db->prepare('SELECT 1 FROM avaliacoes WHERE id_comprador=? AND id_vendedor=? LIMIT 1');
              $jaq->bind_param('ii', $me, $viewId);
              $jaq->execute();
              $jaAvaliou = (bool)$jaq->get_result()->fetch_assoc();
          }
      } catch (Throwable) {}
  }
?>
<!-- ── PANEL: Avaliações ────────────────────────────────── -->
<div class="prf-tab-panel" data-panel="avaliacoes">

  <?php if (!$isOwn && is_logged_in()): ?>
    <?php if ($podeAvaliar): ?>
      <div class="prf-avaliar-card">
        <h4><?= $jaAvaliou ? 'Atualizar a tua avaliação' : 'Avaliar este vendedor' ?></h4>
        <p class="prf-avaliar-sub">
          <?= $jaAvaliou
              ? 'Já avaliaste este vendedor. Podes atualizar a tua opinião.'
              : 'Compraste a este vendedor — partilha a tua experiência.' ?>
        </p>
        <form id="frmAvaliar" data-vendedor="<?= (int)$viewId ?>">
          <div class="prf-stars-pick" id="prfStarsPick">
            <?php for ($i = 1; $i <= 5; $i++): ?>
              <button type="button" class="prf-star-btn" data-val="<?= $i ?>" aria-label="<?= $i ?> estrelas">★</button>
            <?php endfor; ?>
            <input type="hidden" name="nota" id="prfNota" value="5">
          </div>
          <textarea name="comentario" rows="3" maxlength="500" placeholder="Comentário (opcional, máx. 500 chars)…"></textarea>
          <div style="display:flex;justify-content:flex-end;margin-top:10px">
            <button type="submit" class="btn-p">Enviar avaliação</button>
          </div>
          <p id="prfAvaliarMsg" class="prf-avaliar-msg" style="display:none"></p>
        </form>
      </div>
    <?php else: ?>
      <div class="prf-avaliar-locked">
        🔒 Só podes avaliar este vendedor depois de comprares algo a ele.
      </div>
    <?php endif; ?>
  <?php endif; ?>

  <style>
    .prf-avaliar-card {
      background: var(--card); border: 1px solid var(--border);
      border-radius: 16px; padding: 20px 22px; margin-bottom: 20px;
    }
    .prf-avaliar-card h4 { margin: 0 0 4px; }
    .prf-avaliar-sub { margin: 0 0 14px; color: var(--muted); font-size: 13px; }
    .prf-stars-pick { display:flex; gap:6px; margin-bottom:10px; }
    .prf-star-btn {
      background:none; border:none; font-size:28px; color:var(--border);
      cursor:pointer; padding:0; line-height:1; transition:color .12s, transform .12s;
    }
    .prf-star-btn:hover { transform: scale(1.15); }
    .prf-star-btn.is-on { color: #f5b800; }
    .prf-avaliar-card textarea {
      width:100%; padding:10px 12px; border:1px solid var(--border);
      border-radius:10px; background:var(--bg-1); color:var(--fg);
      font-family:inherit; font-size:14px; resize:vertical;
    }
    .prf-avaliar-msg { padding:8px 12px; border-radius:10px; font-size:13px; margin-top:8px; }
    .prf-avaliar-msg.ok  { background:rgba(34,181,115,.12); color:#047857; }
    .prf-avaliar-msg.err { background:rgba(224,80,80,.10); color:#b91c1c; }
    .prf-avaliar-locked {
      padding: 16px 20px; border: 1px dashed var(--border);
      border-radius: 14px; color: var(--muted); font-size: 14px;
      text-align: center; margin-bottom: 20px;
    }
  </style>

  <!-- ── REVIEWS SUMMARY ───────────────────────────────── -->
  <?php if ($reviews): ?>
    <div class="prf-reviews-hero">
      <div class="prf-reviews-score-big">
        <div class="num"><?= number_format($stats['trust_score'],1) ?></div>
        <div style="font-size:1.3rem;margin-top:4px"><?= trust_stars_html($stats['trust_score']) ?></div>
        <div class="lbl"><?= (int)$stats['total_reviews'] ?> avaliações</div>
      </div>
      <div class="prf-reviews-dist">
        <?php for ($s = 5; $s >= 1; $s--):
          $pct = $totalRevs > 0 ? round($revDist[$s] / $totalRevs * 100) : 0; ?>
          <div class="prf-rev-dist-row">
            <span class="prf-rev-dist-lbl"><?= $s ?></span>
            <div class="prf-rev-dist-bar">
              <div class="prf-rev-dist-fill" style="width:<?= $pct ?>%"></div>
            </div>
            <span class="prf-rev-dist-cnt"><?= $revDist[$s] ?></span>
          </div>
        <?php endfor; ?>
      </div>
    </div>
    <?php foreach ($reviews as $rev): ?>
      <div class="prf-review-card">
        <div class="prf-review-hd">
          <div class="prf-rev-ava">
            <?php if (!empty($rev['avaliador_foto'])): ?>
              <img src="<?= esc($rev['avaliador_foto']) ?>" alt="">
            <?php else: ?>
              <?= esc(strtoupper(mb_substr($rev['avaliador'],0,1))) ?>
            <?php endif; ?>
          </div>
          <div class="prf-rev-meta">
            <strong><?= esc($rev['avaliador']) ?></strong>
            <div style="display:flex;align-items:center;gap:6px;margin-top:3px">
              <span style="color:var(--amber);font-size:.9rem"><?= str_repeat('★',(int)($rev['nota']??0)) ?><?= str_repeat('☆',5-(int)($rev['nota']??0)) ?></span>
              <span style="font-size:.76rem;color:var(--text3)"><?= number_format((float)($rev['nota']??0),1) ?></span>
            </div>
          </div>
          <span class="prf-rev-date"><?= format_relative_time($rev['criado_em']) ?></span>
        </div>
        <?php if (!empty($rev['comentario'])): ?>
          <p class="prf-rev-text"><?= nl2br(esc($rev['comentario'])) ?></p>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  <?php else: ?>
    <div class="prf-empty">
      <div class="prf-empty-icon">⭐</div>
      <h4>Sem avaliações ainda</h4>
      <p>As avaliações aparecem após cada venda concluída.</p>
    </div>
  <?php endif; ?>

</div><!-- /panel avaliacoes -->

<!-- ── PANEL: Sobre ─────────────────────────────────────── -->
<div class="prf-tab-panel" data-panel="sobre">
  <!-- ── SOBRE ──────────────────────────────────────────── -->
  <div class="prf-sobre-layout">
    <div>
      <div class="prf-sobre-card">
        <h4>Sobre</h4>
        <?php if (!empty($profileUser['bio'])): ?>
          <p class="prf-sobre-bio"><?= nl2br(esc($profileUser['bio'])) ?></p>
        <?php else: ?>
          <p class="prf-sobre-no-bio">
            <?= $isOwn ? 'Ainda não adicionaste uma bio. <a href="?id='.$viewId.'&tab=definicoes" style="color:var(--teal)">Editar perfil →</a>' : 'Sem bio.' ?>
          </p>
        <?php endif; ?>
      </div>

      <?php if ($userInterests): ?>
        <div class="prf-sobre-card">
          <h4>Interesses</h4>
          <div class="prf-interest-chips">
            <?php foreach ($userInterests as $key):
              if (!isset($interestsMeta[$key])) continue;
              [$label, $icon, $color, $bg] = $interestsMeta[$key]; ?>
              <span class="prf-interest-chip" style="color:<?= esc($color) ?>;background:<?= esc($bg) ?>;border-color:<?= esc($color) ?>30">
                <?= esc($icon) ?> <?= esc($label) ?>
              </span>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>
    </div>

    <div>
      <div class="prf-sobre-card">
        <h4>Informação</h4>
        <div class="prf-info-list">
          <div class="prf-info-item">
            <div class="prf-info-icon">📅</div>
            <div class="prf-info-text">
              <small>Membro desde</small>
              <span><?= esc($memberSince) ?></span>
            </div>
          </div>
          <?php if ($profileLocation !== ''): ?>
            <div class="prf-info-item">
              <div class="prf-info-icon">📍</div>
              <div class="prf-info-text">
                <small>Localizacao</small>
                <span><?= esc($profileLocation) ?></span>
              </div>
            </div>
          <?php endif; ?>
          <div class="prf-info-item">
            <div class="prf-info-icon">📦</div>
            <div class="prf-info-text">
              <small>Produtos ativos</small>
              <span><?= $activeCount ?></span>
            </div>
          </div>
          <div class="prf-info-item">
            <div class="prf-info-icon">🏆</div>
            <div class="prf-info-text">
              <small>Nível</small>
              <span style="color:<?= esc($level['cor']) ?>;font-weight:700">Nv.<?= $level['nivel'] ?> <?= esc($level['nome']) ?></span>
            </div>
          </div>
          <div class="prf-info-item">
            <div class="prf-info-icon">⭐</div>
            <div class="prf-info-text">
              <small>Confiança</small>
              <span><?= number_format($stats['trust_score'],1) ?>/5 (<?= (int)$stats['total_reviews'] ?> avaliações)</span>
            </div>
          </div>
          <?php if (!empty($profileUser['genero'])): ?>
            <div class="prf-info-item">
              <div class="prf-info-icon">👤</div>
              <div class="prf-info-text">
                <small>Género</small>
                <span><?= esc(ucfirst($profileUser['genero'])) ?></span>
              </div>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div><!-- /prf-sobre-layout -->

</div><!-- /panel sobre -->

<?php if ($isOwn): ?>
<!-- ── PANEL: Definições ─────────────────────────────────── -->
<div class="prf-tab-panel" data-panel="definicoes">
  <!-- ── DEFINIÇÕES ─────────────────────────────────────── -->
  <div class="prf-settings-layout">
    <nav class="prf-settings-sidenav">
      <a href="?id=<?= $viewId ?>&tab=definicoes" class="active">👤 Perfil</a>
      <a href="?id=<?= $viewId ?>&tab=preferencias">🎛 Preferências</a>
    </nav>
    <div>
      <?php if ($completionPct < 100): ?>
        <div class="prf-complete-card" style="margin-bottom:18px">
          <div class="prf-complete-pct"><?= $completionPct ?>%</div>
          <div class="prf-complete-body">
            <h4>Perfil <?= $completionPct ?>% completo</h4>
            <div class="prf-complete-bar-track"><div class="prf-complete-bar-fill" style="width:<?= $completionPct ?>%"></div></div>
          </div>
        </div>
      <?php endif; ?>
      <form method="post" action="?id=<?= $viewId ?>&tab=definicoes" enctype="multipart/form-data">
        <input type="hidden" name="action" value="perfil">
        <div class="prf-settings-card">
          <div class="prf-settings-card-hd">
            <h3>Informação do perfil</h3>
            <p>O que os outros utilizadores veem no teu perfil</p>
          </div>
          <div class="prf-settings-body">
            <div class="prf-field-grid">
              <div class="ff">
                <label>Nome completo</label>
                <input type="text" name="nome" value="<?= esc($profileUser['nome']) ?>" required placeholder="O teu nome">
              </div>
              <div class="ff">
                <label>Username</label>
                <input type="text" name="username" value="<?= esc($profileUser['username'] ?? '') ?>" placeholder="loona_user" pattern="[a-zA-Z0-9_]{3,30}">
              </div>
            </div>
            <div class="ff">
              <label>Bio — Sobre ti</label>
              <textarea name="bio" rows="4" placeholder="Conta algo sobre ti, o que vendes, os teus interesses…"><?= esc($profileUser['bio'] ?? '') ?></textarea>
            </div>
            <div class="prf-field-grid" style="margin-top:14px">
              <div class="ff">
                <label>Pais</label>
                <input type="text" name="pais" value="<?= esc($profileUser['pais'] ?? '') ?>" placeholder="Portugal" maxlength="80" autocomplete="country-name">
              </div>
              <div class="ff">
                <label>Cidade</label>
                <input type="text" name="cidade" value="<?= esc($profileUser['cidade'] ?? '') ?>" placeholder="Lisboa" maxlength="80" autocomplete="address-level2">
              </div>
            </div>
            <div class="prf-field-grid" style="margin-top:14px">
              <div class="ff">
                <label>Data de nascimento</label>
                <input type="date" name="data_nascimento" value="<?= esc($profileUser['data_nascimento'] ?? '') ?>" autocomplete="bday">
              </div>
              <div class="ff">
                <label>Responsavel legal</label>
                <input type="text" name="responsavel_nome" value="<?= esc($profileUser['responsavel_nome'] ?? '') ?>" placeholder="Obrigatorio para menores">
              </div>
              <div class="ff">
                <label>Email do responsavel</label>
                <input type="email" name="responsavel_email" value="<?= esc($profileUser['responsavel_email'] ?? '') ?>" placeholder="responsavel@email.com">
              </div>
              <div class="ff">
                <label>Contacto do responsavel</label>
                <input type="text" name="responsavel_contacto" value="<?= esc($profileUser['responsavel_contacto'] ?? '') ?>" placeholder="+351 900 000 000" maxlength="30">
              </div>
            </div>
            <?php if (!empty($profileUser['menor']) && empty($profileUser['responsavel_aprovado'])): ?>
              <div class="alert-box alert-e" style="margin-top:14px">Conta menor: as compras, propostas, pagamentos, publicacoes e amizades ficam bloqueadas ate o responsavel ser aprovado.</div>
            <?php endif; ?>
            <div class="ff" style="margin-top:14px">
              <label>Foto de perfil</label>
              <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap">
                <?php if (!empty($profileUser['foto_perfil'])): ?>
                  <img id="foto-preview" src="<?= esc($profileUser['foto_perfil']) ?>" alt=""
                       style="width:64px;height:64px;border-radius:50%;object-fit:cover;border:2px solid var(--border)">
                <?php else: ?>
                  <div id="foto-preview" style="width:64px;height:64px;border-radius:50%;background:var(--bg2);border:2px solid var(--border);display:flex;align-items:center;justify-content:center;font-size:1.5rem;color:var(--text3)">
                    <?= esc(strtoupper(mb_substr($profileUser['nome'],0,1))) ?>
                  </div>
                <?php endif; ?>
                <div>
                  <label class="btn-g" style="cursor:pointer;padding:9px 18px;font-size:.84rem;display:inline-block">
                    Escolher imagem
                    <input type="file" name="foto_file" id="foto-input" accept="image/*"
                           style="display:none" onchange="previewFoto(this)">
                  </label>
                  <p style="margin:5px 0 0;font-size:.76rem;color:var(--text3)">JPEG, PNG, WebP — máx. 5MB</p>
                </div>
              </div>
            </div>
          </div>
        </div>
        <button type="submit" class="btn-p" style="padding:12px 28px">Guardar perfil</button>
      </form>

      <!-- Zona de perigo -->
      <div class="prf-settings-card" style="margin-top:28px;border-color:#e0505030">
        <div class="prf-settings-card-hd" style="border-bottom-color:#e0505018">
          <h3 style="color:#c0392b">Zona de perigo</h3>
          <p>Ações irreversíveis ou sensíveis à sessão</p>
        </div>
        <div class="prf-settings-body" style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">
          <div>
            <strong style="font-size:.92rem;color:var(--navy)">Terminar sessão</strong>
            <p style="margin:3px 0 0;font-size:.82rem;color:var(--text3)">Sais da tua conta em todos os dispositivos.</p>
          </div>
          <a href="/PAP/logout.php"
             style="display:inline-flex;align-items:center;gap:8px;padding:11px 26px;
                    border-radius:10px;border:1.5px solid #e0505070;
                    background:rgba(224,80,80,.10);color:#c0392b;
                    font-weight:700;font-size:.92rem;text-decoration:none;
                    backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);
                    transition:background .18s,border-color .18s"
             onmouseover="this.style.background='rgba(224,80,80,.22)';this.style.borderColor='#e05050'"
             onmouseout="this.style.background='rgba(224,80,80,.10)';this.style.borderColor='#e0505070'">
            <svg viewBox="0 0 16 16" fill="none" style="width:15px;height:15px">
              <path d="M6 2H3a1 1 0 00-1 1v10a1 1 0 001 1h3M11 11l3-3-3-3M14 8H6" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            Terminar Sessão
          </a>
        </div>
      </div>
    </div>
  </div>

</div><!-- /panel definicoes -->

<!-- ── PANEL: Preferências ──────────────────────────────── -->
<div class="prf-tab-panel" data-panel="preferencias">
  <!-- ── PREFERÊNCIAS ───────────────────────────────────── -->
  <div class="prf-settings-layout">
    <nav class="prf-settings-sidenav">
      <a href="?id=<?= $viewId ?>&tab=definicoes">👤 Perfil</a>
      <a href="?id=<?= $viewId ?>&tab=preferencias" class="active">🎛 Preferências</a>
    </nav>
    <div>
      <form method="post" action="?id=<?= $viewId ?>&tab=preferencias">
        <input type="hidden" name="action" value="preferencias">

        <div class="prf-settings-card">
          <div class="prf-settings-card-hd">
            <h3>Língua e Moeda</h3>
          </div>
          <div class="prf-settings-body">
            <div class="prf-field-grid">
              <div class="ff">
                <label>Língua</label>
                <select name="lingua">
                  <?php foreach (['pt'=>'🇵🇹 Português','en'=>'🇬🇧 English','es'=>'🇪🇸 Español','fr'=>'🇫🇷 Français'] as $v=>$l): ?>
                    <option value="<?= esc($v) ?>" <?= ($profileUser['lingua']??'pt')===$v?'selected':'' ?>><?= esc($l) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="ff">
                <label>Moeda</label>
                <select name="moeda_preferida">
                  <?php foreach (['EUR'=>'€ Euro','USD'=>'$ Dólar','GBP'=>'£ Libra','BRL'=>'R$ Real'] as $v=>$l): ?>
                    <option value="<?= esc($v) ?>" <?= ($profileUser['moeda_preferida']??'EUR')===$v?'selected':'' ?>><?= esc($l) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
          </div>
        </div>

        <div class="prf-settings-card">
          <div class="prf-settings-card-hd">
            <h3>Medidas e Estilo</h3>
          </div>
          <div class="prf-settings-body">
            <div class="prf-field-grid">
              <div class="ff">
                <label>Género</label>
                <select name="genero">
                  <option value="">Prefiro não dizer</option>
                  <?php foreach (['masculino'=>'Masculino','feminino'=>'Feminino','outro'=>'Outro'] as $v=>$l): ?>
                    <option value="<?= esc($v) ?>" <?= ($profileUser['genero']??'')===$v?'selected':'' ?>><?= esc($l) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="ff">
                <label>Estilo de roupa</label>
                <select name="estilo_roupa">
                  <option value="">Sem preferência</option>
                  <?php foreach (['Casual','Desportivo','Formal','Streetwear','Vintage','Elegante','Minimalista','Bohemio'] as $e): ?>
                    <option value="<?= esc($e) ?>" <?= ($profileUser['estilo_roupa']??'')===$e?'selected':'' ?>><?= esc($e) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="ff">
                <label>Tamanho de calças</label>
                <select name="tamanho_calcas">
                  <option value="">—</option>
                  <?php foreach (['XS','S','M','L','XL','XXL','34','36','38','40','42','44','46','48'] as $t): ?>
                    <option value="<?= esc($t) ?>" <?= ($profileUser['tamanho_calcas']??'')===$t?'selected':'' ?>><?= esc($t) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="ff">
                <label>Tamanho de camisola</label>
                <select name="tamanho_camisola">
                  <option value="">—</option>
                  <?php foreach (['XS','S','M','L','XL','XXL','3XL'] as $t): ?>
                    <option value="<?= esc($t) ?>" <?= ($profileUser['tamanho_camisola']??'')===$t?'selected':'' ?>><?= esc($t) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="ff">
                <label>Número de sapato</label>
                <select name="tamanho_sapatos">
                  <option value="">—</option>
                  <?php for ($s=34;$s<=48;$s++): ?>
                    <option value="<?= $s ?>" <?= ((int)($profileUser['tamanho_sapatos']??0))===$s?'selected':'' ?>><?= $s ?></option>
                  <?php endfor; ?>
                </select>
              </div>
            </div>
          </div>
        </div>

        <div class="prf-settings-card">
          <div class="prf-settings-card-hd">
            <h3>Interesses</h3>
            <p>Usados para sugerir produtos que te podem interessar</p>
          </div>
          <div class="prf-settings-body">
            <div class="prf-interest-grid">
              <?php foreach ($interestsMeta as $key => [$label, $icon, $color, $bg]): ?>
                <div class="prf-interest-check">
                  <input type="checkbox" id="int_<?= esc($key) ?>" name="interesses[]" value="<?= esc($key) ?>"
                         <?= in_array($key, $userInterests, true) ? 'checked' : '' ?>>
                  <label for="int_<?= esc($key) ?>"><?= esc($icon) ?> <?= esc($label) ?></label>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>

        <button type="submit" class="btn-p" style="padding:12px 28px">Guardar preferências</button>
      </form>
    </div>
  </div>
</div><!-- /panel preferencias -->
<?php endif; // isOwn ?>

</div><!-- /prf-content -->

<!-- ══ SUGESTÕES ══════════════════════════════════════════════ -->
<?php if ($suggestions): ?>
<div class="prf-suggestions">
  <div class="prf-suggestions-inner">
    <h3 class="prf-suggestions-title">Pode interessar-te</h3>
    <div class="prf-suggestions-grid">
      <?php foreach ($suggestions as $p):
        $cond = condition_info($p['condicao'] ?? ''); ?>
        <article class="prf-product-card">
          <a href="/PAP/produto.php?id=<?= (int)$p['id_produto'] ?>" class="prf-product-link">
            <?php if (!empty($p['url_imagem'])): ?>
              <img src="<?= esc($p['url_imagem']) ?>" alt="<?= esc($p['titulo']) ?>" loading="lazy">
            <?php else: ?>
              <div class="prf-product-noimg">
                <svg viewBox="0 0 48 48" fill="none"><rect x="8" y="12" width="32" height="26" rx="4" stroke="currentColor" stroke-width="1.5"/></svg>
              </div>
            <?php endif; ?>
            <span class="pc-badge cond-badge <?= esc($cond['class']) ?>" style="position:absolute;top:10px;left:10px"><?= esc($cond['label']) ?></span>
          </a>
          <div class="prf-product-body">
            <a href="/PAP/produto.php?id=<?= (int)$p['id_produto'] ?>" class="prf-product-title"><?= esc($p['titulo']) ?></a>
            <div class="prf-product-price"><?= format_price($p['preco'], $p['moeda'] ?? 'EUR') ?></div>
            <div class="prf-product-foot">
              <a href="/PAP/perfil.php?id=<?= (int)$p['id_vendedor'] ?>" style="font-size:.72rem;color:var(--teal);text-decoration:none;font-weight:600">
                @<?= esc($p['vendedor_nome'] ?? '') ?>
              </a>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
// Formulário de avaliação ao vendedor
(function () {
  var form = document.getElementById('frmAvaliar');
  if (!form) return;
  var notaInput = document.getElementById('prfNota');
  var stars = document.querySelectorAll('.prf-star-btn');

  function paint(val) {
    stars.forEach(function (s) {
      s.classList.toggle('is-on', parseInt(s.dataset.val, 10) <= val);
    });
  }
  paint(parseInt(notaInput.value, 10) || 5);

  stars.forEach(function (s) {
    s.addEventListener('click', function () {
      var v = parseInt(s.dataset.val, 10);
      notaInput.value = String(v);
      paint(v);
    });
  });

  form.addEventListener('submit', async function (ev) {
    ev.preventDefault();
    var msg = document.getElementById('prfAvaliarMsg');
    msg.style.display = 'none';
    msg.className = 'prf-avaliar-msg';
    var fd = new FormData(form);
    fd.append('vendedor', form.dataset.vendedor);
    try {
      var r = await fetch('/PAP/api/avaliar.php', { method: 'POST', body: fd, credentials: 'same-origin' });
      var d = await r.json();
      if (d.ok) {
        msg.textContent = '✓ Avaliação ' + (d.atualizada ? 'atualizada' : 'enviada') + ' com sucesso. A página vai recarregar…';
        msg.classList.add('ok');
        msg.style.display = 'block';
        setTimeout(function(){ location.reload(); }, 1200);
      } else {
        msg.textContent = d.err || 'Não foi possível enviar.';
        msg.classList.add('err');
        msg.style.display = 'block';
      }
    } catch (e) {
      msg.textContent = 'Erro de ligação. Tenta novamente.';
      msg.classList.add('err');
      msg.style.display = 'block';
    }
  });
})();

// Toggle seguir/deixar de seguir
(function () {
  var btn = document.getElementById('prfFollowBtn');
  if (!btn) return;
  btn.addEventListener('click', async function () {
    var fd = new FormData();
    fd.append('utilizador', btn.dataset.utilizador);
    try {
      var r = await fetch('/PAP/api/seguir_toggle.php', { method:'POST', body:fd, credentials:'same-origin' });
      var d = await r.json();
      if (!d.ok) { if (r.status === 401) location.href = '/PAP/login.php'; return; }
      btn.classList.toggle('is-following', d.seguindo);
      btn.textContent = d.seguindo ? '✓ A seguir' : '+ Seguir';
      var cnt = document.getElementById('prfFollowersCount');
      if (cnt) cnt.textContent = d.total_seguidores;
    } catch (e) { /* ignore */ }
  });
})();

async function friendAction(tipo, userId) {
  const fd = new FormData();
  if (tipo === 'enviar') {
    fd.append('acao', 'enviar');
    fd.append('destinatario', userId);
  } else if (tipo === 'cancelar_envio') {
    fd.append('acao', 'recusar');
    /* find id_amizade via redirect to amigos page */
    location.href = '/PAP/amigos.php';
    return;
  } else if (tipo === 'aceitar_recebido') {
    location.href = '/PAP/amigos.php';
    return;
  }
  const r = await fetch('/PAP/api/amigos.php', { method: 'POST', body: fd });
  const d = await r.json();
  if (d.ok) location.reload(); else alert(d.err || 'Erro');
}

function previewFoto(input) {
  if (!input.files || !input.files[0]) return;
  const reader = new FileReader();
  reader.onload = e => {
    const el = document.getElementById('foto-preview');
    if (el.tagName === 'IMG') {
      el.src = e.target.result;
    } else {
      const img = document.createElement('img');
      img.id = 'foto-preview';
      img.style.cssText = 'width:64px;height:64px;border-radius:50%;object-fit:cover;border:2px solid var(--border)';
      img.src = e.target.result;
      el.replaceWith(img);
    }
  };
  reader.readAsDataURL(input.files[0]);
}

function uploadCapa(input) {
  if (!input.files || !input.files[0]) return;
  var cover   = document.querySelector('.prf-cover');
  var btnText = cover.querySelector('.prf-cover-btn-text');
  var reader  = new FileReader();
  reader.onload = function(e) {
    cover.style.backgroundImage = 'url(' + e.target.result + ')';
    cover.setAttribute('data-has-cover', '1');
    if (btnText) btnText.textContent = 'Alterar capa';
  };
  reader.readAsDataURL(input.files[0]);
  var fd = new FormData();
  fd.append('action', 'upload_capa');
  fd.append('capa_file', input.files[0]);
  fetch(window.location.href, { method: 'POST', body: fd });
}

(function () {
  var content = document.querySelector('.prf-content');
  var initialTab = content ? (content.dataset.activeTab || 'anuncios') : 'anuncios';
  if (initialTab === 'produtos') initialTab = 'anuncios';

  function activateTab(name, pushState) {
    document.querySelectorAll('.prf-tab-panel').forEach(function (p) {
      p.classList.toggle('is-active', p.dataset.panel === name);
    });
    var sug = document.querySelector('.prf-suggestions');
    if (sug) sug.classList.toggle('is-active', name === 'anuncios' || name === 'vendas');
    document.querySelectorAll('.prf-tab[data-tab]').forEach(function (a) {
      a.classList.toggle('active', a.dataset.tab === name);
    });
    if (pushState !== false) {
      var url = new URL(window.location.href);
      url.searchParams.set('tab', name);
      history.pushState({ tab: name }, '', url.toString());
    }
  }

  document.querySelectorAll('.prf-tab[data-tab]').forEach(function (a) {
    a.addEventListener('click', function (e) {
      e.preventDefault();
      activateTab(this.dataset.tab);
    });
  });

  window.addEventListener('popstate', function (e) {
    activateTab(e.state && e.state.tab ? e.state.tab : 'anuncios', false);
  });

  activateTab(initialTab, false);
})();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
