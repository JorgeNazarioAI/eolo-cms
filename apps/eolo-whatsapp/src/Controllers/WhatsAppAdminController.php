<?php
namespace App\Apps\EoloWhatsApp\Controllers;

use App\Controllers\Admin\BaseAdminController;
use App\Models\AppModel;
use App\Apps\EoloWhatsApp\WhatsAppApp;
use App\Apps\EoloWhatsApp\WhatsAppSettings;
use App\Apps\EoloWhatsApp\ClickModel;

/**
 * Admin UI for the WhatsApp Button App. Extends BaseAdminController for auth,
 * CSRF and the admin chrome. SUPER_ADMIN only (matches the Apps sidebar).
 */
class WhatsAppAdminController extends BaseAdminController
{
    public function index(): void
    {
        $this->requireRole('SUPER_ADMIN');

        $cfg = WhatsAppSettings::sanitize((new AppModel())->getSettings(WhatsAppApp::SLUG));

        $this->twig('@app_eolo_whatsapp/settings', $this->adminLayoutData([
            'active_key'  => 'app.eolo-whatsapp',
            'title'       => \App\Core\LanguageService::translate('whatsapp_title'),
            'cfg'         => $cfg,
            'timezones'   => \DateTimeZone::listIdentifiers(),
            'days'        => WhatsAppSettings::DAYS,
            'preview_url' => rtrim(URLROOT, '/') . '/',
            'stats'       => [
                'total' => ClickModel::total(),
                'd7'    => ClickModel::lastDays(7),
                'd30'   => ClickModel::lastDays(30),
                'top'   => ClickModel::topPaths(5),
            ],
            'flash'       => $_SESSION['eolo_wa_flash'] ?? null,
        ]));
        unset($_SESSION['eolo_wa_flash']);
    }

    public function save(): void
    {
        $this->requireRole('SUPER_ADMIN');
        $this->requirePost();

        // Reassemble hours from per-day textareas (one range per line).
        $hours = [];
        foreach (WhatsAppSettings::DAYS as $day) {
            $hours[$day] = (string) ($_POST['hours'][$day] ?? '');
        }

        $raw = [
            'enabled'          => isset($_POST['enabled']),
            'number'           => $_POST['number'] ?? '',
            'message'          => $_POST['message'] ?? '',
            'button_text'      => $_POST['button_text'] ?? '',

            'position'         => $_POST['position'] ?? 'right',
            'offset_bottom'    => $_POST['offset_bottom'] ?? 30,
            'offset_side'      => $_POST['offset_side'] ?? 30,
            'color'            => $_POST['color'] ?? '#25d366',
            'icon_size'        => $_POST['icon_size'] ?? 65,
            'avatar_url'       => $_POST['avatar_url'] ?? '',
            'pulse'            => isset($_POST['pulse']),

            'greeting_enabled' => isset($_POST['greeting_enabled']),
            'greeting_text'    => $_POST['greeting_text'] ?? '',
            'greeting_delay'   => $_POST['greeting_delay'] ?? 3,
            'prechat_enabled'  => isset($_POST['prechat_enabled']),
            'agent_name'       => $_POST['agent_name'] ?? '',
            'agent_role'       => $_POST['agent_role'] ?? '',
            'agent_avatar'     => $_POST['agent_avatar'] ?? '',

            'schedule_enabled' => isset($_POST['schedule_enabled']),
            'timezone'         => $_POST['timezone'] ?? WhatsAppSettings::FREQS_TZ_DEFAULT,
            'hours'            => $hours,
            'offline_hide'     => isset($_POST['offline_hide']),
            'offline_message'  => $_POST['offline_message'] ?? '',

            'show_mode'        => $_POST['show_mode'] ?? 'all',
            'paths'            => $_POST['paths'] ?? '',
            'show_desktop'     => isset($_POST['show_desktop']),
            'show_mobile'      => isset($_POST['show_mobile']),

            'appearance_delay' => $_POST['appearance_delay'] ?? 0,
        ];

        $clean = WhatsAppSettings::sanitize($raw);
        (new AppModel())->setSettings(WhatsAppApp::SLUG, $clean);

        // The button is injected into pages that are cached on disk, so a config
        // change must wipe the page cache to take effect immediately (mirrors the
        // old core updateWhatsapp behaviour).
        (new \App\Core\CacheService())->clearAll();

        $_SESSION['eolo_wa_flash'] = ['msg' => \App\Core\LanguageService::translate('whatsapp_saved'), 'type' => 'ok'];
        header('Location: ' . URLROOT . '/admin/apps/eolo-whatsapp');
        exit;
    }
}
