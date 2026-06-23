<?php
chdir(__DIR__ . '/..');
require_once 'config/db.php';

$db->query("
CREATE TABLE IF NOT EXISTS propostas (
    id_proposta    BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_conversa    BIGINT UNSIGNED NOT NULL,
    id_comprador   BIGINT UNSIGNED NOT NULL,
    id_vendedor    BIGINT UNSIGNED NOT NULL,
    id_produto     BIGINT UNSIGNED,
    preco_proposto DECIMAL(10,2) NOT NULL,
    estado         ENUM('pendente','aceite','recusada','cancelada') NOT NULL DEFAULT 'pendente',
    criado_em      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");
echo "propostas: " . ($db->errno ? $db->error : "OK") . PHP_EOL;

// Make sure conversas tracks ultima_mensagem_em (already exists)
echo "Done\n";
