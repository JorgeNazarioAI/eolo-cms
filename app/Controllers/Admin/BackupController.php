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

use App\Services\BackupService;

class BackupController extends BaseAdminController
{
    private $backupService;

    public function __construct()
    {
        parent::__construct();
        $this->backupService = new BackupService();
        $this->requireRole('CLIENT_ADMIN');
    }

    public function index()
    {
        $backups = $this->backupService->listBackups() ?: [];
        // Precompute size_mb so Twig doesn't do arithmetic.
        foreach ($backups as &$b) {
            $b['size_mb'] = (string) round(((int) ($b['size'] ?? 0)) / 1024 / 1024, 2);
        }
        unset($b);

        $this->twig('admin/backups/index', $this->adminLayoutData([
            'active_key'  => 'backups',
            'title'       => 'Gestión de Backups',
            'backups'     => $backups,
            'can_restore' => ($_SESSION['user_role'] ?? '') === 'SUPER_ADMIN',
        ]));
    }

    public function create()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                $options = [
                    'include_db' => isset($_POST['include_db']),
                    'include_files' => isset($_POST['include_files'])
                ];
                $result = $this->backupService->createBackup($options);
                $this->auditModel->log($_SESSION['user_id'], 'CREATE_BACKUP', 'backups', null, ['filename' => $result['filename']]);
                header('Location: ' . URLROOT . '/admin/backups?success=1');
            } catch (\Exception $e) {
                header('Location: ' . URLROOT . '/admin/backups?error=' . urlencode($e->getMessage()));
            }
            exit;
        }
    }

    public function download($filename)
    {
        $path = $this->safeBackupPath($filename);
        $this->auditModel->log($_SESSION['user_id'], 'DOWNLOAD_BACKUP', 'backups', null, ['filename' => basename($path)]);
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . basename($path) . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    public function delete($filename)
    {
        $this->requirePost();
        $this->requireRole('SUPER_ADMIN');
        $path = $this->safeBackupPath($filename);
        unlink($path);
        foreach (['.verify.json', '.restore.json'] as $suffix) {
            if (is_file($path . $suffix)) @unlink($path . $suffix);
        }
        $this->auditModel->log($_SESSION['user_id'], 'DELETE_BACKUP', 'backups', null, ['filename' => basename($path)]);
        header('Location: ' . URLROOT . '/admin/backups?deleted=1');
        exit;
    }

    public function restore($filename)
    {
        $this->requirePost();
        $this->requireRole('SUPER_ADMIN');
        $path = $this->safeBackupPath($filename);
        try {
            $this->backupService->restoreBackup(basename($path));
            $this->auditModel->log($_SESSION['user_id'], 'RESTORE_BACKUP', 'backups', null, ['filename' => basename($path)]);
            header('Location: ' . URLROOT . '/admin/backups?restored=1');
        } catch (\Exception $e) {
            header('Location: ' . URLROOT . '/admin/backups?error=' . urlencode($e->getMessage()));
        }
        exit;
    }

    public function verify($filename)
    {
        $this->requirePost();
        $this->requireRole('SUPER_ADMIN');
        try {
            $result = $this->backupService->verifyBackup(basename($filename));
            $this->auditModel->log($_SESSION['user_id'], 'VERIFY_BACKUP', 'backups', null, ['filename' => basename($filename), 'sha256' => $result['sha256']]);
            header('Location: ' . URLROOT . '/admin/backups?verified=1');
        } catch (\Exception $e) {
            header('Location: ' . URLROOT . '/admin/backups?error=' . urlencode($e->getMessage()));
        }
        exit;
    }

    /**
     * Resolve a backup filename to an absolute path inside the backups dir.
     * Aborts (404) on path traversal, missing file, or wrong extension.
     */
    private function safeBackupPath($filename)
    {
        // Allow only safe characters and require .zip
        if (!is_string($filename) || !preg_match('/^[A-Za-z0-9._-]+\.zip$/', $filename)) {
            http_response_code(400);
            die("Nombre de archivo inválido.");
        }
        $backupsDir = realpath(APPROOT . '/storage/backups');
        $resolved   = realpath($backupsDir . '/' . $filename);
        if ($backupsDir === false || $resolved === false || strpos($resolved, $backupsDir . DIRECTORY_SEPARATOR) !== 0) {
            http_response_code(404);
            die("Backup no encontrado.");
        }
        return $resolved;
    }
}
