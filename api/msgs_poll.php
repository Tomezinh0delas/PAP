<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/app.php';

if (!is_logged_in()) { echo json_encode(['msgs' => []]); exit; }

$me     = current_user_id();
$convId = (int)($_GET['conversa'] ?? 0);
$since  = (int)($_GET['since']    ?? 0);

if ($convId <= 0 || !$db || !can_access_conversation($db, $convId, $me)) {
    echo json_encode(['msgs' => []]); exit;
}

// Mark new messages as read
mark_conversation_read($db, $convId, $me);

$st = $db->prepare(
    'SELECT m.id_mensagem, m.id_remetente, m.tipo, m.mensagem, m.criado_em,
            u.nome, u.foto_perfil
     FROM mensagens m
     JOIN utilizadores u ON u.id_utilizador = m.id_remetente
     WHERE m.id_conversa = ? AND m.id_mensagem > ?
     ORDER BY m.criado_em ASC'
);
$st->bind_param('ii', $convId, $since);
$st->execute();
$rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
$attachmentsMap = loona_fetch_message_attachments($db, array_column($rows, 'id_mensagem'));

$msgs = [];
foreach ($rows as $r) {
    $id = (int)$r['id_mensagem'];
    $msgs[] = [
        'id'      => $id,
        'meu'     => (int)$r['id_remetente'] === $me,
        'tipo'    => $r['tipo'],
        'texto'   => $r['mensagem'],
        'anexos'  => $attachmentsMap[$id] ?? [],
        'hora'    => (new DateTimeImmutable($r['criado_em']))->format('H:i'),
        'nome'    => $r['nome'],
        'foto'    => $r['foto_perfil'] ?? '',
        'inicial' => mb_strtoupper(mb_substr($r['nome'], 0, 1)),
    ];
}

echo json_encode([
    'msgs' => $msgs,
    'mensagens_nao_lidas' => unread_message_count($db),
]);
