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

use App\Core\Identity;

/**
 * Pantalla de solo lectura "Acerca de Eolo Web" (plan de arquitectura de
 * seguridad y licenciamiento, sección 3.D). No expone ni gestiona licencias
 * todavía — eso es Fase C. Aquí solo se muestra identidad de producto.
 */
class AboutController extends BaseAdminController
{
    public function index()
    {
        $this->twig('admin/about', $this->adminLayoutData([
            'active_key'   => 'about',
            'title'        => __('about_page_title'),
            'user'         => $this->currentUser,
            'product_name' => Identity::PRODUCT_NAME,
            'vendor_name'  => Identity::VENDOR_NAME,
            'vendor_url'   => Identity::VENDOR_URL,
            'support_url'  => Identity::SUPPORT_URL,
            'version'      => Identity::version(),
            'build_id'     => Identity::BUILD_ID,
            'copyright'    => Identity::copyright(),
        ]));
    }
}
