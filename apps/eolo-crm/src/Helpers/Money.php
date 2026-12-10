<?php
namespace App\Apps\EoloCrm\Helpers;

/**
 * Formato de moneda configurable para el CRM (Fase premium).
 *
 * Catálogo de divisas soportadas con su símbolo, posición y separadores.
 * El código de divisa se guarda en los settings de la App (apps.settings).
 */
final class Money
{
    /** @var array<string,array{label:string,symbol:string,position:string,dec:string,thou:string}> */
    public const CURRENCIES = [
        'EUR' => ['label' => 'Euro (€)',        'symbol' => '€',  'position' => 'after',  'dec' => ',', 'thou' => '.'],
        'USD' => ['label' => 'Dólares ($)',     'symbol' => '$',  'position' => 'before', 'dec' => '.', 'thou' => ','],
        'PEN' => ['label' => 'Soles (S/)',      'symbol' => 'S/', 'position' => 'before', 'dec' => '.', 'thou' => ','],
    ];

    public const DEFAULT = 'EUR';

    /** Normaliza un código a uno soportado (o 'CUSTOM'). */
    public static function normalize(?string $code): string
    {
        $code = strtoupper((string) $code);
        if ($code === 'CUSTOM') {
            return 'CUSTOM';
        }
        return isset(self::CURRENCIES[$code]) ? $code : self::DEFAULT;
    }

    /** Metadatos de una divisa de catálogo (siempre válidos). */
    public static function meta(?string $code): array
    {
        $code = self::normalize($code);
        if ($code === 'CUSTOM') {
            $code = self::DEFAULT; // sin config custom, cae al default
        }
        return ['code' => $code] + self::CURRENCIES[$code];
    }

    /**
     * Resuelve los settings de la App a un meta completo, incluyendo decimales
     * y soporte de divisa personalizada (CUSTOM). Siempre devuelve algo válido.
     *
     * @param array|object|null $settings
     * @return array{code:string,label:string,symbol:string,position:string,dec:string,thou:string,decimals:int}
     */
    public static function resolve($settings): array
    {
        $s = is_object($settings) ? (array) $settings : (is_array($settings) ? $settings : []);
        $code = self::normalize($s['currency'] ?? null);
        $decimals = max(0, min(2, (int) ($s['decimals'] ?? 0)));

        if ($code === 'CUSTOM') {
            $c = (array) ($s['custom'] ?? []);
            $symbol = trim((string) ($c['symbol'] ?? '')) ?: '$';
            return [
                'code'     => 'CUSTOM',
                'label'    => 'Personalizado',
                'symbol'   => $symbol,
                'position' => (($c['position'] ?? 'after') === 'before') ? 'before' : 'after',
                'dec'      => (string) ($c['dec'] ?? ','),
                'thou'     => (string) ($c['thou'] ?? '.'),
                'decimals' => $decimals,
            ];
        }

        $m = self::meta($code);
        $m['decimals'] = $decimals;
        return $m;
    }

    /**
     * Formatea un importe. Acepta un meta (de resolve/meta) o un código.
     * Ej: 1234.5 → "1.234,50 €" / "$1,234.50".
     */
    public static function format($amount, $meta, ?int $decimals = null): string
    {
        if (!is_array($meta)) {
            $meta = self::meta($meta);
        }
        $dec = $decimals ?? ($meta['decimals'] ?? 0);
        $num = number_format((float) $amount, $dec, $meta['dec'] ?? ',', $meta['thou'] ?? '.');
        return ($meta['position'] ?? 'after') === 'before'
            ? $meta['symbol'] . ($meta['symbol'] === 'S/' ? ' ' : '') . $num
            : $num . ' ' . ($meta['symbol'] ?? '€');
    }
}
