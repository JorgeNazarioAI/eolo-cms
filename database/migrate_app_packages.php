<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Ejecuta esta migración por CLI.'); }
$host = getenv('DB_HOST') ?: DB_HOST;
$port = getenv('DB_PORT') ?: DB_PORT;
$name = getenv('DB_NAME') ?: DB_NAME;
$user = getenv('DB_USER') ?: DB_USER;
$pass = getenv('DB_PASS') === false ? DB_PASS : (string) getenv('DB_PASS');
$pdo = new PDO("mysql:host={$host};port={$port};dbname={$name};charset=" . DB_CHARSET, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE IF NOT EXISTS app_migrations ('
    . 'app_slug VARCHAR(100) NOT NULL, migration VARCHAR(190) NOT NULL, sha256 CHAR(64) NOT NULL, '
    . 'applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (app_slug,migration)'
    . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
$pdo->exec('CREATE TABLE IF NOT EXISTS app_package_installations ('
    . 'slug VARCHAR(100) NOT NULL PRIMARY KEY, version VARCHAR(64) NOT NULL, sha256 CHAR(64) NOT NULL, '
    . 'catalog_version INT UNSIGNED NOT NULL, installed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, '
    . 'updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'
    . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
echo "Registro de paquetes de Apps preparado para {$name}.\n";
