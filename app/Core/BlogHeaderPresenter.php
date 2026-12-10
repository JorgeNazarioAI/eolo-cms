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
declare(strict_types=1);

namespace App\Core;

use App\Models\MediaModel;

/**
 * Blog hero header configuration — sanitizer + presenter + CSS builder.
 *
 * The settings table stores user-edited values under the JSON key
 * `blog_settings.header`. This class is the only place that knows how to
 * turn raw POST input into a render-ready shape:
 *
 *   sanitize($raw)   → validated array (every key always present)
 *   present($san)    → resolves image_media_id → image_url, computes
 *                      auto text color when needed
 *   renderCss($pres) → produces the CSS rules consumed by the public
 *                      template's <style nonce="…"> block
 *
 * Centralizing this here means the public template stays mechanical
 * (just <header class="blog-hero">) and CSP isn't relaxed for inline
 * style= attributes carrying user input.
 */
final class BlogHeaderPresenter
{
    public const DEFAULTS = [
        'title'           => 'Nuestro Blog',
        'subtitle'        => 'Noticias, artículos y novedades.',
        'bg_type'         => 'gradient',
        'bg_color'        => '#1e293b',
        'gradient_start'  => '#1e293b',
        'gradient_end'    => '#d4752f',
        'gradient_angle'  => 135,
        'image_media_id'  => null,
        'text_color'      => 'auto',     // 'auto' | hex
        'padding'         => 80,
        'align'           => 'center',
        'overlay_opacity' => 0.45,       // only applied with bg_type=image
        'animation'       => 'fade',     // none | fade | slideUp
    ];

    private const BG_TYPES   = ['gradient', 'color', 'image'];
    private const ALIGNS     = ['left', 'center'];
    private const ANIMATIONS = ['none', 'fade', 'slideUp'];
    private const HEX_RE     = '/^#([0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})$/';

    /** Convert any raw input (array | stdClass | null) into a complete, safe map. */
    public static function sanitize(mixed $input): array
    {
        $in = is_object($input) ? get_object_vars($input) : (is_array($input) ? $input : []);
        $out = self::DEFAULTS;

        // Text — trim + cap. Empty falls back to default so the public title
        // never collapses to "" mid-page.
        $title = trim((string) ($in['title'] ?? ''));
        $out['title'] = $title !== '' ? mb_substr($title, 0, 120) : self::DEFAULTS['title'];

        $subtitle = trim((string) ($in['subtitle'] ?? ''));
        $out['subtitle'] = $subtitle !== '' ? mb_substr($subtitle, 0, 200) : self::DEFAULTS['subtitle'];

        // bg_type enum
        $bgType = (string) ($in['bg_type'] ?? self::DEFAULTS['bg_type']);
        $out['bg_type'] = in_array($bgType, self::BG_TYPES, true) ? $bgType : self::DEFAULTS['bg_type'];

        // Hex colors — keep whatever validates, else default.
        $out['bg_color']       = self::sanitizeHex($in['bg_color']       ?? null, self::DEFAULTS['bg_color']);
        $out['gradient_start'] = self::sanitizeHex($in['gradient_start'] ?? null, self::DEFAULTS['gradient_start']);
        $out['gradient_end']   = self::sanitizeHex($in['gradient_end']   ?? null, self::DEFAULTS['gradient_end']);

        // text_color: 'auto' or hex. Anything else → auto.
        $tc = (string) ($in['text_color'] ?? 'auto');
        if ($tc === 'auto' || $tc === '') {
            $out['text_color'] = 'auto';
        } elseif (preg_match(self::HEX_RE, $tc)) {
            $out['text_color'] = $tc;
        } else {
            $out['text_color'] = 'auto';
        }

        // Angle — clamp to [0, 360] then mod for safety.
        $angle = (int) ($in['gradient_angle'] ?? self::DEFAULTS['gradient_angle']);
        $out['gradient_angle'] = (($angle % 360) + 360) % 360;

        // Padding — clamp 30–150.
        $pad = (int) ($in['padding'] ?? self::DEFAULTS['padding']);
        $out['padding'] = max(30, min(150, $pad));

        // Align enum
        $align = (string) ($in['align'] ?? self::DEFAULTS['align']);
        $out['align'] = in_array($align, self::ALIGNS, true) ? $align : self::DEFAULTS['align'];

        // Overlay opacity — float 0–0.8.
        $op = (float) ($in['overlay_opacity'] ?? self::DEFAULTS['overlay_opacity']);
        $out['overlay_opacity'] = max(0.0, min(0.8, $op));

        // Animation enum
        $anim = (string) ($in['animation'] ?? self::DEFAULTS['animation']);
        $out['animation'] = in_array($anim, self::ANIMATIONS, true) ? $anim : self::DEFAULTS['animation'];

        // image_media_id — int > 0 or null. Existence is verified in present()
        // (sanitize stays DB-free so it's safe to call from anywhere).
        $mid = $in['image_media_id'] ?? null;
        if ($mid === '' || $mid === null) {
            $out['image_media_id'] = null;
        } else {
            $mid = (int) $mid;
            $out['image_media_id'] = $mid > 0 ? $mid : null;
        }

        return $out;
    }

    /**
     * Resolves runtime fields:
     *   - image_url        (from image_media_id, or null if missing/wrong kind)
     *   - effective_text_color (resolves 'auto' to '#fff' or '#000')
     *
     * If bg_type='image' but the media is missing, falls back to 'gradient'
     * silently so the public page never breaks because the editor deleted a file.
     */
    public static function present(array $sanitized, ?MediaModel $mediaModel = null): array
    {
        $out = $sanitized;
        $out['image_url'] = null;

        if ($out['bg_type'] === 'image') {
            if (!empty($out['image_media_id'])) {
                $mm = $mediaModel ?? new MediaModel();
                $row = $mm->findById((int) $out['image_media_id']);
                if ($row && !empty($row->url)) {
                    $url = (string) $row->url;
                    $out['image_url'] = str_starts_with($url, 'http') ? $url : URLROOT . $url;
                }
            }
            if ($out['image_url'] === null) {
                // Missing image → graceful degradation to gradient.
                $out['bg_type'] = 'gradient';
            }
        }

        // Resolve auto text color from the *visible* background sample.
        // For images we can't sniff pixels server-side, so pick white (overlay
        // usually darkens the image enough that white reads).
        if ($out['text_color'] === 'auto') {
            $out['effective_text_color'] = match ($out['bg_type']) {
                'color'   => self::autoTextColor($out['bg_color']),
                'gradient'=> self::autoTextColor(self::averageHex($out['gradient_start'], $out['gradient_end'])),
                'image'   => '#ffffff',
                default   => '#ffffff',
            };
        } else {
            $out['effective_text_color'] = $out['text_color'];
        }

        return $out;
    }

    /** Build the `.blog-hero {…}` CSS block. Designed to live in a nonce'd <style>. */
    public static function renderCss(array $presented): string
    {
        $align = $presented['align'];
        $color = $presented['effective_text_color'];
        $pad   = (int) $presented['padding'];
        $padMobile = max(30, (int) round($pad / 1.5));

        $bg = match ($presented['bg_type']) {
            'image'    => "background-image: url('" . self::escapeCss($presented['image_url'] ?? '') . "');"
                        . "background-size: cover; background-position: center;",
            'color'    => 'background: ' . $presented['bg_color'] . ';',
            default    => sprintf(
                'background: linear-gradient(%ddeg, %s, %s);',
                (int) $presented['gradient_angle'],
                $presented['gradient_start'],
                $presented['gradient_end']
            ),
        };

        $css = ".blog-hero {"
             . "text-align: $align;"
             . "color: $color;"
             . "padding: {$pad}px 20px;"
             . "position: relative;"
             . "overflow: hidden;"
             . $bg
             . "}";

        // Overlay only for image backgrounds, and only when opacity > 0.
        if ($presented['bg_type'] === 'image' && $presented['overlay_opacity'] > 0) {
            $op = number_format((float) $presented['overlay_opacity'], 2, '.', '');
            $css .= ".blog-hero::before {"
                  . "content: ''; position: absolute; inset: 0;"
                  . "background: rgba(0,0,0,$op); pointer-events: none; z-index: 0;"
                  . "}";
            $css .= ".blog-hero > * { position: relative; z-index: 1; }";
        }

        $css .= "@media (max-width: 600px) {"
              . ".blog-hero { padding: {$padMobile}px 20px; }"
              . "}";

        return $css;
    }

    /** Relative-luminance contrast ratio (WCAG). Returns 1–21 or null on bad hex. */
    public static function contrastRatio(string $bgHex, string $fgHex): ?float
    {
        $bg = self::hexToRgb($bgHex);
        $fg = self::hexToRgb($fgHex);
        if ($bg === null || $fg === null) return null;
        $l1 = self::luminance($bg);
        $l2 = self::luminance($fg);
        $lighter = max($l1, $l2);
        $darker  = min($l1, $l2);
        return ($lighter + 0.05) / ($darker + 0.05);
    }

    /** Pick #000 or #fff based on relative luminance of $bgHex. */
    public static function autoTextColor(string $bgHex): string
    {
        $rgb = self::hexToRgb($bgHex);
        if ($rgb === null) return '#ffffff';
        return self::luminance($rgb) > 0.5 ? '#0f172a' : '#ffffff';
    }

    /** Average two hex colors channel-wise; used to estimate gradient midpoint. */
    public static function averageHex(string $a, string $b): string
    {
        $A = self::hexToRgb($a);
        $B = self::hexToRgb($b);
        if ($A === null || $B === null) return $a;
        return sprintf('#%02x%02x%02x',
            (int) (($A[0] + $B[0]) / 2),
            (int) (($A[1] + $B[1]) / 2),
            (int) (($A[2] + $B[2]) / 2)
        );
    }

    // ─── Private helpers ─────────────────────────────────────────────────

    private static function sanitizeHex(mixed $v, string $default): string
    {
        if (is_string($v) && preg_match(self::HEX_RE, $v)) return $v;
        return $default;
    }

    /** Strip anything that could break out of the url('…') context. */
    private static function escapeCss(string $v): string
    {
        // Allow only chars valid in URL paths + a few separators. The strict
        // /uploads/ prefix should already hold (media URLs are server-generated),
        // but defense-in-depth never hurts.
        return preg_replace('#[^A-Za-z0-9/_.\-~%:?&=+]#', '', $v) ?? '';
    }

    /** @return array{int,int,int}|null */
    private static function hexToRgb(string $hex): ?array
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        if (!preg_match('/^[0-9A-Fa-f]{6}$/', $hex)) return null;
        return [
            (int) hexdec(substr($hex, 0, 2)),
            (int) hexdec(substr($hex, 2, 2)),
            (int) hexdec(substr($hex, 4, 2)),
        ];
    }

    /** WCAG relative luminance from an RGB triplet. */
    private static function luminance(array $rgb): float
    {
        $linearize = static function (int $c): float {
            $v = $c / 255.0;
            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        };
        $r = $linearize($rgb[0]);
        $g = $linearize($rgb[1]);
        $b = $linearize($rgb[2]);
        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }
}
