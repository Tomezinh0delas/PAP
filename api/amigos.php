<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/app.php';

header('Content-Type: application/json; charset=utf-8');

// Only accept POST
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'err' => 'Método não permitido.']);
    exit;
}

// Require login
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'err' => 'Sessão expirada. Faz login novamente.']);
    exit;
}

$me   = current_user_id();
$acao = trim($_POST['acao'] ?? '');
$minorBlock = user_action_block_reason($db, $me, 'amigos');
if ($minorBlock !== null) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'err' => $minorBlock]);
    exit;
}

switch ($acao) {

    case 'enviar':
        $dest = (int) ($_POST['destinatario'] ?? 0);
        if ($dest <= 0) {
            echo json_encode(['ok' => false, 'err' => 'Destinatário inválido.']);
            exit;
        }
        if ($dest === $me) {
            echo json_encode(['ok' => false, 'err' => 'Não podes adicionar-te a ti próprio.']);
            exit;
        }
        $ok = send_friend_request($db, $me, $dest);
        echo json_encode($ok
            ? ['ok' => true]
            : ['ok' => false, 'err' => 'Não foi possível enviar o pedido. Já existe um pedido pendente ou já são amigos.']
        );
        break;

    case 'aceitar':
        $idAmizade = (int) ($_POST['id_amizade'] ?? 0);
        if ($idAmizade <= 0) {
            echo json_encode(['ok' => false, 'err' => 'Pedido inválido.']);
            exit;
        }
        $ok = respond_friend_request($db, $idAmizade, $me, 'aceitar');
        echo json_encode($ok
            ? ['ok' => true]
            : ['ok' => false, 'err' => 'Não foi possível aceitar o pedido.']
        );
        break;

    case 'recusar':
        $idAmizade = (int) ($_POST['id_amizade'] ?? 0);
        if ($idAmizade <= 0) {
            echo json_encode(['ok' => false, 'err' => 'Pedido inválido.']);
            exit;
        }
        $ok = respond_friend_request($db, $idAmizade, $me, 'recusar');
        echo json_encode($ok
            ? ['ok' => true]
            : ['ok' => false, 'err' => 'Não foi possível recusar o pedido.']
        );
        break;

    case 'remover':
        $outro = (int) ($_POST['outro'] ?? 0);
        if ($outro <= 0) {
            echo json_encode(['ok' => false, 'err' => 'Utilizador inválido.']);
            exit;
        }
        $ok = remove_friendship($db, $me, $outro);
        echo json_encode($ok
            ? ['ok' => true]
            : ['ok' => false, 'err' => 'Não foi possível remover a amizade.']
        );
        break;

    default:
        http_response_code(400);
        echo json_encode(['ok' => false, 'err' => 'Ação desconhecida.']);
        break;
}
