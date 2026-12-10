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

use App\Core\IconService;

/**
 * Iconografía — icon bank + catalog endpoint.
 *
 *   GET /admin/icons          visual icon bank (grid + search + filters)
 *   GET /admin/icons/catalog  the icon-catalog.json manifest (JSON)
 *
 * The bank and the reusable IconPicker both pull their searchable data from
 * the catalog endpoint, so the 300+ KB manifest is fetched once and cached —
 * never inlined into a page.
 *
 * Permission: there is no granular permission table in this CMS, only a role
 * hierarchy. The conceptual `manage_iconography` permission therefore maps to
 * the EDITOR role (level 2) — the same level that may use the page builder
 * where the picker is consumed.
 */
class IconController extends BaseAdminController
{
    public function __construct()
    {
        parent::__construct();
        // manage_iconography → EDITOR and above.
        $this->requireRole('EDITOR');
    }

    public function index(): void
    {
        $catalog = IconService::catalog();

        $this->twig('admin/icons/index', $this->adminLayoutData([
            'active_key'    => 'icons',
            'title'         => 'Iconografía',
            'icon_version'  => $catalog['version'] ?? '',
            'icon_count'    => $catalog['count'] ?? 0,
        ]));
    }

    /**
     * Stream the icon catalog as JSON. Restricted to logged-in admins
     * (EDITOR+) via the constructor — the picker is an admin-only tool.
     */
    public function catalog(): void
    {
        $path = IconService::catalogPath();
        header('Content-Type: application/json; charset=utf-8');

        if (!is_file($path)) {
            http_response_code(404);
            echo '{"error":"catalog_not_generated","hint":"run php tools/build-icon-catalog.php"}';
            return;
        }

        // The catalog only changes when tools/build-icon-catalog.php is re-run.
        // A weak validator on mtime+size lets the browser skip the re-download.
        $etag = '"' . filemtime($path) . '-' . filesize($path) . '"';
        header('Cache-Control: private, max-age=86400');
        header('ETag: ' . $etag);

        if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
            http_response_code(304);
            return;
        }

        readfile($path);
    }
}
