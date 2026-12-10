<?php
namespace App\Apps\EoloSitemap;

use App\Core\Database;

/**
 * Data access for the App: custom sitemap URLs (app_sitemap_custom) plus the
 * content counts the dashboard reports. Kept self-contained so the App owns its
 * storage without reaching into core models.
 */
final class CustomUrlModel
{
    /** Shared cache key with the core SitemapController — same file, so the
     *  core's clearAll() and this App's purge both invalidate the live XML. */
    public const CACHE_KEY = 'sitemap_xml_v1';

    private const FREQS = ['always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never'];

    /** @return array<int,object> */
    public function all(): array
    {
        $db = Database::getInstance();
        $db->query("SELECT id, loc, changefreq, priority, lastmod, created_at
                      FROM app_sitemap_custom ORDER BY created_at DESC");
        return $db->resultSet() ?: [];
    }

    public function count(): int
    {
        $db = Database::getInstance();
        $db->query("SELECT COUNT(*) AS n FROM app_sitemap_custom");
        $row = $db->single();
        return (int) ($row->n ?? 0);
    }

    /**
     * Insert one URL. Returns true if stored, false if invalid or a duplicate.
     * changefreq is whitelisted; priority is clamped to 0.0–1.0.
     */
    public function add(string $loc, string $changefreq = 'monthly', float $priority = 0.5): bool
    {
        $loc = trim($loc);
        if (!filter_var($loc, FILTER_VALIDATE_URL)) {
            return false;
        }
        if (!in_array($changefreq, self::FREQS, true)) {
            $changefreq = 'monthly';
        }
        $priority = max(0.0, min(1.0, $priority));

        $db = Database::getInstance();
        $db->query("INSERT IGNORE INTO app_sitemap_custom (loc, changefreq, priority)
                    VALUES (:loc, :freq, :prio)");
        $db->bind(':loc', $loc);
        $db->bind(':freq', $changefreq);
        $db->bind(':prio', $priority);
        $db->execute();
        return $db->rowCount() > 0;
    }

    /**
     * Bulk import: one URL per line, or CSV "url,changefreq,priority".
     * Returns counts: added, skipped (dup/invalid).
     *
     * @return array{added:int,skipped:int}
     */
    public function import(string $raw): array
    {
        $added = 0; $skipped = 0;
        $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') continue;
            $parts = array_map('trim', explode(',', $line));
            $loc  = $parts[0] ?? '';
            $freq = $parts[1] ?? 'monthly';
            $prio = isset($parts[2]) ? (float) $parts[2] : 0.5;
            if ($this->add($loc, $freq, $prio)) {
                $added++;
            } else {
                $skipped++;
            }
        }
        return ['added' => $added, 'skipped' => $skipped];
    }

    public function delete(int $id): bool
    {
        $db = Database::getInstance();
        $db->query("DELETE FROM app_sitemap_custom WHERE id = :id");
        $db->bind(':id', $id);
        $db->execute();
        return $db->rowCount() > 0;
    }

    /**
     * Counts powering the dashboard. Mirrors the filters the public sitemap
     * applies (published, not trashed, not excluded/noindex) so the numbers
     * match what actually ships in the XML.
     *
     * @return array{pages:int,posts:int,taxonomies:int,custom:int}
     */
    public function stats(): array
    {
        $db = Database::getInstance();

        $db->query("SELECT COUNT(*) AS n FROM pages p
                     LEFT JOIN seo_meta s ON s.entity_type='page' AND s.entity_id=p.id
                    WHERE p.status='PUBLISHED' AND p.deleted_at IS NULL
                      AND COALESCE(s.sitemap_exclude,0)=0 AND COALESCE(s.robots_index,1)=1");
        $pages = (int) ($db->single()->n ?? 0);

        $db->query("SELECT COUNT(*) AS n FROM blog_posts p
                     LEFT JOIN seo_meta s ON s.entity_type='post' AND s.entity_id=p.id
                    WHERE p.status='published' AND p.deleted_at IS NULL
                      AND COALESCE(s.sitemap_exclude,0)=0 AND COALESCE(s.robots_index,1)=1");
        $posts = (int) ($db->single()->n ?? 0);

        $db->query("SELECT
                      (SELECT COUNT(*) FROM blog_categories WHERE deleted_at IS NULL) +
                      (SELECT COUNT(*) FROM blog_tags WHERE deleted_at IS NULL) AS n");
        $taxonomies = (int) ($db->single()->n ?? 0);

        return [
            'pages'      => $pages,
            'posts'      => $posts,
            'taxonomies' => $taxonomies,
            'custom'     => $this->count(),
        ];
    }
}
