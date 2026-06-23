<?php
declare(strict_types=1);

/**
 * Motor local da assistente Loona.
 *
 * Nao e um modelo generativo externo: e uma camada de interpretacao por
 * intencoes, sinonimos, pontuacao, contexto curto, memoria factual aprovada
 * por admin e adaptacao de tom.
 */

function loona_ai_responder(string $message, array $history = [], ?array $user = null, ?mysqli $db = null): string
{
    $message = trim($message);
    loona_ai_set_last_provider('local');
    loona_ai_set_last_result([
        'intent' => '',
        'confidence' => 0,
        'matched_by' => 'none',
        'selected' => [],
    ]);
    loona_ai_bootstrap_learning($db);

    if ($message === '') {
        return 'Escreve a tua dúvida e eu tento encaminhar-te.';
    }
    if (function_exists('loona_moderation_check')) {
        $mod = loona_moderation_check($message);
        if (!$mod['ok']) {
            return function_exists('loona_moderation_error_message')
                ? loona_moderation_error_message($mod)
                : 'Conteudo bloqueado pela moderacao da Loona.';
        }
    }

    $ctx = loona_ai_context($message, $history, $user);

    $smallTalk = loona_ai_small_talk($ctx);
    if ($smallTalk !== null) {
        loona_ai_set_last_result([
            'intent' => 'small_talk',
            'confidence' => 100,
            'matched_by' => 'rule',
            'selected' => ['small_talk'],
        ]);
        return $smallTalk;
    }

    $projectInfo = loona_ai_project_info_answer($ctx);
    if ($projectInfo !== null) {
        loona_ai_set_last_result([
            'intent' => 'project_info',
            'confidence' => 92,
            'matched_by' => 'rule',
            'selected' => ['project_info'],
        ]);
        return $projectInfo;
    }

    $facts = loona_ai_find_knowledge($db, $ctx);
    $matches = loona_ai_rank_intents($ctx, $db);
    $best = $matches[0] ?? null;
    $previous = loona_ai_previous_intent($history);
    $route = loona_ai_best_route($ctx);

    if (
        $previous
        && loona_ai_is_follow_up($ctx)
        && (
            !$best
            || (int) ($best['score'] ?? 0) < 18
            || in_array((string) ($best['id'] ?? ''), ['ajuda', 'small_talk'], true)
        )
    ) {
        loona_ai_set_last_result(loona_ai_result_from_matches([$previous], [$previous], 'context'));
        return loona_ai_refine_answer(
            loona_ai_append_knowledge(loona_ai_compose_single($previous, $ctx, true), $facts, $ctx),
            [$previous],
            $ctx
        );
    }

    if (
        $facts !== []
        && (
            loona_ai_knowledge_requested($ctx)
            || !$best
            || (int) ($best['score'] ?? 0) < 18
            || (int) ($facts[0]['score'] ?? 0) >= max(45, (int) ($best['score'] ?? 0) + 18)
        )
    ) {
        loona_ai_set_last_result([
            'intent' => 'knowledge',
            'confidence' => (int) ($facts[0]['score'] ?? 0),
            'matched_by' => 'knowledge',
            'selected' => ['knowledge'],
        ]);
        return loona_ai_compose_knowledge($facts, $ctx);
    }

    if (
        $route
        && loona_ai_navigation_requested($ctx)
        && (
            loona_ai_contains_phrase_any($ctx['norm'], ['onde', 'vejo', 'ver', 'abrir', 'entro', 'aceder'], $ctx['tokens'])
            || !$best
            || (int) ($route['score'] ?? 0) >= max(12, ((int) ($best['score'] ?? 0)) - 2)
        )
    ) {
        loona_ai_set_last_result([
            'intent' => (string) ($route['intent_id'] ?? ''),
            'confidence' => (int) ($route['score'] ?? 0),
            'matched_by' => 'route',
            'selected' => [(string) ($route['intent_id'] ?? '')],
        ]);
        return loona_ai_route_answer($route, $ctx);
    }

    $localGeneralLimit = loona_ai_local_general_limit_answer($ctx, $best);
    if ($localGeneralLimit !== null) {
        loona_ai_set_last_result([
            'intent' => 'local_limit',
            'confidence' => is_array($best) ? (int) ($best['score'] ?? 0) : 0,
            'matched_by' => 'mode',
            'selected' => ['local_limit'],
        ]);
        return $localGeneralLimit;
    }

    if (!$best || $best['score'] < 10) {
        if ($facts !== []) {
            loona_ai_set_last_result([
                'intent' => 'knowledge',
                'confidence' => (int) ($facts[0]['score'] ?? 0),
                'matched_by' => 'knowledge',
                'selected' => ['knowledge'],
            ]);
            return loona_ai_compose_knowledge($facts, $ctx);
        }

        loona_ai_set_last_result(loona_ai_result_from_matches($matches, [], 'fallback'));
        return loona_ai_fallback($ctx, $matches);
    }

    $selected = loona_ai_select_intents($matches, $ctx);
    loona_ai_set_last_result(loona_ai_result_from_matches($matches, $selected, (string) ($best['matched_by'] ?? 'rules')));
    loona_ai_auto_observe($db, $message, (string) $best['id'], (int) $best['score'], (int) ($user['id_utilizador'] ?? 0));

    if (count($selected) > 1) {
        return loona_ai_refine_answer(
            loona_ai_append_knowledge(loona_ai_compose_multi($selected, $ctx), $facts, $ctx),
            $selected,
            $ctx
        );
    }

    return loona_ai_refine_answer(
        loona_ai_append_knowledge(loona_ai_compose_single($selected[0], $ctx, false), $facts, $ctx),
        $selected,
        $ctx
    );
}

function loona_ai_set_last_provider(string $provider, string $error = ''): void
{
    $GLOBALS['loona_ai_last_provider'] = [
        'provider' => $provider,
        'error' => $error,
    ];
}

function loona_ai_last_provider(): array
{
    $provider = $GLOBALS['loona_ai_last_provider'] ?? null;
    if (!is_array($provider)) {
        return ['provider' => 'local', 'error' => ''];
    }

    return [
        'provider' => (string) ($provider['provider'] ?? 'local'),
        'error' => (string) ($provider['error'] ?? ''),
    ];
}

function loona_ai_set_last_result(array $result): void
{
    $GLOBALS['loona_ai_last_result'] = [
        'intent' => (string) ($result['intent'] ?? ''),
        'confidence' => (int) ($result['confidence'] ?? 0),
        'matched_by' => (string) ($result['matched_by'] ?? 'none'),
        'selected' => array_values(array_map('strval', $result['selected'] ?? [])),
        'learned_score' => (int) ($result['learned_score'] ?? 0),
    ];
}

function loona_ai_last_result(): array
{
    $result = $GLOBALS['loona_ai_last_result'] ?? null;
    if (!is_array($result)) {
        return [
            'intent' => '',
            'confidence' => 0,
            'matched_by' => 'none',
            'selected' => [],
            'learned_score' => 0,
        ];
    }

    return [
        'intent' => (string) ($result['intent'] ?? ''),
        'confidence' => (int) ($result['confidence'] ?? 0),
        'matched_by' => (string) ($result['matched_by'] ?? 'none'),
        'selected' => array_values(array_map('strval', $result['selected'] ?? [])),
        'learned_score' => (int) ($result['learned_score'] ?? 0),
    ];
}

function loona_ai_result_from_matches(array $matches, array $selected = [], string $matchedBy = ''): array
{
    $best = $matches[0] ?? null;
    $selectedIds = [];
    foreach ($selected as $item) {
        if (is_array($item) && isset($item['id'])) {
            $selectedIds[] = (string) $item['id'];
        }
    }

    return [
        'intent' => $selectedIds !== []
            ? (string) ($selectedIds[0] ?? '')
            : (is_array($best) ? (string) ($best['id'] ?? '') : ''),
        'confidence' => is_array($best) ? (int) ($best['score'] ?? 0) : 0,
        'matched_by' => $matchedBy !== '' ? $matchedBy : (is_array($best) ? (string) ($best['matched_by'] ?? 'rules') : 'none'),
        'selected' => $selectedIds,
        'learned_score' => is_array($best) ? (int) ($best['learned_score'] ?? 0) : 0,
    ];
}

function loona_ai_bootstrap_learning(?mysqli $db): void
{
    static $done = false;
    if ($done || !$db) {
        return;
    }
    $done = true;

    try {
        $db->query(
            'CREATE TABLE IF NOT EXISTS ia_learning_examples (
                id_exemplo INT AUTO_INCREMENT PRIMARY KEY,
                intent_id VARCHAR(64) NOT NULL,
                frase VARCHAR(500) NOT NULL,
                frase_norm VARCHAR(500) NOT NULL,
                tokens TEXT NOT NULL,
                peso DECIMAL(8,3) NOT NULL DEFAULT 1.000,
                positivos INT NOT NULL DEFAULT 0,
                negativos INT NOT NULL DEFAULT 0,
                origem VARCHAR(24) NOT NULL DEFAULT "feedback",
                id_utilizador INT NULL,
                criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_ia_phrase (intent_id, frase_norm(190)),
                KEY idx_ia_intent (intent_id),
                KEY idx_ia_weight (peso)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $db->query(
            'CREATE TABLE IF NOT EXISTS ia_feedback (
                id_feedback INT AUTO_INCREMENT PRIMARY KEY,
                id_utilizador INT NULL,
                mensagem_utilizador VARCHAR(500) NOT NULL,
                resposta_assistente TEXT NOT NULL,
                intent_prevista VARCHAR(64) NOT NULL,
                confianca INT NOT NULL DEFAULT 0,
                util TINYINT(1) NOT NULL,
                criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_ia_feedback_intent (intent_prevista),
                KEY idx_ia_feedback_user (id_utilizador)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $db->query(
            'CREATE TABLE IF NOT EXISTS ia_knowledge (
                id_facto INT AUTO_INCREMENT PRIMARY KEY,
                titulo VARCHAR(160) NOT NULL,
                conteudo TEXT NOT NULL,
                conteudo_norm TEXT NOT NULL,
                tags VARCHAR(500) NOT NULL DEFAULT "",
                ativo TINYINT(1) NOT NULL DEFAULT 1,
                criado_por INT NULL,
                vezes_usado INT NOT NULL DEFAULT 0,
                criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_ia_knowledge_active (ativo),
                KEY idx_ia_knowledge_creator (criado_por)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        loona_ai_seed_learning($db);
    } catch (Throwable) {
        // A IA continua a funcionar sem aprendizagem persistente.
    }
}

function loona_ai_seed_learning(?mysqli $db): void
{
    if (!$db) {
        return;
    }

    try {
        $exists = $db->query('SELECT 1 FROM ia_learning_examples LIMIT 1');
        if ($exists && $exists->fetch_assoc()) {
            return;
        }
    } catch (Throwable) {
        return;
    }

    foreach (loona_ai_seed_phrases() as $intentId => $phrases) {
        foreach ($phrases as $phrase) {
            loona_ai_upsert_learning_example($db, $intentId, $phrase, 0.85, 1, 0, 'seed', null);
        }
    }
}

function loona_ai_seed_phrases(): array
{
    return [
        'comprar' => [
            'curti desta peça como compro', 'quero ficar com isto', 'como compro esta cena', 'onde fecho a compra',
            'posso comprar direto ao vendedor', 'como mando mensagem para comprar', 'quero bazar com esta roupa comprada',
        ],
        'vender' => [
            'quero meter umas cenas à venda', 'como publico roupa', 'onde anuncio uma peça', 'bro quero vender isto',
            'como ponho drip à venda', 'tenho roupa para vender onde coloco', 'como crio anúncio rápido',
        ],
        'editar_anuncio' => [
            'enganei me no preço do anúncio', 'como mudo as fotos do produto', 'quero apagar uma venda',
            'posso alterar a descrição da peça', 'como marco isto como vendido',
        ],
        'proposta' => [
            'dá para mandar oferta', 'como faço preço mais baixo', 'quero negociar com o vendedor',
            'mando proposta onde', 'como peço desconto nesta peça', 'bro posso fazer proposta', 'o vendedor aceita ofertas',
        ],
        'prazo_48h' => [
            'quanto tempo tenho para pagar', 'o timer acabou e agora', 'a proposta expira quando',
            'tenho só dois dias para pagar', '48 horas começa quando',
        ],
        'pagamento' => [
            'mb way dá para pagar', 'quais pagamentos aceitam', 'posso pagar por paypal', 'tem multibanco',
            'como pago depois da proposta', 'cartão funciona aqui', 'dá cripto ou paysafe',
        ],
        'erro_pagamento' => [
            'mano o mbway não dá', 'não consigo pagar isto', 'pagamento deu erro', 'cartão recusado',
            'paypal falhou', 'a referência não funciona', 'tou preso no pagamento', 'o botão de pagar não vai',
        ],
        'envio' => [
            'quem envia a roupa', 'como combino portes', 'a transportadora é qual', 'onde meto a morada',
            'o vendedor manda por correio', 'como faço entrega',
        ],
        'encomenda' => [
            'onde vejo o pedido', 'a minha encomenda está onde', 'estado da compra', 'o que significa em preparação',
            'já paguei e agora', 'como sei se foi enviada',
        ],
        'mensagens' => [
            'como falo com o vendedor', 'onde está o chat', 'não acho a conversa', 'quero mandar dm',
            'as mensagens não aparecem', 'como contacto quem vende',
        ],
        'favoritos' => [
            'como guardo esta cena', 'onde vejo os likes', 'meti coração onde fica', 'quero favoritar produto',
            'como tiro dos favoritos',
        ],
        'feed' => [
            'porque aparece isto no para ti', 'o feed está estranho', 'quero recomendações melhores',
            'como personaliza o feed', 'isto não é o meu estilo',
        ],
        'preferencias' => [
            'como mudo os meus gostos', 'onde meto tamanhos', 'quero alterar interesses',
            'mudar moeda preferida', 'definir estilo de roupa',
        ],
        'perfil' => [
            'como mudo a foto', 'quero alterar bio', 'onde edito username', 'meu perfil está incompleto',
            'como vejo o meu perfil',
        ],
        'avaliacoes' => [
            'como dou estrelas', 'quero avaliar vendedor', 'onde deixo review', 'feedback depois da compra',
            'trust score é o quê',
        ],
        'seguidores' => [
            'como sigo alguém', 'seguir é igual a amigo', 'quero deixar de seguir', 'onde vejo seguidores',
        ],
        'amigos' => [
            'como adiciono amigo', 'pedido de amizade onde está', 'quero aceitar amizade',
            'remover amigo', 'convite pendente',
        ],
        'notificacoes' => [
            'não recebi aviso', 'as notificações sumiram', 'contador preso', 'alerta de mensagem não aparece',
        ],
        'seguranca' => [
            'isto parece scam', 'acho que é burla', 'vendedor suspeito', 'como denuncio',
            'conta falsa', 'produto fake', 'estão a tentar enganar me',
        ],
        'login_conta' => [
            'não consigo entrar', 'onde faço login', 'como crio conta', 'quero sair da conta',
            'esqueci a senha', 'email não entra',
        ],
        'niveis' => [
            'como subo de nível', 'badge serve para quê', 'reputação do vendedor', 'como ganho confiança',
        ],
        'admin' => [
            'onde fica o backoffice', 'admin não abre', 'como vejo tabelas', 'gerir utilizadores',
        ],
        'reembolso_cancelamento' => [
            'quero cancelar compra', 'como peço reembolso', 'devolver dinheiro', 'produto veio mal',
            'cancelar encomenda paga',
        ],
        'ajuda' => [
            'o que podes fazer', 'ajuda aí', 'não sei usar isto', 'explica a loona', 'que perguntas respondes',
        ],
    ];
}

function loona_ai_record_feedback(
    ?mysqli $db,
    string $userMessage,
    string $assistantText,
    string $intentId,
    int $confidence,
    bool $useful,
    ?int $userId = null
): bool {
    loona_ai_bootstrap_learning($db);
    if (!$db || !loona_ai_is_known_intent($intentId) || trim($userMessage) === '') {
        return false;
    }

    $userMessage = mb_substr(trim($userMessage), 0, 500, 'UTF-8');
    $assistantText = mb_substr(trim($assistantText), 0, 4000, 'UTF-8');
    $userId = $userId && $userId > 0 ? $userId : null;

    try {
        $stmt = $db->prepare(
            'INSERT INTO ia_feedback
                (id_utilizador, mensagem_utilizador, resposta_assistente, intent_prevista, confianca, util)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $usefulInt = $useful ? 1 : 0;
        $stmt->bind_param('isssii', $userId, $userMessage, $assistantText, $intentId, $confidence, $usefulInt);
        $stmt->execute();

        if (loona_ai_phrase_can_be_learned($userMessage)) {
            loona_ai_upsert_learning_example(
                $db,
                $intentId,
                $userMessage,
                $useful ? 1.75 : -1.25,
                $useful ? 1 : 0,
                $useful ? 0 : 1,
                $useful ? 'feedback' : 'negative',
                $userId
            );
        }

        return true;
    } catch (Throwable) {
        return false;
    }
}

function loona_ai_auto_observe(?mysqli $db, string $phrase, string $intentId, int $confidence, ?int $userId = null): void
{
    if (!$db || $confidence < 32 || $intentId === 'ajuda' || !loona_ai_is_known_intent($intentId)) {
        return;
    }
    if (!loona_ai_phrase_can_be_learned($phrase)) {
        return;
    }

    loona_ai_upsert_learning_example($db, $intentId, $phrase, 0.12, 0, 0, 'auto', $userId);
}

function loona_ai_upsert_learning_example(
    ?mysqli $db,
    string $intentId,
    string $phrase,
    float $weightDelta,
    int $positiveDelta,
    int $negativeDelta,
    string $source,
    ?int $userId
): bool {
    if (!$db || !loona_ai_is_known_intent($intentId)) {
        return false;
    }

    $phrase = mb_substr(trim($phrase), 0, 500, 'UTF-8');
    $norm = loona_ai_normalize($phrase);
    if ($norm === '') {
        return false;
    }

    $tokens = json_encode(loona_ai_content_tokens(loona_ai_tokens($norm)), JSON_UNESCAPED_UNICODE);
    if (!is_string($tokens)) {
        $tokens = '[]';
    }

    $source = in_array($source, ['seed', 'feedback', 'negative', 'auto'], true) ? $source : 'feedback';
    $userId = $userId && $userId > 0 ? $userId : null;

    try {
        $stmt = $db->prepare(
            'INSERT INTO ia_learning_examples
                (intent_id, frase, frase_norm, tokens, peso, positivos, negativos, origem, id_utilizador)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                frase = VALUES(frase),
                tokens = VALUES(tokens),
                peso = GREATEST(0.050, LEAST(12.000, peso + VALUES(peso))),
                positivos = positivos + VALUES(positivos),
                negativos = negativos + VALUES(negativos),
                origem = IF(origem = "seed", origem, VALUES(origem)),
                id_utilizador = COALESCE(VALUES(id_utilizador), id_utilizador)'
        );
        $stmt->bind_param('ssssdiisi', $intentId, $phrase, $norm, $tokens, $weightDelta, $positiveDelta, $negativeDelta, $source, $userId);
        $stmt->execute();

        return true;
    } catch (Throwable) {
        return false;
    }
}

function loona_ai_phrase_can_be_learned(string $phrase): bool
{
    $norm = loona_ai_normalize($phrase);
    if ($norm === '') {
        return false;
    }

    $tokens = loona_ai_content_tokens(loona_ai_tokens($norm));
    if (count($tokens) < 2 || count($tokens) > 45) {
        return false;
    }

    if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $phrase)) {
        return false;
    }
    if (preg_match('/\b\d{5,}\b/', $phrase)) {
        return false;
    }
    if (loona_ai_norm_contains_any($norm, ['password', 'palavra passe', 'senha', 'api key', 'token', 'segredo'])) {
        return false;
    }
    if (function_exists('loona_moderation_check')) {
        $mod = loona_moderation_check($phrase);
        if (!$mod['ok']) {
            return false;
        }
    }

    return true;
}

function loona_ai_is_known_intent(string $intentId): bool
{
    return isset(loona_ai_intents()[$intentId]);
}

function loona_ai_handle_knowledge_command(?mysqli $db, string $message, bool $isAdmin, ?int $userId = null): ?string
{
    $message = trim($message);
    if ($message === '') {
        return null;
    }
    if (function_exists('loona_moderation_check')) {
        $mod = loona_moderation_check($message);
        if ($mod['ok']) {
            $mod = null;
        }
    } else {
        $mod = null;
    }
    if ($mod !== null) {
        return function_exists('loona_moderation_error_message')
            ? loona_moderation_error_message($mod)
            : 'Conteudo bloqueado pela moderacao da Loona.';
    }

    $deleteId = null;
    if (preg_match('/^\s*(?:apaga|remove|esquece)\s+facto\s*#?(\d+)\s*$/iu', $message, $m)) {
        $deleteId = (int) $m[1];
    }

    $listCommand = (bool) preg_match('/^\s*(?:listar\s+factos|factos\s+aprendidos|memoria|memória)\s*$/iu', $message);
    $learnPayload = loona_ai_extract_knowledge_payload($message);

    if ($deleteId === null && !$listCommand && $learnPayload === null) {
        return null;
    }

    if (!$isAdmin) {
        return 'Só administradores podem ensinar factos livres à Loona. Posso aprender a reconhecer melhor a tua frase com feedback, mas não vou guardar conhecimento novo sem aprovação admin.';
    }
    if (!$db) {
        return 'Não consegui aceder à base de dados para guardar a memória da Loona.';
    }

    loona_ai_bootstrap_learning($db);

    if ($deleteId !== null) {
        return loona_ai_delete_knowledge($db, $deleteId);
    }
    if ($listCommand) {
        return loona_ai_list_knowledge($db);
    }
    if ($learnPayload !== null) {
        return loona_ai_store_knowledge_from_payload($db, $learnPayload, $userId);
    }

    return null;
}

function loona_ai_extract_knowledge_payload(string $message): ?string
{
    $patterns = [
        '/^\s*(?:aprende|guarda|memoriza)\s*:\s*(.+)\s*$/isu',
        '/^\s*facto\s*:\s*(.+)\s*$/isu',
        '/^\s*loona\s+(?:aprende|guarda|memoriza)\s+que\s+(.+)\s*$/isu',
        '/^\s*(?:aprende|guarda|memoriza)\s+que\s+(.+)\s*$/isu',
    ];

    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $message, $m)) {
            $payload = trim((string) $m[1]);
            return $payload !== '' ? $payload : null;
        }
    }

    return null;
}

function loona_ai_store_knowledge_from_payload(?mysqli $db, string $payload, ?int $userId = null): string
{
    if (!$db) {
        return 'Não consegui aceder à base de dados para guardar esse facto.';
    }

    [$title, $content] = loona_ai_split_knowledge_payload($payload);
    $content = trim($content);
    if (mb_strlen($content, 'UTF-8') < 8) {
        return 'Esse facto é demasiado curto para guardar. Usa algo como: aprende: Envios CTT | Na Loona, os envios por CTT devem ser combinados no chat.';
    }
    if (mb_strlen($content, 'UTF-8') > 4000) {
        $content = mb_substr($content, 0, 4000, 'UTF-8');
    }

    $title = trim($title) !== '' ? trim($title) : loona_ai_make_knowledge_title($content);
    $title = mb_substr($title, 0, 160, 'UTF-8');
    $norm = loona_ai_normalize($title . ' ' . $content);
    $tags = implode(',', array_slice(loona_ai_content_tokens(loona_ai_tokens($norm)), 0, 18));
    $userId = $userId && $userId > 0 ? $userId : null;

    try {
        $stmt = $db->prepare(
            'INSERT INTO ia_knowledge (titulo, conteudo, conteudo_norm, tags, criado_por)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->bind_param('ssssi', $title, $content, $norm, $tags, $userId);
        $stmt->execute();
        $id = (int) $stmt->insert_id;

        return 'Aprendi o facto #' . $id . ': ' . $title . "\nVou usar isto quando a pergunta combinar com esse assunto.";
    } catch (Throwable) {
        return 'Não consegui guardar esse facto agora.';
    }
}

function loona_ai_split_knowledge_payload(string $payload): array
{
    $payload = trim($payload);
    foreach ([' | ', ' :: ', ' - '] as $separator) {
        if (str_contains($payload, $separator)) {
            [$title, $content] = explode($separator, $payload, 2);
            return [trim($title), trim($content)];
        }
    }

    return ['', $payload];
}

function loona_ai_make_knowledge_title(string $content): string
{
    $content = trim(preg_replace('/\s+/u', ' ', $content) ?? $content);
    if (mb_strlen($content, 'UTF-8') <= 70) {
        return $content;
    }

    return rtrim(mb_substr($content, 0, 67, 'UTF-8'), " \t\n\r\0\x0B.,;:") . '...';
}

function loona_ai_delete_knowledge(?mysqli $db, int $factId): string
{
    if (!$db || $factId <= 0) {
        return 'Indica um número de facto válido. Exemplo: apaga facto 3';
    }

    try {
        $stmt = $db->prepare('UPDATE ia_knowledge SET ativo = 0 WHERE id_facto = ?');
        $stmt->bind_param('i', $factId);
        $stmt->execute();
        return $stmt->affected_rows > 0
            ? 'Facto #' . $factId . ' desativado.'
            : 'Não encontrei um facto ativo com esse número.';
    } catch (Throwable) {
        return 'Não consegui apagar esse facto agora.';
    }
}

function loona_ai_list_knowledge(?mysqli $db): string
{
    if (!$db) {
        return 'Não consegui aceder à memória da Loona.';
    }

    try {
        $result = $db->query(
            'SELECT id_facto, titulo, atualizado_em
             FROM ia_knowledge
             WHERE ativo = 1
             ORDER BY id_facto DESC
             LIMIT 12'
        );
        if (!$result || $result->num_rows === 0) {
            return 'Ainda não há factos livres guardados.';
        }

        $lines = ['Factos ativos na memória da Loona:'];
        while ($row = $result->fetch_assoc()) {
            $lines[] = '#' . (int) $row['id_facto'] . ' - ' . (string) $row['titulo'];
        }

        return implode("\n", $lines);
    } catch (Throwable) {
        return 'Não consegui listar os factos agora.';
    }
}

function loona_ai_find_knowledge(?mysqli $db, array $ctx, int $limit = 3): array
{
    loona_ai_bootstrap_learning($db);
    if (!$db || $ctx['content_tokens'] === []) {
        return [];
    }

    $facts = [];
    $requested = loona_ai_knowledge_requested($ctx);

    try {
        $result = $db->query(
            'SELECT id_facto, titulo, conteudo, conteudo_norm, tags, vezes_usado
             FROM ia_knowledge
             WHERE ativo = 1
             ORDER BY atualizado_em DESC
             LIMIT 500'
        );
        if (!$result) {
            return [];
        }

        while ($row = $result->fetch_assoc()) {
            $factNorm = (string) ($row['conteudo_norm'] ?? '');
            $tagText = str_replace(',', ' ', (string) ($row['tags'] ?? ''));
            $factTokens = loona_ai_content_tokens(loona_ai_tokens($factNorm . ' ' . loona_ai_normalize($tagText)));
            $similarity = loona_ai_phrase_similarity($ctx['norm'], $ctx['content_tokens'], $factNorm, $factTokens);

            $tagHits = 0;
            foreach (array_unique(explode(',', (string) ($row['tags'] ?? ''))) as $tag) {
                $tag = trim($tag);
                if ($tag !== '' && in_array($tag, $ctx['content_tokens'], true)) {
                    $tagHits++;
                }
            }

            $score = (int) round(($similarity * 82) + min(16, $tagHits * 4));
            $threshold = $requested ? 16 : 27;
            if ($score < $threshold) {
                continue;
            }

            $facts[] = [
                'id' => (int) $row['id_facto'],
                'title' => (string) $row['titulo'],
                'content' => (string) $row['conteudo'],
                'score' => min(100, $score),
            ];
        }
    } catch (Throwable) {
        return [];
    }

    usort($facts, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);
    $facts = array_slice($facts, 0, max(1, min(5, $limit)));
    loona_ai_mark_knowledge_used($db, $facts);

    return $facts;
}

function loona_ai_knowledge_requested(array $ctx): bool
{
    return loona_ai_norm_contains_any($ctx['norm'], [
        'facto', 'factos', 'memoria', 'memória', 'aprendeste', 'aprendido',
        'o que sabes', 'sabes alguma coisa', 'diz me sobre', 'explica isto',
    ]);
}

function loona_ai_mark_knowledge_used(?mysqli $db, array $facts): void
{
    if (!$db || $facts === []) {
        return;
    }

    $ids = [];
    foreach ($facts as $fact) {
        $id = (int) ($fact['id'] ?? 0);
        if ($id > 0) {
            $ids[] = $id;
        }
    }
    if ($ids === []) {
        return;
    }

    try {
        $idSql = implode(',', array_map('intval', array_unique($ids)));
        $db->query('UPDATE ia_knowledge SET vezes_usado = vezes_usado + 1 WHERE id_facto IN (' . $idSql . ')');
    } catch (Throwable) {
        // Uso da memoria nao deve bloquear a resposta.
    }
}

function loona_ai_context(string $message, array $history, ?array $user): array
{
    $norm = loona_ai_normalize($message);
    $tokens = loona_ai_tokens($norm);
    $contentTokens = loona_ai_content_tokens($tokens);

    return [
        'raw' => $message,
        'norm' => $norm,
        'tokens' => $tokens,
        'content_tokens' => $contentTokens,
        'history' => $history,
        'user' => $user,
        'tone' => loona_ai_detect_tone($message, $norm, $tokens),
        'entities' => loona_ai_extract_entities($norm, $tokens, $contentTokens),
    ];
}

function loona_ai_normalize(string $value): string
{
    $value = mb_strtolower($value, 'UTF-8');
    $transliterated = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
    if (is_string($transliterated) && $transliterated !== '') {
        $value = $transliterated;
    }

    $value = strtr($value, [
        '’' => "'",
        '‘' => "'",
        '`' => "'",
    ]);
    $value = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $value) ?? $value;
    $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

    return trim($value);
}

function loona_ai_tokens(string $norm): array
{
    if ($norm === '') {
        return [];
    }

    return array_values(array_filter(
        preg_split('/\s+/u', $norm) ?: [],
        static fn(string $token): bool => $token !== ''
    ));
}

function loona_ai_content_tokens(array $tokens): array
{
    $stop = array_flip([
        'a', 'o', 'os', 'as', 'um', 'uma', 'uns', 'umas', 'de', 'do', 'da', 'dos', 'das',
        'e', 'ou', 'em', 'no', 'na', 'nos', 'nas', 'para', 'por', 'com', 'sem', 'ao', 'aos',
        'que', 'qual', 'quais', 'quem', 'onde', 'como', 'quando', 'porque', 'porquê',
        'eu', 'tu', 'ele', 'ela', 'eles', 'elas', 'me', 'te', 'se', 'lhe', 'lhes',
        'meu', 'minha', 'meus', 'minhas', 'teu', 'tua', 'teus', 'tuas',
        'isto', 'isso', 'aquilo', 'este', 'esta', 'esse', 'essa', 'aquele', 'aquela',
        'da', 'dar', 'ter', 'tenho', 'tenha', 'tem', 'ser', 'sou', 'e', 'esta', 'estou',
    ]);

    $filtered = [];
    foreach ($tokens as $token) {
        if (isset($stop[$token]) || mb_strlen($token, 'UTF-8') < 2) {
            continue;
        }
        $filtered[] = $token;
    }

    return array_values(array_unique($filtered));
}

function loona_ai_extract_entities(string $norm, array $tokens, array $contentTokens): array
{
    $paymentMethod = '';
    foreach ([
        'mb way' => 'mbway',
        'mbway' => 'mbway',
        'paypal' => 'paypal',
        'multibanco' => 'multibanco',
        'referencia' => 'multibanco',
        'referencia multibanco' => 'multibanco',
        'cartao' => 'cartao',
        'cartao de credito' => 'cartao',
        'cartao de debito' => 'cartao',
        'skrill' => 'skrill',
        'paysafe' => 'paysafe',
        'cripto' => 'cripto',
        'bitcoin' => 'cripto',
    ] as $needle => $value) {
        if (loona_ai_contains_phrase($norm, $needle, $tokens)) {
            $paymentMethod = $value;
            break;
        }
    }

    return [
        'payment_method' => $paymentMethod,
        'wants_steps' => loona_ai_contains_phrase_any($norm, [
            'passo a passo',
            'explica melhor',
            'explica tudo',
            'por onde comeco',
            'por onde comecar',
        ], $tokens),
        'mentions_seller' => loona_ai_contains_phrase_any($norm, [
            'vendedor',
            'comprador',
            'produto',
            'anuncio',
        ], $tokens),
        'content_count' => count($contentTokens),
    ];
}

function loona_ai_detect_tone(string $raw, string $norm, array $tokens): array
{
    $tokenCount = count($tokens);
    $has = static fn(array $needles): bool => loona_ai_norm_contains_any($norm, $needles);

    $frustrated = $has([
        'nao consigo', 'nao da', 'nao funciona', 'erro', 'falha', 'bug', 'travou',
        'bloqueou', 'problema', 'perdi', 'desapareceu', 'chateado', 'chateada',
    ]);

    $urgent = $has(['urgente', 'rapido', 'rápido', 'agora', 'ja', 'já', 'preciso muito'])
        || substr_count($raw, '!') >= 2;

    $formal = $has(['poderia', 'podia', 'gostaria', 'agradecia', 'por favor', 'obrigado', 'obrigada']);
    $casual = $has(['mano', 'bro', 'tipo', 'ya', 'yah', 'fixe', 'bue', 'bué', 'lol', 'pls', 'pfv', 'tranquilo']);
    $detailed = $has(['passo a passo', 'explica melhor', 'explica tudo', 'detalhe', 'detalhado', 'completo']);
    $brief = $tokenCount <= 5 || $has(['resumo', 'curto', 'simples', 'direto', 'directo']);

    return [
        'frustrated' => $frustrated,
        'urgent' => $urgent,
        'formal' => $formal && !$casual,
        'casual' => $casual,
        'detailed' => $detailed,
        'brief' => $brief && !$detailed,
        'question' => str_contains($raw, '?') || $has(['como', 'onde', 'quando', 'porque', 'porquê', 'qual']),
    ];
}

function loona_ai_small_talk(array $ctx): ?string
{
    $norm = $ctx['norm'];
    $tokens = $ctx['tokens'];
    $tone = $ctx['tone'];
    $short = count($tokens) <= 7;

    if (
        $short
        && loona_ai_contains_phrase_any($norm, ['ola', 'oi', 'boas', 'bom dia', 'boa tarde', 'boa noite', 'hello', 'hi'], $tokens)
        && count($ctx['content_tokens']) <= 1
    ) {
        $name = loona_ai_first_name($ctx['user']);
        $hello = $name ? "Ola, {$name}." : 'Ola.';
        return $hello . ' Sou a assistente da Loona. Posso ajudar com compras, vendas, propostas, pagamentos, mensagens, perfil, feed e seguranca.';
    }

    if ($short && loona_ai_contains_phrase_any($norm, ['obrigado', 'obrigada', 'obg', 'thanks', 'thx', 'valeu'], $tokens)) {
        return $tone['casual']
            ? 'Tranquilo. Se precisares de outra coisa na Loona, manda a pergunta.'
            : 'De nada. Se precisares de mais alguma coisa na Loona, pergunta a vontade.';
    }

    if ($short && loona_ai_contains_phrase_any($norm, ['xau', 'tchau', 'adeus', 'ate logo', 'bye'], $tokens)) {
        return 'Ate logo. Quando precisares de ajuda na Loona, estou por aqui.';
    }

    if ((bool) preg_match('/\b(quem es|o que es|quem e a loona)\b/u', $norm)) {
        return 'Sou a assistente da Loona. O meu foco e ajudar-te a usar a plataforma: vender, comprar, negociar, pagar, acompanhar encomendas, gerir perfil e resolver duvidas comuns.';
    }

    return null;
}

function loona_ai_project_info_answer(array $ctx): ?string
{
    $norm = $ctx['norm'];
    $tokens = $ctx['tokens'];

    if ((bool) preg_match('/\b(quem criou a loona|quem fez a loona|quem desenvolveu a loona|autor da loona)\b/u', $norm)) {
        return 'A Loona foi desenvolvida como projeto PAP por Tome Fonseca Garrido. E um marketplace escolar focado em compra e venda entre utilizadores.';
    }

    if ((bool) preg_match('/\b(o que e a loona|o que e loona|como funciona a loona|explica a loona)\b/u', $norm)) {
        return 'A Loona e um marketplace C2C de moda. Os utilizadores podem criar conta, publicar produtos, falar por chat, enviar propostas, acompanhar compras e personalizar o feed Para ti.';
    }

    return null;
}

function loona_ai_intents(): array
{
    static $intents = null;
    if ($intents !== null) {
        return $intents;
    }

    $intents = [
        'comprar' => [
            'title' => 'Comprar',
            'strong' => ['comprar', 'compra', 'adquirir', 'quero isto', 'ficar com produto', 'finalizar compra', 'checkout'],
            'keywords' => ['produto', 'comprador', 'preco', 'preço', 'encomendar', 'reservar', 'carrinho', 'pagar depois'],
            'patterns' => [
                '/\b(como|quero|posso|consigo).{0,35}(comprar|adquirir|encomendar|ficar com)\b/u',
                '/\b(comprar|compra).{0,30}(produto|artigo|peca|peça)\b/u',
            ],
            'brief' => 'Para comprar, abre o produto, fala com o vendedor e combina a compra pelo chat. Se houver proposta aceite, avanças para o pagamento e depois acompanhas o estado da encomenda.',
            'steps' => [
                'Abre a página do produto que queres.',
                'Clica em Contactar para abrir a conversa com o vendedor.',
                'Envia mensagem ou proposta de preço.',
                'Quando a proposta for aceite, faz o pagamento dentro do prazo.',
                'Acompanha o estado da encomenda até ficar concluída.',
            ],
            'links' => ['/PAP/catalogo.php', '/PAP/mensagens.php'],
            'next' => 'Também posso explicar propostas, pagamentos ou envios.',
        ],
        'vender' => [
            'title' => 'Vender',
            'strong' => ['vender', 'publicar', 'anunciar', 'por a venda', 'pôr a venda', 'criar anuncio', 'criar anúncio'],
            'keywords' => ['venda', 'meter', 'produto', 'roupa', 'peca', 'peça', 'drip', 'fotos', 'preco', 'preço', 'categoria', 'marca', 'condicao', 'condição'],
            'patterns' => [
                '/\b(como|quero|posso|consigo).{0,35}(vender|publicar|anunciar)\b/u',
                '/\b(meter|por|pôr|colocar).{0,25}(produto|peca|peça|roupa).{0,25}(venda|vender)\b/u',
            ],
            'brief' => 'Para vender, vai a Vender, cria o anúncio com título, descrição, preço, condição, categoria e fotos. Depois o produto aparece no catálogo e pode entrar no feed.',
            'steps' => [
                'Abre /PAP/sell.php.',
                'Escreve um título claro e uma descrição honesta.',
                'Define preço, moeda, condição, categoria e marca se existir.',
                'Adiciona boas fotos do produto.',
                'Guarda o anúncio e responde aos interessados nas mensagens.',
            ],
            'links' => ['/PAP/sell.php'],
            'next' => 'Se quiseres vender melhor, pergunta-me como escrever uma boa descrição.',
        ],
        'editar_anuncio' => [
            'title' => 'Editar anúncio',
            'strong' => ['editar anuncio', 'editar anúncio', 'alterar produto', 'apagar produto', 'remover anuncio', 'remover anúncio'],
            'keywords' => ['produto', 'preco', 'preço', 'fotos', 'descricao', 'descrição', 'estado anuncio', 'ativo', 'vendido'],
            'patterns' => [
                '/\b(editar|alterar|mudar|apagar|remover).{0,35}(produto|anuncio|anúncio)\b/u',
            ],
            'brief' => 'Para mexer num anúncio teu, entra no produto ou na tua área de perfil e procura a ação de editar/remover. Só deves apagar se ainda não houver compra ou proposta relevante associada.',
            'steps' => [
                'Abre o teu perfil ou a página do produto.',
                'Confirma que o produto é teu.',
                'Usa a opção de editar para corrigir dados ou fotos.',
                'Se já foi vendido, prefere mudar o estado em vez de recriar o anúncio.',
            ],
            'links' => ['/PAP/perfil.php'],
            'next' => 'Posso ajudar-te a decidir se deves editar, pausar ou marcar como vendido.',
        ],
        'proposta' => [
            'title' => 'Propostas',
            'strong' => ['proposta', 'propostas', 'propor', 'oferta', 'negociar', 'baixar preco', 'baixar preço', 'desconto', 'contra proposta'],
            'keywords' => ['aceitar', 'recusar', 'vendedor', 'comprador', 'preco', 'preço', 'chat', 'mensagens', '48h', 'valor', 'ver propostas'],
            'patterns' => [
                '/\b(como|onde|quero|posso|consigo).{0,40}(proposta|oferta|negociar|desconto)\b/u',
                '/\b(proposta|oferta).{0,35}(aceite|aceita|recusada|responder|mandar|enviar)\b/u',
                '/\b(vendedor|comprador).{0,35}(aceitar|recusar).{0,25}(proposta|oferta)\b/u',
                '/\b(como|onde).{0,25}(ver|vejo|abrir).{0,20}(proposta|propostas|oferta)\b/u',
            ],
            'brief' => 'As propostas são feitas dentro da conversa do produto. O comprador envia um valor, o vendedor aceita ou recusa, e se aceitar o comprador tem 48h para pagar.',
            'steps' => [
                'Abre o produto e clica em Contactar.',
                'No chat, usa a opção de proposta.',
                'Escreve o valor que queres oferecer.',
                'Espera pela resposta do vendedor.',
                'Se for aceite, paga dentro das 48h.',
            ],
            'links' => ['/PAP/mensagens.php'],
            'next' => 'Também posso explicar o que acontece depois de uma proposta aceite.',
        ],
        'prazo_48h' => [
            'title' => 'Prazo de 48h',
            'strong' => ['48h', '48 horas', 'prazo', 'timer', 'expira', 'expirou', 'tempo para pagar'],
            'keywords' => ['proposta', 'aceite', 'pagamento', 'pagar', 'limite', 'automaticamente', 'cancelar'],
            'patterns' => [
                '/\b(48h|48 horas|prazo|timer|expira|expirou)\b/u',
                '/\bquanto tempo.{0,35}(pagar|pagamento|proposta)\b/u',
            ],
            'brief' => 'Quando uma proposta é aceite, o comprador tem 48h para concluir o pagamento. Se o pagamento não for feito dentro desse período, a proposta expira.',
            'steps' => [
                'Conta o prazo a partir do momento em que o vendedor aceita.',
                'Vai à página da proposta aceite.',
                'Escolhe o método de pagamento.',
                'Conclui antes do timer chegar ao fim.',
            ],
            'links' => ['/PAP/mensagens.php'],
            'next' => 'Se o teu problema for no pagamento, diz-me qual método estás a usar.',
        ],
        'pagamento' => [
            'title' => 'Pagamentos',
            'strong' => ['pagamento', 'pagar', 'paypal', 'mb way', 'mbway', 'multibanco', 'cartao', 'cartão', 'skrill', 'paysafe', 'cripto', 'bitcoin'],
            'keywords' => ['metodo', 'método', 'metodos', 'métodos', 'referencia', 'referência', 'proposta aceite', '48h', 'valor', 'total'],
            'patterns' => [
                '/\b(como|onde|quando|posso|consigo).{0,35}(pagar|pagamento)\b/u',
                '/\b(metodo|método|metodos|métodos).{0,25}(pagamento|pagar)\b/u',
            ],
            'brief' => 'Depois de uma proposta aceite, podes pagar por PayPal, Cartão, MB Way, Referência Multibanco, Skrill, Paysafe ou Criptomoeda. O pagamento deve ser feito dentro das 48h.',
            'steps' => [
                'Abre a proposta aceite.',
                'Escolhe o método de pagamento.',
                'Confirma os dados e o valor.',
                'Submete o pagamento.',
                'Depois disso a encomenda passa para o estado pago.',
            ],
            'links' => ['/PAP/mensagens.php'],
            'next' => 'Se estás a receber erro, diz o método e a mensagem que aparece.',
        ],
        'erro_pagamento' => [
            'title' => 'Erro no pagamento',
            'strong' => ['nao consigo pagar', 'não consigo pagar', 'erro pagamento', 'pagamento falhou', 'falha no pagamento', 'nao da para pagar', 'não dá para pagar'],
            'keywords' => ['erro', 'falha', 'bloqueado', 'bloqueou', 'cartao recusado', 'cartão recusado', 'mbway', 'paypal', 'multibanco', 'referencia', 'referência'],
            'patterns' => [
                '/\b(nao|não|n).{0,15}(consigo|da|dá).{0,25}(pagar|pagamento)\b/u',
                '/\b(erro|falha|problema).{0,35}(pagamento|pagar|mbway|paypal|cartao|cartão|multibanco)\b/u',
            ],
            'brief' => 'Se o pagamento falha, confirma primeiro se a proposta ainda está dentro das 48h, se o valor está correto e se o método escolhido tem dados válidos. Depois tenta atualizar a página e repetir.',
            'steps' => [
                'Confirma se o timer da proposta ainda não expirou.',
                'Verifica se o método de pagamento foi preenchido corretamente.',
                'Tenta outro método se o erro continuar.',
                'Guarda a mensagem de erro para conseguires explicar o problema.',
                'Se nada resultar, volta ao chat com o vendedor antes de expirar o prazo.',
            ],
            'links' => ['/PAP/mensagens.php'],
            'next' => 'Diz-me o método usado e a frase exata do erro para eu afinar a resposta.',
        ],
        'envio' => [
            'title' => 'Envios',
            'strong' => ['envio', 'enviar', 'entrega', 'transportadora', 'portes', 'morada', 'moradas'],
            'keywords' => ['comprador', 'vendedor', 'combinar', 'chat', 'estado', 'encomenda', 'preparacao', 'preparação', 'enviada'],
            'patterns' => [
                '/\b(como|quem|onde).{0,35}(envia|enviar|envio|entrega|transportadora)\b/u',
                '/\b(portes|morada|moradas).{0,35}(produto|encomenda|envio)\b/u',
            ],
            'brief' => 'O envio é combinado entre comprador e vendedor pelo chat. A Loona regista o estado da encomenda, mas os detalhes práticos como transportadora e entrega devem ficar claros na conversa.',
            'steps' => [
                'Combina a transportadora e a morada no chat.',
                'Espera o vendedor preparar e enviar.',
                'Acompanha o estado da encomenda.',
                'Quando receberes, confirma se está tudo certo.',
            ],
            'links' => ['/PAP/mensagens.php'],
            'next' => 'Posso explicar também os estados da encomenda.',
        ],
        'encomenda' => [
            'title' => 'Encomendas',
            'strong' => ['encomenda', 'encomendas', 'pedido', 'pedidos', 'estado encomenda', 'estado do pedido'],
            'keywords' => ['pendente', 'paga', 'preparacao', 'preparação', 'enviada', 'concluida', 'concluída', 'cancelada', 'reembolso'],
            'patterns' => [
                '/\b(onde|como).{0,35}(ver|acompanhar|consultar).{0,35}(encomenda|pedido)\b/u',
                '/\b(estado|situacao|situação).{0,35}(encomenda|pedido)\b/u',
            ],
            'brief' => 'As encomendas podem passar por pendente, paga, em preparação, enviada e concluída. Também podem existir cancelamentos ou reembolsos, conforme o caso.',
            'steps' => [
                'Procura a encomenda associada à proposta ou compra.',
                'Confirma o estado atual.',
                'Se estiver paga, aguarda preparação/envio.',
                'Se houver problema, fala com o vendedor pelo chat.',
            ],
            'links' => ['/PAP/mensagens.php'],
            'next' => 'Se me disseres o estado que aparece, explico o que significa.',
        ],
        'mensagens' => [
            'title' => 'Mensagens',
            'strong' => ['mensagem', 'mensagens', 'chat', 'conversa', 'falo com vendedor', 'falar com vendedor', 'contacto vendedor', 'contactar vendedor', 'inbox'],
            'keywords' => ['produto', 'proposta', 'vendedor', 'comprador', 'nao aparece', 'não aparece', 'nao recebo', 'não recebo'],
            'patterns' => [
                '/\b(como|onde|quero|posso).{0,35}(falar|contactar|mandar mensagem|enviar mensagem)\b/u',
                '/\b(chat|conversa|mensagens).{0,35}(vendedor|comprador|produto)\b/u',
            ],
            'brief' => 'As mensagens juntam as tuas conversas com compradores e vendedores. Quando contactas a partir de um produto, esse produto fica como contexto da conversa.',
            'steps' => [
                'Abre /PAP/mensagens.php.',
                'Escolhe a conversa na lista.',
                'Escreve a mensagem ou usa as ações de proposta quando existirem.',
                'Verifica as notificações se estiveres à espera de resposta.',
            ],
            'links' => ['/PAP/mensagens.php'],
            'next' => 'Também posso ajudar se uma conversa não aparece.',
        ],
        'favoritos' => [
            'title' => 'Favoritos',
            'strong' => ['favorito', 'favoritos', 'gostar', 'like', 'coracao', 'coração', 'interessou', 'guardar produto'],
            'keywords' => ['produto', 'perfil', 'feed', 'catalogo', 'catálogo', 'vendedor'],
            'patterns' => [
                '/\b(como|onde|quero|posso).{0,35}(favorito|guardar|gostar|like)\b/u',
                '/\b(coracao|coração|interessou).{0,35}(produto|perfil)\b/u',
            ],
            'brief' => 'Clica no coração de um produto para o guardar nos favoritos. Os favoritos aparecem no teu perfil, na área Interessou.',
            'steps' => [
                'Abre o produto, catálogo ou feed.',
                'Clica no coração.',
                'Vai ao teu perfil para rever os produtos guardados.',
            ],
            'links' => ['/PAP/pages/favoritos.php', '/PAP/catalogo.php'],
            'next' => 'Pergunta-me também como funciona o feed Para ti.',
        ],
        'feed' => [
            'title' => 'Feed Para ti',
            'strong' => ['feed', 'para ti', 'recomendacao', 'recomendação', 'recomendacoes', 'recomendações', 'personalizado'],
            'keywords' => ['preferencias', 'preferências', 'interesses', 'estilo', 'genero', 'género', 'tamanho', 'moeda', 'produtos'],
            'patterns' => [
                '/\b(feed|para ti).{0,35}(funciona|recomenda|personaliza|produtos)\b/u',
                '/\b(como|porque|porquê).{0,35}(recomendacoes|recomendações|recomenda)\b/u',
            ],
            'brief' => 'O feed Para ti usa as tuas preferências, interesses, estilo, género, moeda e atividade para ordenar produtos mais relevantes para ti.',
            'steps' => [
                'Vai ao teu perfil.',
                'Abre a área de Preferências.',
                'Define interesses, estilo, tamanhos e moeda.',
                'Volta ao feed para veres recomendações mais ajustadas.',
            ],
            'links' => ['/PAP/feed.php', '/PAP/perfil.php'],
            'next' => 'Quanto melhores forem as preferências, melhores ficam as recomendações.',
        ],
        'preferencias' => [
            'title' => 'Preferências',
            'strong' => ['preferencias', 'preferências', 'interesses', 'estilo', 'genero', 'género', 'tamanhos', 'moeda preferida'],
            'keywords' => ['perfil', 'feed', 'para ti', 'calcas', 'calças', 'camisola', 'sapatos', 'idioma', 'lingua', 'língua'],
            'patterns' => [
                '/\b(editar|mudar|definir|alterar).{0,35}(preferencias|preferências|interesses|estilo|tamanhos|moeda)\b/u',
            ],
            'brief' => 'As preferências ficam no teu perfil e ajudam o feed a perceber melhor o que te interessa: estilo, tamanhos, género, moeda e interesses.',
            'steps' => [
                'Abre o teu perfil.',
                'Vai à secção Preferências.',
                'Atualiza os campos que fazem sentido para ti.',
                'Guarda e volta ao feed Para ti.',
            ],
            'links' => ['/PAP/perfil.php'],
            'next' => 'Posso sugerir que preferências preencher para melhorar o feed.',
        ],
        'perfil' => [
            'title' => 'Perfil',
            'strong' => ['perfil', 'bio', 'foto perfil', 'foto de perfil', 'mudar foto', 'trocar foto', 'username', 'nome de utilizador', 'conta'],
            'keywords' => ['editar', 'alterar', 'mudo foto', 'foto', 'preferencias', 'preferências', 'avaliacoes', 'avaliações', 'produtos', 'estatisticas', 'estatísticas'],
            'patterns' => [
                '/\b(editar|alterar|mudar).{0,35}(perfil|bio|foto|username|nome)\b/u',
                '/\b(como|onde|posso|quero).{0,25}(mudar|trocar|editar|alterar).{0,20}(foto|bio|perfil|username|nome)\b/u',
                '/\b(onde|como).{0,35}(ver|abrir).{0,25}(perfil|conta)\b/u',
            ],
            'brief' => 'No perfil podes gerir dados públicos, foto, bio, preferências, produtos, favoritos e avaliações.',
            'steps' => [
                'Abre /PAP/perfil.php.',
                'Escolhe a área que queres alterar.',
                'Atualiza os campos.',
                'Guarda as alterações.',
            ],
            'links' => ['/PAP/perfil.php'],
            'next' => 'Se estás a tentar mudar algo específico, diz-me qual campo.',
        ],
        'avaliacoes' => [
            'title' => 'Avaliações',
            'strong' => ['avaliar', 'avaliacao', 'avaliação', 'avaliacoes', 'avaliações', 'review', 'estrelas', 'feedback'],
            'keywords' => ['vendedor', 'comprador', 'trust score', 'confianca', 'confiança', 'perfil', 'compra concluida', 'compra concluída'],
            'patterns' => [
                '/\b(como|quando|onde|posso).{0,35}(avaliar|avaliacao|avaliação|estrelas|feedback)\b/u',
                '/\b(trust score|confianca|confiança).{0,35}(vendedor|perfil|estrelas)\b/u',
            ],
            'brief' => 'Só podes avaliar um vendedor depois de uma compra válida. A avaliação aparece no perfil e contribui para o trust score.',
            'steps' => [
                'Abre o perfil do vendedor.',
                'Vai à secção Avaliações.',
                'Se fores elegível, aparece o formulário.',
                'Escolhe estrelas e escreve feedback honesto.',
            ],
            'links' => ['/PAP/perfil.php'],
            'next' => 'Também posso explicar níveis e confiança do vendedor.',
        ],
        'seguidores' => [
            'title' => 'Seguidores',
            'strong' => ['seguir', 'sigo', 'seguir alguem', 'seguidores', 'seguidor', 'follow', 'unfollow', 'deixar de seguir'],
            'keywords' => ['perfil', 'utilizador', 'estatisticas', 'estatísticas', 'amigo', 'amizade', 'seguir pessoa'],
            'patterns' => [
                '/\b(como|onde|posso).{0,35}(seguir|deixar de seguir|follow|unfollow)\b/u',
                '/\b(como|onde|posso|quero).{0,20}(sigo|seguir).{0,20}(alguem|alguém|pessoa|utilizador)\b/u',
            ],
            'brief' => 'Seguir é unidirecional: podes seguir alguém sem serem amigos. O botão fica no perfil da pessoa e os seguidores contam para as estatísticas.',
            'steps' => [
                'Abre o perfil do utilizador.',
                'Clica em Seguir.',
                'Para parar, volta ao perfil e remove o seguimento.',
            ],
            'links' => ['/PAP/perfil.php'],
            'next' => 'Se queres relação mútua, isso é amizade, não seguir.',
        ],
        'amigos' => [
            'title' => 'Amigos',
            'strong' => ['amigo', 'amigos', 'amizade', 'pedido amizade', 'pedido de amizade', 'adicionar amigo'],
            'keywords' => ['aceitar', 'recusar', 'pendente', 'recebido', 'enviado', 'perfil'],
            'patterns' => [
                '/\b(como|onde|posso).{0,35}(adicionar|aceitar|recusar|remover).{0,25}(amigo|amizade)\b/u',
                '/\b(pedido|pedidos).{0,25}(amizade|amigo)\b/u',
            ],
            'brief' => 'Amizade é uma ligação mútua. Podes enviar, aceitar, recusar e gerir pedidos na página Amigos.',
            'steps' => [
                'Abre /PAP/amigos.php.',
                'Vê pedidos recebidos e enviados.',
                'Aceita, recusa ou remove conforme precisares.',
                'Também podes iniciar pelo perfil de outro utilizador.',
            ],
            'links' => ['/PAP/amigos.php'],
            'next' => 'Se a tua dúvida for só seguir alguém, isso é separado dos amigos.',
        ],
        'notificacoes' => [
            'title' => 'Notificações',
            'strong' => ['notificacao', 'notificação', 'notificacoes', 'notificações', 'alerta', 'avisos'],
            'keywords' => ['mensagem', 'proposta', 'pagamento', 'encomenda', 'lida', 'nao aparece', 'não aparece'],
            'patterns' => [
                '/\b(notificacao|notificação|notificacoes|notificações|alerta).{0,35}(mensagem|proposta|pagamento|encomenda|aparece)\b/u',
            ],
            'brief' => 'As notificações avisam sobre mensagens, propostas, pagamentos, encomendas e eventos importantes. Se algo não aparecer, confirma também a página de mensagens.',
            'steps' => [
                'Vê o ícone de notificações no topo.',
                'Abre mensagens se o aviso for de conversa.',
                'Atualiza a página se o contador parecer preso.',
            ],
            'links' => ['/PAP/notificacoes.php', '/PAP/mensagens.php'],
            'next' => 'Diz-me que aviso esperavas receber e em que página estavas.',
        ],
        'seguranca' => [
            'title' => 'Segurança e denúncias',
            'strong' => ['denunciar', 'denuncia', 'denúncia', 'burla', 'fraude', 'suspeito', 'seguranca', 'segurança', 'moderacao', 'moderação'],
            'keywords' => ['produto', 'utilizador', 'admin', 'vendedor', 'comprador', 'mensagem', 'conta falsa', 'spam'],
            'patterns' => [
                '/\b(como|onde|quero|posso).{0,35}(denunciar|reportar)\b/u',
                '/\b(burla|fraude|suspeito|spam|conta falsa).{0,35}(produto|utilizador|vendedor|comprador)\b/u',
            ],
            'brief' => 'Se vires algo suspeito, denuncia a partir da página do produto ou junta provas na conversa. A moderação/admin pode analisar casos de abuso.',
            'steps' => [
                'Não concluas pagamentos fora do fluxo combinado.',
                'Guarda mensagens ou dados relevantes.',
                'Usa a opção de denunciar quando existir.',
                'Evita partilhar dados sensíveis no chat.',
            ],
            'links' => ['/PAP/catalogo.php'],
            'next' => 'Se for urgente, explica o que aconteceu sem partilhar dados privados.',
        ],
        'login_conta' => [
            'title' => 'Conta e login',
            'strong' => ['login', 'entrar', 'entro', 'aceder', 'acesso', 'iniciar sessao', 'iniciar sessão', 'signup', 'registar', 'criar conta', 'logout', 'sair'],
            'keywords' => ['email', 'password', 'palavra passe', 'senha', 'conta', 'utilizador', 'username'],
            'patterns' => [
                '/\b(como|onde|posso).{0,35}(entrar|login|registar|criar conta|sair|logout)\b/u',
                '/\b(onde).{0,15}(entro|entrar|login|aceder)\b/u',
                '/\b(nao|não).{0,20}(consigo).{0,25}(entrar|login|registar)\b/u',
            ],
            'brief' => 'Para entrar usa a página de login. Para criar conta usa o registo. Se já estás dentro, podes sair pelo menu da conta.',
            'steps' => [
                'Para entrar: abre /PAP/login.php.',
                'Para criar conta: abre /PAP/signup.php.',
                'Confirma email e palavra-passe.',
                'Depois de entrar, o menu mostra as áreas privadas.',
            ],
            'links' => ['/PAP/login.php', '/PAP/signup.php'],
            'next' => 'Se aparece erro, diz-me exatamente a mensagem.',
        ],
        'niveis' => [
            'title' => 'Níveis e confiança',
            'strong' => ['nivel', 'nível', 'level', 'badge', 'badges', 'trust score', 'confianca', 'confiança', 'reputacao', 'reputação'],
            'keywords' => ['vendas', 'avaliacoes', 'avaliações', 'estrelas', 'perfil', 'vendedor'],
            'patterns' => [
                '/\b(nivel|nível|badge|trust score|confianca|confiança|reputacao|reputação).{0,35}(funciona|vendedor|perfil)\b/u',
            ],
            'brief' => 'A Loona usa níveis ligados a vendas concluídas e confiança ligada às avaliações. Quanto melhor for o histórico do vendedor, mais forte fica a reputação no perfil.',
            'steps' => [
                'Vendas concluídas ajudam a subir de nível.',
                'Avaliações com estrelas alimentam o trust score.',
                'O perfil mostra sinais de reputação para compradores.',
            ],
            'links' => ['/PAP/perfil.php'],
            'next' => 'Posso explicar como melhorar a reputação de vendedor.',
        ],
        'admin' => [
            'title' => 'Administração',
            'strong' => ['admin', 'administrador', 'backoffice', 'tabelas', 'base de dados', 'diagrama er', 'moderar utilizadores'],
            'keywords' => ['roles', 'utilizadores', 'moderacao', 'moderação', 'denuncias', 'denúncias', 'gestao', 'gestão'],
            'patterns' => [
                '/\b(admin|administrador|backoffice).{0,35}(utilizadores|tabelas|base de dados|denuncias|denúncias)\b/u',
            ],
            'brief' => 'A área de administração serve para gerir utilizadores, consultar tabelas e apoiar moderação. Só contas com permissões de staff devem aceder.',
            'steps' => [
                'Entra com uma conta autorizada.',
                'Abre /PAP/admin/.',
                'Escolhe a área: utilizadores, tabelas ou moderação.',
            ],
            'links' => ['/PAP/admin/'],
            'next' => 'Se não tens permissão, é esperado que a área fique bloqueada.',
        ],
        'reembolso_cancelamento' => [
            'title' => 'Cancelamentos e reembolsos',
            'strong' => ['cancelar', 'cancelamento', 'reembolso', 'devolver dinheiro', 'devolucao', 'devolução'],
            'keywords' => ['encomenda', 'pedido', 'pagamento', 'vendedor', 'comprador', 'problema', 'produto'],
            'patterns' => [
                '/\b(como|quero|posso).{0,35}(cancelar|reembolso|devolver|devolucao|devolução)\b/u',
                '/\b(cancelar|reembolso).{0,35}(encomenda|pedido|pagamento|compra)\b/u',
            ],
            'brief' => 'Cancelamentos e reembolsos dependem do estado da encomenda e do acordo entre comprador e vendedor. Se já houve pagamento, guarda tudo no chat.',
            'steps' => [
                'Confirma o estado da encomenda.',
                'Fala com a outra pessoa pelo chat.',
                'Guarda prova do problema.',
                'Se for caso suspeito, denuncia para moderação.',
            ],
            'links' => ['/PAP/mensagens.php'],
            'next' => 'Diz-me o estado da encomenda para eu orientar melhor.',
        ],
        'ajuda' => [
            'title' => 'Ajuda geral',
            'generic' => true,
            'strong' => ['ajuda', 'help', 'duvida', 'dúvida', 'como funciona', 'o que posso perguntar'],
            'keywords' => ['loona', 'assistente', 'ia', 'perguntas', 'explica'],
            'patterns' => [
                '/\b(ajuda|help|duvida|dúvida|como funciona|o que posso perguntar)\b/u',
            ],
            'brief' => 'Posso ajudar com compras, vendas, propostas, pagamentos, envios, encomendas, mensagens, perfil, favoritos, amigos, seguidores, avaliações e segurança.',
            'steps' => [
                'Pergunta de forma natural.',
                'Se houver erro, inclui a frase do erro.',
                'Se for sobre uma compra, diz o estado da proposta ou encomenda.',
                'Se for sobre perfil/feed, diz o que queres alterar.',
            ],
            'links' => ['/PAP/catalogo.php', '/PAP/feed.php', '/PAP/mensagens.php'],
            'next' => 'Exemplo: "não consigo pagar com MB Way" ou "como vendo uma camisola?".',
        ],
    ];

    return $intents;
}

function loona_ai_rank_intents(array $ctx, ?mysqli $db = null): array
{
    $rankedById = [];
    foreach (loona_ai_intents() as $id => $intent) {
        $score = loona_ai_score_intent($ctx, $intent);
        if ($score > 0) {
            $rankedById[$id] = [
                'id' => $id,
                'score' => $score,
                'rule_score' => $score,
                'learned_score' => 0,
                'matched_by' => 'rules',
                'intent' => $intent,
            ];
        }
    }

    foreach (loona_ai_learned_scores($ctx, $db) as $id => $learnedScore) {
        if (!isset(loona_ai_intents()[$id])) {
            continue;
        }
        if (!isset($rankedById[$id])) {
            $rankedById[$id] = [
                'id' => $id,
                'score' => 0,
                'rule_score' => 0,
                'learned_score' => 0,
                'matched_by' => 'learned',
                'intent' => loona_ai_intents()[$id],
            ];
        }

        $rankedById[$id]['learned_score'] = max($rankedById[$id]['learned_score'], $learnedScore);
        $rankedById[$id]['score'] = min(100, $rankedById[$id]['score'] + $learnedScore);
        if ($learnedScore > $rankedById[$id]['rule_score']) {
            $rankedById[$id]['matched_by'] = 'learned';
        }
    }

    $ranked = array_values(array_filter(
        $rankedById,
        static fn(array $item): bool => (int) $item['score'] > 0
    ));
    usort($ranked, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);

    return $ranked;
}

function loona_ai_learned_scores(array $ctx, ?mysqli $db): array
{
    loona_ai_bootstrap_learning($db);
    if (!$db || $ctx['content_tokens'] === []) {
        return [];
    }

    $scores = [];

    try {
        $result = $db->query(
            'SELECT intent_id, frase_norm, tokens, peso, positivos, negativos
             FROM ia_learning_examples
             WHERE peso > 0.04
             ORDER BY atualizado_em DESC
             LIMIT 900'
        );
        if (!$result) {
            return [];
        }

        while ($row = $result->fetch_assoc()) {
            $intentId = (string) ($row['intent_id'] ?? '');
            if (!loona_ai_is_known_intent($intentId)) {
                continue;
            }

            $tokens = json_decode((string) ($row['tokens'] ?? '[]'), true);
            if (!is_array($tokens)) {
                $tokens = loona_ai_content_tokens(loona_ai_tokens((string) ($row['frase_norm'] ?? '')));
            }

            $similarity = loona_ai_phrase_similarity(
                $ctx['norm'],
                $ctx['content_tokens'],
                (string) ($row['frase_norm'] ?? ''),
                array_values(array_map('strval', $tokens))
            );
            if ($similarity < 0.22) {
                continue;
            }

            $weight = (float) ($row['peso'] ?? 1.0);
            $positives = (int) ($row['positivos'] ?? 0);
            $negatives = (int) ($row['negativos'] ?? 0);
            $score = (int) round(($similarity * 34 * $weight) + min(10, $positives * 1.2) - min(14, $negatives * 2.5));
            if ($score <= 0) {
                continue;
            }

            $scores[$intentId] = min(55, max($scores[$intentId] ?? 0, $score));
        }
    } catch (Throwable) {
        return [];
    }

    return $scores;
}

function loona_ai_phrase_similarity(string $normA, array $tokensA, string $normB, array $tokensB): float
{
    if ($normA === '' || $normB === '' || $tokensA === [] || $tokensB === []) {
        return 0.0;
    }

    $setA = array_fill_keys($tokensA, true);
    $setB = array_fill_keys($tokensB, true);
    $intersection = count(array_intersect_key($setA, $setB));
    $union = max(1, count($setA) + count($setB) - $intersection);
    $jaccard = $intersection / $union;
    $cosine = $intersection / max(1.0, sqrt(count($setA) * count($setB)));

    $containsBoost = 0.0;
    if (str_contains($normA, $normB) || str_contains($normB, $normA)) {
        $containsBoost = 0.25;
    }

    $charSimilarity = 0.0;
    if (abs(strlen($normA) - strlen($normB)) < 18 && max(strlen($normA), strlen($normB)) <= 90) {
        similar_text($normA, $normB, $percent);
        $charSimilarity = ((float) $percent) / 100;
    }

    return min(1.0, max($jaccard, $cosine * 0.85, $charSimilarity * 0.65) + $containsBoost);
}

function loona_ai_score_intent(array $ctx, array $intent): int
{
    $score = 0;
    $norm = $ctx['norm'];

    foreach (($intent['patterns'] ?? []) as $pattern) {
        if (@preg_match($pattern, $norm)) {
            $score += 24;
        }
    }

    foreach (($intent['strong'] ?? []) as $keyword) {
        $score += loona_ai_keyword_score($ctx, $keyword, 12);
    }

    foreach (($intent['keywords'] ?? []) as $keyword) {
        $score += loona_ai_keyword_score($ctx, $keyword, 5);
    }

    if (!empty($intent['generic']) && !empty($ctx['content_tokens'])) {
        $score = max(0, $score - 12);
    }

    if (($ctx['entities']['wants_steps'] ?? false) && !empty($intent['steps'])) {
        $score += 3;
    }

    return min($score, 100);
}

function loona_ai_keyword_score(array $ctx, string $keyword, int $weight): int
{
    $kw = loona_ai_normalize($keyword);
    if ($kw === '') {
        return 0;
    }

    $tokens = $ctx['tokens'];
    if (str_contains($kw, ' ')) {
        return loona_ai_contains_phrase($ctx['norm'], $kw, $tokens) ? $weight : 0;
    }

    $contentTokens = $ctx['content_tokens'];
    if (in_array($kw, $contentTokens, true) || in_array($kw, $tokens, true)) {
        return $weight;
    }

    if (mb_strlen($kw, 'UTF-8') < 5) {
        return 0;
    }

    foreach ($contentTokens as $token) {
        if (loona_ai_close_word($token, $kw)) {
            return max(2, (int) floor($weight * 0.65));
        }
    }

    return 0;
}

function loona_ai_close_word(string $token, string $keyword): bool
{
    $len = max(strlen($token), strlen($keyword));
    if ($len < 5 || abs(strlen($token) - strlen($keyword)) > 2) {
        return false;
    }

    if (substr($token, 0, 1) !== substr($keyword, 0, 1)) {
        return false;
    }
    if ($len >= 5 && substr($token, 0, 2) !== substr($keyword, 0, 2)) {
        return false;
    }

    if (
        strlen($token) >= 4
        && strlen($keyword) >= 4
        && substr($token, 0, 4) === substr($keyword, 0, 4)
        && abs(strlen($token) - strlen($keyword)) <= 2
    ) {
        return true;
    }

    $distance = levenshtein($token, $keyword);
    return $distance <= ($len <= 7 ? 1 : 2);
}

function loona_ai_select_intents(array $matches, ?array $ctx = null): array
{
    if ($matches === []) {
        return [];
    }

    if ($ctx) {
        $top = $matches[0] ?? null;
        $second = $matches[1] ?? null;
        if (
            $top
            && $top['id'] === 'erro_pagamento'
            && $second
            && $second['id'] === 'pagamento'
            && (($ctx['tone']['frustrated'] ?? false) || !empty($ctx['entities']['payment_method']))
        ) {
            return [$top];
        }
        if (
            $top
            && $second
            && $top['id'] === 'pagamento'
            && $second['id'] === 'erro_pagamento'
            && (($ctx['tone']['frustrated'] ?? false) || !empty($ctx['entities']['payment_method']))
            && $second['score'] >= max(14, (int) ($top['score'] * 0.8))
        ) {
            return [$second];
        }
        if (
            $top
            && $top['id'] === 'editar_anuncio'
            && $second
            && $second['id'] === 'pagamento'
        ) {
            return [$top];
        }
        if ($top && $top['id'] === 'ajuda' && $second && $second['score'] >= 12) {
            array_shift($matches);
        }
    }

    if (!empty($matches[0]) && !empty($matches[1]) && ((int) $matches[0]['score'] >= ((int) $matches[1]['score'] + 8))) {
        return [$matches[0]];
    }

    $topScore = (int) ($matches[0]['score'] ?? 0);
    $selected = [];
    foreach ($matches as $match) {
        if ($match['id'] === 'ajuda' && $selected !== []) {
            continue;
        }
        if ($match['score'] >= 12 && $match['score'] >= ($topScore * 0.62)) {
            $selected[] = $match;
        }
        if (count($selected) >= 3) {
            break;
        }
    }

    return $selected ?: [$matches[0]];
}

function loona_ai_compose_single(array $match, array $ctx, bool $contextual): string
{
    $intent = $match['intent'];
    $tone = $ctx['tone'];
    $lines = [];

    $intro = loona_ai_intro($ctx, $contextual);
    if ($intro !== '') {
        $lines[] = $intro;
    }

    $lines[] = $intent['brief'];

    $showSteps = $contextual || !$tone['brief'] || $tone['detailed'] || $tone['frustrated'] || $tone['urgent'] || ($ctx['entities']['wants_steps'] ?? false);
    if ($showSteps && !empty($intent['steps'])) {
        $lines[] = '';
        $lines[] = $tone['urgent'] ? 'Faz assim:' : 'Passos:';
        foreach ($intent['steps'] as $i => $step) {
            $lines[] = ($i + 1) . '. ' . $step;
        }
    }

    if (!empty($intent['links'])) {
        $formattedLinks = loona_ai_format_links($intent['links']);
        if ($formattedLinks !== '') {
            $lines[] = '';
            $lines[] = 'Atalhos: ' . $formattedLinks;
        }
    }

    if (!empty($intent['next']) && (!$tone['brief'] || $contextual)) {
        $lines[] = '';
        $lines[] = $contextual ? 'Depois disso: ' . $intent['next'] : $intent['next'];
    }

    return implode("\n", $lines);
}

function loona_ai_compose_multi(array $matches, array $ctx): string
{
    $tone = $ctx['tone'];
    $lines = [];
    $intro = loona_ai_intro($ctx, false);
    $lines[] = $intro !== '' ? $intro : 'Apanhaste mais do que um assunto. Resumo:';

    foreach ($matches as $match) {
        $intent = $match['intent'];
        $lines[] = '- ' . $intent['title'] . ': ' . $intent['brief'];
    }

    $links = [];
    foreach ($matches as $match) {
        foreach (($match['intent']['links'] ?? []) as $link) {
            $links[$link] = true;
        }
    }
    if ($links !== []) {
        $lines[] = '';
        $lines[] = 'Atalhos: ' . loona_ai_format_links(array_keys($links));
    }

    if (!$tone['brief']) {
        $lines[] = '';
        $lines[] = 'Se quiseres, posso aprofundar so uma dessas partes.';
    }

    return implode("\n", $lines);
}

function loona_ai_compose_knowledge(array $facts, array $ctx): string
{
    $facts = array_slice($facts, 0, 3);
    if ($facts === []) {
        return loona_ai_fallback($ctx, []);
    }

    $lines = [];
    $lines[] = count($facts) === 1
        ? 'Tenho isto guardado na memória da Loona:'
        : 'Tenho estes factos guardados na memória da Loona:';

    foreach ($facts as $fact) {
        $title = trim((string) ($fact['title'] ?? 'Facto'));
        $content = trim((string) ($fact['content'] ?? ''));
        if ($content === '') {
            continue;
        }
        $lines[] = '- ' . $title . ': ' . loona_ai_trim_fact($content, 520);
    }

    if (!$ctx['tone']['brief']) {
        $lines[] = '';
        $lines[] = 'Estes factos só entram na memória quando são ensinados por um administrador.';
    }

    return implode("\n", $lines);
}

function loona_ai_append_knowledge(string $answer, array $facts, array $ctx): string
{
    if ($facts === []) {
        return $answer;
    }

    $topScore = (int) ($facts[0]['score'] ?? 0);
    if ($topScore < 34 && !loona_ai_knowledge_requested($ctx)) {
        return $answer;
    }

    $lines = [$answer, ''];
    $lines[] = count($facts) === 1 ? 'Memória da Loona:' : 'Memória da Loona:';
    foreach (array_slice($facts, 0, 2) as $fact) {
        $title = trim((string) ($fact['title'] ?? 'Facto'));
        $content = trim((string) ($fact['content'] ?? ''));
        if ($content === '') {
            continue;
        }
        $lines[] = '- ' . $title . ': ' . loona_ai_trim_fact($content, 360);
    }

    return implode("\n", $lines);
}

function loona_ai_trim_fact(string $content, int $limit): string
{
    $content = trim(preg_replace('/\s+/u', ' ', $content) ?? $content);
    if (mb_strlen($content, 'UTF-8') <= $limit) {
        return $content;
    }

    return rtrim(mb_substr($content, 0, max(20, $limit - 3), 'UTF-8'), " \t\n\r\0\x0B.,;:") . '...';
}

function loona_ai_intro(array $ctx, bool $contextual): string
{
    if ($contextual) {
        return 'Sobre isso:';
    }

    $tone = $ctx['tone'];
    if ($tone['brief']) {
        return '';
    }

    if ($tone['frustrated']) {
        return loona_ai_pick($ctx, [
            'Percebo. Vamos resolver por partes:',
            'Ok, isso parece ser um bloqueio. Faz assim:',
            'Vamos atacar isso de forma prática:',
        ]);
    }

    if ($tone['urgent']) {
        return loona_ai_pick($ctx, [
            'O caminho mais rápido é este:',
            'Para tratares disso já:',
            'Direto ao ponto:',
        ]);
    }

    if ($tone['formal']) {
        return loona_ai_pick($ctx, [
            'Claro. Aqui está o essencial:',
            'Sim. Pode tratar disso assim:',
            'Com certeza. O funcionamento é este:',
        ]);
    }

    if ($tone['casual']) {
        return loona_ai_pick($ctx, [
            'Claro, dá para tratar disso assim:',
            'Tranquilo, o caminho é este:',
            'Sim, isto funciona assim:',
        ]);
    }

    return loona_ai_pick($ctx, [
        'Claro:',
        'Aqui está:',
        'Funciona assim:',
    ]);
}

function loona_ai_fallback(array $ctx, array $matches): string
{
    $best = $matches[0] ?? null;
    $remoteReady = function_exists('loona_ai_remote_ready') && loona_ai_remote_ready();

    if (
        !$remoteReady
        && is_array($best)
        && (int) ($best['score'] ?? 0) >= 5
        && !empty($best['intent'])
    ) {
        $answer = loona_ai_compose_single($best, $ctx, false);
        return $answer
            . "\n\n"
            . 'Nota tecnica: a Loona esta em modo local, sem IA real ativa. Para perguntas muito livres ou fora do site, vais precisar de ligar a chave da OpenAI.';
    }

    $tone = $ctx['tone'];
    $prefix = $tone['frustrated']
        ? 'Percebi que ha um problema, mas ainda falta contexto para eu te dar uma resposta fiavel.'
        : 'Ainda nao consegui perceber exatamente o que queres fazer.';

    $lines = [$prefix];

    if (!$remoteReady) {
        $lines[] = '';
        $lines[] = 'Neste momento estou em modo local da Loona. Respondo melhor a duvidas sobre compras, vendas, propostas, pagamentos, mensagens, perfil, favoritos, notificacoes, conta e feed.';
    }

    if (!empty($matches[0]) && $matches[0]['score'] >= 5) {
        $lines[] = '';
        $lines[] = 'O tema mais provavel neste momento e ' . mb_strtolower((string) $matches[0]['intent']['title'], 'UTF-8') . '.';
    }

    $lines[] = '';
    $lines[] = 'Para eu acertar ja na proxima, tenta uma destas formas:';
    $lines[] = '1. Diz o objetivo: "quero vender uma peca".';
    $lines[] = '2. Diz o erro: "nao consigo pagar com MB Way".';
    $lines[] = '3. Diz a pagina ou estado: "a encomenda esta paga".';

    if (!$remoteReady) {
        $lines[] = '4. Se queres respostas mais livres, ativa a IA real com a chave da OpenAI.';
    }

    return implode("\n", $lines);
}

function loona_ai_local_general_limit_answer(array $ctx, ?array $best): ?string
{
    if (function_exists('loona_ai_remote_ready') && loona_ai_remote_ready()) {
        return null;
    }

    if (loona_ai_is_loona_topic($ctx, $best)) {
        return null;
    }

    $norm = $ctx['norm'];
    $tokens = $ctx['tokens'];
    $looksGeneral = loona_ai_contains_phrase_any($norm, [
        'o que e',
        'quem e',
        'quem criou',
        'quem fez',
        'define',
        'explica',
        'significa',
        'qual e',
        'porque e',
        'como funciona',
        'diferenca entre',
    ], $tokens);

    if (!$looksGeneral && !($ctx['tone']['question'] ?? false)) {
        return null;
    }

    return 'Neste momento a Loona esta em modo local e ainda nao tem IA livre ativa. Consigo ajudar bem com perguntas sobre o proprio site, mas para temas gerais ou externos preciso da chave OpenAI ligada em config/ai.local.php ou na variavel OPENAI_API_KEY.';
}

function loona_ai_is_loona_topic(array $ctx, ?array $best): bool
{
    $norm = $ctx['norm'];
    $tokens = $ctx['tokens'];
    $siteNeedles = [
        'loona', 'produto', 'produtos', 'vendedor', 'comprador', 'anuncio', 'anuncios', 'peca', 'pecas',
        'chat', 'mensagem', 'mensagens', 'proposta', 'propostas', 'pagamento', 'encomenda', 'favoritos',
        'perfil', 'feed', 'catalogo', 'login', 'conta', 'notificacoes', 'amigos', 'seguir', 'avaliacao',
    ];

    if (loona_ai_contains_phrase_any($norm, $siteNeedles, $tokens)) {
        return true;
    }

    return is_array($best) && (int) ($best['score'] ?? 0) >= 18;
}

function loona_ai_previous_intent(array $history): ?array
{
    for ($i = count($history) - 1; $i >= 0; $i--) {
        $item = $history[$i] ?? [];
        if (($item['role'] ?? '') === 'assistant' && !empty($item['intent']) && loona_ai_is_known_intent((string) $item['intent'])) {
            $intentId = (string) $item['intent'];
            return [
                'id' => $intentId,
                'score' => (int) ($item['confidence'] ?? 26),
                'matched_by' => (string) ($item['matched_by'] ?? 'history'),
                'intent' => loona_ai_intents()[$intentId],
            ];
        }
        if (($item['role'] ?? '') !== 'user') {
            continue;
        }

        $ctx = loona_ai_context((string) ($item['text'] ?? ''), [], null);
        $matches = loona_ai_rank_intents($ctx);
        if (!empty($matches[0]) && $matches[0]['score'] >= 10) {
            return $matches[0];
        }
    }

    return null;
}

function loona_ai_is_follow_up(array $ctx): bool
{
    $norm = $ctx['norm'];
    if (
        count($ctx['tokens']) <= 6
        && ($ctx['entities']['content_count'] ?? 0) <= 2
        && loona_ai_contains_phrase_any($norm, [
            'e depois', 'depois', 'e agora', 'agora', 'isso', 'como assim', 'explica', 'mais',
            'entao', 'a seguir', 'nesse caso'
        ], $ctx['tokens'])
    ) {
        return true;
    }

    return (bool) preg_match('/\b(e se|nesse caso|entao|a seguir|proximo)\b/u', $norm);
}

function loona_ai_norm_contains_any(string $norm, array $needles, array $tokens = []): bool
{
    foreach ($needles as $needle) {
        if (loona_ai_contains_phrase($norm, (string) $needle, $tokens)) {
            return true;
        }
    }

    return false;
}

function loona_ai_contains_phrase(string $norm, string $needle, array $tokens = []): bool
{
    $needle = loona_ai_normalize($needle);
    if ($needle === '') {
        return false;
    }

    if ($tokens === []) {
        $tokens = loona_ai_tokens($norm);
    }

    if (!str_contains($needle, ' ')) {
        return in_array($needle, $tokens, true);
    }

    $needleTokens = loona_ai_content_tokens(loona_ai_tokens($needle));
    $haystackTokens = loona_ai_content_tokens($tokens);
    if ($needleTokens !== [] && $haystackTokens !== []) {
        $cursor = 0;
        foreach ($haystackTokens as $token) {
            if ($token === ($needleTokens[$cursor] ?? null)) {
                $cursor++;
                if ($cursor >= count($needleTokens)) {
                    return true;
                }
            }
        }
    }

    $pattern = '/(^|\s)' . preg_quote($needle, '/') . '(?=$|\s)/u';
    return (bool) preg_match($pattern, $norm);
}

function loona_ai_contains_phrase_any(string $norm, array $needles, array $tokens = []): bool
{
    foreach ($needles as $needle) {
        if (loona_ai_contains_phrase($norm, (string) $needle, $tokens)) {
            return true;
        }
    }

    return false;
}

function loona_ai_navigation_requested(array $ctx): bool
{
    $tokens = $ctx['tokens'];
    $norm = $ctx['norm'];

    if (loona_ai_contains_phrase_any($norm, [
        'onde',
        'abrir',
        'abro',
        'ir',
        'vou',
        'ver',
        'vejo',
        'entro',
        'entrar',
        'aceder',
        'acesso',
        'acompanhar',
    ], $tokens)) {
        return true;
    }

    return (($ctx['entities']['content_count'] ?? 0) <= 2);
}

function loona_ai_route_catalog(): array
{
    return [
        [
            'intent_id' => 'favoritos',
            'title' => 'Favoritos',
            'url' => '/PAP/pages/favoritos.php',
            'summary' => 'Aqui encontras os produtos que guardaste.',
            'steps' => ['Faz login.', 'Abre a pagina de favoritos.', 'Revê os produtos guardados ou volta ao produto.'],
            'keywords' => ['favoritos', 'favorito', 'gostei', 'guardados', 'interessou'],
        ],
        [
            'intent_id' => 'notificacoes',
            'title' => 'Notificacoes',
            'url' => '/PAP/notificacoes.php',
            'summary' => 'Aqui acompanhas avisos sobre mensagens, propostas e eventos.',
            'steps' => ['Abre notificacoes.', 'Entra no aviso que te interessa.', 'Se for conversa, salta para mensagens.'],
            'keywords' => ['notificacoes', 'notificacao', 'avisos', 'alertas'],
        ],
        [
            'intent_id' => 'perfil',
            'title' => 'Perfil',
            'url' => '/PAP/perfil.php',
            'summary' => 'No perfil geres foto, bio, preferencias e a tua conta.',
            'steps' => ['Abre o perfil.', 'Escolhe o separador ou area que queres editar.', 'Guarda as alteracoes.'],
            'keywords' => ['perfil', 'foto', 'bio', 'username', 'conta', 'interesses', 'preferencias'],
        ],
        [
            'intent_id' => 'vender',
            'title' => 'Vender',
            'url' => '/PAP/sell.php',
            'summary' => 'Aqui crias um anuncio novo.',
            'steps' => ['Abre a pagina de venda.', 'Preenche titulo, preco e fotos.', 'Publica o produto.'],
            'keywords' => ['vender', 'publicar', 'produto', 'anuncio', 'anunciar'],
        ],
        [
            'intent_id' => 'mensagens',
            'title' => 'Mensagens',
            'url' => '/PAP/mensagens.php',
            'summary' => 'Aqui ficas com as conversas ligadas a produtos e propostas.',
            'steps' => ['Abre mensagens.', 'Escolhe a conversa.', 'Continua o contacto com comprador ou vendedor.'],
            'keywords' => ['mensagens', 'mensagem', 'chat', 'conversa', 'vendedor', 'comprador'],
        ],
        [
            'intent_id' => 'proposta',
            'title' => 'Propostas',
            'url' => '/PAP/mensagens.php',
            'summary' => 'As propostas vivem dentro das conversas dos produtos.',
            'steps' => ['Abre mensagens.', 'Entra na conversa do produto.', 'Usa a area de proposta ou responde a uma proposta recebida.'],
            'keywords' => ['proposta', 'propostas', 'oferta', 'negociar', 'desconto'],
        ],
        [
            'intent_id' => 'encomenda',
            'title' => 'Encomendas',
            'url' => '/PAP/mensagens.php',
            'summary' => 'O estado da encomenda costuma estar ligado a proposta e conversa.',
            'steps' => ['Abre mensagens.', 'Vai a conversa certa.', 'Confirma o estado atual da compra.'],
            'keywords' => ['encomenda', 'pedido', 'estado', 'acompanhar'],
        ],
        [
            'intent_id' => 'login_conta',
            'title' => 'Login',
            'url' => '/PAP/login.php',
            'summary' => 'Aqui entras na tua conta.',
            'steps' => ['Abre login.', 'Escreve email e palavra-passe.', 'Entra para aceder as areas privadas.'],
            'keywords' => ['login', 'entrar', 'entro', 'conta', 'aceder', 'acesso'],
        ],
        [
            'intent_id' => 'login_conta',
            'title' => 'Registo',
            'url' => '/PAP/signup.php',
            'summary' => 'Aqui crias conta nova.',
            'steps' => ['Abre registo.', 'Preenche os dados.', 'Confirma a criacao da conta.'],
            'keywords' => ['registo', 'signup', 'criar conta', 'registrar', 'registar'],
        ],
        [
            'intent_id' => 'feed',
            'title' => 'Feed Para ti',
            'url' => '/PAP/feed.php',
            'summary' => 'Aqui encontras o feed personalizado.',
            'steps' => ['Abre o feed.', 'Explora os produtos ordenados para ti.', 'Ajusta preferencias no perfil se quiseres melhorar o resultado.'],
            'keywords' => ['feed', 'para ti', 'recomendacoes', 'recomendacao'],
        ],
        [
            'intent_id' => 'amigos',
            'title' => 'Amigos',
            'url' => '/PAP/amigos.php',
            'summary' => 'Aqui geres pedidos de amizade.',
            'steps' => ['Abre amigos.', 'Vê pedidos recebidos e enviados.', 'Aceita, recusa ou remove.'],
            'keywords' => ['amigos', 'amizade', 'pedido de amizade', 'pedido amizade'],
        ],
        [
            'intent_id' => 'admin',
            'title' => 'Admin',
            'url' => '/PAP/admin/',
            'summary' => 'Aqui fica a area interna de administracao.',
            'steps' => ['Entra com conta autorizada.', 'Abre o painel admin.', 'Escolhe a area de gestao.'],
            'keywords' => ['admin', 'administracao', 'backoffice'],
        ],
    ];
}

function loona_ai_best_route(array $ctx): ?array
{
    $best = null;
    foreach (loona_ai_route_catalog() as $route) {
        $score = 0;
        foreach (($route['keywords'] ?? []) as $keyword) {
            $score += loona_ai_keyword_score($ctx, (string) $keyword, 7);
        }

        if (($ctx['entities']['wants_steps'] ?? false) && !empty($route['steps'])) {
            $score += 2;
        }

        if ($score > 0 && ($best === null || $score > (int) ($best['score'] ?? 0))) {
            $route['score'] = $score;
            $best = $route;
        }
    }

    return $best;
}

function loona_ai_route_answer(array $route, array $ctx): string
{
    $title = (string) ($route['title'] ?? 'essa area');
    $url = (string) ($route['url'] ?? '/PAP/index.php');
    $summary = (string) ($route['summary'] ?? '');
    $steps = array_values(array_map('strval', $route['steps'] ?? []));

    $lines = [];
    $lines[] = 'Para isso vai a ' . $title . ': ' . $url;

    if ($summary !== '') {
        $lines[] = $summary;
    }

    if (!$ctx['tone']['brief'] || ($ctx['entities']['wants_steps'] ?? false)) {
        $lines[] = '';
        $lines[] = 'Passos:';
        foreach ($steps as $i => $step) {
            $lines[] = ($i + 1) . '. ' . $step;
        }
    }

    return implode("\n", $lines);
}

function loona_ai_format_links(array $links): string
{
    $map = [
        '/PAP/catalogo.php' => 'Catalogo',
        '/PAP/feed.php' => 'Feed',
        '/PAP/mensagens.php' => 'Mensagens',
        '/PAP/notificacoes.php' => 'Notificacoes',
        '/PAP/pages/favoritos.php' => 'Favoritos',
        '/PAP/perfil.php' => 'Perfil',
        '/PAP/sell.php' => 'Vender',
        '/PAP/login.php' => 'Login',
        '/PAP/signup.php' => 'Registo',
        '/PAP/amigos.php' => 'Amigos',
        '/PAP/admin/' => 'Admin',
    ];

    $parts = [];
    foreach ($links as $link) {
        $label = $map[$link] ?? $link;
        $parts[] = $label . ' (' . $link . ')';
    }

    return implode(' | ', array_values(array_unique($parts)));
}

function loona_ai_intent_label(string $intentId): string
{
    $intentId = trim($intentId);
    if ($intentId === '') {
        return 'Assistente';
    }

    $intent = loona_ai_intents()[$intentId] ?? null;
    return is_array($intent) ? (string) ($intent['title'] ?? 'Assistente') : 'Assistente';
}

function loona_ai_refine_answer(string $answer, array $selected, array $ctx): string
{
    $primary = $selected[0]['id'] ?? '';
    $method = (string) ($ctx['entities']['payment_method'] ?? '');

    if ($primary === 'erro_pagamento') {
        $extra = loona_ai_payment_hint($method);
        if ($extra !== '') {
            return $answer . "\n\n" . 'Verificacao rapida para ' . strtoupper($method) . ': ' . $extra;
        }
    }

    if ($primary === 'mensagens' && ($ctx['entities']['mentions_seller'] ?? false)) {
        return $answer . "\n\n" . 'Se estas a partir de um produto, abre esse produto e usa o botao de contacto. Assim a conversa fica ligada ao anuncio certo.';
    }

    if ($primary === 'feed') {
        return $answer . "\n\n" . 'Quanto mais completos estiverem interesses, estilo e tamanhos no perfil, mais sentido faz o feed.';
    }

    if ($primary === 'seguranca') {
        return $answer . "\n\n" . 'Regra pratica: evita pagar fora do fluxo combinado e guarda tudo o que foi dito no chat.';
    }

    return $answer;
}

function loona_ai_payment_hint(string $method): string
{
    return match ($method) {
        'mbway' => 'confirma se o numero associado ao MB Way esta ativo, se o telemovel tem rede e se a proposta ainda esta dentro do prazo.',
        'paypal' => 'confirma se a sessao do PayPal abriu corretamente e se nao houve bloqueio por autenticacao extra.',
        'multibanco' => 'confirma se a referencia ainda esta valida e se o valor foi copiado sem erros.',
        'cartao' => 'confirma numero, validade, CVV e se o banco nao bloqueou a compra por seguranca.',
        'skrill' => 'confirma saldo e autenticacao da conta Skrill.',
        'paysafe' => 'confirma se o codigo foi inserido corretamente e se ainda tem saldo.',
        'cripto' => 'confirma rede, endereco e valor antes de enviares qualquer transacao.',
        default => '',
    };
}

function loona_ai_pick(array $ctx, array $variants): string
{
    if ($variants === []) {
        return '';
    }

    $seed = $ctx['norm'] . '|' . count($ctx['history']);
    $index = abs((int) crc32($seed)) % count($variants);

    return $variants[$index];
}

function loona_ai_first_name(?array $user): string
{
    $name = trim((string) ($user['nome'] ?? ''));
    if ($name === '') {
        return '';
    }

    $parts = preg_split('/\s+/u', $name) ?: [];
    return trim((string) ($parts[0] ?? ''));
}
