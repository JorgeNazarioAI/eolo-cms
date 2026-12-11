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

use App\Models\AuditModel;

class AuditController extends BaseAdminController
{

    private $settingsModel;

    public function __construct()
    {
        parent::__construct();
        $this->requireRole('SUPER_ADMIN'); // Only super can see log
        $this->settingsModel = new \App\Models\SettingsModel();
    }

    public function index()
    {
        $settings = $this->settingsModel->get('audit_settings');

        // Auto-cleanup if retention is set
        $retentionDays = filter_var($settings->retention_days ?? 0, FILTER_VALIDATE_INT);
        if ($retentionDays !== false && $retentionDays > 0) {
            $this->auditModel->cleanup($retentionDays);
        }

        $this->twig('admin/audit/index', $this->adminLayoutData([
            'active_key' => 'audit',
            'title'      => 'Auditoría',
            'logs'       => $this->auditModel->getAll() ?: [],
            'settings'   => $settings,
        ]));
    }

    /**
     * Clear all audit logs
     */
    public function reset()
    {
        // Deliberate hardening: audit history cannot be erased from the CMS.
        // Retention cleanup remains available through the explicit policy and
        // is itself an auditable settings change.
        header('Location: ' . URLROOT . '/admin/audit?error=reset_disabled');
        exit;
    }

    /**
     * Show audit settings (can be integrated into index or separate)
     * For now, let's keep it in index or a small modal/section.
     * I'll create a simple update method.
     */
    public function updateSettings()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $retention_days = filter_var($_POST['retention_days'] ?? null, FILTER_VALIDATE_INT);
            if (!in_array($retention_days, [0, 7, 15, 30, 60, 90, 180], true)) {
                header('Location: ' . URLROOT . '/admin/audit?error=settings');
                exit;
            }
            
            $settingsData = [
                'retention_days' => $retention_days,
            ];

            if ($this->settingsModel->set('audit_settings', $settingsData)) {
                $this->auditModel->log($this->currentUser->id, 'UPDATE_SETTINGS', 'audit_settings', null, $settingsData);
                header('Location: ' . URLROOT . '/admin/audit?success=settings');
            } else {
                header('Location: ' . URLROOT . '/admin/audit?error=settings');
            }
            exit;
        }
        header('Location: ' . URLROOT . '/admin/audit');
        exit;
    }
}
