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
namespace App\Core\Apps;

/**
 * Convenience base class: implements every lifecycle hook as a no-op so a
 * simple App only has to override register(). Apps that ship tables override
 * onInstall()/onUninstall(); the rest can be ignored.
 */
abstract class AbstractApp implements AppInterface
{
    abstract public function register(AppContext $ctx): void;

    public function onInstall(AppContext $ctx): void {}

    public function onActivate(AppContext $ctx): void {}

    public function onDeactivate(AppContext $ctx): void {}

    public function onUninstall(AppContext $ctx): void {}
}
