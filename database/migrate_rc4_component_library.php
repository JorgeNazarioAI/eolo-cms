<?php
/** Additive metadata columns for the reusable component library. */
require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/config/config.php';

$isCli = PHP_SAPI === 'cli';
if (!$isCli) {
    session_start();
    if (empty($_SESSION['user_id']) || ($_SESSION['user_role'] ?? '') !== 'SUPER_ADMIN') {
        http_response_code(403);
        exit('403 — Esta migración solo puede ejecutarla un SUPER_ADMIN o por CLI.');
    }
}

function rc4LibraryOutput(string $text): void
{
    global $isCli;
    echo $isCli ? $text . PHP_EOL : '<li>' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</li>';
}

if (!$isCli) echo '<h2>Metadatos de biblioteca de componentes</h2><ul>';
try {
    $dbHost = getenv('DB_HOST') ?: DB_HOST;
    $dbPort = getenv('DB_PORT') ?: DB_PORT;
    $dbName = getenv('DB_NAME') ?: DB_NAME;
    $dbUser = getenv('DB_USER') ?: DB_USER;
    $dbPass = getenv('DB_PASS') === false ? DB_PASS : (string) getenv('DB_PASS');
    $pdo = new PDO(
        'mysql:host=' . $dbHost . ';port=' . $dbPort . ';dbname=' . $dbName . ';charset=' . DB_CHARSET,
        $dbUser,
        $dbPass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    if (!$pdo->query("SHOW TABLES LIKE 'reusable_sections'")->fetchColumn()) {
        throw new RuntimeException('No existe reusable_sections; ejecuta primero la migración histórica de bloques compartidos.');
    }
    $existing = [];
    foreach ($pdo->query('SHOW COLUMNS FROM reusable_sections')->fetchAll(PDO::FETCH_ASSOC) as $column) {
        $existing[(string) $column['Field']] = true;
    }
    foreach ([
        'category' => "VARCHAR(80) NOT NULL DEFAULT 'general'",
        'description' => 'VARCHAR(500) NOT NULL DEFAULT \'\'',
        'thumbnail_media_id' => 'INT NULL',
        'archived_at' => 'DATETIME NULL',
        'version' => 'INT UNSIGNED NOT NULL DEFAULT 1',
    ] as $column => $definition) {
        if (isset($existing[$column])) {
            rc4LibraryOutput("{$column}: ya estaba presente.");
            continue;
        }
        $pdo->exec("ALTER TABLE reusable_sections ADD COLUMN `{$column}` {$definition}");
        rc4LibraryOutput("{$column}: añadido; los bloques existentes mantienen su contenido.");
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS reusable_component_versions (
        reusable_id INT NOT NULL,
        version INT UNSIGNED NOT NULL,
        name VARCHAR(150) NOT NULL,
        type VARCHAR(64) NOT NULL,
        category VARCHAR(80) NOT NULL DEFAULT 'general',
        description VARCHAR(500) NOT NULL DEFAULT '',
        thumbnail_media_id INT NULL,
        content_json JSON NULL,
        settings_json JSON NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INT NULL,
        PRIMARY KEY (reusable_id, version),
        KEY idx_component_version_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("INSERT IGNORE INTO reusable_component_versions
        (reusable_id,version,name,type,category,description,thumbnail_media_id,content_json,settings_json,created_at)
        SELECT id,version,name,type,category,description,thumbnail_media_id,content_json,settings_json,COALESCE(updated_at,NOW())
        FROM reusable_sections");
    $sectionColumns = [];
    if ($pdo->query("SHOW TABLES LIKE 'sections'")->fetchColumn()) {
        foreach ($pdo->query('SHOW COLUMNS FROM sections')->fetchAll(PDO::FETCH_ASSOC) as $column) {
            $sectionColumns[(string) $column['Field']] = true;
        }
        if (isset($sectionColumns['reusable_id']) && !isset($sectionColumns['reusable_version'])) {
            $pdo->exec('ALTER TABLE sections ADD COLUMN reusable_version INT UNSIGNED NULL AFTER reusable_id');
            rc4LibraryOutput('sections.reusable_version: añadido para fijar una versión de componente.');
            $pdo->exec('UPDATE sections s JOIN reusable_sections r ON r.id=s.reusable_id SET s.reusable_version=r.version WHERE s.reusable_id IS NOT NULL');
        }
    }
    rc4LibraryOutput('Migración completada. Los bloques y referencias actuales quedaron fijados en su versión inicial.');
} catch (Throwable $error) {
    http_response_code(500);
    rc4LibraryOutput('Error: ' . $error->getMessage());
    exit(1);
}
if (!$isCli) echo '</ul><p>La migración añade metadatos y no transforma el contenido de los bloques.</p>';
