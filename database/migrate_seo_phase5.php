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
 * Migration: SEO Manager — Phase 5.
 *
 *   - seo_404_logs:  one row per broken path, with a hit counter. Feeds the
 *                    "Errores 404" admin view and the create-301-from-404 flow.
 *   - seo_keywords:  lightweight keyword registry (intent, priority, manual
 *                    position tracking) to plan content and spot cannibalization.
 *
 * Idempotent. CLI or web (SUPER_ADMIN only).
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

if (!$isCli) echo '<h2>Migración: SEO Manager — Fase 5</h2><ul>';

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET,
        DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    if ($pdo->query("SHOW TABLES LIKE 'seo_404_logs'")->fetchColumn()) {
        out('Tabla `seo_404_logs` ya existe.');
    } else {
        $pdo->exec(
            "CREATE TABLE seo_404_logs (
                id          INT AUTO_INCREMENT PRIMARY KEY,
                path        VARCHAR(255) NOT NULL,
                hits        INT NOT NULL DEFAULT 1,
                referer     VARCHAR(255) NULL,
                resolved    TINYINT(1) NOT NULL DEFAULT 0,
                last_seen   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_404_path (path),
                INDEX ix_404_resolved (resolved, hits)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        out('Tabla `seo_404_logs` creada.');
    }

    if ($pdo->query("SHOW TABLES LIKE 'seo_keywords'")->fetchColumn()) {
        out('Tabla `seo_keywords` ya existe.');
    } else {
        $pdo->exec(
            "CREATE TABLE seo_keywords (
                id           INT AUTO_INCREMENT PRIMARY KEY,
                keyword      VARCHAR(160) NOT NULL,
                target_url   VARCHAR(255) NULL,
                intent       ENUM('informativa','comercial','transaccional','local','marca') NULL,
                priority     ENUM('alta','media','baja') NOT NULL DEFAULT 'media',
                volume       INT NULL,
                difficulty   INT NULL,
                current_pos  INT NULL,
                target_pos   INT NULL,
                review_date  DATE NULL,
                notes        TEXT NULL,
                created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_keyword (keyword),
                INDEX ix_kw_priority (priority)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        out('Tabla `seo_keywords` creada.');
    }

    out('Migración SEO Fase 5 completada.');
} catch (\Throwable $e) {
    out('Error: ' . $e->getMessage(), false);
}

if (!$isCli) echo '</ul>';
