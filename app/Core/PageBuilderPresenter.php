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
 * Prepares page-builder section rows for the admin edit form.
 *
 * Each raw section has its content_json / settings_json decoded once,
 * and per-section media-id references are pre-resolved into URLs so the
 * Twig partials don't need to walk the media array or run PHP.
 */
class PageBuilderPresenter
{
    /**
     * @param array<object> $sections raw rows from PageModel::getSections
     * @param array<object> $media    raw rows from MediaModel::getAll
     * @return array<int,array<string,mixed>> ready-to-render array
     */
    public function present(array $sections, array $media): array
    {
        // Build id => url map once.
        $mediaMap = [];
        foreach ($media as $m) {
            $mediaMap[(int) $m->id] = $m->url;
        }

        $out = [];
        foreach ($sections as $i => $s) {
            $out[] = $this->one($s, $i, count($sections), $mediaMap);
        }
        return $out;
    }

    private function one(object $s, int $index, int $total, array $mediaMap): array
    {
        $content  = is_string($s->content_json)  ? json_decode($s->content_json)  : ($s->content_json  ?? null);
        $settings = is_string($s->settings_json) ? json_decode($s->settings_json) : ($s->settings_json ?? null);
        $content  = $content  ?: (object) [];
        $settings = $settings ?: (object) [];

        $type = SectionSchema::canonicalType($s->type);
        $content = SectionSchema::displayContent($s->type, (object) $content);
        $typeLabel = strtoupper(str_replace('_', ' ', $type));
        if ($type === 'news_grid') {
            $typeLabel = 'ENTRADAS DEL BLOG';
        }
        $row = [
            'id'           => (int) $s->id,
            'type'         => $type,
            'type_label'   => $typeLabel,
            'display_label' => self::sectionLabel($type, $content),
            'icon'         => SectionSchema::icon($type),
            'is_enabled'   => (bool) $s->is_enabled,
            'index'        => $index,
            'is_first'     => $index === 0,
            'is_last'      => $index === $total - 1,
            'content'      => $content,
            'settings'     => $settings,
            'allowed'      => SectionSchema::isKnown($s->type),
            // Global/reusable block link (Fase 6.3).
            'reusable_id'   => isset($s->reusable_id) ? (int) $s->reusable_id : 0,
            'reusable_name' => $s->reusable_name ?? '',
        ];

        // Type-specific computed fields.
        $row += $this->computed($type, $content, $mediaMap);

        return $row;
    }

    public static function sectionLabel(string $type, object $content): string
    {
        $type = SectionSchema::canonicalType($type);
        $labels = array_column(SectionSchema::CATALOG, 'label', 'value');
        $label = match ($type) {
            'cards_grid' => 'Tarjetas',
            'accordion' => 'Acordeón',
            'header' => 'Cabecera',
            'footer' => 'Pie de página',
            default => $labels[$type] ?? 'Sección',
        };
        foreach (['title', 'h1', 'heading', 'left_title', 'right_h2', 'subtitle', 'html'] as $field) {
            $value = $content->$field ?? null;
            if (!is_string($value)) continue;
            $text = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
            if ($text !== '') return mb_strimwidth($text, 0, 54, '…') . ' · ' . $label;
        }
        return $label;
    }

    /**
     * @return array<string,mixed>
     */
    private function computed(string $type, object $content, array $mediaMap): array
    {
        switch ($type) {
            case 'two_column':
                return ['preview_url' => $this->resolveUrl($content->right_media_id ?? null, $mediaMap)];

            case 'people_two_column':
                return [
                    'preview_url'      => $this->resolveUrl($content->left_media_id ?? null, $mediaMap),
                    'bullets_left'     => isset($content->bullets_left)  ? (array) $content->bullets_left  : [],
                    'bullets_right'    => isset($content->bullets_right) ? (array) $content->bullets_right : [],
                ];

            case 'header':
                return ['logo_url' => $this->resolveUrl($content->logo_media_id ?? null, $mediaMap)];

            case 'hero':
                return ['preview_url' => $this->resolveUrl($content->background_media_id ?? null, $mediaMap)];

            case 'hero_animated':
            case 'cinematic_hero':
                $rawOverlays = (isset($content->overlays) && is_array($content->overlays)) ? $content->overlays : [];
                $overlays = [];
                for ($i = 0; $i < 6; $i++) {
                    $o = $rawOverlays[$i] ?? (object) [];
                    $overlays[] = [
                        'media_id'    => $o->media_id ?? '',
                        'position'    => $o->position ?? 'top-right',
                        'motion'      => $o->motion ?? 'float',
                        'loop'        => $o->loop ?? 0,
                        'width'       => $o->width ?? 160,
                        'opacity'     => $o->opacity ?? 0.9,
                        'float_speed' => $o->float_speed ?? 6,
                        'preview_url' => $this->resolveUrl($o->media_id ?? null, $mediaMap),
                    ];
                }
                return [
                    'preview_url' => $this->resolveUrl($content->background_media_id ?? null, $mediaMap),
                    'overlays'    => $overlays,
                ];

            case 'cards_grid':
                $rawCards = (isset($content->cards) && is_array($content->cards)) ? $content->cards : [];
                $cards = [];
                for ($i = 0; $i < 6; $i++) {
                    $c = $rawCards[$i] ?? (object) [];
                    $cards[] = [
                        'media_id'    => $c->media_id ?? '',
                        'icon'        => $c->icon ?? '',
                        'title'       => $c->title ?? '',
                        'text'        => $c->text ?? '',
                        // Empty accent = inherit the brand-wide token at render
                        // time (SectionPresenter::sanitizeAccent maps '' →
                        // var(--brand-accent)). Forcing a hex here would lock
                        // every new card to that color and silently override
                        // whatever the admin picks in Identidad Visual.
                        'accent'      => $this->safeColor($c->accent ?? null, ''),
                        'preview_url' => $this->resolveUrl($c->media_id ?? null, $mediaMap),
                    ];
                }
                return ['cards' => $cards];

            case 'news_grid':
                return ['items' => []];

            case 'banner_cta':
                return ['preview_url' => $this->resolveUrl($content->background_media_id ?? null, $mediaMap)];

            case 'logo_carousel':
                $rawLogos = (isset($content->logos) && is_array($content->logos)) ? $content->logos : [];
                $logos = [];
                foreach ($rawLogos as $l) {
                    if (empty($l->media_id)) continue;
                    $logos[] = [
                        'media_id'    => $l->media_id ?? '',
                        'title'       => $l->title ?? '',
                        'url'         => $l->url ?? '',
                        'preview_url' => $this->resolveUrl($l->media_id ?? null, $mediaMap),
                    ];
                }
                return ['logos' => $logos];

            case 'image_gallery':
                $rawImages = (isset($content->images) && is_array($content->images)) ? $content->images : [];
                $images = [];
                foreach ($rawImages as $img) {
                    if (empty($img->media_id)) continue;
                    $images[] = [
                        'media_id'    => $img->media_id ?? '',
                        'caption'     => $img->caption ?? '',
                        'preview_url' => $this->resolveUrl($img->media_id ?? null, $mediaMap),
                    ];
                }
                return ['images' => $images];

            case 'product_gallery':
                $rawProducts = (isset($content->products) && is_array($content->products)) ? $content->products : [];
                $products = [];
                foreach ($rawProducts as $p) {
                    if (empty($p->media_id) && empty($p->title)) continue;
                    $products[] = [
                        'media_id'    => $p->media_id ?? '',
                        'title'       => $p->title ?? '',
                        'description' => $p->description ?? '',
                        'price'       => $p->price ?? '',
                        'currency'    => $p->currency ?? '$',
                        // Raw multiline string round-trips straight into the
                        // textarea; SectionPresenter splits it into a list.
                        'features'    => $p->features ?? '',
                        'preview_url' => $this->resolveUrl($p->media_id ?? null, $mediaMap),
                    ];
                }
                return ['products' => $products];

            case 'accordion':
                $rawItems = (isset($content->items) && is_array($content->items)) ? $content->items : [];
                $items = [];
                for ($i = 0; $i < 8; $i++) {
                    $it = $rawItems[$i] ?? (object) [];
                    $items[] = [
                        'question' => $it->question ?? '',
                        'answer'   => $it->answer ?? '',
                    ];
                }
                return [
                    'items'       => $items,
                    'preview_url' => $this->resolveUrl($content->right_media_id ?? null, $mediaMap),
                ];

            case 'header_nav':
            case 'header_menu':
                // (no-op — handled under 'header')
                return [];

            default:
                return [];
        }
    }

    private function resolveUrl(mixed $id, array $mediaMap): string
    {
        if (!$id) return '';
        $id = (int) $id;
        return $mediaMap[$id] ?? '';
    }

    /** Only accept #rgb / #rrggbb / #rrggbbaa, otherwise fall back. */
    private function safeColor(mixed $color, string $fallback): string
    {
        return is_string($color) && preg_match('/^#[0-9A-Fa-f]{3,8}$/', $color)
            ? $color
            : $fallback;
    }
}
