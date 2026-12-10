<?php
/**
 * Hello World migration — create the App's private table.
 *
 * App migrations follow the convention: return an idempotent closure that
 * receives the shared PDO handle. AppManager::runMigrations() executes every
 * file in this directory (sorted) when the App is installed.
 */

return function (\PDO $pdo): void {
    $exists = $pdo->query("SHOW TABLES LIKE 'app_hello_world_log'")->fetch();
    if (!$exists) {
        $pdo->exec("
            CREATE TABLE app_hello_world_log (
                id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                path       VARCHAR(255) NOT NULL DEFAULT '/',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY ix_hw_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }
};
