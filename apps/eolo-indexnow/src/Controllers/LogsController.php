<?php
namespace App\Apps\EoloIndexNow\Controllers;

use App\Controllers\Admin\BaseAdminController;
use App\Core\Database;
use App\Apps\EoloIndexNow\Submitter;
use App\Core\Apps\AppManager;
use App\Core\Apps\HookManager;
use App\Core\Router;
use App\Core\LanguageService;

class LogsController extends BaseAdminController
{
    public function index()
    {
        $this->requireRole('SUPER_ADMIN');

        $db = Database::getInstance();
        $db->query("SELECT * FROM app_indexnow_log ORDER BY id DESC LIMIT 100");
        $logs = $db->resultSet() ?: [];

        // Calculate stats
        $db->query("SELECT COUNT(*) as total, 
                           SUM(CASE WHEN response_code IN (200, 202) THEN 1 ELSE 0 END) as success
                    FROM app_indexnow_log");
        $statsRow = $db->single();
        
        $total = (int) ($statsRow->total ?? 0);
        $success = (int) ($statsRow->success ?? 0);
        $rate = $total > 0 ? round(($success / $total) * 100) : 0;

        header('Content-Type: application/json');
        echo json_encode([
            'status' => 'success',
            'logs' => $logs,
            'stats' => [
                'total' => $total,
                'success' => $success,
                'rate' => $rate
            ]
        ]);
        exit;
    }

    public function ping()
    {
        $this->requirePost();
        $this->requireRole('SUPER_ADMIN');

        $url = trim($_POST['url'] ?? '');
        if ($url === '') {
            header('Content-Type: application/json', true, 400);
            echo json_encode(['status' => 'error', 'message' => LanguageService::translate('indexnow_url_required')]);
            exit;
        }

        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            header('Content-Type: application/json', true, 400);
            echo json_encode(['status' => 'error', 'message' => LanguageService::translate('indexnow_url_invalid')]);
            exit;
        }

        // We need AppContext to submit
        $manager = new AppManager();
        $ctx = $manager->context('eolo-indexnow', new Router(), HookManager::instance());
        if ($ctx === null) {
            header('Content-Type: application/json', true, 500);
            echo json_encode(['status' => 'error', 'message' => LanguageService::translate('indexnow_app_context_error')]);
            exit;
        }

        [$ok, $message] = Submitter::submit($url, 'manual', null, $ctx);

        header('Content-Type: application/json');
        echo json_encode([
            'status' => $ok ? 'success' : 'error',
            'message' => $message
        ]);
        exit;
    }
}
