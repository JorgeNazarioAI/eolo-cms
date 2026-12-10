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
 * Migration: add soft-delete column to `media` so files can be moved to a
 * trash (recycle bin) and restored, instead of being destroyed on first
 * delete. Mirrors the pattern already in place for blog_posts.
 *
 *   deleted_at IS NULL     → active file, visible in the library/pickers.
 *   deleted_at IS NOT NULL → in the trash; hidden everywhere but the bin.
 *
 * Idempotent. Safe to re-run. CLI or web (SUPER_ADMIN only).
 *
 *   php database/migrate_media_soft_delete.php
 *
 * Rollback:
 *   ALTER TABLE media DROP INDEX ix_media_deleted_at, DROP COLUMN deleted_at;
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

function out(string $m, bool $ok = true): void {
    global $isCli;
    if ($isCli) echo ($ok ? '✓ ' : '✗ ') . $m . PHP_EOL;
    else echo "<li style='color:" . ($ok ? '#16a34a' : '#dc2626') . "'>" . htmlspecialchars($m) . "</li>";
}

if (!$isCli) echo "<h2>Migración: media soft delete</h2><ul>";

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $col = $pdo->query("SHOW COLUMNS FROM media WHERE Field = 'deleted_at'")->fetch(PDO::FETCH_ASSOC);
    if (!$col) {
        $pdo->exec("ALTER TABLE media ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL AFTER folder_id");
        out("media.deleted_at: añadida.");
    } else {
        out("media.deleted_at: ya existe.");
    }

    $idx = $pdo->query("SHOW INDEX FROM media WHERE Key_name = 'ix_media_deleted_at'");
    if (!$idx || $idx->rowCount() === 0) {
        $pdo->exec("ALTER TABLE media ADD KEY ix_media_deleted_at (deleted_at)");
        out("Índice ix_media_deleted_at añadido.");
    } else {
        out("Índice ix_media_deleted_at: ya existe.");
    }

    out("Migración completada.");
} catch (Throwable $e) {
    out("Error: " . $e->getMessage(), false);
    if (!$isCli) echo "</ul>";
    exit(1);
}

if (!$isCli) echo "</ul><p><a href='" . htmlspecialchars(URLROOT) . "/admin'>Volver al panel</a></p>";
