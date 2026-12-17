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
namespace App\Controllers\Admin;

use App\Core\Apps\AppManager;
use App\Core\Apps\AppPackageInstaller;
use App\Core\Apps\AppPackageVerifier;
use App\Core\Apps\AppOperationLock;
use App\Core\Apps\HookManager;
use App\Core\Router;
use App\Models\AppModel;

/**
 * Admin UI for the Apps (plugins) system. SUPER_ADMIN only — Apps run curated
 * PHP, so the whole controller is gated.
 *
 * Lifecycle actions are POST + CSRF (enforced by BaseAdminController) and go
 * through AppManager, which isolates each App and returns [ok, message]. We
 * surface that as a query-string flash (same pattern as TemplatesController).
 */
class AppsController extends BaseAdminController
{
    private AppManager $manager;
    private AppModel $apps;

    /**
     * Apps that ship their own full admin panel (registered in the App's boot()).
     * Their settings view extends base.twig, so rendering it inside the generic
     * settings chrome would duplicate the layout — instead we redirect to the
     * dedicated route. NB: those routes only exist while the App is active.
     */
    private const DEDICATED_PANELS = ['eolo-sitemap', 'eolo-whatsapp', 'eolo-consent', 'eolo-crm', 'eolo-seo'];

    public function __construct()
    {
        parent::__construct();
        $this->manager = new AppManager();
        $this->apps    = new AppModel();
    }

    /** Card grid of every App on disk + its install/active state. */
    public function index()
    {
        $this->requireRole('SUPER_ADMIN');

        $this->twig('admin/apps/index', $this->adminLayoutData([
            'active_key' => 'apps',
            'title'      => 'Apps',
            'apps'       => $this->manager->catalog(),
            'section_dependencies' => $this->apps->sectionDependencies(),
            'section_diagnostics' => \App\Core\SectionSchema::appSectionDiagnostics(),
            'flash'      => $this->flash(),
        ]));
    }

    public function catalog(): void
    {
        $this->requireRole('SUPER_ADMIN');
        $verifier = new AppPackageVerifier(null, null, $this->installedAppVersions());
        $catalog = []; $histories = []; $error = null;
        try {
            $payload = $verifier->readCatalog()['payload'];
            foreach ($payload['releases'] as $release) {
                if (!is_array($release)) continue;
                $row = $this->apps->find((string) ($release['slug'] ?? ''));
                if (isset($release['slug']) && !isset($histories[$release['slug']])) $histories[$release['slug']] = (new AppPackageInstaller($verifier, $this->manager, $this->apps))->history((string) $release['slug']);
                $release['installed_version'] = $row->version ?? null;
                $release['installed_status'] = $row->status ?? null;
                $release['compatible'] = true;
                $release['verified'] = false;
                $release['has_migrations'] = false;
                try {
                    $verified = $verifier->verifyPackage((string) $release['slug'], (string) $release['version']);
                    $release['verified'] = true;
                    $release['has_migrations'] = count(array_filter(array_keys($verified['manifest']['files']), static fn($path) => str_starts_with($path, 'migrations/') && str_ends_with($path, '.php'))) > 0;
                }
                catch (\Throwable $exception) { $release['compatible'] = false; $release['compatibility_message'] = $exception->getMessage(); }
                $catalog[] = $release;
            }
        } catch (\Throwable $exception) {
            $error = $exception->getMessage();
        }
        $this->twig('admin/apps/catalog', $this->adminLayoutData([
            'active_key' => 'apps', 'title' => 'Catálogo de Apps', 'releases' => $catalog,
            'catalog_error' => $error, 'flash' => $this->flash(),
            'histories' => $histories,
        ]));
    }

    public function installPackage($slug, $version): void
    {
        $this->requirePost();
        $this->requireRole('SUPER_ADMIN');
        $verifier = new AppPackageVerifier(null, null, $this->installedAppVersions());
        $installer = new AppPackageInstaller($verifier, $this->manager, $this->apps);
        $result = $installer->installOrUpdate((string) $slug, (string) $version, new Router(), HookManager::instance(), isset($_POST['confirm_database_backup']));
        if ($result['ok']) {
            $this->auditModel->log($this->currentUser->id, 'app_package_install_or_update', 'apps', null, ['slug' => (string) $slug, 'version' => (string) $version]);
        }
        $this->redirectFlash($result['ok'] ? 'success' : 'error', $result['message'], 'admin/apps/catalog');
    }

    public function rollbackPackage($slug, $historyId): void
    {
        $this->requirePost();
        $this->requireRole('SUPER_ADMIN');
        $installer = new AppPackageInstaller(new AppPackageVerifier(), $this->manager, $this->apps);
        $result = $installer->rollback((string) $slug, (string) $historyId, isset($_POST['confirm_database_restore']));
        if ($result['ok']) {
            $this->auditModel->log($this->currentUser->id, 'app_package_rollback', 'apps', null, ['slug' => (string) $slug]);
        }
        $this->redirectFlash($result['ok'] ? 'success' : 'error', $result['message'], 'admin/apps/catalog');
    }

    public function install($slug)
    {
        $this->lifecycle('install', (string) $slug);
    }

    public function activate($slug)
    {
        $this->lifecycle('activate', (string) $slug);
    }

    public function deactivate($slug)
    {
        $this->lifecycle('deactivate', (string) $slug);
    }

    public function uninstall($slug)
    {
        $this->lifecycle('uninstall', (string) $slug);
    }

    /** Shared driver for the four state transitions. */
    private function lifecycle(string $action, string $slug): void
    {
        $this->requirePost();
        $this->requireRole('SUPER_ADMIN');

        $lock = null;
        try {
            $lock = AppOperationLock::acquire($slug);
            $router = new Router();
            $hooks  = HookManager::instance();
            [$ok, $msg] = match ($action) {
                'install'    => $this->manager->install($slug, $router, $hooks),
                'activate'   => $this->manager->activate($slug, $router, $hooks),
                'deactivate' => $this->manager->deactivate($slug, $router, $hooks),
                'uninstall'  => $this->manager->uninstall($slug, $router, $hooks, isset($_POST['delete_app_data'])),
                default      => [false, 'Acción desconocida.'],
            };
        } catch (\Throwable $error) {
            [$ok, $msg] = [false, $error->getMessage()];
        } finally {
            if ($lock !== null) AppOperationLock::release($lock);
        }

        if ($ok) {
            $this->auditModel->log(
                $this->currentUser->id,
                'app_' . $action,
                'apps',
                null,
                ['slug' => $slug]
            );
        }

        $this->redirectFlash($ok ? 'success' : 'error', $msg);
    }

    /**
     * Render an App's own settings view (apps/<slug>/views/settings.twig) inside
     * the admin chrome. Apps that ship no settings view get a friendly notice.
     */
    public function settings($slug)
    {
        $this->requireRole('SUPER_ADMIN');
        $slug = (string) $slug;

        $row = $this->apps->find($slug);
        if (!$row) {
            $this->redirectFlash('error', 'App no instalada.');
            return;
        }

        // Apps with a dedicated admin panel own their settings UI. Redirect there
        // when active (the route is only registered for active Apps); when inactive
        // fall through to the generic render so we never link to a 404.
        if (in_array($slug, self::DEDICATED_PANELS, true) && $row->status === 'active') {
            header('Location: ' . URLROOT . '/admin/apps/' . $slug);
            exit;
        }

        $ctx  = $this->manager->context($slug, new Router(), HookManager::instance());
        $html = '';
        if ($ctx !== null && is_file($ctx->path . '/views/settings.twig')) {
            try {
                $html = $ctx->view('settings', [
                    'settings'    => $this->apps->getSettings($slug),
                    'save_url'    => URLROOT . '/admin/apps/settings/' . $slug . '/save',
                    'app'         => $row,
                ]);
            } catch (\Throwable $e) {
                app_log('[apps] settings view "' . $slug . '" failed: ' . $e->getMessage());
                $html = '';
            }
        }

        $this->twig('admin/apps/settings', $this->adminLayoutData([
            'active_key'    => 'apps',
            'title'         => 'Ajustes — ' . $row->name,
            'app'           => $row,
            'settings_html' => $html,
            'flash'         => $this->flash(),
        ]));
    }

    /** Persist an App's settings: stores all POST fields (minus CSRF) as JSON. */
    public function saveSettings($slug)
    {
        $this->requirePost();
        $this->requireRole('SUPER_ADMIN');
        $slug = (string) $slug;

        if (!$this->apps->isInstalled($slug)) {
            $this->redirectFlash('error', 'App no instalada.');
            return;
        }

        $data = $_POST;
        unset($data['csrf_token']);
        $this->apps->setSettings($slug, $data);

        $this->auditModel->log($this->currentUser->id, 'app_settings', 'apps', null, ['slug' => $slug]);

        header('Location: ' . URLROOT . '/admin/apps/settings/' . $slug . '?flash_kind=success&flash_msg=' . rawurlencode('Ajustes guardados.'));
        exit;
    }

    // ── Flash helpers (query-string, mirrors TemplatesController) ─────────

    private function redirectFlash(string $kind, string $msg, string $route = 'admin/apps'): void
    {
        header('Location: ' . URLROOT . '/' . ltrim($route, '/') . '?' . http_build_query([
            'flash_kind' => $kind,
            'flash_msg'  => $msg,
        ]));
        exit;
    }

    private function flash(): ?array
    {
        $kind = $_GET['flash_kind'] ?? null;
        if (!$kind) return null;
        return [
            'kind' => in_array($kind, ['success', 'error', 'warning'], true) ? $kind : 'info',
            'msg'  => (string) ($_GET['flash_msg'] ?? ''),
        ];
    }

    /** @return array<string,string> */
    private function installedAppVersions(): array
    {
        $versions = [];
        foreach ($this->apps->all() as $app) $versions[(string) $app->slug] = (string) $app->version;
        return $versions;
    }
}
