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
 * Migration: add `processing_status` (+ `processing_started_at`) to `media`
 * so the library can tell which videos are still being transcoded by the
 * background FFmpeg worker and show a loader instead of a broken preview.
 *
 *   processing_status = 'completed' → default; ready to use (all images/icons,
 *                                     and videos once the worker finishes).
 *                     = 'processing' → a transcode worker is running.
 *                     = 'failed'     → the worker errored (see storage/logs).
 *
 *   processing_started_at → set when the worker starts; lets us detect orphans
 *                           (e.g. MAMP restarted mid-transcode).
 *
 * Idempotent. Safe to re-run. CLI or web (SUPER_ADMIN only).
 *
 *   php database/migrate_media_add_processing_status.php
 *
 * To roll back manually:
 *   ALTER TABLE media DROP COLUMN processing_started_at, DROP COLUMN processing_status;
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

if (!$isCli) echo "<h2>Migración: añadir media.processing_status</h2><ul>";

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // processing_status column
    $hasStatus = $pdo->query("SHOW COLUMNS FROM media LIKE 'processing_status'")->rowCount() > 0;
    if ($hasStatus) {
        out("La columna `media.processing_status` ya existe — nada que hacer.");
    } else {
        $pdo->exec(
            "ALTER TABLE media
              ADD COLUMN processing_status ENUM('completed','processing','failed')
              NOT NULL DEFAULT 'completed' AFTER kind"
        );
        out("Columna `media.processing_status` añadida (default='completed').");
    }

    // processing_started_at column
    $hasStartedAt = $pdo->query("SHOW COLUMNS FROM media LIKE 'processing_started_at'")->rowCount() > 0;
    if ($hasStartedAt) {
        out("La columna `media.processing_started_at` ya existe — nada que hacer.");
    } else {
        $pdo->exec(
            "ALTER TABLE media
              ADD COLUMN processing_started_at TIMESTAMP NULL DEFAULT NULL AFTER processing_status"
        );
        out("Columna `media.processing_started_at` añadida.");
    }

    out("Migración completada correctamente.");
} catch (Throwable $e) {
    out("Error: " . $e->getMessage(), false);
    if (!$isCli) { echo "</ul>"; exit(1); }
    exit(1);
}

if (!$isCli) echo "</ul><p><a href='" . htmlspecialchars(URLROOT) . "/admin'>Volver al panel</a></p>";
