<?php
chdir(__DIR__ . '/..');
require_once 'config/db.php';
$r = $db->query("SHOW FULL COLUMNS FROM mensagens WHERE Field='tipo'");
print_r($r->fetch_assoc());
$r2 = $db->query("SELECT id_mensagem, tipo, LEFT(mensagem,30) AS msg FROM mensagens LIMIT 5");
while($row=$r2->fetch_assoc()) print_r($row);
