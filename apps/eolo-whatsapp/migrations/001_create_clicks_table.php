<?php
/**
 * Eolo WhatsApp — create the click-analytics table.
 *
 * App migrations return an idempotent closure receiving the shared PDO handle.
 * Stores one row per button click (path + timestamp, no personal data) so the
 * dashboard can report totals and recent activity.
 */

return function (\PDO $pdo): void {
    $exists = $pdo->query("SHOW TABLES LIKE 'app_whatsapp_clicks'")->fetch();
    if (!$exists) {
        $pdo->exec("
            CREATE TABLE app_whatsapp_clicks (
                id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                path       VARCHAR(255) NOT NULL DEFAULT '/',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY ix_wa_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }
};
