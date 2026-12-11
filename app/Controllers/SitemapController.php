<?php
/**
 * Eolo Web CMS — Sistema de Gestión de Contenidos Propietario
 *
 * @package    EoloWeb
 * @author     Eolo Hosting <soporte@eolohosting.com>
 * @copyright  Copyright (c) 2026 Eolo Hosting (https://eolohosting.com)
 * @license    Licencia Comercial Eolo Hosting. Todos los derechos reservados.
 *
 * Queda prohibida la reproducción, copia, distribución, modificación, reventa
 * o explotación no autorizada de este código fuente o sus partes, por cualquier
 * medio, sin el consentimiento expreso y por escrito de Eolo Hosting.
 */
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\CacheService;

/**
 * Public XML sitemap at /sitemap.xml.
 *
 * Aggregates published, indexable content: home, CMS pages, blog posts,
 * blog categories and tags. Rows flagged in seo_meta (sitemap_exclude=1 or
 * robots_index=0) are dropped so noindex content never advertises itself.
 *
 * Cached on disk via CacheService (24h TTL) and transparently rebuilt — the
 * cache is wiped by CacheService::clearAll() whenever content changes, so it
 * never serves stale URLs after an edit.
 */
class SitemapController extends Controller
{
    private const CACHE_KEY = 'sitemap_xml_v1';

    public function index(): void
    {
        header('Content-Type: application/xml; charset=UTF-8');

        $cache = new CacheService();
        $xml = $cache->get(self::CACHE_KEY);
        if ($xml === false) {
            $xml = $this->build();
            $cache->set(self::CACHE_KEY, $xml);
        }

        echo $xml;
    }

    private function build(): string
    {
        $base = rtrim(URLROOT, '/');
        $urls = [];

        // Home — always present, top priority.
        $urls[] = ['loc' => $base . '/', 'changefreq' => 'daily', 'priority' => '1.0'];

        $db = Database::getInstance();

        // CMS pages (published, not trashed, not excluded/noindex).
        $db->query(
            "SELECT p.slug, p.updated_at,
                    s.sitemap_priority, s.sitemap_changefreq
               FROM pages p
               LEFT JOIN seo_meta s ON s.entity_type = 'page' AND s.entity_id = p.id
              WHERE p.status = 'PUBLISHED'
                AND p.deleted_at IS NULL
                AND COALESCE(s.sitemap_exclude, 0) = 0
                AND COALESCE(s.robots_index, 1) = 1"
        );
        foreach ($db->resultSet() ?: [] as $r) {
            if ($r->slug === '' || $r->slug === 'inicio') continue; // home already added
            $urls[] = [
                'loc'        => $base . '/' . $r->slug,
                'lastmod'    => $this->date($r->updated_at),
                'changefreq' => $r->sitemap_changefreq ?: 'weekly',
                'priority'   => $r->sitemap_priority ? (string) $r->sitemap_priority : '0.8',
            ];
        }

        // Blog posts (published, not trashed, not excluded/noindex).
        $db->query(
            "SELECT p.slug, p.updated_at, p.published_at,
                    s.sitemap_priority, s.sitemap_changefreq
               FROM blog_posts p
               LEFT JOIN seo_meta s ON s.entity_type = 'post' AND s.entity_id = p.id
              WHERE p.status = 'published'
                AND p.deleted_at IS NULL
                AND COALESCE(s.sitemap_exclude, 0) = 0
                AND COALESCE(s.robots_index, 1) = 1"
        );
        foreach ($db->resultSet() ?: [] as $r) {
            $urls[] = [
                'loc'        => $base . '/blog/' . $r->slug,
                'lastmod'    => $this->date($r->updated_at ?: $r->published_at),
                'changefreq' => $r->sitemap_changefreq ?: 'monthly',
                'priority'   => $r->sitemap_priority ? (string) $r->sitemap_priority : '0.6',
            ];
        }

        // Blog taxonomy listings.
        $db->query("SELECT slug FROM blog_categories WHERE deleted_at IS NULL");
        foreach ($db->resultSet() ?: [] as $r) {
            $urls[] = ['loc' => $base . '/blog/categoria/' . $r->slug, 'changefreq' => 'weekly', 'priority' => '0.4'];
        }
        $db->query("SELECT slug FROM blog_tags WHERE deleted_at IS NULL");
        foreach ($db->resultSet() ?: [] as $r) {
            $urls[] = ['loc' => $base . '/blog/etiqueta/' . $r->slug, 'changefreq' => 'weekly', 'priority' => '0.3'];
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
