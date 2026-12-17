<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS editorial_guided_site_batches (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        batch_uuid CHAR(32) NOT NULL UNIQUE,
        user_id INT NOT NULL,
        idempotency_key CHAR(64) NOT NULL,
        schema_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
        recipe_id VARCHAR(64) NULL,
        state VARCHAR(24) NOT NULL DEFAULT 'brief_saved',
        version INT UNSIGNED NOT NULL DEFAULT 1,
        brief_cipher MEDIUMTEXT NOT NULL,
        plan_json LONGTEXT NULL,
        result_json LONGTEXT NULL,
        identity_base_version CHAR(64) NULL,
        identity_draft_base_version VARCHAR(64) NULL,
        identity_draft_version VARCHAR(64) NULL,
        identity_state VARCHAR(24) NOT NULL DEFAULT 'proposal',
        error_code VARCHAR(64) NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY editorial_guided_idempotency (user_id, idempotency_key),
        INDEX editorial_guided_owner_state (user_id, state, updated_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS editorial_guided_site_operations (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        batch_id BIGINT UNSIGNED NOT NULL,
        operation_uuid CHAR(32) NOT NULL,
        operation_type VARCHAR(32) NOT NULL,
        target_key VARCHAR(100) NOT NULL,
        resource_id VARCHAR(64) NULL,
        resource_version VARCHAR(64) NULL,
        status VARCHAR(24) NOT NULL,
        after_json LONGTEXT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY editorial_guided_operation (batch_id, operation_uuid),
        INDEX editorial_guided_operation_target (batch_id, operation_type, target_key),
        CONSTRAINT fk_editorial_guided_operation_batch FOREIGN KEY (batch_id)
            REFERENCES editorial_guided_site_batches(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
