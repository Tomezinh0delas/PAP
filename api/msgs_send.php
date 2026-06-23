<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/app.php';

if (!is_logged_in()) { echo json_encode(['ok' => false, 'err' => 'auth']); exit; }

$me     = current_user_id();
$convId = (int)($_POST['conversa'] ?? 0);
$texto  = trim((string)($_POST['texto'] ?? ''));
$files  = loona_uploaded_file_entries('anexos');

if ($convId <= 0 || ($texto === '' && $files === [])) {
    echo json_encode(['ok' => false, 'err' => 'dados invalidos']); exit;
}
if (!$db || !can_access_conversation($db, $convId, $me)) {
    echo json_encode(['ok' => false, 'err' => 'acesso negado']); exit;
}

if (count($files) > 5) {
    echo json_encode(['ok' => false, 'err' => 'Podes enviar no maximo 5 anexos por mensagem.']); exit;
}

$validFiles = [];
foreach ($files as $file) {
    // No chat, a moderacao sensivel aplica-se aos anexos pelo nome/tipo do ficheiro.
    // O texto normal da conversa continua livre entre utilizadores.
    $valid = loona_validate_uploaded_file($file, loona_allowed_chat_attachment_types(), 8 * 1024 * 1024);
    if (!$valid['ok']) {
        echo json_encode(['ok' => false, 'err' => $valid['err']]); exit;
    }
    $validFiles[] = $valid;
}

$tipo = 'texto';
if ($texto === '' && $validFiles !== []) {
    $nonImages = array_filter($validFiles, static fn(array $file): bool => empty($file['is_image']));
    $tipo = $nonImages === [] ? 'imagem' : 'ficheiro';
}

$newId = 0;
$stored = [];
try {
    loona_ensure_message_attachments_table($db);
    $db->begin_transaction();

    $ins  = $db->prepare('INSERT INTO mensagens (id_conversa, id_remetente, tipo, mensagem) VALUES (?,?,?,?)');
    $ins->bind_param('iiss', $convId, $me, $tipo, $texto);
    $ins->execute();
    $newId = (int)$ins->insert_id;

    if ($validFiles !== []) {
        $year = date('Y');
        $uploadDir = __DIR__ . '/../uploads/mensagens/' . $year . '/';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
            throw new RuntimeException('Nao foi possivel preparar a pasta de anexos.');
        }

        $att = $db->prepare(
            'INSERT INTO mensagem_anexos (id_mensagem, url, nome_original, mime, tamanho_bytes)
             VALUES (?, ?, ?, ?, ?)'
        );
        foreach ($validFiles as $file) {
            $name = bin2hex(random_bytes(16)) . '.' . $file['ext'];
            $target = $uploadDir . $name;
            if (!move_uploaded_file($file['tmp_name'], $target)) {
                throw new RuntimeException('Falha ao guardar anexo.');
            }
            $stored[] = $target;
            $url = '/PAP/uploads/mensagens/' . $year . '/' . $name;
            $size = (int)$file['size'];
            $att->bind_param('isssi', $newId, $url, $file['name'], $file['mime'], $size);
            $att->execute();
        }
    }

    $upd = $db->prepare('UPDATE conversas SET ultima_mensagem_em = NOW() WHERE id_conversa = ?');
    $upd->bind_param('i', $convId);
    $upd->execute();

    $db->commit();
} catch (Throwable) {
    try { $db->rollback(); } catch (Throwable) {}
    foreach ($stored as $path) {
        if (is_file($path)) @unlink($path);
    }
    echo json_encode(['ok' => false, 'err' => 'Nao foi possivel enviar a mensagem.']); exit;
}

$attachmentsMap = loona_fetch_message_attachments($db, [$newId]);
$attachments = $attachmentsMap[$newId] ?? [];

$user = current_user($db);
$otherUserId = conversation_other_user($db, $convId, $me);
if ($otherUserId) {
    $snippetBase = $texto !== '' ? $texto : (count($attachments) . ' anexo(s)');
    $snippet = mb_strimwidth($snippetBase, 0, 80, '...');
    create_notification($db, $otherUserId, 'mensagem', 'Nova mensagem de ' . ($user['nome'] ?? 'Utilizador') . ': ' . $snippet, $convId);
}

echo json_encode([
    'ok'  => true,
    'msg' => [
        'id'      => $newId,
        'meu'     => true,
        'tipo'    => $tipo,
        'texto'   => $texto,
        'anexos'  => $attachments,
        'hora'    => (new DateTimeImmutable())->format('H:i'),
        'nome'    => $user['nome'] ?? '',
        'foto'    => $user['foto_perfil'] ?? '',
        'inicial' => mb_strtoupper(mb_substr($user['nome'] ?? 'U', 0, 1)),
    ],
]);
