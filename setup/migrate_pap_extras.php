<?php
/**
 * Migração extra — features PAP (seguidores, propostas com prazo 48h).
 * Correr uma vez: http://localhost/PAP/setup/migrate_pap_extras.php
 */
declare(strict_types=1);
chdir(__DIR__ . '/..');
require_once 'config/db.php';

header('Content-Type: text/plain; charset=utf-8');
echo "═══ migrate_pap_extras ═══\n\n";

// ── 1) Tabela seguidores ──────────────────────────────────────────
$db->query("
CREATE TABLE IF NOT EXISTS seguidores (
    id_seguidor BIGINT UNSIGNED NOT NULL,
    id_seguido  BIGINT UNSIGNED NOT NULL,
    criado_em   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_seguidor, id_seguido),
    KEY idx_seguido  (id_seguido),
    KEY idx_seguidor (id_seguidor)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");
echo "seguidores: " . ($db->errno ? $db->error : "OK") . "\n";

// ── 2) Expandir ENUM estado em propostas (pago, expirada) ─────────
$res = $db->query("SHOW COLUMNS FROM propostas LIKE 'estado'");
if ($res && $row = $res->fetch_assoc()) {
    if (!str_contains($row['Type'], "'pago'") || !str_contains($row['Type'], "'expirada'")) {
        $db->query("
            ALTER TABLE propostas MODIFY COLUMN estado
            ENUM('pendente','aceite','recusada','cancelada','pago','expirada')
            NOT NULL DEFAULT 'pendente'
        ");
        echo "propostas.estado expandido: " . ($db->errno ? $db->error : "OK") . "\n";
    } else {
        echo "propostas.estado: já tem pago/expirada — OK\n";
    }
} else {
    echo "AVISO: tabela 'propostas' não encontrada. Corre primeiro migrate_propostas.php\n";
}

// ── 3) Adicionar colunas prazo_pagamento e metodo_pagamento ───────
$cols = [];
$r = $db->query("SHOW COLUMNS FROM propostas");
while ($r && $row = $r->fetch_assoc()) { $cols[] = $row['Field']; }

if (!in_array('prazo_pagamento', $cols, true)) {
    $db->query("ALTER TABLE propostas ADD COLUMN prazo_pagamento DATETIME NULL AFTER estado");
    echo "propostas.prazo_pagamento: " . ($db->errno ? $db->error : "OK") . "\n";
} else {
    echo "propostas.prazo_pagamento: já existe\n";
}

if (!in_array('metodo_pagamento', $cols, true)) {
    $db->query("ALTER TABLE propostas ADD COLUMN metodo_pagamento VARCHAR(40) NULL AFTER prazo_pagamento");
    echo "propostas.metodo_pagamento: " . ($db->errno ? $db->error : "OK") . "\n";
} else {
    echo "propostas.metodo_pagamento: já existe\n";
}

if (!in_array('pago_em', $cols, true)) {
    $db->query("ALTER TABLE propostas ADD COLUMN pago_em DATETIME NULL AFTER metodo_pagamento");
    echo "propostas.pago_em: " . ($db->errno ? $db->error : "OK") . "\n";
} else {
    echo "propostas.pago_em: já existe\n";
}

// ── 4) Garantir tabela favoritos (caso projeto antigo não a tenha) ─
$db->query("
CREATE TABLE IF NOT EXISTS favoritos (
    id_utilizador BIGINT UNSIGNED NOT NULL,
    id_produto    BIGINT UNSIGNED NOT NULL,
    criado_em     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_utilizador, id_produto),
    KEY idx_produto (id_produto)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");
echo "favoritos (verificação): " . ($db->errno ? $db->error : "OK") . "\n";

echo "\n═══ Concluído ═══\n";
echo "Agora podes:\n";
echo " • Seguir vendedores (perfil.php)\n";
echo " • Dar like em produtos (feed + página de produto)\n";
echo " • Aceitar propostas: passa a definir prazo de 48h\n";
echo " • Pagar propostas aceites em proposta_pagamento.php\n";
