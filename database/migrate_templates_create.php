<?php
/**
 * Eolo Web CMS — Sistema de Gestión de Contenidos Propietario
 *
 * @package    EoloWeb
 * @author     Eolo Hosting <soporte@eolohosting.com>
 * @copyright  Copyright (c) 2026 Eolo Hosting (https://eolohosting.com)
 * @license    Licencia Comercial Eolo Hosting. Todos los derechos reservados.
 *
 * Queda prohibida la reproducción, copia, distribución, modificación, reventa
 * o explotación no autorizada de este código fuente o sus partes, por cualquier
 * medio, sin el consentimiento expreso y por escrito de Eolo Hosting.
 */
/**
 * Migration: create `templates` registry table + `storage/templates/` dir.
 *
 *   - One row per installed template (uploaded or exported from this site).
 *   - `last_installed_at` replaces the ACTIVE/INACTIVE concept — there's no
 *     "current" template; "install" copies data and forgets the origin.
 *   - `section_types` + `scope` are JSON so compatibility checks and the
 *     install dialog know what the template will/won't touch.
 *
 * Idempotent. CLI or web (SUPER_ADMIN).
 *
 *   php database/migrate_templates_create.php
 */

require_once dirname(__DIR__) . '/config/config.php';

$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
    session_start();
    if (empty($_SESSION['user_id']) || ($_SESSION['user_role'] ?? '') !== 'SUPER_ADMIN') {
        http_response_code(403); die("403 — Solo SUPER_ADMIN.");
    }
}

function out(string $m, bool $ok = true): void {
    global $isCli;
    if ($isCli) echo ($ok ? '✓ ' : '✗ ') . $m . PHP_EOL;
    else echo "<li style='color:" . ($ok ? '#16a34a' : '#dc2626') . "'>" . htmlspecialchars($m) . "</li>";
}

if (!$isCli) echo "<h2>Migración: templates registry</h2><ul>";

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $exists = $pdo->query("SHOW TABLES LIKE 'templates'")->fetchColumn();
    if ($exists) {
        out("Tabla `templates` ya existe — nada que hacer.");
    } else {
        $pdo->exec(
            "CREATE TABLE templates (
                id              INT AUTO_INCREMENT PRIMARY KEY,
                name            VARCHAR(150) NOT NULL,
                slug            VARCHAR(100) NOT NULL UNIQUE,
                description     TEXT NULL,
                author          VARCHAR(120) NULL,
                version         VARCHAR(20) DEFAULT '1.0.0',
                min_cms_version VARCHAR(20) NULL,
                schema_version  VARCHAR(20) NULL,
                section_types   JSON NULL,
                scope           JSON NULL,
                folder_path     VARCHAR(255) NOT NULL,
                screenshot      VARCHAR(255) NULL,
                last_installed_at TIMESTAMP NULL DEFAULT NULL,
                created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX ix_templates_slug (slug)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        out("Tabla `templates` creada.");
    }

    // Storage dirs.
    $base = dirname(__DIR__) . '/storage';
    foreach (['templates', 'cache/template-staging', 'backups/pre-template'] as $sub) {
        $path = $base . '/' . $sub;
        if (!is_dir($path)) {
            mkdir($path, 0775, true);
            out("Directorio creado: storage/$sub");
        } else {
            out("Directorio existente: storage/$sub");
        }
    }

    out("Migración completada.");
} catch (Throwable $e) {
    out("Error: " . $e->getMessage(), false);
    if (!$isCli) echo "</ul>";
    exit(1);
}

if (!$isCli) echo "</ul>";
