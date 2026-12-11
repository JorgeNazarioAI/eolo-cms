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
 * Migration: expand sections.type enum to include 'logo_carousel' and
 * 'image_gallery' (the two new page-builder section types).
 *
 * Idempotent — safe to re-run. Detects the current enum definition and only
 * appends the values that are missing.
 *
 *   php database/migrate_gallery_sections.php
 *   or visit /database/migrate_gallery_sections.php in the browser as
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

if (!$isCli) echo "<h2>Migración: añadir 'logo_carousel' e 'image_gallery' a sections.type</h2><ul>";

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // Inspect current enum definition.
    $stmt = $pdo->query("SHOW COLUMNS FROM sections WHERE Field = 'type'");
    $row  = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        out("Columna `sections.type` no encontrada — ¿se corrió el schema base?", false);
        if (!$isCli) echo "</ul>";
        exit(1);
    }

    $typeDef = (string) $row['Type'];           // ej: enum('header','hero',…)
    if (!preg_match("/^enum\((.+)\)$/i", $typeDef, $m)) {
        out("Tipo de columna inesperado: $typeDef", false);
        if (!$isCli) echo "</ul>";
        exit(1);
    }

    $currentValues = $m[1];                      // 'a','b','c'
    $toAdd = [];
    foreach (['logo_carousel', 'image_gallery'] as $value) {
        if (strpos($typeDef, "'$value'") === false) {
            $toAdd[] = "'$value'";
        } else {
            out("`$value` ya está en el enum — se omite.");
        }
    }

    if ($toAdd) {
        $newDef = "ENUM($currentValues, " . implode(', ', $toAdd) . ")";
        $pdo->exec("ALTER TABLE sections MODIFY COLUMN type $newDef NOT NULL");
        out("Enum `sections.type` extendido con " . implode(', ', $toAdd) . ".");
    } else {
        out("Nada que migrar — ambos tipos ya existían.");
    }

    out("Migración completada correctamente.");
} catch (Throwable $e) {
    out("Error: " . $e->getMessage(), false);
    if (!$isCli) { echo "</ul>"; exit(1); }
}

if (!$isCli) echo "</ul><p><a href='" . htmlspecialchars(URLROOT) . "/admin'>Volver al panel</a></p>";
