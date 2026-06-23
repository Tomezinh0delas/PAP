<?php
declare(strict_types=1);
// Run once: http://localhost/PAP/setup/migrate.php
require_once __DIR__ . '/../config/db.php';
if (!$db) { die('Sem ligação à BD: ' . htmlspecialchars($db_error ?? 'erro desconhecido')); }

function addCol(mysqli $db, string $table, string $col, string $def): string {
    $r = $db->query("SHOW COLUMNS FROM `$table` LIKE '$col'");
    if ($r && $r->num_rows > 0) return "<span style='color:#888'>↷ $table.$col já existe</span>";
    try {
        $db->query("ALTER TABLE `$table` ADD COLUMN `$col` $def");
        return "<span style='color:green'>✓ Adicionado $table.$col</span>";
    } catch (Throwable $e) {
        return "<span style='color:red'>✗ $table.$col — {$e->getMessage()}</span>";
    }
}

function runSql(mysqli $db, string $label, string $sql): string {
    try {
        $db->query($sql);
        return "<span style='color:green'>✓ $label</span>";
    } catch (Throwable $e) {
        return "<span style='color:#e05050'>✗ $label — {$e->getMessage()}</span>";
    }
}

$log = [];

// Roles
$log[] = runSql($db, 'Role: utilizador',"INSERT IGNORE INTO roles (nome) VALUES ('utilizador')");
$log[] = runSql($db, 'Role: moderador', "INSERT IGNORE INTO roles (nome) VALUES ('moderador')");

// Utilizadores — preferências
$log[] = addCol($db, 'utilizadores', 'lingua',           "VARCHAR(10) NOT NULL DEFAULT 'pt' AFTER bio");
$log[] = addCol($db, 'utilizadores', 'moeda_preferida',  "VARCHAR(10) NOT NULL DEFAULT 'EUR' AFTER lingua");
$log[] = addCol($db, 'utilizadores', 'pais',             "VARCHAR(80) DEFAULT NULL AFTER moeda_preferida");
$log[] = addCol($db, 'utilizadores', 'cidade',           "VARCHAR(80) DEFAULT NULL AFTER pais");
$log[] = addCol($db, 'utilizadores', 'genero',           "VARCHAR(30) DEFAULT NULL AFTER moeda_preferida");
$log[] = addCol($db, 'utilizadores', 'tamanho_calcas',   "VARCHAR(10) DEFAULT NULL AFTER genero");
$log[] = addCol($db, 'utilizadores', 'tamanho_camisola', "VARCHAR(10) DEFAULT NULL AFTER tamanho_calcas");
$log[] = addCol($db, 'utilizadores', 'tamanho_sapatos',  "VARCHAR(10) DEFAULT NULL AFTER tamanho_camisola");
$log[] = addCol($db, 'utilizadores', 'estilo_roupa',     "VARCHAR(60) DEFAULT NULL AFTER tamanho_sapatos");
$log[] = addCol($db, 'utilizadores', 'interesses',       "TEXT DEFAULT NULL AFTER estilo_roupa");
$log[] = addCol($db, 'utilizadores', 'foto_capa',        "VARCHAR(500) DEFAULT NULL AFTER foto_perfil");
$log[] = addCol($db, 'utilizadores', 'data_nascimento',  "DATE NULL AFTER email");
$log[] = addCol($db, 'utilizadores', 'menor',            "TINYINT(1) NOT NULL DEFAULT 0 AFTER data_nascimento");
$log[] = addCol($db, 'utilizadores', 'responsavel_nome', "VARCHAR(120) NULL AFTER menor");
$log[] = addCol($db, 'utilizadores', 'responsavel_email', "VARCHAR(190) NULL AFTER responsavel_nome");
$log[] = addCol($db, 'utilizadores', 'responsavel_contacto', "VARCHAR(30) NULL AFTER responsavel_email");
$log[] = addCol($db, 'utilizadores', 'responsavel_aprovado', "TINYINT(1) NOT NULL DEFAULT 0 AFTER responsavel_contacto");
$log[] = addCol($db, 'utilizadores', 'responsavel_aprovado_em', "DATETIME NULL AFTER responsavel_aprovado");

// Produtos — ensure condicao exists with right type
$log[] = addCol($db, 'produtos', 'condicao', "VARCHAR(30) NOT NULL DEFAULT 'Usado'");

// Denúncias — ensure structure
$log[] = runSql($db, 'Criar tabela denuncias', "
    CREATE TABLE IF NOT EXISTS denuncias (
        id_denuncia   INT AUTO_INCREMENT PRIMARY KEY,
        id_denunciante INT NOT NULL,
        tipo          ENUM('conta','produto','mensagem') NOT NULL DEFAULT 'produto',
        id_alvo       INT NOT NULL,
        motivo        VARCHAR(100) NOT NULL DEFAULT '',
        descricao     TEXT DEFAULT NULL,
        estado        ENUM('pendente','resolvida','rejeitada') NOT NULL DEFAULT 'pendente',
        id_moderador  INT DEFAULT NULL,
        criado_em     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        resolvido_em  TIMESTAMP NULL DEFAULT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// Amizades — ensure structure
$log[] = runSql($db, 'Criar tabela amizades', "
    CREATE TABLE IF NOT EXISTS amizades (
        id_amizade      BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        id_remetente    BIGINT UNSIGNED NOT NULL,
        id_destinatario BIGINT UNSIGNED NOT NULL,
        estado          ENUM('pendente','aceite','recusada','bloqueada') NOT NULL DEFAULT 'pendente',
        criado_em       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        atualizado_em   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_amizade (id_remetente, id_destinatario),
        KEY idx_dest (id_destinatario),
        FOREIGN KEY (id_remetente)    REFERENCES utilizadores(id_utilizador) ON DELETE CASCADE,
        FOREIGN KEY (id_destinatario) REFERENCES utilizadores(id_utilizador) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// Avaliações — ensure structure
$log[] = runSql($db, 'Criar tabela avaliacoes', "
    CREATE TABLE IF NOT EXISTS avaliacoes (
        id_avaliacao  INT AUTO_INCREMENT PRIMARY KEY,
        id_comprador  INT NOT NULL,
        id_vendedor   INT NOT NULL,
        id_produto    INT DEFAULT NULL,
        nota          TINYINT NOT NULL DEFAULT 5,
        comentario    TEXT DEFAULT NULL,
        criado_em     TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// Gamificacao
$log[] = runSql($db, 'Criar tabela badges', "
    CREATE TABLE IF NOT EXISTS badges (
        id_badge BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        nome VARCHAR(80) NOT NULL UNIQUE,
        descricao VARCHAR(255) NULL,
        icon_url VARCHAR(255) NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");
$log[] = runSql($db, 'Criar tabela gamificacao_perfil', "
    CREATE TABLE IF NOT EXISTS gamificacao_perfil (
        id_utilizador BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        xp INT UNSIGNED NOT NULL DEFAULT 0,
        nivel INT UNSIGNED NOT NULL DEFAULT 1,
        trust_score DECIMAL(5,2) NOT NULL DEFAULT 0,
        total_vendas INT UNSIGNED NOT NULL DEFAULT 0,
        total_reviews INT UNSIGNED NOT NULL DEFAULT 0,
        streak_dias INT UNSIGNED NOT NULL DEFAULT 0,
        atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");
$log[] = addCol($db, 'gamificacao_perfil', 'trust_score', "DECIMAL(5,2) NOT NULL DEFAULT 0 AFTER nivel");
$log[] = addCol($db, 'gamificacao_perfil', 'total_vendas', "INT UNSIGNED NOT NULL DEFAULT 0 AFTER trust_score");
$log[] = addCol($db, 'gamificacao_perfil', 'total_reviews', "INT UNSIGNED NOT NULL DEFAULT 0 AFTER total_vendas");
$log[] = runSql($db, 'Criar tabela utilizador_badges', "
    CREATE TABLE IF NOT EXISTS utilizador_badges (
        id_utilizador BIGINT UNSIGNED NOT NULL,
        id_badge BIGINT UNSIGNED NOT NULL,
        ganho_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id_utilizador, id_badge),
        KEY idx_badge (id_badge)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");
$log[] = runSql($db, 'Seed badges', "
    INSERT IGNORE INTO badges (nome, descricao, icon_url) VALUES
    ('Primeira venda', 'Concluiu a primeira venda paga.', 'sale'),
    ('Primeiro pagamento', 'Fez o primeiro pagamento na Loona.', 'payment'),
    ('5 vendas', 'Concluiu cinco vendas pagas.', '5'),
    ('Perfil completo', 'Completou os dados principais do perfil.', 'profile'),
    ('Vendedor bem avaliado', 'Mantem media de 4.5 estrelas ou mais.', 'star')
");

// Diretório de uploads
$uploadDir = __DIR__ . '/../uploads/produtos';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
    $log[] = "<span style='color:green'>✓ Diretório uploads/produtos criado</span>";
} else {
    $log[] = "<span style='color:#888'>↷ uploads/produtos já existe</span>";
}
?>
<!DOCTYPE html>
<html lang="pt">
<head><meta charset="UTF-8"><title>Migrate | Loona</title>
<style>body{font-family:monospace;padding:30px;background:#f4f7fa;} h1{color:#061525;} p{margin:5px 0;line-height:1.6;} .done{margin-top:20px;font-weight:bold;color:#22b573;}</style>
</head>
<body>
<h1>🔧 Loona — Migração de Base de Dados</h1>
<?php foreach ($log as $l) echo "<p>$l</p>"; ?>
<p class="done">✅ Migração concluída. <a href="/PAP/index.php">← Voltar ao site</a></p>
</body></html>
