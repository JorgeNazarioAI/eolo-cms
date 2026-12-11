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
 * Migration: security hardening phase 3
 *
 *   - user_sessions:    one row per active admin login. Lets us list/kill
 *                       sessions and verify each request belongs to a known
 *                       session (prevents abandoned session-id reuse).
 *   - csp_violations:   counts of CSP report-uri events for the dashboard.
 *   - settings.security_policy: JSON blob with force_2fa_super_admin flag,
 *                       password_min_length, etc.
 *
 * Idempotent. CLI or web (SUPER_ADMIN).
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

if (!$isCli) echo '<h2>Migración: security phase 3</h2><ul>';

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET,
        DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // ── user_sessions ──────────────────────────────────────────────────────
    $exists = $pdo->query("SHOW TABLES LIKE 'user_sessions'")->fetchColumn();
    if ($exists) {
        out('Tabla `user_sessions` ya existe.');
    } else {
        $pdo->exec(
            "CREATE TABLE user_sessions (
                id                  INT AUTO_INCREMENT PRIMARY KEY,
                user_id             INT NOT NULL,
                session_token_hash  CHAR(64) NOT NULL,
                ip_hash             CHAR(64) NOT NULL,
                user_agent          VARCHAR(255),
                created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                last_seen_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                revoked_at          TIMESTAMP NULL DEFAULT NULL,
                UNIQUE KEY uq_token (session_token_hash),
                INDEX ix_user (user_id),
                INDEX ix_last_seen (last_seen_at),
                CONSTRAINT fk_session_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        out('Tabla `user_sessions` creada.');
    }

    // ── csp_violations ─────────────────────────────────────────────────────
    $exists = $pdo->query("SHOW TABLES LIKE 'csp_violations'")->fetchColumn();
    if ($exists) {
        out('Tabla `csp_violations` ya existe.');
    } else {
        $pdo->exec(
            "CREATE TABLE csp_violations (
                id                  INT AUTO_INCREMENT PRIMARY KEY,
                document_uri        VARCHAR(500),
                blocked_uri         VARCHAR(500),
                violated_directive  VARCHAR(120),
                source_file         VARCHAR(500),
                line_number         INT,
                column_number       INT,
                user_agent          VARCHAR(255),
                ip_hash             CHAR(64),
                created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX ix_violation_time (created_at),
                INDEX ix_violation_directive (violated_directive)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        out('Tabla `csp_violations` creada.');
    }

    // ── settings.security_policy (default) ────────────────────────────────
    $stmt = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = 'security_policy' LIMIT 1");
    $stmt->execute();
    $row = $stmt->fetchColumn();
    if ($row === false || $row === null) {
        $default = [
            'force_2fa_super_admin' => false,
            'force_2fa_client_admin'=> false,
            'password_min_length'   => 10,
            'password_require_upper'=> true,
            'password_require_digit'=> true,
            'password_block_common' => true,
        ];
        $pdo->prepare("INSERT INTO settings (`key`, `value`) VALUES ('security_policy', :v)")
            ->execute([':v' => json_encode($default)]);
        out('Setting `security_policy` insertado con defaults seguros.');
    } else {
        out('Setting `security_policy` ya existe — no se sobrescribe.');
    }

    // ── storage dir for composer audit cache ──────────────────────────────
    $cacheDir = dirname(__DIR__) . '/storage/cache';
    if (!is_dir($cacheDir)) {
        mkdir($cacheDir, 0775, true);
        out('Directorio storage/cache creado.');
    }

    out('Migración completada.');
} catch (Throwable $e) {
    out('Error: ' . $e->getMessage(), false);
    if (!$isCli) echo '</ul>';
    exit(1);
}

if (!$isCli) echo '</ul>';
