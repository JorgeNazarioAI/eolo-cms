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
 * Write-time schema validation for page-builder sections.
 *
 * The SectionPresenter already sanitizes every value at RENDER time (defense
 * in depth), but that only protects the public page — the raw garbage still
 * lands in the DB. This class blinds the database itself: it normalizes the
 * typed/enumerated settings before they are persisted, so a hand-crafted Fetch
 * request that sets e.g. blur_px=9999 or overlay_opacity="rm -rf" cannot store
 * an out-of-contract value.
 *
 * Design rules:
 *   - CONSERVATIVE: only keys that ARE present are touched. We never inject
 *     defaults the editor didn't send, because an absent key is a valid
 *     "use the CSS default" signal the presenter already honors.
 *   - Unknown keys pass through untouched. Section forms post many free-text
 *     content fields; whitelisting every one of them would be brittle.
 *   - Returns hard validation errors only for genuinely required content
 *     (e.g. a hero needs an H1). Everything else is normalized, not rejected.
 */
class SectionSchema
{
    public const CATALOG = [
        ['value' => 'hero',              'icon' => 'image',              'label' => 'Hero',                         'category' => 'clave',      'desc' => 'Portada de impacto con título, texto y fondo destacado.'],
        ['value' => 'two_column',        'icon' => 'columns',            'label' => 'Dos Columnas',                 'category' => 'estructura', 'desc' => 'Texto e imagen enfrentados (cultura, empresa, valores).'],
        ['value' => 'cards_grid',        'icon' => 'grid',               'label' => 'Grilla de Tarjetas',           'category' => 'galerias',   'desc' => 'Bloques con icono, título y texto para destacar pilares.'],
        ['value' => 'people_two_column', 'icon' => 'users',              'label' => 'Personas / Equipo',            'category' => 'clave',      'desc' => 'Presenta al equipo o capital humano en dos columnas.'],
        ['value' => 'cinematic_hero',    'icon' => 'sparkles',           'label' => 'Portada Animada',              'category' => 'clave',      'desc' => 'Portada premium con tipografía personalizable, textos con animación de entrada secuencial y botón CTA a medida.'],
        ['value' => 'hero_animated',     'icon' => 'sparkles',           'label' => 'Hero Animado',                 'category' => 'clave',      'desc' => 'Portada animada con fondo de imagen, tipografía personalizada, textos con animación y botón CTA editable.'],
        ['value' => 'news_grid',         'icon' => 'newspaper',          'label' => 'Entradas del Blog',            'category' => 'galerias',   'desc' => 'Muestra de forma automática las últimas entradas publicadas en el Blog.'],
        ['value' => 'logo_carousel',     'icon' => 'gallery-horizontal', 'label' => 'Carrusel de Logos',            'category' => 'galerias',   'desc' => 'Marquesina infinita de logos de marcas o clientes.'],
        ['value' => 'image_gallery',     'icon' => 'images',             'label' => 'Galería de Imágenes',          'category' => 'galerias',   'desc' => 'Grilla de fotos con lightbox a pantalla completa.'],
        ['value' => 'product_gallery',   'icon' => 'shopping-bag',       'label' => 'Galería de Productos',         'category' => 'galerias',   'desc' => 'Catálogo visual de productos con imagen, precio, moneda y características (sin carrito).'],
        ['value' => 'rich_content',      'icon' => 'code',               'label' => 'Contenido HTML',               'category' => 'contenido',  'desc' => 'Bloque libre de HTML para casos avanzados.'],
        ['value' => 'banner_cta',        'icon' => 'megaphone',          'label' => 'Banner / Llamado a la Acción', 'category' => 'clave',      'desc' => 'Franja de cierre con titular y botones de acción.'],
        ['value' => 'contact_form',      'icon' => 'mail',               'label' => 'Formulario de Contacto',       'category' => 'contenido',  'desc' => 'Formulario de contacto que envía por email.'],
        ['value' => 'custom_form',       'icon' => 'list-checks',        'label' => 'Formulario Personalizado',     'category' => 'contenido',  'desc' => 'Inserta un formulario creado en el constructor de forms.'],
        ['value' => 'accordion',         'icon' => 'list-collapse',      'label' => 'Acordeón / FAQ',               'category' => 'contenido',  'desc' => 'Preguntas y respuestas desplegables, con imagen lateral opcional.'],
    ];

    /** Historical template identifiers keep their stored value. */
    public const ALIASES = [
        'features_grid' => 'cards_grid',
        'gallery' => 'image_gallery',
        'testimonials' => 'cards_grid',
        'faq' => 'accordion',
        'rich_text' => 'rich_content',
    ];

    private const RIGHT_MEDIA_ALIASES = ['right_image_id', 'image_id'];

    public static function canonicalType(string $type): string
    {
        return self::ALIASES[$type] ?? $type;
    }

    public static function isOffered(string $type): bool
    {
        return in_array($type, array_column(self::CATALOG, 'value'), true);
    }

    public static function isKnown(string $type): bool
    {
        return self::isOffered(self::canonicalType($type)) || in_array($type, ['header', 'footer'], true);
    }

    public static function knownTypes(): array
    {
        return array_merge(array_column(self::CATALOG, 'value'), ['header', 'footer'], array_keys(self::ALIASES));
    }

    /** Only catalogue entries render as public blocks; header/footer remain layout elements. */
    public static function publicTemplates(): array
    {
        $templates = [];
        foreach (self::CATALOG as $entry) {
            $type = $entry['value'];
            $templates[$type] = 'sections/' . $type . '.twig';
        }
        return $templates;
    }

    public static function icon(string $type): string
    {
        foreach (self::CATALOG as $entry) {
            if ($entry['value'] === $type) return $entry['icon'];
        }
        return in_array($type, ['header', 'footer'], true) ? 'layout' : 'box';
    }

    /** Adapt legacy fields for display/editing without rewriting stored rows. */
    public static function displayContent(string $type, object $content): object
    {
        $view = clone $content;
        $canonical = self::canonicalType($type);
        if ($canonical === 'rich_content' && $type === 'rich_text') {
            $view->html ??= $view->body ?? $view->text ?? $view->content ?? '';
        }
        if ($canonical === 'image_gallery' && $type === 'gallery') {
            $view->images ??= $view->items ?? [];
        }
        if ($canonical === 'accordion' && $type === 'faq') {
            $view->items ??= $view->questions ?? [];
        }
        if ($canonical === 'cards_grid' && $type !== $canonical) {
            $view->cards ??= $view->items ?? $view->features ?? $view->testimonials ?? [];
        }

        if (in_array($canonical, ['hero', 'hero_animated', 'cinematic_hero', 'banner_cta'], true)) {
            $view->background_media_id ??= $view->background_image_id ?? $view->bg_image_id ?? null;
        }
        if ($canonical === 'hero') {
            $view->background_video_id ??= $view->video_id ?? null;
        }
        if (in_array($canonical, ['two_column', 'accordion'], true)) {
            foreach (self::RIGHT_MEDIA_ALIASES as $key) {
                $view->right_media_id ??= $view->$key ?? null;
            }
        }
        if ($canonical === 'people_two_column') {
            $view->left_media_id ??= $view->left_image_id ?? $view->image_id ?? null;
        }
        foreach (['images', 'cards', 'items', 'logos', 'products', 'overlays'] as $key) {
            if (!isset($view->$key) || !(is_array($view->$key) || is_object($view->$key))) continue;
            $view->$key = array_map(static function ($row) use ($type) {
                $item = is_string($row) ? (object) ['title' => $row] : (object) (array) $row;
                $item->media_id ??= $item->image_id ?? null;
                if ($type === 'gallery') $item->caption ??= $item->alt ?? $item->title ?? '';
                if ($type === 'faq') {
                    $item->question ??= $item->title ?? '';
                    $item->answer ??= $item->text ?? '';
                }
                if ($type === 'testimonials' || $type === 'features_grid') {
                    $item->title ??= $item->name ?? '';
                    $item->text ??= $item->quote ?? $item->description ?? '';
                }
                return $item;
            }, (array) $view->$key);
        }
        return $view;
    }

    /** @return array{0: array, 1: array, 2: array} [content, settings, errors] */
    public static function validateEdit(
        string $type,
        array $content,
        array $settings,
        array $storedContent,
        array $storedSettings,
    ): array {
        $canonical = self::canonicalType($type);
        $repeaters = [
            'cards' => ['title'],
            'menu_links' => ['label'],
            'items' => $canonical === 'accordion' ? ['question', 'answer'] : ['title'],
            'logos' => ['media_id'],
            'images' => ['media_id'],
            'overlays' => ['media_id'],
            'products' => ['title', 'media_id'],
        ];
        foreach ($repeaters as $key => $fields) {
            if (!is_array($content[$key] ?? null)) {
                continue;
            }
            $content[$key] = array_values(array_filter($content[$key], static function ($item) use ($fields) {
                foreach ($fields as $field) {
                    if (!empty($item[$field])) {
                        return true;
                    }
                }
                return false;
            }));
        }
        foreach (['bullets_left', 'bullets_right'] as $field) {
            $raw = $field . '_raw';
            if (isset($content[$raw])) {
                $content[$field] = array_filter(array_map('trim', explode("\n", str_replace("\r", '', $content[$raw]))));
                unset($content[$raw]);
            }
        }

        if ($canonical === 'two_column') {
            // The edit form posts current fields only. Keep historical keys,
            // including older media keys that template packages still remap.
            $previousMedia = self::displayContent($type, (object) $storedContent)->right_media_id ?? null;
            if (array_key_exists('right_media_id', $content)
                && (string) $content['right_media_id'] !== (string) $previousMedia) {
                foreach (self::RIGHT_MEDIA_ALIASES as $alias) {
                    if (array_key_exists($alias, $storedContent)) {
                        $storedContent[$alias] = $content['right_media_id'];
                    }
                }
            }
            $content = array_replace($storedContent, $content);

            // An unchecked checkbox is absent from the submission.
            unset($storedSettings['hide'], $storedSettings['reverse_mobile'],
                $storedSettings['cover_height'], $storedSettings['text_overlay']);
            if (is_array($settings['animation'] ?? null)) {
                $previousAnimation = (array) ($storedSettings['animation'] ?? []);
                unset($previousAnimation['once']);
                $settings['animation'] = array_replace($previousAnimation, $settings['animation']);
            }
            $settings = array_replace($storedSettings, $settings);
        }

        return self::validate($type, $content, $settings);
    }

    /**
     * @param  array $content  decoded content payload ($_POST['content'])
     * @param  array $settings decoded settings payload ($_POST['settings'])
     * @return array{0:array,1:array,2:array} [content, settings, errors]
     */
    public static function validate(string $type, array $content, array $settings): array
    {
        $type = self::canonicalType($type);
        $errors = [];

        $settings = self::normalizeCommonSettings($settings);
        $settings = self::normalizeTypeSettings($type, $settings);

        // Required content per type.
        if ($type === 'hero' && trim((string) ($content['h1'] ?? '')) === '') {
            $errors['h1'] = 'El título H1 es obligatorio para la sección Hero.';
        }
        if (($type === 'cinematic_hero' || $type === 'hero_animated') && trim((string) ($content['h1'] ?? '')) === '') {
            $errors['h1'] = 'El título H1 es obligatorio para la sección Portada Animada.';
        }

        return [$content, $settings, $errors];
    }

    /** Settings shared by every section type. */
    private static function normalizeCommonSettings(array $s): array
    {
        // Enumerated layout knobs — mirror SectionPresenter's whitelists.
        $s = self::enum($s, 'alignment',      ['left', 'center', 'right']);
        $s = self::enum($s, 'valign',         ['top', 'center', 'bottom']);
        $s = self::enum($s, 'padding_top',    ['none', 'small', 'medium', 'large']);
        $s = self::enum($s, 'padding_bottom', ['none', 'small', 'medium', 'large']);
        $s = self::enum($s, 'button_style',   ['solid', 'outline', 'arrow']);

        // Background color: keep only a valid #hex, otherwise drop the key so
        // the presenter falls back cleanly.
        if (array_key_exists('background_color', $s)) {
            $hex = (string) $s['background_color'];
            if (!preg_match('/^#[0-9A-Fa-f]{3,8}$/', $hex)) {
                unset($s['background_color']);
            }
        }

        // min_height: "<number><unit>" or drop.
        if (array_key_exists('min_height', $s)) {
            if (!preg_match('/^[0-9]+(\.[0-9]+)?(vh|vw|px|%|em|rem)$/', (string) $s['min_height'])) {
                unset($s['min_height']);
            }
        }

        // Responsive overrides (Fase 5).
        if (isset($s['hide']) && is_array($s['hide'])) {
            $hide = [];
            foreach (['desktop', 'tablet', 'mobile'] as $dev) {
                if (!empty($s['hide'][$dev])) $hide[$dev] = 1;
            }
            if ($hide) { $s['hide'] = $hide; } else { unset($s['hide']); }
        }
        if (array_key_exists('reverse_mobile', $s)) {
            if (!empty($s['reverse_mobile'])) { $s['reverse_mobile'] = 1; } else { unset($s['reverse_mobile']); }
        }
        if (isset($s['spacing']) && is_array($s['spacing'])) {
            $spacing = [];
            foreach (['pt', 'pb', 'mt', 'mb'] as $edge) {
                $v = (string) ($s['spacing'][$edge] ?? '');
                if (in_array($v, ['sm', 'md', 'lg', 'xl'], true)) $spacing[$edge] = $v;
            }
            if ($spacing) { $s['spacing'] = $spacing; } else { unset($s['spacing']); }
        }

        // Animation timing, when present.
        if (isset($s['animation']) && is_array($s['animation'])) {
            if (isset($s['animation']['duration_ms'])) {
                $s['animation']['duration_ms'] = self::clampInt($s['animation']['duration_ms'], 0, 60000);
            }
            if (isset($s['animation']['delay_ms'])) {
                $s['animation']['delay_ms'] = self::clampInt($s['animation']['delay_ms'], 0, 60000);
            }
        }

        return $s;
    }

    /** Settings specific to a given section type. */
    private static function normalizeTypeSettings(string $type, array $s): array
    {
        switch ($type) {
            case 'hero':
                if (isset($s['blur_px']))         $s['blur_px']         = self::clampInt($s['blur_px'], 0, 50);
                if (isset($s['overlay_opacity'])) $s['overlay_opacity'] = self::clampFloat($s['overlay_opacity'], 0.0, 1.0);
                // Fine vertical nudge (vh) applied on top of the valign anchor.
                if (isset($s['valign_offset'])) $s['valign_offset'] = self::clampInt($s['valign_offset'], -40, 40);
                $s = self::enum($s, 'background_type', ['image', 'youtube', 'vimeo', 'video']);
                break;

            case 'news_grid':
                if (isset($s['limit'])) {
                    $s['limit'] = self::clampInt($s['limit'], 1, 6);
                }
                $s = self::enum($s, 'source', ['blog']);
                break;

            case 'logo_carousel':
                if (isset($s['speed'])) $s['speed'] = self::clampInt($s['speed'], 5, 120);
                break;

            case 'image_gallery':
                if (isset($s['columns'])) {
                    $cols = (int) $s['columns'];
                    $s['columns'] = in_array($cols, [2, 3, 4], true) ? $cols : 3;
                }
                $s = self::enum($s, 'gap', ['none', 'small', 'medium', 'large']);
                break;

            case 'product_gallery':
                // Container layout only — per-product fields are sanitized at
                // render time by SectionPresenter and pruned in PagesController.
                if (isset($s['columns'])) {
                    $cols = (int) $s['columns'];
                    $s['columns'] = in_array($cols, [2, 3, 4], true) ? $cols : 3;
                }
                $s = self::enum($s, 'gap', ['none', 'small', 'medium', 'large']);
                break;

            case 'hero_animated':
            case 'cinematic_hero':
                // Background overlay.
                if (isset($s['blur_px']))         $s['blur_px']         = self::clampInt($s['blur_px'], 0, 50);
                if (isset($s['overlay_opacity'])) $s['overlay_opacity'] = self::clampFloat($s['overlay_opacity'], 0.0, 1.0);

                // Typography enums (sizes). Colors are validated at render time
                // by SectionPresenter::sanitizeHex, so we leave them as-is here.
                $s = self::enum($s, 'h1_size',   ['small', 'medium', 'large', 'xlarge']);
                $s = self::enum($s, 'text_size', ['small', 'medium', 'large']);

                // Content placement: 3×3 anchor + text alignment.
                $s = self::enum($s, 'content_anchor', [
                    'top-left', 'top-center', 'top-right',
                    'center-left', 'center-center', 'center-right',
                    'bottom-left', 'bottom-center', 'bottom-right',
                ]);
                $s = self::enum($s, 'text_align', ['left', 'center', 'right']);

                // Animation. duration/delay/stagger are all clamped to a sane
                // ms range — they end up as inline CSS custom properties, so an
                // out-of-range value can't break layout or be abused.
                $s = self::enum($s, 'animation_style',
                    ['fade', 'slideUp', 'slideDown', 'slideLeft', 'slideRight', 'zoom', 'scaleUp']);
                if (isset($s['anim_duration'])) $s['anim_duration'] = self::clampInt($s['anim_duration'], 0, 60000);
                if (isset($s['anim_delay']))    $s['anim_delay']    = self::clampInt($s['anim_delay'], 0, 60000);
                if (isset($s['anim_stagger']))  $s['anim_stagger']  = self::clampInt($s['anim_stagger'], 0, 5000);

                // CTA knobs.
                $s = self::enum($s, 'cta_style', ['solid', 'outline']);
                $s = self::enum($s, 'cta_size',  ['small', 'medium', 'large']);
                if (isset($s['cta_radius'])) $s['cta_radius'] = self::clampInt($s['cta_radius'], 0, 50);
                break;

            case 'accordion':
                $s = self::enum($s, 'image_position', ['left', 'right', 'none']);
                if (isset($s['image_width'])) $s['image_width'] = self::clampInt($s['image_width'], 20, 80);
                // Colors (accordion_bg, accordion_color, accordion_border_color,
                // title_color) are validated at render time by
                // SectionPresenter::sanitizeHex/sanitizeAccent, so we leave them
                // as-is here — same convention as cinematic_hero above.
                if (array_key_exists('strict', $s)) {
                    if (!empty($s['strict'])) { $s['strict'] = 1; } else { unset($s['strict']); }
                }
                break;
        }

        return $s;
    }

    // ─── Primitives ──────────────────────────────────────────────────────

    /** Whitelist a present key; drop it if the value isn't allowed. */
    private static function enum(array $s, string $key, array $allowed): array
    {
        if (array_key_exists($key, $s) && !in_array($s[$key], $allowed, true)) {
            unset($s[$key]);
        }
        return $s;
    }

    private static function clampInt(mixed $v, int $min, int $max): int
    {
        return max($min, min($max, (int) $v));
    }

    private static function clampFloat(mixed $v, float $min, float $max): float
    {
        return max($min, min($max, (float) $v));
    }
}
