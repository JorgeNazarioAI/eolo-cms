<?php
/** Add the pricing_table section identifier to legacy ENUM schemas, idempotently. */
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

function migrationOutput(string $message): void
{
    global $isCli;
    echo $isCli ? $message . PHP_EOL : '<li>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</li>';
}

if (!$isCli) echo '<h2>Compatibilidad con la sección de planes y precios</h2><ul>';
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

    foreach (['sections', 'reusable_sections'] as $table) {
        $exists = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table))->fetchColumn();
        if (!$exists) {
            migrationOutput("Se omite {$table}: la tabla no existe.");
            continue;
        }
        $stmt = $pdo->query("SHOW COLUMNS FROM `{$table}` WHERE Field='type'");
        $column = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$column || !preg_match('/^enum\((.*)\)$/i', (string) $column['Type'], $match)) {
            migrationOutput("{$table}.type ya acepta texto abierto o no necesita el cambio.");
            continue;
        }
        if (str_contains($match[1], "'pricing_table'")) {
            migrationOutput("{$table}.type ya incluye pricing_table.");
            continue;
        }
        $pdo->exec("ALTER TABLE `{$table}` MODIFY COLUMN `type` ENUM({$match[1]},'pricing_table') NOT NULL");
        migrationOutput("{$table}.type ahora acepta pricing_table.");
    }
    migrationOutput('Migración completada; no se modifican filas existentes.');
} catch (Throwable $error) {
    http_response_code(500);
    migrationOutput('Error: ' . $error->getMessage());
    exit(1);
}
if (!$isCli) echo '</ul><p>Revisa el registro antes de volver al panel.</p>';
