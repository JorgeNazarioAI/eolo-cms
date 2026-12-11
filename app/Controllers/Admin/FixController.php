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

class FixController extends BaseAdminController
{
    public function index()
    {
        $this->requireRole('SUPER_ADMIN');
        echo "<h1>Herramientas de Mantenimiento</h1>";
        echo "<ul>";
        // POST forms, not <a> GET links: both actions mutate state (schema
        // change / filesystem), and BaseAdminController's CSRF check only
        // gates POST/PUT/PATCH/DELETE — a GET-triggered mutation would be
        // forgeable via a plain <img>/<a> from any page a logged-in
        // SUPER_ADMIN happens to open.
        echo "<li><form method='POST' action='" . e(URLROOT) . "/admin/fix/media' style='display:inline'>"
            . csrf_field()
            . "<button type='submit'>Corregir Tabla Media (Agregar campo thumbnails)</button>"
            . "</form></li>";
        echo "<li><form method='POST' action='" . e(URLROOT) . "/admin/fix/uploads' style='display:inline'>"
            . csrf_field()
            . "<button type='submit'>Verificar Permisos de Carpeta Uploads</button>"
            . "</form></li>";
        echo "</ul>";
    }

    public function media()
    {
        $this->requireRole('SUPER_ADMIN');
        $this->requirePost();
        $db = Database::getInstance();
        echo "<h3>Actualizando tabla `media`...</h3>";

        try {
            $db->query("ALTER TABLE media ADD COLUMN thumb_url VARCHAR(255) DEFAULT NULL AFTER url");
            $db->execute();
            echo "<li style='color:green'>Columna `thumb_url` añadida con éxito.</li>";
            $this->auditModel->log($this->currentUser->id, 'FIX_MEDIA_SCHEMA', 'media', null);
        } catch (\Exception $e) {
            echo "<li style='color:orange'>La columna `thumb_url` ya existe o no se pudo crear: " . e($e->getMessage()) . "</li>";
        }

        echo "<br><a href='" . e(URLROOT) . "/admin/media'>Ir a Biblioteca de Medios</a>";
    }

    public function uploads()
    {
        $this->requireRole('SUPER_ADMIN');
        $this->requirePost();
        $public_dir = is_dir(APPROOT . "/public") ? APPROOT . "/public" : APPROOT;
        $target_dir = $public_dir . "/uploads/";

        echo "<h3>Verificando Rutas de Archivos...</h3>";
        echo "<li>APPROOT: " . e(APPROOT) . "</li>";
        echo "<li>Ruta detectada para uploads: " . e($target_dir) . "</li>";

        if (!is_dir($target_dir)) {
            if (mkdir($target_dir, 0755, true)) {
                echo "<li style='color:green'>Carpeta uploads creada con éxito.</li>";
                $this->auditModel->log($this->currentUser->id, 'FIX_UPLOADS_MKDIR', 'uploads', null);
            } else {
                echo "<li style='color:red'>No se pudo crear la carpeta uploads. Verifique permisos manuales.</li>";
            }
        } else {
            echo "<li style='color:green'>La carpeta uploads ya existe.</li>";
            if (is_writable($target_dir)) {
                echo "<li style='color:green'>La carpeta es ESCRIBIBLE.</li>";
            } else {
                echo "<li style='color:red'>La carpeta NO es escribible. Cambie permisos a 755 o 777.</li>";
            }
        }

        echo "<br><a href='" . e(URLROOT) . "/admin/media'>Ir a Biblioteca de Medios</a>";
    }
}
