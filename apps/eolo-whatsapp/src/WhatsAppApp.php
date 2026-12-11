<?php
namespace App\Apps\EoloWhatsApp;

use App\Core\Apps\AbstractApp;
use App\Core\Apps\AppContext;

/**
 * Eolo WhatsApp Button.
 *
 * Replaces the core's floating WhatsApp button with a richer, self-contained
 * App: greeting bubble + pre-chat card, business-hours schedule, per-page and
 * per-device visibility rules, visual customisation and click analytics.
 *
 *   • Admin   — settings + analytics at /admin/apps/eolo-whatsapp
 *   • Frontend— injects the button via the body.end hook
 *   • Hooks   — body.end (render), with server-side visibility/schedule gating
 *   • Tables  — app_whatsapp_clicks, created on install
 *
 * On install it migrates the existing settings['whatsapp'] config so admins keep
 * their number/message/etc. The core button rendering is removed, so there is
 * never a duplicate while this App is active.
 */
final class WhatsAppApp extends AbstractApp
{
    public const SLUG = 'eolo-whatsapp';

    public function register(AppContext $ctx): void
    {
        $ctx->registerViews();

        // ── Admin: sidebar item (Apps section) + routes ──────────────────
        $ctx->sidebarItem([
            'key'     => 'app.eolo-whatsapp',
            'label'   => 'Botón WhatsApp',
            'icon'    => 'message-circle',
            'url'     => $ctx->url('admin/apps/eolo-whatsapp'),
            'tooltip' => 'Botón flotante de WhatsApp: saludo, horario, visibilidad y analítica',
        ]);
        $admin = 'App\Apps\EoloWhatsApp\Controllers\WhatsAppAdminController';
        $ctx->router->add('admin/apps/eolo-whatsapp',      $admin . '@index');
        $ctx->router->add('admin/apps/eolo-whatsapp/save', $admin . '@save');

        // Public click-tracking endpoint. NOTE: not under apps/ — that path
        // collides with the physical /apps directory and Apache 403s it.
        $ctx->router->add('eolo-whatsapp/track', 'App\Apps\EoloWhatsApp\Controllers\TrackController@hit');

        // ── Frontend: inject the button before </body> ───────────────────
        $ctx->hooks->addFilter('body.end', function (string $html) use ($ctx): string {
            return $html . $this->renderButton($ctx);
        });
    }

    /** Build the button markup for the current request, or '' when it must not show. */
    private function renderButton(AppContext $ctx): string
    {
        $cfg = WhatsAppSettings::sanitize($ctx->settings());

        if (!$cfg['enabled'] || $cfg['number'] === '') {
            return '';
        }

        // ── Visibility rules (path) ──
        $current = trim((string) ($_GET['url'] ?? ''), '/');
        if ($cfg['show_mode'] === 'include' && !$this->pathMatches($current, $cfg['paths'])) {
            return '';
        }
        if ($cfg['show_mode'] === 'exclude' && $this->pathMatches($current, $cfg['paths'])) {
            return '';
        }
        // Device toggles: if both off, nothing to show.
        if (empty($cfg['show_desktop']) && empty($cfg['show_mobile'])) {
            return '';
        }

        // Schedule (online/offline) is evaluated client-side in the renderer:
        // pages are cached on disk, so a server-side time check would freeze the
        // online state in the cached HTML. hours/timezone are static config and
        // cache fine; the browser decides "now" against them on each load.
        return WhatsAppRenderer::render($cfg, $ctx->url('eolo-whatsapp/track'));
    }

    /** Path matches if equal to, or nested under, any configured path. */
    private function pathMatches(string $current, array $paths): bool
    {
        foreach ($paths as $p) {
            $p = trim((string) $p, '/');
            if ($current === $p || ($p !== '' && str_starts_with($current, $p . '/'))) {
                return true;
            }
        }
        return false;
    }

    public function onInstall(AppContext $ctx): void
    {
        // Migrate the core's settings['whatsapp'] into this App's own settings,
        // then layer on defaults for the new fields. Only seeds once.
        if ($ctx->settings() !== null) {
            return;
        }
        $legacy = null;
        try {
            $legacy = (new \App\Models\SettingsModel())->get('whatsapp');
        } catch (\Throwable $e) {
            // no legacy config — fall through to defaults
        }
        $merged = WhatsAppSettings::sanitize($legacy);
        $ctx->saveSettings($merged);
    }
}
