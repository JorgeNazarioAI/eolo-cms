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
 * Migration: expand the `type` enum to include 'product_gallery' on both
 * `sections` and `reusable_sections`.
 *
 * Idempotent — safe to re-run. Detects the current enum definition per table
 * and only ALTERs the ones still missing the new value.
 *
 *   php database/migrate_product_gallery.php
 *   or visit /database/migrate_product_gallery.php in the browser as
 *   SUPER_ADMIN.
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

if (!$isCli) echo "<h2>Migración: añadir 'product_gallery' a sections.type y reusable_sections.type</h2><ul>";

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    foreach (['sections', 'reusable_sections'] as $table) {
        // Inspect current enum definition.
        $stmt = $pdo->query("SHOW COLUMNS FROM `$table` WHERE Field = 'type'");
        $row  = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            out("Columna `$table.type` no encontrada — se omite (¿tabla ausente?).", false);
            continue;
        }

        $typeDef = (string) $row['Type'];           // ej: enum('header','hero',…)
        if (strpos($typeDef, "'product_gallery'") !== false) {
            out("`product_gallery` ya está en el enum de `$table` — nada que hacer.");
            continue;
        }

        if (!preg_match("/^enum\((.+)\)$/i", $typeDef, $m)) {
            out("Tipo de columna inesperado en `$table`: $typeDef", false);
            continue;
        }
        $currentValues = $m[1];                           // 'a','b','c'
        $newDef        = "ENUM($currentValues, 'product_gallery')";
        $pdo->exec("ALTER TABLE `$table` MODIFY COLUMN type $newDef NOT NULL");
        out("Enum `$table.type` extendido con 'product_gallery'.");
    }

    out("Migración completada correctamente.");
} catch (Throwable $e) {
    out("Error: " . $e->getMessage(), false);
    if (!$isCli) { echo "</ul>"; exit(1); }
}

if (!$isCli) echo "</ul><p><a href='" . htmlspecialchars(URLROOT) . "/admin'>Volver al panel</a></p>";
