<?php
namespace App\Apps\EoloConsent\Controllers;

use App\Controllers\Admin\BaseAdminController;
use App\Models\AppModel;
use App\Models\SettingsModel;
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
            'title'       => \App\Core\LanguageService::translate('consent_title'),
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

        $appModel = new AppModel();
        $existing = (array) ($appModel->getSettings(ConsentApp::SLUG) ?? (object) []);
        $raw = array_merge($existing, [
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
        ]);

        $clean = ConsentSettings::sanitize($raw);
        if (!$appModel->compareAndSetSettingsVersion(ConsentApp::SLUG, 'measurement_version', (int) ($existing['measurement_version'] ?? 0), $clean)) {
            $_SESSION['eolo_consent_flash'] = ['msg' => $this->tr('consent_save_conflict'), 'type' => 'error'];
            header('Location: ' . URLROOT . '/admin/apps/eolo-consent'); exit;
        }

        // The banner is injected into pages cached on disk, so a config change
        // must wipe the page cache to take effect immediately.
        (new \App\Core\CacheService())->clearAll();
        $this->purgeMeasurementCaches();

        $_SESSION['eolo_consent_flash'] = ['msg' => $this->tr('consent_saved'), 'type' => 'ok'];
        header('Location: ' . URLROOT . '/admin/apps/eolo-consent');
        exit;
    }

    public function measurement(): void
    {
        $this->requireRole('SUPER_ADMIN');
        $apps = new AppModel();
        $stored = $apps->getSettings(ConsentApp::SLUG) ?? (object) [];
        $cfg = ConsentSettings::sanitize($stored);
        $seo = (new SettingsModel())->get('seo');
        $legacy = [
            'ga4_id' => (string) ($seo->ga4_id ?? ''),
            'pixel_id' => (string) ($seo->pixel_id ?? ''),
        ];
        $snippets = $cfg['analytics_scripts'] . "\n" . $cfg['marketing_scripts'];
        $warnings = [];
        foreach (['ga4_id' => '/G-[A-Z0-9]{4,20}/i', 'pixel_id' => '/(?<![0-9])[0-9]{6,20}(?![0-9])/'] as $key => $pattern) {
            $id = $cfg['measurement_mode'] === 'central' ? $cfg[$key] : $legacy[$key];
            if ($id !== '' && preg_match($pattern, $snippets)) $warnings[] = $this->tr('measurement_manual_duplicate_warning');
        }
        if (preg_match('/GTM-[A-Z0-9]+/i', $snippets)) $warnings[] = $this->tr('measurement_gtm_warning');
        $this->twig('@app_eolo_consent/measurement', $this->adminLayoutData([
            'active_key' => 'app.eolo-measurement', 'title' => $this->tr('consent_measurement_title'), 'cfg' => $cfg,
            'legacy' => $legacy, 'warnings' => array_values(array_unique($warnings)),
            'version' => (int) $cfg['measurement_version'],
            'flash' => $_SESSION['eolo_measurement_flash'] ?? null,
        ]));
        unset($_SESSION['eolo_measurement_flash']);
    }

    public function saveMeasurement(): void
    {
        $this->requireRole('SUPER_ADMIN');
        $this->requirePost();
        $ga = strtoupper(trim((string) ($_POST['ga4_id'] ?? '')));
        $pixel = trim((string) ($_POST['pixel_id'] ?? ''));
        if (($ga !== '' && !preg_match('/\AG-[A-Z0-9]{4,20}\z/', $ga)) || ($pixel !== '' && !preg_match('/\A[0-9]{6,20}\z/', $pixel))) {
            $_SESSION['eolo_measurement_flash'] = ['msg' => $this->tr('measurement_invalid_ids'), 'type' => 'error'];
            header('Location: ' . URLROOT . '/admin/apps/eolo-consent/measurement'); exit;
        }
        $apps = new AppModel();
        $stored = $apps->getSettings(ConsentApp::SLUG) ?? (object) [];
        $cfg = ConsentSettings::sanitize($stored);
        if ((int) ($_POST['version'] ?? -1) !== (int) ($stored->measurement_version ?? 0)) {
            $_SESSION['eolo_measurement_flash'] = ['msg' => $this->tr('consent_save_conflict'), 'type' => 'error'];
            header('Location: ' . URLROOT . '/admin/apps/eolo-consent/measurement'); exit;
        }
        $cfg['measurement_mode'] = ($_POST['measurement_mode'] ?? '') === 'central' ? 'central' : 'legacy';
        $cfg['ga4_id'] = $ga;
        $cfg['ga4_enabled'] = isset($_POST['ga4_enabled']);
        $cfg['pixel_id'] = $pixel;
        $cfg['pixel_enabled'] = isset($_POST['pixel_enabled']);
        $manual = $cfg['analytics_scripts'] . "\n" . $cfg['marketing_scripts'];
        if ($cfg['measurement_mode'] === 'central') {
            foreach ([['ga4_enabled', 'ga4_id', '/G-[A-Z0-9]{4,20}/i', 'GA4'], ['pixel_enabled', 'pixel_id', '/(?<![0-9])[0-9]{6,20}(?![0-9])/', 'Meta Pixel']] as [$enabled, $key, $pattern, $label]) {
                if (!$cfg[$enabled] || !preg_match_all($pattern, $manual, $matches)) continue;
                foreach ($matches[0] as $manualId) {
                    if (strcasecmp($manualId, $cfg[$key]) !== 0) {
                        $_SESSION['eolo_measurement_flash'] = ['msg' => str_replace('{label}', $label, $this->tr('measurement_manual_conflict')), 'type' => 'error'];
                        header('Location: ' . URLROOT . '/admin/apps/eolo-consent/measurement'); exit;
                    }
                }
            }
            if (preg_match('/GTM-[A-Z0-9]+/i', $manual) && ($cfg['ga4_enabled'] || $cfg['pixel_enabled']) && !isset($_POST['gtm_ack'])) {
                $_SESSION['eolo_measurement_flash'] = ['msg' => $this->tr('measurement_gtm_ack_required'), 'type' => 'error'];
                header('Location: ' . URLROOT . '/admin/apps/eolo-consent/measurement'); exit;
            }
        }
        $expected = (int) ($stored->measurement_version ?? 0);
        if (!$apps->compareAndSetSettingsVersion(ConsentApp::SLUG, 'measurement_version', $expected, $cfg)) {
            $_SESSION['eolo_measurement_flash'] = ['msg' => $this->tr('consent_save_conflict'), 'type' => 'error'];
            header('Location: ' . URLROOT . '/admin/apps/eolo-consent/measurement'); exit;
        }
        (new \App\Core\CacheService())->clearAll();
        $this->purgeMeasurementCaches();
        (new \App\Models\AuditModel())->log($this->currentUser->id, 'UPDATE_MEASUREMENT_SETTINGS', 'apps', null);
        $_SESSION['eolo_measurement_flash'] = ['msg' => $this->tr('measurement_saved'), 'type' => 'ok'];
        header('Location: ' . URLROOT . '/admin/apps/eolo-consent/measurement'); exit;
    }

    private function purgeMeasurementCaches(): void
    {
        try { \App\Core\Apps\HookManager::instance()->doAction('measurement.updated'); }
        catch (\Throwable $error) { app_log('[measurement] cache invalidation hook failed: ' . $error->getMessage()); }
    }

    private function tr(string $key): string
    {
        return \App\Core\LanguageService::translate($key);
    }
}
