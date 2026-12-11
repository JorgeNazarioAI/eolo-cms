<?php
declare(strict_types=1);

/**
 * Idempotent core migration for Eolo Login Security.
 *
 * CLI-only by design: it never acts as an HTTP authentication bypass. It
 * creates the new security tables and extends session tracking without
 * reading, activating, or deleting historical 2FA columns.
 */
require_once dirname(__DIR__) . '/config/config.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('403 — Esta migración solo puede ejecutarse por CLI.');
}

$targetDb = getenv('EOLO_LOGIN_SECURITY_DB') ?: DB_NAME;
if (!is_string($targetDb) || !preg_match('/^[A-Za-z0-9_]+$/', $targetDb)) throw new RuntimeException('Nombre de base de datos inválido.');
$pdo = new PDO(
    'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . $targetDb . ';charset=' . DB_CHARSET,
    DB_USER,
    DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$columnExists = static function (string $table, string $column) use ($pdo, $targetDb): bool {
    $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :t AND COLUMN_NAME = :c');
    $q->execute([':db' => $targetDb, ':t' => $table, ':c' => $column]);
    return (int) $q->fetchColumn() > 0;
};

$tableExists = static function (string $table) use ($pdo, $targetDb): bool {
    $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :t');
    $q->execute([':db' => $targetDb, ':t' => $table]);
    return (int) $q->fetchColumn() > 0;
};

if (!$tableExists('users')) {
    throw new RuntimeException('La tabla users no existe; no se puede aplicar Login Security.');
}

if ($tableExists('user_sessions')) {
    $alter = [];
    if (!$columnExists('user_sessions', 'expires_at')) $alter[] = "ADD COLUMN expires_at TIMESTAMP NULL DEFAULT NULL AFTER last_seen_at";
    if (!$columnExists('user_sessions', 'revoked_reason')) $alter[] = "ADD COLUMN revoked_reason VARCHAR(80) NULL DEFAULT NULL AFTER revoked_at";
    if (!$columnExists('user_sessions', 'auth_version')) $alter[] = "ADD COLUMN auth_version SMALLINT UNSIGNED NOT NULL DEFAULT 1 AFTER revoked_reason";
    if ($alter) $pdo->exec('ALTER TABLE user_sessions ' . implode(', ', $alter));
} else {
    $pdo->exec("CREATE TABLE user_sessions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        session_token_hash CHAR(64) NOT NULL,
        ip_hash CHAR(64) NOT NULL,
        user_agent VARCHAR(255) NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        last_seen_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        expires_at TIMESTAMP NULL DEFAULT NULL,
        revoked_at TIMESTAMP NULL DEFAULT NULL,
        revoked_reason VARCHAR(80) NULL DEFAULT NULL,
        auth_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
        UNIQUE KEY uq_login_security_session_token (session_token_hash),
        INDEX ix_login_security_user (user_id),
        INDEX ix_login_security_last_seen (last_seen_at),
        CONSTRAINT fk_login_security_session_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

$tables = [
    'user_mfa' => "CREATE TABLE user_mfa (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        secret_ciphertext TEXT NOT NULL,
        enabled_at TIMESTAMP NULL DEFAULT NULL,
        last_used_step BIGINT UNSIGNED NULL DEFAULT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_login_security_mfa_user (user_id),
        CONSTRAINT fk_login_security_mfa_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    'auth_challenges' => "CREATE TABLE auth_challenges (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        token_hash CHAR(64) NOT NULL,
        user_id INT NOT NULL,
        session_binding_hash CHAR(64) NOT NULL,
        purpose VARCHAR(32) NOT NULL,
        expires_at TIMESTAMP NOT NULL,
        attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
        consumed_at TIMESTAMP NULL DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_login_security_challenge_token (token_hash),
        INDEX ix_login_security_challenge_expiry (expires_at),
        CONSTRAINT fk_login_security_challenge_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    'user_recovery_codes' => "CREATE TABLE user_recovery_codes (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        code_hash VARCHAR(255) NOT NULL,
        consumed_at TIMESTAMP NULL DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX ix_login_security_recovery_user (user_id),
        CONSTRAINT fk_login_security_recovery_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    'password_reset_tokens' => "CREATE TABLE password_reset_tokens (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        token_hash CHAR(64) NOT NULL,
        user_id INT NOT NULL,
        expires_at TIMESTAMP NOT NULL,
        consumed_at TIMESTAMP NULL DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_login_security_reset_token (token_hash),
        INDEX ix_login_security_reset_expiry (expires_at),
        CONSTRAINT fk_login_security_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    'auth_events' => "CREATE TABLE auth_events (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT NULL,
        event VARCHAR(64) NOT NULL,
        outcome VARCHAR(24) NOT NULL,
        ip_hmac CHAR(64) NULL,
        user_agent VARCHAR(255) NULL,
        request_id CHAR(36) NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX ix_login_security_events_date (created_at),
        INDEX ix_login_security_events_user_date (user_id, created_at),
        CONSTRAINT fk_login_security_event_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
];

foreach ($tables as $name => $sql) {
    if (!$tableExists($name)) $pdo->exec($sql);
}

echo "Login Security: migración idempotente aplicada.\n";
echo "Las columnas históricas migrate_2fa/migrate_encryption/migrate_drop_2fa no se reutilizaron.\n";
