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
use App\Core\CmsVersion;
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
    /** First-party Apps shipped in the CMS 3.0 distribution. */
    public const DEFAULT_BUNDLED_APPS = [
        'eolo-catalog', 'eolo-consent', 'eolo-crm', 'eolo-editorial-assistant', 'eolo-indexnow',
        'eolo-schedule', 'eolo-seo', 'eolo-sitemap', 'eolo-speed', 'eolo-whatsapp',
    ];
    /** Apps shipped in the reviewed CMS tree may use the local lifecycle route. */
    private const CURATED_DISK_APPS = [
        'eolo-catalog', 'eolo-consent', 'eolo-crm', 'eolo-editorial-assistant', 'eolo-indexnow', 'eolo-schedule',
        'eolo-seo', 'eolo-sitemap', 'eolo-speed', 'eolo-whatsapp', 'hello-world',
    ];

    private string $appsRoot;
    private AppModel $model;
    private AppPackageVerifier $packageVerifier;

    /** Registered autoload roots: namespace-prefix => src dir. */
    private static array $autoloadMap = [];
    private static bool $autoloaderRegistered = false;

    public function __construct(?AppModel $model = null, ?string $appsRoot = null, ?AppPackageVerifier $packageVerifier = null)
    {
        $this->appsRoot = rtrim($appsRoot ?? ((defined('APPROOT') ? APPROOT : dirname(__DIR__, 3)) . self::APPS_DIR), '/\\');
        $this->model    = $model ?? new AppModel();
        $this->packageVerifier = $packageVerifier ?? new AppPackageVerifier();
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
            'section_api'  => is_string($data['section_api'] ?? null) ? trim($data['section_api']) : '',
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
        return $this->versionSatisfies(CmsVersion::installed(), (string) $constraint);
    }

    /** Minimal semver check: supports "*", ">=x", ">x", "<=x", "<x", exact. */
    private function versionSatisfies(string $version, string $constraint): bool
    {
        $constraint = trim($constraint);
        if ($constraint === '' || $constraint === '*') {
            return true;
        }
        if (preg_match('/^(>=|<=|>|<)?\s*(.+)$/D', $constraint, $m) && CmsVersion::isValid($m[2])) {
            $op  = $m[1] ?: '>=';
            $comparison = CmsVersion::compare($version, $m[2]);
            return match ($op) {
                '>' => $comparison > 0,
                '<=' => $comparison <= 0,
                '<' => $comparison < 0,
                default => $comparison >= 0,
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
    public function boot(Router $router, HookManager $hooks, bool $deactivateOnFailure = true): void
    {
        \App\Core\SectionSchema::unregisterAppSections();
        $manifests = $this->discover();
        $activeSlugs = $this->model->activeSlugs();
        $packageInstalls = $this->model->packageInstallations();
        $revoked = [];
        if ($packageInstalls) {
            try {
                $catalog = $this->packageVerifier->readCatalog()['payload'];
                foreach ($catalog['releases'] as $release) {
                    if (($release['status'] ?? '') === 'revoked') $revoked[$release['slug'] . '@' . $release['version']] = true;
                }
            } catch (\Throwable $error) {
                // Existing verified installs remain available if the local revocation file is unavailable.
                app_log('[apps] signed revocation list unavailable: ' . $error->getMessage());
            }
        }
        sort($activeSlugs, SORT_STRING);
        $revocationChanged = false;
        foreach ($activeSlugs as $slug) {
            $installedPackage = $packageInstalls[$slug] ?? null;
            if ($installedPackage && isset($revoked[$slug . '@' . $installedPackage->version])) {
                $this->model->setStatus($slug, 'inactive');
                \App\Core\SectionSchema::unregisterAppSections($slug);
                app_log('[apps] revoked package deactivated and preserved: ' . $slug . '@' . $installedPackage->version);
                $revocationChanged = true;
                continue;
            }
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
                $app->register($this->makeContext($manifest, $router, $hooks));
            } catch (\Throwable $e) {
                \App\Core\SectionSchema::unregisterAppSections($slug);
                if (!$deactivateOnFailure) throw $e;
                app_log('[apps] "' . $slug . '" register() failed, auto-deactivating: ' . $e->getMessage());
                $this->model->setStatus($slug, 'inactive');
            }
        }
        if ($revocationChanged) (new \App\Core\CacheService())->clearAll();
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
        return $this->installFromSource($slug, $router, $hooks, false);
    }

    /** Catalog path for packages that passed signature and content validation. */
    public function installVerifiedPackage(string $slug, Router $router, HookManager $hooks): array
    {
        return $this->installFromSource($slug, $router, $hooks, true);
    }

    public function canInstallFromDisk(string $slug): bool
    {
        return in_array($slug, self::CURATED_DISK_APPS, true);
    }

    /** Install bundled first-party Apps once and leave each one inactive. */
    public function installBundledApps(Router $router, HookManager $hooks): array
    {
        $results = [];
        foreach (self::DEFAULT_BUNDLED_APPS as $slug) {
            if ($this->model->isInstalled($slug)) {
                $results[$slug] = ['ok' => true, 'state' => 'preserved'];
                continue;
            }
            [$ok, $message] = $this->install($slug, $router, $hooks);
            $results[$slug] = ['ok' => $ok, 'state' => $ok ? 'installed_inactive' : 'failed', 'message' => $message];
        }
        return $results;
    }

    private function installFromSource(string $slug, Router $router, HookManager $hooks, bool $verifiedPackage): array
    {
        $manifest = $this->discover()[$slug] ?? null;
        if ($manifest === null) {
            return [false, 'App no encontrada en disco.'];
        }
        if (!$verifiedPackage && !$this->canInstallFromDisk($slug)) {
            return [false, 'Las Apps externas deben instalarse desde el catálogo firmado.'];
        }
        if (!$this->meetsRequirements($manifest)) {
            return [false, 'Esta App requiere una versión distinta del CMS.'];
        }
        if ($this->model->isInstalled($slug)) {
            return [false, 'La App ya está instalada.'];
        }

        $recorded = false;
        try {
            $this->runMigrations($manifest);
            $this->model->install($slug, $manifest['name'], $manifest['version']);
            $recorded = true;
            $app = $this->instantiate($manifest);
            if ($app === null) throw new \RuntimeException('No se pudo cargar la clase de entrada de la App.');
            $app->onInstall($this->makeContext($manifest, $router, $hooks));
            return [true, 'App instalada correctamente.'];
        } catch (\Throwable $e) {
            if ($recorded) $this->model->uninstall($slug);
            app_log('[apps] install "' . $slug . '" failed: ' . $e->getMessage());
            return [false, 'Error al instalar: ' . $e->getMessage()];
        }
    }

    /** Update a trusted package while preserving install status and settings. */
    public function upgrade(string $slug, Router $router, HookManager $hooks, array $baselineMigrations = []): array
    {
        $manifest = $this->discover()[$slug] ?? null;
        $installed = $this->model->find($slug);
        if ($manifest === null || !$installed) return [false, 'La App instalada o su manifiesto no están disponibles.'];
        if (!$this->meetsRequirements($manifest)) return [false, 'Esta App requiere una versión distinta del CMS.'];
        if (version_compare($manifest['version'], (string) $installed->version, '<=')) return [false, 'La versión propuesta no es posterior a la instalada.'];
        try {
            $this->runMigrations($manifest, $baselineMigrations);
            $this->model->install($slug, $manifest['name'], $manifest['version']);
            \App\Core\SectionSchema::unregisterAppSections($slug);
            (new \App\Core\CacheService())->clearAll();
            return [true, 'App actualizada. Los ajustes y el estado de activación se conservaron.'];
        } catch (\Throwable $e) {
            app_log('[apps] upgrade "' . $slug . '" failed: ' . $e->getMessage());
            return [false, 'Error al actualizar: ' . $e->getMessage()];
        }
    }

    public function activate(string $slug, Router $router, HookManager $hooks): array
    {
        $manifest = $this->discover()[$slug] ?? null;
        if ($manifest === null || !$this->model->isInstalled($slug)) {
            return [false, 'App no instalada.'];
        }
        try {
            $package = $this->model->packageInfo($slug);
            if ($package) {
                $catalog = $this->packageVerifier->readCatalog()['payload'];
                foreach ($catalog['releases'] as $release) {
                    if (($release['slug'] ?? '') === $slug && ($release['version'] ?? '') === $package->version && ($release['status'] ?? '') === 'revoked') {
                        return [false, 'Esta versión fue revocada. El código y los datos se conservan, pero no se puede reactivar.'];
                    }
                }
            }
            $this->model->setStatus($slug, 'active');
            $app = $this->instantiate($manifest);
            if ($app !== null) {
                $app->onActivate($this->makeContext($manifest, $router, $hooks));
            }
            (new \App\Core\CacheService())->clearAll();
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
            \App\Core\SectionSchema::unregisterAppSections($slug);
            (new \App\Core\CacheService())->clearAll();
            return [true, 'App desactivada.'];
        } catch (\Throwable $e) {
            $this->model->setStatus($slug, 'inactive');
            \App\Core\SectionSchema::unregisterAppSections($slug);
            (new \App\Core\CacheService())->clearAll();
            app_log('[apps] deactivate "' . $slug . '" failed: ' . $e->getMessage());
            return [true, 'App desactivada (con avisos).'];
        }
    }

    public function uninstall(string $slug, Router $router, HookManager $hooks, bool $deleteData = false): array
    {
        if (!$this->model->isInstalled($slug)) {
            return [false, 'App no instalada.'];
        }
        $manifest = $this->discover()[$slug] ?? null;
        try {
            if ($deleteData && $manifest === null) throw new \RuntimeException('No se puede borrar datos sin el código revisado de la App.');
            if ($deleteData && $manifest !== null) {
                $app = $this->instantiate($manifest);
                if ($app === null) throw new \RuntimeException('No se pudo cargar la limpieza de datos de la App.');
                $app->onUninstall($this->makeContext($manifest, $router, $hooks));
            }
            if ($deleteData) {
                try {
                    $pdo = Database::getInstance()->getPdo();
                    $stmt = $pdo->prepare('DELETE FROM app_migrations WHERE app_slug=?');
                    $stmt->execute([$slug]);
                } catch (\PDOException $ignored) { /* Older releases may not track App migrations. */ }
            }
            $this->model->uninstall($slug, !$deleteData);
            \App\Core\SectionSchema::unregisterAppSections($slug);
            (new \App\Core\CacheService())->clearAll();
            return [true, $deleteData ? 'App desinstalada y datos propios eliminados.' : 'App retirada. La configuración y los datos propios se conservaron.'];
        } catch (\Throwable $e) {
            app_log('[apps] uninstall "' . $slug . '" failed: ' . $e->getMessage());
            return [false, 'Error al desinstalar: ' . $e->getMessage()];
        }
    }

    /** Run every migrations/*.php closure for an App against the shared PDO. */
    private function runMigrations(array $manifest, array $baselineMigrations = []): void
    {
        $dir = $manifest['path'] . '/migrations';
        if (!is_dir($dir)) {
            return;
        }
        $pdo = Database::getInstance()->getPdo();
        $pdo->exec('CREATE TABLE IF NOT EXISTS app_migrations ('
            . 'app_slug VARCHAR(100) NOT NULL, migration VARCHAR(190) NOT NULL, sha256 CHAR(64) NOT NULL, '
            . 'applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (app_slug, migration)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        foreach ($baselineMigrations as $name => $hash) {
            if (!is_string($name) || !is_string($hash) || !preg_match('/\A[a-f0-9]{64}\z/', $hash)) {
                throw new \RuntimeException('Referencia de migración anterior inválida.');
            }
            $insert = $pdo->prepare('INSERT IGNORE INTO app_migrations (app_slug,migration,sha256) VALUES (?,?,?)');
            $insert->execute([$manifest['slug'], $name, $hash]);
        }
        $files = glob($dir . '/*.php') ?: [];
        sort($files);
        foreach ($files as $file) {
            if (is_link($file) || !is_file($file) || !str_starts_with((string) realpath($file), (string) realpath($dir) . DIRECTORY_SEPARATOR)) {
                throw new \RuntimeException('Ruta de migración de App no permitida.');
            }
            $name = basename($file);
            $hash = hash_file('sha256', $file);
            $check = $pdo->prepare('SELECT sha256 FROM app_migrations WHERE app_slug=? AND migration=?');
            $check->execute([$manifest['slug'], $name]);
            $appliedHash = $check->fetchColumn();
            if (is_string($appliedHash)) {
                if (!hash_equals($appliedHash, $hash)) throw new \RuntimeException('Una migración aplicada fue alterada. Añade una migración nueva en lugar de modificarla.');
                continue;
            }
            $migration = require $file;
            if (is_callable($migration)) {
                $migration($pdo);
            } else {
                throw new \RuntimeException('La migración ' . $name . ' no devolvió una función.');
            }
            $insert = $pdo->prepare('INSERT INTO app_migrations (app_slug,migration,sha256) VALUES (?,?,?)');
            $insert->execute([$manifest['slug'], $name, $hash]);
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
                'installable_from_disk' => $this->canInstallFromDisk($slug),
            ];
        }
        usort($rows, static fn($a, $b) => strcasecmp($a['name'], $b['name']));
        return $rows;
    }
}
