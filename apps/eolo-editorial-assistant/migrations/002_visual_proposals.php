<?php
declare(strict_types=1);

return function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS editorial_visual_records (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        usage_id BIGINT UNSIGNED NULL,
        record_type VARCHAR(16) NOT NULL,
        status VARCHAR(20) NOT NULL,
        payload_cipher MEDIUMTEXT NOT NULL,
        sections_status VARCHAR(16) NOT NULL DEFAULT 'pending',
        identity_status VARCHAR(16) NOT NULL DEFAULT 'pending',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        expires_at DATETIME NOT NULL,
        INDEX editorial_visual_owner (user_id, record_type, expires_at),
        INDEX editorial_visual_status (record_type, status, expires_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $usageColumn = $pdo->query("SHOW COLUMNS FROM editorial_visual_records LIKE 'usage_id'")->fetch(PDO::FETCH_ASSOC);
    if (!$usageColumn) $pdo->exec('ALTER TABLE editorial_visual_records ADD COLUMN usage_id BIGINT UNSIGNED NULL AFTER user_id');
};
