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
 * One-off: refresh the "Nissan 350 Z" design template with the CURRENT site
 * design, replacing the older capture in place.
 *
 * Re-runs TemplateExporter over the live site (pages, sections — including the
 * new cinematic_hero — branding, menus, icons, design settings), regenerates the
 * brand-mockup screenshot, re-zips the folder, and UPDATES the existing
 * templates row (same id/slug/name) instead of creating a new one.
 *
 * Usage:  php database/refresh_nissan_350z_template.php
 */

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Services\TemplateExporter;

$NAME = 'Nissan 350 Z';

$pdo = new PDO(
    'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET,
    DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

// ── Locate the target template row. ─────────────────────────────────────────
$row = $pdo->query(
    "SELECT id, slug, author FROM templates WHERE name = " . $pdo->quote($NAME) . " ORDER BY id ASC LIMIT 1"
)->fetch(PDO::FETCH_ASSOC);

if (!$row) { fwrite(STDERR, "✗ No se encontró la plantilla '{$NAME}'.\n"); exit(1); }

$id   = (int) $row['id'];
$slug = $row['slug'];

// ── Render the brand-mockup screenshot (1200×675), same style as the original. ─
$colors = [];
$raw = $pdo->query("SELECT value FROM settings WHERE `key`='brand_colors'")->fetchColumn();
if ($raw) $colors = json_decode((string) $raw, true) ?: [];

$hex = function (string $key, string $fb) use ($colors): array {
    $h = ltrim((string) ($colors[$key] ?? $fb), '#');
    if (strlen($h) === 3) $h = $h[0].$h[0].$h[1].$h[1].$h[2].$h[2];
    if (!preg_match('/^[0-9A-Fa-f]{6}$/', $h)) $h = ltrim($fb, '#');
    return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))];
};

$cPrimary = $hex('primary',     '#2676ed');
$cSection = $hex('bg_section',  '#dde1ee');
$cCard    = $hex('bg_card',     '#555862');
$cAccent  = $hex('accent',      '#acd7ec');
$cFooter  = $hex('footer_bg',   '#11141d');

$W = 1200; $H = 675;
$im = imagecreatetruecolor($W, $H);
$alloc = fn(array $c) => imagecolorallocate($im, $c[0], $c[1], $c[2]);
$chrome = imagecolorallocate($im, 24, 28, 38);
$dot    = imagecolorallocate($im, 90, 96, 110);

imagefilledrectangle($im, 0, 0, $W, $H, $alloc($cSection));
imagefilledrectangle($im, 0, 0, $W, 54, $chrome);
foreach ([28, 52, 76] as $x) imagefilledellipse($im, $x, 27, 14, 14, $dot);
imagefilledrectangle($im, 110, 17, 720, 37, imagecolorallocate($im, 44, 50, 64));

imagefilledrectangle($im, 0, 54, $W, 300, $alloc($cPrimary));
imagefilledrectangle($im, 80, 120, 520, 150, $alloc($cAccent));
imagefilledrectangle($im, 80, 170, 700, 188, imagecolorallocatealpha($im, 255, 255, 255, 40));
imagefilledrectangle($im, 80, 200, 620, 216, imagecolorallocatealpha($im, 255, 255, 255, 70));
imagefilledrectangle($im, 80, 244, 250, 282, $alloc($cAccent));

$cardY = 350; $cardH = 170; $gap = 40; $cardW = ($W - 80 * 2 - $gap * 2) / 3;
for ($i = 0; $i < 3; $i++) {
    $x = 80 + $i * ($cardW + $gap);
    imagefilledrectangle($im, (int) $x, $cardY, (int) ($x + $cardW), $cardY + $cardH, $alloc($cCard));
    imagefilledrectangle($im, (int) $x + 20, $cardY + 24, (int) $x + 70, $cardY + 74, $alloc($cAccent));
}
imagefilledrectangle($im, 0, $H - 70, $W, $H, $alloc($cFooter));

$drawScaledText = function (string $text, int $destX, int $destY, int $scale, array $rgb) use ($im) {
    $f = 5; $tw = imagefontwidth($f) * strlen($text); $th = imagefontheight($f);
    $layer = imagecreatetruecolor($tw, $th);
    $bg = imagecolorallocate($layer, 0, 0, 0);
    imagecolortransparent($layer, $bg);
    imagefilledrectangle($layer, 0, 0, $tw, $th, $bg);
    $col = imagecolorallocate($layer, $rgb[0], $rgb[1], $rgb[2]);
    imagestring($layer, $f, 0, 0, $text, $col);
    imagecopyresized($im, $layer, $destX, $destY, 0, 0, $tw * $scale, $th * $scale, $tw, $th);
    imagedestroy($layer);
};
imagefilledrectangle($im, 80, 70, 470, 110, imagecolorallocatealpha($im, 2, 31, 69, 35));
$drawScaledText('NISSAN 350 Z', 96, 78, 3, [255, 255, 255]);
$drawScaledText('Plantilla de diseno - Eolo Web CMS', 84, $H - 50, 2, [226, 232, 240]);

$shotTmp = sys_get_temp_dir() . '/nissan-350z-shot-' . bin2hex(random_bytes(4)) . '.png';
imagepng($im, $shotTmp);
imagedestroy($im);

// ── Re-export the current site over the same slug (full scope). ─────────────
$scope = [
    'pages'          => true,
    'sections'       => true,
    'blog_settings'  => true,
    'branding'       => true,
    'custom_icons'   => true,
    'nav_menus'      => true,
    'settings_other' => true,
];

$exporter = new TemplateExporter();
$zipPath = $exporter->export([
    'name'        => $NAME,
    'slug'        => $slug,
    'description' => 'Captura completa del diseño actual del sitio (páginas, secciones, identidad visual, menús y ajustes de diseño), actualizada con las últimas mejoras del frontend.',
    'author'      => (string) ($row['author'] ?: 'Sistema'),
    'version'     => '1.1.0',
    'scope'       => $scope,
    'screenshot'  => $shotTmp,
    'cms_version' => defined('APP_VERSION') ? APP_VERSION : '1.0.0',
]);
@unlink($shotTmp);

// ── Read back the fresh manifest and UPDATE the existing row. ───────────────
$folder   = APPROOT . '/storage/templates/' . $slug;
$manifest = json_decode((string) file_get_contents($folder . '/template.json'), true) ?: [];

$stmt = $pdo->prepare(
    "UPDATE templates SET
        name           = :name,
        description    = :desc,
        author         = :author,
        version        = :version,
        min_cms_version= :mcv,
        schema_version = :sv,
        section_types  = :st,
        scope          = :scope,
        folder_path    = :folder,
        screenshot     = :shot
     WHERE id = :id"
);
$stmt->execute([
    ':name'   => $manifest['name'] ?? $NAME,
    ':desc'   => $manifest['description'] ?? '',
    ':author' => $manifest['author'] ?? 'Sistema',
    ':version'=> $manifest['version'] ?? '1.1.0',
    ':mcv'    => $manifest['min_cms_version'] ?? '1.0.0',
    ':sv'     => $manifest['schema_version'] ?? null,
    ':st'     => isset($manifest['section_types']) ? json_encode($manifest['section_types']) : null,
    ':scope'  => isset($manifest['scope']) ? json_encode($manifest['scope']) : null,
    ':folder' => $folder,
    ':shot'   => $manifest['screenshot'] ?? 'screenshot.png',
    ':id'     => $id,
]);

echo "✓ Plantilla '{$NAME}' actualizada con el diseño actual.\n";
echo "  Slug:          {$slug}\n";
echo "  Tipos sección: " . implode(', ', $manifest['section_types'] ?? []) . "\n";
echo "  ZIP:           {$zipPath} (" . round(filesize($zipPath) / 1024, 1) . " KB)\n";
echo "  Miniatura:     {$folder}/screenshot.png\n";
echo "  Vista previa:  " . URLROOT . "/admin/templates/screenshot/{$slug}\n";
