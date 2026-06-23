<?php
chdir(__DIR__ . '/..');
require_once 'config/db.php';

echo "=== produtos columns ===" . PHP_EOL;
$r = $db->query('DESCRIBE produtos');
while ($row = $r->fetch_assoc()) echo $row['Field'] . ' (' . $row['Type'] . ')' . PHP_EOL;

echo PHP_EOL . "=== last product ===" . PHP_EOL;
$r2 = $db->query('SELECT * FROM produtos ORDER BY id_produto DESC LIMIT 1');
$row = $r2->fetch_assoc();
if ($row) foreach ($row as $k => $v) echo $k . ': ' . $v . PHP_EOL;
else echo 'Nenhum produto' . PHP_EOL;

echo PHP_EOL . "=== utilizadores columns ===" . PHP_EOL;
$r3 = $db->query('DESCRIBE utilizadores');
while ($row = $r3->fetch_assoc()) echo $row['Field'] . ' (' . $row['Type'] . ')' . PHP_EOL;

echo PHP_EOL . "=== catalog query test ===" . PHP_EOL;
try {
    $res = $db->query('
        SELECT p.id_produto, p.titulo, p.estado_anuncio, c.nome AS cat, u.nome AS vendedor
        FROM produtos p
        JOIN categorias c ON c.id_categoria = p.id_categoria
        JOIN utilizadores u ON u.id_utilizador = p.id_vendedor
        WHERE p.estado_anuncio = "ativo"
        LIMIT 5
    ');
    $rows = $res->fetch_all(MYSQLI_ASSOC);
    if ($rows) foreach ($rows as $r) echo $r['titulo'] . ' | ' . $r['cat'] . ' | ' . $r['vendedor'] . PHP_EOL;
    else echo 'Query OK mas 0 resultados' . PHP_EOL;
} catch (Throwable $e) {
    echo 'ERRO: ' . $e->getMessage() . PHP_EOL;
}
