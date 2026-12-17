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
 * Migration: global / reusable blocks (Page Builder Fase 6.3).
 *
 *   - Creates the `reusable_sections` table (the shared block library).
 *   - Adds the nullable `sections.reusable_id` column + FK.
 *
 * A section with reusable_id set renders the reusable's content (so edits
 * propagate everywhere), while keeping its own content_json as a frozen
 * snapshot used as a graceful fallback if the reusable is ever removed.
 *
 * Idempotent — safe to re-run.
 *
 *   php database/migrate_reusable_sections.php
 *   or visit /database/migrate_reusable_sections.php as SUPER_ADMIN.
 */

require_once dirname(__DIR__) . '/config/config.php';

$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
    session_start();
    if (empty($_SESSION['user_id']) || ($_SESSION['user_role'] ?? '') !== 'SUPER_ADMIN') {
        http_response_code(403);
        die("403 — Esta migración solo puede ejecutarla un SUPER_ADMIN o por CLI.");
    }
}

function out($msg, $ok = true) {
    global $isCli;
    if ($isCli) {
        echo ($ok ? '✓ ' : '✗ ') . $msg . PHP_EOL;
    } else {
        $color = $ok ? '#16a34a' : '#dc2626';
        echo "<li style='color:$color;'>" . htmlspecialchars($msg) . "</li>";
    }
}

if (!$isCli) echo "<h2>Migración: bloques globales (reusable_sections)</h2><ul>";

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // 1. reusable_sections table.
    $exists = $pdo->query("SHOW TABLES LIKE 'reusable_sections'")->fetch();
    if ($exists) {
        out("Tabla `reusable_sections` ya existe — se omite.");
    } else {
        $pdo->exec("
            CREATE TABLE reusable_sections (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                type ENUM('header','hero','two_column','cards_grid','people_two_column','news_grid','footer','rich_content','contact_form','banner_cta','custom_form','logo_carousel','image_gallery','product_gallery','pricing_table') NOT NULL,
                category VARCHAR(80) NOT NULL DEFAULT 'general',
                description VARCHAR(500) NOT NULL DEFAULT '',
                thumbnail_media_id INT NULL,
                archived_at DATETIME NULL,
                version INT UNSIGNED NOT NULL DEFAULT 1,
                settings_json JSON,
                content_json JSON,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        out("Tabla `reusable_sections` creada.");
    }

    // 2. sections.reusable_id column.
    $col = $pdo->query("SHOW COLUMNS FROM sections LIKE 'reusable_id'")->fetch();
    if ($col) {
        out("Columna `sections.reusable_id` ya existe — se omite.");
    } else {
        $pdo->exec("ALTER TABLE sections ADD COLUMN reusable_id INT NULL DEFAULT NULL AFTER page_id");
        $pdo->exec("ALTER TABLE sections ADD INDEX idx_section_reusable (reusable_id)");
        out("Columna `sections.reusable_id` añadida.");
        // FK ON DELETE SET NULL: if a reusable row is removed directly, the
        // section reverts to its own content_json snapshot (graceful).
        try {
            $pdo->exec("ALTER TABLE sections ADD CONSTRAINT fk_section_reusable FOREIGN KEY (reusable_id) REFERENCES reusable_sections(id) ON DELETE SET NULL");
            out("FK `fk_section_reusable` creada (ON DELETE SET NULL).");
        } catch (Throwable $e) {
            out("Aviso: no se pudo crear la FK (" . $e->getMessage() . "). La columna funciona igual.", false);
        }
    }

    out("Migración completada correctamente.");
} catch (Throwable $e) {
    out("Error: " . $e->getMessage(), false);
    if (!$isCli) { echo "</ul>"; exit(1); }
}

if (!$isCli) echo "</ul><p><a href='" . htmlspecialchars(URLROOT) . "/admin'>Volver al panel</a></p>";
