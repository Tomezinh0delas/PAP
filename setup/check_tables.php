<?php
require_once __DIR__ . '/../includes/app.php';
if (!$db) { die('No DB'); }

foreach (['encomendas', 'avaliacoes', 'encomenda_itens', 'produtos'] as $tbl) {
    echo "<b>$tbl</b><br>";
    $r = $db->query("DESCRIBE `$tbl`");
    if (!$r) { echo "Error: " . $db->error . "<br><br>"; continue; }
    while ($row = $r->fetch_assoc()) {
        echo "&nbsp;&nbsp;" . $row['Field'] . " — " . $row['Type'] . "<br>";
    }
    echo "<br>";
}
