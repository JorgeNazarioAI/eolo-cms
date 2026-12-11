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

use App\Models\SettingsModel;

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

        $this->twig('admin/settings/footer', $this->adminLayoutData([
            'active_key' => 'settings.footer',
            'title'      => 'Configuración de Footer',
            'footer'     => $footer,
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
                            'text' => htmlspecialchars(trim($text)),
                            'url' => htmlspecialchars(trim($_POST['col1_url'][$i] ?? '#'))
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
                            'text' => htmlspecialchars(trim($text)),
                            'url' => htmlspecialchars(trim($_POST['col2_url'][$i] ?? '#'))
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
                'company_text' => htmlspecialchars(trim($_POST['company_text'] ?? '')),
                'contact' => [
                    'email' => filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL),
                    'phone' => htmlspecialchars(trim($_POST['phone'] ?? '')),
                    'address' => htmlspecialchars(trim($_POST['address'] ?? '')),
                ],
                'social' => $socialData,
                'sections' => [
                    'column1' => [
                        'title' => htmlspecialchars(trim($_POST['col1_title'] ?? 'Empresa')),
                        'links' => $col1_links
                    ],
                    'column2' => [
                        'title' => htmlspecialchars(trim($_POST['col2_title'] ?? 'Soporte')),
                        'links' => $col2_links
                    ]
                ]
            ];

            if ($this->settingsModel->set('footer', $footerData)) {
                $this->auditModel->log($this->currentUser->id, 'UPDATE_SETTINGS', 'settings', null, ['key' => 'footer']);
                (new \App\Core\CacheService())->clearAll();
                // Success
                header('Location: ' . URLROOT . '/admin/settings/footer?success=1');
            }
            else {
                // Failure - still redirect but maybe with an error
                header('Location: ' . URLROOT . '/admin/settings/footer?error=1');
            }
            exit;
        }

        // If not POST, redirect to form
        header('Location: ' . URLROOT . '/admin/settings/footer');
        exit;
    }

    // El botón de WhatsApp se migró a la App eolo-whatsapp (apps/eolo-whatsapp).
    // Sus antiguos métodos whatsapp()/updateWhatsapp() y rutas se eliminaron.

    /**
     * Show maintenance settings form
     */
    public function maintenance()
    {
        $maintenance = $this->settingsModel->get('maintenance') ?: (object) [
            'enabled'     => false,
            'message'     => 'Nuestro sitio web se encuentra actualmente en mantenimiento. Pronto estaremos de vuelta.',
            'bypass_user' => '',
            'bypass_pass' => '',
            'bg_color'    => '#1c2234',
            'title_color' => '#d4752f',
            'text_color'  => '#ffffff',
        ];

        $this->twig('admin/settings/maintenance', $this->adminLayoutData([
            'active_key'  => 'settings.maintenance',
            'title'       => 'Mantenimiento del Sitio',
            'maintenance' => $maintenance,
        ]));
    }

    /**
     * Update maintenance settings
     */
    public function updateMaintenance()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            // Colors are injected into a <style> block on the public
            // maintenance page. A strict hex whitelist is REQUIRED here —
            // htmlspecialchars does NOT neutralize a CSS-context breakout
            // (e.g. "#fff;}body{background:url(//evil)}"), and Twig does not
            // escape for CSS inside <style>. Same defensive pattern the
            // analytics IDs use in Controller::frontendLayoutData().
            $sanitizeHex = static function ($value, string $default): string {
                $value = (string) $value;
                return preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtolower($value) : $default;
            };

            $maintenanceData = [
                'enabled' => isset($_POST['enabled']),
                'message' => htmlspecialchars(trim($_POST['message'] ?? '')),
                'bypass_user' => htmlspecialchars(trim($_POST['bypass_user'] ?? '')),
                'bypass_pass' => htmlspecialchars(trim($_POST['bypass_pass'] ?? '')),
                'bg_color'    => $sanitizeHex($_POST['bg_color']    ?? '', '#1c2234'),
                'title_color' => $sanitizeHex($_POST['title_color'] ?? '', '#d4752f'),
                'text_color'  => $sanitizeHex($_POST['text_color']  ?? '', '#ffffff'),
            ];

            if ($this->settingsModel->set('maintenance', $maintenanceData)) {
                $this->auditModel->log($this->currentUser->id, 'UPDATE_SETTINGS', 'settings', null, ['key' => 'maintenance', 'enabled' => $maintenanceData['enabled']]);
                (new \App\Core\CacheService())->clearAll();
                header('Location: ' . URLROOT . '/admin/settings/maintenance?success=1');
            } else {
                header('Location: ' . URLROOT . '/admin/settings/maintenance?error=1');
            }
            exit;
        }

        header('Location: ' . URLROOT . '/admin/settings/maintenance');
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
            'title'      => 'Configuración Global SEO',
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
            'title'          => 'SEO Local',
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
            // Start from the persisted seo array so fields this form does NOT
            // own (site_logo_light / site_logo_dark / favicon — now managed
            // under Identidad Visual) are preserved verbatim. Without this,
            // every SEO save would wipe the logos.
            $existing = $this->settingsModel->get('seo');
            $seoData  = is_object($existing) ? (array) $existing : (is_array($existing) ? $existing : []);

            // Fields this form actually edits.
            $seoData['ga4_id']   = htmlspecialchars(trim($_POST['ga4_id']   ?? ''));
            $seoData['pixel_id'] = htmlspecialchars(trim($_POST['pixel_id'] ?? ''));
            $seoData['og_image'] = htmlspecialchars(trim($_POST['og_image'] ?? ''));
            $seoData['site_title'] = mb_substr(trim((string) ($_POST['site_title'] ?? SITENAME)), 0, 160);
            $seoData['meta_description'] = mb_substr(trim((string) ($_POST['meta_description'] ?? '')), 0, 320);

            // robots.txt is no longer edited here — it moved to the Eolo Sitemap
            // Manager App. Its value lives under seo.robots_txt and is preserved
            // verbatim because $seoData starts from the persisted seo array.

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

            if ($this->settingsModel->set('seo', $seoData)) {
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
        $this->twig('admin/settings/smtp', $this->adminLayoutData([
            'active_key' => 'settings.smtp',
            'title'      => 'Configuración Correo (SMTP)',
            'smtp'       => $this->settingsModel->get('smtp'),
        ]));
    }

    public function updateSmtp()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . URLROOT . '/admin/settings/smtp');
            exit;
        }

        $smtpData = [
            'host' => trim($_POST['host']),
            'port' => trim($_POST['port']),
            'user' => trim($_POST['user']),
            'pass' => $_POST['pass'],
            'encryption' => $_POST['encryption'],
            'from_email' => trim($_POST['from_email']),
            'from_name' => trim($_POST['from_name'])
        ];

        if ($this->settingsModel->set('smtp', $smtpData)) {
            $this->auditModel->log($this->currentUser->id, 'UPDATE_SETTINGS', 'settings', null, ['key' => 'smtp']);
            if (class_exists('\App\Core\CacheService')) {
                (new \App\Core\CacheService())->clearAll();
            }
            header('Location: ' . URLROOT . '/admin/settings/smtp?success=1');
        } else {
            header('Location: ' . URLROOT . '/admin/settings/smtp?error=1');
        }
        exit;
    }
}
