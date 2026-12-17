<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Core\Apps\AppPackageVerifier;

function appPackageUsage(): never
{
    fwrite(STDERR, "Uso\n  php bin/app-package.php build <apps/slug> <paquete.zip> [php-constraint]\n  EOLO_APP_SIGNING_SECRET_KEY=<base64> php bin/app-package.php sign <paquete.zip>\n  EOLO_APP_CATALOG_SECRET_KEY=<base64> php bin/app-package.php catalog-sign <payload.json> <catalog.json>\n");
    exit(2);
}

function appPackageKey(string $env, int $length): string
{
    $encoded = getenv($env);
    $key = is_string($encoded) ? base64_decode($encoded, true) : false;
    if ($key === false || strlen($key) !== $length) throw new RuntimeException("La variable {$env} no contiene una clave Base64 válida.");
    return $key;
}

$command = $argv[1] ?? '';
try {
    if ($command === 'build') {
        if ((count($argv) !== 4 && count($argv) !== 5) || !class_exists(\ZipArchive::class)) appPackageUsage();
        $source = realpath($argv[2]); $output = $argv[3];
        if ($source === false || !is_dir($source) || is_link($argv[2]) || file_exists($output) || str_starts_with(realpath(dirname($output)) ?: dirname($output), $source . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('Directorio de App o destino de paquete no permitido.');
        }
        $app = json_decode((string) file_get_contents($source . '/app.json'), true);
        if (!is_array($app) || ($app['slug'] ?? '') !== basename($source)
            || !preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', (string) ($app['slug'] ?? ''))
            || !preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+(?:-[A-Za-z0-9.-]+)?\z/', (string) ($app['version'] ?? ''))
            || !preg_match('/\AApp\\\\Apps\\\\[A-Za-z0-9_\\\\]+\z/', (string) ($app['entry'] ?? ''))
            || !is_array($app['requires'] ?? null) || !isset($app['requires']['cms'])) {
            throw new RuntimeException('app.json requiere slug, versión, clase de entrada y requisito CMS válidos.');
        }
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $item) {
            if ($item->isLink()) throw new RuntimeException('No se admiten enlaces simbólicos en el paquete.');
            if (!$item->isFile() || $item->getFilename() === '.DS_Store' || $item->getFilename() === 'eolo-app-package.json') continue;
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($item->getPathname(), strlen($source) + 1));
            if (str_starts_with($relative, '../') || str_contains($relative, '\\') || count($files) >= AppPackageVerifier::MAX_FILES) throw new RuntimeException('La lista de archivos del paquete supera los límites.');
            if ($item->getSize() > AppPackageVerifier::MAX_FILE_BYTES) throw new RuntimeException('Un archivo supera el tamaño individual permitido.');
            $files[$relative] = file_get_contents($item->getPathname());
        }
        if (!isset($files['app.json'])) throw new RuntimeException('Falta app.json.');
        $total = array_sum(array_map('strlen', $files));
        if ($total > AppPackageVerifier::MAX_UNPACKED_BYTES) throw new RuntimeException('El tamaño total del paquete supera el límite permitido.');
        ksort($files);
        $hashes = [];
        foreach ($files as $path => $contents) $hashes[$path] = hash('sha256', $contents);
        $requirements = ['cms' => (string) $app['requires']['cms'], 'php' => $argv[4] ?? '>=8.3.0', 'extensions' => []];
        if (!preg_match('/\A(?:>=|<=|>|<|=)?\s*[0-9]+\.[0-9]+\.[0-9]+(?:-[A-Za-z0-9.-]+)?\z/', $requirements['php'])) throw new RuntimeException('La restricción de PHP no es válida.');
        $meta = json_encode(['schema' => 1, 'slug' => $app['slug'], 'version' => $app['version'], 'requires' => $requirements, 'files' => $hashes], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $zip = new \ZipArchive();
        if ($zip->open($output, \ZipArchive::CREATE | \ZipArchive::EXCL) !== true) throw new RuntimeException('No se pudo crear el ZIP de salida.');
        foreach ($files as $path => $contents) $zip->addFromString($path, $contents);
        $zip->addFromString('eolo-app-package.json', $meta);
        if (!$zip->close()) throw new RuntimeException('No se pudo cerrar el paquete.');
        if (filesize($output) > AppPackageVerifier::MAX_PACKAGE_BYTES) { unlink($output); throw new RuntimeException('El paquete comprimido supera el límite permitido.'); }
        echo json_encode(['slug' => $app['slug'], 'version' => $app['version'], 'requires' => $requirements, 'sha256' => hash_file('sha256', $output), 'package' => $output], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
        exit(0);
    }

    if ($command === 'sign') {
        if (count($argv) !== 3 || !is_file($argv[2]) || is_link($argv[2])) appPackageUsage();
        $secret = appPackageKey('EOLO_APP_SIGNING_SECRET_KEY', SODIUM_CRYPTO_SIGN_SECRETKEYBYTES);
        $hash = hash_file('sha256', $argv[2]);
        $signature = sodium_crypto_sign_detached("eolo-app-package-v1\n" . $hash, $secret);
        echo json_encode(['sha256' => $hash, 'package_signature' => base64_encode($signature), 'publisher_key' => base64_encode(sodium_crypto_sign_publickey_from_secretkey($secret))], JSON_PRETTY_PRINT) . PHP_EOL;
        exit(0);
    }

    if ($command === 'catalog-sign') {
        if (count($argv) !== 4 || !is_file($argv[2]) || file_exists($argv[3]) || is_link($argv[2])) appPackageUsage();
        $secret = appPackageKey('EOLO_APP_CATALOG_SECRET_KEY', SODIUM_CRYPTO_SIGN_SECRETKEYBYTES);
        $payload = file_get_contents($argv[2]);
        if (!is_string($payload) || strlen($payload) > AppPackageVerifier::MAX_CATALOG_BYTES) throw new RuntimeException('El catálogo supera el límite de tamaño.');
        $decoded = json_decode($payload, true);
        if (!is_array($decoded) || ($decoded['schema'] ?? null) !== 1 || !is_int($decoded['catalog_version'] ?? null) || !is_array($decoded['releases'] ?? null)) {
            throw new RuntimeException('El payload del catálogo no tiene el esquema esperado.');
        }
        $envelope = json_encode(['payload' => base64_encode($payload), 'signature' => base64_encode(sodium_crypto_sign_detached($payload, $secret))], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        if (file_put_contents($argv[3], $envelope, LOCK_EX) !== strlen($envelope)) throw new RuntimeException('No se pudo escribir el catálogo firmado.');
        echo "Catálogo firmado. SHA-256 del payload " . hash('sha256', $payload) . PHP_EOL;
        exit(0);
    }

    appPackageUsage();
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
