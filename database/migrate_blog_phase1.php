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
 * Migration: blog phase 1 — scheduled status + show_author + comments stub
 * + category/tag descriptions.
 *
 * Idempotent. Safe to re-run. CLI or web (SUPER_ADMIN).
 *
 *   php database/migrate_blog_phase1.php
 *
 * What it does:
 *   1. blog_posts.status ENUM gains 'scheduled' (if not already).
 *   2. blog_posts.show_author TINYINT(1) NOT NULL DEFAULT 1 (added if missing).
 *   3. blog_categories.description TEXT NULL (added if missing).
 *   4. blog_tags.description TEXT NULL (added if missing).
 *   5. blog_comments table created (stub for a future comments UI; no UI yet).
 *
 * Rollback (manual):
 *   DROP TABLE blog_comments;
 *   ALTER TABLE blog_posts DROP COLUMN show_author;
 *   ALTER TABLE blog_categories DROP COLUMN description;
 *   ALTER TABLE blog_tags DROP COLUMN description;
 *   -- status enum: only revert if no rows currently use 'scheduled'.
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

if (!$isCli) echo "<h2>Migración: blog phase 1</h2><ul>";

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // 1. status enum
    $col = $pdo->query("SHOW COLUMNS FROM blog_posts WHERE Field = 'status'")->fetch(PDO::FETCH_ASSOC);
    if ($col && stripos((string) $col['Type'], "'scheduled'") === false) {
        $pdo->exec("ALTER TABLE blog_posts MODIFY COLUMN status ENUM('draft','published','scheduled') DEFAULT 'draft'");
        out("blog_posts.status: añadido 'scheduled'.");
    } else {
        out("blog_posts.status: 'scheduled' ya presente.");
    }

    // 2. show_author
    $col = $pdo->query("SHOW COLUMNS FROM blog_posts WHERE Field = 'show_author'")->fetch(PDO::FETCH_ASSOC);
    if (!$col) {
        $pdo->exec("ALTER TABLE blog_posts ADD COLUMN show_author TINYINT(1) NOT NULL DEFAULT 1 AFTER status");
        out("blog_posts.show_author: añadida.");
    } else {
        out("blog_posts.show_author: ya existe.");
    }

    // 3. blog_categories.description
    $col = $pdo->query("SHOW COLUMNS FROM blog_categories WHERE Field = 'description'")->fetch(PDO::FETCH_ASSOC);
    if (!$col) {
        $pdo->exec("ALTER TABLE blog_categories ADD COLUMN description TEXT NULL AFTER slug");
        out("blog_categories.description: añadida.");
    } else {
        out("blog_categories.description: ya existe.");
    }

    // 4. blog_tags.description
    $col = $pdo->query("SHOW COLUMNS FROM blog_tags WHERE Field = 'description'")->fetch(PDO::FETCH_ASSOC);
    if (!$col) {
        $pdo->exec("ALTER TABLE blog_tags ADD COLUMN description TEXT NULL AFTER slug");
        out("blog_tags.description: añadida.");
    } else {
        out("blog_tags.description: ya existe.");
    }

    // 5. blog_comments stub (no UI yet — model created so the schema is ready).
    $exists = $pdo->query("SHOW TABLES LIKE 'blog_comments'")->fetchColumn();
    if (!$exists) {
        $pdo->exec(
            "CREATE TABLE blog_comments (
                id          INT NOT NULL AUTO_INCREMENT,
                post_id     INT NOT NULL,
                author_name VARCHAR(120) NOT NULL,
                author_email VARCHAR(255) NULL,
                content     TEXT NOT NULL,
                status      ENUM('pending','approved','spam') NOT NULL DEFAULT 'pending',
                ip          VARCHAR(45) NULL,
                created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                deleted_at  TIMESTAMP NULL DEFAULT NULL,
                PRIMARY KEY (id),
                KEY ix_blog_comments_post (post_id, status),
                CONSTRAINT fk_blog_comments_post FOREIGN KEY (post_id) REFERENCES blog_posts(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        out("Tabla blog_comments creada (stub para futuro UI).");
    } else {
        out("Tabla blog_comments ya existe.");
    }

    out("Migración completada.");
} catch (Throwable $e) {
    out("Error: " . $e->getMessage(), false);
    if (!$isCli) echo "</ul>";
    exit(1);
}

if (!$isCli) echo "</ul><p><a href='" . htmlspecialchars(URLROOT) . "/admin'>Volver</a></p>";
