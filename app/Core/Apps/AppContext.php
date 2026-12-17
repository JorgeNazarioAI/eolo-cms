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
namespace App\Core\Apps;

use App\Core\Router;
use App\Core\TwigService;

/**
 * The single, controlled surface an App uses to talk to the core.
 *
 * An instance is built by the AppManager per App and handed to every lifecycle
 * method. It exposes the router, the hook bus, per-App settings, and helpers
 * for sidebar items, views and assets — and nothing else. Apps never reach
 * into core internals directly.
 */
final class AppContext
{
    /**
     * @param array<string,mixed> $manifest Parsed app.json
     */
    public function __construct(
        public readonly string $slug,
        public readonly array $manifest,
        public readonly string $path,        // absolute path to apps/<slug>
        public readonly Router $router,
        public readonly HookManager $hooks,
        private readonly \App\Models\AppModel $apps,
    ) {}

    public function registerRichContentSection(string $name, string $label, string $description): string
    {
        if (!in_array('builder.sections', $this->manifest['capabilities'] ?? [], true)
            || !$this->apps->isActive($this->slug)) {
            throw new \LogicException('La aplicación no está autorizada para registrar secciones.');
        }
        return \App\Core\SectionSchema::registerAppRichContent($this->slug, $name, $label, $description);
    }

    /** Register a structured, versioned section without granting access to core internals. */
    public function registerSection(array $descriptor): string
    {
        if (!in_array('builder.sections', $this->manifest['capabilities'] ?? [], true)
            || !$this->apps->isActive($this->slug)) {
            throw new \LogicException('La aplicación no está autorizada para registrar secciones.');
        }
        $apiVersion = (string) ($this->manifest['section_api'] ?? '');
        $this->registerViews();
        $name = preg_match('/\A[a-z][a-z0-9_]{0,39}\z/', (string) ($descriptor['name'] ?? ''))
            ? (string) $descriptor['name'] : 'invalid';
        try {
            return \App\Core\SectionSchema::registerAppSection($this->slug, $this->path, $descriptor, $apiVersion);
        } catch (\InvalidArgumentException $error) {
            \App\Core\SectionSchema::recordAppSectionDiagnostic($this->slug, $name, $error->getMessage());
            app_log('[apps] section registration rejected for ' . $this->slug . '/' . $name . ': ' . $error->getMessage());
            return '';
        }
    }

    // ── Settings (persisted in apps.settings JSON for this slug) ─────────

    /** Read this App's stored settings as an object (or a default). */
    public function settings(mixed $default = null): mixed
    {
        $s = $this->apps->getSettings($this->slug);
        return $s ?? $default;
    }

    /** Persist this App's settings (any JSON-serialisable value). */
    public function saveSettings(mixed $value): bool
    {
        return $this->apps->setSettings($this->slug, $value);
    }

    // ── Sidebar ─────────────────────────────────────────────────────────

    /**
     * Add an item to the admin sidebar. By default it lands in the "Apps"
     * section; pass $sectionKey to target another existing section. The item
     * array uses the same shape the core sidebar expects:
     *   ['key' => 'myapp', 'label' => 'My App', 'icon' => 'puzzle',
     *    'url' => $ctx->url('admin/apps/myapp'), 'tooltip' => '…']
     *
     * @param array<string,mixed> $item
     */
    public function sidebarItem(array $item, string $sectionKey = 'apps'): void
    {
        $this->hooks->addFilter('admin.sidebar.sections', function (array $sections) use ($item, $sectionKey) {
            foreach ($sections as &$sec) {
                if (($sec['key'] ?? '') === $sectionKey) {
                    $sec['items'][] = $item;
                    return $sections;
                }
            }
            unset($sec);
            return $sections;
        });
    }

    // ── Views ───────────────────────────────────────────────────────────

    /** The Twig namespace for this App's views, e.g. "app_hello_world". */
    public function viewNamespace(): string
    {
        return 'app_' . str_replace('-', '_', $this->slug);
    }

    /**
     * Register this App's views/ directory under its @app_<slug> namespace so
     * templates can be rendered with the core twig() helper (and still
     * {% extends %} core layouts). Idempotent; safe to call from register().
     */
    public function registerViews(): void
    {
        $loader = TwigService::env()->getLoader();
        if (!$loader instanceof \Twig\Loader\FilesystemLoader) {
            return;
        }
        $ns       = $this->viewNamespace();
        $viewsDir = $this->path . '/views';
        if (!in_array($ns, $loader->getNamespaces(), true) && is_dir($viewsDir)) {
            $loader->addPath($viewsDir, $ns);
        }
    }

    /**
     * Render a Twig template from this App's views/ directory under the
     * namespace @app_<slug>. Example: $ctx->view('dashboard', ['x' => 1])
     * renders apps/<slug>/views/dashboard.twig.
     *
     * @param array<string,mixed> $data
     */
    public function view(string $template, array $data = []): string
    {
        $this->registerViews();
        if (!str_ends_with($template, '.twig')) {
            $template .= '.twig';
        }
        return TwigService::env()->render('@' . $this->viewNamespace() . '/' . $template, $data);
    }

    // ── URLs ────────────────────────────────────────────────────────────

    /** Build an absolute URL under URLROOT (mirrors the Twig url() helper). */
    public function url(string $path = ''): string
    {
        $base = defined('URLROOT') ? URLROOT : '';
        return $path === '' ? $base : $base . '/' . ltrim($path, '/');
    }

    /** Public URL for a file in this App's assets/ directory. */
    public function asset(string $relPath): string
    {
        return $this->url('apps/' . $this->slug . '/assets/' . ltrim($relPath, '/'));
    }
}
