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
    $pdo = new PDO("mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "<h3>Actualizando Esquema de Base de Datos...</h3>";

    // 1. Create settings table if not exists (insurance)
    $sql = "CREATE TABLE IF NOT EXISTS settings (
        `key` VARCHAR(50) PRIMARY KEY,
        `value` LONGTEXT NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
    $pdo->exec($sql);
    echo "<li>Tabla `settings` verificada/creada.</li>";

    // 2. Create nav_menus table
    $sql = "CREATE TABLE IF NOT EXISTS nav_menus (
        id INT AUTO_INCREMENT PRIMARY KEY,
        label VARCHAR(100) NOT NULL,
        url VARCHAR(255) NOT NULL,
        parent_id INT DEFAULT NULL,
        sort_order INT DEFAULT 0,
        is_active BOOLEAN DEFAULT TRUE,
        FOREIGN KEY (parent_id) REFERENCES nav_menus(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
    $pdo->exec($sql);
    echo "<li>Tabla `nav_menus` creada.</li>";

    // 3. Seed initial menu if empty
    $db->query("SELECT COUNT(*) as count FROM nav_menus");
    $rowCount = $db->single()->count;

    if ($rowCount == 0) {
        echo "<li>Insertando menú inicial...</li>";
        $initialMenus = [
            ['Inicio', '/', 0],
            ['Presentación', '/presentacion', 1],
            ['Nosotros', '/nosotros', 2],
            ['Comercialización', '/comercializacion', 3],
            ['Atención', '/atencion-a-clientes', 4],
            ['Contacto', '/solicitar-informacion', 5]
        ];

        $db->query("INSERT INTO nav_menus (label, url, sort_order) VALUES (:label, :url, :sort_order)");
        foreach ($initialMenus as $menu) {
            $db->bind(':label', $menu[0]);
            $db->bind(':url', $menu[1]);
            $db->bind(':sort_order', $menu[2]);
            $db->execute();
        }
    }

    echo "<h3>✅ Base de datos actualizada con éxito.</h3>";

} catch (Exception $e) {
    echo "<div style='color: red;'>";
    echo "<strong>ERROR:</strong> " . $e->getMessage();
    echo "</div>";
}
