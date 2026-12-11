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
 * Migration: create `custom_icons` table for the brand icon library.
 *
 * The table maps a stable slug ("logo-marca") to a sanitized SVG/raster
 * stored in the `media` table (FK media_id). The sanitized SVG markup is
 * pre-computed at upload so render time has zero file I/O — see
 * IconService::renderCustom() and the manifest at
 * storage/cache/icn-custom-manifest.json.
 *
 * Idempotent. Safe to re-run. CLI or web (SUPER_ADMIN only).
 *
 *   php database/migrate_custom_icons_create.php
 *
 * To roll back manually:
 *   DROP TABLE custom_icons;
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

function out(string $msg, bool $ok = true): void {
    global $isCli;
    if ($isCli) {
        echo ($ok ? '✓ ' : '✗ ') . $msg . PHP_EOL;
    } else {
        $color = $ok ? '#16a34a' : '#dc2626';
        echo "<li style='color:$color;'>" . htmlspecialchars($msg) . "</li>";
    }
}

if (!$isCli) echo "<h2>Migración: crear tabla custom_icons</h2><ul>";

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // Existence check
    $exists = $pdo->query("SHOW TABLES LIKE 'custom_icons'")->fetchColumn();
    if ($exists) {
        out("La tabla `custom_icons` ya existe — nada que hacer.");
    } else {
        $sql = <<<SQL
CREATE TABLE custom_icons (
    id                INT NOT NULL AUTO_INCREMENT,
    slug              VARCHAR(80)  NOT NULL,
    label             VARCHAR(120) NOT NULL,
    media_id          INT NOT NULL,
    mime              VARCHAR(40)  NOT NULL,
    sanitized_markup  MEDIUMTEXT   NULL,
    width_px          SMALLINT NULL,
    height_px         SMALLINT NULL,
    use_current_color TINYINT(1)   NOT NULL DEFAULT 1,
    created_by        INT NULL,
    created_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at        TIMESTAMP    NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_custom_icons_slug (slug),
    KEY ix_custom_icons_deleted (deleted_at),
    CONSTRAINT fk_custom_icons_media FOREIGN KEY (media_id) REFERENCES media(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL;
        $pdo->exec($sql);
        out("Tabla `custom_icons` creada.");
    }

    out("Migración completada correctamente.");
} catch (Throwable $e) {
    out("Error: " . $e->getMessage(), false);
    if (!$isCli) { echo "</ul>"; exit(1); }
    exit(1);
}

if (!$isCli) echo "</ul><p><a href='" . htmlspecialchars(URLROOT) . "/admin'>Volver al panel</a></p>";
