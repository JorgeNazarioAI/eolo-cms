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

use App\Core\Sanitizer\SvgSanitizer;
use App\Models\MediaModel;

class MediaController extends BaseAdminController
{
    private $mediaModel;

    /** Upload size caps in bytes — per kind. */
    private const MAX_IMAGE_BYTES = 5 * 1024 * 1024;   // 5 MB
    private const MAX_ICON_SVG_BYTES = 100 * 1024;     // 100 KB
    private const MAX_ICON_RASTER_BYTES = 50 * 1024;   // 50 KB
    private const MAX_VIDEO_BYTES = 100 * 1024 * 1024;  // 100 MB (transcoded down by FFmpeg worker)

    public function __construct()
    {
        parent::__construct();
        $this->mediaModel = new MediaModel();
    }

    public function index()
    {
        $search    = (string) ($_GET['search'] ?? '');
        $folder_id = $_GET['folder'] ?? null;

        // 'all' so the library shows icons too (with a badge); generic pickers
        // (mediaModal in the page editor) call MediaModel::getAll() with the
        // default 'image' filter — icons stay invisible there.
        if ($search !== '') {
            $files = $this->mediaModel->getAll(null, 'all') ?: [];
            $needle = strtolower($search);
            $files = array_filter($files, static fn ($f) => isset($f->title) && str_contains(strtolower($f->title), $needle));
        } else {
            $files = $this->mediaModel->getAll($folder_id ?: 'root', 'all') ?: [];
        }

        // Precompute presentation fields so Twig stays simple.
        $usage = $this->mediaUsage($files);
        foreach ($files as $f) {
            $f->is_image    = isset($f->mime) && str_contains((string) $f->mime, 'image');
            $f->is_video    = isset($f->mime) && str_contains((string) $f->mime, 'video');
            $f->preview_url = !empty($f->thumb_url) ? $f->thumb_url : ($f->url ?? '');
            $f->size_kb     = (int) round(((int) ($f->size ?? 0)) / 1024);
            $f->is_icon     = (string) ($f->kind ?? 'image') === 'icon';
            $f->is_processing = (string) ($f->processing_status ?? 'completed') === 'processing';
            $f->is_failed     = (string) ($f->processing_status ?? 'completed') === 'failed';
            $f->usage         = $usage[(int) $f->id] ?? [];
            $f->usage_unknown = $usage === null;
            $f->usage_count   = count($f->usage);
            $f->usage_blocks_trash = (bool) $this->referencesBlockingTrash($f->usage);
            $f->dimensions    = '';
            if ($f->is_image && !empty($f->file_path) && is_file($f->file_path)) {
                $size = @getimagesize($f->file_path);
                if ($size) $f->dimensions = $size[0] . ' × ' . $size[1] . ' px';
            }
        }

        $folders = $this->mediaModel->getFolders($folder_id && $folder_id !== 'root' ? (int) $folder_id : null) ?: [];

        $current_folder_obj = null;
        if ($folder_id && $folder_id !== 'root') {
            $current_folder_obj = $this->mediaModel->getFolder($folder_id);
        }

        $uploadError = $_SESSION['media_upload_error'] ?? '';
        unset($_SESSION['media_upload_error']);

        $this->twig('admin/media/index', $this->adminLayoutData([
            'active_key'         => 'media',
            'title'              => 'Biblioteca de Medios',
            'files'              => array_values($files),
            'folders'            => $folders,
            'search'             => $search,
            'current_folder'     => $folder_id,
            'current_folder_obj' => $current_folder_obj,
            'upload_error'       => $uploadError,
            'folder_trail'       => $this->mediaModel->folderTrail($current_folder_obj ? (int) $current_folder_obj->id : null),
            'folder_options'     => $this->mediaModel->allFolderOptions(),
        ]));
    }

    public function createFolder()
    {
        $this->requireRole('EDITOR');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $name = trim($_POST['name'] ?? 'Nueva Carpeta');
            $parent = $this->requestFolder($_POST['parent_id'] ?? null);
            if ($name === '' || mb_strlen($name) > 255) {
                $this->json(['status' => 'error', 'message' => 'Escribe un nombre de carpeta de hasta 255 caracteres.'], 422);
            }
            $this->mediaModel->createFolder($name, $parent);
            header('Location: ' . URLROOT . '/admin/media?' . ($parent ? 'folder=' . $parent . '&' : '') . 'folder_created=1');
            exit;
        }
    }

    public function deleteFolder($id)
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $this->mediaModel->deleteFolder($id);
        header('Location: ' . URLROOT . '/admin/media?folder_deleted=1');
        exit;
    }

    public function move()
    {
        $this->requireRole('EDITOR');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $file_id = $_POST['file_id'];
            $folder_id = $this->requestFolder($_POST['folder_id'] ?? null);
            $this->mediaModel->moveToFileFolder($file_id, $folder_id ?: 'root');
            header('Location: ' . URLROOT . '/admin/media?moved=1');
            exit;
        }
    }

    public function upload()
    {
        $this->requireRole('EDITOR');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        $folder = $this->requestFolder($_POST['folder_id'] ?? null);
        $returnUrl = URLROOT . '/admin/media' . ($folder ? '?folder=' . $folder : '');
        $file = $_FILES['file'] ?? [];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $message = match ($file['error'] ?? UPLOAD_ERR_NO_FILE) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'El archivo supera el límite de subida del sitio.',
                UPLOAD_ERR_NO_FILE => 'No se recibió ningún archivo. Comprueba el tamaño y vuelve a seleccionarlo.',
                default => 'La carga no se completó. Vuelve a seleccionar el archivo.',
            };
            if ($this->wantsJson()) $this->json(['status' => 'error', 'message' => $message], 422);
            $_SESSION['media_upload_error'] = $message;
            header('Location: ' . $returnUrl, true, 303);
            exit;
        }
        $alt  = trim($_POST['alt'] ?? '');
        $titleToken = trim($_POST['title'] ?? '');
        $title = $titleToken !== '' ? $titleToken : basename($file['name']);

        $result = $this->storeFile($file, 'image', [
            'title'     => $title,
            'alt'       => $alt,
            'folder_id' => $folder ?: null,
            'images_only' => !empty($_POST['images_only']),
        ]);

        if (!$result->ok) {
            if ($this->wantsJson()) $this->json(['status' => 'error', 'message' => $result->errorMessage], 422);
            $_SESSION['media_upload_error'] = $result->errorMessage;
            header('Location: ' . $returnUrl, true, 303);
            exit;
        }

        try {
            \App\Core\Apps\HookManager::instance()->doAction('media.uploaded', $result->mediaId, $result->relativeUrl);
        } catch (\Throwable $e) {
            app_log('[hooks] media.uploaded failed: ' . $e->getMessage());
        }

        $this->auditModel->log(
            $this->currentUser->id, 'UPLOAD_MEDIA', 'media', $result->mediaId,
            ['url' => $result->relativeUrl]
        );

        if ($this->wantsJson()) {
            $this->json(['status' => 'success', 'item' => $this->mediaModel->pickerItem($this->mediaModel->findById($result->mediaId))]);
        }
        header('Location: ' . $returnUrl . ($folder ? '&' : '?') . 'status=success', true, 303);
        exit;
    }

    /**
     * Reusable upload pipeline. Validates, sanitizes (SVG → SvgSanitizer),
     * moves to /uploads, generates thumbnail for raster images, and inserts
     * a row in `media` with the right `kind`. Returns a MediaStoreResult.
     *
     * Used by both upload() (legacy /admin/media UI) and CustomIconController
     * (icon library uploads). Pure return value — never echoes/dies/redirects.
     *
     * @param array  $file  $_FILES['…'] shape: name, type, tmp_name, error, size.
     * @param string $kind  'image' (default; visible in media library pickers)
     *                      | 'icon' (filtered out of pickers; badged in admin).
     * @param array  $opts  title, alt, folder_id, sanitize_current_color (bool).
     */
    public function storeFile(array $file, string $kind = 'image', array $opts = []): MediaStoreResult
    {
        if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])
            && !is_file($file['tmp_name'])) {
            return MediaStoreResult::fail('no_upload', 'El archivo no se recibió correctamente.');
        }
        if (!empty($file['error']) && $file['error'] !== UPLOAD_ERR_OK) {
            return MediaStoreResult::fail('upload_error', 'Error en la subida.', ['php_error' => $file['error']]);
        }

        // ── Sniff MIME (don't trust client-supplied type) ───────────────
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime  = $finfo ? finfo_file($finfo, $file['tmp_name']) : false;
        if ($finfo) finfo_close($finfo);
        if (!is_string($mime) || $mime === '') {
            return MediaStoreResult::fail('mime_unknown', 'No se pudo determinar el tipo de archivo.');
        }

        // SVG sometimes sniffs as text/xml — accept if first bytes are <svg / <?xml.
        if ($mime === 'text/xml' || $mime === 'application/xml') {
            $head = (string) file_get_contents($file['tmp_name'], false, null, 0, 200);
            $headTrim = ltrim($head);
            if (str_starts_with($headTrim, '<svg') || str_starts_with($headTrim, '<?xml')) {
                $mime = 'image/svg+xml';
            }
        }

        if (!empty($opts['images_only']) && !in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
            return MediaStoreResult::fail('image_required', 'Selecciona una imagen JPG, PNG, GIF o WebP.');
        }

        // Generic uploads (kind 'image') that sniff as video are auto-promoted
        // to the 'video' bucket so a single upload form handles both. Icons are
        // never promoted — that path stays image/SVG only.
        if ($kind !== 'icon' && str_contains($mime, 'video')) {
            $kind = 'video';
        }

        // ── Allowlist per kind ──────────────────────────────────────────
        if ($kind === 'icon') {
            $allowedMimes = ['image/svg+xml', 'image/png', 'image/webp'];
            $mimeToExt    = [
                'image/svg+xml' => ['svg'],
                'image/png'     => ['png'],
                'image/webp'    => ['webp'],
            ];
        } elseif ($kind === 'video') {
            // Videos are accepted in common camera/editor formats and then
            // transcoded to a web-friendly compressed MP4 (H.264) by the
            // background FFmpeg worker, which also extracts a thumbnail.
            $allowedMimes = ['video/mp4', 'video/webm', 'video/ogg', 'video/quicktime', 'video/x-msvideo', 'video/x-matroska'];
            $mimeToExt    = [
                'video/mp4'        => ['mp4'],
                'video/webm'       => ['webm'],
                'video/ogg'        => ['ogv', 'ogg'],
                'video/quicktime'  => ['mov'],
                'video/x-msvideo'  => ['avi'],
                'video/x-matroska' => ['mkv'],
            ];
        } else {
            // Default 'image' bucket — SVG stays out so generic uploads can't
            // re-introduce stored-XSS risk by uploading SVG via the wrong path.
            $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $mimeToExt    = [
                'image/jpeg' => ['jpg', 'jpeg'],
                'image/png'  => ['png'],
                'image/gif'  => ['gif'],
                'image/webp' => ['webp'],
            ];
        }

        if (!in_array($mime, $allowedMimes, true)) {
            return MediaStoreResult::fail('mime_not_allowed',
                "Tipo de archivo no permitido ($mime).", ['kind' => $kind]);
        }

        // ── Size limits ─────────────────────────────────────────────────
        $size = (int) ($file['size'] ?? 0);
        if ($kind === 'icon') {
            $cap = $mime === 'image/svg+xml' ? self::MAX_ICON_SVG_BYTES : self::MAX_ICON_RASTER_BYTES;
            if ($size > $cap) {
                return MediaStoreResult::fail('too_large',
                    'El icono excede el tamaño máximo (' . (int) ($cap / 1024) . ' KB).',
                    ['size' => $size, 'cap' => $cap]);
            }
        } elseif ($kind === 'video') {
            if ($size > self::MAX_VIDEO_BYTES) {
                return MediaStoreResult::fail('too_large',
                    'El video es demasiado grande (máximo ' . (int) (self::MAX_VIDEO_BYTES / 1024 / 1024) . 'MB).',
                    ['size' => $size, 'cap' => self::MAX_VIDEO_BYTES]);
            }
        } elseif ($size > self::MAX_IMAGE_BYTES) {
            return MediaStoreResult::fail('too_large', 'El archivo es demasiado grande (máximo 5MB).');
        }

        $sanitizedMarkup = null;
        $widthPx = $heightPx = null;

        if (in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
            $imageInfo = @getimagesize($file['tmp_name']);
            if (!$imageInfo) {
                return MediaStoreResult::fail('invalid_image', 'No se pudo leer la imagen. Vuelve a exportarla.');
            }
            // Keep the intrinsic size: stored in the DB and used to build the
            // WebP variant below (tmp_name no longer exists after the move).
            $widthPx  = (int) $imageInfo[0];
            $heightPx = (int) $imageInfo[1];
        }

        // ── SVG sanitization (icon kind only — D5) ──────────────────────
        if ($mime === 'image/svg+xml') {
            $raw = file_get_contents($file['tmp_name']);
            if (!is_string($raw)) {
                return MediaStoreResult::fail('read_failed', 'No se pudo leer el SVG.');
            }
            $sanitizer = new SvgSanitizer();
            $applyCurrent = (bool) ($opts['use_current_color'] ?? true);
            $sanResult = $sanitizer->sanitize($raw, $applyCurrent);
            if (!$sanResult->ok) {
                return MediaStoreResult::fail('svg_rejected',
                    self::svgRejectionMessage($sanResult->rejectReason),
                    ['reason' => $sanResult->rejectReason] + $sanResult->context);
            }
            $sanitizedMarkup = $sanResult->markup;
            $widthPx  = $sanResult->width;
            $heightPx = $sanResult->height;

            // Overwrite the temp file with sanitized bytes so what lands on
            // disk is the canonical, safe version. No raw user SVG ever
            // touches /uploads/.
            file_put_contents($file['tmp_name'], $sanitizedMarkup);
            $size = strlen($sanitizedMarkup);
        }

        // ── Directories + filename ──────────────────────────────────────
        $publicDir = defined('PUBLICROOT') ? PUBLICROOT : (is_dir(APPROOT . "/public") ? APPROOT . "/public" : APPROOT);
        $uploadsDir = $publicDir . "/uploads/";
        $thumbDir   = $uploadsDir . "thumbs/";
        if (!is_dir($uploadsDir)) mkdir($uploadsDir, 0755, true);
        if (!is_dir($thumbDir)) mkdir($thumbDir, 0755, true);

        // Videos land in a private raw/ dir first; the worker reads them, writes
        // the compressed MP4 into /uploads, then deletes the raw original.
        $isVideo = ($kind === 'video');
        if ($isVideo) {
            $targetDir = $uploadsDir . "raw/";
            if (!is_dir($targetDir)) mkdir($targetDir, 0755, true);
            // Block public access to raw uploads (uploads/ itself is web-served).
            // Covers both Apache 2.4 (mod_authz_core) and 2.2-style hosts
            // (mod_access_compat) so a missing module doesn't leave this open
            // or 500 the request — see storage/security|backups/.htaccess for
            // the same pattern.
            $htaccess = $targetDir . '.htaccess';
            if (!is_file($htaccess)) {
                @file_put_contents($htaccess, "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n");
            }
        } else {
            $targetDir = $uploadsDir;
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $mimeToExt[$mime], true)) {
            $ext = $mimeToExt[$mime][0];
        }

        $safe = preg_replace('/[^a-zA-Z0-9]/', '_', pathinfo($file['name'], PATHINFO_FILENAME));
        $safe = substr((string) $safe, 0, 80);
        $filename = time() . '_' . bin2hex(random_bytes(4)) . '_' . $safe . '.' . $ext;
        $targetFile  = $targetDir . $filename;
        $relativeUrl = $isVideo ? ('/uploads/raw/' . $filename) : ('/uploads/' . $filename);

        // ── Move ────────────────────────────────────────────────────────
        // is_uploaded_file → move_uploaded_file; otherwise copy. This makes
        // the helper testable from non-HTTP contexts too.
        $moved = is_uploaded_file($file['tmp_name'])
            ? move_uploaded_file($file['tmp_name'], $targetFile)
            : (bool) @rename($file['tmp_name'], $targetFile);
        if (!$moved) {
            return MediaStoreResult::fail('move_failed',
                'Error al guardar el archivo. Verifique permisos de uploads.');
        }

        // ── Thumbnail (raster images only) ──────────────────────────────
        $thumbUrl = null;
        if (str_contains($mime, 'image') && !str_contains($mime, 'svg')) {
            $thumbFilename = 'thumb_' . $filename;
            if ($this->generateThumbnail($targetFile, $thumbDir . $thumbFilename, $mime)) {
                $thumbUrl = '/uploads/thumbs/' . $thumbFilename;
            }
        }

        // ── WebP variant (raster images only) ───────────────────────────
        // Same dimensions as the original but much lighter. The original is
        // kept as fallback; the presenter serves this one when present.
        $webpUrl = null;
        if (!$isVideo && in_array($mime, ['image/jpeg', 'image/png'], true)) {
            $webpFilename = pathinfo($filename, PATHINFO_FILENAME) . '.webp';
            if ($this->generateWebpVariant($targetFile, $uploadsDir . $webpFilename, $mime, (int) $widthPx, (int) $heightPx)) {
                $webpUrl = '/uploads/' . $webpFilename;
            }
        }

        $title = (string) ($opts['title'] ?? basename($file['name']));
        $alt   = (string) ($opts['alt']   ?? '');

        $mediaId = $this->mediaModel->add([
            'file_path'         => $targetFile,
            'url'               => $relativeUrl,
            'thumb_url'         => $thumbUrl,
            'webp_url'          => $webpUrl,
            'width'             => $widthPx ?: null,
            'height'            => $heightPx ?: null,
            'alt'               => $alt !== '' ? $alt : $title,
            'title'             => $title,
            'mime'              => $mime,
            'kind'              => $kind,
            // Videos go in as 'processing' until the FFmpeg worker finishes.
            'processing_status' => $isVideo ? 'processing' : 'completed',
            'size'              => $size,
            'folder_id'         => $opts['folder_id'] ?? null,
        ]);

        if (!$mediaId) {
            @unlink($targetFile);
            if ($thumbUrl) @unlink($publicDir . $thumbUrl);
            if ($webpUrl) @unlink($publicDir . $webpUrl);
            return MediaStoreResult::fail('db_insert_failed', 'No se pudo registrar el archivo.');
        }

        // Fire-and-forget: hand the raw video to the background transcode worker
        // so the HTTP request returns instantly. All args are shell-escaped.
        if ($isVideo) {
            $this->dispatchTranscode((int) $mediaId, $targetFile);
        }

        return MediaStoreResult::ok([
            'media_id'         => (int) $mediaId,
            'relative_url'     => $relativeUrl,
            'mime'             => $mime,
            'size'             => $size,
            'sanitized_markup' => $sanitizedMarkup,
            'width_px'         => $widthPx,
            'height_px'        => $heightPx,
        ]);
    }

    /** User-friendly message for each SanitizeResult::reject reason. */
    private static function svgRejectionMessage(string $code): string
    {
        return match ($code) {
            'too_large'         => 'El SVG es demasiado grande (máximo 100 KB).',
            'empty'             => 'El archivo SVG está vacío.',
            'not_svg'           => 'El archivo no parece ser SVG (cabecera inválida).',
            'xml_parse_failed'  => 'El SVG está malformado y no pudo procesarse.',
            'root_not_svg'      => 'El elemento raíz no es <svg>.',
            'enshrined_rejected'=> 'El sanitizador rechazó el SVG.',
            'hostile_content'   => 'El SVG contiene elementos peligrosos (script, foreignObject, on*). Elimínalos en tu editor (Illustrator/Figma) y vuelve a subirlo.',
            'too_many_removals' => 'El SVG requería demasiada limpieza. Re-exporta desde tu editor con "estructura limpia".',
            'serialize_failed'  => 'Error interno al serializar el SVG saneado.',
            default             => 'El SVG no es válido (' . htmlspecialchars($code) . ').',
        };
    }

    /**
     * Helper to generate a small thumbnail
     */
    private function generateThumbnail($source, $dest, $mime)
    {
        if (!extension_loaded('gd')) return false;

        list($width, $height) = getimagesize($source);
        $new_width = 400; // Library preview width
        $new_height = floor($height * ($new_width / $width));

        $tmp_img = imagecreatetruecolor($new_width, $new_height);
        
        switch ($mime) {
            case 'image/jpeg': $src_img = imagecreatefromjpeg($source); break;
            case 'image/png': 
                $src_img = imagecreatefrompng($source); 
                imagealphablending($tmp_img, false);
                imagesavealpha($tmp_img, true);
                break;
            case 'image/gif': $src_img = imagecreatefromgif($source); break;
            case 'image/webp': $src_img = imagecreatefromwebp($source); break;
            default: return false;
        }

        imagecopyresampled($tmp_img, $src_img, 0, 0, 0, 0, $new_width, $new_height, $width, $height);

        switch ($mime) {
            case 'image/jpeg': imagejpeg($tmp_img, $dest, 85); break;
            case 'image/png': imagepng($tmp_img, $dest); break;
            case 'image/gif': imagegif($tmp_img, $dest); break;
            case 'image/webp': imagewebp($tmp_img, $dest, 85); break;
        }

        imagedestroy($tmp_img);
        imagedestroy($src_img);
        return true;
    }

    /**
     * Generate a WebP copy of a raster image at the same dimensions.
     *
     * Degrades silently (returns false) when GD/WebP is unavailable, the
     * image is too large to decode safely, or encoding fails, so the caller
     * simply keeps the original.
     */
    private function generateWebpVariant(string $source, string $dest, string $mime, int $width, int $height): bool
    {
        if (!extension_loaded('gd') || !function_exists('imagewebp')) return false;
        // Same 16 MP ceiling as the branding uploader: avoid decoding a
        // decompression bomb into memory.
        if ($width < 1 || $height < 1 || $width * $height > 16_000_000) return false;

        switch ($mime) {
            case 'image/jpeg': $src = @imagecreatefromjpeg($source); break;
            case 'image/png':  $src = @imagecreatefrompng($source);  break;
            default: return false;
        }
        if (!$src) return false;

        $dst = imagecreatetruecolor($width, $height);
        if (!$dst) {
            imagedestroy($src);
            return false;
        }
        // Preserve transparency for PNG sources.
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopy($dst, $src, 0, 0, 0, 0, $width, $height);
        $ok = imagewebp($dst, $dest, 82);
        imagedestroy($dst);
        imagedestroy($src);

        if (!$ok && is_file($dest)) @unlink($dest);
        return (bool) $ok;
    }

    /**
     * Launch the background FFmpeg transcode worker for a freshly uploaded raw
     * video. Fire-and-forget: the process is detached (`&`) so the HTTP request
     * returns immediately. stdout/stderr are appended to a log so failures are
     * diagnosable instead of silently lost. Every argument is shell-escaped.
     */
    private function dispatchTranscode(int $mediaId, string $rawPath): void
    {
        $logDir = APPROOT . '/storage/logs';
        if (!is_dir($logDir)) @mkdir($logDir, 0755, true);

        $cmd = escapeshellarg(PHP_CLI_PATH) . ' '
             . escapeshellarg(APPROOT . '/bin/transcode_worker.php') . ' '
             . escapeshellarg((string) $mediaId) . ' '
             . escapeshellarg($rawPath)
             . ' >> ' . escapeshellarg($logDir . '/transcode.log') . ' 2>&1 &';

        // Detach fully so Apache doesn't wait on the child process.
        exec($cmd);
    }

    /**
     * Move a single file to the trash (soft delete). The physical files stay
     * on disk until the file is permanently deleted or the trash is emptied.
     */
    public function delete($id)
    {
        $this->requireRole('EDITOR');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . URLROOT . '/admin/media');
            exit;
        }

        $context = $this->libraryReturnContext();
        $file = $this->mediaModel->findById($id);
        if ($file && empty($file->deleted_at)) {
            $this->unusedMediaIds([$file], '/admin/media', $context, allowHistorical: true);
            if (!$this->mediaModel->softDelete($id)) {
                $this->redirectMedia('/admin/media', $context + ['error' => 'media_delete_failed']);
            }
            $this->auditModel->log($this->currentUser->id, 'TRASH_MEDIA', 'media', $id, ['title' => $file->title]);
        }
        $this->redirectMedia('/admin/media', $context + ['trashed' => 1]);
    }

    /** Bulk move to trash. POST: csrf_token, ids[]. */
    public function bulkDelete()
    {
        $this->requirePost();
        $this->requireRole('EDITOR');

        $context = $this->libraryReturnContext();
        $files = $this->mediaModel->findByIds((array) ($_POST['ids'] ?? []));
        $files = array_filter($files, static fn ($file) => empty($file->deleted_at));
        $ids = $this->unusedMediaIds($files, '/admin/media', $context, allowHistorical: true);
        if ($ids && !$this->mediaModel->softDeleteBatch($ids)) {
            $this->redirectMedia('/admin/media', $context + ['error' => 'media_delete_failed']);
        }
        if ($ids) {
            $this->auditModel->log($this->currentUser->id, 'TRASH_MEDIA_BULK', 'media', null, ['ids' => $ids]);
        }
        $this->redirectMedia('/admin/media', $context + ['trashed' => 1]);
    }

    /** Render the trash view with all soft-deleted files. */
    public function trash()
    {
        $this->requireRole('EDITOR');

        $files = $this->mediaModel->getTrashed('all') ?: [];
        foreach ($files as $f) {
            $f->is_image      = isset($f->mime) && str_contains((string) $f->mime, 'image');
            $f->is_video      = isset($f->mime) && str_contains((string) $f->mime, 'video');
            $f->preview_url   = !empty($f->thumb_url) ? $f->thumb_url : ($f->url ?? '');
            $f->size_kb       = (int) round(((int) ($f->size ?? 0)) / 1024);
            $f->is_icon       = (string) ($f->kind ?? 'image') === 'icon';
            $f->is_processing = (string) ($f->processing_status ?? 'completed') === 'processing';
            $f->is_failed     = (string) ($f->processing_status ?? 'completed') === 'failed';
            $f->deleted_at_fmt = !empty($f->deleted_at) ? date('d/m/Y H:i', strtotime($f->deleted_at)) : '';
        }

        $this->twig('admin/media/trash', $this->adminLayoutData([
            'active_key' => 'media',
            'title'      => 'Papelera de Medios',
            'files'      => array_values($files),
        ]));
    }

    /** Restore a single file from the trash. */
    public function restore($id)
    {
        $this->requirePost();
        $this->requireRole('EDITOR');

        if ($this->mediaModel->restore($id)) {
            $this->auditModel->log($this->currentUser->id, 'RESTORE_MEDIA', 'media', $id);
        }
        header('Location: ' . URLROOT . '/admin/media/trash?restored=1');
        exit;
    }

    /** Bulk restore. POST: csrf_token, ids[]. */
    public function bulkRestore()
    {
        $this->requirePost();
        $this->requireRole('EDITOR');

        $ids = (array) ($_POST['ids'] ?? []);
        if ($this->mediaModel->restoreBatch($ids)) {
            $this->auditModel->log($this->currentUser->id, 'RESTORE_MEDIA_BULK', 'media', null, [
                'ids' => array_values(array_filter(array_map('intval', $ids))),
            ]);
        }
        header('Location: ' . URLROOT . '/admin/media/trash?restored=1');
        exit;
    }

    /** Permanently delete a single trashed file (DB + disk). Irreversible. */
    public function deletePermanent($id)
    {
        $this->requirePost();
        $this->requireRole('EDITOR');

        $file = $this->mediaModel->findById($id);
        if ($file && !empty($file->deleted_at)) {
            $ids = $this->unusedMediaIds([$file], '/admin/media/trash', [], allowHistorical: true);
            $this->purgeTrash($ids, 'DELETE_MEDIA_PERMANENT');
        }
        header('Location: ' . URLROOT . '/admin/media/trash?deleted=1');
        exit;
    }

    /** Bulk permanent delete. POST: csrf_token, ids[]. Irreversible. */
    public function bulkDeletePermanent()
    {
        $this->requirePost();
        $this->requireRole('EDITOR');

        $ids   = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
        $files = $ids ? $this->mediaModel->findByIds($ids) : [];

        $trash = array_filter($files, static fn ($file) => !empty($file->deleted_at));
        $ids = $this->unusedMediaIds($trash, '/admin/media/trash', [], allowHistorical: true);
        $this->purgeTrash($ids, 'DELETE_MEDIA_PERMANENT_BULK');
        header('Location: ' . URLROOT . '/admin/media/trash?deleted=1');
        exit;
    }

    /** Empty the trash: purge every soft-deleted file from disk and the DB. */
    public function emptyTrash()
    {
        $this->requirePost();
        $this->requireRole('EDITOR');

        $files = $this->mediaModel->getTrashed('all') ?: [];
        $ids = $this->unusedMediaIds($files, '/admin/media/trash', [], allowHistorical: true);
        $this->purgeTrash($ids, 'EMPTY_MEDIA_TRASH');
        header('Location: ' . URLROOT . '/admin/media/trash?emptied=1');
        exit;
    }

    private function mediaUsage(array $files): ?array
    {
        try {
            return $this->mediaModel->usageIndex($files);
        } catch (\Throwable $e) {
            app_log('[media] reference scan failed: ' . $e->getMessage());
            return null;
        }
    }

    private function referencesBlockingTrash(array $references): array
    {
        return array_filter($references, static fn (string $reference) => !str_starts_with($reference, 'Historial: '));
    }

    private function libraryReturnContext(): array
    {
        $folder = filter_var($_POST['folder_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $search = $_POST['search'] ?? '';
        $context = $folder && $this->mediaModel->getFolder($folder) ? ['folder' => $folder] : [];
        if (is_string($search) && $search !== '') $context['search'] = $search;
        return $context;
    }

    private function redirectMedia(string $path, array $query): never
    {
        header('Location: ' . URLROOT . $path . '?' . http_build_query($query), true, 303);
        exit;
    }

    private function unusedMediaIds(array $files, string $returnTo, array $context = [], bool $allowHistorical = false): array
    {
        $usage = $this->mediaUsage($files);
        if ($usage === null) {
            $this->redirectMedia($returnTo, $context + ['error' => 'media_scan_failed']);
        }

        // Moving to trash keeps the file on disk for historical revisions.
        // Historical references never block permanently deleting a file: a
        // restored revision whose image is gone simply renders without it.
        // Live references (sections, drafts, settings, apps…) still block.
        $blocking = $allowHistorical ? array_map($this->referencesBlockingTrash(...), $usage) : $usage;
        $blocked = array_filter($blocking);
        if ($blocked) {
            // Tell the admin WHERE it is used instead of a generic error.
            $labels = [];
            foreach ($blocked as $references) {
                foreach ($references as $reference) $labels[$reference] = true;
            }
            $this->redirectMedia($returnTo, $context + [
                'error'   => 'media_used',
                'used_in' => mb_substr(implode(', ', array_keys($labels)), 0, 250),
            ]);
        }
        return array_keys($usage);
    }

    private function purgeTrash(array $ids, string $action): void
    {
        if (!$ids) return;
        if (!$this->mediaModel->purgePermanent($ids)) {
            header('Location: ' . URLROOT . '/admin/media/trash?error=media_delete_failed');
            exit;
        }
        $this->auditModel->log($this->currentUser->id, $action, 'media', null, ['ids' => $ids]);
    }

    private function requestFolder(mixed $value): ?int
    {
        if ($value === null || $value === '' || $value === 'root') return null;
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id || !$this->mediaModel->getFolder($id)) {
            $this->json(['status' => 'error', 'message' => 'La carpeta ya no está disponible. Vuelve a la biblioteca.'], 404);
        }
        return $id;
    }

    /** Paginated picker. The legacy array endpoint remains available to other callers. */
    public function browse()
    {
        $this->requireRole('EDITOR');
        $kind = ($_GET['kind'] ?? '') === 'video' ? 'video' : 'image';
        $selected = $this->mediaModel->locatePickerItem(
            (int) ($_GET['selected_id'] ?? 0) ?: null,
            mb_substr((string) ($_GET['selected_url'] ?? ''), 0, 2048),
            $kind
        );
        $folder = array_key_exists('folder', $_GET)
            ? $this->requestFolder($_GET['folder'])
            : ($selected && $selected->folder_id ? (int) $selected->folder_id : null);
        try {
            $data = $this->mediaModel->browse($folder,
                mb_substr(trim((string) ($_GET['search'] ?? '')), 0, 200),
                ($_GET['scope'] ?? '') === 'all', $kind,
                max(0, (int) ($_GET['offset'] ?? 0)));
            $data['selected'] = $selected ? $this->mediaModel->pickerItem($selected) : null;
            $this->json($data);
        } catch (\DomainException $e) {
            $this->json(['status' => 'error', 'message' => $e->getMessage()], 404);
        } catch (\Throwable $e) {
            app_log('[media] browse failed: ' . $e->getMessage());
            $this->json(['status' => 'error', 'message' => 'No se pudo cargar la biblioteca. Inténtalo de nuevo.'], 500);
        }
    }

    public function getAjax()
    {
        $files = $this->mediaModel->getAll();
        header('Content-Type: application/json');
        echo json_encode($files);
        exit;
    }
}
