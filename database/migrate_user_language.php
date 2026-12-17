<?php
declare(strict_types=1);

/**
 * Add the per-user language preference used by ConfigController and login.
 * This migration is CLI-only and requires an explicit database name so it
 * cannot silently target the configured habitual database.
 *
 * Example for an isolated test database:
 * EOLO_USER_LANGUAGE_DB=eolo_web_test_language php database/migrate_user_language.php
 */
require_once dirname(__DIR__) . '/config/config.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('403 — Esta migración solo puede ejecutarse por CLI.');
}

$targetDb = getenv('EOLO_USER_LANGUAGE_DB');
if (!is_string($targetDb) || !preg_match('/^[A-Za-z0-9_]+$/', $targetDb)) {
    fwrite(STDERR, "Indica explícitamente la base de datos con EOLO_USER_LANGUAGE_DB.\n");
    exit(2);
}

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . $targetDb . ';charset=' . DB_CHARSET,
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $table = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :table');
    $table->execute([':db' => $targetDb, ':table' => 'users']);
    if ((int) $table->fetchColumn() !== 1) {
        throw new RuntimeException('La tabla users no existe en la base indicada.');
    }

    $column = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :table AND COLUMN_NAME = :column');
    $column->execute([':db' => $targetDb, ':table' => 'users', ':column' => 'language']);
    if ((int) $column->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE users ADD COLUMN language CHAR(2) NULL DEFAULT NULL AFTER role');
        fwrite(STDOUT, "Columna users.language añadida. Las cuentas existentes heredarán el idioma global hasta elegir uno propio.\n");
    } else {
        fwrite(STDOUT, "La columna users.language ya existe. No se realizaron cambios.\n");
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'No se pudo preparar la preferencia de idioma (' . $error->getCode() . '). No se imprimieron datos de conexión.' . PHP_EOL);
    exit(1);
}
