<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/app.php';

if (!is_logged_in()) {
    echo json_encode([
        'ok' => false,
        'mensagens_nao_lidas' => 0,
        'notificacoes_nao_lidas' => 0,
    ]);
    exit;
}

echo json_encode([
    'ok' => true,
    'mensagens_nao_lidas' => unread_message_count($db),
    'notificacoes_nao_lidas' => unread_notification_count($db),
    'ts' => time(),
]);
