<?php
declare(strict_types=1);

/**
 * Applies predictable safe POSIX permissions to ZIP entries.
 * All files are data interpreted by PHP/Apache, so executable bits are not
 * needed in the archive. Directories stay traversable and readable by Apache.
 */
final class PackageArchivePermissions
{
    public static function apply(ZipArchive $archive, string $path, bool $directory): bool
    {
        $name = $directory ? rtrim($path, '/') . '/' : $path;
        $mode = $directory ? (0040000 | 0755) : (0100000 | 0644);
        return $archive->setExternalAttributesName(
            $name,
            ZipArchive::OPSYS_UNIX,
            $mode << 16
        );
    }
}
