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
            'title'      => \App\Core\LanguageService::translate('seo_404_title'),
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
            'title'      => \App\Core\LanguageService::translate('redirects'),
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
        $back = (new \App\Models\AppModel())->isActive('eolo-seo')
            ? 'admin/apps/eolo-seo?tab=redirects' : 'admin/redirects';
        $redirect = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false
            ? $this->redirectModel->findById((int) $id) : false;
        if (!$redirect) {
            header('Location: ' . URLROOT . '/' . $back, true, 303);
            exit;
        }

        $error = null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $from = is_string($_POST['from_path'] ?? null) ? trim($_POST['from_path']) : '';
            $to = is_string($_POST['to_url'] ?? null) ? trim($_POST['to_url']) : '';
            $code = ($_POST['status_code'] ?? '') === '302' ? 302 : 301;
            $redirect->from_path = $from;
            $redirect->to_url = $to;
            $redirect->status_code = $code;

            if ($from === '' || $from[0] !== '/' || str_starts_with($from, '//')
                || mb_strlen($from) > 255 || preg_match('/[\x00-\x20\x7f]/', $from) || str_contains($from, chr(92))) {
                $error = \App\Core\LanguageService::translate('seo_redirect_edit_invalid_from');
            } elseif (!self::validRedirectDestination($to)) {
                $error = \App\Core\LanguageService::translate('seo_redirect_edit_invalid_to');
            } elseif (!$this->redirectModel->update($id, (array) $redirect)) {
                $error = \App\Core\LanguageService::translate('seo_redirect_edit_save_failed');
            } else {
                $this->auditModel->log($this->currentUser->id, 'redirect_update', 'redirects', $id);
                header('Location: ' . URLROOT . '/' . $back, true, 303);
                exit;
            }
        }

        if ($error !== null) {
            http_response_code(422);
        }
        $this->twig('admin/settings/redirects_edit', $this->adminLayoutData([
            'active_key' => 'redirects',
            'title'      => \App\Core\LanguageService::translate('seo_redirect_edit_title'),
            'redirect'   => $redirect,
            'back'       => $back,
            'error'      => $error,
        ]));
    }

    private static function validRedirectDestination(string $url): bool
    {
        if ($url === '' || mb_strlen($url) > 255 || preg_match('/[\x00-\x20\x7f]/', $url) || str_contains($url, chr(92))) {
            return false;
        }
        if ($url[0] === '/') {
            return !str_starts_with($url, '//');
        }
        $parts = parse_url($url);
        return is_array($parts) && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass']);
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
