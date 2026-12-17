<?php
declare(strict_types=1);

return function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS editorial_ai_usage (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        task VARCHAR(24) NOT NULL,
        target_type VARCHAR(32) NOT NULL,
        target_id VARCHAR(64) NULL,
        context_json TEXT NOT NULL,
        provider VARCHAR(32) NOT NULL,
        model VARCHAR(80) NOT NULL,
        status VARCHAR(16) NOT NULL,
        input_chars INT UNSIGNED NOT NULL DEFAULT 0,
        output_chars INT UNSIGNED NOT NULL DEFAULT 0,
        estimated_cost_usd DECIMAL(12,6) NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX editorial_user_day (user_id, created_at),
        INDEX editorial_site_month (created_at, status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS editorial_ai_history (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        target_type VARCHAR(32) NOT NULL,
        target_id VARCHAR(64) NOT NULL,
        target_sub_id INT NULL,
        section_type VARCHAR(64) NOT NULL DEFAULT '',
        field_name VARCHAR(80) NOT NULL,
        before_cipher MEDIUMTEXT NOT NULL,
        after_cipher MEDIUMTEXT NOT NULL,
        applied_version BIGINT UNSIGNED NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        expires_at DATETIME NOT NULL,
        INDEX editorial_history_user (user_id, target_type, target_id, expires_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
