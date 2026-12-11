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
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Models\TemplatesModel;
use App\Services\TemplateExporter;
use App\Services\TemplateInstaller;
use App\Services\TemplateValidator;

/**
 * Admin endpoints for the Templates ("Plantillas") subsystem.
 *
 * Routes (see index.php):
 *   GET  /admin/templates                           — list / cards
 *   POST /admin/templates/save-current              — export current state → ZIP
 *   POST /admin/templates/upload                    — accept ZIP upload
 *   POST /admin/templates/preview/:slug             — dry-run (no writes)
 *   POST /admin/templates/install/:slug             — apply template
 *   POST /admin/templates/delete/:slug              — remove from registry + disk
 *   GET  /admin/templates/download/:slug            — download the ZIP
 *   POST /admin/templates/restore-pre-install/:id   — undo last install
 *
 * Permissions:
 *   - All endpoints require CLIENT_ADMIN at minimum (BaseAdminController +
 *     `requireRole`). The install/restore flows are gated to SUPER_ADMIN
 *     since they overwrite design state for the entire site.
 */
class TemplatesController extends BaseAdminController
{
    private TemplatesModel $templates;

    public function __construct()
    {
        parent::__construct();
        $this->templates = new TemplatesModel();
        $this->requireRole('CLIENT_ADMIN');
    }

    // ─── Index ──────────────────────────────────────────────────────────────

    public function index()
    {
        $items = $this->templates->listAll();
        // Augment with disk usage so the budget warning is meaningful.
        foreach ($items as $t) {
            $t->size_bytes = is_dir($t->folder_path)
                ? self::dirSize($t->folder_path) : 0;
            $t->size_mb = round($t->size_bytes / 1024 / 1024, 2);
        }
        $totalBytes = array_sum(array_map(fn($t) => (int) $t->size_bytes, $items));
        $countNear  = count($items) >= TemplatesModel::MAX_TEMPLATES;
        $sizeNear   = $totalBytes >= TemplatesModel::STORAGE_WARN_BYTES;

        $this->twig('admin/templates/index', $this->adminLayoutData([
            'active_key'      => 'templates',
            'title'           => 'Plantillas',
            'templates'       => $items,
            'count'           => count($items),
            'max_templates'   => TemplatesModel::MAX_TEMPLATES,
            'total_size_mb'   => round($totalBytes / 1024 / 1024, 2),
            'storage_warn_mb' => round(TemplatesModel::STORAGE_WARN_BYTES / 1024 / 1024, 0),
            'near_count_cap'  => $countNear,
            'near_size_cap'   => $sizeNear,
            'flash'           => $this->flash(),
            // Surfaced to the help modal so the section-types whitelist
            // and design-settings list never drift from the validator.
            'known_section_types'    => \App\Core\SectionSchema::knownTypes(),
            'design_settings_keys'   => \App\Services\TemplateExporter::DESIGN_SETTINGS_KEYS,
        ]));
    }

    // ─── Save current state ────────────────────────────────────────────────

    public function saveCurrent()
    {
        $this->requirePost();
        if ($this->templates->count() >= TemplatesModel::MAX_TEMPLATES) {
            $this->redirectFlash('error', 'Has alcanzado el máximo de ' . TemplatesModel::MAX_TEMPLATES . ' plantillas.');
        }

        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name === '') $this->redirectFlash('error', 'El nombre es obligatorio.');
        $slugRaw = trim((string) ($_POST['slug'] ?? '')) ?: $name;
        $slug = TemplateValidator::slugify($slugRaw);

        // Dedupe slug.
        $base = $slug; $i = 2;
        while ($this->templates->findBySlug($slug)) {
            $slug = $base . '-' . $i++;
            if ($i > 1000) $this->redirectFlash('error', 'No se pudo generar un slug único.');
        }

        $scope = [
            'pages'          => true,
            'sections'       => true,
            'blog_settings'  => !empty($_POST['scope_blog_settings']),
            'branding'       => !empty($_POST['scope_branding']),
            'custom_icons'   => !empty($_POST['scope_custom_icons']),
            'nav_menus'      => !empty($_POST['scope_nav_menus']),
            'settings_other' => !empty($_POST['scope_settings_other']),
        ];

        // Optional screenshot (thumbnail + visual preview). Re-encoded to PNG
        // so the manifest's screenshot.png convention always holds, whatever
        // the user uploaded (jpg/webp/png).
        $screenshotPath = $this->ingestUploadedScreenshot();

        try {
            $exporter = new TemplateExporter();
            $zipPath = $exporter->export([
                'name'        => $name,
                'slug'        => $slug,
                'description' => (string) ($_POST['description'] ?? ''),
                'author'      => (string) ($_SESSION['user_name'] ?? ''),
                'version'     => (string) ($_POST['version'] ?? '1.0.0'),
                'scope'       => $scope,
                'screenshot'  => $screenshotPath,
                'cms_version' => defined('APP_VERSION') ? APP_VERSION : '1.0.0',
            ]);
            if ($screenshotPath && is_file($screenshotPath)) @unlink($screenshotPath);

            // Register in DB so the index lists it.
            $manifest = json_decode((string) file_get_contents(dirname($zipPath) . '/' . $slug . '/template.json'), true);
            $folder = dirname($zipPath) . '/' . $slug;
            $this->templates->create((array) $manifest, $folder);

            $this->auditModel->log($_SESSION['user_id'] ?? null, 'TEMPLATE_SAVE_CURRENT', 'templates', null, ['slug' => $slug]);
            $this->redirectFlash('success', 'Plantilla "' . $name . '" guardada correctamente.');
        } catch (\Throwable $e) {
            $this->redirectFlash('error', 'Error al guardar: ' . $e->getMessage());
        }
    }

    // ─── Upload ────────────────────────────────────────────────────────────

    public function upload()
    {
        $this->requirePost();
        if ($this->templates->count() >= TemplatesModel::MAX_TEMPLATES) {
            $this->redirectFlash('error', 'Has alcanzado el máximo de ' . TemplatesModel::MAX_TEMPLATES . ' plantillas.');
        }
        if (empty($_FILES['template_zip']) || ($_FILES['template_zip']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->redirectFlash('error', 'No se recibió el archivo ZIP.');
        }
        $tmp = $_FILES['template_zip']['tmp_name'];

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $tmp) : false;
        if ($finfo) finfo_close($finfo);
        if (!in_array($mime, ['application/zip', 'application/x-zip-compressed', 'multipart/x-zip'], true)) {
            $this->redirectFlash('error', 'El archivo no es un ZIP válido (' . $mime . ').');
        }

        // Extract to staging just to read the manifest, then move the ZIP
        // contents to storage/templates/{slug}.
        $stagingRoot = APPROOT . '/storage/cache/template-staging';
        if (!is_dir($stagingRoot)) mkdir($stagingRoot, 0775, true);
        $stage = $stagingRoot . '/' . bin2hex(random_bytes(6));
        mkdir($stage, 0775, true);

        try {
            $zip = new \ZipArchive();
            if ($zip->open($tmp) !== true) {
                throw new \RuntimeException('No se pudo abrir el ZIP.');
            }
            $slipErrs = TemplateValidator::auditZipEntries($zip, $stage);
            if ($slipErrs) {
                $zip->close();
                throw new \RuntimeException('ZIP rechazado: ' . implode(', ', array_slice($slipErrs, 0, 3)));
            }
            $extracted = $zip->extractTo($stage);
            $zip->close();
            if (!$extracted) throw new \RuntimeException('Falló la extracción del ZIP.');

            $manifestPath = $stage . '/template.json';
            if (!is_file($manifestPath)) throw new \RuntimeException('template.json no encontrado en el ZIP.');
            $manifest = json_decode((string) file_get_contents($manifestPath), true);
            $errs = TemplateValidator::validateManifest($manifest);
            if ($errs) throw new \RuntimeException('Manifest inválido: ' . implode(', ', $errs));

            $slug = (string) $manifest['slug'];
            // Slug conflict → suffix.
            if ($this->templates->findBySlug($slug)) {
                $base = $slug; $i = 2;
                while ($this->templates->findBySlug($slug)) {
                    $slug = $base . '-' . $i++;
                    if ($i > 1000) throw new \RuntimeException('No se pudo generar slug único.');
                }
                $manifest['slug'] = $slug;
                file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            }

            $finalDir = APPROOT . '/storage/templates/' . $slug;
            if (is_dir($finalDir)) TemplateInstaller::rrmdir($finalDir);
            if (!rename($stage, $finalDir)) {
                throw new \RuntimeException('No se pudo mover la plantilla a su directorio final.');
            }

            // Repack to keep a copy of the ZIP next to the dir.
            $newZip = APPROOT . '/storage/templates/' . $slug . '.zip';
            move_uploaded_file($tmp, $newZip);

            $this->templates->create($manifest, $finalDir);
            $this->auditModel->log($_SESSION['user_id'] ?? null, 'TEMPLATE_UPLOAD', 'templates', null, ['slug' => $slug]);
            $this->redirectFlash('success', 'Plantilla "' . $manifest['name'] . '" subida.');
        } catch (\Throwable $e) {
            if (is_dir($stage)) TemplateInstaller::rrmdir($stage);
            $this->redirectFlash('error', 'Error al subir: ' . $e->getMessage());
        }
    }

    // ─── Preview (dry-run) ─────────────────────────────────────────────────

    public function preview($slug)
    {
        $this->requirePost();
        $tpl = $this->templates->findBySlug((string) $slug);
        if (!$tpl) $this->jsonError(404, 'Plantilla no encontrada.');

        $zipPath = APPROOT . '/storage/templates/' . $slug . '.zip';
        if (!is_file($zipPath)) $this->jsonError(404, 'ZIP de la plantilla no encontrado.');

        try {
            $installer = new TemplateInstaller();
            $result = $installer->dryRun($zipPath);
            header('Content-Type: application/json');
            echo json_encode($result);
            exit;
        } catch (\Throwable $e) {
            $this->jsonError(500, $e->getMessage());
        }
    }

    // ─── Install ───────────────────────────────────────────────────────────

    public function install($slug)
    {
        $this->requirePost();
        $this->requireRole('SUPER_ADMIN');
        $tpl = $this->templates->findBySlug((string) $slug);
        if (!$tpl) $this->redirectFlash('error', 'Plantilla no encontrada.');

        $zipPath = APPROOT . '/storage/templates/' . $slug . '.zip';
        if (!is_file($zipPath)) $this->redirectFlash('error', 'ZIP no encontrado en disco.');

        try {
            $installer = new TemplateInstaller();
            $result = $installer->install($zipPath);
            $this->templates->markInstalled((int) $tpl->id);
            $this->auditModel->log($_SESSION['user_id'] ?? null, 'TEMPLATE_INSTALL', 'templates', (int) $tpl->id, $result);
            $msg = sprintf(
                'Plantilla "%s" aplicada. Páginas:%d, secciones:%d, medios:%d. Backup: %s',
                $tpl->name,
                $result['inserted']['pages']    ?? 0,
                $result['inserted']['sections'] ?? 0,
                $result['inserted']['media']    ?? 0,
                $result['backup_id'] ?? '—'
            );
            $this->redirectFlash('success', $msg, $result['backup_id'] ?? null);
        } catch (\Throwable $e) {
            $this->redirectFlash('error', 'Falló la instalación: ' . $e->getMessage());
        }
    }

    // ─── Delete ────────────────────────────────────────────────────────────

    public function delete($slug)
    {
        $this->requirePost();
        $tpl = $this->templates->findBySlug((string) $slug);
        if (!$tpl) $this->redirectFlash('error', 'Plantilla no encontrada.');

        // Validate slug shape one more time before unlinking.
        if (!TemplateValidator::isValidSlug($slug)) {
            $this->redirectFlash('error', 'Slug inválido.');
        }

        $dir = APPROOT . '/storage/templates/' . $slug;
        $zip = APPROOT . '/storage/templates/' . $slug . '.zip';

        if (is_dir($dir)) TemplateInstaller::rrmdir($dir);
        if (is_file($zip)) unlink($zip);
        $this->templates->delete((int) $tpl->id);
        $this->auditModel->log($_SESSION['user_id'] ?? null, 'TEMPLATE_DELETE', 'templates', (int) $tpl->id, ['slug' => $slug]);
        $this->redirectFlash('success', 'Plantilla eliminada.');
    }

    // ─── Download ──────────────────────────────────────────────────────────

    public function download($slug)
    {
        if (!TemplateValidator::isValidSlug((string) $slug)) {
            http_response_code(400); die('Slug inválido.');
        }
        $zipPath = APPROOT . '/storage/templates/' . $slug . '.zip';
        $base = realpath(APPROOT . '/storage/templates');
        $real = realpath($zipPath);
        if (!$base || !$real || strpos($real, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($real)) {
            http_response_code(404); die('Plantilla no encontrada.');
        }
        $this->auditModel->log($_SESSION['user_id'] ?? null, 'TEMPLATE_DOWNLOAD', 'templates', null, ['slug' => $slug]);
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . basename($real) . '"');
        header('Content-Length: ' . filesize($real));
        readfile($real);
        exit;
    }

    // ─── Screenshot (thumbnail + visual preview) ───────────────────────────

    /**
     * Stream a template's screenshot.png for the card thumbnail and the visual
     * preview lightbox. Path-validated against storage/templates like
     * download(), so a crafted slug can't escape the templates dir.
     */
    public function screenshot($slug)
    {
        if (!TemplateValidator::isValidSlug((string) $slug)) {
            http_response_code(400); die('Slug inválido.');
        }
        $base = realpath(APPROOT . '/storage/templates');
        $real = realpath(APPROOT . '/storage/templates/' . $slug . '/screenshot.png');
        if (!$base || !$real || strpos($real, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($real)) {
            http_response_code(404); die('Sin captura.');
        }
        header('Content-Type: image/png');
        header('Content-Length: ' . filesize($real));
        header('Cache-Control: private, max-age=3600');
        readfile($real);
        exit;
    }

    /**
     * Validate and normalise an uploaded screenshot into a temp PNG, returning
     * its path (or null when no/invalid file was sent). Re-encoding guarantees
     * the file truly is an image and matches the screenshot.png convention.
     */
    private function ingestUploadedScreenshot(): ?string
    {
        $f = $_FILES['screenshot'] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($f['tmp_name'])) {
            return null;
        }
        if (($f['size'] ?? 0) > 5 * 1024 * 1024) {
            return null; // cap at 5 MB; silently skip oversized uploads
        }

        $info = @getimagesize($f['tmp_name']);
        if (!$info) return null;

        $src = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($f['tmp_name']),
            IMAGETYPE_PNG  => @imagecreatefrompng($f['tmp_name']),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($f['tmp_name']) : false,
            IMAGETYPE_GIF  => @imagecreatefromgif($f['tmp_name']),
            default        => false,
        };
        if (!$src) return null;

        $tmp = sys_get_temp_dir() . '/eolo-tpl-shot-' . bin2hex(random_bytes(4)) . '.png';
        imagepng($src, $tmp);
        imagedestroy($src);
        return is_file($tmp) ? $tmp : null;
    }

    // ─── Plantilla de ejemplo (referencia para upload manual) ──────────────

    /**
     * Build a minimal, valid template ZIP on the fly so admins can use it as
     * a starting point for hand-authored uploads. Built in /tmp and streamed
     * back — never persisted to storage/templates/.
     *
     * The ZIP contains:
     *   - template.json  (every documented field demonstrated)
     *   - database.json  (1 page + 1 hero section, no media)
     *   - README.txt     (quick orientation)
     */
    public function downloadExample()
    {
        $database = [
            'pages' => [[
                'id' => 1,
                'title' => 'Página de ejemplo',
                'slug' => 'ejemplo',
                'status' => 'PUBLISHED',
                'layout' => 'default',
                'meta_title' => 'Ejemplo',
                'meta_desc' => 'Demo de cómo se ve una plantilla portable.',
                'publish_at' => null,
                'unpublish_at' => null,
                'created_at' => date('Y-m-d H:i:s'),
            ]],
            'sections' => [[
                'id' => 1,
                'page_id' => 1,
                'title' => 'Hero principal',
                'type' => 'hero',
                'sort_order' => 0,
                'is_enabled' => 1,
                'settings_json' => json_encode(['align' => 'center', 'padding' => 'lg']),
                'content_json' => json_encode([
                    'title' => 'Bienvenido a Eolo Web',
                    'subtitle' => 'Esta sección es solo un ejemplo. Edítala desde el panel.',
                    'cta_label' => 'Empezar',
                    'cta_url' => '/contacto',
                ]),
            ]],
            'media' => [],
            'custom_icons' => [],
            'nav_menus' => [],
            'settings' => [
                'brand_colors' => json_encode([
                    'primary' => '#1e293b',
                    'accent'  => '#d4752f',
                ]),
            ],
        ];

        $databaseJson = (string) json_encode($database, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $manifest = [
            'name'             => 'Plantilla de ejemplo',
            'slug'             => 'ejemplo-eolo',
            'description'      => 'Plantilla mínima de referencia. Reemplaza los contenidos por los tuyos.',
            'author'           => 'Eolo Web',
            'version'          => '1.0.0',
            'min_cms_version'  => '1.0.0',
            'schema_version'   => '20260604.0',
            'section_types'    => ['hero'],
            'scope'            => [
                'pages'          => true,
                'sections'       => true,
                'blog_settings'  => false,
                'branding'       => true,
                'custom_icons'   => false,
                'nav_menus'      => false,
                'settings_other' => false,
            ],
            'database_sha256'  => TemplateValidator::sha256($databaseJson),
            'created_at'       => date('c'),
        ];

        $readme = "Plantilla de ejemplo — Eolo Web CMS\n"
                . "=====================================\n\n"
                . "Esta plantilla contiene:\n"
                . "  - 1 página (slug: ejemplo, estado: PUBLISHED)\n"
                . "  - 1 sección tipo 'hero' con título, subtítulo y CTA\n"
                . "  - 1 ajuste de identidad visual (brand_colors)\n\n"
                . "Para crear tu propia plantilla a partir de ésta:\n"
                . "  1. Edita template.json — cambia name, slug, description.\n"
                . "  2. Edita database.json — añade tus pages/sections/media.\n"
                . "  3. Recalcula database_sha256: sha256(file_get_contents('database.json')).\n"
                . "  4. Vuelve a empaquetar como ZIP (sin paths relativos: '../').\n"
                . "  5. Súbela desde /admin/templates.\n\n"
                . "Ver guía completa en el botón 'Ver guía completa' de la pantalla de Plantillas.\n";

        // Build the ZIP in /tmp so a failure mid-build never leaves trash in
        // storage/templates/.
        $tmpZip = sys_get_temp_dir() . '/eolo-tpl-example-' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new \ZipArchive();
        if ($zip->open($tmpZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            http_response_code(500); die('No se pudo generar el ZIP de ejemplo.');
        }
        $zip->addFromString('template.json', (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $zip->addFromString('database.json', $databaseJson);
        $zip->addFromString('README.txt', $readme);
        $zip->close();

        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="eolo-template-ejemplo.zip"');
        header('Content-Length: ' . filesize($tmpZip));
        readfile($tmpZip);
        @unlink($tmpZip);
        exit;
    }

    // ─── Restore pre-install backup ────────────────────────────────────────

    public function restorePreInstall($backupId)
    {
        $this->requirePost();
        $this->requireRole('SUPER_ADMIN');
        try {
            $installer = new TemplateInstaller();
            $installer->restorePreInstallBackup((string) $backupId);
            $this->auditModel->log($_SESSION['user_id'] ?? null, 'TEMPLATE_RESTORE_BACKUP', 'templates', null, ['backup' => $backupId]);
            $this->redirectFlash('success', 'Estado restaurado al pre-instalación (' . $backupId . ').');
        } catch (\Throwable $e) {
            $this->redirectFlash('error', 'No se pudo restaurar: ' . $e->getMessage());
        }
    }

    // ─── Helpers ───────────────────────────────────────────────────────────

    /**
     * Redirect back to the index with a flash message in the query string.
     * Includes the optional backup id so the success notice can offer an
     * "undo this install" button.
     */
    private function redirectFlash(string $kind, string $msg, ?string $backupId = null): void
    {
        $params = ['flash_kind' => $kind, 'flash_msg' => $msg];
        if ($backupId) $params['backup'] = $backupId;
        header('Location: ' . URLROOT . '/admin/templates?' . http_build_query($params));
        exit;
    }

    private function flash(): ?array
    {
        $kind = $_GET['flash_kind'] ?? null;
        if (!$kind) return null;
        return [
            'kind'   => in_array($kind, ['success', 'error', 'warning'], true) ? $kind : 'info',
            'msg'    => (string) ($_GET['flash_msg'] ?? ''),
            'backup' => (string) ($_GET['backup']    ?? ''),
        ];
    }

    private function jsonError(int $status, string $msg): void
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => $msg]);
        exit;
    }

    private static function dirSize(string $dir): int
    {
        if (!is_dir($dir)) return 0;
        $size = 0;
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $f) {
            /** @var \SplFileInfo $f */
            if ($f->isFile()) $size += $f->getSize();
        }
        return $size;
    }
}
