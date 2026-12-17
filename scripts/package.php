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
/**
 * Empaquetador de distribución para hosting compartido Apache/Linux (cPanel).
 *
 * Genera dist/eolo-cms-<versión>.zip y dist/eolo-cms.zip con el CMS listo para desplegar: sin datos de
 * desarrollo, sin secretos locales, sin artefactos de seguridad propios de
 * esta instalación, y con el instalador habilitado.
 *
 * Uso:  php scripts/package.php
 * Salida: código 0 si se generan ambos ZIP, 1 si hay error.
 */

$root      = dirname(__DIR__);
$distDir   = $root . '/dist';
$protected = in_array('--protected', $argv, true);
$ionCubeEncoderPath = getenv('EOLO_IONCUBE_ENCODER_PATH') ?: null;
$argsTemplate = getenv('EOLO_IONCUBE_ENCODER_ARGS') ?: '';
$keyFile = getenv('EOLO_INTEGRITY_SECRET_KEY_FILE') ?: null;
$integritySecret = $keyFile === null
    ? (getenv('EOLO_INTEGRITY_SECRET_KEY') ?: null)
    : trim((string) @file_get_contents($keyFile));

if ($protected && ($ionCubeEncoderPath === null || $integritySecret === null)) {
    fwrite(STDERR, "[ERROR] El paquete protegido requiere ionCube Encoder y una clave de firma Ed25519.\n");
    exit(1);
}
if ($ionCubeEncoderPath !== null && (!is_file($ionCubeEncoderPath) || !is_executable($ionCubeEncoderPath)
    || !str_contains($argsTemplate, '{SRC}') || !str_contains($argsTemplate, '{OUT}'))) {
    fwrite(STDERR, "[ERROR] Configura un ionCube Encoder ejecutable y argumentos con {SRC} y {OUT}.\n");
    exit(1);
}
$secret = $integritySecret === null ? null : base64_decode(trim($integritySecret), true);
if ($integritySecret !== null && (!extension_loaded('sodium') || $secret === false
    || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES)) {
    fwrite(STDERR, "[ERROR] La clave Ed25519 es inválida o PHP no tiene ext-sodium.\n");
    exit(1);
}
$publicKey = $secret === null ? '' : base64_encode(sodium_crypto_sign_publickey_from_secretkey($secret));

require_once $root . '/app/Core/CmsVersion.php';
require_once __DIR__ . '/PackageArchivePermissions.php';
$version = \App\Core\CmsVersion::release();
if (!\App\Core\CmsVersion::isValid($version)) {
    fwrite(STDERR, "[ERROR] La versión de distribución no es válida.\n");
    exit(1);
}
$suffix = $protected ? '-protegido' : '';
$zipPath = $distDir . '/eolo-cms-' . $version . $suffix . '.zip';
$latestZip = $distDir . '/eolo-cms' . $suffix . '.zip';

$installationGuides = ['LEEME-INSTALACION.md', 'INSTALLATION-GUIDE.md', 'GUIA-DE-INSTALACAO.md'];
foreach (['eolo-setup/checks.php', 'eolo-setup/lang.php', 'eolo-setup/installer.sql',
    'eolo-setup/builder-schema.sql', 'uploads/.htaccess', ...$installationGuides] as $requiredFile) {
    if (!is_file($root . '/' . $requiredFile) || is_link($root . '/' . $requiredFile)) {
        fwrite(STDERR, "[ERROR] Falta un archivo obligatorio del paquete: $requiredFile.\n");
        exit(1);
    }
}

// Solo rutas de distribución. Los borradores y recursos locales de la raíz
// quedan fuera aunque se añadan al checkout antes de generar otro paquete.
$releasePaths = [
    '.htaccess', '.user.ini', 'index.php', 'composer.json', 'composer.lock',
    'LICENSE', 'NOTICE', 'CHANGELOG.md', ...$installationGuides,
    'app', 'apps', 'bin', 'config', 'css', 'database', 'docs', 'eolo-setup',
    'imag', 'js', 'migrations', 'scripts', 'storage', 'uploads', 'vendor',
];

// Rutas relativas a $root, excluidas por completo del paquete.
$excludeDirs = [
    'storage/cache', 'storage/logs', 'storage/backups', 'storage/templates', 'app/Release',
    'vendor/phpunit', 'apps/hello-world',
];

$excludeFiles = [
    'database/schema.sql', 'database/seed.sql', 'database/setup.php',
    'database/make_current_template.php', 'database/brand_current_template.php',
    'database/refresh_nissan_350z_template.php',
    'config/config.php',
    // Estado de licencia/instalación específico de ESTA instalación
    // (LicenseService::activate() / installationId() los generan en
    // runtime) — nunca deben viajar en el paquete distribuido, igual que
    // config/config.php.
    'config/license.key',
    'config/installation.json',
    'config/terms_acceptance.json',
    'eolo-setup/install.lock',
    // El wizard nunca debe distribuirse "activado": la Capa 2 exige subir
    // este archivo manualmente en el hosting de destino.
    'config/install.enable',
    'storage/keys/encryption.key',
    'storage/security/baseline.json',
    'storage/security/last-scan.json',
    'storage/update.lock', 'storage/update.lock.guard',
    // Manifest firmado de DESARROLLO (bin/integrity-sign.php + clave de
    // tools/dev-integrity-signing/). Un build real lo regenera con la
    // clave de producción como parte del pipeline (paso "manifest" más
    // abajo) — el de dev nunca debe promoverse a un paquete distribuido.
    'storage/security/release-manifest.json',
    // Marcador de build cifrado con ionCube (ver paso de encoding más abajo)
    // — por defecto excluido, igual que el manifest de integridad: solo se
    // incluye si el cifrado realmente corrió en ESTE build (se retira de
    // esta lista dinámicamente cuando eso pasa). Sin esto, un ZIP de
    // desarrollo podría arrastrar un flag viejo de un build cifrado previo
    // en el mismo checkout y el instalador exigiría el ionCube Loader sin
    // que el código realmente esté cifrado.
    'storage/security/ioncube-build.flag',
    'storage/home.html',
    'docs/login-security-evidence.md',
    'docs/login-security-implementation-prompt.md',
    'docs/login-security-plan.md',
    'docs/test-failure-review-plan.md',
    'docs/test-failure-review.md',
];

// Patrones (aplicados al nombre base del archivo).
$excludeNamePatterns = [
    '/\.bak$/i',
    '/\.bak-.*/i',
    '/^home_sections_backup_.*\.json$/i',
    '/^\.DS_Store$/',
    '/^Thumbs\.db$/i',
    '/^\.(?:env|git)(?:\.|$)/i',
    '/^\.(?:agent[s]?|claude|codegraph|codex|github|phpunit\.cache|vscode)$/i',
    '/\.(?:zip|tar|gz|7z|pem|key)$/i',
];

// Directorios cuyo *contenido* se excluye salvo el .htaccess de hardening.
$emptyButKeepHtaccess = [
    'uploads',
];

// Directorios vacíos (con su .htaccess si existe) que deben existir en el ZIP
// para que el hosting tenga las rutas escribibles listas desde el primer arranque.
$ensureEmptyDirs = [
    'storage/cache',
    'storage/logs',
    'storage/backups',
    'storage/templates',
    'uploads',
];

function shouldExclude(string $relPath, array $excludeDirs, array $excludeFiles, array $excludeNamePatterns): bool
{
    $relPath = str_replace('\\', '/', $relPath);
    // Skip project-only trees in bundled Apps while preserving vendor licenses
    // and bundled assets inside third-party dependencies.
    if (!str_starts_with($relPath, 'vendor/') && preg_match('#(?:^|/)(?:tests|tools|reports|scratch|dist)(?:/|$)#i', $relPath)) {
        return true;
    }
    foreach ($excludeDirs as $dir) {
        if ($relPath === $dir || str_starts_with($relPath, $dir . '/')) {
            return true;
        }
    }
    if (in_array($relPath, $excludeFiles, true)) {
        return true;
    }
    $baseName = basename($relPath);
    foreach ($excludeNamePatterns as $pattern) {
        if (preg_match($pattern, $baseName)) {
            return true;
        }
    }
    return false;
}

function isInsideUploadsButNotHtaccess(string $relPath, array $emptyButKeepHtaccess): bool
{
    $relPath = str_replace('\\', '/', $relPath);
    foreach ($emptyButKeepHtaccess as $dir) {
        if (str_starts_with($relPath, $dir . '/') && basename($relPath) !== '.htaccess') {
            return true;
        }
    }
    return false;
}

// ── vendor/ solo de producción ──────────────────────────────────────────────
// El vendor/ de este checkout suele traer PHPUnit y demás deps de dev (se usa
// para correr tests localmente). Reinstalar con --no-dev antes de empaquetar
// y luego restaurar las deps de dev, para no dejar el entorno local sin
// PHPUnit después de generar el paquete.
$composerBin = null;
if (file_exists($root . '/composer.phar')) {
    $composerBin = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/composer.phar');
} else {
    $which = trim((string) shell_exec('command -v composer 2>/dev/null'));
    if ($which !== '') {
        $composerBin = escapeshellarg($which);
    }
}

if ($composerBin !== null) {
    passthru($composerBin . ' install --no-dev --optimize-autoloader --no-interaction -d ' . escapeshellarg($root), $composerExit);
    if ($composerExit !== 0) {
        fwrite(STDERR, "[ERROR] Falló `composer install --no-dev` — abortando antes de tocar vendor/.\n");
        exit(1);
    }
} else {
    fwrite(STDERR, "[ERROR] Se necesita Composer para empaquetar las dependencias de producción.\n");
    exit(1);
}

// The files accepted by the packager are also the source set for ionCube.
$packageItems = static function () use ($root, $releasePaths, $excludeDirs, $excludeFiles, $excludeNamePatterns): iterable {
    return new RecursiveIteratorIterator(
        new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            static function (SplFileInfo $item) use ($root, $releasePaths, $excludeDirs, $excludeFiles, $excludeNamePatterns): bool {
                $path = substr($item->getPathname(), strlen($root) + 1);
                return !$item->isLink() && in_array(explode('/', $path, 2)[0], $releasePaths, true)
                    && !shouldExclude($path, $excludeDirs, $excludeFiles, $excludeNamePatterns);
            }
        ),
        RecursiveIteratorIterator::SELF_FIRST
    );
};
$encodePath = static fn (string $path): bool => $path === 'index.php'
    || (str_ends_with(strtolower($path), '.php') && (str_starts_with($path, 'app/') || str_starts_with($path, 'apps/')));

$encryptedRoot = null;
if ($ionCubeEncoderPath !== null) {
    $temporary = rtrim(sys_get_temp_dir(), '/') . '/eolo-ioncube-' . bin2hex(random_bytes(8));
    $sourceRoot = $temporary . '/source';
    $encryptedRoot = $temporary . '/encoded';
    if (!mkdir($sourceRoot, 0700, true)) {
        fwrite(STDERR, "[ERROR] No se pudo preparar el directorio privado de ionCube.\n");
        exit(1);
    }
    register_shutdown_function(static function () use ($temporary): void {
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temporary, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($temporary);
    });
    foreach ($packageItems() as $item) {
        $path = substr($item->getPathname(), strlen($root) + 1);
        if (!$item->isFile() || !$encodePath($path)) continue;
        $destination = $sourceRoot . '/' . $path;
        $directory = dirname($destination);
        if ((!is_dir($directory) && !mkdir($directory, 0700, true)) || !copy($item->getPathname(), $destination)) {
            fwrite(STDERR, "[ERROR] No se pudo preparar $path para ionCube.\n");
            exit(1);
        }
    }
    $args = str_replace(['{SRC}', '{OUT}'], [escapeshellarg($sourceRoot), escapeshellarg($encryptedRoot)], $argsTemplate);
    passthru(escapeshellarg($ionCubeEncoderPath) . ' ' . $args, $encodeExit);
    if ($encodeExit !== 0) {
        fwrite(STDERR, "[ERROR] ionCube Encoder falló (código $encodeExit).\n");
        exit(1);
    }
}

if (!is_dir($distDir) && !mkdir($distDir, 0755, true)) {
    fwrite(STDERR, "[ERROR] No se pudo crear el directorio dist/\n");
    exit(1);
}

$zipTemp = tempnam($distDir, '.eolo-build-');
$zip = new ZipArchive();
if ($zipTemp === false || $zip->open($zipTemp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    if ($zipTemp !== false) @unlink($zipTemp);
    fwrite(STDERR, "[ERROR] No se pudo preparar el ZIP.\n");
    exit(1);
}
register_shutdown_function(static function () use ($zipTemp): void {
    if (is_file($zipTemp)) @unlink($zipTemp);
});

$fileCount = 0;
$encodedCount = 0;
$hashes = [];
$addedDirectories = [];
foreach ($packageItems() as $item) {
    $path = substr($item->getPathname(), strlen($root) + 1);
    if (isInsideUploadsButNotHtaccess($path, $emptyButKeepHtaccess)) continue;
    if ($item->isDir()) {
        if (!$zip->addEmptyDir($path) || !PackageArchivePermissions::apply($zip, $path, true)) {
            fwrite(STDERR, "[ERROR] No se pudo normalizar el modo del directorio $path.\n");
            exit(1);
        }
        $addedDirectories[rtrim($path, '/')] = true;
        continue;
    }

    $sourcePath = $item->getPathname();
    if ($encryptedRoot !== null && $encodePath($path)) {
        $encodedPath = $encryptedRoot . '/' . $path;
        $header = is_file($encodedPath) && !is_link($encodedPath)
            ? file_get_contents($encodedPath, false, null, 0, 8192) : false;
        if ($header === false || stripos($header, 'ionCube') === false
            || hash_file('sha256', $encodedPath) === hash_file('sha256', $sourcePath)) {
            fwrite(STDERR, "[ERROR] No se obtuvo un archivo ionCube válido para $path.\n");
            exit(1);
        }
        $sourcePath = $encodedPath;
        $encodedCount++;
    }

    if ($path === 'eolo-setup/checks.php' && $secret !== null) {
        $content = str_replace("const EOLO_PACKAGE_PUBLIC_KEY = '';", 'const EOLO_PACKAGE_PUBLIC_KEY = ' . var_export($publicKey, true) . ';',
            (string) file_get_contents($sourcePath), $replaced);
        $added = $replaced === 1 && $zip->addFromString($path, $content);
        $hash = hash('sha256', $content);
    } else {
        $added = $zip->addFile($sourcePath, $path);
        $hash = $secret === null ? '' : hash_file('sha256', $sourcePath);
    }
    if (!$added || $hash === false) {
        fwrite(STDERR, "[ERROR] No se pudo añadir $path al paquete.\n");
        exit(1);
    }
    if (!PackageArchivePermissions::apply($zip, $path, false)) {
        fwrite(STDERR, "[ERROR] No se pudo normalizar el modo del archivo $path.\n");
        exit(1);
    }
    if ($secret !== null) $hashes[$path] = $hash;
    $fileCount++;
}

if ($encryptedRoot !== null) {
    $marker = 'storage/security/ioncube-build.flag';
    $markerContent = json_encode(['php_files' => $encodedCount], JSON_THROW_ON_ERROR);
    if ($encodedCount === 0 || !$zip->addFromString($marker, $markerContent)
        || !PackageArchivePermissions::apply($zip, $marker, false)) {
        fwrite(STDERR, "[ERROR] No se pudo registrar el cifrado del paquete.\n");
        exit(1);
    }
    if ($secret !== null) $hashes[$marker] = hash('sha256', $markerContent);
}

if ($secret !== null) {
    ksort($hashes);
    // Same canonical payload as IntegrityService and bin/integrity-sign.php.
    $payload = ['files' => $hashes, 'version' => $version];
    $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;
    $payload['signature'] = base64_encode(sodium_crypto_sign_detached(json_encode($payload, $flags), $secret));
    sodium_memzero($secret);
    $manifestPath = 'storage/security/release-manifest.json';
    if (!$zip->addFromString($manifestPath, json_encode($payload, $flags | JSON_PRETTY_PRINT))
        || !PackageArchivePermissions::apply($zip, $manifestPath, false)) {
        fwrite(STDERR, "[ERROR] No se pudo añadir el manifiesto firmado.\n");
        exit(1);
    }
}

/** Validate the signature and the bytes actually stored in the completed ZIP. */
function verifyReleaseZip(string $zipPath, string $publicKey, string $version): bool
{
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) return false;
    try {
        $manifest = json_decode((string) $zip->getFromName('storage/security/release-manifest.json'), true);
        $public = base64_decode($publicKey, true);
        $sig = base64_decode((string) ($manifest['signature'] ?? ''), true);
        $files = $manifest['files'] ?? null;
        if ($public === false || $sig === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES
            || !is_array($files) || ($manifest['version'] ?? null) !== $version) {
            return false;
        }
        ksort($files);
        $signed = json_encode(['files' => $files, 'version' => $version], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (!sodium_crypto_sign_verify_detached($sig, $signed, $public)) return false;
        foreach ($files as $path => $hash) {
            $resource = $zip->getStream($path);
            if ($resource === false) return false;
            $digest = hash_init('sha256');
            $read = hash_update_stream($digest, $resource);
            fclose($resource);
            if ($read === false || !hash_equals($hash, hash_final($digest))) return false;
        }
        return true;
    } finally {
        $zip->close();
    }
}

foreach ($ensureEmptyDirs as $dir) {
    if (isset($addedDirectories[$dir])) continue;
    if (!$zip->addEmptyDir($dir) || !PackageArchivePermissions::apply($zip, $dir, true)) {
        fwrite(STDERR, "[ERROR] No se pudo asegurar el directorio $dir en el paquete.\n");
        exit(1);
    }
    $addedDirectories[$dir] = true;
}
$zipCreated = $zip->close()
    && ($publicKey === '' || verifyReleaseZip($zipTemp, $publicKey, $version))
    && chmod($zipTemp, 0644)
    && rename($zipTemp, $zipPath);

// Restaura las dependencias de dev (PHPUnit, etc.) para que el checkout local
// quede como estaba antes de empaquetar.
if ($composerBin !== null) {
    passthru($composerBin . ' install --optimize-autoloader --no-interaction -d ' . escapeshellarg($root), $restoreExit);
    if ($restoreExit !== 0) {
        fwrite(STDERR, "[AVISO] El paquete se generó OK, pero falló restaurar las deps de dev en vendor/. Corré `composer install` manualmente.\n");
    }
}

if (!$zipCreated) {
    fwrite(STDERR, "[ERROR] No se pudo guardar $zipPath.\n");
    exit(1);
}

$latestTemp = tempnam($distDir, '.eolo-cms-');
if ($latestTemp === false || !copy($zipPath, $latestTemp) || !rename($latestTemp, $latestZip)) {
    if ($latestTemp !== false) {
        @unlink($latestTemp);
    }
    fwrite(STDERR, "[ERROR] No se pudo actualizar $latestZip.\n");
    exit(1);
}
chmod($latestZip, fileperms($zipPath) & 0777);

echo "Paquetes generados: $zipPath y $latestZip ($fileCount archivos)\n";
exit(0);
