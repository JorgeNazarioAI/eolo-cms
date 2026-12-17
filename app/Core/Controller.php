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

class Controller
{
    /**
     * Render a legacy PHP view from app/Views/<name>.view.php.
     *
     * Kept for the 50+ views that haven't been migrated yet. New views
     * should use twig().
     */
    public function view($view, $data = [])
    {
        extract($data);

        $viewFile = APPROOT . '/app/Views/' . $view . '.view.php';

        if (file_exists($viewFile)) {
            require_once $viewFile;
        } else {
            die("View $view does not exist.");
        }
    }

    /**
     * Render a Twig template from app/Views/<name>.twig.
     *
     * Auto-escape is on by default, so {{ user.name }} is safe out of the
     * box and the e()/htmlspecialchars dance disappears.
     */
    public function twig($template, array $data = []): void
    {
        if (!str_ends_with($template, '.twig')) {
            $template .= '.twig';
        }
        echo TwigService::env()->render($template, $data);
    }

    /**
     * Render a Twig template to a string instead of echoing it. Used to build
     * HTML fragments for AJAX responses (e.g. a freshly duplicated section card
     * injected into the page builder without a full reload).
     */
    protected function renderPartial($template, array $data = []): string
    {
        if (!str_ends_with($template, '.twig')) {
            $template .= '.twig';
        }
        return TwigService::env()->render($template, $data);
    }

    /**
     * Build the data bundle the public frontend layout (`layout/base.twig`)
     * expects: settings, menu tree, sanitized colors, current URL.
     *
     * Pre-computes everything controllers/templates would otherwise have to
     * recompute. Sanitization stays here (PHP) so the Twig side never has to
     * touch regex.
     */
    protected function frontendLayoutData(array $extra = []): array
    {
        $settings = new \App\Models\SettingsModel();
        $menuModel = new \App\Models\MenuModel();

        $seo       = $settings->get('seo');
        $menuStyle = $settings->get('menu_style');
        $footer    = $settings->get('footer');

        // Logo/favicon URLs
        $absUrl = static function (?string $maybePath, string $fallback): string {
            if (empty($maybePath)) return $fallback;
            return str_starts_with($maybePath, 'http') ? $maybePath : URLROOT . $maybePath;
        };
        $ogImage        = $absUrl($seo->og_image        ?? null, URLROOT . '/imag/logo-eolo-web-white.svg');
        $favicon        = $absUrl($seo->favicon         ?? null, URLROOT . '/imag/favicon.png');
        $siteLogoLight  = $absUrl($seo->site_logo_light ?? null, URLROOT . '/imag/logo-eolo-web-dark.svg');
        $siteLogoDark   = $absUrl($seo->site_logo_dark  ?? null, URLROOT . '/imag/logo-eolo-web-white.svg');

        // Analytics IDs — strict whitelist before they hit a <script> context

        // Menu tree
        $allMenus = $menuModel->getAll(true);
        $topLevel = [];
        $children = [];
        foreach ($allMenus as $m) {
            if ($m->parent_id === null) $topLevel[] = $m;
            else                        $children[] = $m;
        }
        $currentUrl = trim($_GET['url'] ?? 'inicio', '/');
        $isHome = ($currentUrl === 'inicio' || $currentUrl === '');

        // Canonical URL — absolute, points at the clean public path. Home
        // normalizes to the site root (not /inicio) to avoid a duplicate.
        // A controller can override per-page via $extra['canonical_url'].
        $canonicalPath = $isHome ? '' : $currentUrl;
        $canonicalUrl  = rtrim(URLROOT, '/') . '/' . $canonicalPath;
        $menu = [];
        foreach ($topLevel as $item) {
            $kids = array_values(array_filter($children, static fn($c) => $c->parent_id == $item->id));
            $isActive = ($currentUrl === trim($item->url, '/'))
                     || ($item->url === '/' && $isHome);
            $menu[] = [
                'label'        => $item->label,
                'url'          => str_starts_with($item->url, 'http') ? $item->url : URLROOT . $item->url,
                'icon'         => $item->icon,
                'target_blank' => (bool) $item->target_blank,
                'active'       => $isActive,
                'children'     => array_map(static fn($c) => [
                    'label'        => $c->label,
                    'url'          => str_starts_with($c->url, 'http') ? $c->url : URLROOT . $c->url,
                    'icon'         => $c->icon,
                    'target_blank' => (bool) $c->target_blank,
                ], $kids),
            ];
        }

        // Corporate palette → loaded first because the header now reads its
        // colors from brand_colors (menu_style only carries behavior).
        $colorLibrary = \App\Services\BrandColorLibrary::load($settings);
        $basePalette  = BrandingPresenter::loadBasePalette($settings);
        $palette      = \App\Services\BrandColorLibrary::applyAssignments($basePalette, $colorLibrary);
        $typography   = \App\Core\BrandingPresenter::loadTypography($settings);
        $customFonts  = \App\Core\BrandingPresenter::loadCustomFonts($settings);
        $menuStyles   = \App\Core\BrandingPresenter::loadMenuStyles($settings);
        $designTokens = \App\Services\DesignSystem::load($settings);
        $brandRootCss = \App\Core\BrandingPresenter::rootBlock($palette, $typography, $customFonts, $menuStyles, $designTokens);
        $publicTheme = BrandingPresenter::publicTheme($settings->get('brand_public_theme')->mode ?? null);
        if ($publicTheme !== 'light' || !empty($extra['preview_embed'])) {
            $brandRootCss .= "\n" . BrandingPresenter::publicThemeBlock($basePalette, $colorLibrary);
        }

        // Color/transition sanitization for the dynamic <style> block
        $hexColor = static function ($v, string $fb): string {
            return (is_string($v) && preg_match('/^#[0-9A-Fa-f]{3,8}$/', $v)) ? $v : $fb;
        };
        $bgColorHex = $hexColor($palette['menu_bg'] ?? null, '#ffffff');
        $bgOpacity  = max(0, min(100, (int) ($menuStyle->bg_opacity ?? 98)));
        $r = hexdec(substr($bgColorHex, 1, 2));
        $g = hexdec(substr($bgColorHex, 3, 2));
        $b = hexdec(substr($bgColorHex, 5, 2));
        $bgRgba = "rgba($r, $g, $b, " . ($bgOpacity / 100) . ')';

        // Scrolled header background — either a solid rgba() or a vertical
        // transparency gradient (top→bottom). In gradient mode bg_opacity is
        // the TOP opacity and bg_opacity_bottom the BOTTOM one. Emitted as a
        // `background` value (gradients can't live in `background-color`).
        $rgbaAt   = static fn(int $op) => "rgba($r, $g, $b, " . ($op / 100) . ')';
        $bgStyle = $menuStyle->bg_style ?? 'solid';
        if ($bgStyle !== 'gradient') $bgStyle = 'solid';
        if ($bgStyle === 'gradient') {
            $bgOpacityBottom = max(0, min(100, (int) ($menuStyle->bg_opacity_bottom ?? 0)));
            $menuBgScrolled  = "linear-gradient(180deg, {$rgbaAt($bgOpacity)} 0%, {$rgbaAt($bgOpacityBottom)} 100%)";
        } else {
            $menuBgScrolled = $bgRgba;
        }
        $tSpeed = (isset($menuStyle->transition_speed) && preg_match('/^[0-9]+(\.[0-9]+)?(s|ms)$/', $menuStyle->transition_speed))
            ? $menuStyle->transition_speed : '0.3s';
        $linkColor      = $hexColor($palette['menu_link']       ?? null, '#1c2234');
        $linkHoverColor = $hexColor($palette['menu_link_hover'] ?? null, '#20c997');
        // Inner pages need a readable initial header even without a hero behind it.
        $internalMenuInitialBg = ($menuStyles['bg_trans_enabled'] ?? '0') === '1'
            ? $palette['menu_bg_trans']
            : BrandingPresenter::initialMenuBackground($palette['primary']);

        // CTA button — colors come from the menu_btn_* tokens. These are the
        // ones the branding editor labels as "Botón CTA" under the Menú tab,
        // and the mobile CTA already reads them via --menu-btn-* in base.twig.
        // (Previously the desktop CTA read btn_primary_* here, so editing the
        // "Botón CTA" colors only moved the mobile button — that mismatch is
        // fixed by sourcing both from the same menu_btn_* tokens.)
        $ctaEnabled = !isset($menuStyle->cta_enabled) || $menuStyle->cta_enabled;
        $ctaUrl = $menuStyle->cta_url ?? '/solicitar-informacion';
        $ctaUrl = str_starts_with($ctaUrl, 'http') ? $ctaUrl : URLROOT . $ctaUrl;

        // Right-side header element. New configs set right_element_type
        // explicitly; legacy DBs only have cta_enabled, so derive it here:
        // enabled (or absent) ⇒ classic CTA button, explicitly off ⇒ none.
        $rightType = $menuStyle->right_element_type
            ?? ($ctaEnabled ? 'button' : 'none');
        if (!in_array($rightType, ['button', 'phone', 'social', 'none'], true)) {
            $rightType = 'button';
        }

        // Phone: keep the human-readable label separate from the tel: target,
        // which must be stripped to digits/+ for a valid href.
        $phoneText = trim((string) ($menuStyle->header_phone ?? ''));
        $phoneHref = preg_replace('/[^0-9+]/', '', $phoneText) ?? '';

        $cta = [
            'enabled'            => $ctaEnabled,
            'right_element_type' => $rightType,
            'url'                => $ctaUrl,
            'text'               => $menuStyle->cta_text ?? 'Contacto',
            'style'              => in_array($menuStyle->cta_style ?? 'solid', ['solid', 'outline'], true)
                                    ? ($menuStyle->cta_style ?? 'solid') : 'solid',
            'border_radius'      => in_array($menuStyle->cta_border_radius ?? '4px', ['0px', '4px', '8px', '12px', '30px'], true)
                                    ? ($menuStyle->cta_border_radius ?? '4px') : '4px',
            'border_width'       => in_array($menuStyle->cta_border_width ?? '1px', ['1px', '2px', '3px'], true)
                                    ? ($menuStyle->cta_border_width ?? '1px') : '1px',
            'phone'              => $phoneText,
            'phone_href'         => $phoneHref,
            'bg_color'           => $hexColor($palette['menu_btn_bg']       ?? null, '#20c997'),
            'text_color'         => $hexColor($palette['menu_btn_text']     ?? null, '#ffffff'),
            'hover_color'        => $hexColor($palette['menu_btn_hover_bg'] ?? null, '#17a589'),
        ];

        $footerData = $this->prepareFooter($footer, $absUrl, $seo);

        // Social links for the header reuse the footer's configured profiles
        // (no duplicate management). prepareFooter() already normalized them,
        // dropped empties, and preserved the admin's drag-and-drop order.
        $cta['social'] = $footerData['social'] ?? [];

        // Extended (Davana-style) multi-layer header. Merge saved values over the
        // centralized defaults so a missing key (or an unconfigured site) falls
        // back to classic mode. Colors are NOT here: the Middle Bar CTA reuses
        // $cta above, and the Top Bar social icons reuse $footerData['social'].
        $headerExt = array_merge(
            \App\Core\BrandingPresenter::HEADER_EXTENDED_DEFAULTS,
            array_intersect_key(
                (array) ($menuStyle ?: []),
                \App\Core\BrandingPresenter::HEADER_EXTENDED_DEFAULTS
            )
        );

        // Extended bottom bar initial background (transparent or menu_bg_trans)
        $extInitialBg = 'transparent';
        if (($menuStyles['bg_trans_enabled'] ?? '0') === '1') {
            $extInitialBg = $hexColor($palette['menu_bg_trans'] ?? null, '#1c2234');
        }

        // Float the extended header transparently over the hero. Only meaningful
        // on pages that actually render a hero — today that's the home page, the
        // same signal the classic header uses. Off → in-flow solid header.
        $extOverlay = ((int) ($headerExt['extended_transparent_hero'] ?? 0) === 1) && $isHome;
        $automaticMenu = BrandingPresenter::sanitizeDistribution($settings->get('brand_distribution'))['auto'] === '1';
        if ($automaticMenu && !$extOverlay) {
            $extInitialBg = 'var(--menu-bg)';
        }

        // Global structured data: Organization + WebSite, plus LocalBusiness
        // when the admin filled in the "SEO Local" block. Rendered once into a
        // single JSON-LD document the layout drops in <head>.
        $orgNode   = \App\Core\SchemaBuilder::organization([
            'name' => SITENAME, 'url' => URLROOT, 'logo' => $siteLogoLight,
            'sameAs' => array_values($footerData['social'] ?? []),
        ]);
        $webNode   = \App\Core\SchemaBuilder::website(['name' => SITENAME, 'url' => URLROOT]);
        $localCfg  = \App\Core\SeoLocal::sanitize($settings->get('seo_local'));
        $localImg  = $localCfg['image'] !== '' ? $absUrl($localCfg['image'], '') : $siteLogoLight;
        $localNode = \App\Core\SchemaBuilder::localBusiness(
            \App\Core\SeoLocal::toSchemaInput($localCfg, URLROOT, $localImg) ?? []
        );
        $schemaJsonLd = \App\Core\SchemaBuilder::toJsonLd([$orgNode, $webNode, $localNode]);

        // Apps may inject markup into the public shell via filter hooks. Each
        // starts from an empty string; active Apps append to it. The layout
        // drops these in with |raw, so Apps are responsible for safe output.
        $appHeadHtml = $appBodyEndHtml = $appFooterHtml = '';
        try {
            $hooks = \App\Core\Apps\HookManager::instance();
            $appHeadHtml    = (string) $hooks->applyFilters('head.meta', '');
            $appBodyEndHtml = (string) $hooks->applyFilters('body.end', '');
            $appFooterHtml  = (string) $hooks->applyFilters('footer.html', '');
        } catch (\Throwable $e) {
            app_log('[apps] layout hooks failed: ' . $e->getMessage());
        }

        return array_merge([
            // Per-page metadata
            'title'            => ($seo->site_title ?? '') ?: (($seo->meta_title ?? '') ?: SITENAME),
            // Site-wide SEO defaults are configured once in Settings → SEO;
            // individual pages override them when they provide a value.
            'meta_description' => ($seo->meta_description ?? '') ?: ($seo->meta_desc ?? null),
            'canonical_url'    => $extra['canonical_url'] ?? $canonicalUrl,
            // Global JSON-LD (Organization/WebSite/LocalBusiness)
            'schema_jsonld'    => $schemaJsonLd,
            // Default crawl directive. Phase 2 lets each page override this
            // from seo_meta (index/noindex, follow/nofollow).
            'meta_robots'      => $extra['meta_robots'] ?? 'index, follow',
            // Branding
            'site_logo_light'  => $siteLogoLight,
            'site_logo_dark'   => $siteLogoDark,
            'favicon'          => $favicon,
            'og_image'         => $ogImage,
            // Nav
            'menu'             => $menu,
            'is_home'          => $isHome,
            // Sanitized layout knobs
            'menu_bg_rgba'     => $bgRgba,
            'menu_bg_scrolled' => $menuBgScrolled,
            'internal_menu_initial_bg' => $internalMenuInitialBg,
            'menu_t_speed'     => $tSpeed,
            'menu_link_color'       => $linkColor,
            'menu_link_hover_color' => $linkHoverColor,
            'cta'              => $cta,
            // Extended multi-layer header config (single array; classic by default)
            'mobile_logo'      => \App\Services\MobileLogo::settings((array) $menuStyle),
            'mobile_dark'      => $absUrl(is_string($seo->site_logo_dark_mobile ?? null) ? $seo->site_logo_dark_mobile : null, $siteLogoDark),
            'mobile_light'     => $absUrl(is_string($seo->site_logo_light_mobile ?? null) ? $seo->site_logo_light_mobile : null, $siteLogoLight),
            'header_ext'       => $headerExt,
            'ext_initial_bg'   => $extInitialBg,
            'ext_overlay'      => $extOverlay,
            // Footer + WhatsApp (pre-sanitized, ready to render)
            'footer'           => $footerData,
            // Corporate palette as a ready-to-inject `:root{...}` block
            'brand_root_css'   => $brandRootCss,
            'public_theme'     => $publicTheme,
            // Apps-injected markup (filter hooks; rendered with |raw)
            'app_head_html'     => $appHeadHtml,
            'app_body_end_html' => $appBodyEndHtml,
            'app_footer_html'   => $appFooterHtml,
        ], array_filter($extra, static fn ($value, $key) =>
            !in_array($key, ['title', 'meta_description'], true) || (is_string($value) && trim($value) !== ''),
            ARRAY_FILTER_USE_BOTH));
    }

    /**
     * Normalise the raw `settings.footer` object into a plain array Twig can
     * iterate without any logic. Applies all the defaults the legacy
     * footer.view.php used to set inline.
     */
    private function prepareFooter($footer, callable $absUrl, $seo): array
    {
        $footer = $footer ?: (object) [];

        $columns = [];
        foreach (['column1' => 'Empresa', 'column2' => 'Soporte'] as $key => $defaultTitle) {
            $col = $footer->sections->{$key} ?? null;
            $links = [];
            foreach (($col->links ?? []) as $link) {
                $link = (object) $link;
                $links[] = [
                    'text' => (string) ($link->text ?? ''),
                    'url'  => (string) ($link->url ?? ''),
                ];
            }
            $columns[$key] = [
                'title' => (string) ($col->title ?? $defaultTitle),
                'links' => $links,
            ];
        }

        // Social URLs — normalize and ensure they carry an http(s):// scheme so
        // a value like "facebook.com/pagina" is kept instead of silently dropped.
        $normalize = static function ($url): ?string {
            if (!is_string($url) || trim($url) === '') return null;
            $url = trim($url);
            return preg_match('#^https?://#i', $url) ? $url : 'https://' . $url;
        };
        // Iterate in the stored order so the admin's drag-and-drop arrangement
        // is honored. Legacy "twitter" key normalizes to "x". Empty URLs drop.
        $social = [];
        if (isset($footer->social) && (is_array($footer->social) || is_object($footer->social))) {
            foreach ((array) $footer->social as $k => $url) {
                if ($u = $normalize($url)) {
                    $social[$k === 'twitter' ? 'x' : $k] = $u;
                }
            }
        }

        $contact = (object) ($footer->contact ?? new \stdClass());

        $logo = \App\Services\FooterLogo::settings((array) ($footer->logo ?? []));
        $root = defined('PUBLICROOT') ? PUBLICROOT : APPROOT;
        $logoPath = $seo->site_logo_dark ?? null;
        if ($logo['mode'] === 'custom' && is_file($root . $logo['path'])) {
            $logoPath = $logo['path'];
        }

        return [
            'company_text' => (string) ($footer->company_text ?? $seo->meta_description ?? $seo->meta_desc ?? ''),
            'logo'         => $logo['mode'] === 'none' ? '' : $absUrl($logoPath, URLROOT . '/imag/logo-eolo-web-dark.svg'),
            'logo_desktop_width' => $logo['desktop_width'],
            'logo_mobile_width' => $logo['mobile_width'],
            'columns'      => $columns,
            'contact'      => [
                'email'     => (string) ($contact->email   ?? ''),
                'phone'     => (string) ($contact->phone   ?? ''),
                // Strip non-digit/non-plus for tel: links
                'phone_tel' => preg_replace('/[^\d+]/', '', (string) ($contact->phone ?? '')),
                'address'   => (string) ($contact->address ?? ''),
            ],
            'social' => $social,
            'year'   => (int) date('Y'),
        ];
    }

    /**
     * Build the data bundle the admin layout (`admin/layout/base.twig`)
     * expects: current user, UI prefs, sidebar tree with `active` flags
     * already resolved server-side.
     *
     * Pass $activeKey from each controller action (e.g. 'dashboard', 'pages',
     * 'settings.smtp'). The sidebar uses it to compute `active` per link —
     * cleaner than the legacy `$title == 'Dashboard'` string checks.
     */
    protected function adminLayoutData(array $extra = []): array
    {
        $currentUser = null;
        if (!empty($_SESSION['user_id'])) {
            $currentUser = (new \App\Models\UserModel())->findById($_SESSION['user_id']);
        }

        $uiPrefs = new \stdClass();
        if ($currentUser && !empty($currentUser->ui_prefs)) {
            $decoded = json_decode((string) $currentUser->ui_prefs);
            if (is_object($decoded)) $uiPrefs = $decoded;
        }

        $density = ($uiPrefs->visual_density ?? 'comfortable') === 'compact'
            ? 'density-compact' : '';

        $isCollapsed = false;
        if (!empty($uiPrefs->sidebar_remember_state)) {
            $isCollapsed = $_SESSION['sidebar_collapsed']
                ?? ($uiPrefs->sidebar_collapsed_default ?? false);
        } else {
            $isCollapsed = $uiPrefs->sidebar_collapsed_default ?? false;
        }

        $role     = $_SESSION['user_role']  ?? 'VIEWER';
        $name     = $_SESSION['user_name']  ?? '';
        $email    = $_SESSION['user_email'] ?? '';
        $initial  = mb_strtoupper(mb_substr($name !== '' ? $name : '?', 0, 1));
        $isSuper  = $role === 'SUPER_ADMIN';
        $isClient = $isSuper || $role === 'CLIENT_ADMIN';

        $activeKey = (string) ($extra['active_key'] ?? '');

        // Sidebar is a data structure, not 200 lines of HTML.
        // Visibility rules live in PHP; Twig only loops.
        $sections = [
            [
                'key'      => 'home',
                'title'    => __('home'),
                'visible'  => true,
                'items'    => [
                    ['key' => 'dashboard', 'label' => __('dashboard'), 'icon' => 'layout-dashboard',
                     'url' => URLROOT . '/admin', 'tooltip' => __('dashboard_tooltip')],
                ],
            ],
            [
                'key'      => 'content-design',
                'title'    => __('content_design'),
                'expand_default' => true,
                'visible'  => true,
                'items'    => array_values(array_filter([
                    ['key' => 'pages',           'label' => __('pages'),    'icon' => 'file-text',        'url' => URLROOT . '/admin/pages',           'tooltip' => __('pages_tooltip')],
                    ['key' => 'pages.categories','label' => __('page_categories'), 'icon' => 'folder-open', 'url' => URLROOT . '/admin/pages/categories', 'tooltip' => __('page_categories_tooltip')],
                    ['key' => 'media',           'label' => __('media'),    'icon' => 'image',            'url' => URLROOT . '/admin/media',           'tooltip' => __('media_tooltip')],
                    ['key' => 'menu',            'label' => __('menus'),    'icon' => 'menu',             'url' => URLROOT . '/admin/menu',            'tooltip' => __('menus_tooltip')],
                    ['key' => 'branding',        'label' => __('visual_identity'), 'icon' => 'palette',  'url' => URLROOT . '/admin/branding',        'tooltip' => __('visual_identity_tooltip')],
                    ['key' => 'icons',           'label' => __('iconography'),      'icon' => 'shapes',   'url' => URLROOT . '/admin/icons',           'tooltip' => __('iconography_tooltip')],
                    ['key' => 'settings.footer', 'label' => __('footer'),   'icon' => 'layout',           'url' => URLROOT . '/admin/settings/footer', 'tooltip' => __('footer_tooltip')],
                    ['key' => 'forms',           'label' => __('forms'),  'icon' => 'list-checks',      'url' => URLROOT . '/admin/forms',           'tooltip' => __('forms_tooltip')],
                    $isClient ? ['key' => 'templates', 'label' => __('design_templates'), 'icon' => 'package', 'url' => URLROOT . '/admin/templates', 'tooltip' => __('design_templates_tooltip')] : null,
                ])),
            ],
            // ── Blog — sección dedicada (extraída de content-design para
            //    agrupar Artículos + Comentarios + Diseño bajo un único
            //    encabezado, patrón WordPress). El badge rojo de pendientes
            //    en Comentarios funciona como llamada a la atención.
            //    Colapsada por defecto: solo se auto-expande cuando uno de
            //    sus items es la página activa (lógica en línea ~362). ──
            [
                'key'      => 'blog',
                'title'    => __('blog'),
                // No expand_default — solo "Contenido y diseño" arranca abierto.
                'visible'  => true,
                'items'    => [
                    ['key' => 'blog.posts',      'label' => __('articles'),     'icon' => 'edit-3',           'url' => URLROOT . '/admin/blog',           'tooltip' => __('articles_tooltip')],
                    ['key' => 'blog.categories', 'label' => __('categories'),    'icon' => 'folder',          'url' => URLROOT . '/admin/blog/categories','tooltip' => __('categories_tooltip')],
                    ['key' => 'blog.comments',   'label' => __('comments'),   'icon' => 'message-square',   'url' => URLROOT . '/admin/blog/comments',  'tooltip' => __('comments_tooltip'),
                     'badge' => $this->pendingCommentsBadge()],
                    ['key' => 'blog.design',     'label' => __('blog_design'),'icon' => 'layout-template',  'url' => URLROOT . '/admin/blog/design',    'tooltip' => __('blog_design_tooltip')],
                ],
            ],
            // ── SEO — reubicado a la categoría "Apps" por la App eolo-seo.
            //    Los enlaces SEO los inyecta App\Apps\EoloSeo\EoloSeoApp en la
            //    sección 'apps' vía el filtro 'admin.sidebar.sections'. El motor
            //    SEO (meta tags, redirecciones, sitemap, 404) sigue en el core.
            //    Si la App está desactivada, el menú SEO no aparece, pero el SEO
            //    del sitio público no se ve afectado. ──
            [
                'key'      => 'users',
                'title'    => __('users'),
                'visible'  => $isClient,
                'items'    => [
                    ['key' => 'users', 'label' => __('users'), 'icon' => 'users', 'url' => URLROOT . '/admin/users', 'tooltip' => __('users_tooltip')],
                ],
            ],
            [
                'key'      => 'system',
                'title'    => __('system'),
                'visible'  => true,
                'items'    => array_values(array_filter([
                    ['key' => 'settings.smtp',        'label' => __('smtp_config'),  'icon' => 'mail',          'url' => URLROOT . '/admin/settings/smtp',        'tooltip' => __('smtp_tooltip')],
                    ['key' => 'mail-logs',            'label' => __('mail_logs'),    'icon' => 'mail-warning',  'url' => URLROOT . '/admin/mail-logs',            'tooltip' => __('mail_logs_tooltip')],
                    ['key' => 'settings.maintenance', 'label' => __('maintenance'),  'icon' => 'construction',  'url' => URLROOT . '/admin/settings/maintenance', 'tooltip' => __('maintenance_tooltip')],
                    $isSuper  ? ['key' => 'audit',    'label' => __('audit'),        'icon' => 'shield-check',  'url' => URLROOT . '/admin/audit',                'tooltip' => __('audit_tooltip')]   : null,
                    $isClient ? ['key' => 'backups',  'label' => __('backups'),      'icon' => 'database',      'url' => URLROOT . '/admin/backups',              'tooltip' => __('backups_tooltip')] : null,
                    $isClient ? ['key' => 'security', 'label' => __('security'),     'icon' => 'shield',        'url' => URLROOT . '/admin/security',             'tooltip' => __('security_tooltip')] : null,
                    $isClient ? ['key' => 'update',   'label' => __('update'),    'icon' => 'arrow-up-circle','url' => URLROOT . '/admin/update',              'tooltip' => __('update_tooltip')] : null,
                    $isClient ? ['key' => 'license',  'label' => __('license'),      'icon' => 'key',           'url' => URLROOT . '/admin/license',              'tooltip' => __('license_tooltip')] : null,
                    ['key' => 'about',                'label' => __('about'),        'icon' => 'info',          'url' => URLROOT . '/admin/about',                'tooltip' => __('about_tooltip')],
                ])),
            ],
            // ── Apps (plugins) — SUPER_ADMIN only. Active Apps inject their
            //    own items into this section via the 'admin.sidebar.sections'
            //    filter (see AppContext::sidebarItem). The manager link is
            //    always present so there's an entry point even with zero Apps.
            [
                'key'      => 'apps',
                'title'    => __('apps'),
                // Visible para todos los roles: las Apps (p. ej. eolo-seo)
                // inyectan items que deben verse aunque el usuario no sea
                // SUPER_ADMIN. El enlace "Gestionar Apps" sigue siendo solo de
                // SUPER_ADMIN. Una sección sin items no se renderiza (ver
                // base.twig), así que para roles sin Apps activas no aparece.
                'visible'  => true,
                'items'    => array_values(array_filter([
                    $isSuper ? ['key' => 'apps', 'label' => __('manage_apps'), 'icon' => 'puzzle', 'url' => URLROOT . '/admin/apps', 'tooltip' => __('manage_apps_tooltip')] : null,
                ])),
            ],
            [
                'key'      => 'config',
                'title'    => __('settings'),
                'visible'  => true,
                'items'    => [
                    ['key' => 'settings', 'label' => __('settings'), 'icon' => 'sliders', 'url' => URLROOT . '/admin/config', 'tooltip' => __('settings_tooltip')],
                ],
            ],
        ];

        // Let active Apps contribute sidebar items/sections before we resolve
        // active/open state, so injected items get decorated too. The hook bus
        // was populated by AppManager::boot() earlier in the request.
        try {
            $sections = \App\Core\Apps\HookManager::instance()
                ->applyFilters('admin.sidebar.sections', $sections, $activeKey);
        } catch (\Throwable $e) {
            app_log('[apps] sidebar filter failed: ' . $e->getMessage());
        }

        // Decorate every item with `active` based on $activeKey.
        // A section is open (non-collapsed) when it has any active item OR
        // when it carries the `expand_default` flag.
        foreach ($sections as &$sec) {
            $sec['active'] = false;
            if (!isset($sec['items']) || !is_array($sec['items'])) $sec['items'] = [];
            foreach ($sec['items'] as &$item) {
                $item['active'] = ($item['key'] === $activeKey);
                if ($item['active']) $sec['active'] = true;
            }
            unset($item);
            $sec['open'] = $sec['active'] || !empty($sec['expand_default']);
        }
        unset($sec);

        return array_merge([
            'title'           => $extra['title'] ?? 'Admin',
            'current_user'    => $currentUser,
            'user_name'       => $name,
            'user_email'      => $email,
            'user_role'       => $role,
            'user_initial'    => $initial,
            'density_class'   => $density,
            'sidebar_collapsed' => (bool) $isCollapsed,
            'sidebar_sections' => $sections,
            'lang'            => \App\Core\LanguageService::getCurrentLang(),
            'sidebar_logo'    => URLROOT . '/imag/logo-eolo-web-white.svg',
        ], $extra);
    }

    /**
     * Sidebar badge: count of pending comments to moderate. Returns the int
     * or '' when there are none (Twig hides the badge on falsy values).
     * Wrapped in try/catch so a missing comments table doesn't kill the
     * whole sidebar render on fresh installs.
     */
    protected function pendingCommentsBadge(): int|string
    {
        try {
            $n = (new \App\Models\BlogCommentModel())->countPending();
            return $n > 0 ? $n : '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Sidebar badge: count of unresolved 404 errors. Same pattern as
     * pendingCommentsBadge() — returns '' when there are none so the
     * sidebar template hides the badge on falsy values.
     */
    protected function pending404Badge(): int|string
    {
        try {
            $n = (new \App\Models\Seo404Model())->countUnresolved();
            return $n > 0 ? $n : '';
        } catch (\Throwable $e) {
            return '';
        }
    }
}
