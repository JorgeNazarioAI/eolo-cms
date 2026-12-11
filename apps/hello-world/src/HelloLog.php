<?php
namespace App\Apps\HelloWorld;

use App\Core\Database;

/**
 * Tiny data layer for the App's own table, app_hello_world_log. Shows how an
 * App reuses the core Database singleton for its private tables.
 */
final class HelloLog
{
    public const TABLE = 'app_hello_world_log';

    /** Record one visit. Never throws into the request path. */
    public static function record(string $path): void
    {
        try {
            $db = Database::getInstance();
            $db->query('INSERT INTO ' . self::TABLE . ' (path, created_at) VALUES (:path, NOW())');
            $db->bind(':path', $path !== '' ? $path : '/');
            $db->execute();
        } catch (\Throwable $e) {
            app_log('[hello-world] log failed: ' . $e->getMessage());
        }
    }

    /** Total recorded visits. */
    public static function count(): int
    {
        try {
            $db = Database::getInstance();
            $db->query('SELECT COUNT(*) AS n FROM ' . self::TABLE);
            $row = $db->single();
            return $row ? (int) $row->n : 0;
        } catch (\Throwable $e) {
            return 0;
        }
    }
}
