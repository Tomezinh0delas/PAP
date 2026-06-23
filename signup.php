<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/app.php';

if (is_logged_in()) { header('Location: /PAP/index.php'); exit; }

$errors = [];
$nome = $username = $email = $pais = $cidade = $dataNascimento = '';
$responsavelNome = $responsavelEmail = $responsavelContacto = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $nome     = trim($_POST['nome']     ?? '');
    $username = trim($_POST['username'] ?? '');
    $email    = trim($_POST['email']    ?? '');
    $pais     = normalize_location_value($_POST['pais'] ?? '');
    $cidade   = normalize_location_value($_POST['cidade'] ?? '');
    $dataNascimento = trim($_POST['data_nascimento'] ?? '');
    $responsavelNome = trim($_POST['responsavel_nome'] ?? '');
    $responsavelEmail = trim($_POST['responsavel_email'] ?? '');
    $responsavelContacto = trim($_POST['responsavel_contacto'] ?? '');
    $password = $_POST['password']      ?? '';
    $confirm  = $_POST['confirm']       ?? '';
    $idade = user_age_from_birthdate($dataNascimento);
    $menor = $idade !== null && $idade < 18;

    if ($nome === '')     $errors[] = 'O nome é obrigatório.';
    if ($username === '') $errors[] = 'O username é obrigatório.';
    elseif (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username))
        $errors[] = 'Username: 3-30 caracteres — letras, números e _.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL))
        $errors[] = 'Email inválido.';
    if ($dataNascimento === '' || $idade === null)
        $errors[] = 'Data de nascimento invalida.';
    elseif ($idade < 13)
        $errors[] = 'Tens de ter pelo menos 13 anos para criar conta.';
    if ($menor) {
        if ($responsavelNome === '')
            $errors[] = 'Indica o nome do responsavel.';
        if ($responsavelEmail === '' && $responsavelContacto === '')
            $errors[] = 'Indica email ou contacto do responsavel.';
        if ($responsavelEmail !== '' && !filter_var($responsavelEmail, FILTER_VALIDATE_EMAIL))
            $errors[] = 'Email do responsavel invalido.';
    }
    if (strlen($password) < 8)
        $errors[] = 'A palavra-passe precisa de pelo menos 8 caracteres.';
    elseif ($password !== $confirm)
        $errors[] = 'As palavras-passe não coincidem.';

    if (empty($errors) && $db) {
        minority_ensure_schema($db);
        $st = $db->prepare('SELECT id_utilizador FROM utilizadores WHERE email=? OR username=? LIMIT 1');
        $st->bind_param('ss', $email, $username);
        $st->execute();
        if ($st->get_result()->fetch_assoc()) {
            $errors[] = 'Email ou username já em uso.';
        } else {
            $r       = $db->query('SELECT id_role FROM roles WHERE LOWER(nome) IN ("utilizador","user","cliente") ORDER BY id_role LIMIT 1');
            $roleRow = $r ? $r->fetch_assoc() : null;
            $roleId  = $roleRow ? (int)$roleRow['id_role'] : null;
            $hash    = password_hash($password, PASSWORD_DEFAULT);

            $cols = ['id_role', 'nome', 'username', 'email'];
            $vals = ['?', '?', '?', '?'];
            $types = 'isss';
            $params = [$roleId, $nome, $username, $email];

            if (db_column_exists($db, 'utilizadores', 'pais')) {
                $cols[] = 'pais'; $vals[] = '?'; $types .= 's'; $params[] = $pais;
            }
            if (db_column_exists($db, 'utilizadores', 'cidade')) {
                $cols[] = 'cidade'; $vals[] = '?'; $types .= 's'; $params[] = $cidade;
            }

            $cols[] = 'palavra_passe_hash';
            $vals[] = '?';
            $types .= 's';
            $params[] = $hash;

            if (db_column_exists($db, 'utilizadores', 'data_nascimento')) {
                $menorInt = $menor ? 1 : 0;
                $respAprovado = 0;
                $cols = array_merge($cols, ['data_nascimento', 'menor', 'responsavel_nome', 'responsavel_email', 'responsavel_contacto', 'responsavel_aprovado']);
                $vals = array_merge($vals, ['?', '?', '?', '?', '?', '?']);
                $types .= 'sisssi';
                $params[] = $dataNascimento;
                $params[] = $menorInt;
                $params[] = $menor ? $responsavelNome : null;
                $params[] = $menor && $responsavelEmail !== '' ? $responsavelEmail : null;
                $params[] = $menor && $responsavelContacto !== '' ? $responsavelContacto : null;
                $params[] = $respAprovado;
            }

            $cols[] = 'estado_conta';
            $vals[] = '"ativa"';

            $ins = $db->prepare(
                'INSERT INTO utilizadores (' . implode(', ', $cols) . ')
                 VALUES (' . implode(', ', $vals) . ')'
            );
            $ins->bind_param($types, ...$params);
            $ins->execute();

            $_SESSION['user_id']     = (int)$ins->insert_id;
            $_SESSION['user_name']   = $nome;
            $_SESSION['fresh_login'] = true;
            header('Location: /PAP/perfil.php?welcome=1');
            exit;
        }
    } elseif (empty($errors) && !$db) {
        $errors[] = 'Sem ligação à base de dados.';
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Criar conta | Loona</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;600;700;800&family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/PAP/assets/css/loona.css">
  <style>
    body { background: #f0f6fb; }
    .auth-page-wrap {
      min-height: 100vh;
      display: grid;
      place-items: center;
      padding: 40px 20px;
    }
    .auth-box {
      width: 100%;
      max-width: 500px;
      background: #fff;
      border-radius: 24px;
      border: 1px solid var(--line);
      box-shadow: var(--sh-l);
      padding: 40px 36px 36px;
      display: flex;
      flex-direction: column;
      align-items: center;
      text-align: center;
    }
    .auth-box-logo { width: 52px; height: 52px; object-fit: contain; margin-bottom: 18px; }
    .auth-box h1   { font-family: 'Sora', sans-serif; font-size: 1.55rem; font-weight: 800; color: var(--navy); margin-bottom: 5px; }
    .auth-box > p  { color: var(--text3); font-size: .9rem; margin-bottom: 24px; }
    .auth-fields   { width: 100%; display: flex; flex-direction: column; gap: 13px; margin-bottom: 20px; text-align: left; }
    .auth-row      { display: grid; grid-template-columns: 1fr 1fr; gap: 13px; }
    @media (max-width: 460px) { .auth-row { grid-template-columns: 1fr; } }
    .auth-fields .ff label { display: block; font-size: .8rem; font-weight: 600; color: var(--text2); margin-bottom: 4px; }
    .auth-fields .ff input {
      width: 100%; padding: 10px 14px; border: 1px solid var(--line); border-radius: 10px;
      font-family: 'DM Sans', sans-serif; font-size: .95rem; color: var(--text);
      background: var(--sky-foam); outline: none; transition: border-color .2s;
    }
    .auth-fields .ff input:focus { border-color: var(--teal); background: #fff; }
    .auth-submit {
      width: 100%; padding: 13px; border-radius: 999px; border: none; cursor: pointer;
      background: var(--navy); color: #fff;
      font-family: 'Sora', sans-serif; font-weight: 700; font-size: .97rem;
      transition: background .2s, transform .15s;
      margin-bottom: 10px;
    }
    .auth-submit:hover { background: var(--sky-dark); transform: translateY(-1px); }
    .auth-secondary {
      width: 100%; padding: 11px; border-radius: 999px;
      background: var(--sky-foam); color: var(--text2);
      border: 1px solid var(--line); font-family: 'DM Sans', sans-serif;
      font-weight: 600; font-size: .9rem; text-align: center; text-decoration: none;
      transition: background .2s;
      display: block;
    }
    .auth-secondary:hover { background: var(--sky-white); }
    .auth-foot { margin-top: 22px; font-size: .86rem; color: var(--text3); }
    .auth-foot a { color: var(--teal); font-weight: 600; text-decoration: none; }
    .auth-foot a:hover { color: var(--teal-d); }
    .auth-back-home {
      position: fixed; top: 20px; left: 24px;
      display: flex; align-items: center; gap: 7px;
      font-size: .86rem; font-weight: 600; color: var(--text2);
      text-decoration: none; padding: 8px 14px;
      background: rgba(255,255,255,.8); backdrop-filter: blur(8px);
      border: 1px solid var(--line); border-radius: 999px;
      transition: background .2s, color .2s;
    }
    .auth-back-home:hover { background: #fff; color: var(--navy); }
  </style>
</head>
<body>

<a href="/PAP/index.php" class="auth-back-home">
  <svg viewBox="0 0 16 16" fill="none" style="width:14px;height:14px"><path d="M10 4l-4 4 4 4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
  Início
</a>

<div class="auth-page-wrap">
  <div class="auth-box">
    <img src="/PAP/Loona.png" alt="Loona" class="auth-box-logo">
    <h1>Criar conta</h1>
    <p>Junta-te à comunidade Loona — é grátis.</p>

    <?php if (!empty($db_error)): ?>
      <div class="alert-box alert-e" style="width:100%;text-align:left"><?= esc($db_error) ?></div>
    <?php endif; ?>
    <?php if ($errors): ?>
      <div class="alert-box alert-e" style="width:100%;text-align:left"><?= esc(implode(' ', $errors)) ?></div>
    <?php endif; ?>

    <form method="post" action="/PAP/signup.php" style="width:100%" novalidate>
      <div class="auth-fields">
        <div class="auth-row">
          <div class="ff">
            <label for="s-nome">Nome</label>
            <input type="text" id="s-nome" name="nome"
                   value="<?= esc($nome) ?>" required
                   placeholder="Nome completo">
          </div>
          <div class="ff">
            <label for="s-user">Username</label>
            <input type="text" id="s-user" name="username"
                   value="<?= esc($username) ?>" required
                   placeholder="loona_fan"
                   pattern="[a-zA-Z0-9_]{3,30}">
          </div>
        </div>
        <div class="ff">
          <label for="s-email">Email</label>
          <input type="email" id="s-email" name="email"
                 value="<?= esc($email) ?>" required
                 autocomplete="email" placeholder="email@exemplo.com">
        </div>
        <div class="auth-row">
          <div class="ff">
            <label for="s-dn">Data de nascimento</label>
            <input type="date" id="s-dn" name="data_nascimento"
                   value="<?= esc($dataNascimento) ?>" required
                   autocomplete="bday">
          </div>
          <div class="ff">
            <label for="s-pais">Pais</label>
            <input type="text" id="s-pais" name="pais"
                   value="<?= esc($pais) ?>"
                   autocomplete="country-name" placeholder="Portugal" maxlength="80">
          </div>
        </div>
        <div class="auth-row">
          <div class="ff">
            <label for="s-cidade">Cidade</label>
            <input type="text" id="s-cidade" name="cidade"
                   value="<?= esc($cidade) ?>"
                   autocomplete="address-level2" placeholder="Lisboa" maxlength="80">
          </div>
          <div class="ff">
            <label for="s-resp-nome">Responsavel legal</label>
            <input type="text" id="s-resp-nome" name="responsavel_nome"
                   value="<?= esc($responsavelNome) ?>"
                   placeholder="Obrigatorio se fores menor">
          </div>
        </div>
        <div class="auth-row">
          <div class="ff">
            <label for="s-resp-email">Email do responsavel</label>
            <input type="email" id="s-resp-email" name="responsavel_email"
                   value="<?= esc($responsavelEmail) ?>"
                   placeholder="responsavel@email.com">
          </div>
          <div class="ff">
            <label for="s-resp-contacto">Contacto do responsavel</label>
            <input type="text" id="s-resp-contacto" name="responsavel_contacto"
                   value="<?= esc($responsavelContacto) ?>"
                   placeholder="+351 900 000 000" maxlength="30">
          </div>
        </div>
        <div class="auth-row">
          <div class="ff">
            <label for="s-pw">Palavra-passe</label>
            <input type="password" id="s-pw" name="password"
                   required placeholder="Mínimo 8 caracteres"
                   minlength="8" autocomplete="new-password">
          </div>
          <div class="ff">
            <label for="s-conf">Confirmar</label>
            <input type="password" id="s-conf" name="confirm"
                   required placeholder="Repetir"
                   autocomplete="new-password">
          </div>
        </div>
      </div>
      <button type="submit" class="auth-submit">Criar conta</button>
      <a href="/PAP/index.php" class="auth-secondary">Voltar ao início</a>
    </form>

    <p class="auth-foot">
      Já tens conta? <a href="/PAP/login.php">Entrar</a>
    </p>
  </div>
</div>

<script src="/PAP/assets/js/theme.js"></script>
</body>
</html>
