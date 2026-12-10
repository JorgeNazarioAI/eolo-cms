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
/**
 * Promote scheduled blog posts whose published_at has passed.
 *
 * Usage:
 *   * cron entry:  *​/5 * * * *  php /path/to/database/cron_blog_scheduled.php
 *   * one-off:     php database/cron_blog_scheduled.php
 *
 * In environments without cron (MAMP local), the same logic runs lazily on
 * every public blog listing visit — see BlogFrontendController::index().
 * That lazy path is rate-limited via a sentinel file so it doesn't UPDATE on
 * every request.
 */

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/app/Core/helpers.php';

use App\Models\BlogModel;

$model = new BlogModel();
$model->publishDueScheduled();

echo "✓ blog scheduled posts promoted (" . date('c') . ")" . PHP_EOL;
