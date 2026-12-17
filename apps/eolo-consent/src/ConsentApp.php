<?php
namespace App\Apps\EoloConsent;

use App\Core\Apps\AbstractApp;
use App\Core\Apps\AppContext;
use App\Models\SettingsModel;

/**
 * Eolo Consent (Cookies/RGPD).
 *
 * A GDPR / cookie-law consent manager: a glassmorphic banner with granular
 * per-category opt-in (necessary / analytics / marketing) and conditional
 * injection of the admin-supplied tracking snippets — scripts are only ever
 * run for a category the visitor explicitly accepted.
 *
 *   • Admin   — settings at /admin/apps/eolo-consent
 *   • Frontend— injects the banner via the body.end hook (same channel the
 *               WhatsApp App uses, so it lands only on public pages)
 *   • Hooks   — body.end (render banner + consented scripts)
 *
 * No tables: all configuration lives in the App's settings JSON, and consent
 * is stored client-side in localStorage.
 */
final class ConsentApp extends AbstractApp
{
    public const SLUG = 'eolo-consent';

    public function register(AppContext $ctx): void
    {
        $ctx->registerViews();

        // ── Admin: sidebar item (Apps section) + routes ──────────────────
        $ctx->sidebarItem([
            'key'     => 'app.eolo-consent',
            'label'   => 'Cookies / RGPD',
            'icon'    => 'cookie',
            'url'     => $ctx->url('admin/apps/eolo-consent'),
            'tooltip' => 'Banner de consentimiento de cookies e inyección condicional de scripts',
        ]);
        $admin = 'App\Apps\EoloConsent\Controllers\ConsentAdminController';
        $ctx->router->add('admin/apps/eolo-consent',      $admin . '@index');
        $ctx->router->add('admin/apps/eolo-consent/save', $admin . '@save');
        $ctx->router->add('admin/apps/eolo-consent/measurement', $admin . '@measurement');
        $ctx->router->add('admin/apps/eolo-consent/measurement/save', $admin . '@saveMeasurement');
        $ctx->sidebarItem([
            'key' => 'app.eolo-measurement', 'label' => 'Medición', 'icon' => 'chart-no-axes-combined',
            'url' => $ctx->url('admin/apps/eolo-consent/measurement'),
            'tooltip' => 'Configuración de GA4, Meta Pixel y consentimiento',
        ]);

        // ── Frontend: inject the banner before </body> ───────────────────
        $ctx->hooks->addFilter('body.end', function (string $html) use ($ctx): string {
            $route = trim((string) ($_GET['url'] ?? ''), '/');
            if (str_starts_with($route, 'admin/')) return $html;
            $cfg = ConsentSettings::sanitize($ctx->settings());
            if (!$cfg['enabled']) {
                return $html;
            }

            // Compose built-in tracking at the same gate as pasted snippets.
            // The public layout therefore has no alternate tracking path and
            // first-load HTML contains no analytics/marketing beacon.
            try {
                $seo = (new SettingsModel())->get('seo');
                $ids = ConsentSettings::effectiveMeasurement($cfg, $seo);
                $ga = $ids['ga4_id'];
                $pixel = $ids['pixel_id'];
                if ($ga !== '' && !str_contains($cfg['analytics_scripts'], $ga)) {
                    $cfg['analytics_scripts'] .= '<script async src="https://www.googletagmanager.com/gtag/js?id=' . rawurlencode($ga) . '"></script>'
                        . '<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag("consent","default",{analytics_storage:"denied",ad_storage:"denied",ad_user_data:"denied",ad_personalization:"denied"});gtag("consent","update",{analytics_storage:"granted"});gtag("js",new Date());gtag("config",' . json_encode($ga) . ');</script>';
                }
                if ($pixel !== '' && !str_contains($cfg['marketing_scripts'], $pixel)) {
                    $cfg['marketing_scripts'] .= '<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version="2.0";n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,"script","https://connect.facebook.net/en_US/fbevents.js");fbq("consent","grant");fbq("init",' . json_encode($pixel) . ');fbq("track","PageView");</script>';
                }
            } catch (\Throwable $e) {
                app_log('[consent] built-in tracking lookup failed: ' . $e->getMessage());
            }
            return $html . ConsentRenderer::render($cfg);
        });
    }

    public function onInstall(AppContext $ctx): void
    {
        // Seed defaults once so the banner works the moment the App activates.
        if ($ctx->settings() !== null) {
            return;
        }
        $ctx->saveSettings(ConsentSettings::defaults());
    }
}
