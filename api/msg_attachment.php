<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/app.php';

if (!is_logged_in()) {
    http_response_code(401);
    exit;
}

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0 || !$db) {
    http_response_code(404);
    exit;
}

loona_ensure_message_attachments_table($db);

try {
    $stmt = $db->prepare(
        'SELECT a.*, m.id_conversa
           FROM mensagem_anexos a
           JOIN mensagens m ON m.id_mensagem = a.id_mensagem
          WHERE a.id_anexo = ?
          LIMIT 1'
    );
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
} catch (Throwable) {
    $row = null;
}

if (!$row || !can_access_conversation($db, (int)$row['id_conversa'], current_user_id())) {
    http_response_code(404);
    exit;
}

$urlPath = (string)(parse_url((string)$row['url'], PHP_URL_PATH) ?: '');
$prefix = '/PAP/uploads/mensagens/';
if (!str_starts_with($urlPath, $prefix)) {
    http_response_code(403);
    exit;
}

$relative = substr($urlPath, strlen('/PAP/'));
$base = realpath(__DIR__ . '/../uploads/mensagens');
$file = realpath(__DIR__ . '/../' . $relative);
if (!$base || !$file || !str_starts_with($file, $base . DIRECTORY_SEPARATOR) || !is_file($file)) {
    http_response_code(404);
    exit;
}

$mime = (string)($row['mime'] ?? 'application/octet-stream');
$name = trim((string)($row['nome_original'] ?? ''));
if ($name === '') {
    $name = basename($file);
}
$disposition = (isset($_GET['view']) && str_starts_with($mime, 'image/')) ? 'inline' : 'attachment';

header('X-Content-Type-Options: nosniff');
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($file));
header('Content-Disposition: ' . $disposition . '; filename="' . str_replace('"', '', $name) . '"');
readfile($file);
