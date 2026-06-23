<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/ai.php';

function loona_ai_runtime_config(): array
{
    global $loonaAiConfig;

    $cfg = is_array($loonaAiConfig ?? null) ? $loonaAiConfig : [];
    $model = trim((string) ($cfg['model'] ?? 'gpt-5.5'));
    if ($model === '') {
        $model = 'gpt-5.5';
    }

    $titleModel = trim((string) ($cfg['title_model'] ?? $model));
    if ($titleModel === '') {
        $titleModel = $model;
    }

    $endpoint = trim((string) ($cfg['endpoint'] ?? 'https://api.openai.com/v1/responses'));
    if ($endpoint === '') {
        $endpoint = 'https://api.openai.com/v1/responses';
    }

    $timeout = (int) ($cfg['timeout'] ?? 45);
    if ($timeout < 5) {
        $timeout = 45;
    }

    return [
        'provider' => trim((string) ($cfg['provider'] ?? 'openai')),
        'model' => $model,
        'title_model' => $titleModel,
        'api_key' => trim((string) ($cfg['api_key'] ?? '')),
        'endpoint' => $endpoint,
        'timeout' => $timeout,
    ];
}

function loona_ai_remote_ready(): bool
{
    $cfg = loona_ai_runtime_config();
    return $cfg['api_key'] !== '';
}

function loona_ai_bootstrap_chats(?mysqli $db): void
{
    static $done = false;
    if ($done || !$db) {
        return;
    }
    $done = true;

    try {
        $db->query(
            'CREATE TABLE IF NOT EXISTS ia_chats (
                id_chat BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                id_utilizador BIGINT UNSIGNED NOT NULL,
                titulo VARCHAR(160) NOT NULL DEFAULT "Novo chat",
                titulo_auto TINYINT(1) NOT NULL DEFAULT 1,
                provider_ultimo VARCHAR(32) NOT NULL DEFAULT "local",
                modelo_ultimo VARCHAR(80) NOT NULL DEFAULT "",
                criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                ultima_msg_em DATETIME NULL DEFAULT NULL,
                KEY idx_ia_chats_user (id_utilizador, ultima_msg_em),
                CONSTRAINT fk_ia_chats_user FOREIGN KEY (id_utilizador)
                    REFERENCES utilizadores(id_utilizador) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $db->query(
            'CREATE TABLE IF NOT EXISTS ia_chat_messages (
                id_chat_mensagem BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                id_chat BIGINT UNSIGNED NOT NULL,
                role VARCHAR(16) NOT NULL,
                conteudo MEDIUMTEXT NOT NULL,
                provider VARCHAR(32) NOT NULL DEFAULT "local",
                modelo VARCHAR(80) NOT NULL DEFAULT "",
                intent VARCHAR(64) NOT NULL DEFAULT "",
                confianca INT NOT NULL DEFAULT 0,
                matched_by VARCHAR(32) NOT NULL DEFAULT "",
                metadata_json LONGTEXT NULL,
                criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_ia_chat_messages_chat (id_chat, id_chat_mensagem),
                CONSTRAINT fk_ia_chat_messages_chat FOREIGN KEY (id_chat)
                    REFERENCES ia_chats(id_chat) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    } catch (Throwable) {
        // O chat continua em modo reduzido se a tabela nao puder ser criada.
    }
}

function loona_ai_chat_create(?mysqli $db, int $userId): int
{
    loona_ai_bootstrap_chats($db);
    if (!$db || $userId <= 0) {
        return 0;
    }

    $reuse = loona_ai_chat_find_reusable($db, $userId);
    if ($reuse > 0) {
        return $reuse;
    }

    try {
        $stmt = $db->prepare(
            'INSERT INTO ia_chats (id_utilizador, titulo, titulo_auto, provider_ultimo, modelo_ultimo, ultima_msg_em)
             VALUES (?, "Novo chat", 1, "local", "", NULL)'
        );
        $stmt->bind_param('i', $userId);
        $stmt->execute();

        return (int) $stmt->insert_id;
    } catch (Throwable) {
        return 0;
    }
}

function loona_ai_chat_find_reusable(?mysqli $db, int $userId): int
{
    if (!$db || $userId <= 0) {
        return 0;
    }

    try {
        $stmt = $db->prepare(
            'SELECT c.id_chat
               FROM ia_chats c
              WHERE c.id_utilizador = ?
                AND c.titulo_auto = 1
                AND c.titulo = "Novo chat"
                AND NOT EXISTS (
                    SELECT 1
                      FROM ia_chat_messages m
                     WHERE m.id_chat = c.id_chat
                )
              ORDER BY c.id_chat DESC
              LIMIT 1'
        );
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        return $row ? (int) $row['id_chat'] : 0;
    } catch (Throwable) {
        return 0;
    }
}

function loona_ai_chat_get(?mysqli $db, int $chatId, int $userId): ?array
{
    loona_ai_bootstrap_chats($db);
    if (!$db || $chatId <= 0 || $userId <= 0) {
        return null;
    }

    try {
        $stmt = $db->prepare(
            'SELECT *
               FROM ia_chats
              WHERE id_chat = ?
                AND id_utilizador = ?
              LIMIT 1'
        );
        $stmt->bind_param('ii', $chatId, $userId);
        $stmt->execute();

        return $stmt->get_result()->fetch_assoc() ?: null;
    } catch (Throwable) {
        return null;
    }
}

function loona_ai_chat_latest(?mysqli $db, int $userId): ?array
{
    loona_ai_bootstrap_chats($db);
    if (!$db || $userId <= 0) {
        return null;
    }

    try {
        $stmt = $db->prepare(
            'SELECT *
               FROM ia_chats
              WHERE id_utilizador = ?
              ORDER BY COALESCE(ultima_msg_em, atualizado_em, criado_em) DESC, id_chat DESC
              LIMIT 1'
        );
        $stmt->bind_param('i', $userId);
        $stmt->execute();

        return $stmt->get_result()->fetch_assoc() ?: null;
    } catch (Throwable) {
        return null;
    }
}

function loona_ai_chat_list(?mysqli $db, int $userId, int $limit = 80): array
{
    loona_ai_bootstrap_chats($db);
    if (!$db || $userId <= 0) {
        return [];
    }

    $limit = max(1, min($limit, 200));

    try {
        $stmt = $db->prepare(
            'SELECT
                c.*,
                COALESCE(c.ultima_msg_em, c.atualizado_em, c.criado_em) AS ordem_em,
                (
                    SELECT m.conteudo
                      FROM ia_chat_messages m
                     WHERE m.id_chat = c.id_chat
                     ORDER BY m.id_chat_mensagem DESC
                     LIMIT 1
                ) AS ultima_mensagem,
                (
                    SELECT m.role
                      FROM ia_chat_messages m
                     WHERE m.id_chat = c.id_chat
                     ORDER BY m.id_chat_mensagem DESC
                     LIMIT 1
                ) AS ultima_role,
                (
                    SELECT COUNT(*)
                      FROM ia_chat_messages m
                     WHERE m.id_chat = c.id_chat
                ) AS total_mensagens
             FROM ia_chats c
             WHERE c.id_utilizador = ?
             ORDER BY COALESCE(c.ultima_msg_em, c.atualizado_em, c.criado_em) DESC, c.id_chat DESC
             LIMIT ?'
        );
        $stmt->bind_param('ii', $userId, $limit);
        $stmt->execute();

        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC) ?: [];
    } catch (Throwable) {
        return [];
    }
}

function loona_ai_chat_messages(?mysqli $db, int $chatId, int $limit = 120): array
{
    loona_ai_bootstrap_chats($db);
    if (!$db || $chatId <= 0) {
        return [];
    }

    $limit = max(1, min($limit, 300));

    try {
        $stmt = $db->prepare(
            'SELECT *
               FROM (
                    SELECT *
                      FROM ia_chat_messages
                     WHERE id_chat = ?
                     ORDER BY id_chat_mensagem DESC
                     LIMIT ?
               ) recent_messages
              ORDER BY id_chat_mensagem ASC'
        );
        $stmt->bind_param('ii', $chatId, $limit);
        $stmt->execute();

        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC) ?: [];
    } catch (Throwable) {
        return [];
    }
}

function loona_ai_chat_add_message(?mysqli $db, int $chatId, string $role, string $content, array $meta = []): int
{
    loona_ai_bootstrap_chats($db);
    if (!$db || $chatId <= 0 || trim($content) === '') {
        return 0;
    }

    $role = in_array($role, ['user', 'assistant', 'system'], true) ? $role : 'assistant';
    $provider = trim((string) ($meta['provider'] ?? 'local'));
    $model = trim((string) ($meta['model'] ?? ''));
    $intent = trim((string) ($meta['intent'] ?? ''));
    $confidence = (int) ($meta['confidence'] ?? 0);
    $matchedBy = trim((string) ($meta['matched_by'] ?? ''));
    $metadata = $meta['metadata'] ?? null;
    $metadataJson = null;

    if (is_array($metadata) || is_object($metadata)) {
        $metadataJson = json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } elseif (is_string($metadata) && trim($metadata) !== '') {
        $metadataJson = $metadata;
    }

    try {
        $stmt = $db->prepare(
            'INSERT INTO ia_chat_messages
                (id_chat, role, conteudo, provider, modelo, intent, confianca, matched_by, metadata_json)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->bind_param(
            'isssssiss',
            $chatId,
            $role,
            $content,
            $provider,
            $model,
            $intent,
            $confidence,
            $matchedBy,
            $metadataJson
        );
        $stmt->execute();

        $touch = $db->prepare(
            'UPDATE ia_chats
                SET ultima_msg_em = NOW(),
                    provider_ultimo = ?,
                    modelo_ultimo = ?
              WHERE id_chat = ?'
        );
        $touch->bind_param('ssi', $provider, $model, $chatId);
        $touch->execute();

        return (int) $stmt->insert_id;
    } catch (Throwable) {
        return 0;
    }
}

function loona_ai_chat_update_title(?mysqli $db, int $chatId, string $title, bool $auto = true): void
{
    if (!$db || $chatId <= 0) {
        return;
    }

    $title = loona_ai_clean_title($title);
    if ($title === '') {
        return;
    }

    try {
        $autoFlag = $auto ? 1 : 0;
        $stmt = $db->prepare(
            'UPDATE ia_chats
                SET titulo = ?,
                    titulo_auto = ?
              WHERE id_chat = ?'
        );
        $stmt->bind_param('sii', $title, $autoFlag, $chatId);
        $stmt->execute();
    } catch (Throwable) {
        // Renomear o chat nunca deve bloquear a conversa.
    }
}

function loona_ai_refresh_chat_title(?mysqli $db, int $chatId, int $userId, ?array $user = null): void
{
    $chat = loona_ai_chat_get($db, $chatId, $userId);
    if (!$chat || (int) ($chat['titulo_auto'] ?? 1) !== 1) {
        return;
    }

    $messages = loona_ai_chat_messages($db, $chatId, 14);
    if ($messages === []) {
        return;
    }

    $title = loona_ai_generate_chat_title($messages, $user);
    if ($title === '') {
        return;
    }

    if ($title !== (string) ($chat['titulo'] ?? '')) {
        loona_ai_chat_update_title($db, $chatId, $title, true);
    }
}

function loona_ai_generate_chat_title(array $messages, ?array $user = null): string
{
    $title = '';
    if (loona_ai_remote_ready() && loona_ai_should_try_remote_title($messages)) {
        $title = loona_ai_openai_title($messages, $user);
    }

    if ($title === '') {
        $title = loona_ai_generate_chat_title_local($messages);
    }

    return loona_ai_clean_title($title);
}

function loona_ai_should_try_remote_title(array $messages): bool
{
    $userCount = 0;
    foreach ($messages as $message) {
        if (($message['role'] ?? '') === 'user') {
            $userCount++;
        }
    }

    return $userCount > 0 && count($messages) <= 6;
}

function loona_ai_generate_chat_title_local(array $messages): string
{
    $firstUser = '';
    $summaryUser = [];
    $intent = '';

    foreach ($messages as $message) {
        $role = (string) ($message['role'] ?? '');
        $text = trim((string) ($message['conteudo'] ?? $message['text'] ?? ''));
        if ($role === 'user' && $text !== '') {
            if ($firstUser === '') {
                $firstUser = $text;
            }
            if (count($summaryUser) < 2) {
                $summaryUser[] = $text;
            }
        }
        if ($intent === '') {
            $candidate = trim((string) ($message['intent'] ?? ''));
            if ($candidate !== '') {
                $intent = $candidate;
            }
        }
    }

    $fullUserText = trim(implode(' ', $summaryUser));
    $norm = loona_ai_normalize($fullUserText !== '' ? $fullUserText : $firstUser);

    if ($intent === 'erro_pagamento' || str_contains($norm, 'mb way') || str_contains($norm, 'mbway')) {
        return 'Problema com MB Way';
    }
    if ($intent === 'pagamento') {
        return 'Ajuda com pagamento';
    }
    if ($intent === 'vender') {
        return 'Publicar um produto';
    }
    if ($intent === 'mensagens') {
        return 'Falar com vendedor';
    }
    if ($intent === 'favoritos') {
        return 'Gerir favoritos';
    }
    if ($intent === 'perfil') {
        return 'Editar perfil';
    }
    if ($intent === 'encomenda') {
        return 'Acompanhar encomenda';
    }
    if ($intent === 'feed') {
        return 'Feed para ti';
    }
    if ($intent === 'login_conta') {
        return 'Entrar na conta';
    }
    if ($intent === 'proposta') {
        return 'Enviar proposta';
    }

    if ($firstUser === '') {
        return 'Novo chat';
    }

    $stopwords = [
        'a', 'ao', 'aos', 'as', 'com', 'como', 'da', 'das', 'de', 'do', 'dos', 'e', 'em', 'eu',
        'esta', 'estou', 'isso', 'isto', 'loona', 'mais', 'me', 'na', 'nas', 'nao', 'no', 'nos',
        'o', 'os', 'ou', 'para', 'por', 'porque', 'quais', 'qual', 'que', 'quero', 'se', 'tem',
        'tenho', 'uma', 'um', 'ver', 'vejo',
    ];

    $tokens = preg_split('/\s+/u', $norm) ?: [];
    $keep = [];
    foreach ($tokens as $token) {
        if ($token === '' || mb_strlen($token) < 3) {
            continue;
        }
        if (in_array($token, $stopwords, true)) {
            continue;
        }
        $keep[] = $token;
        if (count($keep) >= 5) {
            break;
        }
    }

    if ($keep === []) {
        return 'Ajuda na Loona';
    }

    $title = implode(' ', array_map(
        static fn (string $value): string => mb_convert_case($value, MB_CASE_TITLE, 'UTF-8'),
        $keep
    ));

    return $title !== '' ? $title : 'Ajuda na Loona';
}

function loona_ai_openai_title(array $messages, ?array $user = null): string
{
    $cfg = loona_ai_runtime_config();
    if ($cfg['api_key'] === '') {
        return '';
    }

    $sample = [];
    foreach ($messages as $message) {
        $role = (string) ($message['role'] ?? '');
        $text = trim((string) ($message['conteudo'] ?? $message['text'] ?? ''));
        if ($text === '') {
            continue;
        }
        $sample[] = strtoupper($role ?: 'USER') . ': ' . $text;
        if (count($sample) >= 4) {
            break;
        }
    }

    if ($sample === []) {
        return '';
    }

    $payload = [
        'model' => $cfg['title_model'],
        'instructions' => 'Cria um titulo curto em portugues europeu para esta conversa. Maximo 5 palavras. Sem aspas. Sem ponto final. Responde apenas com o titulo.',
        'input' => [
            [
                'role' => 'user',
                'content' => implode("\n", $sample),
            ],
        ],
        'reasoning' => ['effort' => 'low'],
        'text' => ['verbosity' => 'low'],
        'max_output_tokens' => 24,
    ];

    $response = loona_ai_openai_request($payload, $cfg);
    if (!$response['ok']) {
        return '';
    }

    return loona_ai_clean_title((string) ($response['text'] ?? ''));
}

function loona_ai_generate_reply(?mysqli $db, array $chat, array $messages, ?array $user = null): array
{
    $latestUserText = '';
    foreach (array_reverse($messages) as $message) {
        if (($message['role'] ?? '') === 'user') {
            $latestUserText = trim((string) ($message['conteudo'] ?? ''));
            break;
        }
    }

    $localHistory = loona_ai_messages_for_local_engine($messages);
    $localAnswer = loona_ai_responder($latestUserText, $localHistory, $user, $db);
    $localResult = loona_ai_last_result();
    $localProvider = loona_ai_last_provider();

    $response = [
        'text' => $localAnswer,
        'provider' => (string) ($localProvider['provider'] ?? 'local'),
        'model' => 'local-intents',
        'intent' => (string) ($localResult['intent'] ?? ''),
        'confidence' => (int) ($localResult['confidence'] ?? 0),
        'matched_by' => (string) ($localResult['matched_by'] ?? 'local'),
        'error' => (string) ($localProvider['error'] ?? ''),
        'metadata' => [
            'selected' => $localResult['selected'] ?? [],
        ],
    ];

    if (!loona_ai_remote_ready()) {
        return $response;
    }

    $remote = loona_ai_openai_reply($messages, $user, $localResult, $localAnswer);
    if (!$remote['ok'] || trim((string) ($remote['text'] ?? '')) === '') {
        $response['error'] = (string) ($remote['error'] ?? '');
        return $response;
    }

    loona_ai_set_last_provider('openai', '');
    loona_ai_set_last_result($localResult);

    return [
        'text' => trim((string) $remote['text']),
        'provider' => 'openai',
        'model' => (string) ($remote['model'] ?? loona_ai_runtime_config()['model']),
        'intent' => (string) ($localResult['intent'] ?? ''),
        'confidence' => (int) ($localResult['confidence'] ?? 0),
        'matched_by' => 'openai',
        'error' => '',
        'metadata' => [
            'response_id' => (string) ($remote['response_id'] ?? ''),
            'selected' => $localResult['selected'] ?? [],
            'local_hint' => loona_ai_runtime_internal_context($localResult, $localAnswer),
        ],
    ];
}

function loona_ai_openai_reply(array $messages, ?array $user, array $localResult, string $localAnswer): array
{
    $cfg = loona_ai_runtime_config();
    if ($cfg['api_key'] === '') {
        return ['ok' => false, 'error' => 'missing_api_key'];
    }

    $payload = [
        'model' => $cfg['model'],
        'instructions' => loona_ai_remote_instructions($user, $localResult, $localAnswer),
        'input' => loona_ai_messages_for_remote($messages, 18),
        'reasoning' => ['effort' => 'low'],
        'text' => ['verbosity' => 'medium'],
        'max_output_tokens' => 700,
    ];

    return loona_ai_openai_request($payload, $cfg);
}

function loona_ai_openai_request(array $payload, ?array $cfg = null): array
{
    $cfg = $cfg ?? loona_ai_runtime_config();
    if ($cfg['api_key'] === '') {
        return ['ok' => false, 'error' => 'missing_api_key'];
    }

    $ch = curl_init($cfg['endpoint']);
    if ($ch === false) {
        return ['ok' => false, 'error' => 'curl_init_failed'];
    }

    $headers = [
        'Authorization: Bearer ' . $cfg['api_key'],
        'Content-Type: application/json',
    ];

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => (int) $cfg['timeout'],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);

    $raw = curl_exec($ch);
    $error = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    if (!is_string($raw) || $raw === '') {
        return ['ok' => false, 'error' => $error !== '' ? $error : 'empty_response'];
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return ['ok' => false, 'error' => 'invalid_json'];
    }

    if ($status < 200 || $status >= 300) {
        $msg = (string) ($data['error']['message'] ?? ('http_' . $status));
        return ['ok' => false, 'error' => $msg];
    }

    $text = trim((string) ($data['output_text'] ?? ''));
    if ($text === '') {
        $text = loona_ai_extract_response_text($data);
    }

    if ($text === '') {
        return ['ok' => false, 'error' => 'empty_output'];
    }

    return [
        'ok' => true,
        'text' => $text,
        'model' => (string) ($data['model'] ?? ($cfg['model'] ?? 'gpt-5.5')),
        'response_id' => (string) ($data['id'] ?? ''),
    ];
}

function loona_ai_extract_response_text(array $data): string
{
    $parts = [];
    foreach (($data['output'] ?? []) as $item) {
        if (($item['type'] ?? '') !== 'message') {
            continue;
        }
        foreach (($item['content'] ?? []) as $content) {
            $type = (string) ($content['type'] ?? '');
            if ($type === 'output_text') {
                $text = trim((string) ($content['text'] ?? ''));
                if ($text !== '') {
                    $parts[] = $text;
                }
            }
        }
    }

    return trim(implode("\n\n", $parts));
}

function loona_ai_messages_for_remote(array $messages, int $limit = 18): array
{
    $slice = array_slice($messages, -$limit);
    $items = [];

    foreach ($slice as $message) {
        $role = (string) ($message['role'] ?? '');
        $content = trim((string) ($message['conteudo'] ?? $message['text'] ?? ''));
        if ($content === '' || !in_array($role, ['user', 'assistant'], true)) {
            continue;
        }

        $items[] = [
            'role' => $role,
            'content' => loona_ai_limit_text($content, 3000),
        ];
    }

    return $items;
}

function loona_ai_messages_for_local_engine(array $messages): array
{
    $items = [];
    foreach ($messages as $message) {
        $role = (string) ($message['role'] ?? '');
        $text = trim((string) ($message['conteudo'] ?? $message['text'] ?? ''));
        if ($text === '' || !in_array($role, ['user', 'assistant'], true)) {
            continue;
        }

        $items[] = [
            'role' => $role,
            'text' => $text,
            'ts' => isset($message['criado_em']) ? strtotime((string) $message['criado_em']) : time(),
            'intent' => (string) ($message['intent'] ?? ''),
            'confidence' => (int) ($message['confianca'] ?? 0),
            'matched_by' => (string) ($message['matched_by'] ?? ''),
        ];
    }

    return $items;
}

function loona_ai_remote_instructions(?array $user, array $localResult, string $localAnswer): string
{
    $userName = trim((string) ($user['nome'] ?? ''));
    $firstName = $userName !== '' ? explode(' ', $userName)[0] : '';
    $internal = loona_ai_runtime_internal_context($localResult, $localAnswer);

    $instructions = [
        'Es o assistente da Loona, um marketplace C2C de moda.',
        'Responde sempre em portugues europeu, de forma natural, direta e util.',
        'Se a pergunta for sobre a Loona, usa apenas funcionalidades reais deste site.',
        'Paginas reais da Loona: /PAP/index.php, /PAP/feed.php, /PAP/catalogo.php, /PAP/produto.php, /PAP/sell.php, /PAP/mensagens.php, /PAP/pages/favoritos.php, /PAP/notificacoes.php, /PAP/perfil.php, /PAP/login.php, /PAP/signup.php, /PAP/amigos.php.',
        'As propostas e o acompanhamento de compras vivem normalmente em mensagens/conversas.',
        'Nao inventes paginas, botoes, menus ou regras que nao existam.',
        'Se a pergunta nao for sobre a Loona, responde como um assistente geral competente.',
        'Se o utilizador pedir passos, usa uma lista numerada curta.',
        'Por defeito responde em 3 a 7 frases, sem floreados.',
    ];

    if ($firstName !== '') {
        $instructions[] = 'O utilizador chama-se ' . $firstName . '.';
    }

    if ($internal !== '') {
        $instructions[] = 'Contexto interno da Loona para priorizares quando a pergunta for sobre o site: ' . $internal;
    }

    return implode("\n", $instructions);
}

function loona_ai_runtime_internal_context(array $localResult, string $localAnswer): string
{
    $intent = trim((string) ($localResult['intent'] ?? ''));
    $confidence = (int) ($localResult['confidence'] ?? 0);

    if ($intent === '' || $confidence < 18 || in_array($intent, ['small_talk', 'ajuda'], true)) {
        return '';
    }

    $label = loona_ai_intent_label($intent);
    $summary = loona_ai_limit_text($localAnswer, 900);

    return 'Intento local: ' . $label . ' [' . $intent . '] com confianca ' . $confidence . '. Resposta interna: ' . $summary;
}

function loona_ai_limit_text(string $value, int $maxChars): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }

    if (mb_strlen($value) <= $maxChars) {
        return $value;
    }

    return rtrim(mb_substr($value, 0, max(8, $maxChars - 1))) . '…';
}

function loona_ai_clean_title(string $title): string
{
    $title = trim($title, " \t\n\r\0\x0B\"'`");
    $title = preg_replace('/\s+/u', ' ', $title) ?? '';
    $title = trim($title);

    if ($title === '') {
        return '';
    }

    if (mb_strlen($title) > 60) {
        $title = rtrim(mb_substr($title, 0, 59)) . '…';
    }

    return $title;
}

function loona_ai_chat_group_label(?string $datetime): string
{
    if (!$datetime) {
        return 'Hoje';
    }

    try {
        $date = new DateTimeImmutable($datetime);
        $today = new DateTimeImmutable('today');
        $yesterday = $today->sub(new DateInterval('P1D'));
        $weekAgo = $today->sub(new DateInterval('P7D'));

        if ($date >= $today) {
            return 'Hoje';
        }
        if ($date >= $yesterday) {
            return 'Ontem';
        }
        if ($date >= $weekAgo) {
            return 'Esta semana';
        }

        return 'Mais antigos';
    } catch (Throwable) {
        return 'Mais antigos';
    }
}

function loona_ai_group_chats(array $chats): array
{
    $groups = [];
    foreach ($chats as $chat) {
        $label = loona_ai_chat_group_label((string) ($chat['ordem_em'] ?? $chat['ultima_msg_em'] ?? $chat['criado_em'] ?? ''));
        $groups[$label] ??= [];
        $groups[$label][] = $chat;
    }

    return $groups;
}
