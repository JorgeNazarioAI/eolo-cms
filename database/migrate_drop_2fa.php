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
 * Migration: remove 2FA columns from the users table.
 *
 * Two-Factor Authentication has been removed from the CMS. This drops the
 * now-unused TOTP columns added by migrate_2fa.php. Idempotent — safe to
 * re-run; columns that no longer exist are skipped.
 *
 *   php database/migrate_drop_2fa.php
 *   or visit /database/migrate_drop_2fa.php in the browser as SUPER_ADMIN.
 */

require_once dirname(__DIR__) . '/config/config.php';

// CLI vs browser session check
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

if (!$isCli) echo "<h2>Migración: eliminar 2FA</h2><ul>";

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // Helper to check whether a column exists on `users`
    $columnExists = function (string $name) use ($pdo): bool {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = :db AND TABLE_NAME = 'users' AND COLUMN_NAME = :col"
        );
        $stmt->execute([':db' => DB_NAME, ':col' => $name]);
        return ((int) $stmt->fetchColumn()) > 0;
    };

    // Drop in reverse dependency order (none are FKs, but mirror the add order).
    $columns = [
        'totp_enabled_at',
        'totp_recovery_codes',
        'totp_enabled',
        'totp_secret',
    ];

    foreach ($columns as $col) {
        if (!$columnExists($col)) {
            out("Columna `users.$col` no existe — sin cambios.");
            continue;
        }
        $pdo->exec("ALTER TABLE users DROP COLUMN `$col`");
        out("Columna `users.$col` eliminada.");
    }

    out("Migración de eliminación de 2FA completada correctamente.");
} catch (Throwable $e) {
    out("Error: " . $e->getMessage(), false);
    if (!$isCli) {
        echo "</ul>";
        exit(1);
    }
}

if (!$isCli) echo "</ul><p><a href='" . htmlspecialchars(URLROOT) . "/admin'>Volver al panel</a></p>";
