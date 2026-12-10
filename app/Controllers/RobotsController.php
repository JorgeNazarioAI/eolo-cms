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
use App\Models\SettingsModel;

/**
 * Dynamic /robots.txt.
 *
 * Serves an admin-editable robots body stored under settings['seo'].robots_txt.
 * When unset, emits a permissive default that points crawlers at the sitemap.
 * A {SITEMAP} placeholder in the custom body is expanded to the absolute
 * sitemap URL so admins don't have to hardcode the domain.
 */
class RobotsController extends Controller
{
    public function index(): void
    {
        header('Content-Type: text/plain; charset=UTF-8');

        $sitemap = rtrim(URLROOT, '/') . '/sitemap.xml';

        $seo = (new SettingsModel())->get('seo');
        $custom = is_object($seo) ? trim((string) ($seo->robots_txt ?? '')) : '';

        if ($custom !== '') {
            echo str_replace('{SITEMAP}', $sitemap, $custom);
            return;
        }

        echo "User-agent: *\n"
           . "Allow: /\n\n"
           . "Sitemap: {$sitemap}\n";
    }
}
