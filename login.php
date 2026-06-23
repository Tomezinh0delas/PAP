<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/app.php';

if (is_logged_in()) { header('Location: /PAP/index.php'); exit; }

$errors = []; $email = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $errors[] = 'Preenche o email e a palavra-passe.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'O email não é válido.';
    } elseif (!$db) {
        $errors[] = 'Sem ligação à base de dados.';
    } else {
        $stmt = $db->prepare(
            'SELECT id_utilizador, nome, palavra_passe_hash, estado_conta
             FROM utilizadores WHERE email = ? LIMIT 1'
        );
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $u = $stmt->get_result()->fetch_assoc();

        if (!$u || !password_verify($password, $u['palavra_passe_hash'] ?? '')) {
            $errors[] = 'Email ou palavra-passe incorretos.';
        } elseif (($u['estado_conta'] ?? 'ativa') !== 'ativa') {
            $errors[] = 'A tua conta não está ativa.';
        } else {
            $_SESSION['user_id']     = (int)$u['id_utilizador'];
            $_SESSION['user_name']   = $u['nome'];
            $_SESSION['fresh_login'] = true;
            header('Location: /PAP/index.php');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Entrar | Loona</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;600;700;800&family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/PAP/assets/css/loona.css">
  <style>
    body { background: var(--bg-1); }
    .auth-page-wrap {
      min-height: 100vh;
      display: grid;
      place-items: center;
      padding: 40px 20px;
    }
    .auth-box {
      width: 100%;
      max-width: 400px;
      background: var(--card);
      border-radius: 24px;
      border: 1px solid var(--border);
      box-shadow: var(--sh-l);
      padding: 40px 36px 36px;
      display: flex;
      flex-direction: column;
      align-items: center;
      text-align: center;
    }
    .auth-box-logo { width: 52px; height: 52px; object-fit: contain; margin-bottom: 18px; }
    .auth-box h1   { font-size: 1.55rem; font-weight: 800; color: var(--fg); margin-bottom: 5px; }
    .auth-box p    { color: var(--muted); font-size: .9rem; margin-bottom: 24px; }
    .auth-fields   { width: 100%; display: flex; flex-direction: column; gap: 13px; margin-bottom: 20px; text-align: left; }
    .auth-fields .ff label { display: block; font-size: .8rem; font-weight: 600; color: var(--fg); margin-bottom: 4px; opacity: .7; }
    .auth-fields .ff input {
      width: 100%; padding: 10px 14px; border: 1px solid var(--border); border-radius: 10px;
      font-family: 'DM Sans', sans-serif; font-size: .95rem; color: var(--fg);
      background: var(--bg-2); outline: none; transition: border-color .2s, background .2s;
      box-sizing: border-box;
    }
    .auth-fields .ff input:focus { border-color: var(--accent); background: var(--card); }
    .auth-submit {
      width: 100%; padding: 13px; border-radius: 999px; border: none; cursor: pointer;
      background: var(--accent); color: #fff;
      font-weight: 700; font-size: .97rem;
      transition: opacity .2s, transform .15s;
      margin-bottom: 10px;
    }
    .auth-submit:hover { opacity: .88; transform: translateY(-1px); }
    .auth-secondary {
      width: 100%; padding: 11px; border-radius: 999px;
      background: var(--bg-2); color: var(--fg);
      border: 1px solid var(--border); font-family: 'DM Sans', sans-serif;
      font-weight: 600; font-size: .9rem; text-align: center; text-decoration: none;
      transition: background .2s;
      display: block;
    }
    .auth-secondary:hover { background: var(--bg-1); }
    .auth-foot { margin-top: 22px; font-size: .86rem; color: var(--muted); }
    .auth-foot a { color: var(--accent); font-weight: 600; text-decoration: none; }
    .auth-foot a:hover { opacity: .8; }
    .auth-back-home {
      position: fixed; top: 20px; left: 24px;
      display: flex; align-items: center; gap: 7px;
      font-size: .86rem; font-weight: 600; color: var(--fg);
      text-decoration: none; padding: 8px 14px;
      background: var(--card); backdrop-filter: blur(8px);
      border: 1px solid var(--border); border-radius: 999px;
      transition: background .2s, color .2s;
      opacity: .85;
    }
    .auth-back-home:hover { opacity: 1; }
  </style>
</head>
<body>

<a href="/PAP/index.php" class="auth-back-home">
  <svg viewBox="0 0 16 16" fill="none" style="width:14px;height:14px"><path d="M10 4l-4 4 4 4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
  Início
</a>

<div class="auth-page-wrap">
  <div class="auth-box">
    <img src="/PAP/outro.png" alt="Loona" class="auth-box-logo">
    <h1>Bem-vindo de volta.</h1>
    <p>Entra na tua conta Loona</p>

    <?php if (!empty($db_error)): ?>
      <div class="alert-box alert-e" style="width:100%;text-align:left"><?= esc($db_error) ?></div>
    <?php endif; ?>
    <?php if ($errors): ?>
      <div class="alert-box alert-e" style="width:100%;text-align:left"><?= esc(implode(' ', $errors)) ?></div>
    <?php endif; ?>

    <form method="post" action="/PAP/login.php" style="width:100%" novalidate>
      <div class="auth-fields">
        <div class="ff">
          <label for="l-email">Email</label>
          <input type="email" id="l-email" name="email"
                 value="<?= esc($email) ?>" required
                 autocomplete="email" placeholder="email@exemplo.com">
        </div>
        <div class="ff">
          <label for="l-pw">Palavra-passe</label>
          <input type="password" id="l-pw" name="password"
                 required autocomplete="current-password"
                 placeholder="A tua palavra-passe">
        </div>
      </div>
      <button type="submit" class="auth-submit">Entrar</button>
      <a href="/PAP/index.php" class="auth-secondary">Voltar ao início</a>
    </form>

    <p class="auth-foot">
      Ainda não tens conta? <a href="/PAP/signup.php">Criar conta</a>
    </p>
  </div>
</div>

<script src="/PAP/assets/js/theme.js"></script>
</body>
</html>
