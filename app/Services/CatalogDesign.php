<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\SettingsModel;

final class CatalogDesign
{
    public const DEFAULTS = [
        'columns_mobile' => 1,
        'columns_tablet' => 2,
        'columns_desktop' => 3,
        'ratio' => '1/1',
        'fit' => 'contain',
        'gap' => 'medium',
        'density' => 'normal',
        'radius' => '12',
    ];
    public const CHOICES = [
        'columns_mobile' => ['1' => '1 columna', '2' => '2 columnas'],
        'columns_tablet' => ['1' => '1 columna', '2' => '2 columnas', '3' => '3 columnas'],
        'columns_desktop' => ['2' => '2 columnas', '3' => '3 columnas', '4' => '4 columnas'],
        'ratio' => ['1/1' => 'Cuadrada · 1:1', '4/3' => 'Horizontal · 4:3', '3/4' => 'Vertical · 3:4'],
        'fit' => ['contain' => 'Mostrar completa', 'cover' => 'Llenar con recorte'],
        'gap' => ['small' => 'Pequeña · 12 px', 'medium' => 'Media · 24 px', 'large' => 'Amplia · 36 px'],
        'density' => ['compact' => 'Compacta', 'normal' => 'Normal', 'spacious' => 'Amplia'],
        'radius' => ['0' => 'Rectas', '8' => 'Suaves · 8 px', '12' => 'Redondeadas · 12 px', '20' => 'Redondeadas · 20 px'],
    ];

    public static function apply(array $overrides, array $base): array
    {
        $inherit = array_key_exists('inherit_catalog_design', $overrides)
            ? !empty($overrides['inherit_catalog_design'])
            : !array_intersect_key($overrides, self::DEFAULTS);
        if ($inherit) $overrides = array_diff_key($overrides, self::DEFAULTS);
        return array_replace($base, $overrides, ['inherit_catalog_design'=>$inherit]);
    }

    public static function errors(array $input): array
    {
        $errors = [];
        foreach (self::CHOICES as $key => $choices) {
            if (array_key_exists($key, $input) && (!is_scalar($input[$key]) || !array_key_exists((string) $input[$key], $choices))) {
                $errors[$key] = 'Selecciona una de las opciones disponibles.';
            }
        }
        return $errors;
    }

    public static function load(?SettingsModel $settings = null): array
    {
        $stored = (array) ($settings ?? new SettingsModel())->get('catalog_design');
        return array_replace(self::DEFAULTS, array_diff_key(array_intersect_key($stored, self::DEFAULTS), self::errors($stored)));
    }
}
