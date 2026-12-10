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
 * Migration: SEO Manager — Phase 1.
 *
 *   - seo_meta: polymorphic per-entity SEO record (page/post/category/tag/form).
 *               One table covers every content type instead of bolting columns
 *               onto each table. Keyed UNIQUE(entity_type, entity_id).
 *   - Backfill: existing pages.meta_title / meta_desc are copied into seo_meta
 *               so the new layer is populated without losing prior data.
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

if (!$isCli) echo '<h2>Migración: SEO Manager — Fase 1</h2><ul>';

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET,
        DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // ── seo_meta ──────────────────────────────────────────────────────────
    $exists = $pdo->query("SHOW TABLES LIKE 'seo_meta'")->fetchColumn();
    if ($exists) {
        out('Tabla `seo_meta` ya existe.');
    } else {
        $pdo->exec(
            "CREATE TABLE seo_meta (
                id                 INT AUTO_INCREMENT PRIMARY KEY,
                entity_type        VARCHAR(32) NOT NULL,
                entity_id          INT NOT NULL,
                meta_title         VARCHAR(255) NULL,
                meta_description   VARCHAR(320) NULL,
                canonical_url      VARCHAR(255) NULL,
                focus_keyword      VARCHAR(120) NULL,
                og_title           VARCHAR(255) NULL,
                og_description     VARCHAR(320) NULL,
                og_image_id        INT NULL,
                robots_index       TINYINT(1) NOT NULL DEFAULT 1,
                robots_follow      TINYINT(1) NOT NULL DEFAULT 1,
                schema_json        JSON NULL,
                sitemap_priority   DECIMAL(2,1) NULL,
                sitemap_changefreq VARCHAR(12) NULL,
                sitemap_exclude    TINYINT(1) NOT NULL DEFAULT 0,
                score              TINYINT NULL,
                created_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_entity (entity_type, entity_id),
                INDEX ix_seo_robots (robots_index),
                INDEX ix_seo_sitemap (sitemap_exclude)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        out('Tabla `seo_meta` creada.');
    }

    // ── Backfill from pages.meta_title / meta_desc ────────────────────────
    // Only insert rows that don't already exist, so re-runs are safe and
    // never clobber edits made through the new SEO layer.
    $hasPages = $pdo->query("SHOW TABLES LIKE 'pages'")->fetchColumn();
    if (!$hasPages) {
        out('Tabla `pages` no encontrada — se omite el backfill.');
    } else {
        $rows = $pdo->query(
            "SELECT id, meta_title, meta_desc FROM pages
             WHERE (meta_title IS NOT NULL AND meta_title <> '')
                OR (meta_desc  IS NOT NULL AND meta_desc  <> '')"
        )->fetchAll(PDO::FETCH_ASSOC);

        $ins = $pdo->prepare(
            "INSERT INTO seo_meta (entity_type, entity_id, meta_title, meta_description)
             VALUES ('page', :id, :mt, :md)
             ON DUPLICATE KEY UPDATE
                meta_title       = COALESCE(seo_meta.meta_title, VALUES(meta_title)),
                meta_description = COALESCE(seo_meta.meta_description, VALUES(meta_description))"
        );

        $n = 0;
        foreach ($rows as $r) {
            $ins->execute([
                ':id' => (int) $r['id'],
                ':mt' => ($r['meta_title'] !== '' ? $r['meta_title'] : null),
                ':md' => ($r['meta_desc']  !== '' ? $r['meta_desc']  : null),
            ]);
            $n++;
        }
        out("Backfill de páginas: $n fila(s) procesada(s).");
    }

    out('Migración SEO Fase 1 completada.');
} catch (\Throwable $e) {
    out('Error: ' . $e->getMessage(), false);
}

if (!$isCli) echo '</ul>';
