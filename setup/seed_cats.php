<?php
chdir(__DIR__ . '/..');
require_once 'config/db.php';
$cats = [
    ['Eletrônica',          'eletronica'],
    ['Telemóveis & Tablets','telemoveis-tablets'],
    ['Computadores',        'computadores'],
    ['Roupa & Calçado',     'roupa-calcado'],
    ['Casa & Jardim',       'casa-jardim'],
    ['Desporto & Lazer',    'desporto-lazer'],
    ['Automóvel & Moto',    'automovel-moto'],
    ['Livros & Música',     'livros-musica'],
    ['Brinquedos & Jogos',  'brinquedos-jogos'],
    ['Beleza & Saúde',      'beleza-saude'],
    ['Serviços',            'servicos'],
    ['Outros',              'outros'],
];
foreach ($cats as [$n, $s]) {
    $st = $db->prepare('INSERT IGNORE INTO categorias (nome, slug, ativa) VALUES (?, ?, 1)');
    $st->bind_param('ss', $n, $s);
    $st->execute();
    echo $n . ' -> ' . $st->affected_rows . PHP_EOL;
}
echo 'Done' . PHP_EOL;
