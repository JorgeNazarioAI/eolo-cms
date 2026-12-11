<?php
namespace App\Apps\EoloWhatsApp;

/**
 * Defaults + sanitisation for the WhatsApp button config. Ports and extends the
 * core's prepareWhatsapp() with the new options (style, greeting/pre-chat,
 * schedule, visibility). Everything that reaches the frontend passes through
 * sanitize() so the renderer can trust its input.
 */
final class WhatsAppSettings
{
    public const POSITIONS = ['left', 'center', 'right'];
    public const SHOW_MODES = ['all', 'include', 'exclude'];
    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
    public const FREQS_TZ_DEFAULT = 'America/Caracas';

    /** @return array<string,mixed> The full default config. */
    public static function defaults(): array
    {
        return [
            'enabled'          => false,
            'number'           => '',
            'message'          => 'Hola, me gustaría obtener más información.',
            'button_text'      => '',

            'position'         => 'right',
            'offset_bottom'    => 30,
            'offset_side'      => 30,
            'color'            => '#25d366',
            'icon_size'        => 65,
            'avatar_url'       => '',
            'pulse'            => true,

            'greeting_enabled' => true,
            'greeting_text'    => '👋 ¿Hablamos por WhatsApp?',
            'greeting_delay'   => 3,
            'prechat_enabled'  => true,
            'agent_name'       => 'Atención',
            'agent_role'       => 'Normalmente responde en minutos',
            'agent_avatar'     => '',

            'schedule_enabled' => false,
            'timezone'         => self::FREQS_TZ_DEFAULT,
            'hours'            => [
                'mon' => ['09:00-18:00'], 'tue' => ['09:00-18:00'], 'wed' => ['09:00-18:00'],
                'thu' => ['09:00-18:00'], 'fri' => ['09:00-18:00'], 'sat' => [], 'sun' => [],
            ],
            'offline_hide'     => false,
            'offline_message'  => 'Estamos fuera de horario, te respondemos mañana.',

            'show_mode'        => 'all',
            'paths'            => [],
            'show_desktop'     => true,
            'show_mobile'      => true,

            'appearance_delay' => 0,
        ];
    }

    /**
     * Merge raw stored settings (object|array|null) over the defaults and
     * coerce every field to a safe, typed value.
     *
     * @param mixed $raw
     * @return array<string,mixed>
     */
    public static function sanitize($raw): array
    {
        $in = self::toArray($raw);
        $d  = self::defaults();

        $clampInt = static fn($v, $min, $max, $def) => max($min, min($max, (int) ($v ?? $def)));
        $bool     = static function ($v): bool {
            return $v === true || $v === 1 || $v === '1' || $v === 'on' || $v === 'true';
        };
        $hex      = static fn($v, $fb) => (is_string($v) && preg_match('/^#[0-9A-Fa-f]{3,8}$/', $v)) ? $v : $fb;
        $str      = static fn($v, $fb = '') => is_string($v) ? trim($v) : $fb;

        $position = in_array($in['position'] ?? '', self::POSITIONS, true) ? $in['position'] : $d['position'];
        $showMode = in_array($in['show_mode'] ?? '', self::SHOW_MODES, true) ? $in['show_mode'] : $d['show_mode'];

        // Timezone — validate against PHP's known list, else fall back.
        $tz = $str($in['timezone'] ?? '', $d['timezone']);
        if (!in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
            $tz = $d['timezone'];
        }

        return [
            'enabled'          => $bool($in['enabled'] ?? false),
            'number'           => preg_replace('/\D+/', '', (string) ($in['number'] ?? '')),
            'message'          => $str($in['message'] ?? null, $d['message']),
            'button_text'      => $str($in['button_text'] ?? null),

            'position'         => $position,
            'offset_bottom'    => $clampInt($in['offset_bottom'] ?? null, 0, 200, $d['offset_bottom']),
            'offset_side'      => $clampInt($in['offset_side'] ?? null, 0, 200, $d['offset_side']),
            'color'            => $hex($in['color'] ?? null, $d['color']),
            'icon_size'        => $clampInt($in['icon_size'] ?? null, 40, 100, $d['icon_size']),
            'avatar_url'       => self::safeUrl($in['avatar_url'] ?? ''),
            'pulse'            => $bool($in['pulse'] ?? true),

            'greeting_enabled' => $bool($in['greeting_enabled'] ?? true),
            'greeting_text'    => $str($in['greeting_text'] ?? null, $d['greeting_text']),
            'greeting_delay'   => $clampInt($in['greeting_delay'] ?? null, 0, 120, $d['greeting_delay']),
            'prechat_enabled'  => $bool($in['prechat_enabled'] ?? true),
            'agent_name'       => $str($in['agent_name'] ?? null, $d['agent_name']),
            'agent_role'       => $str($in['agent_role'] ?? null, $d['agent_role']),
            'agent_avatar'     => self::safeUrl($in['agent_avatar'] ?? ''),

            'schedule_enabled' => $bool($in['schedule_enabled'] ?? false),
            'timezone'         => $tz,
            'hours'            => self::sanitizeHours($in['hours'] ?? null, $d['hours']),
            'offline_hide'     => $bool($in['offline_hide'] ?? false),
            'offline_message'  => $str($in['offline_message'] ?? null, $d['offline_message']),

            'show_mode'        => $showMode,
            'paths'            => self::sanitizePaths($in['paths'] ?? []),
            'show_desktop'     => $bool($in['show_desktop'] ?? true),
            'show_mobile'      => $bool($in['show_mobile'] ?? true),

            'appearance_delay' => $clampInt($in['appearance_delay'] ?? null, 0, 60, $d['appearance_delay']),
        ];
    }

    /** Build the wa.me deep-link from a sanitized config. */
    public static function waUrl(array $cfg): string
    {
        return 'https://wa.me/' . $cfg['number'] . '?text=' . urlencode($cfg['message'] ?: 'Hola');
    }

    // ── Internals ────────────────────────────────────────────────────────

    /** @param mixed $raw @return array<string,mixed> */
    private static function toArray($raw): array
    {
        if (is_object($raw)) return json_decode(json_encode($raw), true) ?: [];
        if (is_array($raw))  return $raw;
        return [];
    }

    private static function safeUrl($v): string
    {
        $v = is_string($v) ? trim($v) : '';
        if ($v === '') return '';
        // Allow absolute http(s) URLs or site-relative paths.
        if (preg_match('#^https?://#i', $v) || str_starts_with($v, '/')) return $v;
        return '';
    }

    /**
     * Normalise weekly hours into {day: ["HH:MM-HH:MM", ...]}. Accepts the raw
     * form whether it arrives as a textarea string per day or an array.
     *
     * @param mixed $raw
     * @param array<string,array<int,string>> $def
     * @return array<string,array<int,string>>
     */
    private static function sanitizeHours($raw, array $def): array
    {
        if (!is_array($raw) && !is_object($raw)) return $def;
        $raw = self::toArray($raw);
        $out = [];
        foreach (self::DAYS as $day) {
            $ranges = $raw[$day] ?? [];
            if (is_string($ranges)) {
                // "09:00-13:00, 15:00-18:00" or newline-separated
                $ranges = preg_split('/[,\n]+/', $ranges) ?: [];
            }
            if (!is_array($ranges)) $ranges = [];
            $clean = [];
            foreach ($ranges as $r) {
                $r = trim((string) $r);
                if (preg_match('/^([01]\d|2[0-3]):[0-5]\d-([01]\d|2[0-3]):[0-5]\d$/', $r)) {
                    $clean[] = $r;
                }
            }
            $out[$day] = $clean;
        }
        return $out;
    }

    /**
     * Visibility paths — one per line, trimmed of slashes, deduped.
     * @param mixed $raw
     * @return array<int,string>
     */
    private static function sanitizePaths($raw): array
    {
        if (is_string($raw)) $raw = preg_split('/[\r\n]+/', $raw) ?: [];
        if (!is_array($raw)) return [];
        $out = [];
        foreach ($raw as $p) {
            $p = trim(trim((string) $p), '/');
            if ($p !== '' && !in_array($p, $out, true)) $out[] = $p;
        }
        return $out;
    }
}
