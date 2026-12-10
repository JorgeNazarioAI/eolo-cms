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
 * Migration: Page categories.
 *
 *   - page_categories:      hierarchical taxonomy for pages (parent_id self-FK),
 *                           mirrors blog_categories so the admin UX is identical.
 *   - page_page_categories: pivot linking pages ↔ page_categories.
 *
 * Independent from blog_categories on purpose — page and blog taxonomies must
 * not bleed into each other. SEO for these categories lives in seo_meta under
 * entity_type = 'page_category'.
 *
 * Idempotent. Safe to run multiple times. CLI or web (SUPER_ADMIN only).
 */

require_once dirname(__DIR__) . '/config/config.php';

$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
    session_start();
    if (empty($_SESSION['user_id']) || ($_SESSION['user_role'] ?? '') !== 'SUPER_ADMIN') {
        http_response_code(403); die('403 — Solo SUPER_ADMIN.');
    }
}

function out(string $m, bool $ok = true): void {
    global $isCli;
    if ($isCli) echo ($ok ? '✓ ' : '✗ ') . $m . PHP_EOL;
    else echo "<li style='color:" . ($ok ? '#16a34a' : '#dc2626') . "'>" . htmlspecialchars($m) . "</li>";
}

if (!$isCli) echo '<h2>Migración: Categorías de Páginas</h2><ul>';

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET,
        DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // ── page_categories ────────────────────────────────────────────────────
    if ($pdo->query("SHOW TABLES LIKE 'page_categories'")->fetchColumn()) {
        out('Tabla `page_categories` ya existe.');
    } else {
        $pdo->exec(
            "CREATE TABLE page_categories (
                id         INT AUTO_INCREMENT PRIMARY KEY,
                name       VARCHAR(100) NOT NULL,
                slug       VARCHAR(100) NOT NULL,
                parent_id  INT DEFAULT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_page_cat_slug (slug),
                INDEX ix_page_cat_parent (parent_id),
                CONSTRAINT fk_page_cat_parent
                    FOREIGN KEY (parent_id) REFERENCES page_categories(id)
                    ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        out('Tabla `page_categories` creada.');
    }

    // ── page_page_categories (pivot) ───────────────────────────────────────
    if ($pdo->query("SHOW TABLES LIKE 'page_page_categories'")->fetchColumn()) {
        out('Tabla `page_page_categories` ya existe.');
    } else {
        $pdo->exec(
            "CREATE TABLE page_page_categories (
                page_id     INT NOT NULL,
                category_id INT NOT NULL,
                PRIMARY KEY (page_id, category_id),
                INDEX ix_ppc_category (category_id),
                CONSTRAINT fk_ppc_page
                    FOREIGN KEY (page_id) REFERENCES pages(id)
                    ON DELETE CASCADE,
                CONSTRAINT fk_ppc_category
                    FOREIGN KEY (category_id) REFERENCES page_categories(id)
                    ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        out('Tabla `page_page_categories` creada.');
    }

    out('Migración de categorías de páginas completada.');
} catch (\Throwable $e) {
    out('Error: ' . $e->getMessage(), false);
}

if (!$isCli) echo '</ul>';
