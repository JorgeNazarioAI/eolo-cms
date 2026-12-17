<?php
namespace App\Apps\EoloSpeed\Controllers;

use App\Apps\EoloSpeed\PageCache;
use App\Controllers\Admin\BaseAdminController;
use App\Core\LanguageService;

/**
 * Single action: "Vaciar Caché de Velocidad" button in the settings panel.
 * BaseAdminController's constructor already enforces auth + CSRF for POST.
 */
final class PurgeController extends BaseAdminController
{
    public function purge()
    {
        $this->requirePost();
        $this->requireRole('SUPER_ADMIN');

        (new PageCache(86400))->purgeAll();
        $this->auditModel->log($this->currentUser->id, 'eolo_speed_purge', 'apps', null, []);

        header('Location: ' . URLROOT . '/admin/apps/settings/eolo-speed?flash_kind=success&flash_msg='
            . rawurlencode(LanguageService::translate('speed_cache_purged')));
        exit;
    }
}
