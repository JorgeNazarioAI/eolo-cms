<?php
declare(strict_types=1);

namespace App\Core;

final class CmsVersion
{
    /** The version of the source tree and the packages built from it. */
    public static function release(): string
    {
        return trim((string) file_get_contents(dirname(__DIR__) . '/VERSION'));
    }

    /** Existing installs keep the last successfully installed version in config.php. */
    public static function installed(): string
    {
        return defined('CMS_VERSION') && CMS_VERSION !== '' ? (string) CMS_VERSION : self::release();
    }

    public static function isValid(mixed $version): bool
    {
        return is_string($version)
            && preg_match('/^\d+\.\d+(?:\.\d+(?:-RC[1-9]\d*)?)?$/iD', $version) === 1;
    }

    public static function compare(string $left, string $right): int
    {
        // Historic releases such as 2.5 use two components. Treat them as
        // stable releases so 2.6 and 2.6.0 both sort above 2.6.0-RC1.
        $normalize = static fn (string $version): string => preg_match('/^\d+\.\d+$/D', $version)
            ? $version . '.0'
            : $version;
        return version_compare($normalize($left), $normalize($right));
    }
}
