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
use App\Core\Database;
use App\Core\MailService;
use App\Core\Security;
use App\Models\SettingsModel;
use App\Services\BrandImageUpload;
use App\Services\FooterLogo;
use App\Services\MaintenanceAccess;

class SettingsController extends BaseAdminController
{
    private $settingsModel;

    public function __construct()
    {
        parent::__construct();
        $this->requireRole('CLIENT_ADMIN');
        $this->settingsModel = new SettingsModel();
    }

    /**
     * Show footer settings form
     */
    public function footer()
    {
        $footer = $this->settingsModel->get('footer');

        // Provide defaults if not set
        if (!$footer) {
            $footer = (object)[
                'company_text' => 'Líderes en la comercialización de energía y combustible automotriz de alta calidad.',
                'contact' => (object)[
                    'email' => 'info@eoloweb.com',
                    'phone' => '+58 (212) 000-0000',
                    'address' => 'Caracas, Venezuela'
                ],
                'social' => (object)[
                    'facebook' => '',
                    'youtube' => '',
                    'tiktok' => '',
                    'linkedin' => '',
                    'x' => '',
                    'instagram' => ''
                ],
                'sections' => (object)[
                    'column1' => (object)[
                        'title' => 'Empresa',
                        'links' => [
                            (object)['text' => 'Presentación', 'url' => '/presentacion'],
                            (object)['text' => 'Nosotros', 'url' => '/nosotros'],
                            (object)['text' => 'Comercialización', 'url' => '/comercializacion']
                        ]
                    ],
                    'column2' => (object)[
                        'title' => 'Soporte',
                        'links' => [
                            (object)['text' => 'Atención a Clientes', 'url' => '/atencion-a-clientes'],
                            (object)['text' => 'Código de Ética', 'url' => '/etica'],
                            (object)['text' => 'Políticas', 'url' => '/politicas']
                        ]
                    ]
                ]
            ];
        }

        // Ensure contact object exists for older saved settings
        if (!isset($footer->contact)) {
            $footer->contact = (object)[
                'email' => 'info@eoloweb.com',
                'phone' => '+58 (212) 000-0000',
                'address' => 'Caracas, Venezuela'
            ];
        }

        // Ensure social object exists
        if (!isset($footer->social)) {
            $footer->social = (object)[
                'facebook' => '',
                'youtube' => '',
                'tiktok' => '',
                'linkedin' => '',
                'x' => '',
                'instagram' => ''
            ];
        }

        // Ensure sections exist
        if (!isset($footer->sections)) {
            $footer->sections = (object)[];
        }
        if (!isset($footer->sections->column1)) {
            $footer->sections->column1 = (object)[
                'title' => 'Empresa',
                'links' => []
            ];
        }
        if (!isset($footer->sections->column2)) {
            $footer->sections->column2 = (object)[
                'title' => 'Soporte',
                'links' => []
            ];
        }

        // Convert links to objects if they are arrays (defensive)
        if (isset($footer->sections->column1->links)) {
            foreach ($footer->sections->column1->links as &$l) {
                $l = (object)$l;
            }
        }
        if (isset($footer->sections->column2->links)) {
            foreach ($footer->sections->column2->links as &$l) {
                $l = (object)$l;
            }
        }

        $logoErrors = $_SESSION['footer_logo_errors'] ?? [];
        unset($_SESSION['footer_logo_errors']);
        $seo = $this->settingsModel->get('seo');
        $mainLogo = $seo->site_logo_dark ?? '';
        $palette = BrandingPresenter::load($this->settingsModel);
        $logo = FooterLogo::settings((array) ($footer->logo ?? []));
        $root = defined('PUBLICROOT') ? PUBLICROOT : APPROOT;
        if ($logo['path'] !== '' && !is_file($root . $logo['path'])) {
            $logo = FooterLogo::settings(array_replace($logo, ['path' => '']));
        }
        $this->twig('admin/settings/footer', $this->adminLayoutData([
            'active_key' => 'settings.footer',
            'title'      => 'Configuración de Footer',
            'footer'     => $footer,
            'footer_logo' => $logo,
            'footer_main_logo' => $mainLogo ?: '/imag/logo-eolo-web-dark.svg',
            'footer_logo_bg' => $palette['footer_bg'],
            'footer_logo_text' => $palette['footer_text'],
            'footer_logo_rules' => BrandImageUpload::rules('footer_logo'),
            'footer_logo_errors' => $logoErrors,
            'footer_logo_widths' => [
                'desktop' => FooterLogo::DESKTOP_WIDTH,
                'mobile' => FooterLogo::MOBILE_WIDTH,
                'min' => FooterLogo::MIN_WIDTH,
                'max' => FooterLogo::MAX_WIDTH,
            ],
        ]));
    }

    /**
     * Update footer settings
     */
    public function updateFooter()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            // Process links for Column 1
            $col1_links = [];
            if (isset($_POST['col1_text']) && is_array($_POST['col1_text'])) {
                foreach ($_POST['col1_text'] as $i => $text) {
                    if (!empty(trim($text))) {
                        $col1_links[] = [
                            'text' => htmlspecialchars(trim($text), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false),
                            'url' => htmlspecialchars(trim($_POST['col1_url'][$i] ?? '#'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false)
                        ];
                    }
                }
            }

            // Process links for Column 2
            $col2_links = [];
            if (isset($_POST['col2_text']) && is_array($_POST['col2_text'])) {
                foreach ($_POST['col2_text'] as $i => $text) {
                    if (!empty(trim($text))) {
                        $col2_links[] = [
                            'text' => htmlspecialchars(trim($text), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false),
                            'url' => htmlspecialchars(trim($_POST['col2_url'][$i] ?? '#'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false)
                        ];
                    }
                }
            }

            // Social profiles — stored respecting the order the user arranged
            // via drag-and-drop. Preferred source is the hidden "social_order"
            // field (CSV maintained by SortableJS); fall back to the order the
            // fields appear in $_POST (the browser submits them in DOM order).
            $socialKeys = ['facebook', 'youtube', 'tiktok', 'linkedin', 'x', 'instagram'];
            $order = array_values(array_filter(
                array_map('trim', explode(',', (string) ($_POST['social_order'] ?? ''))),
                static fn($k) => in_array($k, $socialKeys, true)
            ));
            if (!$order) {
                foreach ($_POST as $k => $_v) {
                    if (in_array($k, $socialKeys, true)) $order[] = $k;
                }
            }
            $socialData = [];
            foreach ($order as $k) {
                $socialData[$k] = filter_var(trim($_POST[$k] ?? ''), FILTER_SANITIZE_URL);
            }
            // Ensure missing keys land at the end as empty values.
            foreach ($socialKeys as $k) {
                if (!array_key_exists($k, $socialData)) $socialData[$k] = '';
            }

            $footerData = [
                'company_text' => htmlspecialchars(trim($_POST['company_text'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false),
                'contact' => [
                    'email' => filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL),
                    'phone' => htmlspecialchars(trim($_POST['phone'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false),
                    'address' => htmlspecialchars(trim($_POST['address'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false),
                ],
                'social' => $socialData,
                'sections' => [
                    'column1' => [
                        'title' => htmlspecialchars(trim($_POST['col1_title'] ?? 'Empresa'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false),
                        'links' => $col1_links
                    ],
                    'column2' => [
                        'title' => htmlspecialchars(trim($_POST['col2_title'] ?? 'Soporte'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false),
                        'links' => $col2_links
                    ]
                ]
            ];

            $errors = $this->saveFooterSettings($footerData);
            if ($errors === []) {
                $this->auditModel->log($this->currentUser->id, 'UPDATE_SETTINGS', 'settings', null, ['key' => 'footer']);
                (new \App\Core\CacheService())->clearAll();
                header('Location: ' . URLROOT . '/admin/settings/footer?success=1', true, 303);
            } else {
                $_SESSION['footer_logo_errors'] = $errors;
                header('Location: ' . URLROOT . '/admin/settings/footer#footer-logo-settings', true, 303);
            }
            exit;
        }

        // If not POST, redirect to form
        header('Location: ' . URLROOT . '/admin/settings/footer');
        exit;
    }

    private function saveFooterSettings(array $footerData): array
    {
        $input = $_POST['footer_logo'] ?? null;
        $upload = $_FILES['file_footer_logo'] ?? null;
        $hasUpload = $upload !== null && ($upload['error'] ?? null) !== UPLOAD_ERR_NO_FILE;
        $errors = [];
        $widths = [];
        $bytes = null;
        if ($hasUpload) {
            try {
                $bytes = FooterLogo::read($upload);
            } catch (\DomainException $error) {
                $errors['file'] = $error->getMessage();
            }
        }

        $mode = $input['mode'] ?? null;
        $remove = ($input['remove'] ?? '') === '1';
        if ($input !== null) {
            if (!in_array($mode, FooterLogo::MODES, true)) {
                $errors['mode'] = 'Elige qué logo se mostrará en el pie.';
            }
            foreach (['desktop_width', 'mobile_width'] as $field) {
                $widths[$field] = FooterLogo::width($input[$field] ?? null);
                if ($widths[$field] === null) {
                    $errors[$field] = 'Introduce un ancho entero entre ' . FooterLogo::MIN_WIDTH . ' y ' . FooterLogo::MAX_WIDTH . ' px.';
                }
            }
        }
        if ($errors) {
            return $errors;
        }

        $root = defined('PUBLICROOT') ? PUBLICROOT : APPROOT;
        $pdo = Database::getInstance()->getPdo();
        $createdPath = '';
        try {
            $pdo->beginTransaction();
            $current = (array) $this->settingsModel->getForUpdate('footer');
            $logo = FooterLogo::settings((array) ($current['logo'] ?? []));
            $previousPath = $logo['path'];
            if ($input !== null) {
                $logo = array_replace($logo, $widths, ['mode' => $mode]);
            }
            if ($bytes !== null) {
                $createdPath = FooterLogo::store($upload, $bytes, $root);
                $logo['path'] = $createdPath;
                $name = basename(str_replace('\\', '/', mb_scrub($upload['name'], 'UTF-8')));
                $logo['name'] = mb_strcut(preg_replace('/[[:cntrl:]]/u', '', $name), 0, 240, 'UTF-8');
            } elseif ($remove) {
                $logo['path'] = $logo['name'] = '';
            }

            if ($input !== null && $logo['mode'] === 'custom'
                && ($logo['path'] === '' || !is_file($root . $logo['path']))) {
                $pdo->rollBack();
                return ['file' => 'Sube un logo o elige usar el logo principal o mostrar el pie sin logo.'];
            }
            $footerData = array_replace($current, $footerData, ['logo' => $logo]);
            if (!$this->settingsModel->set('footer', $footerData)) {
                throw new \RuntimeException('Could not save footer settings.');
            }
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($createdPath !== '') {
                @unlink($root . $createdPath);
            }
            app_log('[footer] ' . $error->getMessage());
            return ['general' => 'No se pudo guardar la configuración del pie. Inténtalo de nuevo.'];
        }
        if ($previousPath !== '' && $previousPath !== $logo['path']) {
            @unlink($root . $previousPath);
        }
        return [];
    }

    // El botón de WhatsApp se migró a la App eolo-whatsapp (apps/eolo-whatsapp).
    // Sus antiguos métodos whatsapp()/updateWhatsapp() y rutas se eliminaron.

    /**
     * Show maintenance settings form
     */
    public function maintenance()
    {
        $maintenance = $this->settingsModel->get('maintenance');
        $this->twig('admin/settings/maintenance', $this->adminLayoutData([
            'active_key'        => 'settings.maintenance',
            'title'             => 'Mantenimiento del Sitio',
            'maintenance'       => MaintenanceAccess::view($maintenance),
            'bypass_configured' => MaintenanceAccess::stamp($maintenance) !== null,
        ]));
    }

    public function updateMaintenance()
    {
        $this->requirePost();
        $action = $_POST['bypass_action'] ?? 'keep';
        $user = is_string($_POST['bypass_user'] ?? null) ? trim($_POST['bypass_user']) : '';
        $password = $_POST['bypass_pass'] ?? '';
        $accountPassword = $_POST['account_password'] ?? '';
        $target = URLROOT . '/admin/settings/maintenance';

        if (!in_array($action, ['keep', 'replace', 'retire'], true)
            || ($action === 'replace' && ($user === '' || mb_strlen($user) > 100
                || !is_string($password) || strlen($password) > 72 || mb_strlen($password) < 12
                || str_contains($password, "\0")))) {
            header('Location: ' . $target . '?error=credentials', true, 303);
            exit;
        }

        if ($action !== 'keep') {
            $bucket = 'maintenance_settings_' . $this->currentUser->id;
            if (!Security::checkRateLimit($bucket, 5, 300, false)
                || !is_string($accountPassword) || strlen($accountPassword) > 4096
                || !Security::verifyPassword($accountPassword, $this->currentUser->password_hash)) {
                header('Location: ' . $target . '?error=reauth', true, 303);
                exit;
            }
            Security::clearRateLimit($bucket);
        }

        $pdo = Database::getInstance()->getPdo();
        try {
            $pdo->beginTransaction();
            $raw = $pdo->query("SELECT value FROM settings WHERE `key` = 'maintenance' FOR UPDATE")->fetchColumn();
            $stored = $raw === false ? [] : json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
            if (!is_array($stored)) {
                throw new \RuntimeException('Invalid maintenance settings');
            }
            $view = MaintenanceAccess::view((object) $_POST);
            $view['enabled'] = isset($_POST['enabled']);
            $message = is_string($_POST['message'] ?? null) ? trim($_POST['message']) : '';
            $view['message'] = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE);
            $settings = array_replace($stored, $view);
            if ($action !== 'keep') {
                unset($settings['bypass_user'], $settings['bypass_pass'], $settings['bypass_hash']);
            }
            if ($action === 'replace') {
                $settings['bypass_user'] = $user;
                $settings['bypass_hash'] = Security::hashPassword($password);
            }
            if (!$this->settingsModel->set('maintenance', $settings)) {
                throw new \RuntimeException('Maintenance settings could not be saved');
            }
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            header('Location: ' . $target . '?error=1', true, 303);
            exit;
        }

        $this->auditModel->log($this->currentUser->id, 'UPDATE_SETTINGS', 'settings', null, [
            'key' => 'maintenance', 'enabled' => $settings['enabled'], 'access' => $action,
        ]);
        (new \App\Core\CacheService())->clearAll();
        header('Location: ' . $target . '?success=1', true, 303);
        exit;
    }

    /**
     * Show SEO settings form
     */
    public function seo()
    {
        if ((new \App\Models\AppModel())->isActive('eolo-seo')) {
            header('Location: ' . URLROOT . '/admin/apps/eolo-seo?tab=global');
            exit;
        }

        $seo = $this->settingsModel->get('seo') ?: (object) [
            'site_title'      => SITENAME,
            'meta_description'=> '',
            'ga4_id'          => '',
            'pixel_id'        => '',
            'og_image'        => '',
            'favicon'         => '',
            'site_logo_light' => '',
            'site_logo_dark'  => '',
        ];

        $this->twig('admin/settings/seo', $this->adminLayoutData([
            'active_key' => 'settings.seo',
            'title'      => \App\Core\LanguageService::translate('seo_global_title'),
            'seo'        => $seo,
        ]));
    }

    /**
     * Show the Local SEO (LocalBusiness) form.
     */
    public function seoLocal()
    {
        if ((new \App\Models\AppModel())->isActive('eolo-seo')) {
            header('Location: ' . URLROOT . '/admin/apps/eolo-seo?tab=local');
            exit;
        }

        $local = \App\Core\SeoLocal::sanitize($this->settingsModel->get('seo_local'));

        $this->twig('admin/settings/seo_local', $this->adminLayoutData([
            'active_key'     => 'seo.local',
            'title'          => \App\Core\LanguageService::translate('seo_local_title'),
            'local'          => $local,
            'business_types' => \App\Core\SeoLocal::BUSINESS_TYPES,
        ]));
    }

    /**
     * Persist the Local SEO form. sanitize() is the single chokepoint, so the
     * stored shape always matches what the schema layer expects.
     */
    public function updateSeoLocal()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $clean = \App\Core\SeoLocal::sanitize($_POST['local'] ?? []);
            $this->settingsModel->set('seo_local', $clean);
            (new \App\Core\CacheService())->clearAll(); // schema is cached in page HTML
            $this->auditModel->log($this->currentUser->id, 'UPDATE_SETTINGS', 'settings', null, ['key' => 'seo_local']);

            $redirect = (new \App\Models\AppModel())->isActive('eolo-seo')
                ? '/admin/apps/eolo-seo?tab=local&success=1'
                : '/admin/seo/local?success=1';
            header('Location: ' . URLROOT . $redirect);
            exit;
        }
        $redirect = (new \App\Models\AppModel())->isActive('eolo-seo')
            ? '/admin/apps/eolo-seo?tab=local'
            : '/admin/seo/local';
        header('Location: ' . URLROOT . $redirect);
        exit;
    }

    /**
     * Update SEO settings
     */
    public function updateSeo()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            // Only patch the fields edited here. Branding may save logos concurrently.
            $seoData = [];
            $seoData['ga4_id']   = htmlspecialchars(trim($_POST['ga4_id']   ?? ''));
            $seoData['pixel_id'] = htmlspecialchars(trim($_POST['pixel_id'] ?? ''));
            $seoData['og_image'] = htmlspecialchars(trim($_POST['og_image'] ?? ''));
            $seoData['site_title'] = mb_substr(trim((string) ($_POST['site_title'] ?? SITENAME)), 0, 160);
            $seoData['meta_description'] = mb_substr(trim((string) ($_POST['meta_description'] ?? '')), 0, 320);

            // robots.txt is no longer edited here — it moved to the Eolo Sitemap
            // Manager App. Its value lives under seo.robots_txt and is preserved
            // by merging only the submitted SEO settings.

            // 1. Directory setup (only og_image is uploaded from this form now)
            $public_dir = is_dir(APPROOT . "/public") ? APPROOT . "/public" : APPROOT;
            $target_dir = $public_dir . "/uploads/settings/";
            if (!is_dir($target_dir)) {
                mkdir($target_dir, 0755, true);
            }

            // Helper to process each image field
            $processImage = function($fieldName, $currentValue) use ($target_dir, $public_dir) {
                $deleteRequested = isset($_POST['delete_' . $fieldName]) && $_POST['delete_' . $fieldName] == '1';
                $fileUploaded = isset($_FILES['file_' . $fieldName]) && $_FILES['file_' . $fieldName]['error'] === UPLOAD_ERR_OK;

                if ($fileUploaded) {
                    $file = $_FILES['file_' . $fieldName];
                    // Basic security check on extension
                    $ext = strtolower(pathinfo($file["name"], PATHINFO_EXTENSION));
                    $allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp', 'ico'];

                    if (in_array($ext, $allowedExts)) {
                        $filename = $fieldName . '_' . time() . "." . $ext;
                        if (move_uploaded_file($file["tmp_name"], $target_dir . $filename)) {
                            // Delete old physical file if exists
                            if (!empty($currentValue)) {
                                $oldPath = $public_dir . $currentValue;
                                if (file_exists($oldPath) && is_file($oldPath)) @unlink($oldPath);
                            }
                            return "/uploads/settings/" . $filename;
                        }
                    }
                } elseif ($deleteRequested) {
                    // Remove existing image
                    if (!empty($currentValue)) {
                        $oldPath = $public_dir . $currentValue;
                        if (file_exists($oldPath) && is_file($oldPath)) @unlink($oldPath);
                    }
                    return ''; // Field becomes empty
                }

                return $currentValue; // No change
            };

            // Only og_image is owned by this form — the logo & favicon image
            // processing moved to BrandingController::update().
            $seoData['og_image'] = $processImage('og_image', $seoData['og_image']);

            if ($this->settingsModel->patch('seo', $seoData)) {
                $this->auditModel->log($this->currentUser->id, 'UPDATE_SETTINGS', 'settings', null, ['key' => 'seo']);
                
                $okRedirect = (new \App\Models\AppModel())->isActive('eolo-seo')
                    ? '/admin/apps/eolo-seo?tab=global&success=1'
                    : '/admin/settings/seo?success=1';
                header('Location: ' . URLROOT . $okRedirect);
            } else {
                $errRedirect = (new \App\Models\AppModel())->isActive('eolo-seo')
                    ? '/admin/apps/eolo-seo?tab=global&error=1'
                    : '/admin/settings/seo?error=1';
                header('Location: ' . URLROOT . $errRedirect);
            }
            exit;
        }

        $fallback = (new \App\Models\AppModel())->isActive('eolo-seo')
            ? '/admin/apps/eolo-seo?tab=global'
            : '/admin/settings/seo';
        header('Location: ' . URLROOT . $fallback);
        exit;
    }

    /* SMTP Settings */
    public function smtp()
    {
        $smtp = (array) $this->settingsModel->get('smtp');
        $smtp['encryption'] = MailService::encryptionMode($smtp);
        unset($smtp['pass']);
        $this->twig('admin/settings/smtp', $this->adminLayoutData([
            'active_key' => 'settings.smtp',
            'title'      => 'Configuración Correo (SMTP)',
            'smtp'       => $smtp,
        ]));
    }

    public function updateSmtp()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . URLROOT . '/admin/settings/smtp');
            exit;
        }

        $fields = ['host', 'port', 'user', 'pass', 'encryption', 'from_email', 'from_name'];
        foreach ($fields as $field) {
            if (isset($_POST[$field]) && !is_string($_POST[$field])) {
                header('Location: ' . URLROOT . '/admin/settings/smtp?error=1');
                exit;
            }
        }

        $pdo = Database::getInstance()->getPdo();
        try {
            $pdo->beginTransaction();
            $raw = $pdo->query("SELECT value FROM settings WHERE `key` = 'smtp' FOR UPDATE")->fetchColumn();
            $smtpData = $raw === false ? [] : json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
            if (!is_array($smtpData)) {
                throw new \RuntimeException('Invalid SMTP settings');
            }
            $smtpData['encryption'] = MailService::encryptionMode(['encryption' => $_POST['encryption'] ?? MailService::encryptionMode($smtpData)]);
            unset($smtpData['secure']);
            foreach (['host', 'port', 'user', 'from_email', 'from_name'] as $field) {
                $smtpData[$field] = trim($_POST[$field] ?? ($smtpData[$field] ?? ''));
            }
            if (($_POST['pass'] ?? '') !== '') {
                $smtpData['pass'] = $_POST['pass'];
            }
            if (!$this->settingsModel->set('smtp', $smtpData)) {
                throw new \RuntimeException('SMTP settings could not be saved');
            }
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            header('Location: ' . URLROOT . '/admin/settings/smtp?error=1');
            exit;
        }
        $this->auditModel->log($this->currentUser->id, 'UPDATE_SETTINGS', 'settings', null, ['key' => 'smtp']);
        (new \App\Core\CacheService())->clearAll();
        header('Location: ' . URLROOT . '/admin/settings/smtp?success=1');
        exit;
    }
}
