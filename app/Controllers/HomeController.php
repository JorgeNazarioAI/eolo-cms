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
            $presenter = new \App\Core\SectionPresenter();
            $sections  = $presenter->present($pageModel->getSections($page->id) ?: []);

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

        if (!$maintenance) {
            $maintenance = (object) [
                'message'     => 'Nuestro sitio web se encuentra actualmente en mantenimiento. Pronto estaremos de vuelta.',
                'bypass_user' => '',
                'bypass_pass' => '',
            ];
        }

        // The settings editor stores this message HTML-escaped. Pass plain
        // text to Twig so nl2br_safe can escape it once at render time.
        $maintenance->message = htmlspecialchars_decode((string) ($maintenance->message ?? ''), ENT_QUOTES);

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
            'maintenance'   => $maintenance,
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

            $user = (string)($_POST['user'] ?? '');
            $pass = (string)($_POST['pass'] ?? '');

            $settingsModel = new \App\Models\SettingsModel();
            $maintenance = $settingsModel->get('maintenance');

            if ($maintenance && !empty($maintenance->bypass_user)) {
                $expectedUser = (string)$maintenance->bypass_user;
                $expectedPass = (string)$maintenance->bypass_pass;

                // Constant-time compare to mitigate timing attacks
                $userOk = hash_equals($expectedUser, $user);
                $passOk = hash_equals($expectedPass, $pass);

                if ($userOk && $passOk) {
                    \App\Core\Security::clearRateLimit('maint_' . $ip);
                    session_regenerate_id(true);
                    $_SESSION['maintenance_authorized'] = true;
                    header('Location: ' . URLROOT . '/');
                    exit;
                }
            }

            app_log('Maintenance bypass failed', ['ip' => $ip, 'user' => $user]);
        }

        header('Location: ' . URLROOT . '/?error=1');
        exit;
    }
}
