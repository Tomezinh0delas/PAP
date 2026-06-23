<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/app.php';
require_once __DIR__ . '/../includes/feed_card.php';

header('Content-Type: application/json; charset=utf-8');

if (!$db) {
    echo json_encode(['ok' => false, 'error' => 'db_unavailable']);
    exit;
}

$viewer   = current_user($db);
$viewerId = $viewer ? (int) $viewer['id_utilizador'] : 0;

$offset = max(0, (int) ($_GET['offset'] ?? 0));
$limit  = max(1, min(8, (int) ($_GET['limit'] ?? 4)));

$prefs    = feed_user_preferences($db, $viewerId);
$products = feed_products($db, $prefs, $viewerId, $offset, $limit);

$html = [];
foreach ($products as $p) {
    $html[] = render_feed_card($p, $viewerId);
}

echo json_encode([
    'ok'      => true,
    'count'   => count($html),
    'offset'  => $offset + count($html),
    'hasMore' => count($html) >= $limit,
    'html'    => $html,
]);
