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

use App\Core\Database;

class AdminController extends BaseAdminController
{
    public function __construct()
    {
        parent::__construct();
    }

    public function index()
    {
        // Real counts in place of the hardcoded "5 / 12 / 1" the old dashboard used.
        $this->twig('admin/dashboard', $this->adminLayoutData([
            'active_key' => 'dashboard',
            'title'      => 'Dashboard',
            'user'       => $this->currentUser,
            'stats'      => $this->dashboardStats(),
        ]));
    }

    /**
     * Resilient stat counters. Any failing query returns "—" so a missing
     * table never breaks the dashboard.
     */
    private function dashboardStats(): array
    {
        return [
            ['label' => 'Páginas',        'value' => $this->safeCount('pages',      'deleted_at IS NULL')],
            ['label' => 'Artículos blog', 'value' => $this->safeCount('blog_posts', "status = 'published'")],
            ['label' => 'Archivos media', 'value' => $this->safeCount('media')],
            ['label' => 'Usuarios',       'value' => $this->safeCount('users')],
        ];
    }

    private function safeCount(string $table, string $where = '1=1'): string
    {
        try {
            $db = Database::getInstance();
            // Table name is hardcoded above — safe to interpolate.
            $db->query("SELECT COUNT(*) AS c FROM `$table` WHERE $where");
            $row = $db->single();
            return $row ? (string) (int) $row->c : '—';
        } catch (\Throwable $e) {
            return '—';
        }
    }
}
