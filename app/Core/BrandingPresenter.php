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

use App\Services\BrandColorLibrary;

/**
 * Corporate branding palette.
 *
 * Centralizes the ~22 color tokens that drive the public site's look.
 * Storage lives in the `settings` table under the `brand_colors` key as a
 * flat JSON map (token => "#hex"). This class is the only place that knows
 * the schema:
 *
 *   - DEFAULTS  — full palette baked in PHP so a fresh install renders
 *                 correctly without any DB row.
 *   - sanitize  — drops any value that isn't a valid 6-digit hex and falls
 *                 back to the default. Used at write time (settings save)
 *                 and at read time (defense in depth, in case the row was
 *                 hand-edited).
 *   - palette   — merge of stored values + defaults; always returns a
 *                 complete map, never undefined keys.
 *   - cssVars   — maps tokens to CSS custom property names (--brand-*).
 *   - rootBlock — ready-to-emit ":root { … }" string for inline injection
 *                 inside a <style nonce="…"> tag in <head>.
 *   - contrast  — WCAG 2.x luminance contrast ratio between two hex colors,
 *                 used to surface accessibility warnings in the admin UI.
 *
 * Twig templates never need to touch any of this — the controller hands
 * down `brand_root_css` as a pre-rendered string and `brand` as a flat
 * map for the editor form.
 */
class BrandingPresenter
{
    /** @var array<string,string> token => default #rrggbb */
    public const DEFAULTS = [
        // Brand identity
        'primary'                 => '#0d47a1',
        'secondary'               => '#1c2234',
        'accent'                  => '#20c997',

        // Surfaces
        'bg_body'                 => '#f8fbff',
        'bg_section'              => '#ffffff',
        'bg_card'                 => '#ffffff',
        'border'                  => '#e2e8f0',

        // Text
        'text_body'               => '#1a202c',
        'text_muted'              => '#5a6a82',
        'text_heading'            => '#1a202c',

        // Links
        'link'                    => '#0d47a1',
        'link_hover'              => '#20c997',

        // Primary button
        'btn_primary_bg'          => '#0d47a1',
        'btn_primary_text'        => '#ffffff',
        'btn_primary_hover_bg'    => '#0a3a82',

        // Secondary button
        'btn_secondary_bg'        => '#ffffff',
        'btn_secondary_text'      => '#0d47a1',
        'btn_secondary_hover_bg'  => '#f1f5f9',

        // Footer
        'footer_bg'               => '#0d47a1',
        'footer_text'             => '#e6e7ea',
        'footer_btn_bg'           => '#20c997',
        'footer_btn_hover'        => '#17a589',

        // Header / menu
        'menu_bg'                 => '#ffffff',
        // Background of the header BEFORE scroll (transparent state). Only
        // applied when brand_menu_styles.bg_trans_enabled === '1'; otherwise
        // the header stays transparent. Default is a sane dark value used only
        // as the swatch starting point.
        'menu_bg_trans'           => '#1c2234',
        'menu_link'               => '#1c2234',
        'menu_link_hover'         => '#20c997',
        'menu_link_trans'         => '#ffffff',
        'menu_link_trans_hover'   => '#20c997',
        'menu_btn_bg'             => '#20c997',
        'menu_btn_text'           => '#ffffff',
        'menu_btn_hover_bg'       => '#17a589',
        // CTA button — transparent state (before scroll, over the hero). The
        // menu_btn_* trio above is now the SCROLLED state; these mirror it for
        // the initial transparent header so contrast can differ per state.
        'menu_btn_trans_bg'       => '#20c997',
        'menu_btn_trans_text'     => '#ffffff',
        'menu_btn_trans_hover_bg' => '#17a589',

        // Mobile / burger menu (tablet & phone). Defaults mirror what was
        // previously hardcoded in the templates; these tokens replace the
        // old !important rules so admins can rebrand the mobile drawer.
        'burger_color'            => '#ffffff',
        'burger_color_scrolled'   => '#1c2234',
        'mobile_menu_bg'          => '#1c2234',
        'mobile_menu_link'        => '#ffffff',
        'mobile_menu_link_hover'  => '#20c997',
        'mobile_submenu_bg'       => '#252b40',
    ];

    /** @var array{font_heading:string,font_body:string,size_body:string,size_heading:string,weight_heading:string,weight_body:string} */
    public const TYPOGRAPHY_DEFAULTS = [
        'font_heading'   => 'Inter',
        'font_body'      => 'Inter',
        'size_body'      => '16px',
        'size_heading'   => '1.0',
        'weight_heading' => '700',
        'weight_body'    => '400',
    ];

    /** Standard font-weight whitelist for heading/body typography. */
    public const ALLOWED_WEIGHTS = ['300', '400', '500', '600', '700', '800'];

    /**
     * Premium menu styling — stored under its own `brand_menu_styles` settings
     * key (never mixed into brand_colors, which is a pure #hex map, nor into
     * menu_style, which carries header behavior). Injected into :root as
     * --menu-* CSS variables and consumed by the public header in base.twig.
     *
     * @var array<string,string>
     */
    public const MENU_STYLE_DEFAULTS = [
        'text_transform'   => 'none',        // none | uppercase | lowercase | capitalize
        'text_decoration'  => 'animated',    // animated | none | static | static-hover
        'font_size'        => '15px',        // 12px - 22px
        'font_weight'      => '600',         // 400 | 500 | 600 | 700 | 800
        'letter_spacing'   => '0px',         // 0px | 0.5px | 1px | 1.5px | 2px
        'item_spacing'     => '20px',        // 10px - 40px
        'dropdown_radius'  => '12px',        // 0px | 4px | 8px | 12px | 16px
        'bg_trans_enabled' => '0',           // 0 | 1 — paint menu_bg_trans before scroll

        // Premium link/button styling. link_style switches the whole menu
        // between plain text links, outlined buttons and solid (filled) buttons.
        // The remaining keys only take effect when link_style !== 'text'.
        'link_style'        => 'text',       // text | outline | solid
        'link_border_width' => '1px',        // 1px | 2px | 3px
        'link_border_radius'=> '6px',        // 0px | 4px | 6px | 8px | 12px | 30px (capsule)
        'link_padding_y'    => '8px',        // 4px - 16px
        'link_padding_x'    => '16px',       // 8px - 28px
    ];

    /**
     * Extended (Davana-style) multi-layer header fields. Stored alongside the
     * classic header behavior inside the `menu_style` settings key. When
     * `header_layout` is absent the header renders in classic mode, so adding
     * these defaults is fully backward compatible for existing sites.
     *
     * Colors are NOT here: the Middle Bar CTA reuses the computed `$cta` object
     * (brand_colors palette) and the Top Bar social links reuse the normalized
     * `$social` array from Controller::prepareFooter().
     *
     * @var array<string,string>
     */
    public const HEADER_EXTENDED_DEFAULTS = [
        'header_layout'         => 'classic',   // classic | extended

        // Top bar: schedule text, corporate link, social icons.
        'top_bar_enabled'       => 0,         // 0 | 1
        'top_bar_schedule_text' => '',
        'top_bar_schedule_icon' => '',          // IconService string (e.g. fa:solid:clock)
        'top_bar_link_text'     => '',
        'top_bar_link_url'      => '',
        'top_bar_link_icon'     => '',
        'top_bar_social'        => 1,         // 0 | 1 — show footer social links

        // Middle bar: two quick-contact cards (email / phone with support icon).
        'contact_card1_enabled' => 0,
        'contact_card1_title'   => '',
        'contact_card1_text'    => '',
        'contact_card1_icon'    => '',
        'contact_card2_enabled' => 0,
        'contact_card2_title'   => '',
        'contact_card2_text'    => '',
        'contact_card2_icon'    => '',

        // Middle bar logo presentation: max height (px) and alignment. When
        // alignment is 'center' the middle bar flows vertically (logo on top,
        // contact cards below, CTA last) via pure CSS in the public header.
        'logo_max_width' => null,
        'logo_tablet_height' => 0,
        'logo_tablet_width' => 0,
        'logo_scroll_height' => 0,
        'extended_logo_size'      => 40,        // 16–150, max-height in px
        'extended_logo_alignment' => 'left',    // left | center

        // Float the extended header transparently over the hero (home only),
        // collapsing to a solid sticky nav on scroll. Off keeps the in-flow
        // solid header. Affects the middle + bottom bars; the top bar keeps
        // its color. Reuses the existing trans/scrolled color tokens.
        'extended_transparent_hero' => 0,       // 0 | 1

        // Bottom bar: extra info (address/location) + search toggle.
        'bottom_bar_extra_text'     => '',
        'bottom_bar_extra_icon'     => '',
        'bottom_bar_search_enabled' => 0,

        // Scroll behavior of the extended header. Drives a data-scroll-behavior
        // attribute consumed by pure-CSS selectors in header.view.php.
        'extended_scroll_behavior'  => 'sticky_navigation_only', // sticky_navigation_only | sticky_all | sticky_middle_navigation
    ];

    /** @var array<int,string> */
    public const ALLOWED_FONTS = [
        'Inter',
        'Outfit',
        'Roboto',
        'Montserrat',
        'Playfair Display',
        'Lora',
        'Merriweather',
        'Plus Jakarta Sans',
        'Work Sans',
        'Syne',
        'Poppins',
        'Open Sans',
        'Lato',
        'Oswald',
        'Raleway',
        'Noto Sans',
        'Ubuntu',
        'Quicksand',
        'Heebo',
        'PT Serif',
        'Cinzel',
        'Cormorant Garamond',
        'Montserrat Alternates',
        'Cabin',
        'Nunito',
        'Rubik',
        'Kanit',
        'Fira Sans',
        'Jost',
        'DM Sans',
    ];

    /**
     * Token → CSS custom property name. Lives here so neither controllers
     * nor templates need to memorize naming conventions.
     *
     * @var array<string,string>
     */
    private const TOKEN_TO_VAR = [
        'primary'                => '--brand-primary',
        'secondary'              => '--brand-secondary',
        'accent'                 => '--brand-accent',

        'bg_body'                => '--bg-body',
        'bg_section'             => '--bg-section',
        'bg_card'                => '--bg-card',
        'border'                 => '--border',

        'text_body'              => '--text-body',
        'text_muted'             => '--text-muted',
        'text_heading'           => '--text-heading',

        'link'                   => '--link',
        'link_hover'             => '--link-hover',

        'btn_primary_bg'         => '--btn-primary-bg',
        'btn_primary_text'       => '--btn-primary-text',
        'btn_primary_hover_bg'   => '--btn-primary-hover-bg',

        'btn_secondary_bg'       => '--btn-secondary-bg',
        'btn_secondary_text'     => '--btn-secondary-text',
        'btn_secondary_hover_bg' => '--btn-secondary-hover-bg',

        'footer_bg'              => '--footer-bg',
        'footer_text'            => '--footer-text',
        'footer_btn_bg'          => '--footer-btn-bg',
        'footer_btn_hover'       => '--footer-btn-hover',

        'menu_bg'                => '--menu-bg',
        'menu_link'              => '--menu-link',
        'menu_link_hover'        => '--menu-link-hover',
        'menu_link_trans'        => '--menu-link-trans',
        'menu_link_trans_hover'  => '--menu-link-trans-hover',
        'menu_btn_bg'            => '--menu-btn-bg',
        'menu_btn_text'          => '--menu-btn-text',
        'menu_btn_hover_bg'      => '--menu-btn-hover-bg',
        'menu_btn_trans_bg'      => '--menu-btn-trans-bg',
        'menu_btn_trans_text'    => '--menu-btn-trans-text',
        'menu_btn_trans_hover_bg'=> '--menu-btn-trans-hover-bg',

        'burger_color'           => '--burger-color',
        'burger_color_scrolled'  => '--burger-color-scrolled',
        'mobile_menu_bg'         => '--mobile-menu-bg',
        'mobile_menu_link'       => '--mobile-menu-link',
        'mobile_menu_link_hover' => '--mobile-menu-link-hover',
        'mobile_submenu_bg'      => '--mobile-submenu-bg',
    ];

    /**
     * UI organization for the admin editor. Tabs in the order they render.
     *
     * `description` (per group) and `help` (per token) feed the contextual
     * help system in the admin view — they are optional copy for non-technical
     * users, never used at render time on the public site.
     *
     * @return array<int,array{key:string,label:string,icon:string,description?:string,tokens:array<int,array{key:string,label:string,help?:string,pair?:string,subgroup?:string}>}>
     */
    public static function groups(): array
    {
        return [
            [
                'key' => 'brand', 'label' => 'Marca', 'icon' => 'palette',
                'description' => 'Define los colores base de tu marca. Se usan en botones principales, enlaces destacados, títulos, eyebrows y elementos visuales clave del sitio.',
                'tokens' => [
                    ['key' => 'primary',   'label' => 'Color primario',   'help' => 'Color principal de la marca. Aparece en botones primarios, enlaces destacados y elementos clave.'],
                    ['key' => 'secondary', 'label' => 'Color secundario', 'help' => 'Color de apoyo. Se usa en fondos oscuros, navbar transparente y el hero.'],
                    ['key' => 'accent',    'label' => 'Color de acento',  'help' => 'Color para resaltar acciones, eyebrow del hero y líneas decorativas.'],
                ],
            ],
            [
                'key' => 'text', 'label' => 'Textos', 'icon' => 'type',
                'description' => 'Controla la apariencia de títulos, párrafos y textos secundarios. Usa colores con buen contraste para mantener una lectura cómoda.',
                'tokens' => [
                    ['key' => 'text_body',    'label' => 'Texto principal', 'pair' => 'bg_body', 'help' => 'Cuerpo de párrafos y textos largos. Debe contrastar bien con el fondo del sitio.'],
                    ['key' => 'text_heading', 'label' => 'Color de títulos','pair' => 'bg_body', 'help' => 'Títulos y subtítulos. Suele ir oscuro sobre fondo claro.'],
                    ['key' => 'text_muted',   'label' => 'Texto secundario','pair' => 'bg_body', 'help' => 'Textos secundarios: descripciones de tarjetas, ayudas, notas.'],
                ],
            ],
            [
                'key' => 'links', 'label' => 'Enlaces', 'icon' => 'link',
                'description' => 'Define cómo se ven los vínculos dentro del contenido del sitio, incluyendo enlaces normales y el estado al pasar el cursor.',
                'tokens' => [
                    ['key' => 'link',       'label' => 'Color de enlaces',          'pair' => 'bg_body', 'help' => 'Enlaces dentro del contenido (no los del menú).'],
                    ['key' => 'link_hover', 'label' => 'Color de enlaces (hover)',  'pair' => 'bg_body', 'help' => 'Color del enlace cuando el usuario pasa el cursor encima.'],
                ],
            ],
            [
                'key' => 'buttons', 'label' => 'Botones', 'icon' => 'mouse-pointer-click',
                'description' => 'Controla la apariencia de los botones y llamadas a la acción. Estos colores influyen directamente en la claridad y la conversión del sitio.',
                'tokens' => [
                    ['key' => 'btn_primary_bg',         'label' => 'Botón primario — fondo',         'pair' => 'btn_primary_text', 'help' => 'Fondo del botón primario (CTA principal del hero, formularios, etc.).'],
                    ['key' => 'btn_primary_text',       'label' => 'Botón primario — texto',                                       'help' => 'Color del texto sobre el botón primario.'],
                    ['key' => 'btn_primary_hover_bg',   'label' => 'Botón primario — hover',         'pair' => 'btn_primary_text', 'help' => 'Fondo del botón primario al pasar el cursor.'],
                    ['key' => 'btn_secondary_bg',       'label' => 'Botón secundario — fondo',       'pair' => 'btn_secondary_text', 'help' => 'Fondo del botón secundario (acciones complementarias).'],
                    ['key' => 'btn_secondary_text',     'label' => 'Botón secundario — texto',                                       'help' => 'Color del texto y borde del botón secundario.'],
                    ['key' => 'btn_secondary_hover_bg', 'label' => 'Botón secundario — hover',       'pair' => 'btn_secondary_text', 'help' => 'Fondo del botón secundario al pasar el cursor.'],
                ],
            ],
            [
                'key' => 'menu', 'label' => 'Menú', 'icon' => 'menu',
                'description' => 'Modifica los colores del header en sus dos estados ("fijo" y "transparente") y del menú móvil / burger que aparece en tablets y celulares.',
                'tokens' => [
                    // ── Estado transparente (sobre el hero, antes del scroll) ──
                    // Mismo orden de filas que la columna "scrolled" para que el
                    // grid comparativo del editor alinee fila a fila.
                    ['key' => 'menu_bg_trans',           'subgroup' => 'trans', 'label' => 'Fondo del header (transparente)',          'pair' => 'menu_link_trans',     'help' => 'Color de fondo del header mientras aún está arriba (sobre el hero). Solo se aplica si activas el interruptor "Usar color de fondo antes del scroll" en la Configuración Premium del Menú; de lo contrario el header permanece transparente.'],
                    ['key' => 'menu_link_trans',         'subgroup' => 'trans', 'label' => 'Color de enlaces (transparente)',          'pair' => 'menu_bg_trans',       'help' => 'Enlaces del menú cuando aún está transparente, sobre el hero.'],
                    ['key' => 'menu_link_trans_hover',   'subgroup' => 'trans', 'label' => 'Enlaces — hover / activo (transparente)',  'pair' => 'menu_bg_trans',       'help' => 'Hover de enlaces en estado transparente. Se reutiliza para el ítem activo.'],
                    ['key' => 'menu_btn_trans_bg',       'subgroup' => 'trans', 'label' => 'Botón CTA — fondo (transparente)',         'pair' => 'menu_btn_trans_text', 'help' => 'Fondo del botón CTA mientras el header está sobre el hero (antes del scroll).'],
                    ['key' => 'menu_btn_trans_text',     'subgroup' => 'trans', 'label' => 'Botón CTA — texto (transparente)',                                          'help' => 'Color del texto del botón CTA en estado transparente.'],
                    ['key' => 'menu_btn_trans_hover_bg', 'subgroup' => 'trans', 'label' => 'Botón CTA — hover (transparente)',         'pair' => 'menu_btn_trans_text', 'help' => 'Fondo del botón CTA al pasar el cursor en estado transparente.'],
                    ['key' => 'burger_color',            'subgroup' => 'trans', 'label' => 'Color del burger (transparente)',          'pair' => 'menu_bg_trans',       'help' => 'Color de las tres líneas del menú burger cuando el header está sobre el hero (no scrolled).'],

                    // ── Estado fijo (tras el scroll) ──
                    ['key' => 'menu_bg',                 'subgroup' => 'scrolled', 'label' => 'Fondo del header (scrolled)',           'pair' => 'menu_link',    'help' => 'Fondo del header cuando el usuario ya hizo scroll.'],
                    ['key' => 'menu_link',               'subgroup' => 'scrolled', 'label' => 'Color de enlaces (scrolled)',           'pair' => 'menu_bg',      'help' => 'Enlaces del menú en estado fijo.'],
                    ['key' => 'menu_link_hover',         'subgroup' => 'scrolled', 'label' => 'Enlaces — hover / activo (scrolled)',   'pair' => 'menu_bg',      'help' => 'Hover de enlaces en estado fijo. Se reutiliza para el ítem activo.'],
                    ['key' => 'menu_btn_bg',             'subgroup' => 'scrolled', 'label' => 'Botón CTA — fondo (scrolled)',          'pair' => 'menu_btn_text','help' => 'Fondo del botón CTA cuando el header ya hizo scroll — también se aplica al CTA dentro del menú móvil.'],
                    ['key' => 'menu_btn_text',           'subgroup' => 'scrolled', 'label' => 'Botón CTA — texto (scrolled)',                                    'help' => 'Color del texto del botón CTA en estado fijo, en desktop y dentro del menú móvil.'],
                    ['key' => 'menu_btn_hover_bg',       'subgroup' => 'scrolled', 'label' => 'Botón CTA — hover (scrolled)',          'pair' => 'menu_btn_text','help' => 'Fondo del botón CTA al pasar el cursor en estado fijo.'],
                    ['key' => 'burger_color_scrolled',   'subgroup' => 'scrolled', 'label' => 'Color del burger (scrolled)',           'pair' => 'menu_bg',      'help' => 'Color del burger cuando el header ya se hizo opaco al hacer scroll.'],

                    // ── Panel móvil desplegable ──
                    ['key' => 'mobile_menu_bg',          'subgroup' => 'mobile', 'label' => 'Fondo del panel',          'pair' => 'mobile_menu_link', 'help' => 'Fondo del panel que se despliega cuando el usuario toca el burger.'],
                    ['key' => 'mobile_menu_link',        'subgroup' => 'mobile', 'label' => 'Color de enlaces',         'pair' => 'mobile_menu_bg',   'help' => 'Color de los enlaces dentro del panel móvil.'],
                    ['key' => 'mobile_menu_link_hover',  'subgroup' => 'mobile', 'label' => 'Enlaces — hover / activo',  'pair' => 'mobile_menu_bg',   'help' => 'Color del enlace al pasar el dedo, y del enlace activo dentro del panel móvil.'],
                    ['key' => 'mobile_submenu_bg',       'subgroup' => 'mobile', 'label' => 'Fondo de submenús',                                      'help' => 'Color de fondo de los desplegables internos dentro del menú móvil.'],
                ],
            ],
            [
                'key' => 'footer', 'label' => 'Footer', 'icon' => 'layout',
                'description' => 'Controla los colores del pie de página: fondo, texto, botones y enlaces de cierre.',
                'tokens' => [
                    ['key' => 'footer_bg',         'label' => 'Footer — fondo',                              'help' => 'Color de fondo del pie de página.'],
                    ['key' => 'footer_text',       'label' => 'Footer — texto',         'pair' => 'footer_bg', 'help' => 'Color del texto y enlaces del footer.'],
                    ['key' => 'footer_btn_bg',     'label' => 'Footer — botón fondo',   'pair' => 'footer_bg', 'help' => 'Fondo del botón del footer (suele ser una CTA secundaria).'],
                    ['key' => 'footer_btn_hover',  'label' => 'Footer — botón hover',   'pair' => 'footer_bg', 'help' => 'Fondo del botón del footer al pasar el cursor.'],
                ],
            ],
            [
                'key' => 'surfaces', 'label' => 'Fondos', 'icon' => 'layers',
                'description' => 'Define los colores de fondo del sitio y sus contenedores. Ayudan a separar visualmente bloques y mejorar la lectura.',
                'tokens' => [
                    ['key' => 'bg_body',    'label' => 'Fondo general',       'help' => 'Color de fondo de la página detrás de las secciones.'],
                    ['key' => 'bg_section', 'label' => 'Fondo de secciones',  'help' => 'Fondo de secciones individuales (servicios, contenido).'],
                    ['key' => 'bg_card',    'label' => 'Fondo de tarjetas',   'help' => 'Color de fondo de cards y bloques destacados.'],
                ],
            ],
            [
                'key' => 'general', 'label' => 'Elementos', 'icon' => 'square',
                'description' => 'Detalles visuales complementarios: bordes, divisores y elementos secundarios.',
                'tokens' => [
                    ['key' => 'border', 'label' => 'Bordes y separadores', 'help' => 'Color de bordes de tarjetas, líneas divisorias y separadores.'],
                ],
            ],
            [
                // Special panel: no color tokens, just image-picker fields for
                // logos & favicon. Stored under the existing `seo` settings
                // key for back-compat with header.view.php / Controller.php.
                'key' => 'logos', 'label' => 'Logos y Favicon', 'icon' => 'image',
                'description' => 'Logotipos del sitio y favicon del navegador. Sube versiones nítidas con fondo transparente cuando sea posible.',
                'tokens' => [],
            ],
            [
                // Special panel: brand icon library. CRUD lives in its own AJAX
                // endpoints (CustomIconController) and is included as a partial
                // — the surrounding branding <form> never submits this data.
                'key' => 'brand_icons', 'label' => 'Iconos de la marca', 'icon' => 'image-plus',
                'description' => 'Iconos propios subidos por la marca. Disponibles en el selector de iconos del CMS (cards, menús, banners). SVG ≤ 100 KB, PNG/WebP ≤ 50 KB.',
                'tokens' => [],
            ],
            [
                'key' => 'design_system', 'label' => 'Sistema de diseño', 'icon' => 'sliders-horizontal',
                'description' => 'Define medidas globales seguras para el ancho del contenido, separación, tarjetas, esquinas y sombras. Los ajustes expresos de cada sección siguen teniendo prioridad.',
                'tokens' => [],
            ],
        ];
    }

    /**
     * Coerce an arbitrary input map into a full, valid palette. Unknown keys
     * are dropped, invalid hex values are replaced with the default.
     *
     * Accepts both arrays and stdClass (settings storage round-trips through
     * json_decode without `true`, so reads come back as objects).
     *
     * @param  mixed $input array|object|null
     * @return array<string,string>
     */
    public static function sanitize($input): array
    {
        $out = self::DEFAULTS;
        if ($input === null) return $out;

        $arr = is_object($input) ? get_object_vars($input) : (is_array($input) ? $input : []);
        foreach (self::DEFAULTS as $token => $default) {
            if (!array_key_exists($token, $arr)) continue;
            $val = $arr[$token];
            $out[$token] = self::isValidHex($val) ? strtolower((string) $val) : $default;
        }
        return $out;
    }

    /** True if $v is a 6-digit hex string ("#rrggbb"). 3-digit shorthand rejected for clarity. */
    public static function isValidHex($v): bool
    {
        return is_string($v) && (bool) preg_match('/^#[0-9A-Fa-f]{6}$/', $v);
    }

    // ── Harmonic color distribution ──────────────────────────────────────────
    //
    // Optional feature: from the three brand colors (primary/secondary/accent)
    // the admin can auto-generate the full palette using HSL harmony + WCAG
    // contrast for text legibility. Config (on/off + light/dark mode) is stored
    // SEPARATELY under the `brand_distribution` settings key — never inside the
    // `brand_colors` palette, which must stay a pure token=>hex map.

    /** Config defaults for the distribution feature. */
    public const DISTRIBUTION_DEFAULTS = ['auto' => '0', 'mode' => 'light'];
    public const DISTRIBUTION_MODES    = ['light', 'dark'];

    /**
     * Coerce the distribution config into a safe {auto, mode} map.
     * Anything out of range collapses to the default.
     *
     * @param  mixed $input array|object|null
     * @return array{auto:string,mode:string}
     */
    public static function sanitizeDistribution($input): array
    {
        $arr  = is_object($input) ? get_object_vars($input) : (is_array($input) ? $input : []);
        $auto = (string) ($arr['auto'] ?? '0') === '1' ? '1' : '0';
        $mode = in_array($arr['mode'] ?? null, self::DISTRIBUTION_MODES, true)
              ? (string) $arr['mode']
              : 'light';
        return ['auto' => $auto, 'mode' => $mode];
    }

    /**
     * Convert "#rrggbb" to [h, s, l] with h ∈ [0,360), s,l ∈ [0,1].
     * Invalid input falls back to black.
     *
     * @return array{0:float,1:float,2:float}
     */
    public static function hexToHsl(string $hex): array
    {
        if (!self::isValidHex($hex)) return [0.0, 0.0, 0.0];
        $r = hexdec(substr($hex, 1, 2)) / 255.0;
        $g = hexdec(substr($hex, 3, 2)) / 255.0;
        $b = hexdec(substr($hex, 5, 2)) / 255.0;

        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l   = ($max + $min) / 2.0;
        $d   = $max - $min;

        if ($d == 0.0) return [0.0, 0.0, $l];

        $s = $l > 0.5 ? $d / (2.0 - $max - $min) : $d / ($max + $min);
        if ($max === $r) {
            $h = (($g - $b) / $d) + ($g < $b ? 6.0 : 0.0);
        } elseif ($max === $g) {
            $h = (($b - $r) / $d) + 2.0;
        } else {
            $h = (($r - $g) / $d) + 4.0;
        }
        return [$h * 60.0, $s, $l];
    }

    /**
     * Convert HSL back to a guaranteed-valid lowercase "#rrggbb". Each channel
     * is clamped and rounded so the output always passes isValidHex().
     */
    public static function hslToHex(float $h, float $s, float $l): string
    {
        $h = fmod(fmod($h, 360.0) + 360.0, 360.0) / 360.0;  // wrap into [0,1)
        $s = max(0.0, min(1.0, $s));
        $l = max(0.0, min(1.0, $l));

        if ($s == 0.0) {
            $r = $g = $b = $l;
        } else {
            $q = $l < 0.5 ? $l * (1.0 + $s) : $l + $s - $l * $s;
            $p = 2.0 * $l - $q;
            $hue = static function (float $p, float $q, float $t): float {
                if ($t < 0.0) $t += 1.0;
                if ($t > 1.0) $t -= 1.0;
                if ($t < 1.0 / 6.0) return $p + ($q - $p) * 6.0 * $t;
                if ($t < 1.0 / 2.0) return $q;
                if ($t < 2.0 / 3.0) return $p + ($q - $p) * (2.0 / 3.0 - $t) * 6.0;
                return $p;
            };
            $r = $hue($p, $q, $h + 1.0 / 3.0);
            $g = $hue($p, $q, $h);
            $b = $hue($p, $q, $h - 1.0 / 3.0);
        }

        return sprintf(
            '#%02x%02x%02x',
            (int) round($r * 255.0),
            (int) round($g * 255.0),
            (int) round($b * 255.0)
        );
    }

    /**
     * Pick the legible text color (#ffffff or #1a202c) for a given background,
     * using the existing WCAG contrast helper so the choice matches the
     * accessibility badges shown in the editor.
     */
    public static function getContrastText(string $hex): string
    {
        $dark  = '#1a202c';
        $light = '#ffffff';
        return self::contrast($hex, $light) >= self::contrast($hex, $dark) ? $light : $dark;
    }

    /**
     * Recompute the full palette from the three brand colors, harmonizing the
     * ~30 derived tokens. Starts from the already-sanitized $clean palette and
     * overwrites only the derived subset, so any token not addressed here keeps
     * a sane value. The result is re-sanitized before returning, so every value
     * is guaranteed to be a valid #rrggbb.
     *
     * @param  array<string,string> $clean full sanitized palette (brand inputs included)
     * @param  string               $mode  'light' | 'dark'
     * @return array<string,string>
     */
    public static function distributeColors(array $clean, string $mode): array
    {
        $mode = in_array($mode, self::DISTRIBUTION_MODES, true) ? $mode : 'light';

        $primary   = self::isValidHex($clean['primary']   ?? '') ? $clean['primary']   : self::DEFAULTS['primary'];
        $secondary = self::isValidHex($clean['secondary'] ?? '') ? $clean['secondary'] : self::DEFAULTS['secondary'];
        $accent    = self::isValidHex($clean['accent']    ?? '') ? $clean['accent']    : self::DEFAULTS['accent'];

        [$ph, $ps, $pl] = self::hexToHsl($primary);
        [$sh, $ss, $sl] = self::hexToHsl($secondary);
        [$ah, $as, $al] = self::hexToHsl($accent);

        // Darker primary for hover states (clamped inside hslToHex).
        $primaryHover = self::hslToHex($ph, $ps, $pl - 0.10);
        $accentHover  = self::hslToHex($ah, $as, $al - 0.10);

        if ($mode === 'dark') {
            // Dark surfaces derived from the secondary hue; light text.
            $bgBody    = self::hslToHex($sh, min($ss, 0.35), 0.12);
            $bgSection = self::hslToHex($sh, min($ss, 0.35), 0.15);
            $bgCard    = self::hslToHex($sh, min($ss, 0.35), 0.18);
            $border    = self::hslToHex($sh, min($ss, 0.30), 0.28);

            $derived = [
                'bg_body'    => $bgBody,
                'bg_section' => $bgSection,
                'bg_card'    => $bgCard,
                'border'     => $border,

                'text_body'    => '#e2e8f0',
                'text_muted'   => '#94a3b8',
                'text_heading' => '#ffffff',

                'link'       => self::hslToHex($ah, $as, min(0.65, $al + 0.10)),
                'link_hover' => self::hslToHex($ah, $as, min(0.78, $al + 0.22)),

                'btn_primary_bg'         => $primary,
                'btn_primary_text'       => self::getContrastText($primary),
                'btn_primary_hover_bg'   => $primaryHover,
                'btn_secondary_bg'       => $bgCard,
                'btn_secondary_text'     => '#e2e8f0',
                'btn_secondary_hover_bg' => $bgSection,

                'footer_bg'        => self::hslToHex($sh, min($ss, 0.35), 0.09),
                'footer_text'      => '#e2e8f0',
                'footer_btn_bg'    => $accent,
                'footer_btn_hover' => $accentHover,

                'menu_bg'               => $bgSection,
                'menu_link'             => '#e2e8f0',
                'menu_link_hover'       => $accent,
                'menu_link_trans'       => '#ffffff',
                'menu_link_trans_hover' => $accent,
                'menu_btn_bg'           => $accent,
                'menu_btn_text'         => self::getContrastText($accent),
                'menu_btn_hover_bg'     => $accentHover,
                'menu_btn_trans_bg'       => $accent,
                'menu_btn_trans_text'     => self::getContrastText($accent),
                'menu_btn_trans_hover_bg' => $accentHover,

                'burger_color'           => '#ffffff',
                'burger_color_scrolled'  => '#e2e8f0',
                'mobile_menu_bg'         => $bgBody,
                'mobile_menu_link'       => '#ffffff',
                'mobile_menu_link_hover' => $accent,
                'mobile_submenu_bg'      => $bgSection,
            ];
        } else {
            // Light mode: soft tinted body, dark legible text.
            $bgBody    = self::hslToHex($ph, min($ps, 0.40), 0.975);
            $bgSection = '#ffffff';
            $bgCard    = '#ffffff';
            $border    = self::hslToHex($ph, min($ps, 0.30), 0.90);
            $menuBg    = self::hslToHex($sh, $ss, 0.87);
            $menuLink  = self::hslToHex($sh, $ss, max(0.15, min($sl, 0.22)));
            $menuHover = self::contrast($menuBg, $accent) >= 4.5
                ? $accent
                : self::hslToHex($ah, $as, 0.18);

            $derived = [
                'bg_body'    => $bgBody,
                'bg_section' => $bgSection,
                'bg_card'    => $bgCard,
                'border'     => $border,

                'text_body'    => '#1a202c',
                'text_muted'   => self::hslToHex($sh, min($ss, 0.25), 0.45),
                'text_heading' => self::hslToHex($sh, $ss, max(0.12, min($sl, 0.20))),

                'link'       => $primary,
                'link_hover' => $accent,

                'btn_primary_bg'         => $primary,
                'btn_primary_text'       => self::getContrastText($primary),
                'btn_primary_hover_bg'   => $primaryHover,
                'btn_secondary_bg'       => '#ffffff',
                'btn_secondary_text'     => $primary,
                'btn_secondary_hover_bg' => $bgBody,

                'footer_bg'        => self::hslToHex($sh, $ss, max(0.12, min($sl, 0.20))),
                'footer_text'      => '#e6e7ea',
                'footer_btn_bg'    => $accent,
                'footer_btn_hover' => $accentHover,

                'menu_bg'               => $menuBg,
                'menu_link'             => $menuLink,
                'menu_link_hover'       => $menuHover,
                'menu_link_trans'       => '#ffffff',
                'menu_link_trans_hover' => $accent,
                'menu_btn_bg'           => $accent,
                'menu_btn_text'         => self::getContrastText($accent),
                'menu_btn_hover_bg'     => $accentHover,
                'menu_btn_trans_bg'       => $accent,
                'menu_btn_trans_text'     => self::getContrastText($accent),
                'menu_btn_trans_hover_bg' => $accentHover,

                'burger_color'           => '#ffffff',
                'burger_color_scrolled'  => $menuLink,
                'mobile_menu_bg'         => self::hslToHex($sh, $ss, max(0.12, min($sl, 0.20))),
                'mobile_menu_link'       => '#ffffff',
                'mobile_menu_link_hover' => $accent,
                'mobile_submenu_bg'      => self::hslToHex($sh, $ss, max(0.16, min($sl + 0.04, 0.26))),
            ];
        }

        // Re-sanitize so the stored palette is guaranteed valid even if a
        // computed value ever drifted out of #rrggbb range.
        $derived['menu_bg_trans'] = self::initialMenuBackground($primary);
        return self::withReadableAutomaticMenu(self::sanitize(array_merge($clean, $derived)));
    }

    private static function withReadableAutomaticMenu(array $palette): array
    {
        foreach ([
            'menu_bg' => ['menu_link', 'menu_link_hover'],
            'menu_bg_trans' => ['menu_link_trans', 'menu_link_trans_hover'],
            'mobile_menu_bg' => ['mobile_menu_link', 'mobile_menu_link_hover'],
        ] as $backgroundToken => $linkTokens) {
            $background = $palette[$backgroundToken];
            $towardsWhite = self::contrast($background, '#ffffff') >= self::contrast($background, '#000000');
            foreach ($linkTokens as $token) {
                $color = $palette[$token];
                if (self::contrast($background, $color) >= 4.5) {
                    continue;
                }
                [$hue, $saturation, $lightness] = self::hexToHsl($color);
                for ($step = 1; $step <= 100; ++$step) {
                    $candidate = self::hslToHex($hue, $saturation, $lightness + ($towardsWhite ? $step : -$step) / 100);
                    if (self::contrast($background, $candidate) >= 4.5) {
                        $palette[$token] = $candidate;
                        break;
                    }
                }
            }
        }

        return $palette;
    }

    public static function initialMenuBackground(string $primary): string
    {
        [$hue, $saturation, $lightness] = self::hexToHsl($primary);
        return self::hslToHex($hue, $saturation, min($lightness, 0.28));
    }

    /**
     * Coerce the typography config into a safe map.
     *
     * @param  mixed $input array|object|null
     * @param  array $customFonts list of custom fonts (name => path)
     * @return array{font_heading:string,font_body:string,size_body:string,size_heading:string,weight_heading:string,weight_body:string}
     */
    public static function sanitizeTypography($input, array $customFonts = []): array
    {
        $arr = is_object($input) ? get_object_vars($input) : (is_array($input) ? $input : []);
        $out = self::TYPOGRAPHY_DEFAULTS;

        $allowed = array_merge(self::ALLOWED_FONTS, array_keys($customFonts));

        if (isset($arr['font_heading']) && in_array($arr['font_heading'], $allowed, true)) {
            $out['font_heading'] = $arr['font_heading'];
        }
        if (isset($arr['font_body']) && in_array($arr['font_body'], $allowed, true)) {
            $out['font_body'] = $arr['font_body'];
        }
        if (isset($arr['size_body']) && in_array($arr['size_body'], ['14px', '15px', '16px', '17px', '18px'], true)) {
            $out['size_body'] = $arr['size_body'];
        }
        if (isset($arr['size_heading']) && in_array($arr['size_heading'], ['0.85', '1.0', '1.15', '1.3'], true)) {
            $out['size_heading'] = $arr['size_heading'];
        }
        if (isset($arr['weight_heading']) && in_array((string) $arr['weight_heading'], self::ALLOWED_WEIGHTS, true)) {
            $out['weight_heading'] = (string) $arr['weight_heading'];
        }
        if (isset($arr['weight_body']) && in_array((string) $arr['weight_body'], self::ALLOWED_WEIGHTS, true)) {
            $out['weight_body'] = (string) $arr['weight_body'];
        }

        return $out;
    }

    /**
     * Load typography settings.
     *
     * @return array{font_heading:string,font_body:string,size_body:string,size_heading:string}
     */
    public static function loadTypography(\App\Models\SettingsModel $settings): array
    {
        $custom = self::loadCustomFonts($settings);
        return self::sanitizeTypography($settings->get('brand_typography'), $custom);
    }

    public const HEADER_BUTTON_COLORS = [
        'menu_btn_trans_bg', 'menu_btn_trans_text', 'menu_btn_trans_hover_bg',
        'menu_btn_bg', 'menu_btn_text', 'menu_btn_hover_bg',
    ];

    /** Keep the same keys and values consumed by the public header. */
    public static function sanitizeHeaderButton(array $input): array
    {
        $pick = static function (string $key, array $allowed, string $default) use ($input): string {
            $value = $input[$key] ?? $default;
            return in_array($value, $allowed, true) ? $value : $default;
        };
        $text = static function (string $key, string $default) use ($input): string {
            $value = $input[$key] ?? $default;
            return is_string($value) ? trim($value) : $default;
        };
        return [
            'cta_enabled' => isset($input['cta_enabled']) ? 1 : 0,
            'cta_text' => $text('cta_text', 'Contacto'),
            'cta_url' => $text('cta_url', '/solicitar-informacion'),
            'right_element_type' => $pick('right_element_type', ['button', 'phone', 'social', 'none'], 'button'),
            'cta_style' => $pick('cta_style', ['solid', 'outline'], 'solid'),
            'cta_border_radius' => $pick('cta_border_radius', ['0px', '4px', '8px', '12px', '30px'], '4px'),
            'cta_border_width' => $pick('cta_border_width', ['1px', '2px', '3px'], '1px'),
            'header_phone' => strip_tags($text('header_phone', '')),
        ];
    }

    /**
     * Coerce an arbitrary input map into a full, valid menu-style config.
     * Unknown keys are dropped, out-of-range values fall back to the default.
     *
     * @param  mixed $input array|object|null
     * @return array<string,string>
     */
    public static function sanitizeMenuStyles($input): array
    {
        $arr = is_object($input) ? get_object_vars($input) : (is_array($input) ? $input : []);
        $out = self::MENU_STYLE_DEFAULTS;

        if (isset($arr['text_transform']) && in_array($arr['text_transform'], ['none', 'uppercase', 'lowercase', 'capitalize'], true)) {
            $out['text_transform'] = $arr['text_transform'];
        }
        if (isset($arr['text_decoration']) && in_array($arr['text_decoration'], ['animated', 'none', 'static', 'static-hover'], true)) {
            $out['text_decoration'] = $arr['text_decoration'];
        }
        // font_size: 12px–22px (explicit whitelist avoids regex ambiguity).
        if (isset($arr['font_size']) && in_array($arr['font_size'], ['12px','13px','14px','15px','16px','17px','18px','19px','20px','21px','22px'], true)) {
            $out['font_size'] = $arr['font_size'];
        }
        if (isset($arr['font_weight']) && in_array($arr['font_weight'], ['400', '500', '600', '700', '800'], true)) {
            $out['font_weight'] = $arr['font_weight'];
        }
        if (isset($arr['letter_spacing']) && in_array($arr['letter_spacing'], ['0px', '0.5px', '1px', '1.5px', '2px'], true)) {
            $out['letter_spacing'] = $arr['letter_spacing'];
        }
        // item_spacing: 10px–40px only (rejects 41–49 that a loose regex would allow).
        if (isset($arr['item_spacing']) && is_string($arr['item_spacing']) && preg_match('/^(1[0-9]|2[0-9]|3[0-9]|40)px$/', $arr['item_spacing'])) {
            $out['item_spacing'] = $arr['item_spacing'];
        }
        if (isset($arr['dropdown_radius']) && in_array($arr['dropdown_radius'], ['0px', '4px', '8px', '12px', '16px'], true)) {
            $out['dropdown_radius'] = $arr['dropdown_radius'];
        }
        $out['bg_trans_enabled'] = (string) ($arr['bg_trans_enabled'] ?? '0') === '1' ? '1' : '0';

        // ── Premium link/button styling ──────────────────────────────────────
        if (isset($arr['link_style']) && in_array($arr['link_style'], ['text', 'outline', 'solid'], true)) {
            $out['link_style'] = $arr['link_style'];
        }
        if (isset($arr['link_border_width']) && in_array($arr['link_border_width'], ['1px', '2px', '3px'], true)) {
            $out['link_border_width'] = $arr['link_border_width'];
        }
        if (isset($arr['link_border_radius']) && in_array($arr['link_border_radius'], ['0px', '4px', '6px', '8px', '12px', '30px'], true)) {
            $out['link_border_radius'] = $arr['link_border_radius'];
        }
        // link_padding_y: 4px–16px (whitelist via regex, mirrors item_spacing).
        if (isset($arr['link_padding_y']) && is_string($arr['link_padding_y']) && preg_match('/^(?:[4-9]|1[0-6])px$/', $arr['link_padding_y'])) {
            $out['link_padding_y'] = $arr['link_padding_y'];
        }
        // link_padding_x: 8px–28px.
        if (isset($arr['link_padding_x']) && is_string($arr['link_padding_x']) && preg_match('/^(?:[89]|1[0-9]|2[0-8])px$/', $arr['link_padding_x'])) {
            $out['link_padding_x'] = $arr['link_padding_x'];
        }

        return $out;
    }

    /**
     * Load menu styles from settings, merged with defaults.
     *
     * @return array<string,string>
     */
    public static function loadMenuStyles(\App\Models\SettingsModel $settings): array
    {
        return self::sanitizeMenuStyles($settings->get('brand_menu_styles'));
    }

    /**
     * Coerce custom fonts settings into a safe array of key-value pairs (name => path).
     *
     * @param  mixed $input
     * @return array<string,string>
     */
    public static function sanitizeCustomFonts($input): array
    {
        $arr = is_object($input) ? get_object_vars($input) : (is_array($input) ? $input : []);
        $out = [];
        foreach ($arr as $name => $path) {
            $cleanName = preg_replace('/[^a-zA-Z0-9\s_\-]/', '', (string)$name);
            $cleanName = trim($cleanName);
            if ($cleanName === '') continue;

            if (is_string($path) && preg_match('/^\/uploads\/fonts\/[a-zA-Z0-9_\-\.]+\.woff2$/', $path)) {
                $out[$cleanName] = $path;
            }
        }
        return $out;
    }

    /**
     * Load custom fonts.
     *
     * @return array<string,string>
     */
    public static function loadCustomFonts(\App\Models\SettingsModel $settings): array
    {
        return self::sanitizeCustomFonts($settings->get('brand_custom_fonts'));
    }

    /**
     * Map a font family name to its full CSS value (with fallback).
     */
    public static function getFontCssValue(string $fontName): string
    {
        $serifs = ['Playfair Display', 'Lora', 'Merriweather', 'PT Serif', 'Cinzel', 'Cormorant Garamond'];
        if (in_array($fontName, $serifs, true)) {
            return "'{$fontName}', serif";
        }
        return "'{$fontName}', sans-serif";
    }

    /**
     * Load the palette from settings, mergedw ith defaults. Always returns a
     * complete map. Doesn't blow up if SettingsModel returns null.
     *
     * @return array<string,string>
     */
    public static function load(\App\Models\SettingsModel $settings, ?array $library = null): array
    {
        return BrandColorLibrary::applyAssignments(
            self::loadBasePalette($settings),
            $library ?? BrandColorLibrary::load($settings)
        );
    }

    public static function loadBasePalette(\App\Models\SettingsModel $settings): array
    {
        $palette = self::sanitize($settings->get('brand_colors'));
        $distribution = self::sanitizeDistribution($settings->get('brand_distribution'));
        if ($distribution['auto'] === '1') {
            $palette['menu_bg_trans'] = self::initialMenuBackground($palette['primary']);
        }
        // Earlier light distributions always stored a white fixed header.
        if ($distribution === ['auto' => '1', 'mode' => 'light'] && $palette['menu_bg'] === '#ffffff') {
            $menu = array_flip(['menu_bg', 'menu_link', 'menu_link_hover', 'burger_color_scrolled']);
            $palette = array_replace($palette, array_intersect_key(self::distributeColors($palette, 'light'), $menu));
        }
        if ($distribution['auto'] === '1') {
            $palette = self::withReadableAutomaticMenu($palette);
        }
        return $palette;
    }

    public static function publicTheme(mixed $mode): string
    {
        return in_array($mode, ['light', 'dark', 'auto'], true) ? $mode : 'light';
    }

    public static function publicThemeBlock(array $palette, ?array $library = null): string
    {
        $dark = self::distributeColors($palette, 'dark');
        if (self::contrast($dark['link'], $dark['bg_card']) < 4.5) {
            $dark['link'] = '#e2e8f0';
            $dark['link_hover'] = '#ffffff';
        }
        if ($library !== null) $dark = BrandColorLibrary::applyAssignments($dark, $library);
        $css = "color-scheme:dark;";
        foreach (self::TOKEN_TO_VAR as $token => $variable) {
            $value = $dark[$token] ?? null;
            if (self::isValidHex($value)) {
                $css .= "$variable:$value;";
            }
        }
        $css .= '--site-header-bg:var(--menu-bg);--site-header-text:var(--menu-link);'
            . '--site-header-hover:var(--link);';
        return "html[data-preview-theme=dark],html[data-site-theme=dark]:not([data-preview-theme=light]){{$css}}"
            . "@media(prefers-color-scheme:dark){html[data-site-theme=auto]:not([data-preview-theme=light]){{$css}}}";
    }

    /**
     * Render the `:root { … }` declaration block for a given palette.
     * Output is suitable for placing inside `<style nonce="…">…</style>`.
     */
    public static function rootBlock(array $palette, array $typography = [], array $customFonts = [], array $menuStyles = [], array $designTokens = []): string
    {
        $lines = [];

        // 1. Inject @font-face declarations for custom fonts
        $sanitizedCustom = self::sanitizeCustomFonts($customFonts);
        foreach ($sanitizedCustom as $name => $path) {
            $lines[] = "@font-face {";
            $lines[] = "    font-family: '{$name}';";
            $lines[] = "    src: url('" . URLROOT . $path . "') format('woff2');";
            $lines[] = "    font-weight: 100 900;";
            $lines[] = "    font-display: swap;";
            $lines[] = "}";
        }

        $lines[] = ':root {';
        foreach (self::TOKEN_TO_VAR as $token => $var) {
            $hex = $palette[$token] ?? self::DEFAULTS[$token];
            // Defense in depth: re-validate before injection.
            if (!self::isValidHex($hex)) $hex = self::DEFAULTS[$token];
            $lines[] = "    {$var}: {$hex};";
        }

        $typo = self::sanitizeTypography($typography, $sanitizedCustom);
        $fontHeading = self::getFontCssValue($typo['font_heading']);
        $fontBody = self::getFontCssValue($typo['font_body']);
        $sizeBody = $typo['size_body'];
        $sizeHeadingScale = $typo['size_heading'];

        $lines[] = "    --font-heading: {$fontHeading};";
        $lines[] = "    --font-body: {$fontBody};";
        $lines[] = "    --size-body: {$sizeBody};";
        $lines[] = "    --size-heading-scale: {$sizeHeadingScale};";
        $lines[] = "    --weight-heading: {$typo['weight_heading']};";
        $lines[] = "    --weight-body: {$typo['weight_body']};";

        foreach (\App\Services\DesignSystem::cssVariables($designTokens) as $property => $value) {
            $lines[] = "    {$property}: {$value};";
        }

        // Premium menu styling — translated to --menu-* CSS variables consumed
        // by the public header (base.twig). text_decoration maps to a trio of
        // vars so static/hover/animated underline modes all resolve in pure CSS.
        $m = self::sanitizeMenuStyles($menuStyles);

        // Underline/indicator only applies to plain-text links — button styles
        // (outline/solid) never show the animated ::after or a text underline.
        $staticDec = 'none';
        $hoverDec  = 'none';
        $indicator = 'none';
        if ($m['link_style'] === 'text') {
            if ($m['text_decoration'] === 'animated') {
                $indicator = 'block';
            } elseif ($m['text_decoration'] === 'static') {
                $staticDec = 'underline';
                $hoverDec  = 'underline';
            } elseif ($m['text_decoration'] === 'static-hover') {
                $hoverDec  = 'underline';
            }
        }

        $lines[] = "    --menu-text-transform: {$m['text_transform']};";
        $lines[] = "    --menu-text-decoration-static: {$staticDec};";
        $lines[] = "    --menu-text-decoration-hover: {$hoverDec};";
        $lines[] = "    --menu-indicator-display: {$indicator};";
        $lines[] = "    --menu-font-size: {$m['font_size']};";
        $lines[] = "    --menu-font-weight: {$m['font_weight']};";
        $lines[] = "    --menu-letter-spacing: {$m['letter_spacing']};";
        $lines[] = "    --menu-item-spacing: {$m['item_spacing']};";
        $lines[] = "    --menu-dropdown-radius: {$m['dropdown_radius']};";

        // Header background BEFORE scroll. Only painted when explicitly enabled,
        // so existing sites keep their transparent-over-hero header by default.
        $bgTrans = 'transparent';
        if (($m['bg_trans_enabled'] ?? '0') === '1') {
            $candidate = $palette['menu_bg_trans'] ?? self::DEFAULTS['menu_bg_trans'];
            $bgTrans = self::isValidHex($candidate) ? strtolower($candidate) : self::DEFAULTS['menu_bg_trans'];
        }
        $lines[] = "    --menu-bg-trans: {$bgTrans};";

        // ── Premium link/button styling ──────────────────────────────────────
        // Colors mirror EXACTLY the sources the live Twig header already renders,
        // so 'text' mode is byte-for-byte visually unchanged:
        //   - scrolled  → palette['menu_link'] / ['menu_link_hover'] (== menu_link_color
        //     handed to base.twig by Controller.php)
        //   - transparent → palette['menu_link_trans'] / ['..._hover']
        //     (default #ffffff, matching the old style.css `color: var(--white)`)
        // In 'outline'/'solid' the buttons borrow these same colors for the
        // border/background, and getContrastText() picks a legible label color
        // for solid fills.
        $scrolledLink      = $palette['menu_link']             ?? self::DEFAULTS['menu_link'];
        $scrolledLinkHover = $palette['menu_link_hover']       ?? self::DEFAULTS['menu_link_hover'];
        $transLink         = $palette['menu_link_trans']       ?? self::DEFAULTS['menu_link_trans'];
        $transLinkHover    = $palette['menu_link_trans_hover'] ?? self::DEFAULTS['menu_link_trans_hover'];

        $borderWidthScrolled = '0px';  $borderWidthTrans = '0px';
        $borderRadius = '0px';  $paddingY = '10px';  $paddingX = '0px';
        $bgScrolled = 'transparent';        $bgTransLink = 'transparent';
        $bgScrolledHover = 'transparent';   $bgTransHover = 'transparent';
        $textScrolled = $scrolledLink;           $textTrans = $transLink;
        $textScrolledHover = $scrolledLinkHover; $textTransHover = $transLinkHover;
        $borderScrolled = 'transparent';        $borderTrans = 'transparent';
        $borderScrolledHover = 'transparent';   $borderTransHover = 'transparent';

        if ($m['link_style'] !== 'text') {
            $borderRadius = $m['link_border_radius'];
            $paddingY     = $m['link_padding_y'];
            $paddingX     = $m['link_padding_x'];

            if ($m['link_style'] === 'outline') {
                $borderWidthScrolled = $m['link_border_width'];
                $borderWidthTrans    = $m['link_border_width'];
                $borderScrolled      = $scrolledLink;
                $borderTrans         = $transLink;
                $borderScrolledHover = $scrolledLinkHover;
                $borderTransHover    = $transLinkHover;
                $bgScrolledHover     = 'rgba(0, 0, 0, 0.03)';
                $bgTransHover        = 'rgba(255, 255, 255, 0.1)';
            } elseif ($m['link_style'] === 'solid') {
                $bgScrolled        = $scrolledLink;
                $bgTransLink       = $transLink;
                $bgScrolledHover   = $scrolledLinkHover;
                $bgTransHover      = $transLinkHover;
                $textScrolled      = self::getContrastText($scrolledLink);
                $textTrans         = self::getContrastText($transLink);
                $textScrolledHover = self::getContrastText($scrolledLinkHover);
                $textTransHover    = self::getContrastText($transLinkHover);
            }
        }

        $lines[] = "    --menu-link-border-radius: {$borderRadius};";
        $lines[] = "    --menu-link-padding-y: {$paddingY};";
        $lines[] = "    --menu-link-padding-x: {$paddingX};";
        $lines[] = "    --menu-link-bg-scrolled: {$bgScrolled};";
        $lines[] = "    --menu-link-bg-trans: {$bgTransLink};";
        $lines[] = "    --menu-link-bg-scrolled-hover: {$bgScrolledHover};";
        $lines[] = "    --menu-link-bg-trans-hover: {$bgTransHover};";
        $lines[] = "    --menu-link-text-scrolled: {$textScrolled};";
        $lines[] = "    --menu-link-text-trans: {$textTrans};";
        $lines[] = "    --menu-link-text-scrolled-hover: {$textScrolledHover};";
        $lines[] = "    --menu-link-text-trans-hover: {$textTransHover};";
        $lines[] = "    --menu-link-border-scrolled: {$borderScrolled};";
        $lines[] = "    --menu-link-border-trans: {$borderTrans};";
        $lines[] = "    --menu-link-border-scrolled-hover: {$borderScrolledHover};";
        $lines[] = "    --menu-link-border-trans-hover: {$borderTransHover};";
        $lines[] = "    --menu-link-border-width-scrolled: {$borderWidthScrolled};";
        $lines[] = "    --menu-link-border-width-trans: {$borderWidthTrans};";

        $lines[] = '}';
        return implode("\n", $lines);
    }

    /**
     * Compute WCAG 2.x relative-luminance contrast ratio between two hex
     * colors. Returns a float in [1.0, 21.0]. ≥4.5 passes AA for body text,
     * ≥3.0 passes AA for large text and UI components.
     */
    public static function contrast(string $hex1, string $hex2): float
    {
        $l1 = self::luminance($hex1);
        $l2 = self::luminance($hex2);
        $bright = max($l1, $l2);
        $dark   = min($l1, $l2);
        return ($bright + 0.05) / ($dark + 0.05);
    }

    /** WCAG relative luminance for a #rrggbb color. */
    private static function luminance(string $hex): float
    {
        if (!self::isValidHex($hex)) return 0.0;
        $r = hexdec(substr($hex, 1, 2)) / 255.0;
        $g = hexdec(substr($hex, 3, 2)) / 255.0;
        $b = hexdec(substr($hex, 5, 2)) / 255.0;
        $chan = static fn(float $c): float => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        return 0.2126 * $chan($r) + 0.7152 * $chan($g) + 0.0722 * $chan($b);
    }
}
