<?php
namespace App\Apps\EoloSpeed;

use App\Core\Apps\AbstractApp;
use App\Core\Apps\AppContext;
use App\Core\CacheService;

/**
 * Full-page cache for anonymous visitors.
 *
 * Hooks into two core-side extension points added in index.php:
 *   - `request.cache_lookup` (filter): fires right before routing dispatch.
 *     Returning a non-null value short-circuits the entire request — no
 *     controller, no Twig, no DB — and that value is echoed as-is.
 *   - `response.rendered` (filter): fires right after dispatch, with the
 *     complete captured output. Returning a value replaces what's sent to
 *     the client, and is also what gets cached.
 *
 * Shares the core page cache rules: never cache session-bound HTML, and
 * replace the original CSP nonce with the current request's nonce on a hit.
 */
final class EoloSpeedApp extends AbstractApp
{
    private const DEFAULT_EXCLUDE = [
        'admin', 'eolo-setup', 'api/', 'form/', 'contact/', 'csp-report',
        'sitemap.xml', 'robots.txt', 'health', 'maintenance-access', 'maintenance-mode',
    ];

    public function register(AppContext $ctx): void
    {
        $ctx->registerViews();

        $ctx->sidebarItem([
            'key'     => 'app.eolo-speed',
            'label'   => 'Eolo Speed',
            'icon'    => 'zap',
            'url'     => $ctx->url('admin/apps/settings/eolo-speed'),
            'tooltip' => 'Caché de página completa y velocidad de carga',
        ]);

        $ctx->router->add(
            'admin/apps/eolo-speed/purge',
            'App\Apps\EoloSpeed\Controllers\PurgeController@purge'
        );

        $ctx->hooks->addFilter('request.cache_lookup', function ($default, string $url, string $method) use ($ctx) {
            return $this->lookup($ctx, $default, $url, $method);
        });

        $ctx->hooks->addFilter('response.rendered', function ($output, string $url, string $method) use ($ctx) {
            return $this->store($ctx, $output, $url, $method);
        });

        // Invalidation: the file store has no per-key index (see PageCache),
        // so any content change just clears everything. Cheap and correct;
        // a cache that's briefly cold after an edit is fine, a stale cache
        // serving old content is not.
        $purgeOnChange = function () use ($ctx): void {
            $this->cache($ctx)->purgeAll();
        };
        $ctx->hooks->addAction('page.saved', $purgeOnChange);
        $ctx->hooks->addAction('post.saved', $purgeOnChange);
        $ctx->hooks->addAction('media.uploaded', $purgeOnChange);
        $ctx->hooks->addAction('measurement.updated', fn () => $this->cache($ctx)->purgeAll());
    }

    public function onInstall(AppContext $ctx): void
    {
        if ($ctx->settings() === null) {
            $ctx->saveSettings([
                'enabled'          => true,
                'minify_html'      => false,
                'ttl_seconds'      => 86400,
                'exclude_prefixes' => implode(',', self::DEFAULT_EXCLUDE),
            ]);
        }
    }

    private function lookup(AppContext $ctx, $default, string $url, string $method)
    {
        if (!$this->eligible($ctx, $url, $method)) {
            return $default;
        }
        $hit = $this->cache($ctx)->get($url);
        if ($hit === false) {
            return $default;
        }
        header('X-Eolo-Speed: HIT');
        return $hit;
    }

    private function store(AppContext $ctx, string $output, string $url, string $method): string
    {
        if (!$this->eligible($ctx, $url, $method)) {
            return $output;
        }
        if (function_exists('http_response_code') && http_response_code() >= 400) {
            return $output;
        }

        $settings = $this->settings($ctx);
        $stored = $settings->minify_html ? HtmlMinifier::minify($output) : $output;
        header('X-Eolo-Speed: MISS');
        $this->cache($ctx)->set($url, $stored);
        return $stored;
    }

    /** Shared eligibility checks for both the lookup and store paths. */
    private function eligible(AppContext $ctx, string $url, string $method): bool
    {
        // Also called after dispatch, so a session started by a form or
        // captcha disqualifies the rendered HTML from shared storage.
        if (!CacheService::canSharePage($method)) {
            return false;
        }
        $settings = $this->settings($ctx);
        if (!$settings->enabled) {
            return false;
        }
        $path = ltrim($url, '/');
        foreach ($settings->_excludeList as $prefix) {
            if ($prefix !== '' && str_starts_with($path, $prefix)) {
                return false;
            }
        }
        return true;
    }

    private function cache(AppContext $ctx): PageCache
    {
        return new PageCache((int) $this->settings($ctx)->ttl_seconds);
    }

    /** Normalized settings object with sane defaults and a parsed exclude list. */
    private function settings(AppContext $ctx): object
    {
        $raw = $ctx->settings();
        $s = (object) [
            'enabled'          => true,
            'minify_html'      => false,
            'ttl_seconds'      => 86400,
            'exclude_prefixes' => implode(',', self::DEFAULT_EXCLUDE),
        ];
        if (is_object($raw) || is_array($raw)) {
            foreach ((array) $raw as $k => $v) {
                if (property_exists($s, $k)) {
                    $s->$k = $v;
                }
            }
        }
        // Settings saved via the generic HTML form arrive as strings ("1"/"0"/"on").
        $s->enabled     = filter_var($s->enabled, FILTER_VALIDATE_BOOLEAN);
        $s->minify_html = filter_var($s->minify_html, FILTER_VALIDATE_BOOLEAN);
        $s->ttl_seconds = max(60, (int) $s->ttl_seconds);
        $s->_excludeList = array_filter(array_map('trim', explode(',', (string) $s->exclude_prefixes)));
        return $s;
    }
}
