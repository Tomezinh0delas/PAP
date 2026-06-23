<?php
chdir(__DIR__ . '/..');
require_once 'config/db.php';
echo "=== conversas ===\n";
$r = $db->query('DESCRIBE conversas');
while ($row = $r->fetch_assoc()) echo $row['Field'].' ('.$row['Type'].")\n";
echo "\n=== mensagens ===\n";
$r2 = $db->query('DESCRIBE mensagens');
while ($row = $r2->fetch_assoc()) echo $row['Field'].' ('.$row['Type'].")\n";
echo "\n=== SHOW TABLES LIKE proposta ===\n";
$r3 = $db->query("SHOW TABLES LIKE 'proposta%'");
while ($row = $r3->fetch_row()) echo $row[0]."\n";
