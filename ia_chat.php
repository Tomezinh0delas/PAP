<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/app.php';
require_once __DIR__ . '/includes/loona_ai.php';
require_once __DIR__ . '/includes/loona_ai_runtime.php';
require_login();

$user = current_user($db);
loona_ai_bootstrap_learning($db);
loona_ai_bootstrap_chats($db);
$remoteReady = loona_ai_remote_ready();
$aiRuntimeConfig = loona_ai_runtime_config();
$aiModeLabel = $remoteReady ? 'IA real ativa' : 'Modo local';
$aiModeNote = $remoteReady
    ? 'A Loona esta a usar o modelo ' . ($aiRuntimeConfig['model'] ?? 'gpt-5.5') . ' com fallback local se houver falha.'
    : 'A Loona ainda nao tem chave OpenAI configurada. Sem isso, o chat fica limitado ao motor local.';

$userId = (int) ($user['id_utilizador'] ?? 0);

if ($userId <= 0) {
    header('Location: /PAP/login.php');
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (($_POST['acao'] ?? '') === 'novo_chat') {
        $chatId = loona_ai_chat_create($db, $userId);
        header('Location: /PAP/ia_chat.php?chat=' . max(0, $chatId));
        exit;
    }

    $activeChatId = (int) ($_POST['chat'] ?? 0);
    if ($activeChatId <= 0 || !loona_ai_chat_get($db, $activeChatId, $userId)) {
        $activeChatId = loona_ai_chat_create($db, $userId);
    }

    $msg = trim((string) ($_POST['mensagem'] ?? ''));
    if ($msg !== '') {
        if (mb_strlen($msg) > 500) {
            $msg = mb_substr($msg, 0, 500);
        }

        $mod = loona_moderation_check($msg);
        if (!$mod['ok']) {
            $_SESSION['ia_chat_error'] = loona_moderation_error_message($mod);
            header('Location: /PAP/ia_chat.php?chat=' . max(0, $activeChatId));
            exit;
        }

        loona_ai_chat_add_message($db, $activeChatId, 'user', $msg, [
            'provider' => 'user',
            'model' => '',
            'metadata' => ['source' => 'manual'],
        ]);

        $adminKnowledgeAnswer = loona_ai_handle_knowledge_command(
            $db,
            $msg,
            is_admin($db),
            $userId
        );

        if ($adminKnowledgeAnswer !== null) {
            $reply = [
                'text' => $adminKnowledgeAnswer,
                'provider' => 'local',
                'model' => 'knowledge-admin',
                'intent' => 'knowledge_admin',
                'confidence' => 100,
                'matched_by' => 'admin',
                'metadata' => ['source' => 'admin'],
            ];
        } else {
            $chat = loona_ai_chat_get($db, $activeChatId, $userId) ?: [];
            $history = loona_ai_chat_messages($db, $activeChatId, 120);
            $reply = loona_ai_generate_reply($db, $chat, $history, $user);
        }

        loona_ai_chat_add_message($db, $activeChatId, 'assistant', (string) ($reply['text'] ?? ''), [
            'provider' => (string) ($reply['provider'] ?? 'local'),
            'model' => (string) ($reply['model'] ?? ''),
            'intent' => (string) ($reply['intent'] ?? ''),
            'confidence' => (int) ($reply['confidence'] ?? 0),
            'matched_by' => (string) ($reply['matched_by'] ?? 'local'),
            'metadata' => $reply['metadata'] ?? [],
        ]);

        loona_ai_refresh_chat_title($db, $activeChatId, $userId, $user);
    }

    header('Location: /PAP/ia_chat.php?chat=' . max(0, $activeChatId));
    exit;
}

$requestedChatId = (int) ($_GET['chat'] ?? 0);
$activeChat = $requestedChatId > 0 ? loona_ai_chat_get($db, $requestedChatId, $userId) : null;
if (!$activeChat) {
    $activeChat = loona_ai_chat_latest($db, $userId);
}
if (!$activeChat) {
    $chatId = loona_ai_chat_create($db, $userId);
    $activeChat = $chatId > 0 ? loona_ai_chat_get($db, $chatId, $userId) : null;
}

$activeChatId = (int) ($activeChat['id_chat'] ?? 0);
$chatList = loona_ai_chat_list($db, $userId, 80);
$chatGroups = loona_ai_group_chats($chatList);
$historico = $activeChatId > 0 ? loona_ai_chat_messages($db, $activeChatId, 120) : [];
$iaChatError = (string) ($_SESSION['ia_chat_error'] ?? '');
unset($_SESSION['ia_chat_error']);

$suggestions = [
    'Nao consigo pagar com MB Way',
    'Quero vender uma peca',
    'Como falo com o vendedor?',
    'Onde vejo favoritos?',
    'Como mudar a foto do perfil?',
    'Onde acompanho a encomenda?',
];

$pageTitle = 'Assistente IA';
$bodyClass = 'pg-ia pg-ia-sidebar';
require_once __DIR__ . '/includes/header.php';
?>

<div class="ia-chat-app">
  <?php if ($iaChatError !== ''): ?>
    <div class="alert-box alert-e ia-chat-alert"><?= esc($iaChatError) ?></div>
  <?php endif; ?>

  <aside class="ia-history-pane">
    <form method="post" class="ia-history-new">
      <input type="hidden" name="acao" value="novo_chat">
      <button type="submit" class="ia-history-newbtn">+ Novo chat</button>
    </form>

    <div class="ia-history-list">
      <?php foreach ($chatGroups as $groupLabel => $groupChats): ?>
        <div class="ia-history-group">
          <p class="ia-history-label"><?= esc($groupLabel) ?></p>
          <?php foreach ($groupChats as $chatItem): ?>
            <?php
            $chatId = (int) ($chatItem['id_chat'] ?? 0);
            $isActive = $chatId === $activeChatId;
            $preview = trim((string) ($chatItem['ultima_mensagem'] ?? ''));
            if ($preview === '') {
                $preview = 'Sem mensagens ainda.';
            }
            ?>
            <a href="/PAP/ia_chat.php?chat=<?= $chatId ?>" class="ia-history-item<?= $isActive ? ' is-active' : '' ?>">
              <span class="ia-history-title"><?= esc((string) ($chatItem['titulo'] ?? 'Novo chat')) ?></span>
              <span class="ia-history-preview"><?= esc(loona_ai_limit_text($preview, 52)) ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </aside>

  <section class="ia-chat-pane">
    <div class="ia-chat-head">
      <div>
        <span class="ia-min-tag">Assistente Loona</span>
        <h1><?= esc((string) ($activeChat['titulo'] ?? 'Novo chat')) ?></h1>
      </div>
    </div>

    <div class="ia-chat-mode <?= $remoteReady ? 'is-ready' : 'is-local' ?>">
      <span class="ia-chat-mode-pill"><?= esc($aiModeLabel) ?></span>
      <p><?= esc($aiModeNote) ?></p>
    </div>

    <?php if (!$historico): ?>
      <div class="ia-chat-suggestions">
        <?php foreach ($suggestions as $suggestion): ?>
          <button type="button" class="ia-suggestion ia-suggestion-min" data-q="<?= esc($suggestion) ?>"><?= esc($suggestion) ?></button>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <div class="ia-chat-stream" id="iaChat">
      <?php if (!$historico): ?>
        <div class="ia-chat-empty">
          <h2>Comeca uma conversa nova</h2>
          <p>Faz uma pergunta simples ou escreve o que queres resolver na Loona.</p>
        </div>
      <?php endif; ?>

      <?php foreach ($historico as $msg): ?>
        <?php
        $isUser = (($msg['role'] ?? '') === 'user');
        $photo = $isUser ? (string) ($user['foto_perfil'] ?? '') : '';
        $initial = $isUser
            ? mb_strtoupper(mb_substr((string) ($user['nome'] ?? 'U'), 0, 1))
            : 'AI';
        ?>
        <article class="ia-chat-msg <?= $isUser ? 'is-user' : 'is-assistant' ?>">
          <div class="ia-chat-avatar">
            <?php if ($photo !== ''): ?>
              <img src="<?= esc($photo) ?>" alt="">
            <?php else: ?>
              <?= esc($initial) ?>
            <?php endif; ?>
          </div>
          <div class="ia-chat-bubble">
            <div class="ia-chat-text"><?= esc((string) ($msg['conteudo'] ?? '')) ?></div>
            <div class="ia-chat-time"><?= format_relative_time((string) ($msg['criado_em'] ?? '')) ?></div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>

    <form method="post" class="ia-chat-form" id="iaForm">
      <input type="hidden" name="chat" value="<?= $activeChatId ?>">
      <label class="sr-only" for="iaInput">Mensagem</label>
      <textarea
        name="mensagem"
        id="iaInput"
        class="ia-input ia-chat-input"
        rows="1"
        maxlength="500"
        required
        placeholder="Pergunta o que quiseres sobre a Loona..."
      ></textarea>
      <button type="submit" class="ia-send ia-chat-send">Enviar</button>
    </form>
  </section>
</div>

<script>
(function () {
  const form = document.getElementById('iaForm');
  const input = document.getElementById('iaInput');
  const stream = document.getElementById('iaChat');

  function resizeInput() {
    if (!input) return;
    input.style.height = 'auto';
    input.style.height = Math.min(input.scrollHeight, 180) + 'px';
  }

  document.querySelectorAll('.ia-suggestion').forEach(function (button) {
    button.addEventListener('click', function () {
      if (!input) return;
      input.value = button.dataset.q || '';
      resizeInput();
      input.focus();
    });
  });

  if (input) {
    resizeInput();
    input.addEventListener('input', resizeInput);
    input.addEventListener('keydown', function (event) {
      if (event.key === 'Enter' && !event.shiftKey) {
        event.preventDefault();
        form.requestSubmit();
      }
    });
  }

  if (stream) {
    stream.scrollTop = stream.scrollHeight;
  }
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
