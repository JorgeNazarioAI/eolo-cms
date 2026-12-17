<?php
namespace App\Apps\EoloConsent;

/**
 * Defaults + sanitisation for the cookie-consent config. Everything that
 * reaches the frontend (banner texts, colours, position and the analytics /
 * marketing tracking snippets) passes through sanitize() so the renderer can
 * trust its input.
 *
 * NOTE on the script fields: analytics_scripts / marketing_scripts hold raw
 * <script> snippets pasted by a SUPER_ADMIN (GA4, Meta Pixel, …). They are
 * stored verbatim and re-emitted on consent. This is XSS-by-design, scoped to
 * the Apps panel which is SUPER_ADMIN-only; we never echo them for any other
 * role and they are never run until the visitor opts in.
 */
final class ConsentSettings
{
    public const POSITIONS = ['left', 'right', 'center', 'full'];

    /** @return array<string,mixed> The full default config. */
    public static function defaults(): array
    {
        return [
            'enabled'            => true,

            // Banner copy
            'title'              => 'Usamos cookies 🍪',
            'message'            => 'Utilizamos cookies propias y de terceros para analizar el tráfico y personalizar el contenido. Puedes aceptarlas todas, rechazarlas o configurar tus preferencias.',
            'accept_label'       => 'Aceptar todo',
            'reject_label'       => 'Rechazar todo',
            'settings_label'     => 'Configurar',
            'save_label'         => 'Guardar preferencias',
            'policy_label'       => 'Política de privacidad',
            'policy_url'         => '',

            // Category descriptions
            'cat_necessary_desc' => 'Imprescindibles para el funcionamiento del sitio (sesión, seguridad). Siempre activas.',
            'cat_analytics_desc' => 'Nos ayudan a entender cómo se usa la web mediante estadísticas anónimas (ej. Google Analytics).',
            'cat_marketing_desc' => 'Se usan para mostrar publicidad relevante y medir campañas (ej. Meta Pixel).',

            // Appearance
            'position'           => 'right',
            'accent_color'       => '#4f46e5',   // buttons, links, toggle
            'btn_text_color'     => '#ffffff',   // text on the accent button
            'bg_color'           => '#11131f',   // banner background (glass)
            'bg_opacity'         => 86,          // 0–100, lets the blur show through
            'border_color'       => '#ffffff',   // frame ("marco")
            'border_opacity'     => 14,          // 0–100
            'title_color'        => '#eef0f7',
            'text_color'         => '#bcc1d4',

            // Conditional tracking snippets (raw <script> code)
            'analytics_scripts'  => '',
            'marketing_scripts'  => '',
            'measurement_mode'  => 'legacy',
            'ga4_enabled' => false,
            'ga4_id' => '',
            'pixel_enabled' => false,
            'pixel_id' => '',
        ];
    }

    /**
     * Coerce arbitrary stored/posted data into the canonical shape.
     *
     * @param mixed $raw
     * @return array<string,mixed>
     */
    public static function sanitize(mixed $raw): array
    {
        $d = self::defaults();
        // AppModel::getSettings() returns a stdClass (json_decode without assoc),
        // while the admin controller passes a plain array. Normalise both to an
        // array, otherwise the stored config would be silently dropped and the
        // banner would always fall back to defaults (position never reflected).
        if (is_object($raw)) {
            $raw = json_decode(json_encode($raw), true) ?: [];
        } elseif (!is_array($raw)) {
            $raw = [];
        }

        $str = static fn(string $k) => isset($raw[$k]) ? trim((string) $raw[$k]) : $d[$k];

        $position = $raw['position'] ?? $d['position'];
        if (!in_array($position, self::POSITIONS, true)) {
            $position = $d['position'];
        }

        // Hex colour with fallback to the default for that key.
        $hex = static function (string $k) use ($raw, $d): string {
            $v = (string) ($raw[$k] ?? $d[$k]);
            return preg_match('/^#[0-9a-fA-F]{3,8}$/', $v) ? $v : $d[$k];
        };
        // Opacity 0–100 clamped, default per key.
        $pct = static function (string $k) use ($raw, $d): int {
            $v = $raw[$k] ?? $d[$k];
            return max(0, min(100, (int) $v));
        };

        $mode = ($raw['measurement_mode'] ?? '') === 'central' ? 'central' : 'legacy';
        $ga4 = strtoupper(trim((string) ($raw['ga4_id'] ?? '')));
        if (!preg_match('/\AG-[A-Z0-9]{4,20}\z/', $ga4)) $ga4 = '';
        $pixel = trim((string) ($raw['pixel_id'] ?? ''));
        if (!preg_match('/\A[0-9]{6,20}\z/', $pixel)) $pixel = '';

        return [
            'enabled'            => self::boolish($raw['enabled'] ?? $d['enabled']),

            'title'              => $str('title'),
            'message'            => $str('message'),
            'accept_label'       => $str('accept_label'),
            'reject_label'       => $str('reject_label'),
            'settings_label'     => $str('settings_label'),
            'save_label'         => $str('save_label'),
            'policy_label'       => $str('policy_label'),
            'policy_url'         => $str('policy_url'),

            'cat_necessary_desc' => $str('cat_necessary_desc'),
            'cat_analytics_desc' => $str('cat_analytics_desc'),
            'cat_marketing_desc' => $str('cat_marketing_desc'),

            'position'           => $position,
            'accent_color'       => $hex('accent_color'),
            'btn_text_color'     => $hex('btn_text_color'),
            'bg_color'           => $hex('bg_color'),
            'bg_opacity'         => $pct('bg_opacity'),
            'border_color'       => $hex('border_color'),
            'border_opacity'     => $pct('border_opacity'),
            'title_color'        => $hex('title_color'),
            'text_color'         => $hex('text_color'),

            // Raw snippets: kept verbatim (no trim of inner content beyond edges).
            'analytics_scripts'  => isset($raw['analytics_scripts']) ? (string) $raw['analytics_scripts'] : $d['analytics_scripts'],
            'marketing_scripts'  => isset($raw['marketing_scripts']) ? (string) $raw['marketing_scripts'] : $d['marketing_scripts'],
            'measurement_mode' => $mode,
            'ga4_enabled' => self::boolish($raw['ga4_enabled'] ?? false),
            'ga4_id' => $ga4,
            'pixel_enabled' => self::boolish($raw['pixel_enabled'] ?? false),
            'pixel_id' => $pixel,
            'measurement_version' => max(0, (int) ($raw['measurement_version'] ?? 0)),
        ];
    }

    /** IDs chosen by the migration mode. Legacy SEO values remain untouched. */
    public static function effectiveMeasurement(array $cfg, mixed $legacySeo): array
    {
        $legacySeo = is_object($legacySeo) ? $legacySeo : (object) [];
        if (($cfg['measurement_mode'] ?? 'legacy') === 'central') {
            return [
                'ga4_id' => !empty($cfg['ga4_enabled']) ? (string) ($cfg['ga4_id'] ?? '') : '',
                'pixel_id' => !empty($cfg['pixel_enabled']) ? (string) ($cfg['pixel_id'] ?? '') : '',
                'source' => 'central',
            ];
        }
        $ga = (string) ($legacySeo->ga4_id ?? '');
        $pixel = (string) ($legacySeo->pixel_id ?? '');
        return [
            'ga4_id' => preg_match('/\AG-[A-Z0-9]{4,20}\z/', $ga) ? $ga : '',
            'pixel_id' => preg_match('/\A[0-9]{6,20}\z/', $pixel) ? $pixel : '',
            'source' => 'legacy',
        ];
    }

    /**
     * Convert a #rgb / #rrggbb hex string + an opacity (0–100) into a CSS
     * rgba() literal. Falls back to opaque white on a malformed colour.
     */
    public static function hexToRgba(string $hex, int $opacity): string
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        if (strlen($hex) < 6 || !ctype_xdigit(substr($hex, 0, 6))) {
            $r = $g = $b = 255;
        } else {
            $r = hexdec(substr($hex, 0, 2));
            $g = hexdec(substr($hex, 2, 2));
            $b = hexdec(substr($hex, 4, 2));
        }
        $a = round(max(0, min(100, $opacity)) / 100, 3);
        return "rgba($r,$g,$b,$a)";
    }

    private static function boolish(mixed $v): bool
    {
        if (is_bool($v)) return $v;
        if (is_string($v)) return !in_array(strtolower($v), ['', '0', 'false', 'off', 'no'], true);
        return (bool) $v;
    }
}
