<?php
declare(strict_types=1);

namespace App\Services;

final class HeaderLogoSize
{
    // Empty optional inputs inherit. Absence preserves legacy header sizing.
    public const LIMITS = [
        'logo_max_width' => [80, 640],
        'logo_tablet_height' => [16, 150],
        'logo_tablet_width' => [80, 480],
        'logo_scroll_height' => [16, 150],
    ];

    public static function parse(array $input): array
    {
        $values = [];
        foreach (self::LIMITS as $key => [$min, $max]) {
            if (!array_key_exists($key, $input)) continue;
            $value = $input[$key];
            if ($value === '' || $value === 0) {
                $values[$key] = 0;
                continue;
            }
            if ((!is_int($value) && !is_string($value)) || !ctype_digit((string) $value)
                || (int) $value < $min || (int) $value > $max) {
                throw new \InvalidArgumentException($key);
            }
            $values[$key] = (int) $value;
        }
        return $values;
    }
}
