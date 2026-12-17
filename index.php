<?php
/**
 * Eolo Web CMS — Sistema de Gestión de Contenidos Propietario
 *
 * @package    EoloWeb
 * @author     Eolo Hosting <soporte@eolohosting.com>
 * @credits    Desarrollado por eolohosting.com y jorgenazario.ai
 * @copyright  Copyright (c) 2026 Eolo Hosting (https://eolohosting.com)
 * @license    Licencia Comercial Eolo Hosting. Todos los derechos reservados.
 *
 * Queda prohibida la reproducción, copia, distribución, modificación, reventa
 * o explotación no autorizada de este código fuente o sus partes, por cualquier
 * medio, sin el consentimiento expreso y por escrito de Eolo Hosting.
 */
/**
 * Eolo CMS - Production Entry Point
 */

// 1. Detect Core Path
$corePath = '';
if (file_exists(__DIR__ . '/app')) {
    $corePath = __DIR__; // Everything is in the same folder (All-in-one Structure)
} elseif (file_exists(dirname(__DIR__) . '/app')) {
    $corePath = dirname(__DIR__); // Standard cPanel Structure: core outside public_html
} else {
    die('ERROR: CMS `app` folder not found. Please review installation structure.');
}

// 1b. Public root = the directory the entry script lives in (the web docroot).
//     - All-in-one layout: PUBLICROOT === APPROOT (same folder).
//     - cPanel split layout: APPROOT is the core (one level up, outside the
//       docroot) and PUBLICROOT is public_html. The updater routes public
//       assets (css/js/imag/index.php/.htaccess) here and core (app/vendor)
//       to APPROOT, so a split install updates the *real* docroot.
if (!defined('PUBLICROOT')) {
    define('PUBLICROOT', __DIR__);
}

// 2. Composer autoloader (PSR-4: App\ => app/).
//    If vendor/ is missing we fall back to a hand-rolled loader so the
//    installer/migration scripts can still bootstrap before `composer install`.
$composerAutoload = $corePath . '/vendor/autoload.php';
if (file_exists($composerAutoload)) {
    require_once $composerAutoload;
} else {
    spl_autoload_register(function ($className) use ($corePath) {
        $className = str_replace('\\', DIRECTORY_SEPARATOR, $className);
        $file = $corePath . '/' . str_replace('App', 'app', $className) . '.php';
        if (file_exists($file)) {
            require_once $file;
        }
    });
}

// 2b. Global Helpers (e, csrf_field, csrf_check, app_log, …)
require_once $corePath . '/app/Core/helpers.php';

// 3. Load Config - Redirect to installer if not configured
$configPath = $corePath . '/config/config.php';
$installLock = $corePath . '/eolo-setup/install.lock';
$installEntry = $corePath . '/eolo-setup/index.php';

if (file_exists($configPath)) {
    require_once $configPath;
    
    // Check if we need to redirect to installer (e.g. if config has local defaults)
    $cfgContent = file_get_contents($configPath);
    $hasLocalDefaults = strpos($cfgContent, '127.0.0.1') !== false
                     || strpos($cfgContent, '8889') !== false
                     || strpos($cfgContent, 'localhost:8888') !== false;

    if ($hasLocalDefaults && !file_exists($installLock) && file_exists($installEntry)) {
        header('Location: eolo-setup/');
        exit;
    }

    // Enable debugging only if configured
    if (defined('APP_DEBUG') && APP_DEBUG) {
        ini_set('display_errors', 1);
        error_reporting(E_ALL);
    } else {
        ini_set('display_errors', 0);
        error_reporting(0);
    }
} else {
    // No config file -> run installer
    if (file_exists($installEntry)) {
        header('Location: eolo-setup/');
        exit;
    }
    die('ERROR: CMS not configured. Please upload files correctly and run /eolo-setup.');
}

// 4. Session — lazy start (see App\Core\Session). A fresh anonymous visitor
//    reading a plain page gets no Set-Cookie / no-store headers, so the
//    response stays cacheable. Anything that actually needs $_SESSION
//    (CSRF token issuance/verification, comment captcha, admin auth,
//    maintenance-mode auth) starts it on demand. A visitor who already
//    carries a session cookie resumes it immediately so flash messages and
//    language preference stay consistent.
\App\Core\Session::configure();
if (\App\Core\Session::hasExistingCookie()) {
    \App\Core\Session::ensureStarted();
}
\App\Core\Security::sendHeaders();

// 5. Initialize Localization
//    Logged-in users carry their preferred language in the session. Visitors
//    (no session) inherit the global site language configured in the panel
//    (config_language.default_lang). resolveDefault() is DB-safe and falls
//    back to 'es' on clean installs / mid-migration.
$userLang = $_SESSION['user_lang'] ?? \App\Core\LanguageService::resolveDefault();
\App\Core\LanguageService::init($userLang);

function __($key) {
    return \App\Core\LanguageService::translate($key);
}

// 6. Initialize Router
$router = new \App\Core\Router();
// config/config.php already defines APPROOT when present; guard against the
// "constant already defined" warning and keep the installer path (no config
// yet) working by defining it here as a fallback.
if (!defined('APPROOT')) {
    define('APPROOT', $corePath);
}

$router->registerCoreRoutes();

// ── Apps (plugins) ────────────────────────────────────────────────────────
// Boot every installed & active App: registers its routes against $router and
// its listeners against the shared hook bus, BEFORE dispatch so App routes are
// reachable. Wrapped so a catastrophic Apps failure can never take the site
// down — each App is already isolated inside AppManager::boot().
try {
    $hooks = \App\Core\Apps\HookManager::instance();
    (new \App\Core\Apps\AppManager())->boot($router, $hooks);
} catch (\Throwable $e) {
    app_log('[apps] boot failed: ' . $e->getMessage());
}

// Dispatch
$url = $_GET['url'] ?? '';

// Maintenance Mode Check
$isAdmin = strpos($url, 'admin') === 0;
$isMaintenanceAccess = $url === 'maintenance-access';

if (!$isAdmin && !$isMaintenanceAccess) {
    try {
        $maintenance = (new \App\Models\SettingsModel())->get('maintenance');
        if ($maintenance && $maintenance->enabled) {
            $stamp = \App\Services\MaintenanceAccess::stamp($maintenance);
            $granted = $_SESSION['maintenance_authorized'] ?? null;
            $hasSpecialAccess = $stamp !== null && is_string($granted) && hash_equals($stamp, $granted);
            if (!$hasSpecialAccess && empty($_SESSION['user_id'])) {
                $url = 'maintenance-mode';
                $router->add('maintenance-mode', 'HomeController@maintenance');
            }
        }
    } catch (\Exception $e) {
        // Fallback if settings table doesn't exist yet
    }
}

$router->add('maintenance-access', 'HomeController@maintenanceAccess');

// ── Redirect Middleware (check before dispatching to page controller) ──────────
if (!$isAdmin) {
    try {
        $reqPath = '/' . trim($url, '/');
        $redirectModel = new \App\Models\RedirectModel();
        $hit = $redirectModel->findByPath($reqPath);
        if ($hit) {
            $redirectModel->incrementHits($hit->id);
            header('Location: ' . $hit->to_url, true, $hit->status_code);
            exit;
        }
    } catch (\Exception $e) {
        // Table may not exist yet, continue normally
    }
}

// ── Full-page cache hook points (used by Apps like eolo-speed) ─────────────
// `request.cache_lookup`: fires right before dispatch. An App returning a
// non-null value short-circuits routing entirely — no controller, no Twig,
// no DB. `response.rendered`: fires right after, with the complete captured
// output, letting an App store/minify it before it reaches the client. Both
// are no-ops with zero Apps installed (applyFilters returns the value as-is),
// so this costs nothing on a plain install.
$hookBus = \App\Core\Apps\HookManager::instance();
$reqMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$cached = $hookBus->applyFilters('request.cache_lookup', null, $url, $reqMethod);
if ($cached !== null) {
    echo $cached;
} else {
    ob_start();
    $router->dispatch($url);
    $output = ob_get_clean();
    echo $hookBus->applyFilters('response.rendered', $output, $url, $reqMethod);
}
