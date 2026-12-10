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
 * Migration: add 2FA columns to the users table.
 * Idempotent — safe to re-run.
 *
 *   php database/migrate_2fa.php
 *   or visit /database/migrate_2fa.php in the browser as SUPER_ADMIN.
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

if (!$isCli) echo "<h2>Migración 2FA</h2><ul>";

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

    $migrations = [
        'totp_secret' => "ALTER TABLE users ADD COLUMN totp_secret VARCHAR(64) DEFAULT NULL AFTER status",
        'totp_enabled' => "ALTER TABLE users ADD COLUMN totp_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER totp_secret",
        'totp_recovery_codes' => "ALTER TABLE users ADD COLUMN totp_recovery_codes TEXT DEFAULT NULL AFTER totp_enabled",
        'totp_enabled_at' => "ALTER TABLE users ADD COLUMN totp_enabled_at TIMESTAMP NULL DEFAULT NULL AFTER totp_recovery_codes",
    ];

    foreach ($migrations as $col => $sql) {
        if ($columnExists($col)) {
            out("Columna `users.$col` ya existe — sin cambios.");
            continue;
        }
        $pdo->exec($sql);
        out("Columna `users.$col` añadida.");
    }

    out("Migración 2FA completada correctamente.");
} catch (Throwable $e) {
    out("Error: " . $e->getMessage(), false);
    if (!$isCli) {
        echo "</ul>";
        exit(1);
    }
}

if (!$isCli) echo "</ul><p><a href='" . htmlspecialchars(URLROOT) . "/admin'>Volver al panel</a></p>";
