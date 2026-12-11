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
 * Contract every App's entry class must fulfil.
 *
 * The AppManager instantiates the class named in `app.json` → "entry" and
 * drives it through this lifecycle:
 *
 *   onInstall    — once, the first time the App is installed. Run migrations,
 *                  seed defaults. NOT called on every boot.
 *   onActivate   — each time an admin flips the App to "active".
 *   register     — on EVERY request while the App is active. This is where the
 *                  App wires routes, sidebar items and hook listeners through
 *                  the AppContext. Keep it cheap and side-effect free.
 *   onDeactivate — when an admin flips the App to "inactive".
 *   onUninstall  — when the App is removed. Optional cleanup of its tables.
 *
 * Most Apps only need register(); extend AbstractApp to inherit no-op
 * implementations of the lifecycle hooks.
 */
interface AppInterface
{
    public function register(AppContext $ctx): void;

    public function onInstall(AppContext $ctx): void;

    public function onActivate(AppContext $ctx): void;

    public function onDeactivate(AppContext $ctx): void;

    public function onUninstall(AppContext $ctx): void;
}
