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
 * Database Setup Script
 * Executes schema and seed SQL files on MAMP
 */

use App\Core\Database;

require_once dirname(__DIR__) . '/config/config.php';

// Simple Autoloader
spl_autoload_register(function ($className) {
    $className = str_replace('\\', DIRECTORY_SEPARATOR, $className);
    $file = dirname(__DIR__) . '/' . str_replace('App', 'app', $className) . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

echo "<h2>Eolo Web CMS - Herramienta de Inicialización</h2>";

try {
    $db = Database::getInstance();

    // 1. Run Schema
    echo "<li>Corriendo esquema (`schema.sql`)... ";
    $schema = file_get_contents(__DIR__ . '/schema.sql');
    // PHP/PDO exec doesn't handle multiple queries well with prepare, we use exec for multiple statements
    $pdo = new PDO("mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec($schema);
    $pdo->exec(file_get_contents(dirname(__DIR__) . '/eolo-setup/builder-schema.sql'));
    echo "<span style='color: green;'>Hecho.</span></li>";

    // 2. Run Seed
    echo "<li>Corriendo datos iniciales (`seed.sql`)... ";
    $seed = file_get_contents(__DIR__ . '/seed.sql');
    $pdo->exec($seed);
    echo "<span style='color: green;'>Hecho.</span></li>";

    echo "<h3>✅ Inicialización completada con éxito.</h3>";
    echo "<p>Ya puedes acceder a <a href='../public/index.php'>Inicio</a> o revisar las tablas en phpMyAdmin.</p>";

}
catch (Exception $e) {
    echo "<div style='color: red; padding: 10px; border: 1px solid red; margin-top: 20px;'>";
    echo "<strong>ERROR:</strong> " . $e->getMessage();
    echo "</div>";
    echo "<p>Asegúrate de que la base de datos <strong>" . DB_NAME . "</strong> exista en MAMP antes de correr este script.</p>";
}