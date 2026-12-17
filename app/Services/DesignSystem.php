<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Safe, backwards-compatible global design tokens for layout primitives.
 * Values are selected from finite sets before they reach the CSS root block.
 */
final class DesignSystem
{
    public const KEY = 'brand_design_tokens';

    public const DEFAULTS = [
        'content_width' => '1200px',
        'content_width_wide' => '1440px',
        'section_gap_desktop' => '120px',
        'section_gap_tablet' => '80px',
        'section_gap_mobile' => '60px',
        'card_padding' => '32px',
        'radius_sm' => '4px',
        'radius_md' => '8px',
        'radius_lg' => '14px',
        'shadow_level' => 'soft',
    ];

    private const ALLOWED = [
        'content_width' => ['960px', '1080px', '1200px', '1280px', '1440px'],
        'content_width_wide' => ['1200px', '1280px', '1440px', '1600px'],
        'section_gap_desktop' => ['48px', '64px', '80px', '96px', '120px', '144px'],
        'section_gap_tablet' => ['32px', '48px', '64px', '80px', '96px'],
        'section_gap_mobile' => ['24px', '32px', '40px', '48px', '60px', '72px'],
        'card_padding' => ['16px', '20px', '24px', '28px', '32px', '40px'],
        'radius_sm' => ['0px', '4px', '6px', '8px'],
        'radius_md' => ['0px', '6px', '8px', '12px', '16px'],
        'radius_lg' => ['0px', '8px', '12px', '14px', '20px', '24px'],
        'shadow_level' => ['none', 'soft', 'raised'],
    ];

    public static function sanitize(mixed $input): array
    {
        $values = is_object($input) ? get_object_vars($input) : (is_array($input) ? $input : []);
        $clean = self::DEFAULTS;
        foreach (self::ALLOWED as $key => $allowed) {
            if (isset($values[$key]) && is_string($values[$key]) && in_array($values[$key], $allowed, true)) {
                $clean[$key] = $values[$key];
            }
        }
        return $clean;
    }

    public static function load(\App\Models\SettingsModel $settings): array
    {
        return self::sanitize($settings->get(self::KEY));
    }

    /** Emit only trusted values and stable custom property names. */
    public static function cssVariables(mixed $input): array
    {
        $tokens = self::sanitize($input);
        $shadow = match ($tokens['shadow_level']) {
            'none' => 'none',
            'raised' => '0 12px 30px rgba(0, 0, 0, 0.12)',
            default => '0 4px 12px rgba(0, 0, 0, 0.05)',
        };
        return [
            '--container-width' => $tokens['content_width'],
            '--container-width-wide' => $tokens['content_width_wide'],
            '--section-gap-desktop' => $tokens['section_gap_desktop'],
            '--section-gap-tablet' => $tokens['section_gap_tablet'],
            '--section-gap-mobile' => $tokens['section_gap_mobile'],
            '--card-padding' => $tokens['card_padding'],
            '--radius-sm' => $tokens['radius_sm'],
            '--radius-md' => $tokens['radius_md'],
            '--radius-lg' => $tokens['radius_lg'],
            '--shadow-soft' => $shadow,
        ];
    }
}
