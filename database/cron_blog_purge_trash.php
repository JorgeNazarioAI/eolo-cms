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
 * Purge soft-deleted blog posts older than 30 days.
 *
 * Usage:
 *   cron entry:  0 3 * * *  php /path/to/database/cron_blog_purge_trash.php
 *   one-off:     php database/cron_blog_purge_trash.php
 *
 * On environments without cron (local MAMP), the same logic runs lazily
 * on every public blog listing visit — see BlogFrontendController::index().
 * Rate-limited via a sentinel file so it doesn't run on every request.
 */

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/app/Core/helpers.php';

use App\Models\BlogModel;

(new BlogModel())->purgeTrashOlderThan(30);

echo "✓ blog trash purged (" . date('c') . ")" . PHP_EOL;
