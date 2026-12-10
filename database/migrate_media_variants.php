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
 * Migration: media variants (WebP) + intrinsic dimensions.
 * Adds webp_url, width and height to the media table. Idempotent.
 *
 *   php database/migrate_media_variants.php
 *   or visit /database/migrate_media_variants.php in the browser as SUPER_ADMIN.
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

if (!$isCli) echo "<h2>Migración: variantes de media</h2><ul>";

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $columns = [
        'webp_url' => 'VARCHAR(255) NULL AFTER thumb_url',
        'width'    => 'INT UNSIGNED NULL AFTER webp_url',
        'height'   => 'INT UNSIGNED NULL AFTER width',
    ];
    foreach ($columns as $name => $definition) {
        $has = $pdo->query("SHOW COLUMNS FROM media LIKE " . $pdo->quote($name))->fetchColumn();
        if ($has) {
            out("Columna `$name` ya existe.");
            continue;
        }
        $pdo->exec("ALTER TABLE media ADD COLUMN `$name` $definition");
        out("Columna `$name` añadida.");
    }

    out("Migración completada correctamente.");
} catch (Throwable $e) {
    out("Error: " . $e->getMessage(), false);
    if (!$isCli) echo "</ul>";
    exit(1);
}
if (!$isCli) echo "</ul>";
