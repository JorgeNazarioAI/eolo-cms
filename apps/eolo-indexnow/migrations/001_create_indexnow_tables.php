<?php
/**
 * Eolo IndexNow migration — create the App's private logging table.
 */

return function (\PDO $pdo): void {
    $exists = $pdo->query("SHOW TABLES LIKE 'app_indexnow_log'")->fetch();
    if (!$exists) {
        $pdo->exec("
            CREATE TABLE app_indexnow_log (
                id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                entity_type   VARCHAR(50) NOT NULL DEFAULT 'manual',
                entity_id     INT NULL,
                url           VARCHAR(255) NOT NULL,
                engine        VARCHAR(50) NOT NULL,
                response_code INT NOT NULL,
                response_body TEXT NULL,
                created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY ix_in_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }
};
