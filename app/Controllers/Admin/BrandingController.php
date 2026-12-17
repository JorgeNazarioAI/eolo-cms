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
namespace App\Controllers\Admin;

use App\Core\BrandingPresenter;
use App\Core\CacheService;
use App\Core\Database;
use App\Services\BrandColorLibrary;
use App\Services\BrandColorUsage;
use App\Services\BrandImageUpload;
use App\Models\CustomIconModel;
use App\Models\SettingsModel;
use App\Services\DesignSystemWorkflow;

/**
 * Branding (corporate color palette) editor.
 *
 * Storage: settings table, key `brand_colors`, JSON map of ~22 tokens.
 * Output:  a sanitized palette is loaded on every page load by the
 *          frontend layout, which injects it as `<style>:root{…}</style>`
 *          in <head>.
 *
 * Why a dedicated controller (not folded into ConfigController):
 *   - the palette has its own audit trail (UPDATE_BRANDING)
 *   - it has its own cache invalidation hook (CacheService::clearAll)
 *   - it's a distinct user-facing feature with its own sidebar entry
 */
class BrandingController extends BaseAdminController
{
    private const PALETTE_SETTINGS = ['brand_colors', 'brand_distribution', 'brand_menu_styles', 'brand_public_theme', 'brand_typography', \App\Services\DesignSystem::KEY];

    private SettingsModel $settings;
    private DesignSystemWorkflow $designWorkflow;

    public function __construct()
    {
        parent::__construct();
        // Color editing is a high-trust action — restrict like other branding
        // settings (footer, SEO, etc.).
        $this->requireRole('CLIENT_ADMIN');
        $this->settings = new SettingsModel();
        $this->designWorkflow = new DesignSystemWorkflow($this->settings);
    }

    public function index(): void
    {
        // Logos & favicon live under the existing `seo` settings key — the
        // public layout (header.view.php / Controller::frontendLayoutData)
        // already reads $seo->site_logo_*, so storage stays back-compatible.
        $liveSnapshot = $this->designWorkflow->currentSnapshot();
        $workflowState = $this->designWorkflow->state();
        $draft = $workflowState['draft'];
        $editorSnapshot = is_array($draft) ? $draft['proposal'] : $liveSnapshot;
        $paletteVersion = DesignSystemWorkflow::version($liveSnapshot);
        $seoRaw = $this->settings->get('seo');
        $seo = is_object($seoRaw) ? $seoRaw : (object) [];
        foreach (['site_logo_light', 'site_logo_dark', 'favicon'] as $f) {
            if (!isset($seo->{$f})) $seo->{$f} = '';
        }

        // Brand icon library — read-only context for the "Iconos de la marca"
        // tab. CRUD travels via AJAX to CustomIconController, so this view
        // only needs the initial list snapshot.
        $iconsModel = new CustomIconModel();

        // ?tab=brand_icons (or any other tab) opens that panel directly via JS.
        $activeTab = (string) ($_GET['tab'] ?? '');

        $imageErrors = $_SESSION['branding_image_errors'] ?? [];
        $saved = !empty($_SESSION['branding_saved']);
        $published = !empty($_SESSION['branding_published']);
        unset($_SESSION['branding_saved'], $_SESSION['branding_published']);
        $saveError = $_SESSION['branding_palette_error'] ?? null;
        unset($_SESSION['branding_palette_error']);
        $menuNotice = $_SESSION['branding_menu_notice'] ?? [];
        unset($_SESSION['branding_image_errors'], $_SESSION['branding_saved'], $_SESSION['branding_menu_notice']);
        $imageRules = [];
        foreach (array_merge(BrandImageUpload::FIELDS, \App\Services\MobileLogo::IMAGES) as $field) {
            $imageRules[$field] = BrandImageUpload::rules($field);
        }
        $previewMenu = [];
        $previewChildren = [];
        foreach ((new \App\Models\MenuModel())->getAll(true) as $link) {
            if ($link->parent_id === null) {
                $previewMenu[$link->id] = [
                    'label' => $link->label,
                    'active' => in_array(trim((string) $link->url, '/'), ['', 'inicio'], true),
                ];
            } else {
                $previewChildren[$link->parent_id][] = ['label' => $link->label];
            }
        }
        foreach ($previewMenu as $id => &$link) {
            $link['children'] = $previewChildren[$id] ?? [];
        }
        unset($link);
        $socialIcons = [
            'linkedin' => 'linkedin-in', 'x' => 'x-twitter', 'twitter' => 'x-twitter',
            'instagram' => 'instagram', 'facebook' => 'facebook-f', 'youtube' => 'youtube',
            'tiktok' => 'tiktok', 'whatsapp' => 'whatsapp',
        ];
        $socialProfiles = array_filter((array) ($this->settings->get('footer')->social ?? []));
        $previewSocialIcons = array_unique(array_intersect_key($socialIcons, $socialProfiles));

        $library = $editorSnapshot[BrandColorLibrary::KEY];
        $libraryNotice = $_SESSION['brand_color_library_notice'] ?? null;
        unset($_SESSION['brand_color_library_notice']);
        $baseColors = $editorSnapshot['brand_colors'];
        $darkPalette = BrandColorLibrary::applyAssignments(BrandingPresenter::distributeColors($baseColors, 'dark'), $library);
        $groups = BrandingPresenter::groups();
        if ((new \App\Models\AppModel())->isInstalled('eolo-catalog')) {
            $groups[] = ['key'=>'catalog', 'label'=>'Catálogo', 'icon'=>'shopping-bag', 'tokens'=>[],
                'description'=>'Diseño base del catálogo y sus fichas, vinculado con la identidad visual.'];
        }
        $catalogRoute = (new \App\Models\AppModel())->getSettings('eolo-catalog')->route_base ?? 'catalogo';
        if (!is_string($catalogRoute) || !preg_match('/^[a-z0-9-]+$/D', $catalogRoute)) $catalogRoute = 'catalogo';
        $catalogNotice = $_SESSION['catalog_design_notice'] ?? [];
        unset($_SESSION['catalog_design_notice']);
        $menuStyle = array_replace(
            (array) $this->settings->get('menu_style'),
            $editorSnapshot['brand_header_settings'],
            $editorSnapshot['brand_header_button']
        );
        $this->twig('admin/branding/index', $this->adminLayoutData([
            'active_key'        => 'branding',
            'title'             => 'Identidad Visual',
            'palette'           => $editorSnapshot['brand_colors'],
            'color_library_base_colors' => $liveSnapshot['brand_colors'],
            'color_library' => $library,
            'color_library_version' => BrandColorLibrary::version($library),
            'color_library_usage' => BrandColorUsage::collect(Database::getInstance()->getPdo(), $library),
            'color_library_notice' => $libraryNotice,
            'color_library_roles' => BrandColorLibrary::ROLES,
            'color_library_global_options' => BrandColorLibrary::globalOptions(),
            'public_theme'      => $editorSnapshot['brand_public_theme']['mode'],
            'typography'        => $editorSnapshot['brand_typography'],
            'design_tokens'     => $editorSnapshot[\App\Services\DesignSystem::KEY],
            'custom_fonts'      => BrandingPresenter::loadCustomFonts($this->settings),
            'menu_styles'         => $editorSnapshot['brand_menu_styles'],
            'menu_style_defaults' => BrandingPresenter::MENU_STYLE_DEFAULTS,
            // Layout and scroll settings are saved independently from the palette.
            'menu_style'          => array_replace($menuStyle, \App\Services\MobileLogo::settings($menuStyle)),
            'preview_dark_bg'     => $darkPalette['menu_bg'],
            'preview_dark_menu'   => $darkPalette['mobile_menu_bg'],
            'preview_menu'        => array_values($previewMenu),
            'preview_host'        => parse_url(URLROOT, PHP_URL_HOST) ?: SITENAME,
            'preview_social_icons' => array_map(static fn ($icon) => 'fa:brands:' . $icon, $previewSocialIcons),
            'distribution'      => $editorSnapshot['brand_distribution'],
            'defaults'          => BrandingPresenter::DEFAULTS,
            'allowed_fonts'     => BrandingPresenter::ALLOWED_FONTS,
            'groups'            => $groups,
            'catalog_design'    => \App\Services\CatalogDesign::load($this->settings),
            'catalog_choices'   => \App\Services\CatalogDesign::CHOICES,
            'catalog_notice'    => $catalogNotice,
            'catalog_public_url' => URLROOT . '/' . $catalogRoute,
            'seo'               => $seo,
            'brand_icons_items' => $iconsModel->listActive(200, 0),
            'brand_icons_count' => $iconsModel->countActive(),
            'brand_icons_cap_hard' => CustomIconModel::CAP_HARD,
            'brand_icons_cap_warn' => CustomIconModel::CAP_WARN,
            'active_tab'        => $imageErrors ? 'logos' : $activeTab,
            'image_rules'       => $imageRules,
            'image_errors'      => $imageErrors,
            'branding_saved'    => $saved,
            'branding_published' => $published,
            'branding_palette_version' => $paletteVersion,
            'branding_draft' => $draft,
            'branding_draft_changes' => is_array($draft)
                ? DesignSystemWorkflow::compare($draft['base_snapshot'] ?? $liveSnapshot, $draft['proposal'] ?? []) : [],
            'branding_history' => $workflowState['history'],
            'branding_draft_version' => (string) ($draft['version'] ?? ''),
            'branding_palette_error' => $saveError,
            'branding_menu_notice' => $menuNotice,
        ]));
    }

    public function updateColorLibrary(): void
    {
        $location = URLROOT . '/admin/branding?tab=brand#brand-color-library';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            header('Location: ' . $location, true, 303);
            exit;
        }

        try {
            $payload = $_POST['color_library'] ?? null;
            if (!is_string($payload)) {
                throw new \DomainException('La biblioteca de colores no se recibió correctamente.');
            }
            $next = BrandColorLibrary::normalize(json_decode($payload, true, 32, JSON_THROW_ON_ERROR));
            $live = $this->designWorkflow->currentSnapshot();
            $state = $this->designWorkflow->state();
            $editor = is_array($state['draft']) ? $state['draft']['proposal'] : $live;
            $editorLibrary = BrandColorLibrary::fromStorage($editor[BrandColorLibrary::KEY] ?? []);
            $liveLibrary = BrandColorLibrary::fromStorage($live[BrandColorLibrary::KEY] ?? []);
            if (($_POST['color_library_version'] ?? '') !== BrandColorLibrary::version($editorLibrary)) {
                throw new \DomainException('La biblioteca cambió desde que la abriste. Revisa la versión actual antes de guardar.');
            }
            BrandColorLibrary::validateUpdate($liveLibrary, $next);
            $proposal = array_replace($editor, [BrandColorLibrary::KEY => $next]);
            $saved = $this->designWorkflow->saveDraft(
                $proposal,
                (string) ($_POST['branding_palette_version'] ?? ''),
                (string) ($_POST['branding_draft_version'] ?? ''),
                (int) $this->currentUser->id
            );
            if (!$saved['ok']) {
                throw new \DomainException('El diseño global cambió desde que abriste el editor. Recarga y compara.');
            }
        } catch (\Throwable $error) {
            if (!$error instanceof \DomainException && !$error instanceof \JsonException) {
                app_log('[brand colors] ' . $error->getMessage());
            }
            $_SESSION['brand_color_library_notice'] = [
                'error' => true,
                'message' => $error instanceof \DomainException ? $error->getMessage() : 'No se pudo guardar la biblioteca de colores.',
            ];
            header('Location: ' . $location, true, 303);
            exit;
        }

        $this->auditModel->log((int) $this->currentUser->id, 'SAVE_BRAND_COLOR_LIBRARY_DRAFT', 'settings', null, [
            'colors' => count($next['colors']),
            'palettes' => count($next['palettes']),
            'assignments' => count($next['assignments']),
        ]);
        $_SESSION['brand_color_library_notice'] = ['message' => 'Biblioteca añadida al borrador global; el sitio público no cambió.'];
        header('Location: ' . $location, true, 303);
        exit;
    }

    public function update(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            header('Location: ' . URLROOT . '/admin/branding');
            exit;
        }

        $scope = $_POST['branding_scope'] ?? '';
        if ($scope === 'catalog_design') {
            $input = array_intersect_key($_POST, \App\Services\CatalogDesign::DEFAULTS);
            $errors = \App\Services\CatalogDesign::errors($input);
            if (!$errors) {
                try {
                    if (!$this->settings->patch('catalog_design', $input)) throw new \RuntimeException('Catalog design save failed.');
                    (new CacheService())->clearAll();
                    $this->auditModel->log((int)$this->currentUser->id, 'UPDATE_CATALOG_DESIGN', 'settings', null, $input);
                } catch (\Throwable $error) {
                    app_log('[catalog design] ' . $error->getMessage());
                    $errors['save'] = 'No se pudo guardar el diseño. Inténtalo de nuevo.';
                }
            }
            $_SESSION['catalog_design_notice'] = ['errors'=>$errors, 'message'=>$errors ? 'Revisa los campos indicados.' : 'Diseño del catálogo guardado.'];
            header('Location: '.URLROOT.'/admin/branding?tab=catalog', true, 303);
            exit;
        }
        if (in_array($scope, ['menu', 'header_button'], true)) {
            $this->saveMenuAppearance($scope === 'header_button');
        }

        $mobileOnly = $scope === 'mobile_images';
        $errors = $this->saveImages($mobileOnly ? \App\Services\MobileLogo::IMAGES : array_merge(BrandImageUpload::FIELDS, \App\Services\MobileLogo::IMAGES));
        if ($errors) {
            $_SESSION['branding_image_errors'] = $errors;
            header('Location: ' . URLROOT . '/admin/branding?tab=logos');
            exit;
        }

        if ($mobileOnly || $scope === 'images') {
            (new CacheService())->clearAll();
            $this->auditModel->log((int) $this->currentUser->id, $mobileOnly ? 'UPDATE_MOBILE_LOGOS' : 'UPDATE_BRAND_IMAGES', 'settings', null);
            $_SESSION['branding_saved'] = true;
            header('Location: ' . URLROOT . '/admin/branding?tab=logos' . ($mobileOnly ? '#mobileVariants' : ''), true, 303);
            exit;
        }

        // ── 1. Colors ──────────────────────────────────────────────────────
        // sanitize() drops anything that isn't a valid 6-digit hex.
        $clean = BrandingPresenter::sanitize($_POST['colors'] ?? []);

        // Harmonic auto-distribution: when enabled, the full palette is
        // recomputed from the three brand colors before storing, so manually
        // edited tabs are intentionally overwritten. Config is persisted under
        // its own settings key (never mixed into the hex palette).
        $dist = BrandingPresenter::sanitizeDistribution($_POST['distribution'] ?? []);
        if ($dist['auto'] === '1') {
            $clean = BrandingPresenter::distributeColors($clean, $dist['mode']);
        }
        $typo = BrandingPresenter::sanitizeTypography($_POST['typography'] ?? []);
        $designTokens = \App\Services\DesignSystem::sanitize($_POST['design_tokens'] ?? []);
        $menuStyles = BrandingPresenter::sanitizeMenuStyles($_POST['menu_styles'] ?? []);
        $snapshot = $this->designWorkflow->currentSnapshot();
        $proposal = array_replace($snapshot, [
            'brand_colors' => $clean,
            'brand_distribution' => $dist,
            'brand_menu_styles' => $menuStyles,
            'brand_typography' => $typo,
            \App\Services\DesignSystem::KEY => $designTokens,
        ]);
        if (isset($_POST['public_theme'])) {
            $proposal['brand_public_theme'] = ['mode' => BrandingPresenter::publicTheme($_POST['public_theme'])];
        }
        try {
            $result = $this->designWorkflow->saveDraft(
                $proposal,
                (string) ($_POST['branding_palette_version'] ?? ''),
                (string) ($_POST['branding_draft_version'] ?? ''),
                (int) $this->currentUser->id
            );
            if (!$result['ok']) {
                $_SESSION['branding_palette_error'] = $result['conflict'] === 'live'
                    ? 'La identidad publicada cambió desde que abriste este formulario. Recarga y compara antes de guardar.'
                    : 'Otra cuenta modificó el borrador. Recarga para revisar los cambios antes de continuar.';
                header('Location: ' . URLROOT . '/admin/branding', true, 303);
                exit;
            }
            $this->auditModel->log((int) $this->currentUser->id, 'SAVE_BRANDING_DRAFT', 'settings', null,
                DesignSystemWorkflow::compare($snapshot, $proposal));
        } catch (\Throwable $error) {
            app_log('[branding draft] ' . $error->getMessage());
            $_SESSION['branding_palette_error'] = 'No se pudo guardar el borrador. La identidad publicada no cambió.';
            header('Location: ' . URLROOT . '/admin/branding', true, 303);
            exit;
        }

        $_SESSION['branding_saved'] = true;
        header('Location: ' . URLROOT . '/admin/branding?draft=1', true, 303);
        exit;
    }

    public function publishDesignDraft(): void
    {
        $this->requirePostRequest();
        $expected = (string) ($_POST['branding_draft_version'] ?? '');
        try {
            $result = $this->designWorkflow->publish($expected, (int) $this->currentUser->id);
            if (!$result['ok']) {
                $_SESSION['branding_palette_error'] = 'El borrador o la identidad publicada cambiaron. Recarga y vuelve a comparar.';
            } else {
                $this->auditModel->log((int) $this->currentUser->id, 'PUBLISH_BRANDING', 'settings', null,
                    DesignSystemWorkflow::compare($result['before'], $result['after']));
                $_SESSION['branding_published'] = true;
            }
        } catch (\Throwable $error) {
            app_log('[branding publish] ' . $error->getMessage());
            $_SESSION['branding_palette_error'] = 'No se pudo publicar el borrador; se conservaron los valores publicados.';
        }
        header('Location: ' . URLROOT . '/admin/branding', true, 303);
        exit;
    }

    public function discardDesignDraft(): void
    {
        $this->requirePostRequest();
        $ok = $this->designWorkflow->discardDraft((string) ($_POST['branding_draft_version'] ?? ''));
        $_SESSION['branding_palette_error'] = $ok ? null : 'El borrador cambió y no se descartó. Recarga la página.';
        header('Location: ' . URLROOT . '/admin/branding', true, 303);
        exit;
    }

    public function restoreDesignRevision(int $id): void
    {
        $this->requirePostRequest();
        $result = $this->designWorkflow->restoreRevision(
            $id,
            (string) ($_POST['branding_palette_version'] ?? ''),
            (string) ($_POST['branding_draft_version'] ?? ''),
            (int) $this->currentUser->id
        );
        $_SESSION['branding_palette_error'] = $result['ok'] ? null : 'No se pudo restaurar: el historial o la identidad cambiaron.';
        header('Location: ' . URLROOT . '/admin/branding?tab=brand', true, 303);
        exit;
    }

    private function requirePostRequest(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            header('Location: ' . URLROOT . '/admin/branding', true, 303);
            exit;
        }
    }

    private function saveMenuAppearance(bool $button): never
    {
        $pdo = \App\Core\Database::getInstance()->getPdo();
        $message = $button ? 'Botón de la cabecera guardado.' : 'Apariencia del menú guardada.';
        $staged = false;
        $newDraftVersion = null;
        try {
            $pdo->beginTransaction();
            $pdo->query("SELECT `key` FROM settings WHERE `key` IN ('brand_colors', 'brand_distribution', 'brand_menu_styles', 'menu_style') FOR UPDATE")->fetchAll();
            $distribution = BrandingPresenter::sanitizeDistribution($this->settings->get('brand_distribution'));
            $manual = ($_POST['menu_colors_manual'] ?? '') === '1';
            if (!$manual && $distribution['auto'] !== '1') {
                throw new \DomainException('Guarda los colores automáticos desde Marca para activarlos.');
            }
            if ($manual && $distribution['auto'] === '1' && ($_POST['menu_disable_auto'] ?? '') !== '1') {
                throw new \DomainException('Otra sesión activó los colores automáticos. Recarga Identidad visual antes de cambiar estos colores.');
            }
            $buttonKeys = array_flip(BrandingPresenter::HEADER_BUTTON_COLORS);
            if ($button) {
                $storedHeader = (array) $this->settings->get('menu_style');
                $buttonSettings = array_intersect_key(BrandingPresenter::sanitizeHeaderButton($_POST), $_POST);
                // The old enabled flag still supplies the default for installations
                // with no explicit right_element_type. Keep its stored value.
                unset($buttonSettings['cta_enabled']);
                $changes = ['menu_style' => array_replace($storedHeader, $buttonSettings)];
                $colorKeys = $buttonKeys;
            } else {
                $styles = array_replace(BrandingPresenter::loadMenuStyles($this->settings), (array) ($_POST['menu_styles'] ?? []));
                $changes = ['brand_menu_styles' => BrandingPresenter::sanitizeMenuStyles($styles)];
                $colorKeys = [];
                foreach (BrandingPresenter::groups() as $group) {
                    if ($group['key'] === 'menu') {
                        $colorKeys = array_diff_key(array_flip(array_column($group['tokens'], 'key')), $buttonKeys);
                        break;
                    }
                }
            }
            if ($manual) {
                $colors = array_intersect_key((array) ($_POST['colors'] ?? []), $colorKeys);
                if ($colors) {
                    $changes['brand_colors'] = BrandingPresenter::sanitize(array_replace(
                        BrandingPresenter::loadBasePalette($this->settings),
                        $colors
                    ));
                }
                if ($distribution['auto'] === '1') {
                    $changes['brand_distribution'] = array_replace($distribution, ['auto' => '0']);
                }
            }
            // Close the validation read transaction before the workflow opens
            // its own transaction and performs the version checks atomically.
            $pdo->commit();
            $snapshot = $this->designWorkflow->currentSnapshot();
            $designChanges = $changes;
            unset($designChanges['menu_style']);
            $proposal = array_replace($snapshot, $designChanges);
            if ($button) {
                $buttonKeys = array_flip(array_merge(BrandingPresenter::HEADER_BUTTON_COLORS, [
                    'cta_enabled', 'cta_text', 'cta_url', 'right_element_type', 'cta_style',
                    'cta_border_radius', 'cta_border_width', 'header_phone',
                ]));
                $proposal['brand_header_button'] = array_replace(
                    $snapshot['brand_header_button'],
                    array_intersect_key($buttonSettings, $buttonKeys)
                );
            }
            $result = $this->designWorkflow->saveDraft(
                $proposal,
                (string) ($_POST['branding_palette_version'] ?? ''),
                (string) ($_POST['branding_draft_version'] ?? ''),
                (int) $this->currentUser->id
            );
            if (!$result['ok']) {
                throw new \DomainException('El diseño global cambió en otra sesión. Recarga y compara antes de guardar.');
            }
            $staged = true;
            $newDraftVersion = (string) $result['draft']['version'];
            $message = $button
                ? 'Borrador del botón de cabecera guardado; sigue sin publicar.'
                : 'Borrador de apariencia guardado; sigue sin publicar.';
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $message = $error instanceof \DomainException ? $error->getMessage() : ($button ? 'No se pudo guardar el botón. Inténtalo de nuevo.' : 'No se pudo guardar la apariencia. Inténtalo de nuevo.');
            if (!($error instanceof \DomainException)) app_log('[branding] ' . $error->getMessage());
            if ($this->wantsJson()) $this->json(['status' => 'error', 'message' => $message], 422);
            $_SESSION['branding_menu_notice'] = ['error' => true, 'message' => $message];
            header('Location: ' . URLROOT . '/admin/branding?tab=menu', true, 303);
            exit;
        }
        if (!$staged) (new CacheService())->clearAll();
        $this->auditModel->log((int) $this->currentUser->id, $button ? 'SAVE_BRANDING_HEADER_BUTTON_DRAFT' : 'SAVE_BRANDING_MENU_DRAFT', 'settings', null, $changes);
        if ($this->wantsJson()) $this->json(['status' => 'success', 'message' => $message, 'draft_version' => $newDraftVersion]);
        $_SESSION['branding_menu_notice'] = ['message' => $message];
        header('Location: ' . URLROOT . '/admin/branding?tab=menu', true, 303);
        exit;
    }

    private function saveImages(array $fields): array
    {
        $root = defined('PUBLICROOT') ? PUBLICROOT : APPROOT;
        $directory = $root . '/uploads/settings/';
        $pending = [];
        $errors = [];
        foreach ($fields as $field) {
            $upload = $_FILES['file_' . $field] ?? null;
            if ($upload && $upload['error'] !== UPLOAD_ERR_NO_FILE) {
                try {
                    $pending[$field] = BrandImageUpload::read($field, $upload);
                } catch (\DomainException $e) {
                    $errors[$field] = $e->getMessage();
                }
            } elseif (($_POST['delete_' . $field] ?? '') === '1') {
                $pending[$field] = null;
            }
        }
        if ($errors || !$pending) {
            return $errors;
        }

        $pdo = Database::getInstance()->getPdo();
        $field = array_key_first($pending);
        $created = [];
        try {
            $pdo->beginTransaction();
            $previous = (array) $this->settings->getForUpdate('seo');
            $seo = $previous;
            foreach ($pending as $field => $bytes) {
                if ($bytes === null) {
                    $seo[$field] = '';
                    continue;
                }
                if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
                    throw new \RuntimeException();
                }
                $ext = strtolower(pathinfo($_FILES['file_' . $field]['name'], PATHINFO_EXTENSION));
                $prefix = '/uploads/settings/';
                if ($ext === 'svg') {
                    $svgDirectory = $directory . 'brand-svg/';
                    if (!is_dir($svgDirectory) && !@mkdir($svgDirectory, 0755) && !is_dir($svgDirectory)) {
                        throw new \RuntimeException();
                    }
                    // The uploads tree denies SVG. Permit only the sanitized, generated brand files.
                    $policy = $svgDirectory . '.htaccess';
                    if (!is_file($policy) && !copy(APPROOT . '/config/branding-svg.htaccess', $policy)) {
                        throw new \RuntimeException();
                    }
                    $prefix .= 'brand-svg/';
                }
                // Reuse the installed SVG serving policy and its generated logo filenames.
                $stem = preg_replace('/_mobile$/', '', $field);
                $path = $prefix . $stem . '_' . bin2hex(random_bytes(12)) . '.' . $ext;
                $created[] = $root . $path;
                if (@file_put_contents($root . $path, $bytes) !== strlen($bytes)) {
                    throw new \RuntimeException();
                }
                $seo[$field] = $path;
            }
            if (!$this->settings->set('seo', $seo)) {
                throw new \RuntimeException();
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            foreach ($created as $file) {
                @unlink($file);
            }
            return [$field => 'No se pudo guardar. Comprueba el almacenamiento y vuelve a seleccionar el archivo.'];
        }
        foreach (array_keys($pending) as $field) {
            $old = $previous[$field] ?? '';
            $stem = preg_replace('/_mobile$/', '', $field);
            if (is_string($old) && preg_match('~^/uploads/settings/(?:brand-svg/)?' . $stem . '_[a-z0-9]+\.[a-z0-9]+$~iD', $old) && !in_array($old, $seo, true)) {
                @unlink($root . $old);
            }
        }
        return [];
    }

    public function reset(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            header('Location: ' . URLROOT . '/admin/branding');
            exit;
        }

        $current = $this->designWorkflow->currentSnapshot();
        $proposal = array_replace($current, [
            'brand_colors' => BrandingPresenter::DEFAULTS,
            'brand_distribution' => ['auto' => '0', 'mode' => 'light'],
            'brand_menu_styles' => BrandingPresenter::MENU_STYLE_DEFAULTS,
        ]);
        $result = $this->designWorkflow->saveDraft(
            $proposal,
            (string) ($_POST['branding_palette_version'] ?? ''),
            (string) ($_POST['branding_draft_version'] ?? ''),
            (int) $this->currentUser->id
        );
        if (!$result['ok']) {
            $_SESSION['branding_palette_error'] = 'La identidad cambió; no se creó el borrador de restauración. Recarga y compara.';
            header('Location: ' . URLROOT . '/admin/branding', true, 303);
            exit;
        }
        $this->auditModel->log((int) $this->currentUser->id, 'SAVE_BRANDING_RESET_DRAFT', 'settings', null,
            DesignSystemWorkflow::compare($current, $proposal));
        header('Location: ' . URLROOT . '/admin/branding?draft=reset', true, 303);
        exit;
    }

    public function uploadFont(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            header('Location: ' . URLROOT . '/admin/branding');
            exit;
        }

        $fontName = trim((string) ($_POST['font_name'] ?? ''));
        // Clean font name (alphanumeric, spaces, underscores, hyphens)
        $fontName = preg_replace('/[^a-zA-Z0-9\s_\-]/', '', $fontName);
        $fontName = trim((string) $fontName);

        if ($fontName === '') {
            header('Location: ' . URLROOT . '/admin/branding?tab=text&error=name_empty');
            exit;
        }

        $fileUploaded = isset($_FILES['font_file']) && $_FILES['font_file']['error'] === UPLOAD_ERR_OK;
        if (!$fileUploaded) {
            header('Location: ' . URLROOT . '/admin/branding?tab=text&error=upload_failed');
            exit;
        }

        $file = $_FILES['font_file'];
        $ext  = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if ($ext !== 'woff2') {
            header('Location: ' . URLROOT . '/admin/branding?tab=text&error=invalid_format');
            exit;
        }

        // Target directory setup
        $publicDir = is_dir(APPROOT . '/public') ? APPROOT . '/public' : APPROOT;
        $targetDir = $publicDir . '/uploads/fonts/';
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }

        $safeName = strtolower(preg_replace('/[^a-zA-Z0-9_\-]/', '', str_replace(' ', '_', $fontName)));
        $filename = $safeName . '_' . time() . '.woff2';

        if (!move_uploaded_file($file['tmp_name'], $targetDir . $filename)) {
            header('Location: ' . URLROOT . '/admin/branding?tab=text&error=save_failed');
            exit;
        }

        // Save to DB
        $custom = BrandingPresenter::loadCustomFonts($this->settings);
        $custom[$fontName] = '/uploads/fonts/' . $filename;
        $this->settings->set('brand_custom_fonts', $custom);

        (new CacheService())->clearAll();

        $this->auditModel->log(
            (int) $this->currentUser->id,
            'UPLOAD_CUSTOM_FONT',
            'settings',
            null,
            ['name' => $fontName, 'path' => $custom[$fontName]]
        );

        header('Location: ' . URLROOT . '/admin/branding?tab=text&success_font=1');
        exit;
    }

    public function deleteFont(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            header('Location: ' . URLROOT . '/admin/branding');
            exit;
        }

        $fontName = trim((string) ($_POST['font_name'] ?? ''));
        $custom = BrandingPresenter::loadCustomFonts($this->settings);

        if (!isset($custom[$fontName])) {
            header('Location: ' . URLROOT . '/admin/branding?tab=text&error=not_found');
            exit;
        }

        $path = $custom[$fontName];
        $publicDir = is_dir(APPROOT . '/public') ? APPROOT . '/public' : APPROOT;
        $fullPath = $publicDir . $path;

        if (is_file($fullPath)) {
            @unlink($fullPath);
        }

        unset($custom[$fontName]);
        $this->settings->set('brand_custom_fonts', $custom);

        (new CacheService())->clearAll();

        $this->auditModel->log(
            (int) $this->currentUser->id,
            'DELETE_CUSTOM_FONT',
            'settings',
            null,
            ['name' => $fontName, 'path' => $path]
        );

        header('Location: ' . URLROOT . '/admin/branding?tab=text&deleted_font=1');
        exit;
    }
}
