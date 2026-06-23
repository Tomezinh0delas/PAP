<?php
chdir(__DIR__ . '/..');
require_once 'config/db.php';

// Fix products with empty estado_anuncio → set to 'ativo'
$r = $db->query("UPDATE produtos SET estado_anuncio='ativo' WHERE estado_anuncio='' OR estado_anuncio IS NULL");
echo 'Produtos corrigidos (estado_anuncio): ' . $db->affected_rows . PHP_EOL;

// Show all products now
$r2 = $db->query('SELECT id_produto, titulo, estado_anuncio, condicao, id_categoria FROM produtos');
while ($row = $r2->fetch_assoc()) {
    echo $row['id_produto'] . ' | ' . $row['titulo'] . ' | estado=' . $row['estado_anuncio'] . ' | cond=' . $row['condicao'] . ' | cat=' . $row['id_categoria'] . PHP_EOL;
}
