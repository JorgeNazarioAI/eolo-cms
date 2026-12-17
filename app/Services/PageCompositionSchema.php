<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

/** Additive, repeatable schema support for bounded page compositions. */
final class PageCompositionSchema
{
    public static function installed(PDO $pdo): bool
    {
        try {
            $columns = $pdo->query("SHOW COLUMNS FROM sections LIKE 'parent_section_id'")->fetch(PDO::FETCH_ASSOC);
            $history = $pdo->query("SHOW TABLES LIKE 'page_composition_history'")->fetchColumn();
            $templates = $pdo->query("SHOW TABLES LIKE 'page_composition_templates'")->fetchColumn();
            return (bool) ($columns && $history && $templates);
        } catch (\Throwable) {
            return false;
        }
    }

    public static function historyAvailable(PDO $pdo): bool
    {
        try { return (bool) $pdo->query("SHOW TABLES LIKE 'page_composition_history'")->fetchColumn(); }
        catch (\Throwable) { return false; }
    }

    public static function migrate(PDO $pdo): void
    {
        $columns = [];
        foreach ($pdo->query('SHOW COLUMNS FROM sections')->fetchAll(PDO::FETCH_ASSOC) as $column) {
            $columns[(string) $column['Field']] = true;
        }
        if (!isset($columns['parent_section_id'])) {
            $pdo->exec('ALTER TABLE sections ADD COLUMN parent_section_id INT NULL AFTER page_id');
        }
        if (!isset($columns['parent_slot'])) {
            $pdo->exec('ALTER TABLE sections ADD COLUMN parent_slot VARCHAR(16) NULL AFTER parent_section_id');
        }

        $indexes = [];
        foreach ($pdo->query('SHOW INDEX FROM sections')->fetchAll(PDO::FETCH_ASSOC) as $index) {
            $indexes[(string) $index['Key_name']] = true;
        }
        if (!isset($indexes['idx_section_composition_order'])) {
            $pdo->exec('CREATE INDEX idx_section_composition_order ON sections (page_id,parent_section_id,parent_slot,sort_order,id)');
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS page_composition_history (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            page_id INT NOT NULL,
            operation_id CHAR(36) NOT NULL,
            user_id INT NULL,
            before_json LONGTEXT NOT NULL,
            after_json LONGTEXT NOT NULL,
            undone_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_page_composition_operation (page_id,operation_id),
            KEY idx_page_composition_history (page_id,id,undone_at),
            CONSTRAINT fk_page_composition_history_page FOREIGN KEY (page_id) REFERENCES pages(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS page_composition_templates (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(150) NOT NULL,
            category VARCHAR(80) NOT NULL DEFAULT 'general',
            description VARCHAR(500) NOT NULL DEFAULT '',
            schema_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
            version INT UNSIGNED NOT NULL DEFAULT 1,
            composition_json JSON NOT NULL,
            archived_at DATETIME NULL,
            created_by INT NULL,
            updated_by INT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_composition_template_listing (archived_at,category,name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS page_composition_template_versions (
            template_id BIGINT UNSIGNED NOT NULL,
            version INT UNSIGNED NOT NULL,
            schema_version SMALLINT UNSIGNED NOT NULL,
            composition_json JSON NOT NULL,
            created_by INT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (template_id,version),
            KEY idx_composition_template_version_date (created_at),
            CONSTRAINT fk_composition_template_version FOREIGN KEY (template_id) REFERENCES page_composition_templates(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
}
