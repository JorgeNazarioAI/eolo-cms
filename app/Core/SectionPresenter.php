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

use App\Models\MediaModel;
use App\Models\SettingsModel;
use App\Services\BrandColorLibrary;

/**
 * Turns raw section rows (as returned by PageModel::getSections) into the
 * shape that Twig section templates expect.
 *
 * Why a presenter:
 *   - One batch query for ALL media referenced across the sections (no N+1).
 *   - All regex sanitization (colors, video URLs, animation values) lives in
 *     PHP. Twig templates only do {{ }} and {% if %}.
 *   - The resulting arrays are stable contracts the Twig side can rely on.
 */
class SectionPresenter
{
    private MediaModel $media;
    private ?\App\Models\BlogModel $blogModel;
    /** @var array<int, object> id => media row */
    private array $mediaMap = [];
    private array $catalogSections = [];
    private array $catalogDesign = [];
    private array $imageDimensions = [];
    private ?array $loadedColorLibrary = null;

    public function __construct(
        ?MediaModel $media = null,
        ?\App\Models\BlogModel $blogModel = null,
        private readonly ?array $colorLibrary = null,
    )
    {
        $this->media = $media ?? new MediaModel();
        $this->blogModel = $blogModel;
    }

    /**
     * @param  array<object> $sections raw section rows
     * @return array<array<string,mixed>> ready-to-render section arrays
     */
    public function present(array $sections, bool $includeDraftProducts = false): array
    {
        $this->catalogSections = \App\Services\CatalogSource::sections($sections, $includeDraftProducts);
        $this->catalogDesign = $this->catalogSections ? \App\Services\CatalogDesign::load() : [];
        $this->loadMediaBatch($sections);
        $this->imageDimensions = [];
        $this->loadedColorLibrary = $this->colorLibrary;
        return array_map(fn($s) => $this->one($s), $sections);
    }

    // ─── Per-section transform ───────────────────────────────────────────

    private function one(object $s): array
    {
        $content  = is_object($s->content)  ? $s->content  : (object)($s->content  ?? []);
        $registeredType = SectionSchema::canonicalType($s->type);
        $type = SectionSchema::renderType($registeredType);
        $content = SectionSchema::displayContent($s->type, $content);
        $settings = is_object($s->settings) ? $s->settings : (object)($s->settings ?? []);
        if ($type === 'product_catalog') {
            [, $normalized] = \App\Services\CatalogSection::validate((array)$content,\App\Services\CatalogDesign::apply((array)$settings,$this->catalogDesign));
            $settings = (object)$normalized;
        }
        $references = in_array($type, ['two_column','product_catalog'], true) ? SectionSchema::colorRefs($settings->color_refs ?? null) : [];
        $linkedColors = [];
        if ($references) {
            $this->loadedColorLibrary ??= BrandColorLibrary::load(new SettingsModel());
            foreach ($references as $field => $id) {
                $color = BrandColorLibrary::color($this->loadedColorLibrary, $id);
                if ($color) {
                    $linkedColors[$field] = $color['hex'];
                }
            }
        }

        // Animation: produces a raw HTML fragment to be echoed via |raw.
        $animType     = $settings->animation->type ?? 'none';
        $animDuration = (int)($settings->animation->duration_ms ?? 800);
        $animDelay    = (int)($settings->animation->delay_ms ?? 0);
        $animAttr = $animType !== 'none'
            ? sprintf('data-animation="%s" style="--animate-duration: %dms; --animate-delay: %dms;"',
                htmlspecialchars($animType, ENT_QUOTES, 'UTF-8'), $animDuration, $animDelay)
            : '';

        // Background. We accept only a hex color; anything else falls back.
        $bgColor = $this->sanitizeHex($linkedColors['background_color'] ?? $settings->background_color ?? null);
        // Keep the sanitized legacy value inline, while allowing an explicit
        // responsive breakpoint rule to take precedence with !important.
        $bgStyle = $bgColor ? "background-color: {$bgColor};" : '';
        $minHeight = $this->sanitizeMinHeight($settings->min_height ?? null);
        $heightStyle = $minHeight ? "min-height: {$minHeight}; display: flex; align-items: center;" : '';
        $styleAttr = trim("{$bgStyle} {$heightStyle}");

        // ── Cross-cutting layout settings (alignment / valign / padding /
        // button style). Whitelisted here once so any section template can
        // consume them uniformly. Sections that don't render them just
        // ignore them. #}
        $alignCandidate = $settings->alignment ?? 'left';
        $alignment      = in_array($alignCandidate, ['left', 'center', 'right'], true) ? $alignCandidate : 'left';
        $justify        = ['left' => 'flex-start', 'center' => 'center', 'right' => 'flex-end'][$alignment];

        $valignCandidate = $settings->valign ?? 'center';
        $valign          = in_array($valignCandidate, ['top', 'center', 'bottom'], true) ? $valignCandidate : 'center';
        $valignItems     = ['top' => 'flex-start', 'center' => 'center', 'bottom' => 'flex-end'][$valign];

        $padPresets = ['none' => 0, 'small' => 40, 'medium' => 80, 'large' => 120];
        $padStyle   = '';
        $padTop     = $settings->padding_top    ?? '';
        $padBottom  = $settings->padding_bottom ?? '';
        if (isset($padPresets[$padTop]))    { $padStyle .= "padding-top: {$padPresets[$padTop]}px;"; }
        if (isset($padPresets[$padBottom])) { $padStyle .= ($padStyle ? ' ' : '') . "padding-bottom: {$padPresets[$padBottom]}px;"; }

        $btnStyleCandidate = $settings->button_style ?? 'solid';
        $buttonStyle       = in_array($btnStyleCandidate, ['solid', 'outline', 'arrow'], true) ? $btnStyleCandidate : 'solid';

        // ── Responsive overrides (Fase 5): device visibility, mobile column
        // reversal and per-edge spacing. Emitted as utility classes on an
        // optional wrapper. Absent = no override (old sections unaffected).
        $hide = $this->toArray($settings->hide ?? []);
        $wrap = [];
        if (!empty($hide['desktop'])) $wrap[] = 'pb-hide-desktop';
        if (!empty($hide['tablet']))  $wrap[] = 'pb-hide-tablet';
        if (!empty($hide['mobile']))  $wrap[] = 'pb-hide-mobile';
        if (!empty($settings->reverse_mobile)) $wrap[] = 'pb-reverse-mobile';

        $spacing = $this->toArray($settings->spacing ?? []);
        $spacingScale = ['sm', 'md', 'lg', 'xl'];
        foreach (['pt', 'pb', 'mt', 'mb'] as $edge) {
            $v = (string) ($spacing[$edge] ?? '');
            if (in_array($v, $spacingScale, true)) $wrap[] = "pb-{$edge}-{$v}";
        }
        $wrapperClasses = implode(' ', $wrap);

        $design = array_map(static fn ($values) => (array) $values, (array) ($settings->responsive_design ?? []));
        $designScope = ResponsiveDesign::scope((int) $s->id);
        $responsiveCss = ResponsiveDesign::css($designScope, $design, $this->mediaMap);
        $base = [
            'responsive_class' => $responsiveCss !== '' ? $designScope : '',
            'responsive_css' => $responsiveCss,
            'id'          => (int) $s->id,
            'type'        => $registeredType,
            'is_enabled'  => (bool) $s->is_enabled,
            'sort_order'  => (int) $s->sort_order,
            'content'     => $content,
            'settings'    => $settings,
            'title_level' => in_array($settings->title_level ?? null, ['h1', 'h2', 'h3'], true)
                ? (string) $settings->title_level
                : (in_array($type, ['hero', 'hero_animated', 'cinematic_hero'], true) ? 'h1' : 'h2'),
            'title_size'  => in_array($settings->title_size ?? null, ['compact', 'normal', 'large', 'featured'], true)
                ? (string) $settings->title_size : 'normal',
            'body_size'   => in_array($settings->body_size ?? null, ['compact', 'normal', 'large'], true)
                ? (string) $settings->body_size : 'normal',
            'anim_attr'   => $animAttr,
            'anim_type'   => $animType,
            'anim_duration' => $animDuration,
            'anim_delay'  => $animDelay,
            'bg_style'    => $bgStyle,
            'style_attr'  => $styleAttr,
            'bg_class'    => (($settings->bg ?? null) === 'light') ? 'bg-light' : '',
            'reverse_class' => !empty($settings->reverse) ? 'reverse' : '',
            'custom_class' => is_string($settings->custom_class ?? null)
                ? preg_replace('/[^a-zA-Z0-9 _-]/', '', $settings->custom_class) : '',
            // Cross-cutting layout knobs.
            'alignment'    => $alignment,
            'justify'      => $justify,
            'valign'       => $valign,
            'valign_items' => $valignItems,
            'padding_style' => $padStyle,
            'button_style' => $buttonStyle,
            'wrapper_classes' => $wrapperClasses,
        ];

        // Per-type extras
        return match ($type) {
            'hero'              => $base + $this->presentHero($content, $settings),
            'two_column'        => $base + $this->presentSplit($content, 'right_media_id', 'left_title', $settings) + [
                'title_color' => SectionSchema::textColor($linkedColors['title_color'] ?? $settings->title_color ?? null),
                'body_color'  => SectionSchema::textColor($linkedColors['body_color'] ?? $settings->body_color ?? null),
                'show_title'  => SectionSchema::showsTitle($settings->show_title ?? null),
            ],
            'custom_form'       => $base + $this->presentCustomForm($content),
            'people_two_column' => $base + $this->presentSplit($content, 'left_media_id', 'right_h2', $settings) + [
                'title_color'  => SectionSchema::textColor($settings->title_color ?? null),
                'body_color'   => SectionSchema::textColor($settings->body_color ?? null),
                'bullets_left'  => $this->toArray($content->bullets_left  ?? []),
                'bullets_right' => $this->toArray($content->bullets_right ?? []),
            ],
            'cards_grid'        => $base + [
                'cards' => $this->presentCards($content, $animType, $animDuration, $animDelay),
                'presentation' => ($s->type === 'testimonials' || ($settings->presentation ?? '') === 'testimonials') ? 'testimonials' : 'cards',
            ],
            'news_grid'         => $base + ['items' => $this->presentNews($content, $animType, $animDuration, $animDelay, $settings)],
            'rich_content'      => $base + ['html' => (string)($content->html ?? '')],
            'contact_form'      => $base + $this->presentContact($content, $settings),
            'banner_cta'        => $base + $this->presentBannerCta($content, $settings),
            'logo_carousel'     => $base + $this->presentLogoCarousel($content, $settings),
            'image_gallery'     => $base + $this->presentImageGallery($content, $settings),
            'product_catalog'   => $base + ($this->catalogSections[(int)$s->id] ?? ['catalog_products'=>[]]) + [
                'catalog_button_color'=>SectionSchema::textColor($settings->button_color ?? null),
                'catalog_title_color'=>SectionSchema::textColor($linkedColors['title_color'] ?? $settings->title_color ?? null),
                'catalog_body_color'=>SectionSchema::textColor($linkedColors['body_color'] ?? $settings->body_color ?? null),
                'catalog_bg_color'=>SectionSchema::textColor($linkedColors['background_color'] ?? $settings->background_color ?? null),
            ],
            'product_gallery'   => $base + $this->presentProductGallery($content, $settings),
            'pricing_table'     => $base + $this->presentPricingTable($content, $settings),
            'accordion'         => $base + $this->presentAccordion($content, $settings),
            // NOTE: cinematic-specific keys must WIN over $base — the union
            // operator keeps the left operand on collisions, and $base already
            // carries anim_duration/anim_delay from the common animation system
            // (settings.animation.*), which this section does NOT use. Putting
            // the type array first lets its own anim_duration/anim_delay/stagger
            // (from settings.anim_*) actually take effect.
            'hero_animated'     => $this->presentCinematicHero($content, $settings) + $base,
            'cinematic_hero'    => $this->presentCinematicHero($content, $settings) + $base,
            default             => $base,
        };
    }

    /**
     * Banner / CTA — bloque flexible para cierres de página o llamados de
     * acción potentes. Soporta hasta 2 CTAs con estilos independientes
     * (solid / outline / arrow) y un fondo opcional desde la media library.
     *
     * @return array{
     *   eyebrow:string, h2:string, body:string,
     *   cta_primary:array{text:string,url:string,style:string},
     *   cta_secondary:array{text:string,url:string,style:string},
     *   media_url:string
     * }
     */
    private function presentBannerCta(object $content, ?object $settings = null): array
    {
        $settings = $settings ?? (object) [];
        $allowedBtnStyles = ['solid', 'outline', 'arrow'];

        $primaryStyle   = (string) ($content->cta_primary_style ?? 'solid');
        if (!in_array($primaryStyle, $allowedBtnStyles, true))   $primaryStyle = 'solid';

        $secondaryStyle = (string) ($content->cta_secondary_style ?? 'arrow');
        if (!in_array($secondaryStyle, $allowedBtnStyles, true)) $secondaryStyle = 'arrow';

        return [
            'eyebrow' => (string) ($content->eyebrow ?? ''),
            'h2'      => (string) ($content->h2 ?? ''),
            'body'    => (string) ($content->body ?? ''),
            'body_format' => (string) ($content->body_format ?? ''),
            'title_color' => $this->sanitizeHex($settings->title_color ?? null),
            'body_color' => $this->sanitizeHex($settings->body_color ?? null),
            'cta_primary' => [
                'text'  => (string) ($content->cta_primary_text  ?? ''),
                'url'   => (string) ($content->cta_primary_url   ?? ''),
                'style' => $primaryStyle,
            ],
            'cta_secondary' => [
                'text'  => (string) ($content->cta_secondary_text ?? ''),
                'url'   => (string) ($content->cta_secondary_url  ?? ''),
                'style' => $secondaryStyle,
            ],
            'media_url' => $this->resolveMediaUrl($content->background_media_id ?? null, ''),
        ];
    }

    /**
     * Logo carousel — pure-CSS infinite marquee. Resolves each logo's media
     * URL (empty slots skipped) and a clamped animation speed (seconds).
     *
     * @return array{title:string, subtitle:string, speed:int, logos:array<int,array{url:string,title:string,link:string}>}
     */
    private function presentLogoCarousel(object $content, object $settings): array
    {
        $logos = [];
        foreach ($this->toArray($content->logos ?? []) as $logoRaw) {
            $logo = is_object($logoRaw) ? $logoRaw : (object) $logoRaw;
            $url  = $this->resolveMediaUrl($logo->media_id ?? null, '');
            if ($url === '') continue;  // skip empty slots
            $logos[] = [
                'url'   => $url,
                'dimensions' => $this->resolveImageDimensions($logo->media_id ?? null),
                'title' => (string) ($logo->title ?? ''),
                'link'  => (string) ($logo->url ?? ''),
            ];
        }

        $speed = (int) ($settings->speed ?? 30);
        if ($speed < 5)   $speed = 5;
        if ($speed > 120) $speed = 120;

        return [
            'title'    => (string) ($content->title ?? ''),
            'subtitle' => (string) ($content->subtitle ?? ''),
            'speed'    => $speed,
            'logos'    => $logos,
        ];
    }

    /**
     * Image gallery — responsive grid + native lightbox. Resolves each image
     * URL (empty slots skipped) and whitelists the column / gap settings.
     *
     * @return array{title:string, subtitle:string, columns:int, gap:string, images:array<int,array{url:string,caption:string}>}
     */
    private function presentImageGallery(object $content, object $settings): array
    {
        $images = [];
        foreach ($this->toArray($content->images ?? []) as $imgRaw) {
            $img = is_object($imgRaw) ? $imgRaw : (object) $imgRaw;
            $url = $this->resolveMediaUrl($img->media_id ?? null, '');
            if ($url === '') continue;  // skip empty slots
            $images[] = [
                'url'     => $url,
                'caption' => (string) ($img->caption ?? ''),
            ];
        }

        $columns = (int) ($settings->columns ?? 3);
        if (!in_array($columns, [2, 3, 4], true)) $columns = 3;

        $gap = (string) ($settings->gap ?? 'medium');
        if (!in_array($gap, ['none', 'small', 'medium', 'large'], true)) $gap = 'medium';

        return [
            'title'    => (string) ($content->title ?? ''),
            'subtitle' => (string) ($content->subtitle ?? ''),
            'columns'  => $columns,
            'gap'      => $gap,
            'images'   => $images,
        ];
    }

    /**
     * Product gallery — grid of premium product cards (image, name, blurb,
     * price + currency, feature list). No cart, purely presentational. Each
     * product's image is resolved to an absolute URL; empty slots (no image
     * AND no name) are skipped, and the per-line features textarea is split
     * into a clean list. Columns / gap are whitelisted like image_gallery.
     *
     * @return array{title:string, subtitle:string, columns:int, gap:string, products:array<int,array{url:string,title:string,description:string,price:string,currency:string,features:array<int,string>}>}
     */
    private function presentProductGallery(object $content, object $settings): array
    {
        $products = [];
        foreach ($this->toArray($content->products ?? []) as $prodRaw) {
            $p     = is_object($prodRaw) ? $prodRaw : (object) $prodRaw;
            $url   = $this->resolveMediaUrl($p->media_id ?? null, '');
            $title = trim((string) ($p->title ?? ''));
            if ($url === '' && $title === '') continue;  // skip empty slots

            // Multiline textarea → trimmed, non-empty list.
            $features = array_values(array_filter(
                array_map('trim', preg_split('/\r\n|\r|\n/', (string) ($p->features ?? '')) ?: []),
                static fn ($line) => $line !== ''
            ));

            $products[] = [
                'url'         => $url,
                'title'       => $title,
                'description' => (string) ($p->description ?? ''),
                'description_format' => (string) ($p->description_format ?? ''),
                'price'       => (string) ($p->price ?? ''),
                'currency'    => (string) ($p->currency ?? ''),
                'features'    => $features,
            ];
        }

        $columns = (int) ($settings->columns ?? 3);
        if (!in_array($columns, [2, 3, 4], true)) $columns = 3;

        $gap = (string) ($settings->gap ?? 'medium');
        if (!in_array($gap, ['none', 'small', 'medium', 'large'], true)) $gap = 'medium';

        return [
            'title'    => (string) ($content->title ?? ''),
            'subtitle' => (string) ($content->subtitle ?? ''),
            'columns'  => $columns,
            'gap'      => $gap,
            'products' => $products,
        ];
    }

    /** Structured pricing plans. Empty values are omitted, while zero remains a real price. */
    private function presentPricingTable(object $content, object $settings): array
    {
        $plans = [];
        foreach ($this->toArray($content->plans ?? []) as $raw) {
            $plan = is_object($raw) ? $raw : (object) $raw;
            $name = trim((string) ($plan->name ?? ''));
            if ($name === '') continue;
            $features = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) ($plan->features ?? '')) ?: []), static fn ($v) => $v !== ''));
            $price = trim((string) ($plan->price ?? ''));
            $price = preg_match('/\A(?:0|[1-9][0-9]{0,8})(?:[.,][0-9]{1,2})?\z/', $price) ? $price : '';
            $currency = strtoupper(trim((string) ($plan->currency ?? '')));
            if (!preg_match('/\A[A-Z]{3}\z/', $currency)) $currency = '';
            $ctaUrl = (string) ($plan->cta_url ?? '');
            if ($ctaUrl !== '' && !str_starts_with($ctaUrl, '/') && !str_starts_with($ctaUrl, '#')
                && !(preg_match('/\Ahttps?:\/\//i', $ctaUrl) && filter_var($ctaUrl, FILTER_VALIDATE_URL))) $ctaUrl = '';
            $plans[] = [
                'name' => $name,
                'price' => $price,
                'currency' => $currency,
                'billing_period' => trim((string) ($plan->billing_period ?? '')),
                'description' => trim((string) ($plan->description ?? '')),
                'features' => $features,
                'cta_text' => trim((string) ($plan->cta_text ?? '')),
                'cta_url' => $ctaUrl,
                'quote_only' => !empty($plan->quote_only),
                'featured' => !empty($plan->featured),
                'note' => trim((string) ($plan->note ?? '')),
            ];
        }
        $columns = (int) ($settings->columns ?? 3);
        if (!in_array($columns, [1, 2, 3, 4], true)) $columns = 3;
        $gap = (string) ($settings->gap ?? 'medium');
        if (!in_array($gap, ['small', 'medium', 'large'], true)) $gap = 'medium';
        return ['title' => (string) ($content->title ?? ''), 'subtitle' => (string) ($content->subtitle ?? ''), 'columns' => $columns, 'gap' => $gap, 'plans' => $plans];
    }

    /**
     * Accordion / FAQ — a repeater of collapsible question/answer panels
     * with an optional side image (left/right/none, width 20%-80%) and its
     * own color knobs. Reuses presentSplit() for the image resolution (same
     * `right_media_id` field two_column uses) so SectionMedia::idsFrom()
     * doesn't need a new whitelisted key.
     */
    private function presentAccordion(object $content, object $settings): array
    {
        $items = [];
        foreach ($this->toArray($content->items ?? []) as $itemRaw) {
            $it       = is_object($itemRaw) ? $itemRaw : (object) $itemRaw;
            $question = trim((string) ($it->question ?? ''));
            $answer   = trim((string) ($it->answer ?? ''));
            if ($question === '' && $answer === '') continue; // skip empty slots
            $items[] = [
                'question' => $question,
                'answer'   => $answer,
                'answer_format' => (string) ($it->answer_format ?? ''),
            ];
        }

        $imagePosition = (string) ($settings->image_position ?? 'right');
        if (!in_array($imagePosition, ['left', 'right', 'none'], true)) $imagePosition = 'right';

        $imageWidth = max(20, min(80, (int) ($settings->image_width ?? 40)));

        return $this->presentSplit($content, 'right_media_id', 'title', $settings) + [
            'items'                  => $items,
            'image_position'         => $imagePosition,
            'image_width'            => $imageWidth,
            'strict'                 => !empty($settings->strict),
            'title_color'            => $this->sanitizeAccent($settings->title_color ?? null),
            'accordion_bg'           => $this->sanitizeHex($settings->accordion_bg ?? null) ?: '#ffffff',
            'accordion_color'        => $this->sanitizeHex($settings->accordion_color ?? null) ?: '#1e293b',
            'accordion_border_color' => $this->sanitizeHex($settings->accordion_border_color ?? null) ?: '#e2e8f0',
        ];
    }

    /**
     * Cinematic Hero (Portada Animada) — page cover with a background image,
     * custom typography (Google Fonts or admin-uploaded fonts), staggered
     * entrance animations and a fully styleable CTA button.
     *
     * All the color / size / animation values are sanitized here so the Twig
     * template can drop them straight into a scoped `<style nonce>` block
     * without any further escaping logic.
     *
     * @return array<string,mixed>
     */
    private function presentCinematicHero(object $content, object $settings): array
    {
        // ── Typography. The chosen family must be on one of the two
        // whitelists (brand Google Fonts OR admin-uploaded custom fonts);
        // anything else falls back to the brand heading token. A Google font
        // needs its stylesheet <link>; a custom font is already injected
        // site-wide via BrandingPresenter::rootBlock, so it needs nothing.
        $fontName   = (string) ($settings->font_family ?? '');
        $isGoogle   = in_array($fontName, BrandingPresenter::ALLOWED_FONTS, true);
        $isCustom   = false;
        if ($fontName !== '' && !$isGoogle) {
            try {
                $isCustom = array_key_exists($fontName, BrandingPresenter::loadCustomFonts(new SettingsModel()));
            } catch (\Throwable $e) {
                app_log('[cinematic_hero] No se pudieron cargar las fuentes personalizadas.');
            }
        }
        $fontCss    = ($isGoogle || $isCustom)
            ? \App\Core\BrandingPresenter::getFontCssValue($fontName)
            : 'var(--font-heading, inherit)';
        // Google Fonts CSS2 URL — family names with spaces become '+'.
        $googleFontUrl = $isGoogle
            ? 'https://fonts.googleapis.com/css2?family=' . rawurlencode($fontName) . ':wght@400;600;700;800&display=swap'
            : '';

        // ── Sizes (enum → rem). Kept as a map so the template stays dumb.
        $h1Sizes   = ['small' => '2rem', 'medium' => '3rem', 'large' => '4rem', 'xlarge' => '5.5rem'];
        $customH1Sizes = ['compact' => '2rem', 'normal' => '3rem', 'large' => '4rem', 'featured' => '5.5rem'];
        $textSizes = ['small' => '1rem', 'medium' => '1.25rem', 'large' => '1.5rem'];
        $h1Size    = $customH1Sizes[$settings->title_size ?? ''] ?? ($h1Sizes[$settings->h1_size ?? 'large'] ?? $h1Sizes['large']);
        $textSize  = $textSizes[$settings->text_size ?? 'medium'] ?? $textSizes['medium'];

        // ── Animation (validated values; presenter is the single source of
        // truth for the allowed list).
        $animStyles = ['fade', 'slideUp', 'slideDown', 'slideLeft', 'slideRight', 'zoom', 'scaleUp'];
        $animStyle  = in_array($settings->animation_style ?? null, $animStyles, true)
            ? (string) $settings->animation_style : 'slideUp';
        $animDuration = max(0, min(60000, (int) ($settings->anim_duration ?? 800)));
        $animDelay    = max(0, min(60000, (int) ($settings->anim_delay ?? 0)));
        $animStagger  = max(0, min(5000,  (int) ($settings->anim_stagger ?? 150)));

        // ── CTA styling.
        $ctaStyle  = in_array($settings->cta_style ?? null, ['solid', 'outline'], true)
            ? (string) $settings->cta_style : 'solid';
        $ctaSize   = in_array($settings->cta_size ?? null, ['small', 'medium', 'large'], true)
            ? (string) $settings->cta_size : 'medium';
        $ctaRadius = max(0, min(50, (int) ($settings->cta_radius ?? 8)));

        // ── Overlay / floating images. Superimposed over the background to add
        // movement and visual activity; each one bobs continuously via a CSS
        // keyframe declared in the scoped <style> block. All geometry is
        // sanitized here (the position becomes a fixed CSS snippet, never raw
        // free text), so the template can drop the values straight in.
        $posMap = [
            'top-left'     => 'top:8%; left:4%;',
            'top-right'    => 'top:8%; right:4%;',
            'center-left'  => 'top:42%; left:3%;',
            'center-right' => 'top:42%; right:3%;',
            'bottom-left'  => 'bottom:8%; left:4%;',
            'bottom-right' => 'bottom:8%; right:4%;',
        ];
        $overlays = [];
        $oi = 0;
        foreach ($this->toArray($content->overlays ?? []) as $ovRaw) {
            $ov  = is_object($ovRaw) ? $ovRaw : (object) $ovRaw;
            $url = $this->resolveMediaUrl($ov->media_id ?? null, '');
            if ($url === '') continue; // skip empty slots
            $pos    = (string) ($ov->position ?? 'top-right');
            $motion = in_array($ov->motion ?? null, ['float', 'drift', 'pulse'], true)
                ? (string) $ov->motion : 'float';
            // loop: 0 (or anything <1) means "infinite"; otherwise a finite
            // number of cycles so the motion runs for a defined duration and
            // then settles. CSS iteration-count takes 'infinite' or an integer.
            $loopRaw = (int) ($ov->loop ?? 0);
            $loop    = $loopRaw < 1 ? 'infinite' : (string) min(100, $loopRaw);
            $overlays[] = [
                'url'         => $url,
                'width'       => max(20, min(600, (int) ($ov->width ?? 160))),
                'opacity'     => max(0, min(1, (float) ($ov->opacity ?? 0.9))),
                'float_speed' => max(2, min(30, (int) ($ov->float_speed ?? 6))),
                'motion'      => $motion,
                'loop'        => $loop,
                'pos_css'     => $posMap[$pos] ?? $posMap['top-right'],
                'delay'       => $oi * 600, // ms stagger so they don't move in unison
            ];
            $oi++;
        }

        // ── Content placement. A 3×3 anchor positions the whole text block
        // (title + subtitle + CTA) without breaking the responsive flow: it
        // only drives the flex alignment of the single .ch-inner child, so the
        // block reflows cleanly on every viewport instead of using brittle
        // absolute coordinates. text_align defaults to the horizontal half of
        // the anchor so the copy reads in harmony with where it sits.
        $anchors = [
            'top-left', 'top-center', 'top-right',
            'center-left', 'center-center', 'center-right',
            'bottom-left', 'bottom-center', 'bottom-right',
        ];
        $anchor = in_array($settings->content_anchor ?? null, $anchors, true)
            ? (string) $settings->content_anchor : 'center-center';
        [$vAnchor, $hAnchor] = explode('-', $anchor);
        $justifyMap = ['left' => 'flex-start', 'center' => 'center', 'right' => 'flex-end'];
        $alignMap   = ['top' => 'flex-start', 'center' => 'center', 'bottom' => 'flex-end'];
        $contentJustify = $justifyMap[$hAnchor] ?? 'center';
        $contentAlign   = $alignMap[$vAnchor]   ?? 'center';
        $textAlign = in_array($settings->text_align ?? null, ['left', 'center', 'right'], true)
            ? (string) $settings->text_align : $hAnchor;

        return [
            'h1'              => (string) ($content->h1 ?? ''),
            'subtitle'        => (string) ($content->subtitle ?? ''),
            'subtitle_format' => (string) ($content->subtitle_format ?? ''),
            'cta_text'        => (string) ($content->cta_text ?? ''),
            'cta_url'         => (string) ($content->cta_url ?? ''),
            'bg_url'          => $this->resolveMediaUrl($content->background_media_id ?? null, ''),
            'blur_px'         => max(0, min(SectionSchema::CINEMATIC_HERO_BLUR_MAX, (int) ($settings->blur_px ?? 0))),
            'overlay_opacity' => max(0, min(1, (float) ($settings->overlay_opacity ?? 0.75))),
            'title_color'     => $this->sanitizeHex($settings->title_color ?? null) ?: '#ffffff',
            'body_color'      => $this->sanitizeHex($settings->body_color ?? null) ?: '#e6e7ea',

            'font_css'        => $fontCss,
            'google_font_url' => $googleFontUrl,
            'h1_color'        => $this->sanitizeHex($settings->h1_color ?? null)   ?: '#ffffff',
            'h1_size'         => $h1Size,
            'text_color'      => $this->sanitizeHex($settings->text_color ?? null) ?: '#e2e8f0',
            'text_size'       => $textSize,

            'animation_style' => $animStyle,
            'anim_duration'   => $animDuration,
            'anim_delay'      => $animDelay,
            'anim_stagger'    => $animStagger,

            'cta_style'       => $ctaStyle,
            'cta_size'        => $ctaSize,
            'cta_radius'      => $ctaRadius,
            'cta_bg'          => $this->sanitizeHex($settings->cta_bg ?? null)         ?: 'var(--brand-accent)',
            'cta_color'       => $this->sanitizeHex($settings->cta_color ?? null)      ?: '#ffffff',
            'cta_hover_bg'    => $this->sanitizeHex($settings->cta_hover_bg ?? null)   ?: '#ffffff',
            'cta_hover_color' => $this->sanitizeHex($settings->cta_hover_color ?? null) ?: 'var(--brand-navy)',

            'content_justify' => $contentJustify,
            'content_align'   => $contentAlign,
            'text_align'      => $textAlign,
            'overlays'        => $overlays,
        ];
    }

    private function presentHero(object $content, object $settings): array
    {
        // Resolve alignment first, then narrow via whitelist — avoids the
        // precedence pitfall where the ternary would read $settings->alignment
        // after the null-coalesce already fell back.
        $candidate = $settings->alignment ?? 'left';
        $alignment = in_array($candidate, ['left', 'center', 'right'], true) ? $candidate : 'left';
        $justify = ['left' => 'flex-start', 'center' => 'center', 'right' => 'flex-end'][$alignment];
        $blockCandidate = $settings->block_alignment ?? 'center';
        $blockAlignment = in_array($blockCandidate, ['left', 'center', 'right'], true) ? $blockCandidate : 'center';
        $paddingPresets = ['none' => 0, 'small' => 40, 'medium' => 80, 'large' => 120];
        $paddingTop = $settings->padding_top_px ?? $paddingPresets[$settings->padding_top ?? ''] ?? null;
        $paddingBottom = $settings->padding_bottom_px ?? $paddingPresets[$settings->padding_bottom ?? ''] ?? null;

        $bgImageId = $content->background_media_id ?? null;
        $defaultBg = URLROOT . '/imag/placeholders/default-media.svg';
        $bgUrl = $this->resolveMediaUrl($bgImageId, $defaultBg);

        $blur = max(0, min(SectionSchema::HERO_BLUR_MAX, (int) ($settings->blur_px ?? 0)));
        $opacity = max(0, min(1, (float)($settings->overlay_opacity ?? 0.75)));

        // Background type — image (default, back-compat) | video (local upload)
        // | youtube | vimeo. Local video is served from /uploads; the poster
        // (bg_url) is painted on top until the <video> starts playing.
        $bgType = $settings->background_type ?? 'image';
        if (!in_array($bgType, ['image', 'youtube', 'vimeo', 'video'], true)) {
            $bgType = 'image';
        }

        $youtubeId = self::parseYouTubeId((string) ($content->background_youtube_url ?? ''));
        $vimeo     = self::parseVimeo((string) ($content->background_vimeo_url ?? ''));
        $videoId = (int) ($content->background_video_id ?? 0);
        $videoUrl = $this->resolveMediaUrl($videoId, '');
        $videoMime = (string) ($this->mediaMap[$videoId]->mime ?? '');
        if (!preg_match('#^video/[a-z0-9.+-]+$#i', $videoMime)) $videoMime = '';

        return [
            'alignment'         => $alignment,
            'justify'           => $justify,
            'block_alignment'   => $blockAlignment,
            'title_color'       => $this->sanitizeHex($settings->title_color ?? null) ?: '#ffffff',
            'body_color'        => $this->sanitizeHex($settings->body_color ?? null) ?: '#e6e7ea',
            'bg_url'            => $bgUrl,
            'bg_dimensions'     => $this->resolveImageDimensions($bgImageId),
            'blur_px'           => $blur,
            'overlay_opacity'   => $opacity,
            'min_height'        => isset($settings->min_height_px)
                ? ((int) $settings->min_height_px . 'px')
                : $this->sanitizeMinHeight($settings->min_height ?? '100vh'),
            'mobile_min_height' => (int) ($settings->mobile_min_height_px ?? 0) > 0
                ? ((int) $settings->mobile_min_height_px . 'px') : 'auto',
            'hero_padding_top' => $paddingTop === null ? null : max(0, min(500, (int) $paddingTop)),
            'hero_padding_bottom' => $paddingBottom === null ? null : max(0, min(500, (int) $paddingBottom)),
            'content_max_width' => (int) ($settings->content_max_width_px ?? 600),
            'vertical_offset_px' => isset($settings->vertical_offset_px) ? (int) $settings->vertical_offset_px : null,
            'background_type'   => $bgType,
            'youtube_id'        => $youtubeId,
            'vimeo_id'          => $vimeo['id'],
            'vimeo_h'           => $vimeo['h'],   // optional hash for unlisted videos
            'video_url'         => $videoUrl,     // local server video (empty if none)
            'video_mime'        => $videoMime,
            'poster_url'        => $bgUrl,        // poster shown until <video> plays
            // Retain the vh offset only for legacy sections. Pixel offsets use
            // the same distance on every viewport.
            'valign_offset'     => max(-40, min(40, (int) ($settings->valign_offset ?? 0))),
        ];
    }

    /**
     * Extract an 11-character YouTube video id from any of the common inputs:
     *   - plain id                   → "dQw4w9WgXcQ"
     *   - full watch URL             → "https://www.youtube.com/watch?v=dQw4w9WgXcQ"
     *   - short URL                  → "https://youtu.be/dQw4w9WgXcQ"
     *   - embed URL                  → "https://www.youtube.com/embed/dQw4w9WgXcQ"
     *   - shorts URL                 → "https://www.youtube.com/shorts/dQw4w9WgXcQ"
     *   - <iframe …src="…/embed/ID…"> snippet
     *
     * Returns '' when no valid id can be extracted. The 11-char `[A-Za-z0-9_-]`
     * format is the only one accepted to avoid markup injection downstream.
     */
    public static function parseYouTubeId(string $urlOrId): string
    {
        $input = trim($urlOrId);
        if ($input === '') return '';

        // Bare id (no slashes, no spaces, length 11).
        if (preg_match('#^[A-Za-z0-9_-]{11}$#', $input)) {
            return $input;
        }

        // Try common URL/embed patterns in order of specificity.
        $patterns = [
            '#youtu\.be/([A-Za-z0-9_-]{11})#i',                 // short
            '#youtube\.com/(?:watch\?[^"]*v=|embed/|shorts/|v/)([A-Za-z0-9_-]{11})#i',
            '#youtube-nocookie\.com/embed/([A-Za-z0-9_-]{11})#i',
        ];
        foreach ($patterns as $re) {
            if (preg_match($re, $input, $m)) {
                return $m[1];
            }
        }
        return '';
    }

    /**
     * Extract a Vimeo video id (and optional privacy hash) from any of the
     * common inputs:
     *   - bare numeric id       → "76979871"
     *   - public URL            → "https://vimeo.com/76979871"
     *   - private URL (hash)    → "https://vimeo.com/76979871/abc1234"
     *   - hash as query param   → "https://vimeo.com/76979871?h=abc1234"
     *   - player URL            → "https://player.vimeo.com/video/76979871?h=abc1234"
     *   - channel/group paths   → "https://vimeo.com/channels/foo/76979871"
     *   - embed snippet         → "<iframe src='…/video/76979871?h=abc1234'>"
     *
     * Returns ['id' => '', 'h' => ''] when nothing valid is found. The hash is
     * required to embed unlisted videos — Vimeo rejects the load otherwise.
     *
     * @return array{id:string,h:string}
     */
    public static function parseVimeo(string $urlOrId): array
    {
        $input = trim($urlOrId);
        if ($input === '') {
            return ['id' => '', 'h' => ''];
        }

        // Bare numeric id (6-12 digits is the realistic Vimeo range).
        if (preg_match('#^\d{6,12}$#', $input)) {
            return ['id' => $input, 'h' => ''];
        }

        $id   = '';
        $hash = '';

        // Match by URL category, in specificity order. The /manage/videos/
        // route is special-cased because its trailing segment is a section
        // name (general/embed/chapters/…), not a hash — capturing that as a
        // hash would silently corrupt the embed URL.
        if (preg_match('#manage/videos/(\d{6,12})#i', $input, $m)) {
            $id = $m[1];
        } elseif (preg_match('#(?:channels/[^/]+|groups/[^/]+/videos)/(\d{6,12})(?:/([A-Za-z0-9]{6,20}))?#i', $input, $m)) {
            $id   = $m[1];
            $hash = $m[2] ?? '';
        } elseif (preg_match('#player\.vimeo\.com/video/(\d{6,12})(?:/([A-Za-z0-9]{6,20}))?#i', $input, $m)) {
            $id   = $m[1];
            $hash = $m[2] ?? '';
        } elseif (preg_match('#vimeo\.com/(\d{6,12})(?:/([A-Za-z0-9]{6,20}))?#i', $input, $m)) {
            $id   = $m[1];
            $hash = $m[2] ?? '';
        }

        if ($id === '') {
            return ['id' => '', 'h' => ''];
        }

        // A ?h=… query parameter always wins over the path-captured hash —
        // this is how Vimeo themselves disambiguate when both forms appear.
        if (preg_match('#[?&]h=([A-Za-z0-9]{6,20})#i', $input, $m)) {
            $hash = $m[1];
        }

        return ['id' => $id, 'h' => $hash];
    }

    private function presentSplit(object $content, string $mediaField, string $altField, ?object $settings = null): array
    {
        $defaultImg = URLROOT . '/imag/placeholders/default-media.svg';

        // New layout knobs (backwards-compatible — both default to false):
        //   cover_height — image fills the full split height (1:1 with text col)
        //   text_overlay — text floats over the image with a darkened backdrop;
        //                  ideal for hero-style splits on landing pages
        $coverHeight = !empty($settings) && filter_var($settings->cover_height ?? false, FILTER_VALIDATE_BOOLEAN);
        $textOverlay = !empty($settings) && filter_var($settings->text_overlay ?? false, FILTER_VALIDATE_BOOLEAN);

        return [
            'media_url'    => $this->resolveMediaUrl($content->{$mediaField} ?? null, $defaultImg),
            'media_dimensions' => $this->resolveImageDimensions($content->{$mediaField} ?? null),
            'embed_url'    => $this->parseVideoEmbed($content->video_url ?? ''),
            'alt'          => (string)($content->{$altField} ?? ''),
            'cover_height' => $coverHeight,
            'text_overlay' => $textOverlay,
        ];
    }

    private function presentCards(object $content, string $animType, int $animDuration, int $baseDelay): array
    {
        $cards = $this->toArray($content->cards ?? []);
        $out = [];
        foreach ($cards as $i => $cardRaw) {
            $card = is_object($cardRaw) ? $cardRaw : (object) $cardRaw;
            $accent = $this->sanitizeAccent($card->accent ?? null);
            $delay = $baseDelay + ($i * 150);
            $animCardAttr = $animType !== 'none'
                ? sprintf('data-animation="slideUp" style="--animate-duration: %dms; --animate-delay: %dms;"', $animDuration, $delay)
                : '';

            $iconRaw = (string)($card->icon ?? '');
            $isSvg   = str_contains($iconRaw, '<svg');

            $out[] = [
                'title'      => (string)($card->title ?? ''),
                'text'       => (string)($card->text ?? ''),
                'quote'      => (string)($card->quote ?? $card->text ?? ''),
                'name'       => (string)($card->name ?? $card->title ?? ''),
                'role'       => (string)($card->role ?? ''),
                'company'    => (string)($card->company ?? ''),
                'photo_alt'  => (string)($card->photo_alt ?? $card->name ?? $card->title ?? ''),
                'rating'     => max(0, min(5, (int)($card->rating ?? 0))),
                'attribution_url' => $this->safePublicUrl($card->attribution_url ?? ''),
                'text_format' => (string)($card->text_format ?? ''),
                'icon'       => $iconRaw,
                'icon_is_svg' => $isSvg,
                // Custom image from the media library — resolved via the same
                // batch as the other sections; '' falls through to the icon.
                'media_id'   => (int) ($card->media_id ?? 0),
                'media_url'  => $this->resolveMediaUrl($card->media_id ?? null, ''),
                'accent'     => $accent,
                // Soft tint used as the card-icon background. For hex we append
                // an alpha byte; for CSS vars (var(--brand-accent), etc.) we
                // build a color-mix so bg ≠ foreground — otherwise the glyph
                // sits on its own color and disappears.
                'accent_bg'  => $this->softTint($accent),
                'anim_attr'  => $animCardAttr,
            ];
        }
        return $out;
    }

    private function safePublicUrl(mixed $value): string
    {
        if (!is_string($value)) return '';
        $value = trim($value);
        if ($value === '' || str_starts_with($value, '/') || str_starts_with($value, '#')) return $value;
        return preg_match('/\Ahttps?:\/\//i', $value) && filter_var($value, FILTER_VALIDATE_URL) ? $value : '';
    }

    private function presentNews(object $content, string $animType, int $animDuration, int $baseDelay, ?object $settings = null): array
    {
        $settings = $settings ?? (object)[];
        $source = $settings->source ?? 'blog';
        if (!isset($settings->source) && !empty($content->items)) {
            $source = 'manual';
        }

        if ($source === 'blog') {
            $limit = isset($settings->limit) ? max(1, min(6, (int)$settings->limit)) : 3;
            try {
                $blogModel = $this->blogModel ?? new \App\Models\BlogModel();
                $posts = $blogModel->getAll([
                    'status' => 'published',
                    'limit' => $limit,
                    'sort' => 'recent'
                ]);

                $out = [];
                $months = ['Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'];
                foreach ($posts as $i => $post) {
                    $delay = $baseDelay + ($i * 150);
                    $animItemAttr = $animType !== 'none'
                        ? sprintf('data-animation="zoom" style="--animate-duration: %dms; --animate-delay: %dms;"', $animDuration, $delay)
                        : '';

                    $date = '';
                    if (!empty($post->published_at)) {
                        $ts = strtotime((string) $post->published_at);
                        if ($ts) {
                            $date = date('d', $ts) . ' ' . $months[(int) date('n', $ts) - 1] . ', ' . date('Y', $ts);
                        }
                    }

                    $mediaUrl = URLROOT . '/imag/placeholders/default-media.svg';
                    if (!empty($post->thumbnail_url)) {
                        $mediaUrl = str_starts_with($post->thumbnail_url, 'http') ? $post->thumbnail_url : URLROOT . $post->thumbnail_url;
                    }

                    $out[] = [
                        'title'     => (string) ($post->title ?? ''),
                        'excerpt'   => (string) ($post->excerpt ?: mb_strimwidth(strip_tags((string) ($post->content ?? '')), 0, 120, '…')),
                        'date'      => $date,
                        'url'       => URLROOT . '/blog/' . ($post->slug ?? ''),
                        'media_url' => $mediaUrl,
                        'anim_attr' => $animItemAttr,
                    ];
                }
                return $out;
            } catch (\Throwable $e) {
                error_log('[news_grid] failed to fetch dynamic blog posts: ' . $e->getMessage());
            }
        }

        $items = $this->toArray($content->items ?? []);
        $defaultImg = URLROOT . '/imag/placeholders/default-media.svg';
        $out = [];
        foreach ($items as $i => $itemRaw) {
            $item = is_object($itemRaw) ? $itemRaw : (object) $itemRaw;
            $delay = $baseDelay + ($i * 150);
            $animItemAttr = $animType !== 'none'
                ? sprintf('data-animation="zoom" style="--animate-duration: %dms; --animate-delay: %dms;"', $animDuration, $delay)
                : '';
            $out[] = [
                'title'     => (string)($item->title ?? ''),
                'excerpt'   => (string)($item->excerpt ?? ''),
                'date'      => (string)($item->date ?? ''),
                'url'       => (string)($item->url ?? ''),
                'media_url' => $this->resolveMediaUrl($item->media_id ?? null, $defaultImg),
                'anim_attr' => $animItemAttr,
            ];
        }
        return $out;
    }

    private function presentContact(object $content, object $settings): array
    {
        $darkMode = !empty($settings->dark_mode);
        return [
            'dark_mode'    => $darkMode,
            'swap_columns' => !empty($settings->swap_columns),
            'bg_color'     => $this->sanitizeHex($settings->background_color ?? null)
                             ?: ($darkMode ? 'var(--brand-navy)' : 'var(--bg-light, #f9fafb)'),
            'text_color'   => $darkMode ? '#fff' : 'var(--brand-navy)',
            'muted_color'  => $darkMode ? '#cbd5e1' : '#64748b',
        ];
    }

    // ─── Media batch loading ─────────────────────────────────────────────

    private function loadMediaBatch(array $sections): void
    {
        // Extraction lives in SectionMedia so the permanent-delete orphan
        // cleanup scans for exactly the same keys this presenter renders —
        // one source of truth, no drift.
        $ids = [];
        foreach ($sections as $s) {
            $content = is_object($s->content) ? $s->content : (object)($s->content ?? []);
            foreach (\App\Core\SectionMedia::idsFrom([$content, ((array) ($s->settings ?? []))['responsive_design'] ?? []]) as $id) {
                $ids[] = $id;
            }
        }
        $this->mediaMap = $ids ? $this->media->findByIds(array_unique($ids)) : [];
    }

    private function resolveMediaUrl(mixed $id, string $fallback): string
    {
        if (empty($id)) return $fallback;
        $row = $this->mediaMap[(int) $id] ?? null;
        if (!$row || empty($row->url)) return $fallback;
        return str_starts_with($row->url, 'http') ? $row->url : URLROOT . $row->url;
    }

    /** @return array{width:int,height:int}|null */
    private function resolveImageDimensions(mixed $mediaId): ?array
    {
        $id = (int) $mediaId;
        if (array_key_exists($id, $this->imageDimensions)) {
            return $this->imageDimensions[$id];
        }

        $media = $this->mediaMap[$id] ?? null;
        $path = $media->file_path ?? '';
        if (!str_starts_with((string) ($media->mime ?? ''), 'image/') || $path === '') {
            return $this->imageDimensions[$id] = null;
        }

        $localPath = realpath($path);
        $uploads = realpath(APPROOT . '/uploads');
        if (!$localPath || !$uploads || !str_starts_with($localPath, $uploads . DIRECTORY_SEPARATOR) || !is_file($localPath)) {
            return $this->imageDimensions[$id] = null;
        }

        $size = @getimagesize($localPath);
        return $this->imageDimensions[$id] = ($size && $size[0] > 0 && $size[1] > 0)
            ? ['width' => $size[0], 'height' => $size[1]]
            : null;
    }

    // ─── Helpers ─────────────────────────────────────────────────────────

    private function sanitizeHex(mixed $v): string
    {
        return (is_string($v) && preg_match('/^#[0-9A-Fa-f]{3,8}$/', $v)) ? $v : '';
    }

    private function sanitizeMinHeight(?string $v): string
    {
        // Allow only "<number>vh|vw|px|%|em|rem" — anything else falls through.
        if (is_string($v) && preg_match('/^[0-9]+(\.[0-9]+)?(vh|vw|px|%|em|rem)$/', $v)) {
            return $v;
        }
        return '';
    }

    /**
     * Accept a #hex color or a CSS var() reference; anything else (including
     * the empty string, which the editor saves when the admin chose "Color de
     * la marca") falls back to the global brand-accent token. That fallback
     * is the contract that lets cards inherit Identidad Visual changes at
     * render time instead of locking in a stale hex value.
     */
    /**
     * Build a soft (~12%) tint of the accent color to use as the icon
     * pill background. For hex we append the legacy "20" alpha byte (back-
     * compatible). For CSS vars / token references we use color-mix so the
     * background is visibly distinct from the icon glyph color.
     */
    private function softTint(string $accent): string
    {
        if ($accent === '') {
            return '';
        }
        if (str_starts_with($accent, '#')) {
            return $accent . '20';
        }
        return "color-mix(in srgb, {$accent} 12%, transparent)";
    }

    private function sanitizeAccent(?string $v): string
    {
        if (is_string($v) && preg_match('/^(?:#[0-9A-Fa-f]{3,8}|var\(--[A-Za-z0-9_-]+\))$/', $v)) {
            return $v;
        }
        return 'var(--brand-accent)';
    }

    /** Parse YouTube / Vimeo URLs to their embed equivalent. */
    private function parseVideoEmbed(string $url): string
    {
        if ($url === '') return '';
        if (str_contains($url, 'youtube.com/watch')) {
            if (preg_match('/v=([^&]+)/', $url, $m)) {
                return 'https://www.youtube.com/embed/' . $m[1];
            }
        } elseif (str_contains($url, 'youtu.be/')) {
            if (preg_match('/youtu\.be\/([^?]+)/', $url, $m)) {
                return 'https://www.youtube.com/embed/' . $m[1];
            }
        } elseif (str_contains($url, 'vimeo.com/')) {
            if (preg_match('/vimeo\.com\/(\d+)/', $url, $m)) {
                return 'https://player.vimeo.com/video/' . $m[1];
            }
        }
        return $url;
    }

    /** Coerce stdClass / array to array uniformly. */
    private function toArray(mixed $v): array
    {
        if (is_array($v)) return $v;
        if (is_object($v)) return (array) $v;
        return [];
    }

    /**
     * Hydrate the custom_form section: load the chosen form + its fields
     * and stamp the CSRF token + time-trap timestamp so the embedded
     * <form> shares the exact same defense surface as standalone /form/:slug.
     *
     * Returns null-form when the selection points to a disabled or deleted
     * form so the template can render a friendly placeholder instead of
     * crashing the page.
     */
    private function presentCustomForm(object $content): array
    {
        $title    = (string) ($content->heading  ?? '');
        $subtitle = (string) ($content->subtitle ?? '');
        $formId   = (int) ($content->selected_form_id ?? 0);

        // Editor-controlled typography for heading + subtitle.
        $sizes = ['small', 'medium', 'large'];
        $headingSize    = in_array($content->heading_size    ?? null, $sizes, true) ? (string) $content->heading_size    : 'medium';
        $subtitleSize   = in_array($content->subtitle_size   ?? null, $sizes, true) ? (string) $content->subtitle_size   : 'medium';
        // Empty string = "use the CSS default" (no inline style). Anything
        // not matching the hex regex falls back to ''.
        $headingColor   = \App\Services\ThemeSanitizer::hexOr($content->heading_color   ?? null, '');
        $subtitleColor  = \App\Services\ThemeSanitizer::hexOr($content->subtitle_color  ?? null, '');

        $form   = null;
        $fields = [];
        $theme  = null;
        if ($formId > 0) {
            try {
                $fm  = new \App\Models\FormModel();
                $row = $fm->findById($formId);
                if ($row && empty($row->deleted_at) && !empty($row->is_enabled)) {
                    $form   = $row;
                    $fields = $fm->listFields((int) $row->id);

                    // Decode + sanitize theme so the embedded form gets the
                    // same visual treatment as /form/:slug standalone.
                    // Mirrors FormSubmitController::show() so a value bad
                    // enough to crash one renderer crashes neither.
                    if (!empty($row->theme_json)) {
                        $rawTheme = json_decode((string) $row->theme_json, true);
                        if (is_array($rawTheme)) {
                            $theme = \App\Services\ThemeSanitizer::sanitize($rawTheme);
                            if (!empty($theme['background_media_id'])) {
                                $mediaItem = (new \App\Models\MediaModel())->findById((int) $theme['background_media_id']);
                                if ($mediaItem) $theme['background_image_url'] = $mediaItem->url;
                            }
                            if (!empty($theme['video_url'])) {
                                $theme['youtube_id'] = self::parseYouTubeId($theme['video_url']);
                                $vimeo = self::parseVimeo($theme['video_url']);
                                $theme['vimeo_id'] = $vimeo['id'];
                                $theme['vimeo_h']  = $vimeo['h'];
                            }
                            if (!empty($theme['header_video_url'])) {
                                $theme['header_video_youtube_id'] = self::parseYouTubeId($theme['header_video_url']);
                                $vimeoHeader = self::parseVimeo($theme['header_video_url']);
                                $theme['header_video_vimeo_id'] = $vimeoHeader['id'];
                                $theme['header_video_vimeo_h']  = $vimeoHeader['h'];
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                error_log('[sections] custom_form load failed: ' . $e->getMessage());
            }
        }

        return [
            'title'           => $title,
            'subtitle'        => $subtitle,
            'heading_size'    => $headingSize,
            'subtitle_size'   => $subtitleSize,
            'heading_color'   => $headingColor,
            'subtitle_color'  => $subtitleColor,
            'form'            => $form,
            'fields'          => $fields,
            'theme'           => $theme,
            'csrf'            => \App\Core\Security::csrfToken(),
            'form_t'          => (int) (microtime(true) * 1000),
        ];
    }
}
