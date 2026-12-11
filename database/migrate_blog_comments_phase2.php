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
 * Migration: blog comments — phase 2 (the UI-ready phase).
 *
 * The blog_comments table itself was created in migrate_blog_phase1.php as
 * a stub. This migration is purely additive:
 *
 *   1. blog_posts.allow_comments         — per-post toggle (default ON)
 *   2. blog_comments.user_agent          — for spam forensics
 *   3. blog_comments.parent_id           — 1-level threading (replies)
 *   4. Indexes for the admin queries (status + post lookup)
 *
 * Idempotent. CLI or web (SUPER_ADMIN).
 *
 *   php database/migrate_blog_comments_phase2.php
 */

require_once dirname(__DIR__) . '/config/config.php';

$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
    session_start();
    if (empty($_SESSION['user_id']) || ($_SESSION['user_role'] ?? '') !== 'SUPER_ADMIN') {
        http_response_code(403); die("403 — Solo SUPER_ADMIN.");
    }
}

function out(string $m, bool $ok = true): void {
    global $isCli;
    if ($isCli) echo ($ok ? '✓ ' : '✗ ') . $m . PHP_EOL;
    else echo "<li style='color:" . ($ok ? '#16a34a' : '#dc2626') . "'>" . htmlspecialchars($m) . "</li>";
}

if (!$isCli) echo "<h2>Migración blog comments phase 2</h2><ul>";

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // 1. blog_posts.allow_comments
    $col = $pdo->query("SHOW COLUMNS FROM blog_posts WHERE Field = 'allow_comments'")->fetch(PDO::FETCH_ASSOC);
    if (!$col) {
        $pdo->exec("ALTER TABLE blog_posts ADD COLUMN allow_comments TINYINT(1) NOT NULL DEFAULT 1 AFTER show_author");
        out("blog_posts.allow_comments: añadida.");
    } else {
        out("blog_posts.allow_comments: ya existe.");
    }

    // 2. blog_comments.user_agent
    $col = $pdo->query("SHOW COLUMNS FROM blog_comments WHERE Field = 'user_agent'")->fetch(PDO::FETCH_ASSOC);
    if (!$col) {
        $pdo->exec("ALTER TABLE blog_comments ADD COLUMN user_agent VARCHAR(255) NULL AFTER ip");
        out("blog_comments.user_agent: añadida.");
    } else {
        out("blog_comments.user_agent: ya existe.");
    }

    // 3. blog_comments.parent_id (threading, 1 level)
    $col = $pdo->query("SHOW COLUMNS FROM blog_comments WHERE Field = 'parent_id'")->fetch(PDO::FETCH_ASSOC);
    if (!$col) {
        $pdo->exec("ALTER TABLE blog_comments ADD COLUMN parent_id INT NULL DEFAULT NULL AFTER post_id");
        // Self-referential FK with ON DELETE SET NULL — replies survive parent deletion as orphans
        // (the UI shows them as top-level).
        $pdo->exec("ALTER TABLE blog_comments ADD CONSTRAINT fk_blog_comments_parent FOREIGN KEY (parent_id) REFERENCES blog_comments(id) ON DELETE SET NULL");
        out("blog_comments.parent_id: añadida (+ FK self-ref SET NULL).");
    } else {
        out("blog_comments.parent_id: ya existe.");
    }

    // 4. blog_comments.ip resize → VARCHAR(64) for SHA-256 hashes.
    //    Initial schema had VARCHAR(45) for raw IPv6, but BlogCommentModel::ipHash
    //    produces 64-char hex; INSERTs were silently truncated → 22001.
    $col = $pdo->query("SHOW COLUMNS FROM blog_comments WHERE Field = 'ip'")->fetch(PDO::FETCH_ASSOC);
    if ($col && preg_match('/varchar\((\d+)\)/i', (string) $col['Type'], $m) && (int) $m[1] < 64) {
        $pdo->exec("ALTER TABLE blog_comments MODIFY COLUMN ip VARCHAR(64) NULL");
        out("blog_comments.ip ampliada de VARCHAR({$m[1]}) → VARCHAR(64) (para hashes SHA-256).");
    } else {
        out("blog_comments.ip: ya está dimensionada correctamente.");
    }

    // 5. Indexes
    $idx = $pdo->query("SHOW INDEX FROM blog_comments WHERE Key_name = 'ix_blog_comments_status'");
    if (!$idx || $idx->rowCount() === 0) {
        $pdo->exec("ALTER TABLE blog_comments ADD KEY ix_blog_comments_status (status, deleted_at)");
        out("Índice ix_blog_comments_status añadido.");
    } else {
        out("Índice ix_blog_comments_status: ya existe.");
    }

    $idx = $pdo->query("SHOW INDEX FROM blog_comments WHERE Key_name = 'ix_blog_comments_post_status'");
    if (!$idx || $idx->rowCount() === 0) {
        $pdo->exec("ALTER TABLE blog_comments ADD KEY ix_blog_comments_post_status (post_id, status, deleted_at)");
        out("Índice ix_blog_comments_post_status añadido.");
    } else {
        out("Índice ix_blog_comments_post_status: ya existe.");
    }

    out("Migración completada.");
} catch (Throwable $e) {
    out("Error: " . $e->getMessage(), false);
    if (!$isCli) echo "</ul>";
    exit(1);
}

if (!$isCli) echo "</ul>";
