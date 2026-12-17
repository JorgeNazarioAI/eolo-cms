<?php
declare(strict_types=1);

namespace App\Services;

use DomainException;
use RuntimeException;

final class FooterLogo
{
    public const DESKTOP_WIDTH = 280;
    public const MOBILE_WIDTH = 220;
    public const MIN_WIDTH = 16;
    public const MAX_WIDTH = 1200;
    public const MODES = ['main', 'custom', 'none'];

    public static function settings(array $stored): array
    {
        $path = $stored['path'] ?? '';
        $path = is_string($path) && preg_match(
            '~^/uploads/settings/(?:footer_logo_[a-f0-9]{24}\.(?:png|webp|jpe?g)|footer-svg/footer_logo_[a-f0-9]{24}\.svg)$~D',
            $path
        ) ? $path : '';
        $mode = $stored['mode'] ?? 'main';

        return [
            'mode' => in_array($mode, self::MODES, true) && ($mode !== 'custom' || $path !== '') ? $mode : 'main',
            'path' => $path,
            'name' => $path !== '' && is_string($stored['name'] ?? null) ? $stored['name'] : basename($path),
            'desktop_width' => self::width($stored['desktop_width'] ?? null) ?? self::DESKTOP_WIDTH,
            'mobile_width' => self::width($stored['mobile_width'] ?? null) ?? self::MOBILE_WIDTH,
        ];
    }

    public static function width(mixed $value): ?int
    {
        if (!is_int($value) && !is_string($value)) {
            return null;
        }
        $width = filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => self::MIN_WIDTH, 'max_range' => self::MAX_WIDTH],
        ]);
        return $width === false ? null : $width;
    }

    public static function store(array $upload, string $bytes, string $root): string
    {
        $ext = strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION));
        // A dedicated directory lets existing branding SVG policy files stay intact.
        $prefix = '/uploads/settings/' . ($ext === 'svg' ? 'footer-svg/' : '');
        $directory = $root . $prefix;
        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('Could not create the footer logo directory.');
        }
        if ($ext === 'svg' && !is_file($directory . '.htaccess')
            && !@copy(APPROOT . '/config/branding-svg.htaccess', $directory . '.htaccess')) {
            throw new RuntimeException('Could not install the brand SVG policy.');
        }
        $path = $prefix . 'footer_logo_' . bin2hex(random_bytes(12)) . '.' . $ext;
        if (@file_put_contents($root . $path, $bytes) !== strlen($bytes)) {
            @unlink($root . $path);
            throw new RuntimeException('Could not write the footer logo.');
        }
        return $path;
    }

    public static function read(array $upload): string
    {
        if (!is_string($upload['name'] ?? null) || !is_string($upload['tmp_name'] ?? null)) {
            throw new DomainException('Selecciona un solo archivo de imagen.');
        }
        return BrandImageUpload::read('footer_logo', $upload);
    }
}
