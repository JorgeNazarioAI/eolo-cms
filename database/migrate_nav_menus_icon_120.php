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
 * Migration: widen `nav_menus.icon` from VARCHAR(50) to VARCHAR(120).
 *
 * Rationale: the new "custom:<slug>" identifier format (up to ~88 chars
 * including prefix) does not fit in 50. 120 is a conservative ceiling
 * without InnoDB row-format padding cost of VARCHAR(255).
 *
 * Idempotent — only runs the ALTER if the current declared length < 120.
 *
 *   php database/migrate_nav_menus_icon_120.php
 *
 * To roll back manually:
 *   ALTER TABLE nav_menus MODIFY COLUMN icon VARCHAR(50) DEFAULT NULL;
 *   (only safe if no row currently has CHAR_LENGTH(icon) > 50)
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

if (!$isCli) echo "<h2>Migración: nav_menus.icon VARCHAR(120)</h2><ul>";

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $row = $pdo->query("SHOW COLUMNS FROM nav_menus WHERE Field = 'icon'")->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        // Column doesn't exist yet — earlier dev DBs lazily added it via MenuController.
        // Add it directly at the target size (120) so this single migration is enough.
        $pdo->exec("ALTER TABLE nav_menus ADD COLUMN icon VARCHAR(120) DEFAULT NULL");
        out("Columna `nav_menus.icon` añadida directamente como VARCHAR(120).");
    } else {
        $type = strtolower((string) $row['Type']);
        // Parse "varchar(50)" → 50
        $currentLen = (preg_match('/varchar\((\d+)\)/', $type, $m) ? (int) $m[1] : null);

        if ($currentLen === null) {
            out("Tipo inesperado en `nav_menus.icon`: $type", false);
            if (!$isCli) echo "</ul>";
            exit(1);
        }

        if ($currentLen >= 120) {
            out("`nav_menus.icon` ya es VARCHAR($currentLen) — nada que hacer.");
        } else {
            $pdo->exec("ALTER TABLE nav_menus MODIFY COLUMN icon VARCHAR(120) DEFAULT NULL");
            out("`nav_menus.icon` ampliada de VARCHAR($currentLen) → VARCHAR(120).");
        }
    }

    out("Migración completada correctamente.");
} catch (Throwable $e) {
    out("Error: " . $e->getMessage(), false);
    if (!$isCli) { echo "</ul>"; exit(1); }
    exit(1);
}

if (!$isCli) echo "</ul><p><a href='" . htmlspecialchars(URLROOT) . "/admin'>Volver al panel</a></p>";
