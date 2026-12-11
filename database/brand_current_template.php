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
 * One-off: rename the "Diseño actual" template to "Nissan 350 Z" and attach a
 * generated thumbnail/preview (screenshot.png) built from the site's brand
 * colors — a browser-style mockup, since no live screenshotter is available.
 *
 * Steps: render PNG → drop into the template folder → update template.json →
 * re-zip the folder → update the templates DB row (name + screenshot).
 *
 * Usage:  php database/brand_current_template.php
 */

require_once dirname(__DIR__) . '/config/config.php';

$pdo = new PDO(
    'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET,
    DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$NEW_NAME = 'Nissan 350 Z';

// ── Locate the target template (the auto-saved "Diseño actual"). ────────────
$row = $pdo->query(
    "SELECT id, slug, folder_path FROM templates
     WHERE name LIKE 'Diseño actual%' ORDER BY id DESC LIMIT 1"
)->fetch(PDO::FETCH_ASSOC);

if (!$row) { fwrite(STDERR, "✗ No se encontró la plantilla 'Diseño actual'.\n"); exit(1); }

$slug   = $row['slug'];
$folder = APPROOT . '/storage/templates/' . $slug;
if (!is_dir($folder)) { fwrite(STDERR, "✗ Carpeta no encontrada: {$folder}\n"); exit(1); }

// ── Brand palette (fallbacks if missing). ───────────────────────────────────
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
$cHeading = $hex('text_heading','#021f45');

// ── Render a 1200×675 browser mockup. ───────────────────────────────────────
$W = 1200; $H = 675;
$im = imagecreatetruecolor($W, $H);
$alloc = fn(array $c) => imagecolorallocate($im, $c[0], $c[1], $c[2]);

$white   = imagecolorallocate($im, 255, 255, 255);
$chrome  = imagecolorallocate($im, 24, 28, 38);
$dot     = imagecolorallocate($im, 90, 96, 110);

imagefilledrectangle($im, 0, 0, $W, $H, $alloc($cSection));

// Browser chrome bar.
imagefilledrectangle($im, 0, 0, $W, 54, $chrome);
foreach ([28, 52, 76] as $i => $x) {
    imagefilledellipse($im, $x, 27, 14, 14, $dot);
}
imagefilledrectangle($im, 110, 17, 720, 37, imagecolorallocate($im, 44, 50, 64));

// Hero band.
imagefilledrectangle($im, 0, 54, $W, 300, $alloc($cPrimary));
imagefilledrectangle($im, 80, 120, 520, 150, $alloc($cAccent));   // headline bar
imagefilledrectangle($im, 80, 170, 700, 188, imagecolorallocatealpha($im, 255, 255, 255, 40));
imagefilledrectangle($im, 80, 200, 620, 216, imagecolorallocatealpha($im, 255, 255, 255, 70));
imagefilledrectangle($im, 80, 244, 250, 282, $alloc($cAccent));   // CTA button

// Three cards row.
$cardY = 350; $cardH = 170; $gap = 40; $cardW = ($W - 80 * 2 - $gap * 2) / 3;
for ($i = 0; $i < 3; $i++) {
    $x = 80 + $i * ($cardW + $gap);
    imagefilledrectangle($im, (int) $x, $cardY, (int) ($x + $cardW), $cardY + $cardH, $alloc($cCard));
    imagefilledrectangle($im, (int) $x + 20, $cardY + 24, (int) $x + 70, $cardY + 74, $alloc($cAccent));
}

// Footer band.
imagefilledrectangle($im, 0, $H - 70, $W, $H, $alloc($cFooter));

// ── Title + subtitle (built-in font scaled up via resample for legibility). ─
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

// Pill behind the title for contrast over the hero.
imagefilledrectangle($im, 80, 70, 470, 110, imagecolorallocatealpha($im, 2, 31, 69, 35));
$drawScaledText('NISSAN 350 Z', 96, 78, 3, [255, 255, 255]);
$drawScaledText('Plantilla de diseno - Eolo Web CMS', 84, $H - 50, 2, [226, 232, 240]);

$shotPath = $folder . '/screenshot.png';
imagepng($im, $shotPath);
imagedestroy($im);

// ── Update manifest. ────────────────────────────────────────────────────────
$manifestPath = $folder . '/template.json';
$manifest = json_decode((string) file_get_contents($manifestPath), true) ?: [];
$manifest['name']       = $NEW_NAME;
$manifest['screenshot'] = 'screenshot.png';
file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

// ── Re-zip the folder so downloads carry the screenshot + new name. ─────────
$zipPath = APPROOT . '/storage/templates/' . $slug . '.zip';
if (file_exists($zipPath)) unlink($zipPath);
$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "✗ No se pudo regenerar el ZIP.\n"); exit(1);
}
$it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::LEAVES_ONLY
);
foreach ($it as $file) {
    if (!$file->isFile()) continue;
    $rel = ltrim(str_replace($folder, '', $file->getPathname()), '/\\');
    $zip->addFile($file->getPathname(), $rel);
}
$zip->close();

// ── Update DB row (name + screenshot). ──────────────────────────────────────
$stmt = $pdo->prepare("UPDATE templates SET name = :n, screenshot = :s WHERE id = :id");
$stmt->execute([':n' => $NEW_NAME, ':s' => 'screenshot.png', ':id' => (int) $row['id']]);

echo "✓ Plantilla actualizada.\n";
echo "  Nombre: {$NEW_NAME}\n";
echo "  Slug:   {$slug}\n";
echo "  Miniatura: {$shotPath} (" . round(filesize($shotPath) / 1024, 1) . " KB)\n";
echo "  Vista previa: " . URLROOT . "/admin/templates/screenshot/{$slug}\n";
