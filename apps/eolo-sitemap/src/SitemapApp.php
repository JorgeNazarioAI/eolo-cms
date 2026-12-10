<?php
namespace App\Apps\EoloSitemap;

use App\Core\Apps\AbstractApp;
use App\Core\Apps\AppContext;
use App\Core\CacheService;

/**
 * Eolo Sitemap Manager.
 *
 * Takes ownership of /sitemap.xml: its PublicSitemapController regenerates the
 * core sitemap (pages, posts, taxonomies — honouring seo_meta) and merges the
 * App's manual URLs from app_sitemap_custom. The route is registered here, and
 * since Apps boot AFTER the native routes the Router uses this controller.
 *
 *   • Admin   — dashboard + custom-URL CRUD + cache + bulk import
 *   • Frontend— overrides /sitemap.xml
 *   • Hooks   — purges the sitemap cache on page.saved / post.saved
 *   • Tables  — app_sitemap_custom, created on install
 *
 * The core SitemapController is intentionally left in place: deactivating this
 * App restores the native /sitemap.xml so the site never 404s its sitemap.
 */
final class SitemapApp extends AbstractApp
{
    public const SLUG = 'eolo-sitemap';

    public function register(AppContext $ctx): void
    {
        $ctx->registerViews();

        // ── Admin: sidebar item + routes ─────────────────────────────────
        $ctx->sidebarItem([
            'key'     => 'app.eolo-sitemap',
            'label'   => 'Sitemap Manager',
            'icon'    => 'map',
            'url'     => $ctx->url('admin/apps/eolo-sitemap'),
            'tooltip' => 'Estadísticas, URLs personalizadas y caché del sitemap XML',
        ]);
        $base = 'App\Apps\EoloSitemap\Controllers\SitemapAdminController';
        $ctx->router->add('admin/apps/eolo-sitemap',             $base . '@index');
        $ctx->router->add('admin/apps/eolo-sitemap/custom',      $base . '@addCustom');
        $ctx->router->add('admin/apps/eolo-sitemap/custom/delete', $base . '@deleteCustom');
        $ctx->router->add('admin/apps/eolo-sitemap/import',      $base . '@import');
        $ctx->router->add('admin/apps/eolo-sitemap/clear-cache', $base . '@clearCache');
        $ctx->router->add('admin/apps/eolo-sitemap/robots',      $base . '@saveRobots');

        // ── Frontend: override the public sitemap ────────────────────────
        $ctx->router->add('sitemap.xml', 'App\Apps\EoloSitemap\Controllers\PublicSitemapController@index');

        // ── Hooks: auto-invalidate the sitemap cache on content changes ──
        $purge = function () {
            (new CacheService())->delete(CustomUrlModel::CACHE_KEY);
        };
        $ctx->hooks->addAction('page.saved', $purge);
        $ctx->hooks->addAction('post.saved', $purge);
    }
}
