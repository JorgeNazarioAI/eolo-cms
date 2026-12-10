<?php
namespace App\Apps\EoloWhatsApp;

use App\Core\Database;

/**
 * Click analytics for the WhatsApp button (app_whatsapp_clicks). Counts only —
 * no personal data — so the dashboard can show engagement without privacy risk.
 */
final class ClickModel
{
    public static function record(string $path): void
    {
        $path = substr(trim($path) ?: '/', 0, 255);
        $db = Database::getInstance();
        $db->query("INSERT INTO app_whatsapp_clicks (path) VALUES (:p)");
        $db->bind(':p', $path);
        $db->execute();
    }

    public static function total(): int
    {
        $db = Database::getInstance();
        $db->query("SELECT COUNT(*) AS n FROM app_whatsapp_clicks");
        return (int) ($db->single()->n ?? 0);
    }

    /** Clicks within the last $days days (inclusive of today). */
    public static function lastDays(int $days): int
    {
        $days = max(1, $days);
        $db = Database::getInstance();
        $db->query("SELECT COUNT(*) AS n FROM app_whatsapp_clicks
                     WHERE created_at >= (NOW() - INTERVAL :d DAY)");
        $db->bind(':d', $days);
        return (int) ($db->single()->n ?? 0);
    }

    /**
     * Top clicked paths for the dashboard table.
     * @return array<int,object>
     */
    public static function topPaths(int $limit = 5): array
    {
        $limit = max(1, min(50, $limit));
        $db = Database::getInstance();
        $db->query("SELECT path, COUNT(*) AS n FROM app_whatsapp_clicks
                    GROUP BY path ORDER BY n DESC LIMIT {$limit}");
        return $db->resultSet() ?: [];
    }
}
