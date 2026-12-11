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
 * One-off: capture the CURRENT site design as a template and register it in the
 * CMS "Plantillas de diseño" area — the same operation as the admin
 * /admin/templates/save-current button, runnable from the CLI.
 *
 * Full scope: pages + sections + media + branding + custom icons + nav menus +
 * design settings (footer, menu_style, seo, whatsapp, blog_settings).
 *
 * Usage:  php database/make_current_template.php
 */

require_once dirname(__DIR__) . '/config/config.php';

$autoload = APPROOT . '/vendor/autoload.php';
if (file_exists($autoload)) {
    require_once $autoload;
} else {
    spl_autoload_register(function ($className) {
        $file = APPROOT . '/' . str_replace(['App\\', '\\'], ['app/', '/'], $className) . '.php';
        if (file_exists($file)) require_once $file;
    });
}
require_once APPROOT . '/app/Core/helpers.php';

use App\Models\TemplatesModel;
use App\Services\TemplateExporter;

$templates = new TemplatesModel();

$name = 'Diseño actual — ' . SITENAME;
$slug = 'diseno-actual-' . date('Ymd-His');

$scope = [
    'pages'          => true,
    'sections'       => true,
    'blog_settings'  => true,
    'branding'       => true,
    'custom_icons'   => true,
    'nav_menus'      => true,
    'settings_other' => true,
];

try {
    if ($templates->count() >= TemplatesModel::MAX_TEMPLATES) {
        fwrite(STDERR, "✗ Se alcanzó el máximo de " . TemplatesModel::MAX_TEMPLATES . " plantillas.\n");
        exit(1);
    }

    $exporter = new TemplateExporter();
    $zipPath = $exporter->export([
        'name'        => $name,
        'slug'        => $slug,
        'description' => 'Captura completa del diseño actual del sitio (páginas, secciones, identidad visual, menús y ajustes de diseño), generada automáticamente.',
        'author'      => 'Sistema',
        'version'     => '1.0.0',
        'scope'       => $scope,
        'cms_version' => defined('CMS_VERSION') ? CMS_VERSION : '1.0.0',
    ]);

    $manifestPath = dirname($zipPath) . '/' . $slug . '/template.json';
    $manifest = json_decode((string) file_get_contents($manifestPath), true);
    $folder = dirname($zipPath) . '/' . $slug;

    $id = $templates->create((array) $manifest, $folder);

    echo "✓ Plantilla creada y registrada en el CMS.\n";
    echo "  ID:    {$id}\n";
    echo "  Nombre: {$name}\n";
    echo "  Slug:  {$slug}\n";
    echo "  ZIP:   {$zipPath}\n";
    echo "  Secciones incluidas: " . implode(', ', $manifest['section_types'] ?? []) . "\n";
    echo "  Verás la plantilla en: Plantillas de diseño (/admin/templates)\n";
} catch (\Throwable $e) {
    fwrite(STDERR, "✗ Error: " . $e->getMessage() . "\n");
    exit(1);
}
