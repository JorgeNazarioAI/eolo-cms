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
namespace App\Core;

/**
 * Identidad de producto/vendor. Ancla de autoría para dificultar el
 * "white-labeling" no autorizado (ver plan de arquitectura de seguridad y
 * licenciamiento, sección 3).
 *
 * SYSTEM_VERSION deriva de CMS_VERSION (definida en config/config.php) en
 * vez de duplicarla como literal: CMS_VERSION es la única fuente de verdad
 * de versión — UpdateService::bumpVersion() la reescribe en cada
 * actualización — así que un valor fijo aquí se habría desincronizado tras
 * el primer update.
 */
class Identity
{
    public const PRODUCT_NAME = 'Eolo Web';
    public const PRODUCT_CODE = 'EOLO_WEB_CMS';
    public const VENDOR_NAME  = 'Eolo Hosting';
    public const VENDOR_URL   = 'https://eolohosting.com';
    public const SUPPORT_URL  = 'https://eolohosting.com/soporte';
    public const CO_DEVELOPER_NAME = 'Jorge Nazario AI';
    public const CO_DEVELOPER_URL  = 'https://jorgenazario.ai';

    /**
     * Identificador de build de esta compilación. Placeholder hasta que el
     * pipeline de empaquetado (Fase E) lo sustituya por un valor real en
     * cada release — ver tools/build.php (pendiente de construir).
     */
    public const BUILD_ID = 'DEV-BUILD';

    public static function version(): string
    {
        return \defined('CMS_VERSION') && CMS_VERSION !== '' ? (string) CMS_VERSION : 'desconocida';
    }

    public static function copyright(): string
    {
        return sprintf('Copyright © %s %s. Todos los derechos reservados.', date('Y'), self::VENDOR_NAME);
    }
}
