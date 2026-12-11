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

use App\Models\RedirectModel;
use App\Models\Seo404Model;

class RedirectsController extends BaseAdminController
{
    private $redirectModel;
    private Seo404Model $log404;

    public function __construct()
    {
        parent::__construct();
        $this->redirectModel = new RedirectModel();
        $this->log404 = new Seo404Model();
    }

    /** Logged 404s, worst (most hits) first. */
    public function notFound()
    {
        if ((new \App\Models\AppModel())->isActive('eolo-seo')) {
            header('Location: ' . URLROOT . '/admin/apps/eolo-seo?tab=404');
            exit;
        }

        $this->twig('admin/settings/notfound', $this->adminLayoutData([
            'active_key' => 'seo.404',
            'title'      => 'Errores 404',
            'logs'       => $this->log404->getAll(true),
        ]));
    }

    /** Create a 301 from a logged 404 and mark it resolved. */
    public function redirectFrom404($id)
    {
        $this->requirePost();
        $this->requireRole('EDITOR');

        $log = $this->log404->findById((int) $id);
        $toUrl = trim($_POST['to_url'] ?? '');
        if ($log && $toUrl !== '') {
            $rid = $this->redirectModel->create([
                'from_path'   => $log->path,
                'to_url'      => $toUrl,
                'status_code' => 301,
                'is_enabled'  => 1,
            ], $this->currentUser->id);
            $this->log404->markResolved((int) $id);
            if ($rid) {
                $this->auditModel->log($this->currentUser->id, 'redirect_from_404', 'redirects', $rid, ['from' => $log->path, 'to' => $toUrl]);
            }
        }
        $redirect = (new \App\Models\AppModel())->isActive('eolo-seo')
            ? '/admin/apps/eolo-seo?tab=404'
            : '/admin/seo/404';
        header('Location: ' . URLROOT . $redirect);
        exit;
    }

    /** Dismiss a logged 404 without creating a redirect. */
    public function dismiss404($id)
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $this->log404->delete((int) $id);
        $redirect = (new \App\Models\AppModel())->isActive('eolo-seo')
            ? '/admin/apps/eolo-seo?tab=404'
            : '/admin/seo/404';
        header('Location: ' . URLROOT . $redirect);
        exit;
    }

    public function index()
    {
        if ((new \App\Models\AppModel())->isActive('eolo-seo')) {
            header('Location: ' . URLROOT . '/admin/apps/eolo-seo?tab=redirects');
            exit;
        }

        $this->twig('admin/settings/redirects', $this->adminLayoutData([
            'active_key' => 'redirects',
            'title'      => 'Redirecciones',
            'redirects'  => $this->redirectModel->getAll(),
        ]));
    }

    public function create()
    {
        $this->requireRole('EDITOR');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . URLROOT . '/admin/redirects');
            exit;
        }

        $fromPath = trim($_POST['from_path'] ?? '');
        $toUrl    = trim($_POST['to_url'] ?? '');
        $code     = intval($_POST['status_code'] ?? 301);

        // Validation
        if (empty($fromPath) || $fromPath[0] !== '/') {
            $errRedirect = (new \App\Models\AppModel())->isActive('eolo-seo')
                ? '/admin/apps/eolo-seo?tab=redirects&error=invalid_from'
                : '/admin/redirects?error=invalid_from';
            header('Location: ' . URLROOT . $errRedirect);
            exit;
        }
        if (empty($toUrl)) {
            $errRedirect = (new \App\Models\AppModel())->isActive('eolo-seo')
                ? '/admin/apps/eolo-seo?tab=redirects&error=invalid_to'
                : '/admin/redirects?error=invalid_to';
            header('Location: ' . URLROOT . $errRedirect);
            exit;
        }
        if (!in_array($code, [301, 302])) $code = 301;

        $id = $this->redirectModel->create([
            'from_path'   => $fromPath,
            'to_url'      => $toUrl,
            'status_code' => $code,
            'is_enabled'  => 1,
        ], $this->currentUser->id);

        if ($id) {
            $this->auditModel->log($this->currentUser->id, 'redirect_create', 'redirects', $id, ['from' => $fromPath, 'to' => $toUrl]);
        }

        $okRedirect = (new \App\Models\AppModel())->isActive('eolo-seo')
            ? '/admin/apps/eolo-seo?tab=redirects'
            : '/admin/redirects';
        header('Location: ' . URLROOT . $okRedirect);
        exit;
    }

    public function edit($id)
    {
        $this->requireRole('EDITOR');
        $redirect = $this->redirectModel->findById($id);
        if (!$redirect) {
            header('Location: ' . URLROOT . '/admin/redirects');
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $fromPath = trim($_POST['from_path'] ?? '');
            $toUrl    = trim($_POST['to_url'] ?? '');
            $code     = intval($_POST['status_code'] ?? 301);
            if (!in_array($code, [301, 302])) $code = 301;

            $this->redirectModel->update($id, [
                'from_path'   => $fromPath,
                'to_url'      => $toUrl,
                'status_code' => $code,
                'is_enabled'  => $redirect->is_enabled,
            ]);
            $this->auditModel->log($this->currentUser->id, 'redirect_update', 'redirects', $id);
            
            $okRedirect = (new \App\Models\AppModel())->isActive('eolo-seo')
                ? '/admin/apps/eolo-seo?tab=redirects'
                : '/admin/redirects';
            header('Location: ' . URLROOT . $okRedirect);
            exit;
        }

        $this->view('admin/settings/redirects_edit', [
            'title'    => 'Editar Redirección',
            'redirect' => $redirect,
        ]);
    }

    public function toggle($id)
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $this->redirectModel->toggle($id);
        $redirect = (new \App\Models\AppModel())->isActive('eolo-seo')
            ? '/admin/apps/eolo-seo?tab=redirects'
            : '/admin/redirects';
        header('Location: ' . URLROOT . $redirect);
        exit;
    }

    public function delete($id)
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $this->redirectModel->delete($id);
        $this->auditModel->log($this->currentUser->id, 'redirect_delete', 'redirects', $id);
        $redirect = (new \App\Models\AppModel())->isActive('eolo-seo')
            ? '/admin/apps/eolo-seo?tab=redirects'
            : '/admin/redirects';
        header('Location: ' . URLROOT . $redirect);
        exit;
    }
}
