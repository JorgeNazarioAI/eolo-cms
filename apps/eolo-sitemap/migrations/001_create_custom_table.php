<?php
/**
 * Eolo Sitemap Manager — create the App's custom-URLs table.
 *
 * App migrations return an idempotent closure receiving the shared PDO handle.
 * AppManager runs every file in this directory (sorted) on install.
 *
 * Holds manual URLs the CMS doesn't know about (static landings, external
 * resources, special routes) that get merged into the public sitemap.
 */

return function (\PDO $pdo): void {
    $exists = $pdo->query("SHOW TABLES LIKE 'app_sitemap_custom'")->fetch();
    if (!$exists) {
        $pdo->exec("
            CREATE TABLE app_sitemap_custom (
                id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                loc        VARCHAR(2048) NOT NULL,
                changefreq VARCHAR(12) NOT NULL DEFAULT 'monthly',
                priority   DECIMAL(2,1) NOT NULL DEFAULT 0.5,
                lastmod    DATE NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY ux_sitemap_loc (loc(255))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }
};
