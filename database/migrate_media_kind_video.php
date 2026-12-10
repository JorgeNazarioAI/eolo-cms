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
 * Migration: alter `kind` column in `media` table to support 'video' kind
 * for local background videos.
 *
 *   kind = 'image' → default; visible in every media picker.
 *   kind = 'icon'  → managed by the icon library.
 *   kind = 'video' → local video backgrounds.
 *
 * Idempotent. Safe to re-run. CLI or web (SUPER_ADMIN only).
 *
 *   php database/migrate_media_kind_video.php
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

if (!$isCli) echo "<h2>Migración: ampliar media.kind a video</h2><ul>";

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // Get column info
    $colStmt = $pdo->query("SHOW COLUMNS FROM media LIKE 'kind'");
    $col = $colStmt ? $colStmt->fetch(PDO::FETCH_ASSOC) : null;

    if ($col) {
        // If Type contains 'video', it's already updated.
        if (str_contains($col['Type'], 'video')) {
            out("La columna `media.kind` ya soporta 'video' — nada que hacer.");
        } else {
            $pdo->exec(
                "ALTER TABLE media
                  MODIFY COLUMN kind ENUM('image','icon','video') NOT NULL DEFAULT 'image'"
            );
            out("Columna `media.kind` modificada para incluir 'video'.");
        }
    } else {
        // Column kind doesn't exist? (could happen on older db states, although migrate_media_add_kind should run first)
        // Let's create it.
        $pdo->exec(
            "ALTER TABLE media
              ADD COLUMN kind ENUM('image','icon','video') NOT NULL DEFAULT 'image' AFTER mime"
        );
        out("Columna `media.kind` creada e incluye 'video'.");
    }

    out("Migración completada correctamente.");
} catch (Throwable $e) {
    out("Error: " . $e->getMessage(), false);
    if (!$isCli) { echo "</ul>"; exit(1); }
    exit(1);
}

if (!$isCli) echo "</ul><p><a href='" . htmlspecialchars(URLROOT) . "/admin'>Volver al panel</a></p>";
