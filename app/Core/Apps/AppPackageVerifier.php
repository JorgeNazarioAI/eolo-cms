<?php
declare(strict_types=1);

namespace App\Core\Apps;

use App\Core\CmsVersion;
use RuntimeException;
use ZipArchive;

/** Verifies a signed App catalog and package bytes before any PHP is loaded. */
final class AppPackageVerifier
{
    public const MAX_CATALOG_BYTES = 1_048_576;
    public const MAX_PACKAGE_BYTES = 33_554_432;
    public const MAX_UNPACKED_BYTES = 67_108_864;
    public const MAX_FILE_BYTES = 16_777_216;
    public const MAX_FILES = 1000;

    private string $root;
    private ?string $catalogKey;
    /** @var array<string,string> */
    private array $installedApps;
    private string $cmsVersion;
    private string $phpVersion;

    public function __construct(?string $root = null, ?string $catalogPublicKey = null, array $installedApps = [], ?string $cmsVersion = null, ?string $phpVersion = null)
    {
        $base = $root ?? (defined('APPROOT') ? APPROOT : dirname(__DIR__, 4));
        $this->root = rtrim(realpath($base) ?: $base, '/\\');
        $configured = $catalogPublicKey ?? (defined('CMS_APP_CATALOG_PUBLIC_KEY') ? (string) CMS_APP_CATALOG_PUBLIC_KEY : '');
        $raw = extension_loaded('sodium') ? base64_decode(trim($configured), true) : false;
        $this->catalogKey = $raw !== false && strlen($raw) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES ? $raw : null;
        $this->installedApps = $installedApps;
        $this->cmsVersion = $cmsVersion ?? CmsVersion::installed();
        $this->phpVersion = $phpVersion ?? PHP_VERSION;
    }

    public function catalogPath(): string
    {
        return $this->root . '/storage/app-catalog/catalog.json';
    }

    /** @return array{payload:array<string,mixed>,raw:string} */
    public function readCatalog(?string $path = null): array
    {
        if ($this->catalogKey === null) {
            throw new RuntimeException('No hay una clave pública válida para el catálogo de Apps.');
        }
        $path ??= $this->catalogPath();
        if (is_link($path) || !is_file($path) || filesize($path) > self::MAX_CATALOG_BYTES) {
            throw new RuntimeException('El catálogo no existe o supera el tamaño permitido.');
        }
        $envelope = json_decode((string) file_get_contents($path), true);
        if (!is_array($envelope) || !is_string($envelope['payload'] ?? null) || !is_string($envelope['signature'] ?? null)) {
            throw new RuntimeException('El sobre del catálogo no tiene el formato esperado.');
        }
        $raw = base64_decode($envelope['payload'], true);
        $signature = base64_decode($envelope['signature'], true);
        if ($raw === false || strlen($raw) > self::MAX_CATALOG_BYTES || $signature === false
            || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
            || !sodium_crypto_sign_verify_detached($signature, $raw, $this->catalogKey)) {
            throw new RuntimeException('La firma del catálogo no es válida.');
        }
        $payload = json_decode($raw, true);
        if (!is_array($payload) || ($payload['schema'] ?? null) !== 1 || !is_array($payload['releases'] ?? null)) {
            throw new RuntimeException('El catálogo firmado tiene un esquema incompatible.');
        }
        if (!is_int($payload['catalog_version'] ?? null) || $payload['catalog_version'] < 1 || count($payload['releases']) > 2000) {
            throw new RuntimeException('La versión o el tamaño del catálogo no son válidos.');
        }
        $seen = [];
        foreach ($payload['releases'] as $entry) {
            if (!is_array($entry) || !preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', (string) ($entry['slug'] ?? ''))
                || !preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+(?:-[A-Za-z0-9.-]+)?\z/', (string) ($entry['version'] ?? ''))
                || !in_array($entry['status'] ?? '', ['approved', 'revoked', 'withdrawn'], true)
                || !is_array($entry['requires'] ?? null) || !is_string($entry['name'] ?? null) || !is_string($entry['editor'] ?? null)) {
                throw new RuntimeException('Una entrada del catálogo está mal formada.');
            }
            $key = $entry['slug'] . '@' . $entry['version'];
            if (isset($seen[$key])) throw new RuntimeException('El catálogo repite una versión de App.');
            $seen[$key] = true;
        }
        return ['payload' => $payload, 'raw' => $raw];
    }

    /** @return array<string,mixed> */
    public function release(string $slug, string $version, ?string $catalogPath = null): array
    {
        if (!preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug) || !preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+(?:-[A-Za-z0-9.-]+)?\z/', $version)) {
            throw new RuntimeException('Identificador o versión de App inválidos.');
        }
        $catalog = $this->readCatalog($catalogPath)['payload'];
        foreach ($catalog['releases'] as $release) {
            if (!is_array($release) || ($release['slug'] ?? null) !== $slug || ($release['version'] ?? null) !== $version) continue;
            if (($release['status'] ?? '') !== 'approved') throw new RuntimeException('La versión no está aprobada o fue retirada del catálogo.');
            $this->assertRequirements($release);
            $release['_catalog_version'] = $catalog['catalog_version'];
            return $release;
        }
        throw new RuntimeException('La versión solicitada no figura en el catálogo firmado.');
    }

    /** Validate catalog signature, package signature, every ZIP entry and app manifests. */
    public function verifyPackage(string $slug, string $version, ?string $catalogPath = null): array
    {
        $release = $this->release($slug, $version, $catalogPath);
        $hash = strtolower((string) ($release['sha256'] ?? ''));
        if (!preg_match('/\A[a-f0-9]{64}\z/', $hash)) throw new RuntimeException('El catálogo no contiene un SHA-256 válido.');
        $signature = base64_decode((string) ($release['package_signature'] ?? ''), true);
        $publisherKey = base64_decode((string) ($release['publisher_key'] ?? ''), true);
        $message = "eolo-app-package-v1\n" . $hash;
        if ($signature === false || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
            || $publisherKey === false || strlen($publisherKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            || !sodium_crypto_sign_verify_detached($signature, $message, $publisherKey)) {
            throw new RuntimeException('La firma del paquete o la clave del editor no son válidas.');
        }
        $package = $this->root . '/storage/app-catalog/packages/' . $hash . '.zip';
        if (is_link($package) || !is_file($package) || filesize($package) > self::MAX_PACKAGE_BYTES) {
            throw new RuntimeException('El paquete no existe o excede el límite de tamaño.');
        }
        $actual = hash_file('sha256', $package);
        if (!is_string($actual) || !hash_equals($hash, $actual)) throw new RuntimeException('El hash del paquete no coincide con el catálogo.');
        $manifest = $this->inspectArchive($package, $release);
        return ['release' => $release, 'package' => $package, 'sha256' => $actual, 'manifest' => $manifest];
    }

    /** Verify first, then extract using streams into a fresh directory under protected storage. */
    public function stage(string $slug, string $version, ?string $catalogPath = null): array
    {
        $verified = $this->verifyPackage($slug, $version, $catalogPath);
        $base = $this->root . '/storage/app-staging';
        $this->ensurePrivateDirectory($base);
        $target = $base . '/' . $slug . '-' . $version . '-' . bin2hex(random_bytes(6));
        if (!mkdir($target, 0700)) throw new RuntimeException('No se pudo crear el área temporal de la App.');
        try {
            $zip = new ZipArchive();
            if ($zip->open($verified['package'], ZipArchive::RDONLY) !== true) throw new RuntimeException('No se pudo abrir el paquete verificado.');
            foreach ($verified['manifest']['files'] as $relative => $_digest) {
                $dir = dirname($target . '/' . $relative);
                $this->mkdirInside($target, $dir);
                $stream = $zip->getStream($relative);
                if (!is_resource($stream)) throw new RuntimeException('No se pudo leer un archivo del paquete.');
                $out = fopen($target . '/' . $relative, 'xb');
                if (!is_resource($out)) { fclose($stream); throw new RuntimeException('No se pudo guardar un archivo temporal.'); }
                $copied = stream_copy_to_stream($stream, $out, self::MAX_FILE_BYTES + 1);
                fclose($stream); fclose($out);
                if (!is_int($copied) || $copied > self::MAX_FILE_BYTES
                    || !hash_equals($_digest, (string) @hash_file('sha256', $target . '/' . $relative))) {
                    throw new RuntimeException('El archivo cambió mientras se preparaba el staging.');
                }
            }
            $zip->close();
            return $verified + ['stage' => $target];
        } catch (\Throwable $error) {
            $this->removeTree($target);
            throw $error;
        }
    }

    /** @return array{slug:string,version:string,files:array<string,string>} */
    private function inspectArchive(string $package, array $release): array
    {
        $zip = new ZipArchive();
        if ($zip->open($package, ZipArchive::RDONLY) !== true) throw new RuntimeException('El paquete no es un ZIP válido.');
        try {
            if ($zip->numFiles < 2 || $zip->numFiles > self::MAX_FILES + 1) throw new RuntimeException('El paquete contiene una cantidad de archivos no permitida.');
            $meta = null; $seen = []; $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = $zip->getNameIndex($i);
                if (!is_array($stat) || !is_string($name) || $name === '' || str_contains($name, "\0")
                    || str_contains($name, '\\') || str_starts_with($name, '/') || preg_match('/\A[A-Za-z]:/', $name)) {
                    throw new RuntimeException('El paquete contiene una ruta no permitida.');
                }
                if (str_ends_with($name, '/')) continue;
                $parts = explode('/', $name);
                if (in_array('..', $parts, true) || in_array('.', $parts, true) || isset($seen[$name])) throw new RuntimeException('El paquete contiene rutas duplicadas o recorridos.');
                $seen[$name] = true;
                if (!$zip->getExternalAttributesIndex($i, $os, $attributes)
                    || ($os === ZipArchive::OPSYS_UNIX && (($attributes >> 16) & 0170000) !== 0100000)) {
                    throw new RuntimeException('El paquete contiene un enlace o tipo de archivo especial.');
                }
                $size = (int) ($stat['size'] ?? -1); $compressed = (int) ($stat['comp_size'] ?? -1);
                if ($size < 0 || $compressed < 0 || $size > self::MAX_FILE_BYTES || ($size > 1_048_576 && $compressed > 0 && $size / $compressed > 200)) {
                    throw new RuntimeException('Un archivo del paquete excede los límites permitidos.');
                }
                $total += $size;
                if ($total > self::MAX_UNPACKED_BYTES) throw new RuntimeException('El contenido descomprimido excede el límite permitido.');
                if ($name === 'eolo-app-package.json') {
                    $raw = $zip->getFromIndex($i);
                    $meta = is_string($raw) ? json_decode($raw, true) : null;
                }
            }
            if (!is_array($meta) || ($meta['schema'] ?? null) !== 1 || ($meta['slug'] ?? '') !== ($release['slug'] ?? '')
                || ($meta['version'] ?? '') !== ($release['version'] ?? '') || !is_array($meta['files'] ?? null)) {
                throw new RuntimeException('El manifiesto interno del paquete es inválido o no coincide con el catálogo.');
            }
            $metaRequirements = $meta['requires'] ?? null;
            $releaseRequirements = $release['requires'] ?? null;
            if (!is_array($metaRequirements) || !is_array($releaseRequirements)) throw new RuntimeException('Faltan requisitos firmados del paquete.');
            foreach ($releaseRequirements as $key => $value) {
                if (($metaRequirements[$key] ?? null) !== $value) throw new RuntimeException('Los requisitos internos no coinciden con el catálogo firmado.');
            }
            if (count($metaRequirements) !== count($releaseRequirements)) throw new RuntimeException('Los requisitos internos no coinciden con el catálogo firmado.');
            $files = [];
            foreach ($meta['files'] as $name => $digest) {
                if (!is_string($name) || $name === 'eolo-app-package.json' || !isset($seen[$name])
                    || !is_string($digest) || !preg_match('/\A[a-f0-9]{64}\z/', $digest)) throw new RuntimeException('La lista de integridad interna no coincide con el ZIP.');
                $raw = $zip->getFromName($name);
                if (!is_string($raw) || !hash_equals($digest, hash('sha256', $raw))) throw new RuntimeException('Un archivo interno no coincide con su hash.');
                $files[$name] = $digest;
            }
            if (count($files) !== count($seen) - 1 || !isset($files['app.json'])) throw new RuntimeException('El manifiesto no cubre todos los archivos del paquete.');
            $app = json_decode((string) $zip->getFromName('app.json'), true);
            if (!is_array($app) || ($app['slug'] ?? '') !== $release['slug'] || ($app['version'] ?? '') !== $release['version']
                || ($app['name'] ?? '') !== ($release['name'] ?? null) || ($app['author'] ?? '') !== ($release['editor'] ?? null)
                || !preg_match('/\AApp\\\\Apps\\\\[A-Za-z0-9_\\\\]+\z/', (string) ($app['entry'] ?? ''))) {
                throw new RuntimeException('app.json no coincide con la identidad aprobada.');
            }
            if (($app['requires']['cms'] ?? null) !== ($release['requires']['cms'] ?? null)) throw new RuntimeException('El requisito CMS de app.json no coincide con el catálogo.');
            return ['slug' => $release['slug'], 'version' => $release['version'], 'files' => $files];
        } finally {
            $zip->close();
        }
    }

    private function assertRequirements(array $release): void
    {
        $requirements = $release['requires'] ?? [];
        if (!is_array($requirements)) throw new RuntimeException('Requisitos del catálogo inválidos.');
        foreach (['cms' => $this->cmsVersion, 'php' => $this->phpVersion] as $key => $current) {
            $constraint = $requirements[$key] ?? null;
            if (!is_string($constraint) || !$this->satisfiesVersion($current, $constraint, $key === 'cms')) {
                throw new RuntimeException('La App requiere una versión incompatible de ' . strtoupper($key) . '.');
            }
        }
        foreach (($requirements['extensions'] ?? []) as $extension) {
            if (!is_string($extension) || !extension_loaded($extension)) throw new RuntimeException('Falta una extensión de PHP requerida por la App.');
        }
        $dependencies = $requirements['apps'] ?? [];
        if (!is_array($dependencies)) throw new RuntimeException('Dependencias de Apps inválidas.');
        foreach ($dependencies as $slug => $constraint) {
            if (!is_string($slug) || !preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug)
                || !is_string($constraint) || !isset($this->installedApps[$slug])
                || !$this->satisfiesVersion($this->installedApps[$slug], $constraint, false)) {
                throw new RuntimeException('Falta una App compatible requerida por el paquete.');
            }
        }
    }

    private function satisfiesVersion(string $current, string $constraint, bool $cms): bool
    {
        $constraint = trim($constraint);
        if ($constraint === '' || $constraint === '*') return true;
        if (!preg_match('/\A(>=|<=|>|<|=)?\s*([0-9]+\.[0-9]+\.[0-9]+(?:-[A-Za-z0-9.-]+)?)\z/', $constraint, $match)) return false;
        $valid = $cms ? CmsVersion::isValid($current) : (bool) preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+(?:-[A-Za-z0-9.-]+)?\z/', $current);
        if (!$valid) return false;
        $comparison = $cms ? CmsVersion::compare($current, $match[2]) : version_compare($current, $match[2]);
        return match ($match[1] ?? '') {
            '>' => $comparison > 0,
            '>=' => $comparison >= 0,
            '<' => $comparison < 0,
            '<=' => $comparison <= 0,
            '=' => $comparison === 0,
            default => $comparison === 0,
        };
    }

    private function ensurePrivateDirectory(string $path): void
    {
        if (is_link($path)) throw new RuntimeException('El directorio temporal de Apps no puede ser un enlace.');
        if (!is_dir($path) && !mkdir($path, 0700, true) && !is_dir($path)) throw new RuntimeException('No se pudo preparar el almacenamiento temporal.');
        $real = realpath($path);
        if ($real === false || !str_starts_with($real . DIRECTORY_SEPARATOR, $this->root . DIRECTORY_SEPARATOR)) throw new RuntimeException('El almacenamiento temporal está fuera del CMS.');
    }

    private function mkdirInside(string $root, string $dir): void
    {
        $rootReal = realpath($root);
        if ($rootReal === false || ($dir !== $rootReal && !str_starts_with($dir, $rootReal . DIRECTORY_SEPARATOR))) throw new RuntimeException('Ruta de extracción fuera de staging.');
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('No se pudo crear un directorio de staging.');
    }

    private function removeTree(string $path): void
    {
        if (!is_dir($path) || is_link($path)) return;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $item) $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        @rmdir($path);
    }
}
