<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\BrandingPresenter;
use App\Models\SettingsModel;
use DomainException;

final class BrandColorLibrary
{
    public const KEY = 'brand_color_library';
    public const ROLES = [
        'background_color' => 'Fondo',
        'title_color' => 'Título',
        'body_color' => 'Descripción',
        'link_color' => 'Enlace',
        'button_bg_color' => 'Fondo de botón',
        'button_text_color' => 'Texto de botón',
    ];
    public const SECTION_FIELDS = ['background_color', 'title_color', 'body_color'];

    public static function load(SettingsModel $settings): array
    {
        return self::fromStorage($settings->get(self::KEY));
    }

    public static function fromStorage(mixed $data): array
    {
        try {
            return self::normalize($data ?? []);
        } catch (DomainException) {
            return ['colors' => [], 'palettes' => [], 'assignments' => []];
        }
    }

    public static function validId(mixed $id): bool
    {
        return is_string($id) && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $id) === 1;
    }

    public static function color(array $library, string $id): ?array
    {
        foreach ($library['colors'] ?? [] as $color) {
            if ($color['id'] === $id) return $color;
        }
        return null;
    }

    public static function globalOptions(): array
    {
        $options = [];
        foreach (BrandingPresenter::groups() as $group) {
            foreach ($group['tokens'] as $token) {
                if (array_key_exists($token['key'], BrandingPresenter::DEFAULTS)) {
                    $options[$token['key']] = $group['label'] . ' · ' . $token['label'];
                }
            }
        }
        return $options;
    }

    public static function normalize(mixed $data): array
    {
        $data = self::map($data);
        $colors = [];
        foreach (self::map($data['colors'] ?? []) as $row) {
            $row = self::map($row);
            $id = $row['id'] ?? null;
            $hex = $row['hex'] ?? null;
            if (!self::validId($id) || isset($colors[$id])) {
                throw new DomainException('La biblioteca contiene un identificador de color inválido o duplicado.');
            }
            if (!is_string($hex) || !preg_match('/\A#[0-9a-f]{6}\z/i', $hex)) {
                throw new DomainException('Introduce colores hexadecimales con el formato #RRGGBB.');
            }
            $colors[$id] = [
                'id' => $id, 'name' => self::name($row['name'] ?? null),
                'hex' => strtolower($hex), 'archived' => ($row['archived'] ?? false) === true,
            ];
        }
        $palettes = [];
        foreach (self::map($data['palettes'] ?? []) as $row) {
            $row = self::map($row);
            $id = $row['id'] ?? null;
            if (!self::validId($id) || isset($palettes[$id])) {
                throw new DomainException('La biblioteca contiene un identificador de paleta inválido o duplicado.');
            }
            $roles = self::references($row['roles'] ?? [], self::ROLES, $colors);
            $palettes[$id] = ['id' => $id, 'name' => self::name($row['name'] ?? null), 'roles' => $roles];
        }
        $assignments = self::references($data['assignments'] ?? [], self::globalOptions(), $colors);
        return ['colors' => array_values($colors), 'palettes' => array_values($palettes), 'assignments' => $assignments];
    }

    public static function validateUpdate(array $previous, array $next): void
    {
        $colors = array_column($next['colors'], null, 'id');
        foreach ($previous['colors'] as $color) {
            $updated = $colors[$color['id']] ?? null;
            if (!$updated) {
                throw new DomainException('Archiva el color para conservar los lugares donde ya se usa.');
            }
            if ($updated['archived'] && $updated['hex'] !== $color['hex']) {
                throw new DomainException('Para cambiar el valor de un color archivado, actívalo primero.');
            }
        }

        self::rejectNewArchived($next['assignments'], $previous['assignments'], $colors);
        $oldPalettes = array_column($previous['palettes'], 'roles', 'id');
        foreach ($next['palettes'] as $palette) {
            self::rejectNewArchived($palette['roles'], $oldPalettes[$palette['id']] ?? [], $colors);
        }
    }

    public static function version(array $library): string
    {
        return hash('sha256', json_encode($library, JSON_THROW_ON_ERROR));
    }

    /** Existing IDs and assignments take precedence when importing into an existing site. */
    public static function merge(array $current, array $imported): array
    {
        return [
            'colors' => array_values(array_column($current['colors'], null, 'id') + array_column($imported['colors'], null, 'id')),
            'palettes' => array_values(array_column($current['palettes'], null, 'id') + array_column($imported['palettes'], null, 'id')),
            'assignments' => $current['assignments'] + $imported['assignments'],
        ];
    }

    public static function applyAssignments(array $palette, array $library): array
    {
        $colors = array_column($library['colors'], 'hex', 'id');
        foreach ($library['assignments'] as $token => $id) {
            if (isset($palette[$token], $colors[$id])) $palette[$token] = $colors[$id];
        }
        return $palette;
    }

    /** Refresh the portable hexadecimal snapshot without dropping the link. */
    public static function sectionFallbacks(string $json, array $library): string
    {
        $settings = json_decode($json, true);
        if (!is_array($settings) || !is_array($settings['color_refs'] ?? null)) return $json;

        $colors = array_column($library['colors'], 'hex', 'id');
        foreach (self::SECTION_FIELDS as $field) {
            $id = $settings['color_refs'][$field] ?? null;
            if (self::validId($id) && isset($colors[$id])) $settings[$field] = $colors[$id];
        }
        return json_encode($settings, JSON_THROW_ON_ERROR);
    }

    private static function name(mixed $name): string
    {
        if (!is_string($name) || trim($name) === '' || mb_strlen(trim($name)) > 64) {
            throw new DomainException('Cada color y paleta necesita un nombre de hasta 64 caracteres.');
        }
        return trim($name);
    }

    private static function map(mixed $data): array
    {
        if (!is_array($data) && !is_object($data)) {
            throw new DomainException('La estructura de la biblioteca de colores no es válida.');
        }
        return (array) $data;
    }

    private static function references(mixed $data, array $keys, array $colors): array
    {
        $references = [];
        foreach (self::map($data) as $key => $id) {
            if (!array_key_exists($key, $keys) || !self::validId($id) || !isset($colors[$id])) {
                throw new DomainException('Hay una asignación de color que ya no está disponible.');
            }
            $references[$key] = $id;
        }
        return $references;
    }

    private static function rejectNewArchived(array $next, array $previous, array $colors): void
    {
        foreach ($next as $key => $id) {
            if ($colors[$id]['archived'] && ($previous[$key] ?? null) !== $id) {
                throw new DomainException('Selecciona un color activo para las nuevas asignaciones.');
            }
        }
    }
}
