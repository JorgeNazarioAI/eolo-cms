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
 * Migration: create the rate_limits table used by Security::checkRateLimit().
 * Replaces the legacy storage/security/rate_limit.json file (race-prone).
 * Idempotent — safe to re-run.
 *
 *   php database/migrate_rate_limits.php
 *   or visit /database/migrate_rate_limits.php in the browser as SUPER_ADMIN.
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

function out($msg, $ok = true) {
    global $isCli;
    if ($isCli) {
        echo ($ok ? '✓ ' : '✗ ') . $msg . PHP_EOL;
    } else {
        $color = $ok ? '#16a34a' : '#dc2626';
        echo "<li style='color:$color;'>" . htmlspecialchars($msg) . "</li>";
    }
}

if (!$isCli) echo "<h2>Migración: rate_limits</h2><ul>";

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $sql = "CREATE TABLE IF NOT EXISTS rate_limits (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        bucket VARCHAR(120) NOT NULL,
        hit_at INT UNSIGNED NOT NULL,
        INDEX idx_rl_bucket_time (bucket, hit_at),
        INDEX idx_rl_hit_at (hit_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    $pdo->exec($sql);
    out("Tabla `rate_limits` verificada/creada.");
    $pdo->exec("CREATE TABLE IF NOT EXISTS rate_limit_buckets (
        bucket VARCHAR(120) NOT NULL PRIMARY KEY,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    out("Tabla `rate_limit_buckets` verificada/creada.");

    // Best-effort cleanup of the legacy JSON file
    $legacy = dirname(__DIR__) . '/storage/security/rate_limit.json';
    if (file_exists($legacy)) {
        if (@unlink($legacy)) {
            out("Archivo legacy `storage/security/rate_limit.json` eliminado.");
        } else {
            out("Aviso: no pude eliminar `storage/security/rate_limit.json` (permisos). Bórralo a mano.", false);
        }
    }

    out("Migración completada correctamente.");
} catch (Throwable $e) {
    out("Error: " . $e->getMessage(), false);
    if (!$isCli) {
        echo "</ul>";
        exit(1);
    }
}

if (!$isCli) echo "</ul><p><a href='" . htmlspecialchars(URLROOT) . "/admin'>Volver al panel</a></p>";
