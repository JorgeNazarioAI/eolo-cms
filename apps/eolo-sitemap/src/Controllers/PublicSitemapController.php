<?php
namespace App\Apps\EoloSitemap\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\CacheService;
use App\Apps\EoloSitemap\CustomUrlModel;

/**
 * Public /sitemap.xml — the App's replacement for the core SitemapController.
 *
 * Same content and filters as the core (home, pages, posts, blog taxonomies,
 * honouring seo_meta sitemap_exclude/robots_index/priority/changefreq) PLUS the
 * manual URLs from app_sitemap_custom. Shares the core cache key so robots.txt,
 * content edits and the App's purge button all stay in sync.
 */
class PublicSitemapController extends Controller
{
    public function index(): void
    {
        header('Content-Type: application/xml; charset=UTF-8');

        $cache = new CacheService();
        $xml = $cache->get(CustomUrlModel::CACHE_KEY);
        if ($xml === false) {
            $xml = $this->build();
            $cache->set(CustomUrlModel::CACHE_KEY, $xml);
        }

        echo $xml;
    }

    private function build(): string
    {
        $baseUrl = rtrim(URLROOT, '/');
        $urls = [];

        // Home — always present, top priority.
        $urls[] = ['loc' => $baseUrl . '/', 'changefreq' => 'daily', 'priority' => '1.0'];

        $db = Database::getInstance();

        // CMS pages (published, not trashed, not excluded/noindex).
        $db->query(
            "SELECT p.slug, p.updated_at, s.sitemap_priority, s.sitemap_changefreq
               FROM pages p
               LEFT JOIN seo_meta s ON s.entity_type = 'page' AND s.entity_id = p.id
              WHERE p.status = 'PUBLISHED'
                AND p.deleted_at IS NULL
                AND COALESCE(s.sitemap_exclude, 0) = 0
                AND COALESCE(s.robots_index, 1) = 1"
        );
        foreach ($db->resultSet() ?: [] as $r) {
            if ($r->slug === '' || $r->slug === 'inicio') continue;
            $urls[] = [
                'loc'        => $baseUrl . '/' . $r->slug,
                'lastmod'    => $this->date($r->updated_at),
                'changefreq' => $r->sitemap_changefreq ?: 'weekly',
                'priority'   => $r->sitemap_priority ? (string) $r->sitemap_priority : '0.8',
            ];
        }

        // Blog posts (published, not trashed, not excluded/noindex).
        $db->query(
            "SELECT p.slug, p.updated_at, p.published_at, s.sitemap_priority, s.sitemap_changefreq
               FROM blog_posts p
               LEFT JOIN seo_meta s ON s.entity_type = 'post' AND s.entity_id = p.id
              WHERE p.status = 'published'
                AND p.deleted_at IS NULL
                AND COALESCE(s.sitemap_exclude, 0) = 0
                AND COALESCE(s.robots_index, 1) = 1"
        );
        foreach ($db->resultSet() ?: [] as $r) {
            $urls[] = [
                'loc'        => $baseUrl . '/blog/' . $r->slug,
                'lastmod'    => $this->date($r->updated_at ?: $r->published_at),
                'changefreq' => $r->sitemap_changefreq ?: 'monthly',
                'priority'   => $r->sitemap_priority ? (string) $r->sitemap_priority : '0.6',
            ];
        }

        // Blog taxonomy listings.
        $db->query("SELECT slug FROM blog_categories WHERE deleted_at IS NULL");
        foreach ($db->resultSet() ?: [] as $r) {
            $urls[] = ['loc' => $baseUrl . '/blog/categoria/' . $r->slug, 'changefreq' => 'weekly', 'priority' => '0.4'];
        }
        $db->query("SELECT slug FROM blog_tags WHERE deleted_at IS NULL");
        foreach ($db->resultSet() ?: [] as $r) {
            $urls[] = ['loc' => $baseUrl . '/blog/etiqueta/' . $r->slug, 'changefreq' => 'weekly', 'priority' => '0.3'];
        }

        // App's manual URLs.
        $db->query("SELECT loc, changefreq, priority, lastmod FROM app_sitemap_custom");
        foreach ($db->resultSet() ?: [] as $r) {
            $urls[] = [
                'loc'        => $r->loc,
                'lastmod'    => $r->lastmod ? $this->date($r->lastmod) : '',
                'changefreq' => $r->changefreq ?: 'monthly',
                'priority'   => $r->priority ? (string) $r->priority : '0.5',
            ];
        }

        return $this->render($urls);
    }

    /** @param array<int,array<string,string>> $urls */
    private function render(array $urls): string
    {
        $out  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $out .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $u) {
            $out .= "  <url>\n";
            $out .= '    <loc>' . htmlspecialchars($u['loc'], ENT_XML1) . "</loc>\n";
            if (!empty($u['lastmod']))    $out .= '    <lastmod>' . $u['lastmod'] . "</lastmod>\n";
            if (!empty($u['changefreq'])) $out .= '    <changefreq>' . $u['changefreq'] . "</changefreq>\n";
            if (!empty($u['priority']))   $out .= '    <priority>' . $u['priority'] . "</priority>\n";
            $out .= "  </url>\n";
        }
        $out .= '</urlset>';
        return $out;
    }

    /** Normalize a DB datetime to W3C date (YYYY-MM-DD) for <lastmod>. */
    private function date(?string $dt): string
    {
        if (empty($dt)) return '';
        $ts = strtotime($dt);
        return $ts ? date('Y-m-d', $ts) : '';
    }
}
