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

use App\Core\Security;
use App\Core\CmsVersion;
use App\Services\UpdateService;
use App\Services\UpdateSignatureService;

class UpdateController extends BaseAdminController
{
    private $updateService;

    public function __construct()
    {
        parent::__construct();
        $this->updateService = new UpdateService();
        $this->requireRole('SUPER_ADMIN');
    }

    public function index()
    {
        // Surface the report from the last apply() once, then clear it.
        $report = $_SESSION['update_report'] ?? null;
        $catalogue = $_SESSION['update_catalogue'] ?? null;
        unset($_SESSION['update_report'], $_SESSION['update_catalogue']);

        $signatureConfigured = (new UpdateSignatureService())->isConfigured();
        $this->twig('admin/system/update', $this->adminLayoutData([
            'active_key'          => 'update',
            'title'               => 'Actualización de Sistema',
            'current_version'     => CmsVersion::installed(),
            'upload_enabled'      => defined('CMS_ALLOW_UPDATE_UPLOAD') && CMS_ALLOW_UPDATE_UPLOAD === true && $signatureConfigured,
            'signature_configured' => $signatureConfigured,
            'report'              => $report,
            'catalogue_configured' => defined('CMS_LICENSE_API_URL') && defined('CMS_LICENSE_PUBLIC_KEY') && $signatureConfigured,
            'catalogue'           => $catalogue,
        ]));
    }

    public function catalogue(): void
    {
        $this->requirePost();
        $this->requireRole('SUPER_ADMIN');
        try {
            $_SESSION['update_catalogue'] = (new \App\Services\LicenseService())->catalogue(CmsVersion::installed());
        } catch (\RuntimeException $error) {
            $_SESSION['update_catalogue'] = ['error' => $error->getMessage()];
        }
        header('Location: ' . URLROOT . '/admin/update', true, 303);
        exit;
    }

    public function upload()
    {
        // The feature flag and a valid signature are independent gates.
        if (!defined('CMS_ALLOW_UPDATE_UPLOAD') || CMS_ALLOW_UPDATE_UPLOAD !== true) {
            app_log('Update upload blocked: feature flag disabled', [
                'user_id' => $this->currentUser->id ?? null,
            ]);
            header('Location: ' . URLROOT . '/admin/update?error=' . urlencode(
                'Actualización por upload deshabilitada. Defina CMS_ALLOW_UPDATE_UPLOAD = true en config/config.php para habilitarla temporalmente.'
            ));
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_FILES['update_zip'])) {
            header('Location: ' . URLROOT . '/admin/update');
            exit;
        }

        // 1. CSRF
        if (!Security::verifyCsrf($_POST['csrf_token'] ?? '')) {
            header('Location: ' . URLROOT . '/admin/update?error=' . urlencode('Token CSRF inválido.'));
            exit;
        }

        $file = $_FILES['update_zip'];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            header('Location: ' . URLROOT . '/admin/update?error=' . urlencode('Error al recibir el archivo.'));
            exit;
        }

        // 2. Extension + real MIME check (don't trust the client name)
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($ext !== 'zip') {
            header('Location: ' . URLROOT . '/admin/update?error=' . urlencode('Formato no válido. Debe ser un archivo .zip'));
            exit;
        }
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime  = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        $okMimes = ['application/zip', 'application/x-zip-compressed', 'application/octet-stream'];
        if (!in_array($mime, $okMimes, true)) {
            header('Location: ' . URLROOT . '/admin/update?error=' . urlencode('Tipo MIME inválido: ' . $mime));
            exit;
        }

        $expectedHash = $_POST['expected_sha256'] ?? '';
        $signature = $_POST['update_signature'] ?? '';
        if (!is_string($expectedHash) || strlen($expectedHash) > 128
            || !is_string($signature) || strlen($signature) > 128) {
            header('Location: ' . URLROOT . '/admin/update?error=' . urlencode('Formato de verificación inválido.'));
            exit;
        }

        // PHP owns this request-scoped file and removes it after the request.
        $tempZip = $file['tmp_name'];
        if (!is_uploaded_file($tempZip)) {
            header('Location: ' . URLROOT . '/admin/update?error=' . urlencode('No se recibió una carga válida.'));
            exit;
        }

        try {
            $report = $this->updateService->apply($tempZip, $expectedHash, $signature);

            $this->auditModel->log(
                $this->currentUser->id,
                'UPDATE_APPLIED',
                'system',
                null,
                [
                    'sha256'    => $report['sha256'],
                    'size'      => $file['size'],
                    'version'   => $report['version'] ?? null,
                    'conflicts' => count($report['conflicts'] ?? []),
                    'trusted'   => $report['trusted'],
                ]
            );

            $_SESSION['update_report'] = $report;
            header('Location: ' . URLROOT . '/admin/update?success=1');
        } catch (\Throwable $e) {
            app_log('Update failed: ' . $e->getMessage());
            header('Location: ' . URLROOT . '/admin/update?error=' . urlencode($e->getMessage()));
        }
        exit;
    }
}
