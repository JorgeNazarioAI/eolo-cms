<?php
namespace App\Apps\EoloConsent\Controllers;

use App\Controllers\Admin\BaseAdminController;
use App\Models\AppModel;
use App\Apps\EoloConsent\ConsentApp;
use App\Apps\EoloConsent\ConsentSettings;

/**
 * Admin UI for the Cookie Consent App. Extends BaseAdminController for auth,
 * CSRF and the admin chrome. SUPER_ADMIN only (matches the Apps sidebar).
 */
class ConsentAdminController extends BaseAdminController
{
    public function index(): void
    {
        $this->requireRole('SUPER_ADMIN');

        $cfg = ConsentSettings::sanitize((new AppModel())->getSettings(ConsentApp::SLUG));

        $this->twig('@app_eolo_consent/settings', $this->adminLayoutData([
            'active_key'  => 'app.eolo-consent',
            'title'       => 'Cookies / RGPD',
            'cfg'         => $cfg,
            'preview_url' => rtrim(URLROOT, '/') . '/',
            'flash'       => $_SESSION['eolo_consent_flash'] ?? null,
        ]));
        unset($_SESSION['eolo_consent_flash']);
    }

    public function save(): void
    {
        $this->requireRole('SUPER_ADMIN');
        $this->requirePost();

        $raw = [
            'enabled'            => isset($_POST['enabled']),

            'title'              => $_POST['title'] ?? '',
            'message'            => $_POST['message'] ?? '',
            'accept_label'       => $_POST['accept_label'] ?? '',
            'reject_label'       => $_POST['reject_label'] ?? '',
            'settings_label'     => $_POST['settings_label'] ?? '',
            'save_label'         => $_POST['save_label'] ?? '',
            'policy_label'       => $_POST['policy_label'] ?? '',
            'policy_url'         => $_POST['policy_url'] ?? '',

            'cat_necessary_desc' => $_POST['cat_necessary_desc'] ?? '',
            'cat_analytics_desc' => $_POST['cat_analytics_desc'] ?? '',
            'cat_marketing_desc' => $_POST['cat_marketing_desc'] ?? '',

            'position'           => $_POST['position'] ?? 'right',
            'accent_color'       => $_POST['accent_color'] ?? '#4f46e5',
            'btn_text_color'     => $_POST['btn_text_color'] ?? '#ffffff',
            'bg_color'           => $_POST['bg_color'] ?? '#11131f',
            'bg_opacity'         => $_POST['bg_opacity'] ?? 86,
            'border_color'       => $_POST['border_color'] ?? '#ffffff',
            'border_opacity'     => $_POST['border_opacity'] ?? 14,
            'title_color'        => $_POST['title_color'] ?? '#eef0f7',
            'text_color'         => $_POST['text_color'] ?? '#bcc1d4',

            'analytics_scripts'  => $_POST['analytics_scripts'] ?? '',
            'marketing_scripts'  => $_POST['marketing_scripts'] ?? '',
        ];

        $clean = ConsentSettings::sanitize($raw);
        (new AppModel())->setSettings(ConsentApp::SLUG, $clean);

        // The banner is injected into pages cached on disk, so a config change
        // must wipe the page cache to take effect immediately.
        (new \App\Core\CacheService())->clearAll();

        $_SESSION['eolo_consent_flash'] = ['msg' => 'Configuración guardada.', 'type' => 'ok'];
        header('Location: ' . URLROOT . '/admin/apps/eolo-consent');
        exit;
    }
}
