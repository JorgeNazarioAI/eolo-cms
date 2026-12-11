<?php
/**
 * Eolo Web CMS — Sistema de Gestión de Contenidos Propietario
 *
 * @package    EoloWeb
 * @author     Eolo Hosting <soporte@eolohosting.com>
 * @copyright  Copyright (c) 2026 Eolo Hosting (https://eolohosting.com)
 * @license    Licencia Comercial Eolo Hosting. Todos los derechos reservados.
 *
 * Queda prohibida la reproducción, copia, distribución, modificación, reventa
 * o explotación no autorizada de este código fuente o sus partes, por cualquier
 * medio, sin el consentimiento expreso y por escrito de Eolo Hosting.
 */
namespace App\Core;

/**
 * Local-SEO business profile, stored under the `seo_local` settings key.
 *
 * Drives the LocalBusiness JSON-LD on the public site and the "SEO Local"
 * admin form. sanitize() is the single chokepoint (write time + read time),
 * so the schema layer and the editor always agree on shape.
 */
class SeoLocal
{
    /** Whitelisted schema.org business subtypes offered in the editor. */
    public const BUSINESS_TYPES = [
        'LocalBusiness', 'MedicalBusiness', 'Plumber', 'Electrician',
        'HomeAndConstructionBusiness', 'ProfessionalService', 'Store',
        'EducationalOrganization', 'Restaurant',
    ];

    /** @var array<string,string> full keyset with safe defaults */
    public const DEFAULTS = [
        'enabled'       => '0',
        'name'          => '',
        'business_type' => 'LocalBusiness',
        'phone'         => '',
        'whatsapp'      => '',
        'email'         => '',
        'street'        => '',
        'city'          => '',
        'region'        => '',
        'postal_code'   => '',
        'country'       => '',
        'lat'           => '',
        'lng'           => '',
        'price_range'   => '',
        'opening_hours' => '',
        'maps_url'      => '',
        'gbp_url'       => '',
        'image'         => '',
    ];

    /**
     * Coerce raw input (array or stdClass) into the full, safe keyset.
     *
     * @param mixed $input
     * @return array<string,string>
     */
    public static function sanitize($input): array
    {
        $arr = is_object($input) ? get_object_vars($input) : (is_array($input) ? $input : []);
        $out = self::DEFAULTS;

        $out['enabled']       = !empty($arr['enabled']) ? '1' : '0';
        $out['business_type'] = in_array($arr['business_type'] ?? '', self::BUSINESS_TYPES, true)
            ? (string) $arr['business_type'] : 'LocalBusiness';

        foreach (['name', 'phone', 'whatsapp', 'street', 'city', 'region', 'postal_code',
                  'country', 'price_range', 'opening_hours', 'image'] as $k) {
            $out[$k] = self::text($arr[$k] ?? '', 200);
        }
        $out['email'] = self::text($arr['email'] ?? '', 200);

        // Geo: numeric strings within sane lat/lng ranges, else dropped.
        $out['lat'] = self::coord($arr['lat'] ?? '', 90);
        $out['lng'] = self::coord($arr['lng'] ?? '', 180);

        // URLs: keep only http(s).
        $out['maps_url'] = self::url($arr['maps_url'] ?? '');
        $out['gbp_url']  = self::url($arr['gbp_url'] ?? '');

        return $out;
    }

    /**
     * Map a sanitized config into SchemaBuilder::localBusiness() input.
     * Returns null when disabled or nameless.
     *
     * @param array<string,string> $cfg
     * @return array<string,mixed>|null
     */
    public static function toSchemaInput(array $cfg, string $baseUrl, ?string $imageAbs): ?array
    {
        if (($cfg['enabled'] ?? '0') !== '1' || ($cfg['name'] ?? '') === '') return null;
        return [
            'name' => $cfg['name'], 'url' => $baseUrl, 'business_type' => $cfg['business_type'],
            'phone' => $cfg['phone'], 'email' => $cfg['email'], 'image' => $imageAbs ?? '',
            'price_range' => $cfg['price_range'], 'street' => $cfg['street'], 'city' => $cfg['city'],
            'region' => $cfg['region'], 'postal_code' => $cfg['postal_code'], 'country' => $cfg['country'],
            'lat' => $cfg['lat'], 'lng' => $cfg['lng'], 'opening_hours' => $cfg['opening_hours'],
            'maps_url' => $cfg['maps_url'],
        ];
    }

    private static function text($v, int $max): string
    {
        $v = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', (string) $v) ?? '');
        return mb_substr($v, 0, $max);
    }

    private static function coord($v, float $bound): string
    {
        $v = trim((string) $v);
        if ($v === '' || !is_numeric($v)) return '';
        $f = (float) $v;
        return ($f >= -$bound && $f <= $bound) ? (string) $f : '';
    }

    private static function url($v): string
    {
        $v = trim((string) $v);
        return preg_match('#^https?://#i', $v) ? mb_substr($v, 0, 300) : '';
    }
}
