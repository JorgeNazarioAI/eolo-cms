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

use App\Core\Database;
use App\Core\Router;
use App\Models\AppModel;

/**
 * AppManager — discovery, autoloading, boot and lifecycle for curated Apps.
 *
 * Apps live in /apps/<slug>/ with an app.json manifest. This class:
 *   • discover()  — scans disk, parses + validates every manifest.
 *   • boot()      — autoloads and register()s each installed & active App on
 *                   every request. Defensive: a failing App auto-deactivates
 *                   and is logged; it never tumbles the panel.
 *   • install/activate/deactivate/uninstall — admin-driven lifecycle, each
 *                   wrapped with audit-friendly return values.
 *
 * Migrations convention (apps/<slug>/migrations/*.php): each file MUST
 * `return function (PDO $pdo) { ... };` — an idempotent closure run on install.
 */
final class AppManager
{
    public const APPS_DIR = '/apps';

    private string $appsRoot;
    private AppModel $model;

    /** Registered autoload roots: namespace-prefix => src dir. */
    private static array $autoloadMap = [];
    private static bool $autoloaderRegistered = false;

    public function __construct(?AppModel $model = null)
    {
        $this->appsRoot = (defined('APPROOT') ? APPROOT : dirname(__DIR__, 3)) . self::APPS_DIR;
        $this->model    = $model ?? new AppModel();
    }

    // ── Discovery ────────────────────────────────────────────────────────

    /**
     * Scan /apps and return valid manifests keyed by slug. Invalid manifests
     * are logged and skipped so one broken folder can't break discovery.
     *
     * @return array<string, array<string,mixed>>
     */
    public function discover(): array
    {
        $out = [];
        if (!is_dir($this->appsRoot)) {
            return $out;
        }
        foreach (glob($this->appsRoot . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $manifestPath = $dir . '/app.json';
            if (!is_file($manifestPath)) {
                continue;
            }
            $manifest = $this->parseManifest($manifestPath, basename($dir));
            if ($manifest !== null) {
                $out[$manifest['slug']] = $manifest;
            }
        }
        return $out;
    }

    /** Parse + validate a single manifest. Returns null (and logs) on error. */
    private function parseManifest(string $path, string $folder): ?array
    {
        $raw = @file_get_contents($path);
        $data = $raw !== false ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            app_log('[apps] invalid app.json in ' . $folder);
            return null;
        }

        $slug = (string) ($data['slug'] ?? '');
        if (!preg_match('/^[a-z0-9-]+$/', $slug)) {
            app_log('[apps] bad slug in ' . $folder . ' (got "' . $slug . '")');
            return null;
        }
        if ($slug !== $folder) {
            app_log('[apps] slug "' . $slug . '" does not match folder "' . $folder . '" — skipping');
            return null;
        }
        $entry = (string) ($data['entry'] ?? '');
        if (!preg_match('/^App\\\\Apps\\\\[A-Za-z0-9_\\\\]+$/', $entry)) {
            app_log('[apps] bad entry class for "' . $slug . '"');
            return null;
        }

        return [
            'slug'         => $slug,
            'name'         => (string) ($data['name'] ?? $slug),
            'version'      => (string) ($data['version'] ?? '0.0.0'),
            'description'  => (string) ($data['description'] ?? ''),
            'author'       => (string) ($data['author'] ?? ''),
            'icon'         => (string) ($data['icon'] ?? 'puzzle'),
            'entry'        => $entry,
            'requires'     => is_array($data['requires'] ?? null) ? $data['requires'] : [],
            'capabilities' => is_array($data['capabilities'] ?? null) ? $data['capabilities'] : [],
            // Optional: declared setting keys (filters what saveSettings stores).
            'settings'     => is_array($data['settings'] ?? null) ? $data['settings'] : null,
            // Optional: tables the App owns, dropped on uninstall.
            'tables'       => is_array($data['tables'] ?? null)
                ? array_values(array_filter($data['tables'], 'is_string'))
                : [],
            'path'         => $this->appsRoot . '/' . $slug,
        ];
    }

    /** Whether the manifest's requires.cms constraint is met. */
    public function meetsRequirements(array $manifest): bool
    {
        $constraint = $manifest['requires']['cms'] ?? null;
        if (!$constraint) {
            return true;
        }
        $cms = defined('CMS_VERSION') && CMS_VERSION ? CMS_VERSION : '0.0.0';
        return $this->versionSatisfies($cms, (string) $constraint);
    }

    /** Minimal semver check: supports "*", ">=x", ">x", "<=x", "<x", exact. */
    private function versionSatisfies(string $version, string $constraint): bool
    {
        $constraint = trim($constraint);
        if ($constraint === '' || $constraint === '*') {
            return true;
        }
        if (preg_match('/^(>=|<=|>|<)?\s*([0-9][0-9.]*)$/', $constraint, $m)) {
            $op  = $m[1] ?: '>=';
            $ver = $m[2];
            return match ($op) {
                '>='    => version_compare($version, $ver, '>='),
                '>'     => version_compare($version, $ver, '>'),
                '<='    => version_compare($version, $ver, '<='),
                '<'     => version_compare($version, $ver, '<'),
                default => version_compare($version, $ver, '>='),
            };
        }
        return true; // unparseable constraint → don't block
    }

    // ── Autoloading ──────────────────────────────────────────────────────

    /**
     * Map an App's PSR-4 prefix (App\Apps\<Studly>\) to its src/ dir, and
     * register the shared autoloader once. Idempotent.
     */
    private function registerAutoload(array $manifest): void
    {
        // Namespace prefix is everything up to the last separator of `entry`.
        $entry  = $manifest['entry'];
        $prefix = substr($entry, 0, strrpos($entry, '\\') + 1); // App\Apps\HelloWorld\
        self::$autoloadMap[$prefix] = $manifest['path'] . '/src';

        if (self::$autoloaderRegistered) {
            return;
        }
        self::$autoloaderRegistered = true;
        spl_autoload_register(static function (string $class): void {
            foreach (self::$autoloadMap as $prefix => $dir) {
                if (str_starts_with($class, $prefix)) {
                    $rel  = str_replace('\\', '/', substr($class, strlen($prefix)));
                    $file = $dir . '/' . $rel . '.php';
                    if (is_file($file)) {
                        require_once $file;
                    }
                    return;
                }
            }
        });
    }

    /**
     * Public accessor for an App's context — used by the admin UI to render an
     * App's own settings view. Returns null if the App isn't on disk.
     */
    public function context(string $slug, Router $router, HookManager $hooks): ?AppContext
    {
        $manifest = $this->discover()[$slug] ?? null;
        if ($manifest === null) {
            return null;
        }
        $this->registerAutoload($manifest);
        return $this->makeContext($manifest, $router, $hooks);
    }

    /** Build the AppContext handed to a given App's lifecycle methods. */
    private function makeContext(array $manifest, Router $router, HookManager $hooks): AppContext
    {
        return new AppContext(
            $manifest['slug'],
            $manifest,
            $manifest['path'],
            $router,
            $hooks,
            $this->model,
        );
    }

    /** Instantiate an App's entry class, or null if it can't be loaded. */
    private function instantiate(array $manifest): ?AppInterface
    {
        $this->registerAutoload($manifest);
        $class = $manifest['entry'];
        if (!class_exists($class)) {
            app_log('[apps] entry class not found for "' . $manifest['slug'] . '": ' . $class);
            return null;
        }
        $instance = new $class();
        if (!$instance instanceof AppInterface) {
            app_log('[apps] "' . $manifest['slug'] . '" entry does not implement AppInterface');
            return null;
        }
        return $instance;
    }

    // ── Boot (every request) ─────────────────────────────────────────────

    /**
     * Register every active App against the router + hook bus. Called once in
     * index.php before dispatch. An App that throws during register() is
     * auto-deactivated and logged so the panel stays usable.
     */
    public function boot(Router $router, HookManager $hooks): void
    {
        $manifests = $this->discover();
        foreach ($this->model->activeSlugs() as $slug) {
            $manifest = $manifests[$slug] ?? null;
            if ($manifest === null) {
                // Active in DB but files are gone — skip quietly.
                continue;
            }
            try {
                $app = $this->instantiate($manifest);
                if ($app === null) {
                    continue;
                }
                $routerBefore = $router->snapshot();
                $hooksBefore  = $hooks->snapshot();
                $app->register($this->makeContext($manifest, $router, $hooks));
                $this->enforceCapabilities($manifest, $router, $hooks, $routerBefore, $hooksBefore);
            } catch (\Throwable $e) {
                app_log('[apps] "' . $slug . '" register() failed, auto-deactivating: ' . $e->getMessage());
                $this->model->setStatus($slug, 'inactive');
            }
        }
    }

    // ── Lifecycle (admin actions) ────────────────────────────────────────

    /**
     * Install an App: validate, record in DB, run migrations, call onInstall.
     * Returns [ok, message].
     *
     * @return array{0:bool,1:string}
     */
    public function install(string $slug, Router $router, HookManager $hooks): array
    {
        $manifest = $this->discover()[$slug] ?? null;
        if ($manifest === null) {
            return [false, 'App no encontrada en disco.'];
        }
        if (!$this->meetsRequirements($manifest)) {
            return [false, 'Esta App requiere una versión distinta del CMS.'];
        }
        if ($this->model->isInstalled($slug)) {
            return [false, 'La App ya está instalada.'];
        }

        try {
            if (in_array('tables', $manifest['capabilities'], true)) {
                $this->runMigrations($manifest);
            } elseif (is_dir($manifest['path'] . '/migrations')) {
                app_log('[apps] "' . $slug . '" trae migraciones pero no declara la capacidad "tables"; se omiten.');
            }
            $this->model->install($slug, $manifest['name'], $manifest['version']);
            $app = $this->instantiate($manifest);
            if ($app !== null) {
                $app->onInstall($this->makeContext($manifest, $router, $hooks));
            }
            return [true, 'App instalada correctamente.'];
        } catch (\Throwable $e) {
            app_log('[apps] install "' . $slug . '" failed: ' . $e->getMessage());
            return [false, 'Error al instalar: ' . $e->getMessage()];
        }
    }

    public function activate(string $slug, Router $router, HookManager $hooks): array
    {
        $manifest = $this->discover()[$slug] ?? null;
        if ($manifest === null || !$this->model->isInstalled($slug)) {
            return [false, 'App no instalada.'];
        }
        try {
            $this->model->setStatus($slug, 'active');
            $app = $this->instantiate($manifest);
            if ($app !== null) {
                $app->onActivate($this->makeContext($manifest, $router, $hooks));
            }
            return [true, 'App activada.'];
        } catch (\Throwable $e) {
            $this->model->setStatus($slug, 'inactive');
            app_log('[apps] activate "' . $slug . '" failed: ' . $e->getMessage());
            return [false, 'Error al activar: ' . $e->getMessage()];
        }
    }

    public function deactivate(string $slug, Router $router, HookManager $hooks): array
    {
        $manifest = $this->discover()[$slug] ?? null;
        if (!$this->model->isInstalled($slug)) {
            return [false, 'App no instalada.'];
        }
        try {
            if ($manifest !== null) {
                $app = $this->instantiate($manifest);
                if ($app !== null) {
                    $app->onDeactivate($this->makeContext($manifest, $router, $hooks));
                }
            }
            $this->model->setStatus($slug, 'inactive');
            return [true, 'App desactivada.'];
        } catch (\Throwable $e) {
            $this->model->setStatus($slug, 'inactive');
            app_log('[apps] deactivate "' . $slug . '" failed: ' . $e->getMessage());
            return [true, 'App desactivada (con avisos).'];
        }
    }

    public function uninstall(string $slug, Router $router, HookManager $hooks): array
    {
        if (!$this->model->isInstalled($slug)) {
            return [false, 'App no instalada.'];
        }
        $manifest = $this->discover()[$slug] ?? null;
        try {
            if ($manifest !== null) {
                $app = $this->instantiate($manifest);
                if ($app !== null) {
                    $app->onUninstall($this->makeContext($manifest, $router, $hooks));
                }
            }
            $this->model->uninstall($slug);
            $this->dropDeclaredTables($manifest);
            try {
                (new \App\Core\CacheService())->clearAll();
            } catch (\Throwable $e) {
                app_log('[apps] cache clear failed after uninstall: ' . $e->getMessage());
            }
            return [true, 'App desinstalada.'];
        } catch (\Throwable $e) {
            app_log('[apps] uninstall "' . $slug . '" failed: ' . $e->getMessage());
            return [false, 'Error al desinstalar: ' . $e->getMessage()];
        }
    }

    /** Run every migrations/*.php closure for an App against the shared PDO. */
    private function runMigrations(array $manifest): void
    {
        $dir = $manifest['path'] . '/migrations';
        if (!is_dir($dir)) {
            return;
        }
        $pdo = Database::getInstance()->getPdo();
        $files = glob($dir . '/*.php') ?: [];
        sort($files);
        foreach ($files as $file) {
            $migration = require $file;
            if (is_callable($migration)) {
                $migration($pdo);
            } else {
                app_log('[apps] migration did not return a closure: ' . basename($file));
            }
        }
    }

    /**
     * An App may only touch the extension points it declares in app.json:
     * admin routes need "admin", any other route needs "frontend", hook
     * listeners need "hooks" (the admin sidebar is covered by "admin") and
     * migrations need "tables". Violations are rolled back and the App is
     * auto-deactivated by boot().
     */
    private function enforceCapabilities(array $manifest, Router $router, HookManager $hooks, array $routerBefore, array $hooksBefore): void
    {
        $caps = $manifest['capabilities'];
        $violations = [];

        $routerAfter = $router->snapshot();
        $newRoutes = array_slice($routerAfter['rawRoutes'], count($routerBefore['rawRoutes']));
        foreach ($newRoutes as $route) {
            $first = strtolower(explode('/', trim((string) $route, '/'))[0] ?? '');
            $needed = $first === 'admin' ? 'admin' : 'frontend';
            if (!in_array($needed, $caps, true)) {
                $violations[] = 'ruta "' . $route . '" sin capacidad "' . $needed . '"';
            }
        }

        $hooksAfter = $hooks->snapshot();
        foreach ($hooksAfter as $hook => $listeners) {
            if (($hooksBefore[$hook] ?? null) === $listeners) continue;
            if (in_array('hooks', $caps, true)) continue;
            if ($hook === 'admin.sidebar.sections' && in_array('admin', $caps, true)) continue;
            $violations[] = 'hook "' . $hook . '" sin capacidad "hooks"';
        }

        if ($violations) {
            $router->restore($routerBefore);
            $hooks->restore($hooksBefore);
            throw new \RuntimeException('Capacidades no declaradas: ' . implode('; ', $violations));
        }
    }

    /** Drop the tables an App declares in app.json (uninstall cleanup). */
    private function dropDeclaredTables(?array $manifest): void
    {
        if ($manifest === null || empty($manifest['tables'])) {
            return;
        }
        $pdo = Database::getInstance()->getPdo();
        foreach ($manifest['tables'] as $table) {
            if (!is_string($table) || !preg_match('/^[a-z][a-z0-9_]{0,63}$/', $table)) continue;
            try {
                $pdo->exec('DROP TABLE IF EXISTS `' . $table . '`');
            } catch (\Throwable $e) {
                app_log('[apps] no se pudo borrar la tabla ' . $table . ': ' . $e->getMessage());
            }
        }
    }

    // ── Listing helper for the admin UI (Phase 3) ────────────────────────

    /**
     * Merge on-disk manifests with DB install/activation state for the UI.
     *
     * @return array<int, array<string,mixed>>
     */
    public function catalog(): array
    {
        $manifests = $this->discover();
        $status    = $this->model->statusMap();
        $rows = [];
        foreach ($manifests as $slug => $m) {
            $rows[] = $m + [
                'installed' => isset($status[$slug]),
                'active'    => ($status[$slug] ?? '') === 'active',
                'compatible'=> $this->meetsRequirements($m),
            ];
        }
        usort($rows, static fn($a, $b) => strcasecmp($a['name'], $b['name']));
        return $rows;
    }
}
