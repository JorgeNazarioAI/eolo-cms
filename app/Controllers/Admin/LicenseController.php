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

use App\Services\LicenseService;

/**
 * Pantalla de licencia: estado actual + formulario de activación. Debe
 * seguir siendo accesible aunque el CMS esté en "Modo de Suspensión
 * Administrativa" (ver BaseAdminController::LICENSE_EXEMPT_CONTROLLERS) —
 * de lo contrario un cliente con licencia inválida no tendría forma de
 * reactivarla desde el propio panel.
 */
class LicenseController extends BaseAdminController
{
    private LicenseService $licenseService;

    public function __construct()
    {
        parent::__construct();
        $this->licenseService = new LicenseService();
    }

    public function index()
    {
        $this->twig('admin/license', $this->adminLayoutData([
            'active_key'    => 'license',
            'title'         => __('license_page_title'),
            'status'        => $this->licenseService->checkStatus(),
            'domain'        => $_SERVER['SERVER_NAME'] ?? '',
            'flash_success' => $this->consumeFlash('success'),
            'flash_error'   => $this->consumeFlash('error'),
        ]));
    }

    public function activate()
    {
        $this->requirePost();
        $this->requireRole('CLIENT_ADMIN');

        $licenseKey = trim((string) ($_POST['license_key'] ?? ''));
        try {
            if ($licenseKey === '') {
                throw new \InvalidArgumentException(__('license_key_required'));
            }
            $this->licenseService->activate($licenseKey);
            $_SESSION['success'] = __('license_activated_ok');
        } catch (\Throwable $e) {
            $_SESSION['error'] = $e->getMessage();
        }

        header('Location: ' . URLROOT . '/admin/license');
        exit;
    }

    /** One-shot read of $_SESSION[$key] — same pattern as UsersController. */
    private function consumeFlash(string $key): ?string
    {
        if (empty($_SESSION[$key])) return null;
        $v = (string) $_SESSION[$key];
        unset($_SESSION[$key]);
        return $v;
    }
}
