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
 * Migration: move page meta title/description into seo_meta.
 *
 * Pages historically kept their meta_title/meta_desc in the `pages` table while
 * the rest of the CMS (blog, categories) used the polymorphic `seo_meta` table.
 * The page editor now treats seo_meta as the single source of truth, so this
 * backfills existing pages: for every page with a non-empty meta_title or
 * meta_desc, it writes those values into seo_meta (entity_type='page') WITHOUT
 * overwriting any meta already present there.
 *
 * Non-destructive: the pages.meta_title / pages.meta_desc columns are left in
 * place (still mirrored on save) so the change is fully reversible.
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

if (!$isCli) echo '<h2>Migración: Meta de Páginas → seo_meta</h2><ul>';

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET,
        DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // Pages carrying a meta_title or meta_desc worth migrating.
    $pages = $pdo->query(
        "SELECT id, meta_title, meta_desc FROM pages
         WHERE (meta_title IS NOT NULL AND meta_title <> '')
            OR (meta_desc  IS NOT NULL AND meta_desc  <> '')"
    )->fetchAll(PDO::FETCH_ASSOC);

    if (!$pages) {
        out('No hay páginas con meta para migrar.');
    }

    // INSERT a fresh row, or fill ONLY the empty meta_title/meta_description of
    // an existing seo_meta row (COALESCE keeps any value already there). Other
    // SEO fields (canonical, robots, OG, focus keyword) are never touched.
    $stmt = $pdo->prepare(
        "INSERT INTO seo_meta (entity_type, entity_id, meta_title, meta_description)
         VALUES ('page', :id, :mt, :md)
         ON DUPLICATE KEY UPDATE
            meta_title       = COALESCE(NULLIF(meta_title, ''), VALUES(meta_title)),
            meta_description = COALESCE(NULLIF(meta_description, ''), VALUES(meta_description))"
    );

    $migrated = 0;
    foreach ($pages as $p) {
        $mt = trim((string) ($p['meta_title'] ?? ''));
        $md = trim((string) ($p['meta_desc'] ?? ''));
        $stmt->execute([
            ':id' => (int) $p['id'],
            ':mt' => $mt !== '' ? $mt : null,
            ':md' => $md !== '' ? $md : null,
        ]);
        $migrated++;
    }

    out("Páginas procesadas: {$migrated}.");
    out('Migración completada. Las columnas pages.meta_title/meta_desc se conservan como respaldo.');
} catch (\Throwable $e) {
    out('Error: ' . $e->getMessage(), false);
}

if (!$isCli) echo '</ul>';
