<?php
declare(strict_types=1);

namespace App\Services;

final class MobileLogo
{
    public const DEFAULTS = [
        'mobile_logo_mode' => 'inherit',
        'mobile_logo_max_width' => 160,
        'mobile_logo_max_height' => 40,
    ];
    public const IMAGES = ['site_logo_dark_mobile', 'site_logo_light_mobile'];

    public static function errors(array $input): array
    {
        $errors = [];
        if (array_key_exists('mobile_logo_mode', $input) && !in_array($input['mobile_logo_mode'], ['inherit', 'resize', 'compact'], true)) {
            $errors['mobile_logo_mode'] = 'Selecciona un modo de logo móvil válido.';
        }
        foreach (['mobile_logo_max_width' => [80, 320, 'ancho'], 'mobile_logo_max_height' => [16, 64, 'alto']] as $key => [$min, $max, $label]) {
            if (!array_key_exists($key, $input)) continue;
            $value = $input[$key];
            if ((!is_string($value) && !is_int($value)) || !ctype_digit((string) $value) || (int) $value < $min || (int) $value > $max) {
                $errors[$key] = "El $label máximo debe ser un entero entre $min y $max px.";
            }
        }
        return $errors;
    }

    public static function settings(array $stored): array
    {
        $valid = array_replace(self::DEFAULTS, array_diff_key(array_intersect_key($stored, self::DEFAULTS), self::errors($stored)));
        $valid['mobile_logo_max_width'] = (int) $valid['mobile_logo_max_width'];
        $valid['mobile_logo_max_height'] = (int) $valid['mobile_logo_max_height'];
        return $valid;
    }
}
