<?php
declare(strict_types=1);
return function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS app_catalog_categories (
        uuid CHAR(32) PRIMARY KEY, name VARCHAR(120) NOT NULL UNIQUE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS app_catalog_products (
        uuid CHAR(32) PRIMARY KEY,
        title VARCHAR(200) NOT NULL,
        category_uuid CHAR(32) NULL,
        state VARCHAR(16) NOT NULL DEFAULT 'draft',
        featured TINYINT NOT NULL DEFAULT 0,
        draft_json LONGTEXT NOT NULL,
        public_json LONGTEXT NULL,
        version INT NOT NULL DEFAULT 1,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        published_at TIMESTAMP NULL,
        INDEX catalog_public (state, featured, category_uuid)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
