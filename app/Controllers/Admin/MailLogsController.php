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

use App\Models\MailLogModel;
use App\Core\MailService;

class MailLogsController extends BaseAdminController
{
    private $mailLogModel;

    public function __construct()
    {
        parent::__construct();
        $this->mailLogModel = new MailLogModel();
    }

    public function index()
    {
        $filters = [
            'status'    => $_GET['status']    ?? '',
            'search'    => $_GET['search']    ?? '',
            'date_from' => $_GET['date_from'] ?? '',
            'date_to'   => $_GET['date_to']   ?? '',
        ];
        $this->twig('admin/settings/mail_logs', $this->adminLayoutData([
            'active_key' => 'mail-logs',
            'title'      => 'Logs de Correo',
            'logs'       => $this->mailLogModel->getAll($filters) ?: [],
            'filters'    => $filters,
        ]));
    }

    public function testEmail()
    {
        $this->requireRole('SUPER_ADMIN');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $to = trim($_POST['test_email'] ?? $this->currentUser->email);

            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
                header('Location: ' . URLROOT . '/admin/mail-logs?test=invalid');
                exit;
            }

            // A compromised SUPER_ADMIN session (or a buggy integration)
            // could otherwise turn this into an open relay probe.
            if (!\App\Core\Security::checkRateLimit('mail_test_' . $this->currentUser->id, 5, 300)) {
                header('Location: ' . URLROOT . '/admin/mail-logs?test=rate_limited');
                exit;
            }

            $mailer = new MailService();
            $result = $mailer->test($to);
            $status = $result ? 'success' : 'error';
            $this->auditModel->log($this->currentUser->id, 'MAIL_TEST_SENT', 'mail', null, ['to' => $to, 'result' => $status]);
            header('Location: ' . URLROOT . '/admin/mail-logs?test=' . $status);
            exit;
        }
        header('Location: ' . URLROOT . '/admin/mail-logs');
        exit;
    }
}
