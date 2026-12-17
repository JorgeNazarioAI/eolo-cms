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
namespace App\Controllers;

use App\Core\Controller;

class HomeController extends Controller
{
    public function index()
    {
        $pageModel = new \App\Models\PageModel();
        $page = $pageModel->getBySlug('inicio');

        if ($page && $page->status === 'PUBLISHED') {
            $presenter = new \App\Core\PageCompositionPresenter();
            $sections  = $presenter->present($pageModel->getSections($page->id, false) ?: []);

            $this->twig('pages/dynamic', $this->frontendLayoutData([
                'title'            => $page->meta_title ?: ($page->title . ' | ' . SITENAME),
                'meta_description' => $page->meta_desc ?? null,
                'page'             => $page,
                'sections'         => $sections,
            ]));
            return;
        }

        $this->twig('home/index', $this->frontendLayoutData());
    }

    public function health()
    {
        $this->twig('health', [
            'php_version'  => PHP_VERSION,
            'twig_version' => \Twig\Environment::VERSION,
            'db_host'      => DB_HOST,
            'db_port'      => DB_PORT,
            'debug'        => defined('APP_DEBUG') && APP_DEBUG,
        ]);
    }

    public function maintenance()
    {
        $settingsModel = new \App\Models\SettingsModel();
        $maintenance = $settingsModel->get('maintenance');

        // Inherit the main logo (Identidad Visual → Logo Principal) and resolve
        // it to an absolute URL here, mirroring Controller::frontendLayoutData.
        // The template renders {{ site_logo }} directly (NOT through asset(),
        // which would double-prefix URLROOT onto an already-absolute value).
        $seo  = $settingsModel->get('seo');
        $logo = $seo->site_logo_dark ?? null;
        $siteLogo = !empty($logo)
            ? (str_starts_with($logo, 'http') ? $logo : URLROOT . $logo)
            : URLROOT . '/imag/logo-eolo-web-dark.svg';

        $this->twig('maintenance', [
            'maintenance'   => \App\Services\MaintenanceAccess::view($maintenance),
            'bypass_configured' => \App\Services\MaintenanceAccess::stamp($maintenance) !== null,
            'site_logo'     => $siteLogo,
            'request_error' => $_GET['error'] ?? null,
        ]);
    }

    public function maintenanceAccess()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            // CSRF
            if (!\App\Core\Security::verifyCsrf($_POST['csrf_token'] ?? '')) {
                header('Location: ' . URLROOT . '/?error=csrf');
                exit;
            }

            // Rate-limit by IP to slow brute-force on the bypass form
            $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            if (!\App\Core\Security::checkRateLimit('maint_' . $ip, 5, 300, false)) {
                header('Location: ' . URLROOT . '/?error=rate');
                exit;
            }

            $user = $_POST['user'] ?? '';
            $pass = $_POST['pass'] ?? '';
            $maintenance = (new \App\Models\SettingsModel())->get('maintenance');

            if (is_string($user) && is_string($pass) && !empty($maintenance->enabled)
                && \App\Services\MaintenanceAccess::matches($maintenance, $user, $pass)) {
                \App\Core\Security::clearRateLimit('maint_' . $ip);
                if (!session_regenerate_id(true)) {
                    header('Location: ' . URLROOT . '/?error=1', true, 303);
                    exit;
                }
                $_SESSION['maintenance_authorized'] = \App\Services\MaintenanceAccess::stamp($maintenance);
                header('Location: ' . URLROOT . '/', true, 303);
                exit;
            }

            app_log('Maintenance bypass failed', ['ip' => $ip]);
        }

        header('Location: ' . URLROOT . '/?error=1');
        exit;
    }
}
