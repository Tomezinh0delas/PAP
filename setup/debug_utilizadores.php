<?php
chdir(__DIR__ . '/..');
require_once 'config/db.php';
$r = $db->query('DESCRIBE utilizadores');
while ($row = $r->fetch_assoc()) echo $row['Field'] . ' (' . $row['Type'] . ') default=' . $row['Default'] . PHP_EOL;
