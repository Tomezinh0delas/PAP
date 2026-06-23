<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/db.php';

function esc(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

function current_user_id(): int
{
    return (int) ($_SESSION['user_id'] ?? 0);
}

function require_login(): void
{
    if (!is_logged_in()) {
        header('Location: /PAP/login.php');
        exit;
    }
}

function current_user(?mysqli $db): ?array
{
    static $cached = null;

    if ($cached !== null) {
        return $cached;
    }

    if (!$db || empty($_SESSION['user_id'])) {
        $cached = null;
        return null;
    }

    $stmt = $db->prepare(
        'SELECT
            u.*,
            r.nome AS role_nome
         FROM utilizadores u
         LEFT JOIN roles r ON r.id_role = u.id_role
         WHERE u.id_utilizador = ?
         LIMIT 1'
    );
    $id = (int) $_SESSION['user_id'];
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $cached = $stmt->get_result()->fetch_assoc() ?: null;

    return $cached;
}

function current_user_role(?mysqli $db): string
{
    $user = current_user($db);
    $role = strtolower((string) ($user['role_nome'] ?? ''));
    return $role !== '' ? $role : 'user';
}

function db_table_exists(?mysqli $db, string $table): bool
{
    if (!$db || !preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
        return false;
    }

    try {
        $stmt = $db->prepare(
            'SELECT 1
               FROM INFORMATION_SCHEMA.TABLES
              WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = ?
              LIMIT 1'
        );
        $stmt->bind_param('s', $table);
        $stmt->execute();
        return (bool) $stmt->get_result()->fetch_assoc();
    } catch (Throwable) {
        return false;
    }
}

function db_column_exists(?mysqli $db, string $table, string $column): bool
{
    if (!$db || !preg_match('/^[a-zA-Z0-9_]+$/', $table) || !preg_match('/^[a-zA-Z0-9_]+$/', $column)) {
        return false;
    }

    try {
        $stmt = $db->prepare(
            'SELECT 1
               FROM INFORMATION_SCHEMA.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = ?
                AND COLUMN_NAME = ?
              LIMIT 1'
        );
        $stmt->bind_param('ss', $table, $column);
        $stmt->execute();
        return (bool) $stmt->get_result()->fetch_assoc();
    } catch (Throwable) {
        return false;
    }
}

function minority_ensure_schema(?mysqli $db): void
{
    static $done = false;
    if ($done) {
        return;
    }
    if (!$db || !db_table_exists($db, 'utilizadores')) {
        return;
    }

    $cols = [
        'data_nascimento'       => 'DATE NULL',
        'menor'                 => 'TINYINT(1) NOT NULL DEFAULT 0',
        'responsavel_nome'      => 'VARCHAR(120) NULL',
        'responsavel_email'     => 'VARCHAR(190) NULL',
        'responsavel_contacto'  => 'VARCHAR(30) NULL',
        'responsavel_aprovado'  => 'TINYINT(1) NOT NULL DEFAULT 0',
        'responsavel_aprovado_em' => 'DATETIME NULL',
    ];

    foreach ($cols as $col => $def) {
        try {
            if (!db_column_exists($db, 'utilizadores', $col)) {
                $db->query("ALTER TABLE utilizadores ADD COLUMN `$col` $def");
            }
        } catch (Throwable) {
            // Schema repair is best-effort; page-level validation still protects flows.
        }
    }
    $done = true;
}

function user_age_from_birthdate(?string $birthdate): ?int
{
    if (!$birthdate) {
        return null;
    }

    try {
        $birth = new DateTimeImmutable($birthdate);
        $today = new DateTimeImmutable('today');
        if ($birth > $today) {
            return null;
        }
        return (int) $birth->diff($today)->y;
    } catch (Throwable) {
        return null;
    }
}

function user_minor_status(?mysqli $db, ?int $userId = null): array
{
    $userId = $userId ?? current_user_id();
    $empty = [
        'is_minor' => false,
        'responsavel_aprovado' => true,
        'age' => null,
        'birthdate' => null,
        'has_responsavel' => false,
    ];

    if (!$db || $userId <= 0 || !db_table_exists($db, 'utilizadores')) {
        return $empty;
    }

    if (!db_column_exists($db, 'utilizadores', 'data_nascimento')) {
        return $empty;
    }

    try {
        $stmt = $db->prepare('SELECT * FROM utilizadores WHERE id_utilizador = ? LIMIT 1');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        if (!$row) {
            return $empty;
        }

        $age = user_age_from_birthdate($row['data_nascimento'] ?? null);
        $isMinor = $age !== null ? $age < 18 : ((int)($row['menor'] ?? 0) === 1);
        $approved = (int)($row['responsavel_aprovado'] ?? 0) === 1;
        $hasResp = trim((string)($row['responsavel_nome'] ?? '')) !== ''
            && (trim((string)($row['responsavel_email'] ?? '')) !== ''
                || trim((string)($row['responsavel_contacto'] ?? '')) !== '');

        return [
            'is_minor' => $isMinor,
            'responsavel_aprovado' => !$isMinor || $approved,
            'age' => $age,
            'birthdate' => $row['data_nascimento'] ?? null,
            'has_responsavel' => $hasResp,
        ];
    } catch (Throwable) {
        return $empty;
    }
}

function user_action_block_reason(?mysqli $db, int $userId, string $action): ?string
{
    minority_ensure_schema($db);
    $status = user_minor_status($db, $userId);
    if (!$status['is_minor'] || $status['responsavel_aprovado']) {
        return null;
    }

    $labels = [
        'compra' => 'comprar',
        'proposta' => 'fazer ou aceitar propostas',
        'pagamento' => 'pagar',
        'publicacao' => 'publicar produtos',
        'amigos' => 'gerir pedidos de amizade',
    ];
    $label = $labels[$action] ?? 'usar esta funcionalidade';

    return 'Conta menor sem responsavel aprovado. Para ' . $label . ', atualiza os dados do responsavel no perfil e aguarda aprovacao.';
}

function has_role(?mysqli $db, string ...$roles): bool
{
    $role = current_user_role($db);
    if ($roles === []) {
        return false;
    }

    $roles = array_map(static fn ($value) => strtolower(trim($value)), $roles);
    return in_array($role, $roles, true);
}

function has_any_admin(?mysqli $db): bool
{
    static $cached = null;

    if ($cached !== null) {
        return $cached;
    }

    if (!$db) {
        $cached = false;
        return false;
    }

    try {
        $stmt = $db->prepare(
            'SELECT 1
             FROM utilizadores u
             JOIN roles r ON r.id_role = u.id_role
             WHERE LOWER(r.nome) = "admin"
             LIMIT 1'
        );
        $stmt->execute();
        $cached = (bool) $stmt->get_result()->fetch_assoc();
    } catch (Throwable $e) {
        $cached = false;
    }

    return $cached;
}

function is_bootstrap_admin(?mysqli $db): bool
{
    $user = current_user($db);
    if (!$user || has_any_admin($db)) {
        return false;
    }

    return (int) ($user['id_utilizador'] ?? 0) === 1;
}

function is_admin(?mysqli $db): bool
{
    return has_role($db, 'admin') || is_bootstrap_admin($db);
}

function is_staff(?mysqli $db): bool
{
    return has_role($db, 'admin', 'moderator') || is_bootstrap_admin($db);
}

function require_admin(): void
{
    global $db;

    require_login();

    if (!is_admin($db)) {
        http_response_code(403);
        header('Location: /PAP/index.php?forbidden=1');
        exit;
    }
}

function normalize_slug(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }

    $value = strtolower($value);
    $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
    $value = trim($value, '-');

    return $value;
}

function format_price($value, string $currency = 'EUR'): string
{
    $symbol = $currency === 'EUR' ? 'EUR' : strtoupper($currency);
    return number_format((float) $value, 2, ',', ' ') . ' ' . $symbol;
}

function normalize_location_value(?string $value): string
{
    $value = trim((string) $value);
    $value = preg_replace('/\s+/', ' ', $value) ?? '';
    return mb_substr($value, 0, 80);
}

function user_location_label(?array $user): string
{
    if (!$user) {
        return '';
    }

    $city = normalize_location_value($user['cidade'] ?? '');
    $country = normalize_location_value($user['pais'] ?? '');
    return implode(', ', array_filter([$city, $country], static fn ($v) => $v !== ''));
}

function country_lookup_key(?string $country): string
{
    $country = trim(mb_strtolower((string) $country));
    if ($country === '') {
        return '';
    }

    $country = strtr($country, [
        'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'ä' => 'a',
        'é' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ï' => 'i',
        'ó' => 'o', 'õ' => 'o', 'ô' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ü' => 'u',
        'ç' => 'c',
    ]);
    return preg_replace('/[^a-z0-9]+/', '', $country) ?? '';
}

function country_center(?string $country): ?array
{
    $countries = [
        'pt' => ['Portugal', 39.6, -8.0],
        'portugal' => ['Portugal', 39.6, -8.0],
        'es' => ['Espanha', 40.4, -3.7],
        'espana' => ['Espanha', 40.4, -3.7],
        'espanha' => ['Espanha', 40.4, -3.7],
        'spain' => ['Espanha', 40.4, -3.7],
        'fr' => ['Franca', 46.2, 2.2],
        'franca' => ['Franca', 46.2, 2.2],
        'france' => ['Franca', 46.2, 2.2],
        'de' => ['Alemanha', 51.2, 10.4],
        'alemanha' => ['Alemanha', 51.2, 10.4],
        'germany' => ['Alemanha', 51.2, 10.4],
        'it' => ['Italia', 41.9, 12.6],
        'italia' => ['Italia', 41.9, 12.6],
        'italy' => ['Italia', 41.9, 12.6],
        'be' => ['Belgica', 50.5, 4.5],
        'belgica' => ['Belgica', 50.5, 4.5],
        'belgium' => ['Belgica', 50.5, 4.5],
        'nl' => ['Paises Baixos', 52.1, 5.3],
        'paisesbaixos' => ['Paises Baixos', 52.1, 5.3],
        'netherlands' => ['Paises Baixos', 52.1, 5.3],
        'ie' => ['Irlanda', 53.4, -8.2],
        'irlanda' => ['Irlanda', 53.4, -8.2],
        'ireland' => ['Irlanda', 53.4, -8.2],
        'lu' => ['Luxemburgo', 49.8, 6.1],
        'luxemburgo' => ['Luxemburgo', 49.8, 6.1],
        'luxembourg' => ['Luxemburgo', 49.8, 6.1],
        'at' => ['Austria', 47.6, 14.1],
        'austria' => ['Austria', 47.6, 14.1],
        'ch' => ['Suica', 46.8, 8.2],
        'suica' => ['Suica', 46.8, 8.2],
        'switzerland' => ['Suica', 46.8, 8.2],
        'uk' => ['Reino Unido', 54.0, -2.0],
        'gb' => ['Reino Unido', 54.0, -2.0],
        'inglaterra' => ['Reino Unido', 52.3, -1.2],
        'england' => ['Reino Unido', 52.3, -1.2],
        'reinounido' => ['Reino Unido', 54.0, -2.0],
        'unitedkingdom' => ['Reino Unido', 54.0, -2.0],
        'br' => ['Brasil', -14.2, -51.9],
        'brasil' => ['Brasil', -14.2, -51.9],
        'brazil' => ['Brasil', -14.2, -51.9],
        'ca' => ['Canada', 56.1, -106.3],
        'canada' => ['Canada', 56.1, -106.3],
        'us' => ['Estados Unidos', 39.8, -98.6],
        'usa' => ['Estados Unidos', 39.8, -98.6],
        'estadosunidos' => ['Estados Unidos', 39.8, -98.6],
        'unitedstates' => ['Estados Unidos', 39.8, -98.6],
        'au' => ['Australia', -25.3, 133.8],
        'australia' => ['Australia', -25.3, 133.8],
        'jp' => ['Japao', 36.2, 138.3],
        'japao' => ['Japao', 36.2, 138.3],
        'japan' => ['Japao', 36.2, 138.3],
    ];

    return $countries[country_lookup_key($country)] ?? null;
}

function distance_km(float $latA, float $lonA, float $latB, float $lonB): int
{
    $earth = 6371;
    $dLat = deg2rad($latB - $latA);
    $dLon = deg2rad($lonB - $lonA);
    $a = sin($dLat / 2) ** 2
        + cos(deg2rad($latA)) * cos(deg2rad($latB)) * sin($dLon / 2) ** 2;
    return (int) round($earth * 2 * atan2(sqrt($a), sqrt(1 - $a)));
}

function shipping_ctt_zone(?string $country): ?int
{
    $key = country_lookup_key($country);
    if ($key === '') {
        return null;
    }

    $zones = [
        1 => [
            'ad', 'andorra', 'at', 'austria', 'be', 'belgica', 'belgium', 'ch', 'suica', 'switzerland',
            'de', 'alemanha', 'germany', 'es', 'espana', 'espanha', 'spain', 'fr', 'franca', 'france',
            'gi', 'gibraltar', 'it', 'italia', 'italy', 'li', 'liechtenstein', 'lu', 'luxemburgo',
            'luxembourg', 'mc', 'monaco', 'nl', 'paisesbaixos', 'netherlands', 'sm', 'sanmarino',
            'va', 'vaticano',
        ],
        2 => [
            'gb', 'uk', 'reinounido', 'unitedkingdom', 'england', 'inglaterra', 'ie', 'irlanda',
            'ireland', 'dk', 'dinamarca', 'denmark', 'fi', 'finlandia', 'finland', 'se', 'suecia',
            'sweden', 'no', 'noruega', 'norway', 'pl', 'polonia', 'poland', 'cz', 'chequia',
            'czechia', 'gr', 'grecia', 'greece', 'ro', 'romenia', 'romania', 'tr', 'turquia', 'turkey',
        ],
        3 => [
            'br', 'brasil', 'brazil', 'ca', 'canada', 'us', 'usa', 'estadosunidos', 'unitedstates',
            'mx', 'mexico', 'ar', 'argentina', 'za', 'africadosul', 'southafrica', 'ma', 'marrocos',
            'morocco',
        ],
        4 => [
            'au', 'australia', 'cn', 'china', 'jp', 'japao', 'japan', 'kr', 'coreia', 'korea',
            'nz', 'novazelandia', 'newzealand', 'sg', 'singapura', 'singapore', 'in', 'india',
        ],
    ];

    foreach ($zones as $zone => $keys) {
        if (in_array($key, $keys, true)) {
            return (int) $zone;
        }
    }

    return null;
}

function shipping_estimate_between(?array $buyer, ?array $seller): array
{
    $buyerCountry = normalize_location_value($buyer['pais'] ?? '');
    $sellerCountry = normalize_location_value($seller['pais'] ?? '');
    $buyerCity = normalize_location_value($buyer['cidade'] ?? '');
    $sellerCity = normalize_location_value($seller['cidade'] ?? '');
    $sellerLabel = user_location_label($seller);

    if ($sellerCountry === '') {
        return [
            'available' => false,
            'title' => 'Envio por estimar',
            'text' => 'O vendedor ainda nao indicou pais/cidade. A estimativa aparece quando a localizacao estiver completa.',
            'seller_label' => $sellerLabel,
        ];
    }

    if ($buyerCountry === '') {
        return [
            'available' => false,
            'title' => 'Envio por estimar',
            'text' => 'Adiciona o teu pais e cidade ao perfil para veres uma estimativa de envio.',
            'seller_label' => $sellerLabel,
        ];
    }

    $sameCountry = country_lookup_key($buyerCountry) === country_lookup_key($sellerCountry);
    $sameCity = $sameCountry
        && $buyerCity !== ''
        && $sellerCity !== ''
        && mb_strtolower($buyerCity) === mb_strtolower($sellerCity);

    $buyerCenter = country_center($buyerCountry);
    $sellerCenter = country_center($sellerCountry);
    $km = null;
    if ($buyerCenter && $sellerCenter) {
        $km = distance_km((float) $buyerCenter[1], (float) $buyerCenter[2], (float) $sellerCenter[1], (float) $sellerCenter[2]);
    }

    $buyerKey = country_lookup_key($buyerCountry);
    $sellerKey = country_lookup_key($sellerCountry);
    $involvesPortugal = $buyerKey === 'portugal' || $buyerKey === 'pt' || $sellerKey === 'portugal' || $sellerKey === 'pt';
    $reference = 'Estimativa Loona por distancia; confirma sempre no chat antes de pagar.';

    if ($sameCountry) {
        if ($buyerKey === 'portugal' || $buyerKey === 'pt') {
            $price = '8,25-9,60 EUR';
            $days = '1-3 dias uteis';
            $reference = 'Referencia CTT 2026 para encomenda postal nacional ate 2 kg.';
        } else {
            $price = $sameCity ? '0-12 EUR' : '8-18 EUR';
            $days = $sameCity ? 'combinar / 1-2 dias' : '1-4 dias';
        }
        $distance = $sameCity ? 'mesma cidade' : 'mesmo pais';
    } elseif ($involvesPortugal) {
        $otherCountry = ($buyerKey === 'portugal' || $buyerKey === 'pt') ? $sellerCountry : $buyerCountry;
        $zone = shipping_ctt_zone($otherCountry);
        $cttPrices = [
            1 => ['33,40-37,20 EUR', '3-7 dias uteis'],
            2 => ['39,70-45,00 EUR', '4-8 dias uteis'],
            3 => ['47,50-58,80 EUR', '7-12 dias uteis'],
            4 => ['57,50-79,00 EUR', '7-15 dias uteis'],
        ];
        if ($zone !== null && isset($cttPrices[$zone])) {
            [$price, $days] = $cttPrices[$zone];
            $distance = 'CTT zona ' . $zone . ($km !== null ? ' / ~' . $km . ' km' : '');
            $reference = 'Referencia CTT 2026 para encomenda postal internacional ate 1-2 kg.';
        } else {
            $price = '45-90 EUR';
            $days = '7-15 dias uteis';
            $distance = $km !== null ? '~' . $km . ' km entre paises' : 'pais sem zona CTT mapeada';
            $reference = 'Referencia internacional aproximada; pais sem zona CTT mapeada no projeto.';
        }
    } elseif ($km !== null && $km <= 800) {
        $price = '25-45 EUR';
        $days = '3-7 dias';
        $distance = '~' . $km . ' km entre paises';
    } elseif ($km !== null && $km <= 2500) {
        $price = '35-70 EUR';
        $days = '5-10 dias';
        $distance = '~' . $km . ' km entre paises';
    } elseif ($km !== null && $km <= 9000) {
        $price = '55-110 EUR';
        $days = '7-15 dias';
        $distance = '~' . $km . ' km entre paises';
    } elseif ($km !== null) {
        $price = '70-150 EUR';
        $days = '10-20 dias';
        $distance = '~' . $km . ' km entre paises';
    } else {
        $price = '35-95 EUR';
        $days = '5-15 dias';
        $distance = 'distancia nao mapeada';
    }

    return [
        'available' => true,
        'title' => 'Estimativa de envio',
        'text' => $reference,
        'price' => $price,
        'days' => $days,
        'distance' => $distance,
        'buyer_label' => user_location_label($buyer),
        'seller_label' => $sellerLabel,
    ];
}

function format_datetime(?string $value, string $format = 'd/m/Y H:i'): string
{
    if (!$value) {
        return '';
    }

    try {
        return (new DateTimeImmutable($value))->format($format);
    } catch (Throwable $e) {
        return (string) $value;
    }
}

function format_relative_time(?string $value): string
{
    if (!$value) {
        return 'agora';
    }

    try {
        $date = new DateTimeImmutable($value);
        $now = new DateTimeImmutable('now');
        $diff = $now->getTimestamp() - $date->getTimestamp();
    } catch (Throwable $e) {
        return (string) $value;
    }

    if ($diff < 60) {
        return 'agora';
    }
    if ($diff < 3600) {
        return (int) floor($diff / 60) . ' min';
    }
    if ($diff < 86400) {
        return (int) floor($diff / 3600) . ' h';
    }
    if ($diff < 604800) {
        return (int) floor($diff / 86400) . ' d';
    }

    return $date->format('d/m/Y');
}

function favorite_count(?mysqli $db, ?int $userId = null): int
{
    $userId = $userId ?? current_user_id();
    if (!$db || $userId <= 0) {
        return 0;
    }

    $stmt = $db->prepare('SELECT COUNT(*) AS total FROM favoritos WHERE id_utilizador = ?');
    $stmt->bind_param('i', $userId);
    $stmt->execute();

    return (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);
}

function unread_message_count(?mysqli $db, ?int $userId = null): int
{
    $userId = $userId ?? current_user_id();
    if (!$db || $userId <= 0) {
        return 0;
    }

    $stmt = $db->prepare(
        'SELECT COUNT(*) AS total
         FROM mensagens m
         JOIN conversas c ON c.id_conversa = m.id_conversa
         LEFT JOIN mensagem_lidas ml
            ON ml.id_mensagem = m.id_mensagem
            AND ml.id_utilizador = ?
         WHERE (c.id_utilizador1 = ? OR c.id_utilizador2 = ?)
           AND m.id_remetente <> ?
           AND ml.id_mensagem IS NULL'
    );
    $stmt->bind_param('iiii', $userId, $userId, $userId, $userId);
    $stmt->execute();

    return (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);
}

function unread_notification_count(?mysqli $db, ?int $userId = null): int
{
    $userId = $userId ?? current_user_id();
    if (!$db || $userId <= 0) {
        return 0;
    }

    try {
        $stmt = $db->prepare(
            'SELECT COUNT(*) AS total
             FROM notificacoes
             WHERE id_utilizador = ?
               AND lida = 0'
        );
        $stmt->bind_param('i', $userId);
        $stmt->execute();

        return (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);
    } catch (Throwable) {
        return 0;
    }
}

function create_notification(
    ?mysqli $db,
    int $userId,
    string $type,
    string $text,
    ?int $conversationId = null,
    ?int $productId = null,
    ?int $orderId = null
): void {
    if (!$db || $userId <= 0) {
        return;
    }

    $allowed = ['mensagem', 'produto', 'encomenda', 'pagamento', 'sistema', 'avaliacao', 'denuncia'];
    if (!in_array($type, $allowed, true)) {
        $type = 'sistema';
    }

    $text = trim($text);
    if ($text === '') {
        return;
    }
    $text = mb_strimwidth($text, 0, 255, '...');

    $conversationId = $conversationId && $conversationId > 0 ? $conversationId : null;
    $productId = $productId && $productId > 0 ? $productId : null;
    $orderId = $orderId && $orderId > 0 ? $orderId : null;

    try {
        $stmt = $db->prepare(
            'INSERT INTO notificacoes (id_utilizador, tipo, texto, id_conversa, id_produto, id_encomenda)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->bind_param('issiii', $userId, $type, $text, $conversationId, $productId, $orderId);
        $stmt->execute();
    } catch (Throwable) {
        // Notifications should never block the main user action.
    }
}

function notify_product_favorited_sold(?mysqli $db, int $productId, string $productTitle, array $excludeUserIds = []): void
{
    if (!$db || $productId <= 0) {
        return;
    }

    $excluded = [];
    foreach ($excludeUserIds as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $excluded[$id] = true;
        }
    }

    try {
        $stmt = $db->prepare(
            'SELECT DISTINCT id_utilizador
               FROM favoritos
              WHERE id_produto = ?'
        );
        $stmt->bind_param('i', $productId);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $userId = (int) ($row['id_utilizador'] ?? 0);
            if ($userId <= 0 || isset($excluded[$userId])) {
                continue;
            }
            create_notification(
                $db,
                $userId,
                'produto',
                'Um produto dos teus favoritos foi vendido: ' . $productTitle,
                null,
                $productId
            );
        }
    } catch (Throwable) {
        // Favorite-sale notifications are secondary and must not block checkout.
    }
}

function conversation_other_user(?mysqli $db, int $conversationId, int $userId): ?int
{
    if (!$db || $conversationId <= 0 || $userId <= 0) {
        return null;
    }

    try {
        $stmt = $db->prepare(
            'SELECT IF(id_utilizador1 = ?, id_utilizador2, id_utilizador1) AS outro
             FROM conversas
             WHERE id_conversa = ?
               AND (id_utilizador1 = ? OR id_utilizador2 = ?)
             LIMIT 1'
        );
        $stmt->bind_param('iiii', $userId, $conversationId, $userId, $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        return $row ? (int) $row['outro'] : null;
    } catch (Throwable) {
        return null;
    }
}

function product_is_favorite(?mysqli $db, int $productId, ?int $userId = null): bool
{
    $userId = $userId ?? current_user_id();
    if (!$db || $userId <= 0 || $productId <= 0) {
        return false;
    }

    $stmt = $db->prepare(
        'SELECT 1
         FROM favoritos
         WHERE id_utilizador = ?
           AND id_produto = ?
         LIMIT 1'
    );
    $stmt->bind_param('ii', $userId, $productId);
    $stmt->execute();

    return (bool) $stmt->get_result()->fetch_assoc();
}

function can_access_conversation(?mysqli $db, int $conversationId, ?int $userId = null): bool
{
    $userId = $userId ?? current_user_id();
    if (!$db || $userId <= 0 || $conversationId <= 0) {
        return false;
    }

    $stmt = $db->prepare(
        'SELECT 1
         FROM conversas
         WHERE id_conversa = ?
           AND (id_utilizador1 = ? OR id_utilizador2 = ?)
         LIMIT 1'
    );
    $stmt->bind_param('iii', $conversationId, $userId, $userId);
    $stmt->execute();

    return (bool) $stmt->get_result()->fetch_assoc();
}

function get_or_create_conversation(?mysqli $db, int $userA, int $userB, ?int $productId = null): ?int
{
    if (!$db || $userA <= 0 || $userB <= 0 || $userA === $userB) {
        return null;
    }

    // One conversation per pair of users — product is just context, not a key
    $stmt = $db->prepare(
        'SELECT id_conversa
         FROM conversas
         WHERE (id_utilizador1 = ? AND id_utilizador2 = ?)
            OR (id_utilizador1 = ? AND id_utilizador2 = ?)
         ORDER BY COALESCE(ultima_mensagem_em, criado_em) DESC, id_conversa DESC
         LIMIT 1'
    );
    $stmt->bind_param('iiii', $userA, $userB, $userB, $userA);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    if ($existing) {
        if ($productId !== null && $productId > 0) {
            $conversationId = (int) $existing['id_conversa'];
            $update = $db->prepare(
                "UPDATE conversas
                    SET tipo = 'produto',
                        id_produto = ?,
                        ultima_mensagem_em = COALESCE(ultima_mensagem_em, NOW())
                  WHERE id_conversa = ?"
            );
            $update->bind_param('ii', $productId, $conversationId);
            $update->execute();
        }
        return (int) $existing['id_conversa'];
    }

    $first  = min($userA, $userB);
    $second = max($userA, $userB);
    $insert = $db->prepare(
        'INSERT INTO conversas (id_utilizador1, id_utilizador2, id_produto) VALUES (?, ?, ?)'
    );
    $insert->bind_param('iii', $first, $second, $productId);
    $insert->execute();

    return (int) $insert->insert_id;
}

function mark_conversation_read(?mysqli $db, int $conversationId, ?int $userId = null): void
{
    $userId = $userId ?? current_user_id();
    if (!$db || $userId <= 0 || $conversationId <= 0) {
        return;
    }

    $stmt = $db->prepare(
        'INSERT IGNORE INTO mensagem_lidas (id_mensagem, id_utilizador)
         SELECT m.id_mensagem, ?
         FROM mensagens m
         JOIN conversas c ON c.id_conversa = m.id_conversa
         LEFT JOIN mensagem_lidas ml
            ON ml.id_mensagem = m.id_mensagem
            AND ml.id_utilizador = ?
         WHERE m.id_conversa = ?
           AND (c.id_utilizador1 = ? OR c.id_utilizador2 = ?)
           AND m.id_remetente <> ?
           AND ml.id_mensagem IS NULL'
    );
    $stmt->bind_param('iiiiii', $userId, $userId, $conversationId, $userId, $userId, $userId);
    $stmt->execute();

    try {
        $notifs = $db->prepare(
            'UPDATE notificacoes
                SET lida = 1
              WHERE id_utilizador = ?
                AND id_conversa = ?
                AND lida = 0'
        );
        $notifs->bind_param('ii', $userId, $conversationId);
        $notifs->execute();
    } catch (Throwable) {
        // Older installs may not have the notifications table yet.
    }
}

function loona_moderation_normalize(string $value): string
{
    $value = mb_strtolower($value, 'UTF-8');
    $value = strtr($value, [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c', 'ñ' => 'n',
    ]);
    $value = preg_replace('/[^a-z0-9]+/u', ' ', $value) ?? '';

    return trim(preg_replace('/\s+/', ' ', $value) ?? '');
}

function loona_sensitive_terms(): array
{
    return [
        'brinquedo sexual', 'brinquedos sexuais', 'sex toy', 'sex toys', 'dildo', 'dildos',
        'vibrador', 'vibradores', 'vibrador sexual', 'plug anal', 'plugs anais', 'butt plug',
        'masturbador', 'masturbadores', 'masturbacao', 'masturbação',
        'pornografia', 'porno', 'porn', 'onlyfans', 'nudes', 'nude',
        'conteudo adulto', 'conteúdo adulto', 'sexo explicito', 'sexo explícito',
        'sexual', 'sexuais', 'erotico', 'erótico', 'fetiche', 'bdsm', 'hentai', 'escort', 'acompanhante',
    ];
}

function loona_moderation_check(string $text): array
{
    $norm = loona_moderation_normalize($text);
    if ($norm === '') {
        return ['ok' => true, 'term' => ''];
    }

    foreach (loona_sensitive_terms() as $term) {
        $needle = loona_moderation_normalize($term);
        if ($needle !== '' && preg_match('/(^|\s)' . preg_quote($needle, '/') . '($|\s)/u', $norm)) {
            return ['ok' => false, 'term' => $term];
        }
    }

    return ['ok' => true, 'term' => ''];
}

function loona_moderation_error_message(array $result): string
{
    $term = trim((string)($result['term'] ?? ''));
    if ($term !== '') {
        return 'Conteudo bloqueado pela moderacao da Loona: "' . $term . '".';
    }

    return 'Conteudo bloqueado pela moderacao da Loona.';
}

function loona_uploaded_file_entries(string $field): array
{
    if (empty($_FILES[$field]) || !is_array($_FILES[$field])) {
        return [];
    }

    $raw = $_FILES[$field];
    if (!is_array($raw['name'] ?? null)) {
        return [[
            'name' => (string)($raw['name'] ?? ''),
            'type' => (string)($raw['type'] ?? ''),
            'tmp_name' => (string)($raw['tmp_name'] ?? ''),
            'error' => (int)($raw['error'] ?? UPLOAD_ERR_NO_FILE),
            'size' => (int)($raw['size'] ?? 0),
        ]];
    }

    $entries = [];
    foreach ($raw['name'] as $idx => $name) {
        $entries[] = [
            'name' => (string)$name,
            'type' => (string)($raw['type'][$idx] ?? ''),
            'tmp_name' => (string)($raw['tmp_name'][$idx] ?? ''),
            'error' => (int)($raw['error'][$idx] ?? UPLOAD_ERR_NO_FILE),
            'size' => (int)($raw['size'][$idx] ?? 0),
        ];
    }

    return array_values(array_filter($entries, static fn(array $file): bool => $file['error'] !== UPLOAD_ERR_NO_FILE));
}

function loona_allowed_product_image_types(): array
{
    return [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
        'image/gif' => ['gif'],
    ];
}

function loona_allowed_chat_attachment_types(): array
{
    return loona_allowed_product_image_types() + [
        'application/pdf' => ['pdf'],
        'text/plain' => ['txt', 'csv', 'log'],
        'text/csv' => ['csv'],
        'application/zip' => ['zip', 'docx', 'xlsx'],
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx'],
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['xlsx'],
    ];
}

function loona_upload_mime(string $tmpPath): string
{
    if ($tmpPath === '' || !is_file($tmpPath)) {
        return '';
    }

    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmpPath);
        if (is_string($mime) && $mime !== '') {
            return $mime;
        }
    }

    $mime = @mime_content_type($tmpPath);
    return is_string($mime) ? $mime : '';
}

function loona_validate_uploaded_file(array $file, array $allowedTypes, int $maxBytes, string $associatedText = ''): array
{
    $original = trim((string)($file['name'] ?? ''));
    if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'err' => 'Falha no upload de ' . ($original ?: 'ficheiro') . '.'];
    }
    if ($original === '' || (string)($file['tmp_name'] ?? '') === '') {
        return ['ok' => false, 'err' => 'Ficheiro invalido.'];
    }

    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxBytes) {
        return ['ok' => false, 'err' => 'O ficheiro "' . $original . '" excede o limite permitido.'];
    }

    $ext = strtolower((string)pathinfo($original, PATHINFO_EXTENSION));
    $mime = loona_upload_mime((string)$file['tmp_name']);
    if ($ext === '' || !isset($allowedTypes[$mime]) || !in_array($ext, $allowedTypes[$mime], true)) {
        return ['ok' => false, 'err' => 'Tipo de ficheiro nao permitido: ' . $original . '.'];
    }

    // Sem IA visual: a moderacao de imagens usa nome do ficheiro e texto associado.
    $mod = loona_moderation_check($original . ' ' . $associatedText);
    if (!$mod['ok']) {
        return ['ok' => false, 'err' => loona_moderation_error_message($mod)];
    }

    return [
        'ok' => true,
        'name' => $original,
        'tmp_name' => (string)$file['tmp_name'],
        'size' => $size,
        'mime' => $mime,
        'ext' => $ext,
        'is_image' => str_starts_with($mime, 'image/'),
    ];
}

function loona_format_bytes(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1, ',', ' ') . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1, ',', ' ') . ' KB';
    }
    return $bytes . ' B';
}

function loona_ensure_message_attachments_table(?mysqli $db): void
{
    static $done = false;
    if ($done || !$db) {
        return;
    }

    try {
        $db->query(
            'CREATE TABLE IF NOT EXISTS mensagem_anexos (
                id_anexo BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                id_mensagem BIGINT UNSIGNED NOT NULL,
                url VARCHAR(255) NOT NULL,
                nome_original VARCHAR(255) NULL,
                mime VARCHAR(80) NULL,
                tamanho_bytes BIGINT UNSIGNED NULL,
                criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_msg_anexos_msg (id_mensagem)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );

        $cols = [];
        $result = $db->query('SHOW COLUMNS FROM mensagem_anexos');
        while ($row = $result->fetch_assoc()) {
            $cols[$row['Field']] = true;
        }
        if (empty($cols['nome_original'])) {
            $db->query('ALTER TABLE mensagem_anexos ADD nome_original VARCHAR(255) NULL AFTER url');
        }
        if (empty($cols['criado_em'])) {
            $db->query('ALTER TABLE mensagem_anexos ADD criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP');
        }
    } catch (Throwable) {
        // Attachment support should degrade without breaking the chat page.
    }

    $done = true;
}

function loona_fetch_message_attachments(?mysqli $db, array $messageIds): array
{
    if (!$db || $messageIds === []) {
        return [];
    }

    loona_ensure_message_attachments_table($db);
    $ids = array_values(array_unique(array_filter(array_map('intval', $messageIds), static fn(int $id): bool => $id > 0)));
    if ($ids === []) {
        return [];
    }

    try {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));
        $stmt = $db->prepare(
            'SELECT id_anexo, id_mensagem, url, nome_original, mime, tamanho_bytes
               FROM mensagem_anexos
              WHERE id_mensagem IN (' . $placeholders . ')
              ORDER BY id_anexo ASC'
        );
        $bind = [$types];
        foreach ($ids as $k => $_) {
            $bind[] = &$ids[$k];
        }
        call_user_func_array([$stmt, 'bind_param'], $bind);
        $stmt->execute();

        $map = [];
        while ($row = $stmt->get_result()->fetch_assoc()) {
            $msgId = (int)$row['id_mensagem'];
            $map[$msgId][] = loona_public_attachment($row);
        }

        return $map;
    } catch (Throwable) {
        return [];
    }
}

function loona_public_attachment(array $row): array
{
    $id = (int)($row['id_anexo'] ?? 0);
    $mime = (string)($row['mime'] ?? '');
    $name = trim((string)($row['nome_original'] ?? ''));
    if ($name === '') {
        $name = basename((string)($row['url'] ?? 'anexo'));
    }
    $size = (int)($row['tamanho_bytes'] ?? 0);

    return [
        'id' => $id,
        'nome' => $name,
        'mime' => $mime,
        'tamanho' => $size,
        'tamanho_fmt' => $size > 0 ? loona_format_bytes($size) : '',
        'is_image' => str_starts_with($mime, 'image/'),
        'download_url' => '/PAP/api/msg_attachment.php?id=' . $id,
        'view_url' => '/PAP/api/msg_attachment.php?id=' . $id . '&view=1',
    ];
}

function table_label(string $table): string
{
    return ucwords(str_replace('_', ' ', $table));
}


function condition_info(string $condicao): array
{
    return match ($condicao) {
        'novo'      => ['label' => 'Novo',       'class' => 'cond-novo',      'color' => '#22b573'],
        'como_novo' => ['label' => 'Como novo',  'class' => 'cond-como-novo', 'color' => '#0cb8a8'],
        'bom'       => ['label' => 'Bom estado', 'class' => 'cond-bom',       'color' => '#4898d4'],
        'razoavel'  => ['label' => 'Razoável',   'class' => 'cond-razoavel',  'color' => '#f5a020'],
        'para_pecas'=> ['label' => 'Para peças', 'class' => 'cond-pecas',     'color' => '#e05050'],
        default     => ['label' => $condicao ?: 'Desconhecido', 'class' => 'cond-usado', 'color' => '#aaa'],
    };
}

function user_level(int $totalSales): array
{
    return match (true) {
        $totalSales >= 200 => ['nivel' => 7, 'nome' => 'Mestre',       'cor' => '#f5a020'],
        $totalSales >= 100 => ['nivel' => 6, 'nome' => 'Especialista', 'cor' => '#0cb8a8'],
        $totalSales >= 60  => ['nivel' => 5, 'nome' => 'Avançado',     'cor' => '#4898d4'],
        $totalSales >= 30  => ['nivel' => 4, 'nome' => 'Experiente',   'cor' => '#22b573'],
        $totalSales >= 15  => ['nivel' => 3, 'nome' => 'Regular',      'cor' => '#3a88d4'],
        $totalSales >= 5   => ['nivel' => 2, 'nome' => 'Aprendiz',     'cor' => '#6e90b0'],
        default            => ['nivel' => 1, 'nome' => 'Iniciante',    'cor' => '#a0b8cc'],
    };
}

function xp_level(int $xp): array
{
    $xp = max(0, $xp);
    $level = min(50, (int) floor($xp / 250) + 1);
    $currentFloor = ($level - 1) * 250;
    $nextFloor = $level >= 50 ? $currentFloor : $level * 250;
    $progress = $level >= 50 ? 100 : (int) min(100, round(($xp - $currentFloor) / 250 * 100));

    return [
        'nivel' => $level,
        'nome' => match (true) {
            $level >= 30 => 'Mestre',
            $level >= 20 => 'Especialista',
            $level >= 12 => 'Avancado',
            $level >= 6  => 'Regular',
            $level >= 3  => 'Aprendiz',
            default      => 'Iniciante',
        },
        'xp_atual' => $xp,
        'xp_proximo' => $nextFloor,
        'progresso' => $progress,
        'cor' => match (true) {
            $level >= 30 => '#f5a020',
            $level >= 20 => '#0cb8a8',
            $level >= 12 => '#4898d4',
            $level >= 6  => '#22b573',
            $level >= 3  => '#3a88d4',
            default      => '#6e90b0',
        },
    ];
}

function gamification_ensure_schema(?mysqli $db): void
{
    static $done = false;
    if ($done) {
        return;
    }
    if (!$db) {
        return;
    }

    try {
        $db->query(
            "CREATE TABLE IF NOT EXISTS badges (
                id_badge BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                nome VARCHAR(80) NOT NULL UNIQUE,
                descricao VARCHAR(255) NULL,
                icon_url VARCHAR(255) NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $db->query(
            "CREATE TABLE IF NOT EXISTS gamificacao_perfil (
                id_utilizador BIGINT UNSIGNED NOT NULL PRIMARY KEY,
                xp INT UNSIGNED NOT NULL DEFAULT 0,
                nivel INT UNSIGNED NOT NULL DEFAULT 1,
                trust_score DECIMAL(5,2) NOT NULL DEFAULT 0,
                total_vendas INT UNSIGNED NOT NULL DEFAULT 0,
                total_reviews INT UNSIGNED NOT NULL DEFAULT 0,
                streak_dias INT UNSIGNED NOT NULL DEFAULT 0,
                atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $db->query(
            "CREATE TABLE IF NOT EXISTS utilizador_badges (
                id_utilizador BIGINT UNSIGNED NOT NULL,
                id_badge BIGINT UNSIGNED NOT NULL,
                ganho_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id_utilizador, id_badge),
                KEY idx_badge (id_badge)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );

        foreach ([
            'trust_score' => 'DECIMAL(5,2) NOT NULL DEFAULT 0',
            'total_vendas' => 'INT UNSIGNED NOT NULL DEFAULT 0',
            'total_reviews' => 'INT UNSIGNED NOT NULL DEFAULT 0',
        ] as $col => $def) {
            if (!db_column_exists($db, 'gamificacao_perfil', $col)) {
                $db->query("ALTER TABLE gamificacao_perfil ADD COLUMN `$col` $def AFTER nivel");
            }
        }
        $done = true;
    } catch (Throwable) {
        // Gamification must not break the marketplace flow.
    }
}

function gamification_badge_catalog(): array
{
    return [
        'primeira_venda' => ['Primeira venda', 'Concluiu a primeira venda paga.', 'sale'],
        'primeiro_pagamento' => ['Primeiro pagamento', 'Fez o primeiro pagamento na Loona.', 'payment'],
        'cinco_vendas' => ['5 vendas', 'Concluiu cinco vendas pagas.', '5'],
        'perfil_completo' => ['Perfil completo', 'Completou os dados principais do perfil.', 'profile'],
        'vendedor_bem_avaliado' => ['Vendedor bem avaliado', 'Mantem media de 4.5 estrelas ou mais.', 'star'],
    ];
}

function gamification_award_badge(?mysqli $db, int $userId, string $code): void
{
    if (!$db || $userId <= 0) {
        return;
    }

    $catalog = gamification_badge_catalog();
    if (!isset($catalog[$code])) {
        return;
    }

    [$name, $desc, $icon] = $catalog[$code];
    try {
        $stmt = $db->prepare('INSERT IGNORE INTO badges (nome, descricao, icon_url) VALUES (?, ?, ?)');
        $stmt->bind_param('sss', $name, $desc, $icon);
        $stmt->execute();

        $idStmt = $db->prepare('SELECT id_badge FROM badges WHERE nome = ? LIMIT 1');
        $idStmt->bind_param('s', $name);
        $idStmt->execute();
        $badgeId = (int)($idStmt->get_result()->fetch_assoc()['id_badge'] ?? 0);
        if ($badgeId <= 0) {
            return;
        }

        $award = $db->prepare('INSERT IGNORE INTO utilizador_badges (id_utilizador, id_badge) VALUES (?, ?)');
        $award->bind_param('ii', $userId, $badgeId);
        $award->execute();
    } catch (Throwable) {
    }
}

function user_profile_completion(?mysqli $db, int $userId, ?array $user = null): array
{
    $items = [
        'foto' => false,
        'bio' => false,
        'interesses' => false,
        'data_nascimento' => false,
        'produto_publicado' => false,
    ];

    if ($db && $userId > 0) {
        try {
            if ($user === null) {
                $stmt = $db->prepare('SELECT * FROM utilizadores WHERE id_utilizador = ? LIMIT 1');
                $stmt->bind_param('i', $userId);
                $stmt->execute();
                $user = $stmt->get_result()->fetch_assoc() ?: [];
            }
            $items['foto'] = !empty($user['foto_perfil']);
            $items['bio'] = trim((string)($user['bio'] ?? '')) !== '';
            $items['interesses'] = trim((string)($user['interesses'] ?? '')) !== '';
            $items['data_nascimento'] = !empty($user['data_nascimento']);

            $p = $db->prepare('SELECT 1 FROM produtos WHERE id_vendedor = ? LIMIT 1');
            $p->bind_param('i', $userId);
            $p->execute();
            $items['produto_publicado'] = (bool)$p->get_result()->fetch_assoc();
        } catch (Throwable) {
        }
    }

    $done = array_sum(array_map(static fn ($v) => $v ? 1 : 0, $items));
    return [
        'items' => $items,
        'percent' => (int) round($done / max(1, count($items)) * 100),
        'complete' => $done === count($items),
    ];
}

function gamification_paid_counts(?mysqli $db, int $userId): array
{
    $counts = ['sales' => 0, 'payments' => 0, 'products' => 0];
    if (!$db || $userId <= 0) {
        return $counts;
    }

    try {
        if (db_table_exists($db, 'propostas')) {
            $s = $db->prepare("SELECT COUNT(*) c FROM propostas WHERE id_vendedor = ? AND estado = 'pago'");
            $s->bind_param('i', $userId);
            $s->execute();
            $counts['sales'] = (int)($s->get_result()->fetch_assoc()['c'] ?? 0);

            $p = $db->prepare("SELECT COUNT(*) c FROM propostas WHERE id_comprador = ? AND estado = 'pago'");
            $p->bind_param('i', $userId);
            $p->execute();
            $counts['payments'] = (int)($p->get_result()->fetch_assoc()['c'] ?? 0);
        }

        $pr = $db->prepare("SELECT COUNT(*) c FROM produtos WHERE id_vendedor = ? AND estado_anuncio = 'vendido'");
        $pr->bind_param('i', $userId);
        $pr->execute();
        $counts['products'] = (int)($pr->get_result()->fetch_assoc()['c'] ?? 0);
        $counts['sales'] = max($counts['sales'], $counts['products']);
    } catch (Throwable) {
    }

    return $counts;
}

function gamification_sync_user(?mysqli $db, int $userId): array
{
    $emptyLevel = xp_level(0);
    $empty = [
        'xp' => 0,
        'nivel' => $emptyLevel['nivel'],
        'nivel_nome' => $emptyLevel['nome'],
        'cor' => $emptyLevel['cor'],
        'progresso' => 0,
        'xp_proximo' => $emptyLevel['xp_proximo'],
        'trust_score' => 0.0,
        'trust_percent' => 0,
        'total_vendas' => 0,
        'total_reviews' => 0,
        'badges' => [],
        'completion' => ['percent' => 0, 'complete' => false, 'items' => []],
    ];

    if (!$db || $userId <= 0) {
        return $empty;
    }

    gamification_ensure_schema($db);
    $stats = get_seller_stats($db, $userId);
    $counts = gamification_paid_counts($db, $userId);
    $completion = user_profile_completion($db, $userId);

    $sales = max((int)$stats['total_vendas'], (int)$counts['sales']);
    $reviews = (int)$stats['total_reviews'];
    $trust = (float)$stats['trust_score'];
    $xp = ($sales * 120)
        + ((int)$counts['payments'] * 60)
        + ((int)$counts['products'] * 20)
        + ($reviews * 25)
        + ($completion['complete'] ? 100 : 0);
    $level = xp_level($xp);
    $trustPercent = (int) min(100, round(($trust / 5) * 100));

    try {
        $up = $db->prepare(
            'INSERT INTO gamificacao_perfil (id_utilizador, xp, nivel, trust_score, total_vendas, total_reviews)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                xp = VALUES(xp),
                nivel = VALUES(nivel),
                trust_score = VALUES(trust_score),
                total_vendas = VALUES(total_vendas),
                total_reviews = VALUES(total_reviews)'
        );
        $up->bind_param('iiidii', $userId, $xp, $level['nivel'], $trust, $sales, $reviews);
        $up->execute();

        if ($sales >= 1) {
            gamification_award_badge($db, $userId, 'primeira_venda');
        }
        if ((int)$counts['payments'] >= 1) {
            gamification_award_badge($db, $userId, 'primeiro_pagamento');
        }
        if ($sales >= 5) {
            gamification_award_badge($db, $userId, 'cinco_vendas');
        }
        if ($completion['complete']) {
            gamification_award_badge($db, $userId, 'perfil_completo');
        }
        if ($trust >= 4.5 && $reviews >= 3) {
            gamification_award_badge($db, $userId, 'vendedor_bem_avaliado');
        }
    } catch (Throwable) {
    }

    $badges = [];
    try {
        $b = $db->prepare(
            'SELECT b.nome, b.descricao, b.icon_url, ub.ganho_em
               FROM utilizador_badges ub
               JOIN badges b ON b.id_badge = ub.id_badge
              WHERE ub.id_utilizador = ?
              ORDER BY ub.ganho_em DESC, b.nome ASC'
        );
        $b->bind_param('i', $userId);
        $b->execute();
        $badges = $b->get_result()->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable) {
    }

    return [
        'xp' => $xp,
        'nivel' => $level['nivel'],
        'nivel_nome' => $level['nome'],
        'cor' => $level['cor'],
        'progresso' => $level['progresso'],
        'xp_proximo' => $level['xp_proximo'],
        'trust_score' => $trust,
        'trust_percent' => $trustPercent,
        'total_vendas' => $sales,
        'total_reviews' => $reviews,
        'badges' => $badges,
        'completion' => $completion,
    ];
}

function trust_stars_html(float $score): string
{
    $score  = max(0.0, min(5.0, $score));
    $full   = (int) floor($score);
    $half   = ($score - $full) >= 0.5 ? 1 : 0;
    $empty  = 5 - $full - $half;
    $html   = '<span class="trust-stars" aria-label="' . number_format($score, 1) . ' estrelas">';
    for ($i = 0; $i < $full;  $i++) $html .= '<span class="ts-full">★</span>';
    if ($half)                       $html .= '<span class="ts-half">★</span>';
    for ($i = 0; $i < $empty; $i++) $html .= '<span class="ts-empty">★</span>';
    $html .= '</span>';
    return $html;
}

function get_seller_stats(?mysqli $db, int $sellerId): array
{
    $empty = ['total_vendas' => 0, 'trust_score' => 0.0, 'total_reviews' => 0];
    if (!$db || $sellerId <= 0) return $empty;
    try {
        $totalVendas = 0;
        if (db_table_exists($db, 'propostas')) {
            $pv = $db->prepare("SELECT COUNT(*) AS n FROM propostas WHERE id_vendedor = ? AND estado = 'pago'");
            $pv->bind_param('i', $sellerId);
            $pv->execute();
            $totalVendas = (int)($pv->get_result()->fetch_assoc()['n'] ?? 0);
        }

        if (db_table_exists($db, 'encomenda_itens') && db_table_exists($db, 'encomendas')) {
            $sv = $db->prepare(
                'SELECT COUNT(DISTINCT e.id_encomenda) AS n FROM encomendas e
                 JOIN encomenda_itens ei ON ei.id_encomenda = e.id_encomenda
                 JOIN produtos p ON p.id_produto = ei.id_produto
                 WHERE p.id_vendedor = ? AND e.estado IN ("paga","em_preparacao","enviada","concluida")'
            );
            $sv->bind_param('i', $sellerId);
            $sv->execute();
            $totalVendas = max($totalVendas, (int)($sv->get_result()->fetch_row()[0] ?? 0));
        }

        $row = ['trust_score' => 0, 'total_reviews' => 0];
        if (db_table_exists($db, 'avaliacoes')) {
            $targetCol = db_column_exists($db, 'avaliacoes', 'id_avaliado') ? 'id_avaliado' : 'id_vendedor';
            $starsCol = db_column_exists($db, 'avaliacoes', 'estrelas') ? 'estrelas' : 'nota';
            if (db_column_exists($db, 'avaliacoes', $targetCol) && db_column_exists($db, 'avaliacoes', $starsCol)) {
                $sa = $db->prepare(
                    "SELECT COALESCE(AVG(`$starsCol`),0) AS trust_score, COUNT(*) AS total_reviews
                       FROM avaliacoes WHERE `$targetCol` = ?"
                );
                $sa->bind_param('i', $sellerId);
                $sa->execute();
                $row = $sa->get_result()->fetch_assoc() ?: $row;
            }
        }

        return [
            'total_vendas'  => $totalVendas,
            'trust_score'   => (float)($row['trust_score']  ?? 0.0),
            'total_reviews' => (int)  ($row['total_reviews'] ?? 0),
        ];

        // total_vendas: count orders where this user is the seller (via produtos → encomenda_itens)
        $hasItems = $db->query("SHOW TABLES LIKE 'encomenda_itens'")->num_rows > 0;
        if ($hasItems) {
            $sv = $db->prepare(
                'SELECT COUNT(DISTINCT e.id_encomenda) AS n FROM encomendas e
                 JOIN encomenda_itens ei ON ei.id_encomenda = e.id_encomenda
                 JOIN produtos p ON p.id_produto = ei.id_produto
                 WHERE p.id_vendedor = ? AND e.estado IN ("paga","em_preparacao","enviada","concluida")'
            );
            $sv->bind_param('i', $sellerId);
            $sv->execute();
            $totalVendas = (int)($sv->get_result()->fetch_row()[0] ?? 0);
        } else {
            $totalVendas = 0;
        }

        $sa = $db->prepare(
            'SELECT COALESCE(AVG(estrelas),0) AS trust_score, COUNT(*) AS total_reviews
             FROM avaliacoes WHERE id_avaliado = ?'
        );
        $sa->bind_param('i', $sellerId);
        $sa->execute();
        $row = $sa->get_result()->fetch_assoc();
        return [
            'total_vendas'  => $totalVendas,
            'trust_score'   => (float)($row['trust_score']  ?? 0.0),
            'total_reviews' => (int)  ($row['total_reviews'] ?? 0),
        ];
    } catch (Throwable) {
        return $empty;
    }
}

function save_user_photo(?string $base64orUrl, string $uploadDir): ?string
{
    if (!$base64orUrl || trim($base64orUrl) === '') return null;
    $v = trim($base64orUrl);
    if (str_starts_with($v, 'http://') || str_starts_with($v, 'https://') || str_starts_with($v, '/')) {
        return $v;
    }
    return null;
}

// ── Friendship functions ──────────────────────────────────────────────────────

function friendship_status(?mysqli $db, int $userId, int $otherId): string
{
    if (!$db || $userId <= 0 || $otherId <= 0 || $userId === $otherId) {
        return 'none';
    }

    $stmt = $db->prepare(
        'SELECT estado, id_remetente, id_destinatario
         FROM amizades
         WHERE (id_remetente = ? AND id_destinatario = ?)
            OR (id_remetente = ? AND id_destinatario = ?)
         LIMIT 1'
    );
    $stmt->bind_param('iiii', $userId, $otherId, $otherId, $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if (!$row) {
        return 'none';
    }

    $estado = $row['estado'];

    if ($estado === 'aceite') {
        return 'amigos';
    }
    if ($estado === 'bloqueada') {
        return 'bloqueada';
    }
    if ($estado === 'pendente') {
        if ((int) $row['id_remetente'] === $userId) {
            return 'pending_sent';
        }
        return 'pending_received';
    }

    return 'none';
}

function send_friend_request(?mysqli $db, int $from, int $to): bool
{
    if (!$db || $from <= 0 || $to <= 0 || $from === $to) {
        return false;
    }

    // Check for existing record between the two users
    $chk = $db->prepare(
        'SELECT id_amizade, estado
         FROM amizades
         WHERE (id_remetente = ? AND id_destinatario = ?)
            OR (id_remetente = ? AND id_destinatario = ?)
         LIMIT 1'
    );
    $chk->bind_param('iiii', $from, $to, $to, $from);
    $chk->execute();
    $existing = $chk->get_result()->fetch_assoc();

    if ($existing) {
        if ($existing['estado'] === 'recusada') {
            $upd = $db->prepare(
                'UPDATE amizades SET estado = \'pendente\', id_remetente = ?, id_destinatario = ?, atualizado_em = NOW()
                 WHERE id_amizade = ?'
            );
            $upd->bind_param('iii', $from, $to, $existing['id_amizade']);
            $upd->execute();
            return $upd->affected_rows > 0;
        }
        // Already exists with another state
        return false;
    }

    $ins = $db->prepare(
        'INSERT INTO amizades (id_remetente, id_destinatario, estado) VALUES (?, ?, \'pendente\')'
    );
    $ins->bind_param('ii', $from, $to);
    $ins->execute();

    return $ins->affected_rows > 0;
}

function respond_friend_request(?mysqli $db, int $requestId, int $userId, string $action): bool
{
    if (!$db || $requestId <= 0 || $userId <= 0) {
        return false;
    }

    $novoEstado = match ($action) {
        'aceitar' => 'aceite',
        'recusar' => 'recusada',
        default   => null,
    };

    if ($novoEstado === null) {
        return false;
    }

    $upd = $db->prepare(
        'UPDATE amizades
         SET estado = ?, atualizado_em = NOW()
         WHERE id_amizade = ?
           AND id_destinatario = ?'
    );
    $upd->bind_param('sii', $novoEstado, $requestId, $userId);
    $upd->execute();

    return $upd->affected_rows > 0;
}

function remove_friendship(?mysqli $db, int $userId, int $otherId): bool
{
    if (!$db || $userId <= 0 || $otherId <= 0) {
        return false;
    }

    $del = $db->prepare(
        'DELETE FROM amizades
         WHERE (id_remetente = ? AND id_destinatario = ?)
            OR (id_remetente = ? AND id_destinatario = ?)'
    );
    $del->bind_param('iiii', $userId, $otherId, $otherId, $userId);
    $del->execute();

    return $del->affected_rows > 0;
}

function get_friends(?mysqli $db, int $userId): array
{
    if (!$db || $userId <= 0) {
        return [];
    }

    $stmt = $db->prepare(
        'SELECT u.id_utilizador, u.nome, u.username, u.foto_perfil,
                a.atualizado_em AS amizade_desde
         FROM amizades a
         JOIN utilizadores u
           ON u.id_utilizador = IF(a.id_remetente = ?, a.id_destinatario, a.id_remetente)
         WHERE (a.id_remetente = ? OR a.id_destinatario = ?)
           AND a.estado = \'aceite\'
         ORDER BY a.atualizado_em DESC'
    );
    $stmt->bind_param('iii', $userId, $userId, $userId);
    $stmt->execute();

    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function get_pending_requests(?mysqli $db, int $userId): array
{
    if (!$db || $userId <= 0) {
        return [];
    }

    $stmt = $db->prepare(
        'SELECT a.id_amizade, a.id_remetente, u.nome, u.username, u.foto_perfil, a.criado_em
         FROM amizades a
         JOIN utilizadores u ON u.id_utilizador = a.id_remetente
         WHERE a.id_destinatario = ?
           AND a.estado = \'pendente\'
         ORDER BY a.criado_em DESC'
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();

    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function get_sent_requests(?mysqli $db, int $userId): array
{
    if (!$db || $userId <= 0) {
        return [];
    }

    $stmt = $db->prepare(
        'SELECT a.id_amizade, a.id_destinatario, u.nome, u.username, u.foto_perfil, a.criado_em
         FROM amizades a
         JOIN utilizadores u ON u.id_utilizador = a.id_destinatario
         WHERE a.id_remetente = ?
           AND a.estado = \'pendente\'
         ORDER BY a.criado_em DESC'
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();

    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function pending_friend_count(?mysqli $db, int $userId): int
{
    if (!$db || $userId <= 0) {
        return 0;
    }

    $stmt = $db->prepare(
        'SELECT COUNT(*) AS total
         FROM amizades
         WHERE id_destinatario = ?
           AND estado = \'pendente\''
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();

    return (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);
}

function feed_user_preferences(?mysqli $db, int $userId): array
{
    $default = [
        'interesses'  => [],
        'estilo'      => '',
        'genero'      => '',
        'moeda'       => 'EUR',
        't_calcas'    => '',
        't_camisola'  => '',
        't_sapatos'   => '',
    ];

    if (!$db || $userId <= 0) {
        return $default;
    }

    $stmt = $db->prepare(
        'SELECT interesses, estilo_roupa, genero, moeda_preferida,
                tamanho_calcas, tamanho_camisola, tamanho_sapatos
         FROM utilizadores WHERE id_utilizador = ? LIMIT 1'
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if (!$row) {
        return $default;
    }

    $rawInteresses = trim((string) ($row['interesses'] ?? ''));
    $tokens = [];
    if ($rawInteresses !== '') {
        foreach (preg_split('/[,;\\s]+/u', $rawInteresses) as $t) {
            $t = trim(mb_strtolower($t));
            if ($t !== '' && mb_strlen($t) >= 3) {
                $tokens[] = $t;
            }
        }
    }

    return [
        'interesses' => array_slice(array_unique($tokens), 0, 6),
        'estilo'     => trim((string) ($row['estilo_roupa'] ?? '')),
        'genero'     => trim((string) ($row['genero'] ?? '')),
        'moeda'      => trim((string) ($row['moeda_preferida'] ?? 'EUR')) ?: 'EUR',
        't_calcas'   => trim((string) ($row['tamanho_calcas'] ?? '')),
        't_camisola' => trim((string) ($row['tamanho_camisola'] ?? '')),
        't_sapatos'  => trim((string) ($row['tamanho_sapatos'] ?? '')),
    ];
}

function feed_products(?mysqli $db, array $prefs, int $excludeUserId, int $offset, int $limit): array
{
    if (!$db) {
        return [];
    }

    $offset = max(0, $offset);
    $limit  = max(1, min(20, $limit));

    $scoreParts = [];
    $types = '';
    $params = [];

    foreach ($prefs['interesses'] as $tok) {
        $needle = '%' . $tok . '%';
        $scoreParts[] = '(CASE WHEN c.nome LIKE ? THEN 18 ELSE 0 END)';
        $scoreParts[] = '(CASE WHEN p.titulo LIKE ? THEN 12 ELSE 0 END)';
        $scoreParts[] = '(CASE WHEN p.descricao LIKE ? THEN 6 ELSE 0 END)';
        $scoreParts[] = '(CASE WHEN COALESCE(m.nome,\'\') LIKE ? THEN 8 ELSE 0 END)';
        $types .= 'ssss';
        $params[] = $needle;
        $params[] = $needle;
        $params[] = $needle;
        $params[] = $needle;
    }

    if ($prefs['estilo'] !== '') {
        $needle = '%' . $prefs['estilo'] . '%';
        $scoreParts[] = '(CASE WHEN p.titulo LIKE ? OR p.descricao LIKE ? THEN 14 ELSE 0 END)';
        $types .= 'ss';
        $params[] = $needle;
        $params[] = $needle;
    }

    if ($prefs['genero'] !== '') {
        $needle = '%' . $prefs['genero'] . '%';
        $scoreParts[] = '(CASE WHEN p.titulo LIKE ? OR p.descricao LIKE ? THEN 7 ELSE 0 END)';
        $types .= 'ss';
        $params[] = $needle;
        $params[] = $needle;
    }

    if (!empty($prefs['moeda'])) {
        $scoreParts[] = '(CASE WHEN p.moeda = ? THEN 3 ELSE 0 END)';
        $types .= 's';
        $params[] = $prefs['moeda'];
    }

    $scoreParts[] = '(CASE WHEN p.criado_em > (NOW() - INTERVAL 7 DAY) THEN 4 ELSE 0 END)';
    $scoreParts[] = '(LEAST(p.visualizacoes, 50) / 25)';

    $scoreSql = $scoreParts === [] ? '0' : implode(' + ', $scoreParts);

    $where = ['p.estado_anuncio = "ativo"'];
    if ($excludeUserId > 0) {
        $where[] = 'p.id_vendedor <> ?';
        $types .= 'i';
        $params[] = $excludeUserId;
    }
    $whereSql = ' WHERE ' . implode(' AND ', $where);

    $sql = '
        SELECT
            p.id_produto, p.id_vendedor, p.titulo, p.descricao, p.preco, p.moeda,
            p.condicao, p.tipo, p.localizacao, p.negociavel, p.visualizacoes, p.criado_em,
            c.id_categoria, c.nome AS categoria_nome,
            m.nome AS marca_nome,
            u.nome AS vendedor_nome, u.foto_perfil AS vendedor_foto,
            img.url_imagem,
            (' . $scoreSql . ') AS score
        FROM produtos p
        JOIN categorias c ON c.id_categoria = p.id_categoria
        JOIN utilizadores u ON u.id_utilizador = p.id_vendedor
        LEFT JOIN marcas m ON m.id_marca = p.id_marca
        LEFT JOIN (
            SELECT id_produto, MIN(url_imagem) AS url_imagem
            FROM produto_imagens GROUP BY id_produto
        ) img ON img.id_produto = p.id_produto'
        . $whereSql .
        ' ORDER BY score DESC, p.criado_em DESC, p.id_produto DESC
          LIMIT ? OFFSET ?';

    $types  .= 'ii';
    $params[] = $limit;
    $params[] = $offset;

    $stmt = $db->prepare($sql);
    if ($types !== '' && $params !== []) {
        $bind = [$types];
        foreach ($params as $k => $_) {
            $bind[] = &$params[$k];
        }
        call_user_func_array([$stmt, 'bind_param'], $bind);
    }
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
