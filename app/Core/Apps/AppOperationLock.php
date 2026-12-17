<?php
declare(strict_types=1);

namespace App\Core\Apps;

use RuntimeException;

/** Cross-request lock shared by lifecycle and signed-package operations. */
final class AppOperationLock
{
    public static function acquire(string $slug, ?string $root = null)
    {
        if (!preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug)) throw new RuntimeException('Slug inválido.');
        $base = $root ?? (defined('APPROOT') ? APPROOT : dirname(__DIR__, 4));
        $root = rtrim(realpath($base) ?: $base, '/\\');
        $dir = $root . '/storage/app-locks';
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('No se pudo preparar el bloqueo de Apps.');
        $real = realpath($dir);
        if (is_link($dir) || $real === false || !str_starts_with($real . DIRECTORY_SEPARATOR, $root . DIRECTORY_SEPARATOR)) throw new RuntimeException('El directorio de bloqueo está fuera del CMS.');
        $file = $dir . '/' . $slug . '.lock';
        if (is_link($file)) throw new RuntimeException('El bloqueo no puede ser un enlace.');
        $handle = fopen($file, 'c');
        if (!$handle || !flock($handle, LOCK_EX | LOCK_NB)) {
            if (is_resource($handle)) fclose($handle);
            throw new RuntimeException('Ya hay una operación en curso para esta App.');
        }
        return $handle;
    }

    public static function release($handle): void
    {
        if (is_resource($handle)) { flock($handle, LOCK_UN); fclose($handle); }
    }
}
