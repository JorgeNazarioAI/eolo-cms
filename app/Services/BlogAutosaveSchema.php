<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

/** Idempotent compatibility migration for existing blog installations. */
final class BlogAutosaveSchema
{
    public static function ensure(PDO $pdo): void
    {
        if (self::ready($pdo)) {
            return;
        }

        $lock = SchemaMigrations::acquire($pdo);
        try {
            if (!self::hasColumn($pdo, 'blog_posts', 'edit_version')) {
                $pdo->exec('ALTER TABLE blog_posts ADD COLUMN edit_version INT UNSIGNED NOT NULL DEFAULT 1');
            }

            $pdo->exec(<<<'SQL'
                CREATE TABLE IF NOT EXISTS blog_autosaves (
                    user_id INT NOT NULL,
                    post_key INT NOT NULL,
                    post_id INT DEFAULT NULL,
                    base_version INT UNSIGNED NOT NULL,
                    save_version INT UNSIGNED NOT NULL,
                    payload_json JSON NOT NULL,
                    saved_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (user_id, post_key),
                    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                    FOREIGN KEY (post_id) REFERENCES blog_posts(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                SQL);

            if (!self::ready($pdo)) {
                throw new RuntimeException('No se pudo preparar el esquema de autoguardado del blog.');
            }
        } finally {
            SchemaMigrations::release($pdo, $lock);
        }
    }

    private static function ready(PDO $pdo): bool
    {
        return (bool) $pdo->query("SHOW TABLES LIKE 'blog_autosaves'")->fetchColumn()
            && self::hasColumn($pdo, 'blog_posts', 'edit_version');
    }

    private static function hasColumn(PDO $pdo, string $table, string $column): bool
    {
        if (!in_array($table, ['blog_posts'], true) || !in_array($column, ['edit_version'], true)) {
            return false;
        }
        return (bool) $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'")->fetch(PDO::FETCH_ASSOC);
    }
}
