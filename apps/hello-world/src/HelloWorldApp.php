<?php
namespace App\Apps\HelloWorld;

use App\Core\Apps\AbstractApp;
use App\Core\Apps\AppContext;

/**
 * Hello World — reference App. Wires up all four extension points so it can
 * double as a copy-paste template for real Apps.
 *
 *   • Admin   — a sidebar item + page at /admin/apps/hello-world
 *   • Frontend— a public page at /hola
 *   • Hooks   — a footer badge on every public page (toggleable in settings)
 *   • Tables  — app_hello_world_log, created on install, written on each visit
 */
final class HelloWorldApp extends AbstractApp
{
    public const SLUG = 'hello-world';

    public function register(AppContext $ctx): void
    {
        // Make this App's views/ renderable as @app_hello_world/* and let its
        // controllers {% extends %} the core layouts.
        $ctx->registerViews();

        // ── Admin: sidebar item + route ──────────────────────────────────
        $ctx->sidebarItem([
            'key'     => 'app.hello-world',
            'label'   => 'Hello World',
            'icon'    => 'hand',
            'url'     => $ctx->url('admin/apps/hello-world'),
            'tooltip' => 'Página de ejemplo de la App Hello World',
        ]);
        $ctx->router->add('admin/apps/hello-world', 'App\Apps\HelloWorld\Controllers\HelloAdminController@index');

        // ── Frontend: public page ────────────────────────────────────────
        $ctx->router->add('hola', 'App\Apps\HelloWorld\Controllers\HelloFrontController@index');

        // ── Hook: footer badge on every public page (default on) ──────────
        $settings = $ctx->settings();
        $showBadge = !($settings && isset($settings->show_badge) && !$settings->show_badge);
        if ($showBadge) {
            $greeting = $settings->greeting ?? '¡Hola desde la App Hello World!';
            $ctx->hooks->addFilter('footer.html', function (string $html) use ($greeting, $ctx) {
                return $html . '<div style="position:fixed; bottom:12px; left:12px; z-index:50;'
                    . ' background:#1c2234; color:#fff; padding:8px 14px; border-radius:999px;'
                    . ' font:600 12px system-ui,sans-serif; box-shadow:0 4px 12px rgba(0,0,0,.25);">'
                    . '👋 ' . htmlspecialchars((string) $greeting, ENT_QUOTES)
                    . ' <a href="' . htmlspecialchars($ctx->url('hola'), ENT_QUOTES)
                    . '" style="color:#f0a868; text-decoration:underline;">/hola</a></div>';
            });
        }

        // ── Actions: Reaccionar a eventos de dominio core ─────────────────
        $ctx->hooks->addAction('user.login', function ($user) {
            HelloLog::record('Login de usuario: ' . ($user->email ?? 'desconocido'));
        });

        $ctx->hooks->addAction('page.saved', function ($id, $action) {
            HelloLog::record('Página guardada (' . $action . ') ID: ' . $id);
        });
    }

    public function onInstall(AppContext $ctx): void
    {
        // Seed sensible defaults the first time the App is installed.
        if ($ctx->settings() === null) {
            $ctx->saveSettings([
                'show_badge' => true,
                'greeting'   => '¡Hola desde la App Hello World!',
            ]);
        }
    }
}
