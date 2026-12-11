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

namespace App\Services;

use App\Core\SectionPresenter;
use App\Models\MediaModel;

/**
 * Central sanitizer for the `theme_json` blob attached to custom_forms.
 *
 * Why a dedicated service:
 *   - The same payload is touched in three places (FormsController on save,
 *     FormSubmitController on render, SectionPresenter::presentCustomForm
 *     for embedded sections). Centralizing avoids drift.
 *   - Both belt (save) AND suspenders (render) — even if a value gets into
 *     the DB through a direct SQL touch, the renderer drops anything bad
 *     before it reaches Twig. The XSS-CSS class of bug is hard-stopped.
 *
 * Public surface is `sanitize(array $raw): array`. Inputs that fail
 * validation become their safe default (often null/'' so Twig's `|default`
 * picks the fallback).
 */
final class ThemeSanitizer
{
    public const ALLOWED_BACKGROUND_TYPES = ['color', 'image', 'video'];
    public const ALLOWED_HEADER_HEIGHTS   = ['small', 'medium', 'large', 'xlarge'];
    public const ALLOWED_TEXT_SIZES       = ['small', 'medium', 'large'];

    /**
     * Sanitize a raw theme array (typically right after json_decode or
     * straight from $_POST['theme']). Always returns the full keyset so
     * downstream renderers can rely on shape.
     */
    public static function sanitize(array $raw): array
    {
        return [
            'header_height'       => self::enumOr($raw['header_height']     ?? null, self::ALLOWED_HEADER_HEIGHTS, 'medium'),
            'background_type'     => self::enumOr($raw['background_type']   ?? null, self::ALLOWED_BACKGROUND_TYPES, 'color'),
            'background_color'    => self::hexOr($raw['background_color']   ?? null, '#f8fafc'),
            'text_color'          => self::hexOr($raw['text_color']         ?? null, '#1e293b'),
            'accent_color'        => self::hexOr($raw['accent_color']       ?? null, '#d4752f'),
            'background_media_id' => self::imageMediaId($raw['background_media_id'] ?? null),
            'video_url'           => self::videoUrlOrEmpty((string) ($raw['video_url'] ?? '')),
            // Independent visibility for the hero title and subtitle. Fall
            // back to the legacy joint `show_title` when the granular keys
            // are absent (older theme_json rows / older admin form posts),
            // otherwise default to visible.
            'show_header_title'       => isset($raw['show_header_title']) ? !empty($raw['show_header_title']) : (isset($raw['show_title']) ? !empty($raw['show_title']) : true),
            'show_header_subtitle'    => isset($raw['show_header_subtitle']) ? !empty($raw['show_header_subtitle']) : (isset($raw['show_title']) ? !empty($raw['show_title']) : true),
            // Legacy joint flag — still consumed by custom_form.twig and
            // forms/show.twig to decide whether the card body re-prints the
            // heading. Derived from the granular title toggle so those views
            // keep working without migration.
            'show_title'              => isset($raw['show_title']) ? !empty($raw['show_title']) : !empty($raw['show_header_title']),
            'custom_title'            => self::shortText((string) ($raw['custom_title']    ?? ''), 150),
            'custom_subtitle'         => self::shortText((string) ($raw['custom_subtitle'] ?? ''), 300),
            // Editor-controlled typography for the visual hero header.
            // Size = enum (whitelist). Color = strict hex or '' (meaning
            // "use theme.text_color as fallback" — the template handles it).
            'custom_title_size'       => self::enumOr($raw['custom_title_size']    ?? null, self::ALLOWED_TEXT_SIZES, 'medium'),
            'custom_subtitle_size'    => self::enumOr($raw['custom_subtitle_size'] ?? null, self::ALLOWED_TEXT_SIZES, 'medium'),
            'custom_title_color'      => self::hexOr($raw['custom_title_color']    ?? null, ''),
            'custom_subtitle_color'   => self::hexOr($raw['custom_subtitle_color'] ?? null, ''),
            'header_video_url'        => self::videoUrlOrEmpty((string) ($raw['header_video_url'] ?? '')),
        ];
    }

    /** Permissive hex validator — keeps SectionPresenter's contract. */
    public static function hexOr(mixed $value, string $fallback): string
    {
        if (is_string($value) && preg_match('/^#[0-9A-Fa-f]{3,8}$/', $value)) {
            return $value;
        }
        return $fallback;
    }

    /** Drop video URLs that don't parse as YouTube or Vimeo. */
    public static function videoUrlOrEmpty(string $url): string
    {
        $url = trim($url);
        if ($url === '') return '';
        if (SectionPresenter::parseYouTubeId($url) !== '') return $url;
        $vimeo = SectionPresenter::parseVimeo($url);
        if (!empty($vimeo['id'])) return $url;
        return '';
    }

    /**
     * Verify the media id points to an actual image row. Anything else
     * (PDF, missing, deleted) → null. We never want a non-image URL
     * landing in `background-image: url(...)`.
     */
    public static function imageMediaId(mixed $value): ?int
    {
        $id = (int) $value;
        if ($id <= 0) return null;
        try {
            $media = (new MediaModel())->findById($id);
        } catch (\Throwable $e) {
            return null;
        }
        if (!$media || empty($media->mime)) return null;
        return str_starts_with((string) $media->mime, 'image/') ? $id : null;
    }

    private static function enumOr(mixed $value, array $allowed, string $fallback): string
    {
        $value = is_string($value) ? trim($value) : '';
        return in_array($value, $allowed, true) ? $value : $fallback;
    }

    private static function shortText(string $value, int $maxLen): string
    {
        // Strip control chars — typical XSS payload signature for CSS
        // contexts. The HTML body context is covered by Twig's autoescape.
        $value = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $value) ?? '');
        return mb_substr($value, 0, $maxLen);
    }
}
