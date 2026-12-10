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
use App\Services\BrandImageUpload;
use App\Models\CustomIconModel;
use App\Models\SettingsModel;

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
    private SettingsModel $settings;

    public function __construct()
    {
        parent::__construct();
        // Color editing is a high-trust action — restrict like other branding
        // settings (footer, SEO, etc.).
        $this->requireRole('CLIENT_ADMIN');
        $this->settings = new SettingsModel();
    }

    public function index(): void
    {
        // Logos & favicon live under the existing `seo` settings key — the
        // public layout (header.view.php / Controller::frontendLayoutData)
        // already reads $seo->site_logo_*, so storage stays back-compatible.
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
        unset($_SESSION['branding_image_errors'], $_SESSION['branding_saved']);
        $imageRules = [];
        foreach (BrandImageUpload::FIELDS as $field) {
            $imageRules[$field] = BrandImageUpload::rules($field);
        }
        $this->twig('admin/branding/index', $this->adminLayoutData([
            'active_key'        => 'branding',
            'title'             => 'Identidad Visual',
            'palette'           => BrandingPresenter::load($this->settings),
            'typography'        => BrandingPresenter::loadTypography($this->settings),
            'custom_fonts'      => BrandingPresenter::loadCustomFonts($this->settings),
            'menu_styles'         => BrandingPresenter::loadMenuStyles($this->settings),
            'menu_style_defaults' => BrandingPresenter::MENU_STYLE_DEFAULTS,
            // Header behavior (opacity/gradient/transition/CTA) lives under the
            // menu_style settings key and is edited via the "Ajustes del Header"
            // modal now hosted in the Menú tab (posts to admin/menu/settings).
            'menu_style'          => $this->settings->get('menu_style'),
            'distribution'      => BrandingPresenter::sanitizeDistribution($this->settings->get('brand_distribution')),
            'defaults'          => BrandingPresenter::DEFAULTS,
            'allowed_fonts'     => BrandingPresenter::ALLOWED_FONTS,
            'groups'            => BrandingPresenter::groups(),
            'seo'               => $seo,
            'brand_icons_items' => $iconsModel->listActive(200, 0),
            'brand_icons_count' => $iconsModel->countActive(),
            'brand_icons_cap_hard' => CustomIconModel::CAP_HARD,
            'brand_icons_cap_warn' => CustomIconModel::CAP_WARN,
            'active_tab'        => $imageErrors ? 'logos' : $activeTab,
            'image_rules'       => $imageRules,
            'image_errors'      => $imageErrors,
            'branding_saved'    => $saved,
        ]));
    }

    public function update(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            header('Location: ' . URLROOT . '/admin/branding');
            exit;
        }

        $errors = $this->saveImages();
        if ($errors) {
            $_SESSION['branding_image_errors'] = $errors;
            header('Location: ' . URLROOT . '/admin/branding?tab=logos');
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
        $this->settings->set('brand_distribution', $dist);

        // ── 1.1 Typography ──────────────────────────────────────────────────
        $typo = BrandingPresenter::sanitizeTypography($_POST['typography'] ?? []);
        $previousTypo = BrandingPresenter::loadTypography($this->settings);
        $diffTypo = [];
        foreach ($typo as $k => $v) {
            if (($previousTypo[$k] ?? null) !== $v) {
                $diffTypo[$k] = ['from' => $previousTypo[$k] ?? null, 'to' => $v];
            }
        }
        $this->settings->set('brand_typography', $typo);

        // ── 1.2 Menu styles ─────────────────────────────────────────────────
        $menuStyles = BrandingPresenter::sanitizeMenuStyles($_POST['menu_styles'] ?? []);
        $previousMenuStyles = BrandingPresenter::loadMenuStyles($this->settings);
        $diffMenu = [];
        foreach ($menuStyles as $k => $v) {
            if (($previousMenuStyles[$k] ?? null) !== $v) {
                $diffMenu[$k] = ['from' => $previousMenuStyles[$k] ?? null, 'to' => $v];
            }
        }
        $this->settings->set('brand_menu_styles', $menuStyles);

        // Build a diff (old vs new) for the audit log — useful when tracking
        // who changed which token.
        $previous = BrandingPresenter::load($this->settings);
        $diff = [];
        foreach ($clean as $token => $value) {
            if (($previous[$token] ?? null) !== $value) {
                $diff[$token] = ['from' => $previous[$token] ?? null, 'to' => $value];
            }
        }
        $this->settings->set('brand_colors', $clean);

        // ── 3. Cache + audit ─────────────────────────────────────────────
        (new CacheService())->clearAll();

        if (!empty($diff)) {
            $this->auditModel->log(
                (int) $this->currentUser->id,
                'UPDATE_BRANDING',
                'settings',
                null,
                $diff
            );
        }

        if (!empty($diffTypo)) {
            $this->auditModel->log(
                (int) $this->currentUser->id,
                'UPDATE_BRANDING_TYPOGRAPHY',
                'settings',
                null,
                $diffTypo
            );
        }

        if (!empty($diffMenu)) {
            $this->auditModel->log(
                (int) $this->currentUser->id,
                'UPDATE_BRANDING_MENU_STYLES',
                'settings',
                null,
                $diffMenu
            );
        }

        $_SESSION['branding_saved'] = true;
        header('Location: ' . URLROOT . '/admin/branding?success=1');
        exit;
    }

    private function saveImages(): array
    {
        $root = defined('PUBLICROOT') ? PUBLICROOT : APPROOT;
        $directory = $root . '/uploads/settings/';
        $pending = [];
        $errors = [];
        foreach (BrandImageUpload::FIELDS as $field) {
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

        $seo = (array) $this->settings->get('seo');
        $previous = $seo;
        $created = [];
        try {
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
                $path = $prefix . $field . '_' . bin2hex(random_bytes(12)) . '.' . $ext;
                $created[] = $root . $path;
                if (@file_put_contents($root . $path, $bytes) !== strlen($bytes)) {
                    throw new \RuntimeException();
                }
                $seo[$field] = $path;
            }
            if (!$this->settings->set('seo', $seo)) {
                throw new \RuntimeException();
            }
        } catch (\Throwable $e) {
            foreach ($created as $file) {
                @unlink($file);
            }
            return [$field => 'No se pudo guardar. Comprueba el almacenamiento y vuelve a seleccionar el archivo.'];
        }
        foreach (array_keys($pending) as $field) {
            $old = $previous[$field] ?? '';
            if (preg_match('~^/uploads/settings/(?:brand-svg/)?' . $field . '_[a-z0-9]+\.[a-z0-9]+$~iD', $old) && !in_array($old, $seo, true)) {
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

        $this->settings->set('brand_colors', BrandingPresenter::DEFAULTS);
        $this->settings->set('brand_menu_styles', BrandingPresenter::MENU_STYLE_DEFAULTS);
        (new CacheService())->clearAll();
        $this->auditModel->log(
            (int) $this->currentUser->id,
            'RESET_BRANDING',
            'settings',
            null,
            ['action' => 'reset_to_defaults']
        );

        header('Location: ' . URLROOT . '/admin/branding?reset=1');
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
