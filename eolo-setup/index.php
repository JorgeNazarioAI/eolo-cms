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
 * Eolo CMS - Web Installer Wizard (Premium)
 *
 * Configura idioma, base de datos, identidad visual (3 colores base que se
 * expanden a la paleta completa vía BrandingPresenter) y el usuario
 * administrador, en un entorno de hosting Apache/Linux.
 *
 * Pasos: 1 Idioma, 2 Requisitos, 3 Base de Datos, 4 Ajustes, 5 Administrador,
 * 6 Confirmar, 7 ¡Listo!
 */

// Readable before the installer can check for ionCube Loader.
define('EOLO_INSTALLER_VERSION', trim((string) file_get_contents(dirname(__DIR__) . '/app/VERSION')));
const EOLO_DEFAULT_SITE_NAME = 'Eolo CMS';

/**
 * Responde 404 genérico y termina. Se usa para TODOS los bloqueos (falta
 * activación, sitio ya configurado, instalador ya bloqueado) a propósito:
 * un atacante no debe poder distinguir "esta ruta no existe" de "existe
 * pero está protegida".
 */
function deny404(): void
{
    http_response_code(404);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8">'
       . '<title>404 Not Found</title></head><body>'
       . '<h1>Not Found</h1><p>The requested URL was not found on this server.</p>'
       . '</body></html>';
    exit;
}

/**
 * "Configurado" = config/config.php existe y define DB_HOST con un valor no
 * vacío. Deliberadamente estructural (no compara contra strings de defaults
 * de MAMP/desarrollo como '127.0.0.1' u '8889'): config/config.php nunca
 * viaja en el ZIP de distribución (scripts/package.php lo excluye) y solo lo
 * escribe el Paso 6 del wizard (siempre con DB_HOST), así que su sola
 * presencia con ese campo ya es prueba suficiente de que el sitio fue
 * instalado — sin importar qué host/puerto eligió el administrador.
 */
function siteIsConfigured(string $configPath): bool
{
    if (!file_exists($configPath)) {
        return false;
    }
    $cfgContent = (string) file_get_contents($configPath);
    return (bool) preg_match("/define\\(\\s*'DB_HOST'\\s*,\\s*'[^']+'\\s*\\)/", $cfgContent);
}

/**
 * Rate limit del paso de conexión a BD: sin base de datos propia todavía, así
 * que el estado vive en un archivo por IP en storage/cache/ (mismo patrón de
 * ventana deslizante que CommentSpamFilter::passesRateLimit, duplicado aquí
 * porque el instalador es standalone y no bootea el framework). Límite bajo
 * (5 intentos / 5 min): un asistente de instalación no debería necesitar más
 * en uso normal, y frena el brute-force/DoS contra el paso de conexión.
 */
function dbAttemptAllowed(string $ip): bool
{
    $dir = dirname(__DIR__) . '/storage/cache/rate-install';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $path = $dir . '/' . substr(hash('sha256', $ip), 0, 24) . '.txt';
    $file = @fopen($path, 'c+');
    if ($file === false) {
        return false;
    }
    try {
        if (!flock($file, LOCK_EX)) {
            return false;
        }
        $stored = stream_get_contents($file);
        if ($stored === false) {
            return false;
        }
        $now = time();
        $existing = array_values(array_filter(explode("\n", $stored), fn ($t) => (int) $t > $now - 300));
        if (count($existing) >= 5) {
            return false;
        }
        $existing[] = (string) $now;
        $payload = implode("\n", $existing);
        return rewind($file) && fwrite($file, $payload) === strlen($payload)
            && ftruncate($file, strlen($payload)) && fflush($file);
    } finally {
        fclose($file);
    }
}

/**
 * Traduce PDOException a un mensaje que no filtra host/usuario/contraseña ni
 * la topología interna de red — $e->getMessage() de un driver MySQL suele
 * incluir el host, el usuario, o hasta si la contraseña estaba vacía.
 */
function friendlyDbError(PDOException $e): string
{
    $driverCode = (int) ($e->errorInfo[1] ?? 0);
    $key = match ($driverCode) {
        1045       => 'db_err_wrong_creds',
        1049       => 'db_err_unknown_db',
        2002, 2005 => 'db_err_unreachable',
        default    => 'db_err_generic',
    };
    return __t($key);
}

// --- Capa 2: activación manual obligatoria ---
$configDir     = dirname(__DIR__) . '/config';
$enableFile    = $configDir . '/install.enable';
$configPathTop = $configDir . '/config.php';
$lockFile      = __DIR__ . '/install.lock';

if (!is_file($enableFile) || is_file($lockFile)) {
    deny404();
}

// --- Capa 3: bloqueo lógico si el sitio ya está configurado ---
if (siteIsConfigured($configPathTop)) {
    deny404();
}

// --- Session (compatible con hostings compartidos) ---
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => !empty($_SERVER['HTTPS']),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

require_once __DIR__ . '/checks.php';
require_once __DIR__ . '/lang.php';

/**
 * Ruta (sin dominio) de la raíz del proyecto, derivada estructuralmente de
 * SCRIPT_NAME en vez de comparar contra el nombre de esta carpeta a mano.
 * eolo-setup/index.php vive SIEMPRE exactamente un nivel bajo la raíz, sin
 * importar cómo se llame la carpeta del instalador: dirname() una vez quita
 * "index.php" (queda ".../eolo-setup"), dirname() otra vez quita esa
 * carpeta (queda la raíz real). Esto reemplaza un bug real de producción:
 * una versión anterior comparaba contra el literal '/install' (nombre viejo
 * de esta carpeta, ver commit 8b78000 "Renombrar /install a /eolo-setup") y
 * dejó de funcionar en silencio tras el rename, generando URLROOT del tipo
 * ".../eolo-setup/index.php" en config.php — rompiendo CSS/JS del sitio y
 * los botones del Paso 7. Al no depender de ningún nombre literal, no puede
 * volver a romperse si esta carpeta se renombra otra vez.
 */
function appRootPath(): string
{
    $path = str_replace('\\', '/', dirname(dirname((string) ($_SERVER['SCRIPT_NAME'] ?? ''))));
    return ($path === '/' || $path === '.') ? '' : rtrim($path, '/');
}

/**
 * Defensa adicional sobre appRootPath(): si el admin no editó el valor
 * autodetectado en el Paso 4 (o lo pegó a mano con la ruta del instalador
 * incluida), recorta el nombre de ESTA carpeta de instalación —calculado
 * dinámicamente desde SCRIPT_NAME, nunca hardcodeado— y el "/index.php"
 * final, en vez de mantener una lista de nombres de carpeta conocidos.
 */
function sanitizeAppUrl(string $rawUrl): string
{
    $url = rtrim(trim($rawUrl), '/');
    $installerDirName = basename(dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '')));
    if ($installerDirName !== '' && $installerDirName !== '.') {
        $quoted = preg_quote($installerDirName, '#');
        $url = preg_replace('#/' . $quoted . '/index\.php$#', '', $url) ?? $url;
        $url = preg_replace('#/' . $quoted . '$#', '', $url) ?? $url;
    }
    return rtrim($url, '/');
}

/** Small escape helper for safe HTML output. */
function e($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

/**
 * Inline SVG icons (Lucide paths) — sin dependencia de CDN.
 * El color se hereda del contexto vía `currentColor`.
 */
function icon(string $name): string
{
    $paths = [
        'languages'       => '<path d="m5 8 6 6"/><path d="m4 14 6-6 2-3"/><path d="M2 5h12"/><path d="M7 2h1"/><path d="m22 22-5-10-5 10"/><path d="M14 18h6"/>',
        'shield-check'    => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
        'database'        => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14a9 3 0 0 0 18 0V5"/><path d="M3 12a9 3 0 0 0 18 0"/>',
        'palette'         => '<circle cx="13.5" cy="6.5" r=".5" fill="currentColor"/><circle cx="17.5" cy="10.5" r=".5" fill="currentColor"/><circle cx="8.5" cy="7.5" r=".5" fill="currentColor"/><circle cx="6.5" cy="12.5" r=".5" fill="currentColor"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.926 0 1.648-.746 1.648-1.688 0-.437-.18-.835-.437-1.125-.29-.289-.438-.652-.438-1.125a1.64 1.64 0 0 1 1.668-1.668h1.996c3.051 0 5.555-2.503 5.555-5.554C21.965 6.012 17.461 2 12 2z"/>',
        'user'            => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'clipboard-check' => '<rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="m9 14 2 2 4-4"/>',
        'check'           => '<polyline points="20 6 9 17 4 12"/>',
    ];
    $body = $paths[$name] ?? '';
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" '
         . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
}

// --- Diagnóstico de sesiones (hostings restrictivos) ---
if (isset($_GET['test_session'])) {
    $_SESSION['test'] = 'ok_' . time();
    session_write_close();
    header('Location: ?step=2&session_test_sent=1');
    exit;
}

// --- Valores por defecto de identidad visual (fuente única de verdad) ---
$defaultColors = [
    'primary'   => '#0d47a1',
    'secondary' => '#1c2234',
    'accent'    => '#20c997',
];
$availableLangs = eoloInstallerLangs();

// --- Selección de idioma (Paso 1): puede llegar como link GET desde las
// tarjetas de idioma. Se valida contra la única lista de idiomas soportados
// antes de persistirla — nunca se confía en el valor crudo del query string.
if (isset($_GET['lang']) && isset($availableLangs[$_GET['lang']])) {
    $_SESSION['default_lang'] = $_GET['lang'];
}

// --- CSRF: token por sesión, validado en cada POST ---
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

function csrfValid(): bool
{
    return isset($_POST['csrf_token']) && hash_equals($_SESSION['csrf_token'] ?? '', (string) $_POST['csrf_token']);
}

/**
 * Paso máximo alcanzable con el estado actual de la sesión — evita que se
 * pueda saltar directamente a un paso posterior (p. ej. `?step=5` sin haber
 * completado la conexión a BD) navegando la URL a mano. El Paso 7 (¡Listo!)
 * queda fuera a propósito: solo se llega ahí por la asignación interna
 * `$step = 7` tras una instalación real en la misma petición, nunca por GET.
 */
function maxReachableStep(): int
{
    if (!isset($_SESSION['default_lang'])) {
        return 1;
    }
    if (empty($_SESSION['db_validated'])) {
        return 3;
    }
    if (empty($_SESSION['app_url'])) {
        return 4;
    }
    if (empty($_SESSION['admin_email'])) {
        return 5;
    }
    return 6;
}

$step = isset($_GET['step']) ? (int) $_GET['step'] : 1;
if ($step < 1 || $step > 7) {
    $step = 1;
}
$error = !empty($_SESSION['db_not_empty']) ? __t('error_db_not_empty') : '';
unset($_SESSION['db_not_empty']);

[$reqPass, $requirements] = checkRequirements();
$maxStep = $reqPass ? maxReachableStep() : min(2, maxReachableStep());
if ($step > $maxStep) {
    header('Location: ?step=' . $maxStep, true, 303);
    exit;
}

// ---------------------------------------------------------------------------
// Manejo de pasos (POST)
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValid()) {
        $error = __t('error_csrf');
    } else {

        if ($step == 3) {
            unset($_SESSION['db_validated']);
            $_SESSION['db_host'] = trim($_POST['db_host'] ?? '');
            $_SESSION['db_name'] = trim($_POST['db_name'] ?? '');
            $_SESSION['db_user'] = trim($_POST['db_user'] ?? '');
            $_SESSION['db_pass'] = $_POST['db_pass'] ?? '';

            if (!dbAttemptAllowed($_SERVER['REMOTE_ADDR'] ?? '')) {
                $error = __t('error_rate_limit');
            } else {
                try {
                    $dsn = "mysql:host={$_SESSION['db_host']};dbname={$_SESSION['db_name']};charset=utf8mb4";
                    $pdo = new PDO($dsn, $_SESSION['db_user'], $_SESSION['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                    if ($pdo->query('SHOW TABLES')->fetchColumn() !== false) {
                        $error = __t('error_db_not_empty');
                    } else {
                        $_SESSION['db_validated'] = true;
                        session_write_close();
                        header('Location: ?step=4');
                        exit;
                    }
                } catch (PDOException $e) {
                    $error = __t('error_db_prefix', [friendlyDbError($e)]);
                }
            }
        }

        if ($step == 4) {
            // App URL + idioma + colores base
            $_SESSION['app_url'] = sanitizeAppUrl($_POST['app_url'] ?? '');
            $siteName = is_string($_POST['site_name'] ?? null) ? trim($_POST['site_name']) : '';
            $_SESSION['site_name'] = mb_substr($siteName, 0, 100) ?: EOLO_DEFAULT_SITE_NAME;
            $lang                = $_POST['default_lang'] ?? 'es';
            $_SESSION['default_lang'] = isset($availableLangs[$lang]) ? $lang : 'es';

            foreach ($defaultColors as $name => $fallback) {
                $val = $_POST['color_' . $name] ?? '';
                $_SESSION['color_' . $name] = preg_match('/^#[0-9a-fA-F]{6}$/', $val) ? strtolower($val) : $fallback;
            }

            session_write_close();
            header('Location: ?step=5');
            exit;
        }

        if ($step == 5) {
            $_SESSION['admin_name']  = trim($_POST['admin_name'] ?? '');
            $_SESSION['admin_email'] = trim($_POST['admin_email'] ?? '');
            $password = $_POST['admin_pass'] ?? '';
            if ($_SESSION['admin_name'] === '' || !filter_var($_SESSION['admin_email'], FILTER_VALIDATE_EMAIL)
                || !is_string($password) || mb_strlen($password) < 10 || strlen($password) > 72
                || str_contains($password, "\0")) {
                unset($_SESSION['admin_email'], $_SESSION['admin_pass']);
                $error = __t('error_admin_details');
            } else {
                $_SESSION['admin_pass'] = $password;
                session_write_close();
                header('Location: ?step=6');
                exit;
            }
        }

        if ($step == 6) {
            // Aceptación de la Política de Uso — clickwrap mínimo. La sección 2
            // del plan de arquitectura de seguridad y licenciamiento señala que
            // la validez jurisdiccional de esta aceptación tácita debe revisarla
            // un abogado; esto solo registra el hecho técnico del consentimiento
            // (checkbox marcado, fecha, IP), no sustituye esa revisión legal.
            if (empty($_POST['accept_terms'])) {
                $error = __t('error_terms_required');
            } else {
                $activation = @fopen($enableFile, 'rb');
                if ($activation === false || !flock($activation, LOCK_EX)) {
                    deny404();
                }
                clearstatcache();
                if (!is_file($enableFile) || is_file($lockFile) || siteIsConfigured($configPathTop)) {
                    deny404();
                }

                $schemaLock = null;
                try {
                    // 1. Autoloader fallback (para usar App\Core\BrandingPresenter aun sin vendor/)
                    $corePath        = dirname(__DIR__);
                    $composerAutoload = $corePath . '/vendor/autoload.php';
                    if (file_exists($composerAutoload)) {
                        require_once $composerAutoload;
                    } else {
                        spl_autoload_register(function ($className) use ($corePath) {
                            $rel  = str_replace('\\', DIRECTORY_SEPARATOR, $className);
                            $file = $corePath . '/' . preg_replace('/^App/', 'app', $rel) . '.php';
                            if (file_exists($file)) {
                                require_once $file;
                            }
                        });
                    }

                    // 2. Conexión
                    $dsn = "mysql:host={$_SESSION['db_host']};dbname={$_SESSION['db_name']};charset=utf8mb4";
                    $pdo = new PDO($dsn, $_SESSION['db_user'], $_SESSION['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                    $schemaLock = \App\Services\SchemaMigrations::acquire($pdo);
                    if ($pdo->query('SHOW TABLES')->fetchColumn() !== false) {
                        unset($_SESSION['db_validated']);
                        $_SESSION['db_not_empty'] = true;
                        \App\Services\SchemaMigrations::release($pdo, $schemaLock);
                        fclose($activation);
                        header('Location: ?step=3', true, 303);
                        exit;
                    }

                    // 3. Importar esquema + seed
                    foreach (['installer.sql', 'builder-schema.sql'] as $schema) {
                        $sql = file_get_contents(__DIR__ . '/' . $schema);
                        if ($sql === false) {
                            throw new RuntimeException('Could not read the installation schema.');
                        }
                        if ($schema === 'builder-schema.sql') {
                            \App\Services\SchemaMigrations::applyOnce($pdo, $sql);
                        } else {
                            \App\Services\SchemaMigrations::execute($pdo, $sql);
                        }
                    }

                    // 4. Usuario administrador
                    $stmt = $pdo->prepare(
                        "INSERT INTO users (name, email, password_hash, role, status)
                         VALUES (?, ?, ?, 'SUPER_ADMIN', 'ACTIVE')"
                    );
                    $stmt->execute([
                        $_SESSION['admin_name'],
                        $_SESSION['admin_email'],
                        password_hash($_SESSION['admin_pass'], PASSWORD_BCRYPT),
                    ]);

                    // 5. Idioma inicial -> settings.config_language
                    $langJson = json_encode(['default_lang' => $_SESSION['default_lang'] ?? 'es']);
                    $pdo->prepare(
                        "INSERT INTO settings (`key`, `value`) VALUES ('config_language', ?)
                         ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)"
                    )->execute([$langJson]);
                    $siteName = $_SESSION['site_name'] ?? EOLO_DEFAULT_SITE_NAME;
                    $pdo->prepare("UPDATE settings SET `value` = JSON_SET(`value`, '$.site_title', ?) WHERE `key` = 'seo'")
                        ->execute([$siteName]);

                    // 6. Armonizar paleta a partir de los 3 colores base -> settings.brand_colors
                    $base = [
                        'primary'   => $_SESSION['color_primary']   ?? $defaultColors['primary'],
                        'secondary' => $_SESSION['color_secondary'] ?? $defaultColors['secondary'],
                        'accent'    => $_SESSION['color_accent']    ?? $defaultColors['accent'],
                    ];
                    if (class_exists(\App\Core\BrandingPresenter::class)) {
                        $palette   = array_merge(\App\Core\BrandingPresenter::DEFAULTS, $base);
                        $harmonized = \App\Core\BrandingPresenter::distributeColors($palette, 'light');
                    } else {
                        // Fallback defensivo: al menos guarda los 3 colores base.
                        $harmonized = $base;
                    }
                    $pdo->prepare(
                        "INSERT INTO settings (`key`, `value`) VALUES ('brand_colors', ?)
                         ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)"
                    )->execute([json_encode($harmonized)]);

                    // 7. Generar config.php
                    // PHP_CLI_PATH: use the binary running *this* installer rather than
                    // assuming the bare string 'php' resolves correctly — the web SAPI's
                    // $PATH often doesn't include the right PHP version on shared hosting.
                    $phpCliPath = PHP_BINDIR . '/php';
                    $configContent = "<?php\n"
                        . "/**\n * Configuration File - Generated by Wizard\n */\n\n"
                        . "define('APPROOT', dirname(dirname(__FILE__)));\n"
                        . "define('URLROOT', " . var_export($_SESSION['app_url'], true) . ");\n"
                        . "define('SITENAME', " . var_export($siteName, true) . ");\n"
                        . "define('CMS_VERSION', '" . EOLO_INSTALLER_VERSION . "');\n\n"
                        . "define('DB_HOST', " . var_export($_SESSION['db_host'], true) . ");\n"
                        . "define('DB_USER', " . var_export($_SESSION['db_user'], true) . ");\n"
                        . "define('DB_PASS', " . var_export($_SESSION['db_pass'], true) . ");\n"
                        . "define('DB_NAME', " . var_export($_SESSION['db_name'], true) . ");\n"
                        . "define('DB_PORT', '3306');\n"
                        . "define('DB_CHARSET', 'utf8mb4');\n\n"
                        . "define('APP_DEBUG', false);\n\n"
                        . "// System utility paths — adjust if this hosting's binaries live elsewhere.\n"
                        . "define('PHP_CLI_PATH', " . var_export($phpCliPath, true) . ");\n"
                        . "define('FFMPEG_PATH', '/usr/bin/ffmpeg');\n"
                        . "define('FFPROBE_PATH', '/usr/bin/ffprobe');\n\n"
                        . "define('CMS_ALLOW_UPDATE_UPLOAD', false);\n";
                    if (EOLO_PACKAGE_PUBLIC_KEY !== '') {
                        $configContent .= "define('CMS_INTEGRITY_PUBLIC_KEY', " . var_export(EOLO_PACKAGE_PUBLIC_KEY, true) . ");\n";
                    }
                    // 7b. Registro del consentimiento a la Política de Uso —
                    // constancia técnica del clickwrap (checkbox marcado en el
                    // Paso 6), no un documento legal por sí mismo. Ver LICENSE
                    // en la raíz del proyecto para el texto completo aceptado.
                    $termsWritten = file_put_contents(
                        $configDir . '/terms_acceptance.json',
                        json_encode([
                            'accepted'      => true,
                            'accepted_at'   => gmdate('c'),
                            'accepted_by'   => $_SESSION['admin_email'],
                            'ip'            => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                            'policy'        => 'Eolo Web CMS — Eolo Hosting (https://eolohosting.com) y Jorge Nazario AI',
                            'license_file'  => 'LICENSE',
                        ], JSON_PRETTY_PRINT)
                    );

                    // Publicar la configuración completa y cerrar el instalador.
                    if ($termsWritten === false || file_put_contents($lockFile, gmdate('c')) === false) {
                        throw new RuntimeException('Could not record installation state.');
                    }
                    $configTemp = tempnam($configDir, '.eolo-config-');
                    if ($configTemp === false || file_put_contents($configTemp, $configContent) !== strlen($configContent)
                        || !rename($configTemp, $configPathTop)) {
                        if ($configTemp !== false) {
                            @unlink($configTemp);
                        }
                        @unlink($lockFile);
                        throw new RuntimeException('Could not publish config.php.');
                    }

                    // Install the first-party Apps shipped with the package
                    // using their normal lifecycle. They remain inactive so
                    // setup never starts external integrations on its own.
                    try {
                        require_once $configPathTop;
                        $appManager = new \App\Core\Apps\AppManager();
                        $appResults = $appManager->installBundledApps(
                            new \App\Core\Router(),
                            \App\Core\Apps\HookManager::instance()
                        );
                        $installedCount = count(array_filter($appResults, static fn($result) => ($result['state'] ?? '') === 'installed_inactive'));
                        $failedCount = count(array_filter($appResults, static fn($result) => !($result['ok'] ?? false)));
                        $_SESSION['bundled_apps_notice'] = sprintf(__t('bundled_apps_notice'), $installedCount, $failedCount);
                        if ($failedCount > 0) {
                            foreach ($appResults as $slug => $result) {
                                if (!($result['ok'] ?? false)) {
                                    error_log('[eolo-setup] bundled App install failed: ' . $slug . ' — ' . ($result['message'] ?? 'unknown error'));
                                }
                            }
                        }
                    } catch (Throwable $appsError) {
                        error_log('[eolo-setup] bundled Apps initialization failed: ' . $appsError->getMessage());
                        $_SESSION['bundled_apps_notice'] = __t('bundled_apps_unavailable');
                    }

                    // 9. Desactivar la Capa 2 (activación manual): sin este archivo,
                    // el instalador vuelve a responder 404 aunque alguien lo reactive
                    // sin saber que config.php ya existe (Capa 3 lo cubriría igual).
                    @unlink($enableFile);

                    unset($_SESSION['db_pass'], $_SESSION['admin_pass'], $_SESSION['csrf_token']);
                    $step = 7;
                } catch (Throwable $e) {
                    error_log('Eolo setup: ' . $e->getMessage());
                    $error = __t('error_install_failed');
                } finally {
                    if ($schemaLock !== null) {
                        \App\Services\SchemaMigrations::release($pdo, $schemaLock);
                    }
                    fclose($activation);
                }
            }
        }
    }
}

// Colores actuales (persistidos o por defecto) para pre-poblar los inputs
$curColors = [
    'primary'   => $_SESSION['color_primary']   ?? $defaultColors['primary'],
    'secondary' => $_SESSION['color_secondary'] ?? $defaultColors['secondary'],
    'accent'    => $_SESSION['color_accent']    ?? $defaultColors['accent'],
];
$curLang = eoloCurrentLang();

$stepMeta = [
    1 => [__t('step_lang'), 'languages'],
    2 => [__t('step_requirements'), 'shield-check'],
    3 => [__t('step_db'), 'database'],
    4 => [__t('step_settings'), 'palette'],
    5 => [__t('step_admin'), 'user'],
    6 => [__t('step_confirm'), 'clipboard-check'],
    7 => [__t('step_done'), 'check'],
];
?>
<!DOCTYPE html>
<html lang="<?php echo e($curLang); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e(__t('app_title') . ' · ' . EOLO_INSTALLER_VERSION); ?></title>
    <style>
        :root {
            --navy: #0d47a1;
            --brand: #0d47a1;
            --accent: #20c997;
            --text: #0f172a;
            --muted: #5a6a82;
            --border: #e2e8f0;
            --card: #ffffff;
            /* Preview vars (Paso 4) */
            --preview-primary: <?php echo e($curColors['primary']); ?>;
            --preview-secondary: <?php echo e($curColors['secondary']); ?>;
            --preview-accent: <?php echo e($curColors['accent']); ?>;
        }
        * { box-sizing: border-box; }
        body {
            font-family: system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            color: var(--text);
            margin: 0; min-height: 100vh;
            padding: 40px 16px;
            background: #f1f5f9 radial-gradient(120% 100% at 50% -10%, rgba(13,71,161,0.08), transparent 60%);
            display: flex; flex-direction: column; align-items: center; justify-content: flex-start;
        }
        .wizard-card {
            width: 100%; max-width: 720px;
            background: var(--card);
            border-radius: 20px;
            box-shadow: 0 24px 60px rgba(15,23,42,0.12);
            border: 1px solid var(--border);
            overflow: hidden;
        }
        .card-header {
            background: #ffffff;
            padding: 30px 36px 22px;
            text-align: center;
            border-bottom: 1px solid var(--border);
        }
        .logo svg { height: 40px; width: auto; display: inline-block; }
        .card-tagline {
            margin: 12px 0 0; font-size: 12px; font-weight: 500;
            letter-spacing: 0.4px; color: var(--muted);
        }
        .card-body { padding: 30px 36px 36px; }
        h1 { font-size: 24px; font-weight: 800; color: var(--navy); margin: 0 0 8px; text-align: center; }
        h2 { font-size: 15px; font-weight: 700; color: var(--navy); margin: 24px 0 14px; }
        .lead { text-align: center; color: var(--muted); margin: 0 0 26px; font-size: 14px; }

        /* Stepper */
        .stepper { display: flex; justify-content: space-between; margin-bottom: 32px; gap: 4px; flex-wrap: wrap; }
        .stp { flex: 1; text-align: center; position: relative; min-width: 60px; }
        .stp::before {
            content: ''; position: absolute; top: 17px; left: -50%; width: 100%; height: 2px;
            background: var(--border); z-index: 0;
        }
        .stp:first-child::before { display: none; }
        .stp.done::before, .stp.active::before { background: var(--accent); }
        .stp .dot {
            position: relative; z-index: 1; width: 36px; height: 36px; margin: 0 auto 6px;
            border-radius: 50%; display: flex; align-items: center; justify-content: center;
            background: #fff; border: 2px solid var(--border); color: var(--muted); transition: .3s;
        }
        .stp.active .dot { border-color: var(--brand); color: var(--brand); box-shadow: 0 0 0 4px rgba(13,71,161,0.12); }
        .stp.done .dot { background: var(--accent); border-color: var(--accent); color: #fff; }
        .stp .lbl { font-size: 10px; color: var(--muted); font-weight: 600; }
        .stp.active .lbl { color: var(--brand); }
        .stp .dot svg { width: 17px; height: 17px; }

        .form-group { margin-bottom: 18px; }
        label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; color: var(--navy); }
        input[type=text], input[type=password], input[type=email], select {
            width: 100%; padding: 12px 14px; border: 1px solid var(--border); border-radius: 10px;
            font-size: 14px; font-family: inherit; background: #fff; color: var(--text); transition: .2s;
        }
        input:focus, select:focus { outline: none; border-color: var(--brand); box-shadow: 0 0 0 3px rgba(13,71,161,0.12); }
        small { color: var(--muted); font-size: 12px; }

        .btn {
            display: block; width: 100%; padding: 13px 24px; border-radius: 10px; font-weight: 700;
            border: none; cursor: pointer; font-size: 15px; font-family: inherit; text-align: center;
            text-decoration: none; transition: .25s;
            background: linear-gradient(135deg, var(--brand), #1565c0); color: #fff;
        }
        .btn:hover { transform: translateY(-1px); box-shadow: 0 8px 20px rgba(13,71,161,0.3); }
        .btn:disabled { background: #cbd5e1; cursor: not-allowed; transform: none; box-shadow: none; }
        .btn-ghost { background: none; color: var(--muted); font-size: 12px; padding: 6px; font-weight: 600; }
        .btn-ghost:hover { box-shadow: none; color: var(--brand); }

        .alert { padding: 13px 15px; border-radius: 10px; font-size: 13px; margin-bottom: 18px; }
        .alert-error { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
        .alert-info { background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }

        .req-list { list-style: none; padding: 0; margin: 0; display: grid; grid-template-columns: 1fr 1fr; gap: 0 24px; }
        .req-item { display: flex; align-items: center; gap: 12px; padding: 11px 0; border-bottom: 1px solid #eef2f7; }
        .req-body { flex: 1; }
        .req-body .t { font-size: 13.5px; font-weight: 600; color: var(--navy); }
        .req-body .d { font-size: 11.5px; color: var(--muted); }
        .badge { font-size: 11px; font-weight: 700; padding: 3px 9px; border-radius: 999px; white-space: nowrap; }
        .badge.ok { background: #dcfce7; color: #15803d; }
        .badge.fail { background: #fee2e2; color: #b91c1c; }
        .badge.warn { background: #fef9c3; color: #a16207; }

        /* Colores + preview */
        .color-row { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-bottom: 20px; }
        .color-field { text-align: center; }
        .color-field input[type=color] {
            width: 100%; height: 46px; border: 1px solid var(--border); border-radius: 10px;
            background: #fff; cursor: pointer; padding: 4px;
        }
        .color-field label { font-size: 12px; }

        .preview {
            border: 1px solid var(--border); border-radius: 12px; overflow: hidden; margin-bottom: 0;
            background: #fff;
        }
        .pv-bar { background: var(--preview-secondary); padding: 12px 16px; display: flex; gap: 16px; align-items: center; }
        .pv-bar .brand { color: #fff; font-weight: 700; font-size: 13px; }
        .pv-bar a { color: rgba(255,255,255,0.75); font-size: 12px; text-decoration: none; }
        .pv-body { padding: 22px 18px; text-align: center; }
        .pv-body h3 { margin: 0 0 6px; color: var(--preview-primary); font-size: 17px; }
        .pv-body p { margin: 0 0 16px; color: var(--muted); font-size: 12.5px; }
        .pv-btns { display: flex; gap: 10px; justify-content: center; }
        .pv-btn { padding: 9px 18px; border-radius: 8px; font-size: 12.5px; font-weight: 600; border: none; cursor: default; }
        .pv-btn.primary { background: var(--preview-primary); color: #fff; }
        .pv-btn.accent { background: var(--preview-accent); color: #fff; }

        .summary { background: #f8fafc; border: 1px solid var(--border); padding: 18px; border-radius: 12px; margin-bottom: 20px; font-size: 13.5px; display: grid; grid-template-columns: 1fr 1fr; gap: 0 24px; }
        .summary .row { display: flex; justify-content: space-between; padding: 6px 0; border-bottom: 1px dashed #e2e8f0; }
        .summary .k { color: var(--muted); }
        .summary .v { font-weight: 600; color: var(--navy); }
        .swatches { display: inline-flex; gap: 5px; vertical-align: middle; }
        .sw { width: 16px; height: 16px; border-radius: 4px; border: 1px solid rgba(0,0,0,0.1); }
        .grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .grid2-col { display: flex; flex-direction: column; }
        .stack { display: grid; gap: 10px; margin-top: 24px; }

        /* Tarjetas de idioma (Paso 1) */
        .lang-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; margin-top: 8px; }
        .lang-card {
            display: block; text-align: center; padding: 24px 12px; border-radius: 14px;
            border: 1.5px solid var(--border); background: #fff; text-decoration: none;
            color: var(--navy); font-weight: 700; font-size: 15px; transition: .2s;
        }
        .lang-card:hover { border-color: var(--brand); box-shadow: 0 8px 20px rgba(13,71,161,0.12); transform: translateY(-2px); }
        .lang-card .flag { font-size: 28px; display: block; margin-bottom: 10px; }

        @media (max-width: 600px) {
            .card-body { padding: 22px 20px 28px; }
            .req-list, .grid2, .summary, .lang-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<div class="wizard-card">
    <div class="card-header">
        <div class="logo">
            <svg viewBox="0 0 400 100" width="400" height="100" role="img" aria-label="Eolo Web">
                <g fill="none" stroke="#0d47a1" stroke-width="7" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M20 42 H84 a15 15 0 1 0 -14 -20"/>
                    <path d="M14 62 H106 a13 13 0 1 1 -12 18"/>
                    <path d="M26 82 H86"/>
                </g>
                <text x="140" y="70" font-family="system-ui,-apple-system,'Segoe UI',Arial,sans-serif"
                      font-weight="800" font-size="47" fill="#0d47a1" letter-spacing="1">EOLO WEB</text>
            </svg>
        </div>
        <p class="card-tagline"><?php echo e(__t('app_tagline') . ' · ' . EOLO_INSTALLER_VERSION); ?></p>
    </div>

    <div class="card-body">

    <!-- Stepper -->
    <div class="stepper">
        <?php foreach ($stepMeta as $n => $meta): if ($n === 7) continue; ?>
            <div class="stp <?php echo $step > $n ? 'done' : ($step == $n ? 'active' : ''); ?>">
                <div class="dot"><?php echo icon($step > $n ? 'check' : $meta[1]); ?></div>
                <div class="lbl"><?php echo e($meta[0]); ?></div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-error"><?php echo e($error); ?></div>
    <?php endif; ?>

    <?php if ($step == 1): ?>
        <h1><?php echo e(__t('lang_heading')); ?></h1>
        <p class="lead"><?php echo e(__t('lang_lead')); ?></p>
        <div class="lang-grid">
            <a href="?step=2&lang=es" class="lang-card"><span class="flag">🇪🇸</span>Español</a>
            <a href="?step=2&lang=en" class="lang-card"><span class="flag">🇬🇧</span>English</a>
            <a href="?step=2&lang=pt" class="lang-card"><span class="flag">🇵🇹</span>Português</a>
        </div>

    <?php elseif ($step == 2): ?>
        <h1><?php echo e(__t('welcome_heading')); ?></h1>
        <p class="lead"><?php echo e(__t('welcome_lead')); ?></p>

        <?php if (isset($_GET['session_test_sent'])): ?>
            <div class="alert alert-info">
                <?php echo e(isset($_SESSION['test'])
                    ? __t('session_test_ok', [$_SESSION['test']])
                    : __t('session_test_fail')); ?>
            </div>
        <?php endif; ?>

        <h2><?php echo e(__t('requirements_heading')); ?></h2>
        <ul class="req-list">
            <?php foreach ($requirements as $r): ?>
                <li class="req-item">
                    <div class="req-body">
                        <div class="t"><?php echo e(__t($r['label_key'])); ?></div>
                        <div class="d"><?php echo e(__t($r['desc_key'], $r['desc_args'] ?? [])); ?></div>
                    </div>
                    <?php if ($r['ok']): ?>
                        <span class="badge ok"><?php echo e(__t('badge_ok')); ?></span>
                    <?php elseif ($r['required']): ?>
                        <span class="badge fail"><?php echo e(__t('badge_fail')); ?></span>
                    <?php else: ?>
                        <span class="badge warn"><?php echo e(__t('badge_optional')); ?></span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>

        <div class="stack">
            <?php if ($reqPass): ?>
                <a href="?step=3" class="btn"><?php echo e(__t('btn_start')); ?></a>
            <?php else: ?>
                <button class="btn" disabled><?php echo e(__t('btn_missing_requirements')); ?></button>
            <?php endif; ?>
            <a href="?test_session=1" class="btn btn-ghost"><?php echo e(__t('btn_test_session')); ?></a>
        </div>

    <?php elseif ($step == 3): ?>
        <h1><?php echo e(__t('db_heading')); ?></h1>
        <p class="lead"><?php echo e(__t('db_lead')); ?></p>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
            <div class="grid2">
                <div class="form-group">
                    <label><?php echo e(__t('db_label_host')); ?></label>
                    <input type="text" name="db_host" value="<?php echo e($_SESSION['db_host'] ?? 'localhost'); ?>" required>
                </div>
                <div class="form-group">
                    <label><?php echo e(__t('db_label_name')); ?></label>
                    <input type="text" name="db_name" value="<?php echo e($_SESSION['db_name'] ?? ''); ?>" required>
                </div>
                <div class="form-group">
                    <label><?php echo e(__t('db_label_user')); ?></label>
                    <input type="text" name="db_user" value="<?php echo e($_SESSION['db_user'] ?? ''); ?>" required>
                </div>
                <div class="form-group">
                    <label><?php echo e(__t('db_label_pass')); ?></label>
                    <input type="password" name="db_pass">
                </div>
            </div>
            <button type="submit" class="btn"><?php echo e(__t('btn_db_next')); ?></button>
        </form>

    <?php elseif ($step == 4): ?>
        <h1><?php echo e(__t('settings_heading')); ?></h1>
        <p class="lead"><?php echo e(__t('settings_lead')); ?></p>
        <?php
            $protocol = 'http://';
            if (in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true)) {
                $protocol = 'https://';
            }
            // HTTP_HOST (no SERVER_NAME) es intencional aquí: a diferencia de
            // LicenseService::canonicalDomain() —que exige un valor no
            // falsificable porque decide si la licencia aplica—, esto solo
            // pre-rellena un campo que el admin ve y confirma/edita antes de
            // guardar; no es una decisión de seguridad.
            $detectedUrl = rtrim($protocol . ($_SERVER['HTTP_HOST'] ?? 'localhost') . appRootPath(), '/');
            $appUrl = $_SESSION['app_url'] ?? $detectedUrl;
        ?>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
            <div class="grid2">
                <div class="grid2-col">
                    <div class="form-group">
                        <label><?php echo e(__t('settings_label_url')); ?></label>
                        <input type="text" name="app_url" value="<?php echo e($appUrl); ?>" required>
                        <small><?php echo e(__t('settings_url_hint')); ?></small>
                    </div>

                    <div class="form-group">
                        <label><?php echo e(__t('settings_label_lang')); ?></label>
                        <select name="default_lang">
                            <?php foreach ($availableLangs as $code => $name): ?>
                                <option value="<?php echo e($code); ?>" <?php echo $curLang === $code ? 'selected' : ''; ?>>
                                    <?php echo e($name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <h2><?php echo e(__t('settings_heading_brand')); ?></h2>
                    <div class="form-group">
                        <label for="siteName"><?php echo e(__t('settings_site_name')); ?></label>
                        <input id="siteName" type="text" name="site_name" maxlength="100"
                               value="<?php echo e($_SESSION['site_name'] ?? EOLO_DEFAULT_SITE_NAME); ?>">
                    </div>
                    <div class="color-row">
                        <?php foreach (['primary' => __t('color_primary'), 'secondary' => __t('color_secondary'), 'accent' => __t('color_accent')] as $k => $lbl): ?>
                            <div class="color-field">
                                <label><?php echo e($lbl); ?></label>
                                <input type="color" name="color_<?php echo $k; ?>" value="<?php echo e($curColors[$k]); ?>">
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <small><?php echo e(__t('settings_colors_hint')); ?></small>
                </div>

                <div class="grid2-col">
                    <!-- Mini-mockup interactivo -->
                    <div class="preview">
                        <div class="pv-bar">
                            <span class="brand" id="previewSiteName" data-placeholder="<?php echo e(__t('preview_brand')); ?>"><?php echo e($_SESSION['site_name'] ?? EOLO_DEFAULT_SITE_NAME); ?></span>
                            <a href="#"><?php echo e(__t('preview_menu_home')); ?></a>
                            <a href="#"><?php echo e(__t('preview_menu_about')); ?></a>
                            <a href="#"><?php echo e(__t('preview_menu_contact')); ?></a>
                        </div>
                        <div class="pv-body">
                            <h3><?php echo e(__t('preview_title')); ?></h3>
                            <p><?php echo e(__t('preview_text')); ?></p>
                            <div class="pv-btns">
                                <span class="pv-btn primary"><?php echo e(__t('preview_btn_primary')); ?></span>
                                <span class="pv-btn accent"><?php echo e(__t('preview_btn_accent')); ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div style="margin-top:20px">
                <button type="submit" class="btn"><?php echo e(__t('btn_next')); ?></button>
            </div>
        </form>

    <?php elseif ($step == 5): ?>
        <h1><?php echo e(__t('admin_heading')); ?></h1>
        <p class="lead"><?php echo e(__t('admin_lead')); ?></p>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
            <div class="grid2">
                <div class="form-group">
                    <label><?php echo e(__t('admin_label_name')); ?></label>
                    <input type="text" name="admin_name" value="<?php echo e($_SESSION['admin_name'] ?? ''); ?>" required>
                </div>
                <div class="form-group">
                    <label><?php echo e(__t('admin_label_email')); ?></label>
                    <input type="email" name="admin_email" value="<?php echo e($_SESSION['admin_email'] ?? ''); ?>" required>
                </div>
            </div>
            <div class="form-group">
                <label><?php echo e(__t('admin_label_pass')); ?></label>
                <input type="password" name="admin_pass" required>
            </div>
            <button type="submit" class="btn"><?php echo e(__t('btn_next')); ?></button>
        </form>

    <?php elseif ($step == 6): ?>
        <h1><?php echo e(__t('confirm_heading')); ?></h1>
        <p class="lead"><?php echo e(__t('confirm_lead')); ?></p>
        <div class="summary">
            <div class="row"><span class="k"><?php echo e(__t('confirm_db')); ?></span><span class="v"><?php echo e($_SESSION['db_name'] ?? ''); ?></span></div>
            <div class="row"><span class="k"><?php echo e(__t('confirm_url')); ?></span><span class="v"><?php echo e($_SESSION['app_url'] ?? ''); ?></span></div>
            <div class="row"><span class="k"><?php echo e(__t('settings_site_name')); ?></span><span class="v"><?php echo e($_SESSION['site_name'] ?? EOLO_DEFAULT_SITE_NAME); ?></span></div>
            <div class="row"><span class="k"><?php echo e(__t('confirm_lang')); ?></span><span class="v"><?php echo e($availableLangs[$curLang] ?? $curLang); ?></span></div>
            <div class="row"><span class="k"><?php echo e(__t('confirm_admin')); ?></span><span class="v"><?php echo e($_SESSION['admin_email'] ?? ''); ?></span></div>
            <div class="row">
                <span class="k"><?php echo e(__t('confirm_colors')); ?></span>
                <span class="v swatches">
                    <?php foreach ($curColors as $c): ?>
                        <span class="sw" style="background:<?php echo e($c); ?>"></span>
                    <?php endforeach; ?>
                </span>
            </div>
        </div>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
            <div class="form-group" style="margin-top:20px; margin-bottom:20px;">
                <label style="display:flex; align-items:flex-start; gap:10px; font-weight:normal; cursor:pointer;">
                    <input type="checkbox" name="accept_terms" value="1" required style="margin-top:3px; flex-shrink:0; width:auto;">
                    <span><?php echo __t('terms_text'); ?></span>
                </label>
            </div>
            <button type="submit" class="btn" style="padding:16px; font-size:16px;"><?php echo e(__t('btn_install')); ?></button>
        </form>

    <?php elseif ($step == 7): ?>
        <h1 style="color:#15803d"><?php echo e(__t('done_heading')); ?></h1>
        <p class="lead"><?php echo e(__t('done_lead')); ?></p>
        <div class="alert" style="background:#f0fdf4; border:1px solid #bbf7d0; color:#166534;">
            <?php echo __t('done_alert'); ?>
        </div>
        <?php if (!empty($_SESSION['bundled_apps_notice'])): ?>
            <div class="alert alert-info" role="status"><?php echo e($_SESSION['bundled_apps_notice']); unset($_SESSION['bundled_apps_notice']); ?></div>
        <?php endif; ?>
        <div class="grid2">
            <a href="<?php echo e($_SESSION['app_url'] ?? '/'); ?>" target="_blank" class="btn" style="background:var(--navy)"><?php echo e(__t('btn_view_site')); ?></a>
            <a href="<?php echo e($_SESSION['app_url'] ?? ''); ?>/admin" target="_blank" class="btn"><?php echo e(__t('btn_admin_panel')); ?></a>
        </div>
    <?php endif; ?>

    </div><!-- /card-body -->
</div>

<p style="text-align:center; font-size:12px; color:#94a3b8; margin:18px 0 0; width:100%; max-width:720px;">
    CMS de
    <a href="https://eolohosting.com" target="_blank" rel="noopener noreferrer" style="color:#94a3b8;">eolohosting.com</a>
    y
    <a href="https://jorgenazario.ai" target="_blank" rel="noopener noreferrer" style="color:#94a3b8;">jorgenazario.ai</a>
</p>

<script>
    const siteNameInput = document.getElementById('siteName');
    const siteNamePreview = document.getElementById('previewSiteName');
    siteNameInput?.addEventListener('input', () => {
        siteNamePreview.textContent = siteNameInput.value.trim() || siteNamePreview.dataset.placeholder;
    });
    // Preview interactivo: los inputs de color actualizan variables CSS en vivo.
    document.querySelectorAll('input[type="color"]').forEach(input => {
        input.addEventListener('input', (e) => {
            const key = e.target.name.replace('color_', '');
            document.documentElement.style.setProperty('--preview-' + key, e.target.value);
        });
    });
</script>
</body>
</html>
