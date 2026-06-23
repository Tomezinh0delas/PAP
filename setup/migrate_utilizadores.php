<?php
chdir(__DIR__ . '/..');
require_once 'config/db.php';

$cols = [
    'lingua'           => "VARCHAR(10)  NOT NULL DEFAULT 'pt'",
    'moeda_preferida'  => "CHAR(3)      NOT NULL DEFAULT 'EUR'",
    'pais'             => "VARCHAR(80)  DEFAULT NULL",
    'cidade'           => "VARCHAR(80)  DEFAULT NULL",
    'genero'           => "VARCHAR(20)  NOT NULL DEFAULT ''",
    'tamanho_calcas'   => "VARCHAR(10)  NOT NULL DEFAULT ''",
    'tamanho_camisola' => "VARCHAR(10)  NOT NULL DEFAULT ''",
    'tamanho_sapatos'  => "VARCHAR(10)  NOT NULL DEFAULT ''",
    'estilo_roupa'     => "VARCHAR(40)  NOT NULL DEFAULT ''",
    'interesses'       => "VARCHAR(255) NOT NULL DEFAULT ''",
];

foreach ($cols as $col => $def) {
    $exists = $db->query("SHOW COLUMNS FROM utilizadores LIKE '$col'")->num_rows > 0;
    if ($exists) {
        echo "$col — já existe, skip\n";
    } else {
        $db->query("ALTER TABLE utilizadores ADD COLUMN $col $def");
        echo "$col — adicionada\n";
    }
}
echo "Done\n";
