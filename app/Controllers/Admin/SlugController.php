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

use App\Core\SlugValidator;

/**
 * Real-time slug availability endpoint for the page/post/form editors.
 *
 * GET /admin/ajax/verify-slug?slug=XYZ&type=page|post|form&id=123
 *
 * Auth + session checks inherited from BaseAdminController. This is a read-only
 * GET, so CSRF is not enforced (BaseAdminController only gates state-changing
 * verbs).
 */
class SlugController extends BaseAdminController
{
    public function __construct()
    {
        parent::__construct();
        $this->requireRole('CLIENT_ADMIN');
    }

    public function verify(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        $slug = (string) ($_GET['slug'] ?? '');
        $type = (string) ($_GET['type'] ?? 'page');
        $id   = isset($_GET['id']) && $_GET['id'] !== '' ? (int) $_GET['id'] : null;

        try {
            $result = (new SlugValidator())->check($slug, $type, $id);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['available' => false, 'reason' => 'error', 'suggested' => []]);
            return;
        }

        echo json_encode($result);
    }
}
