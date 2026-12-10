<?php
declare(strict_types=1);

namespace App\Core;

/** Store one installation key outside every known public root. */
final class CryptoKeyStore
{
    /** @param list<string> $publicRoots Canonical web roots. */
    public static function load(string $appRoot, array $publicRoots, ?string $configuredDir): string
    {
        $appRoot = realpath($appRoot) ?: $appRoot;
        $publicRoots = array_map(static fn(string $root): string => realpath($root) ?: $root, $publicRoots);
        $legacyDir = $appRoot . '/storage/keys';
        $legacy = (realpath($legacyDir) ?: $legacyDir) . '/encryption.key';
        $directory = $configuredDir ?? self::defaultDirectory($appRoot, $publicRoots[0]);
        // Absolute on POSIX ("/…") or on Windows ("C:\…" / "C:/…").
        if (!str_starts_with($directory, '/') && !preg_match('~^[A-Za-z]:[\\\\/]~', $directory)) {
            throw new \RuntimeException('El directorio privado de cifrado debe ser una ruta absoluta.');
        }
        $directory = rtrim($directory, '/\\');
        $parent = realpath(dirname($directory));
        if ($parent === false || in_array(basename($directory), ['', '.', '..'], true) || is_link($directory)) {
            throw new \RuntimeException('El directorio padre de la clave debe existir y ser privado.');
        }
        // Canonical separators so the comparisons below also work on Windows.
        $directory = rtrim($parent, '/\\') . DIRECTORY_SEPARATOR . basename($directory);
        foreach ($publicRoots as $root) {
            $root = rtrim($root, '/\\');
            if ($directory === $root || str_starts_with($directory, $root . DIRECTORY_SEPARATOR)) {
                throw new \RuntimeException('Configura EOLO_ENCRYPTION_KEY_DIR fuera del directorio público.');
            }
        }

        if ((!is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory))
            || !self::setMode($directory, 0700)) {
            throw new \RuntimeException('No se pudo proteger el directorio privado de cifrado.');
        }

        $keyFile = $directory . '/encryption.key';
        $lockPath = $directory . '/encryption.lock';
        $lock = !is_link($lockPath) ? @fopen($lockPath, 'c') : false;
        if ($lock === false) throw new \RuntimeException('No se pudo abrir el bloqueo de la clave de cifrado.');
        try {
            if (!self::setMode($lockPath, 0600) || !flock($lock, LOCK_EX)) {
                throw new \RuntimeException('No se pudo bloquear la clave de cifrado.');
            }

            clearstatcache();
            $key = self::read($keyFile);
            $old = $keyFile !== $legacy ? self::read($legacy) : null;
            if ($key !== null && $old !== null && !hash_equals($key, $old)) {
                throw new \RuntimeException('Las claves de cifrado privada y anterior no coinciden.');
            }
            if ($key === null) {
                $key = $old ?? random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
                self::write($directory, $keyFile, $key);
            } elseif (!self::setMode($keyFile, 0600)) {
                throw new \RuntimeException('No se pudo proteger el archivo privado de cifrado.');
            }

            if ($old !== null && !@unlink($legacy)) {
                throw new \RuntimeException('La clave se guardó en privado, pero falta retirar el archivo anterior.');
            }
            return $key;
        } finally {
            fclose($lock);
        }
    }

    private static function defaultDirectory(string $appRoot, string $publicRoot): string
    {
        if ($appRoot !== $publicRoot && is_dir($appRoot . '/storage')) {
            return $appRoot . '/storage/keys';
        }

        $base = dirname($appRoot);
        // Shared-hosting subdirectories and MAMP projects remain below the
        // actual web root. Use the same private location from CLI and HTTP.
        // Walk up until the filesystem root: on Windows that is "C:\", not "/".
        for ($ancestor = $appRoot; ; $ancestor = dirname($ancestor)) {
            if (in_array(strtolower(basename($ancestor)), ['public_html', 'htdocs', 'httpdocs', 'www'], true)) {
                $base = dirname($ancestor);
            }
            if (dirname($ancestor) === $ancestor) break;
        }
        return rtrim($base, '/\\') . DIRECTORY_SEPARATOR . '.eolo-private-' . substr(hash('sha256', $appRoot), 0, 20);
    }

    private static function read(string $file): ?string
    {
        if (is_link($file)) throw new \RuntimeException('El archivo de cifrado debe ser un archivo regular.');
        if (!file_exists($file)) return null;
        $encoded = is_file($file) ? @file_get_contents($file, false, null, 0, 128) : false;
        $decoded = is_string($encoded) ? base64_decode(trim($encoded), true) : false;
        if ($decoded === false || strlen($decoded) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new \RuntimeException('No se pudo leer una clave de cifrado válida.');
        }
        return $decoded;
    }

    private static function write(string $directory, string $keyFile, string $key): void
    {
        $temp = tempnam($directory, '.key-');
        if ($temp === false) throw new \RuntimeException('No se pudo preparar el archivo privado de cifrado.');
        try {
            $encoded = base64_encode($key);
            $sameDir = realpath(dirname($temp)) === realpath($directory);
            $handle = $sameDir && self::setMode($temp, 0600) ? @fopen($temp, 'wb') : false;
            if ($handle === false) throw new \RuntimeException('No se pudo abrir el archivo privado de cifrado.');
            try {
                $written = fwrite($handle, $encoded) === strlen($encoded) && fflush($handle) && fsync($handle);
            } finally {
                fclose($handle);
            }
            if (!$written
                || !hash_equals($key, self::read($temp) ?? '')
                || !@rename($temp, $keyFile)) {
                throw new \RuntimeException('No se pudo guardar la clave de cifrado de forma segura.');
            }
        } finally {
            if (is_file($temp)) @unlink($temp);
        }
    }

    private static function setMode(string $path, int $mode): bool
    {
        clearstatcache(true, $path);
        $currentMode = @fileperms($path);
        return ($currentMode !== false && ($currentMode & 0777) === $mode) || @chmod($path, $mode);
    }
}
