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
 * Migration: add soft-delete column to blog_posts.
 *
 * The schema audit already confirmed both pivots (blog_post_categories,
 * blog_post_tags) have ON DELETE CASCADE on post_id — permanent deletes
 * clean up by themselves, no extra FK to add here.
 *
 * Idempotent. CLI or web (SUPER_ADMIN).
 *
 *   php database/migrate_blog_soft_delete.php
 *
 * Rollback:
 *   ALTER TABLE blog_posts DROP INDEX ix_blog_posts_deleted, DROP COLUMN deleted_at;
 */

require_once dirname(__DIR__) . '/config/config.php';

$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
    session_start();
    if (empty($_SESSION['user_id']) || ($_SESSION['user_role'] ?? '') !== 'SUPER_ADMIN') {
        http_response_code(403);
        die("403 — Solo SUPER_ADMIN.");
    }
}

function out(string $m, bool $ok = true): void {
    global $isCli;
    if ($isCli) echo ($ok ? '✓ ' : '✗ ') . $m . PHP_EOL;
    else echo "<li style='color:" . ($ok ? '#16a34a' : '#dc2626') . "'>" . htmlspecialchars($m) . "</li>";
}

if (!$isCli) echo "<h2>Migración: blog_posts soft delete</h2><ul>";

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $col = $pdo->query("SHOW COLUMNS FROM blog_posts WHERE Field = 'deleted_at'")->fetch(PDO::FETCH_ASSOC);
    if (!$col) {
        $pdo->exec("ALTER TABLE blog_posts ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL");
        out("blog_posts.deleted_at: añadida.");
    } else {
        out("blog_posts.deleted_at: ya existe.");
    }

    $idx = $pdo->query("SHOW INDEX FROM blog_posts WHERE Key_name = 'ix_blog_posts_deleted'");
    if (!$idx || $idx->rowCount() === 0) {
        $pdo->exec("ALTER TABLE blog_posts ADD KEY ix_blog_posts_deleted (deleted_at)");
        out("Índice ix_blog_posts_deleted añadido.");
    } else {
        out("Índice ix_blog_posts_deleted: ya existe.");
    }

    out("Migración completada.");
} catch (Throwable $e) {
    out("Error: " . $e->getMessage(), false);
    if (!$isCli) echo "</ul>";
    exit(1);
}

if (!$isCli) echo "</ul>";
