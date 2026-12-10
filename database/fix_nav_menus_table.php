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
require_once dirname(__DIR__) . '/config/config.php';

// Simple Autoloader
spl_autoload_register(function ($className) {
    $className = str_replace('\\', DIRECTORY_SEPARATOR, $className);
    $file = dirname(__DIR__) . '/' . str_replace('App', 'app', $className) . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

use App\Core\Database;

try {
    $db = Database::getInstance();
    
    echo "<h3>Actualizando Tabla nav_menus...</h3>";

    // Add created_at if not exists
    try {
        $db->query("ALTER TABLE nav_menus ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
        $db->execute();
        echo "<li>Columna `created_at` añadida a `nav_menus`.</li>";
    } catch (Exception $e) {
        echo "<li>Columna `created_at` ya existe o no se pudo añadir.</li>";
    }

    // Add deleted_at if not exists
    try {
        $db->query("ALTER TABLE nav_menus ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL");
        $db->execute();
        echo "<li>Columna `deleted_at` añadida a `nav_menus`.</li>";
    } catch (Exception $e) {
        echo "<li>Columna `deleted_at` ya existe o no se pudo añadir.</li>";
    }

    echo "<h3>✅ Proceso finalizado.</h3>";

} catch (Exception $e) {
    echo "<div style='color: red;'>";
    echo "<strong>ERROR:</strong> " . $e->getMessage();
    echo "</div>";
}
