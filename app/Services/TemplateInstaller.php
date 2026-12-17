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

namespace App\Services;

use App\Core\Database;
use App\Core\SectionMedia;
use App\Models\CustomIconModel;
use ZipArchive;

/**
 * Applies a template ZIP to the current site.
 *
 * Flow:
 *   1.   Acquire a global flock so two concurrent installs cannot race.
 *   2.   Extract ZIP into a unique staging dir (NOT public yet).
 *   3.   Audit zip slip + validate manifest + checksum + section_types.
 *   4.   Take an automatic pre-install backup of the affected tables
 *        (so the user can roll back from /admin/templates).
 *   5.   Validate and copy media; install form definitions and global blocks.
 *   6.   Install pages and blocks using the new IDs and preserve their order.
 *   7.   Commit; on failure roll back and remove only newly copied files.
 *
 * Idempotency: each install is one-shot. Re-running creates fresh IDs;
 * existing rows are preserved (slug collision strategy = "add new with
 * suffix"). The pre-install backup snapshot is what enables undo.
 */
final class TemplateInstaller
{
    private Database $db;
    private string $stagingRoot;
    private string $backupsRoot;
    private string $publicUploads;

    /** Map of (entity ⇒ old_id ⇒ new_id) used to rewrite cross-refs. */
    private array $idMap = [
        'media'        => [],
        'pages'        => [],
        'sections'     => [],
        'forms'        => [],
        'reusable_sections' => [],
        'custom_icons' => [],
        'nav_menus'    => [],
    ];

    /** Files created by the current transaction; reused files are never removed. */
    private array $createdFiles = [];
    private array $mediaFiles = [];
    private array $iconRefs = [];

    public function __construct(?Database $db = null)
    {
        $this->db            = $db ?? Database::getInstance();
        $root                = dirname(__DIR__, 2);
        $this->stagingRoot   = $root . '/storage/cache/template-staging';
        $this->backupsRoot   = $root . '/storage/backups/pre-template';
        $this->publicUploads = (defined('PUBLICROOT') ? PUBLICROOT : $root) . '/uploads';
        foreach ([$this->stagingRoot, $this->backupsRoot, $this->publicUploads] as $d) {
            if (!is_dir($d)) mkdir($d, 0775, true);
        }
    }

    /**
     * Inspect a template ZIP without modifying anything. Returns counts the
     * confirm-dialog needs to render and a list of warnings/errors.
     *
     * @return array{
     *   ok: bool,
     *   manifest: array,
     *   counts: array<string,int>,
     *   warnings: string[],
     *   errors: string[],
     * }
     */
    public function dryRun(string $zipPath): array
    {
        $tmp = $this->extractToStaging($zipPath);
        try {
            $manifest = $this->loadManifest($tmp);
            $errs = TemplateValidator::validateManifest($manifest);
            if ($errs) {
                return ['ok' => false, 'manifest' => $manifest, 'counts' => [], 'warnings' => [], 'errors' => $errs];
            }

            $database = $this->loadDatabaseJson($tmp, $manifest);
            $errors = TemplateValidator::validateDatabase($database);
            if (TemplateValidator::usesComposition($database) && !$this->supportsCompositionStorage()) {
                $errors[] = 'destination_schema_missing_composition';
            }
            if ($errors) {
                return ['ok' => false, 'manifest' => $manifest, 'counts' => [], 'warnings' => [], 'errors' => $errors];
            }

            $counts = [
                'pages'        => count($database['pages']        ?? []),
                'sections'     => count($database['sections']     ?? []),
                'reusable_sections' => count($database['reusable_sections'] ?? []),
                'forms'        => count($database['forms'] ?? []),
                'media'        => count($database['media']        ?? []),
                'custom_icons' => count($database['custom_icons'] ?? []),
                'nav_menus'    => count($database['nav_menus']    ?? []),
                'settings'     => count(TemplateValidator::designSettings($database['settings'] ?? [])),
            ];

            $warnings = $this->missingReferenceWarnings($database);

            // Slug overlap warnings (page slugs only; we never overwrite).
            $existingSlugs = $this->fetchExistingPageSlugs();
            $clashes = 0;
            foreach ($database['pages'] ?? [] as $p) {
                if (isset($existingSlugs[$p['slug'] ?? ''])) $clashes++;
            }
            if ($clashes) {
                $warnings[] = "page_slug_clash:$clashes";
            }

            return [
                'ok'       => empty($errors),
                'manifest' => $manifest,
                'counts'   => $counts,
                'warnings' => $warnings,
                'errors'   => $errors,
            ];
        } finally {
            self::rrmdir($tmp);
        }
    }

    /**
     * Apply the template. Throws on any failure (caller handles UI redirect).
     *
     * @return array{
     *   template_slug: string,
     *   inserted: array<string,int>,
     *   backup_id: string,
     * }
     */
    public function install(string $zipPath): array
    {
        $lock = $this->acquireLock();
        foreach ($this->idMap as $type => $_) $this->idMap[$type] = [];
        $this->mediaFiles = $this->createdFiles = $this->iconRefs = [];
        try {
            $tmp = $this->extractToStaging($zipPath);
            try {
                $manifest = $this->loadManifest($tmp);
                $errs = TemplateValidator::validateManifest($manifest);
                if ($errs) {
                    throw new \RuntimeException('Manifest inválido: ' . implode(', ', $errs));
                }

                $database = $this->loadDatabaseJson($tmp, $manifest);

                $errors = TemplateValidator::validateDatabase($database);
                if (TemplateValidator::usesComposition($database) && !$this->supportsCompositionStorage()) {
                    $errors[] = 'destination_schema_missing_composition';
                }
                if ($errors) throw new \RuntimeException('Contenido de plantilla inválido: ' . implode(', ', $errors));

                // Take the automatic pre-install backup.
                $backupId = $this->takePreInstallBackup();

                // Start tx.
                $pdo = $this->db->getPdo();
                $pdo->beginTransaction();
                try {
                    $inserted = [
                        'media' => 0, 'custom_icons' => 0,
                        'pages' => 0, 'sections' => 0, 'forms' => 0, 'reusable_sections' => 0,
                        'nav_menus' => 0, 'settings' => 0,
                    ];

                    // Move only checked, mapped media. Rollback removes the new files.
                    foreach ($database['media'] ?? [] as $m) {
                        $newId = $this->insertMedia($m, $tmp);
                        if ($newId) {
                            $this->idMap['media'][(int) $m['id']] = $newId;
                            $inserted['media']++;
                        }
                    }
                    // 2. custom_icons — needs media id remap + SVG re-sanitization
                    foreach ($database['custom_icons'] ?? [] as $ic) {
                        $newId = $this->insertCustomIcon($ic);
                        if ($newId) {
                            $this->idMap['custom_icons'][(int) $ic['id']] = $newId;
                            $inserted['custom_icons']++;
                        }
                    }
                    // 3. pages — slug deduped via -copia-N suffix
                    foreach ($database['pages'] ?? [] as $p) {
                        $newId = $this->insertPage($p);
                        if ($newId) {
                            $this->idMap['pages'][(int) $p['id']] = $newId;
                            $inserted['pages']++;
                        }
                    }
                    foreach ($database['forms'] ?? [] as $form) {
                        $this->idMap['forms'][(int) $form['id']] = $this->insertForm($form);
                        $inserted['forms']++;
                    }
                    foreach ($database['reusable_sections'] ?? [] as $block) {
                        $this->idMap['reusable_sections'][(int) $block['id']] = $this->insertReusable($block);
                        $inserted['reusable_sections']++;
                    }
                    foreach ($this->sectionsForInsert($database['sections'] ?? []) as $section) {
                        $newId = $this->insertSection($section);
                        if (!$newId) throw new \RuntimeException('No se pudo importar el bloque #' . (int) ($section['id'] ?? 0));
                        $this->idMap['sections'][(int) $section['id']] = $newId;
                        $inserted['sections']++;
                    }
                    // 5. nav_menus — remap page_id refs
                    foreach ($database['nav_menus'] ?? [] as $n) {
                        $newId = $this->insertNavMenu($n);
                        if ($newId) {
                            $this->idMap['nav_menus'][(int) $n['id']] = $newId;
                            $inserted['nav_menus']++;
                        }
                    }
                    // 6. settings — REPLACE INTO; per scope these are design-only
                    foreach (TemplateValidator::designSettings($database['settings'] ?? []) as $key => $jsonValue) {
                        if ($key === BrandColorLibrary::KEY) {
                            $query = $pdo->prepare('SELECT value FROM settings WHERE `key` = ? FOR UPDATE');
                            $query->execute([$key]);
                            $stored = $query->fetchColumn();
                            $current = BrandColorLibrary::fromStorage(is_string($stored) ? json_decode($stored, true) : null);
                            $imported = BrandColorLibrary::normalize(json_decode((string) $jsonValue, true, 32, JSON_THROW_ON_ERROR));
                            $jsonValue = json_encode(BrandColorLibrary::merge($current, $imported), JSON_THROW_ON_ERROR);
                        }
                        if ($this->upsertSetting((string) $key, (string) $jsonValue)) {
                            $inserted['settings']++;
                        }
                    }

                    $pdo->commit();
                } catch (\Throwable $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    foreach ($this->createdFiles as $path) @unlink($path);
                    throw $e;
                }

                // Refresh the manifest only when this package imported icons.
                if ($inserted['custom_icons'] > 0) {
                    (new CustomIconModel())->regenerateManifest();
                }

                // Caches.
                (new \App\Core\CacheService())->clearAll();

                return [
                    'template_slug' => (string) ($manifest['slug'] ?? ''),
                    'inserted'      => $inserted,
                    'backup_id'     => $backupId,
                ];
            } finally {
                self::rrmdir($tmp);
            }
        } finally {
            $this->releaseLock($lock);
        }
    }

    // ─── ZIP / staging ─────────────────────────────────────────────────────

    private function extractToStaging(string $zipPath): string
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new \RuntimeException('No se pudo abrir el ZIP.');
        }
        $tmpName = bin2hex(random_bytes(8));
        $tmp = $this->stagingRoot . '/' . $tmpName;
        if (is_dir($tmp)) self::rrmdir($tmp);
        mkdir($tmp, 0775, true);

        $slipErrs = TemplateValidator::auditZipEntries($zip, $tmp);
        if ($slipErrs) {
            $zip->close();
            self::rrmdir($tmp);
            throw new \RuntimeException('ZIP rechazado: ' . implode(', ', array_slice($slipErrs, 0, 3)));
        }
        if (!$zip->extractTo($tmp)) {
            $zip->close();
            self::rrmdir($tmp);
            throw new \RuntimeException('Falló la extracción del ZIP.');
        }
        $zip->close();
        return $tmp;
    }

    private function loadManifest(string $tmp): array
    {
        $path = $tmp . '/template.json';
        if (!is_file($path)) throw new \RuntimeException('template.json no encontrado en el ZIP.');
        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data)) throw new \RuntimeException('template.json no es JSON válido.');
        return $data;
    }

    private function loadDatabaseJson(string $tmp, array $manifest): array
    {
        $raw = file_get_contents($tmp . '/database.json');
        if ($raw === false) throw new \RuntimeException('database.json no encontrado.');
        if (!empty($manifest['database_sha256'])
            && !TemplateValidator::checksumMatches($raw, (string) $manifest['database_sha256'])) {
            throw new \RuntimeException('Checksum de database.json no coincide.');
        }
        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data)) throw new \RuntimeException('database.json no es un objeto JSON válido.');
        return $data;
    }

    private function missingReferenceWarnings(array $database): array
    {
        $warnings = [];
        $media = array_fill_keys(array_map('intval', array_column($database['media'] ?? [], 'id')), true);
        $forms = array_fill_keys(array_map('intval', array_column($database['forms'] ?? [], 'id')), true);
        $sections = array_merge($database['sections'] ?? [], $database['reusable_sections'] ?? []);
        foreach ($sections as $section) {
            foreach (['content_json', 'settings_json'] as $field) {
                foreach (SectionMedia::idsFrom($section[$field] ?? null) as $id) {
                    if (!isset($media[$id])) $warnings['missing_media:' . $id] = true;
                }
            }
            if ($section['type'] === 'custom_form') {
                $content = json_decode($section['content_json'] ?? '{}', true);
                $id = (int) ($content['selected_form_id'] ?? 0);
                if ($id > 0 && !isset($forms[$id])) $warnings['missing_form:' . $id] = true;
            }
        }
        return array_keys($warnings);
    }

    private function acquireLock()
    {
        $lockPath = dirname(__DIR__, 2) . '/storage/cache/template-install.lock';
        $fh = fopen($lockPath, 'c+');
        if (!$fh) throw new \RuntimeException('No se pudo crear el lock de instalación.');
        if (!flock($fh, LOCK_EX | LOCK_NB)) {
            fclose($fh);
            throw new \RuntimeException('Otra instalación de plantilla está en curso. Reintenta en unos segundos.');
        }
        return $fh;
    }

    /** @param resource $fh */
    private function releaseLock($fh): void
    {
        if (is_resource($fh)) {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    // ─── Inserts ───────────────────────────────────────────────────────────

    private function insertMedia(array $media, string $tmp): int
    {
        $oldId = (int) ($media['id'] ?? 0);
        $urlName = basename((string) parse_url((string) ($media['url'] ?? ''), PHP_URL_PATH));
        $legacyPath = basename((string) ($media['file_path'] ?? ''));
        $relative = (string) ($media['archive_path'] ?? ('uploads/' . $urlName));
        $source = $tmp . '/' . $relative;
        if (!isset($media['archive_path']) && !is_file($source) && $legacyPath !== '') {
            $source = $tmp . '/uploads/' . $legacyPath;
        }
        if ($oldId <= 0 || !str_starts_with($relative, 'uploads/')
            || !is_file($source) || !TemplateValidator::isInside($tmp . '/uploads', $source)) {
            throw new \RuntimeException('Falta el archivo del medio #' . $oldId);
        }

        $extension = strtolower(pathinfo($source, PATHINFO_EXTENSION));
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($source);
        if (!is_string($mime) || !TemplateValidator::isAllowedUploadFile($extension, $mime)) {
            throw new \RuntimeException('Formato no permitido en el medio #' . $oldId);
        }
        $kind = (string) ($media['kind'] ?? (str_starts_with($mime, 'video/') ? 'video' : 'image'));
        if ((str_starts_with($mime, 'video/') && $kind !== 'video')
            || (!str_starts_with($mime, 'video/') && !in_array($kind, ['image', 'icon'], true))) {
            throw new \RuntimeException('El tipo del medio no coincide con su archivo #' . $oldId);
        }
        if ($mime === 'image/svg+xml') {
            $svg = (new \App\Core\Sanitizer\SvgSanitizer())->sanitize((string) file_get_contents($source), false);
            if (!$svg->ok) throw new \RuntimeException('SVG no válido en el medio #' . $oldId);
            $source = $tmp . '/safe-' . $oldId . '.svg';
            if (file_put_contents($source, $svg->markup) === false) {
                throw new \RuntimeException('No se pudo preparar el SVG #' . $oldId);
            }
        }

        $stem = pathinfo($urlName ?: basename($source), PATHINFO_FILENAME);
        $stem = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $stem), '-');
        $stem = substr($stem ?: 'medio', 0, 100);
        $basename = $stem . '.' . $extension;
        $hash = hash_file('sha256', $source);
        $path = $this->publicUploads . '/' . $basename;
        $number = 2;
        while (file_exists($path) || is_link($path)) {
            if (!is_link($path) && is_file($path) && hash_file('sha256', $path) === $hash) break;
            $basename = $stem . '-' . $number++ . '.' . $extension;
            $path = $this->publicUploads . '/' . $basename;
        }
        if (!is_file($path)) {
            $output = @fopen($path, 'xb');
            if (!$output) throw new \RuntimeException('No se pudo reservar el archivo del medio #' . $oldId);
            $this->createdFiles[] = $path;
            $input = fopen($source, 'rb');
            try {
                if (!$input || stream_copy_to_stream($input, $output) !== filesize($source)) {
                    throw new \RuntimeException('No se pudo guardar el medio #' . $oldId);
                }
            } finally {
                if ($input) fclose($input);
                fclose($output);
            }
        }
        $this->mediaFiles[$oldId] = $path;

        $stmt = $this->db->getPdo()->prepare(
            'INSERT INTO media (file_path,url,thumb_url,alt,title,mime,kind,size,folder_id)
             VALUES (?,?,NULL,?,?,?,?,?,NULL)'
        );
        $stmt->execute([$path, '/uploads/' . $basename, (string) ($media['alt'] ?? ''),
            (string) ($media['title'] ?? ''), $mime, $kind, filesize($source)]);
        return (int) $this->db->lastInsertId();
    }

    private function insertCustomIcon(array $ic): ?int
    {
        $mediaOldId = (int) ($ic['media_id'] ?? 0);
        $newMediaId = $this->idMap['media'][$mediaOldId] ?? null;
        if (!$newMediaId) return null;
        $path = $this->mediaFiles[$mediaOldId];
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (!is_string($mime) || !str_starts_with($mime, 'image/')) {
            throw new \RuntimeException('El icono no referencia una imagen.');
        }
        $sanitizedMarkup = null;
        if ($mime === 'image/svg+xml') {
            $svg = (new \App\Core\Sanitizer\SvgSanitizer())->sanitize(
                (string) file_get_contents($path), (bool) ($ic['use_current_color'] ?? 1)
            );
            if (!$svg->ok) throw new \RuntimeException('SVG de icono no válido.');
            $sanitizedMarkup = $svg->markup;
        }

        // Slug dedupe via -2, -3 …
        $base = TemplateValidator::slugify((string) ($ic['slug'] ?? 'icono'));
        $slug = $base;
        $i = 2;
        while (true) {
            $this->db->query("SELECT 1 FROM custom_icons WHERE slug = :s LIMIT 1");
            $this->db->bind(':s', $slug);
            if (!$this->db->single()) break;
            $slug = $base . '-' . $i++;
            if ($i > 1000) return null;
        }

        $this->db->query(
            "INSERT INTO custom_icons
                (slug, label, media_id, mime, sanitized_markup,
                 width_px, height_px, use_current_color)
             VALUES
                (:slug, :label, :media_id, :mime, :markup, :w, :h, :ucc)"
        );
        $this->db->bind(':slug',     $slug);
        $this->db->bind(':label',    (string) ($ic['label'] ?? $slug));
        $this->db->bind(':media_id', $newMediaId);
        $this->db->bind(':mime',     $mime);
        $this->db->bind(':markup',   $sanitizedMarkup);
        $this->db->bind(':w',        $ic['width_px']  ?? null);
        $this->db->bind(':h',        $ic['height_px'] ?? null);
        $this->db->bind(':ucc',      (int) ($ic['use_current_color'] ?? 1));
        if (!$this->db->execute()) throw new \RuntimeException('No se pudo importar el icono.');
        $this->iconRefs['custom:' . ($ic['slug'] ?? '')] = 'custom:' . $slug;
        return (int) $this->db->lastInsertId();

    }

    private function insertPage(array $p): ?int
    {
        $base = (string) ($p['slug'] ?? 'pagina');
        $slug = $base;
        $i = 2;
        while (true) {
            $this->db->query("SELECT 1 FROM pages WHERE slug = :s LIMIT 1");
            $this->db->bind(':s', $slug);
            if (!$this->db->single()) break;
            $slug = $base . '-' . $i++;
            if ($i > 1000) return null;
        }
        $this->db->query(
            "INSERT INTO pages (title, slug, status, layout, meta_title, meta_desc, publish_at, unpublish_at)
             VALUES (:title, :slug, :status, :layout, :mt, :md, :pa, :upa)"
        );
        $this->db->bind(':title',  (string) ($p['title'] ?? 'Sin título'));
        $this->db->bind(':slug',   $slug);
        // Imported pages always land as DRAFT so they don't leak before review.
        $this->db->bind(':status', 'DRAFT');
        $this->db->bind(':layout', (string) ($p['layout'] ?? 'default'));
        $this->db->bind(':mt',     (string) ($p['meta_title'] ?? ''));
        $this->db->bind(':md',     (string) ($p['meta_desc']  ?? ''));
        $this->db->bind(':pa',     null);
        $this->db->bind(':upa',    null);
        return $this->db->execute() ? (int) $this->db->lastInsertId() : null;
    }

    private function insertForm(array $form): int
    {
        $model = new \App\Models\FormModel($this->db);
        $form['slug'] = $model->generateUniqueSlug((string) ($form['slug'] ?? $form['title'] ?? 'formulario'));
        $form['title'] ??= 'Formulario de plantilla';
        $form['email_notify'] = 0;
        $form['recipients'] = '';
        if (!empty($form['theme_json'])) {
            $form['theme_json'] = SectionMedia::remapJson($form['theme_json'], $this->idMap['media']);
        }
        $id = $model->createForm($form);
        $fields = [];
        foreach ($form['fields'] ?? [] as $field) {
            $field['options'] = json_decode($field['options_json'] ?? 'null', true, 512, JSON_THROW_ON_ERROR);
            $field['validation'] = json_decode($field['validation_json'] ?? 'null', true, 512, JSON_THROW_ON_ERROR);
            $fields[] = $field;
        }
        $model->replaceFields($id, $fields);
        return $id;
    }

    private function sectionContent(array $section): string
    {
        $json = SectionMedia::remapJson((string) ($section['content_json'] ?? '{}'), $this->idMap['media']);
        $content = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        if (!is_object($content)) return $json;
        if (($section['type'] ?? '') === 'custom_form' && !empty($content->selected_form_id)) {
            $content->selected_form_id = $this->idMap['forms'][(int) $content->selected_form_id] ?? null;
        }
        foreach ((array) ($content->cards ?? []) as $card) {
            if (is_object($card) && isset($card->icon) && is_string($card->icon)) {
                $card->icon = $this->iconRefs[$card->icon] ?? $card->icon;
            }
        }
        return json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function insertReusable(array $section): int
    {
        $stmt = $this->db->getPdo()->prepare(
            'INSERT INTO reusable_sections (name,type,content_json,settings_json) VALUES (?,?,?,?)'
        );
        $stmt->execute([
            (string) ($section['name'] ?? 'Bloque global'),
            $section['type'],
            $this->sectionContent($section),
            SectionMedia::remapJson((string) ($section['settings_json'] ?? '{}'), $this->idMap['media']),
        ]);
        return (int) $this->db->lastInsertId();
    }

    private function insertSection(array $s): ?int
    {
        $newPageId = $this->idMap['pages'][(int) ($s['page_id'] ?? 0)] ?? null;
        if (!$newPageId) return null;

        $hasCompositionStorage = $this->supportsCompositionStorage();
        $parentSourceId = ($s['parent_section_id'] ?? null) === null || ($s['parent_section_id'] ?? '') === ''
            ? null : (int) $s['parent_section_id'];
        if ($parentSourceId !== null && !$hasCompositionStorage) {
            throw new \RuntimeException('La base de destino no admite filas de composición.');
        }
        $parentId = null;
        if ($parentSourceId !== null) {
            $parentId = $this->idMap['sections'][$parentSourceId] ?? null;
            if (!$parentId) throw new \RuntimeException('No se pudo resolver la fila padre #' . $parentSourceId);
        }

        // Rewrite media_id refs in content_json/settings_json via idMap.
        $contentRewritten  = $this->sectionContent($s);
        $settingsRewritten = SectionMedia::remapJson((string) ($s['settings_json'] ?? '{}'), $this->idMap['media']);

        $columns = '(page_id, reusable_id, title, type, sort_order, is_enabled, content_json, settings_json';
        $values = '(:pid, :reusable_id, :title, :type, :order, :enabled, :content, :settings';
        if ($hasCompositionStorage) {
            $columns .= ', parent_section_id, parent_slot';
            $values .= ', :parent_section_id, :parent_slot';
        }
        $columns .= ')';
        $values .= ')';
        $this->db->query(
            "INSERT INTO sections {$columns} VALUES {$values}"
        );
        $this->db->bind(':pid',     $newPageId);
        $this->db->bind(':reusable_id', $this->idMap['reusable_sections'][(int) ($s['reusable_id'] ?? 0)] ?? null);
        $this->db->bind(':title',   (string) ($s['title'] ?? ''));
        $this->db->bind(':type',    (string) ($s['type']  ?? 'rich_content'));
        $this->db->bind(':order',   (int) ($s['sort_order'] ?? 0));
        $this->db->bind(':enabled', (int) ($s['is_enabled'] ?? 1));
        $this->db->bind(':content', $contentRewritten);
        $this->db->bind(':settings', $settingsRewritten);
        if ($hasCompositionStorage) {
            $this->db->bind(':parent_section_id', $parentId);
            $this->db->bind(':parent_slot', $parentId === null ? null : (string) ($s['parent_slot'] ?? ''));
        }
        return $this->db->execute() ? (int) $this->db->lastInsertId() : null;
    }

    private function supportsCompositionStorage(): bool
    {
        try {
            $columns = [];
            foreach ($this->db->getPdo()->query('SHOW COLUMNS FROM sections')->fetchAll(\PDO::FETCH_ASSOC) as $column) {
                $columns[(string) $column['Field']] = true;
            }
            return isset($columns['parent_section_id'], $columns['parent_slot']);
        } catch (\Throwable) {
            return false;
        }
    }

    /** Keep input order within sibling groups while ensuring every parent is inserted first. */
    private function sectionsForInsert(array $sections): array
    {
        $byId = [];
        foreach ($sections as $section) {
            if (is_array($section) && isset($section['id'])) $byId[(int) $section['id']] = $section;
        }
        $depthOf = static function (array $section) use ($byId): int {
            $depth = 0;
            $parent = (int) ($section['parent_section_id'] ?? 0);
            $seen = [];
            while ($parent > 0 && isset($byId[$parent]) && !isset($seen[$parent])) {
                $seen[$parent] = true;
                $depth++;
                $parent = (int) ($byId[$parent]['parent_section_id'] ?? 0);
            }
            return $depth;
        };
        $indexed = [];
        foreach (array_values($sections) as $index => $section) {
            if (!is_array($section)) continue;
            $indexed[] = ['index' => $index, 'row' => $section, 'depth' => $depthOf($section)];
        }
        usort($indexed, static fn (array $a, array $b): int =>
            [
                (int) ($a['row']['page_id'] ?? 0), $a['depth'],
                (int) ($a['row']['parent_section_id'] ?? 0), (string) ($a['row']['parent_slot'] ?? ''),
                (int) ($a['row']['sort_order'] ?? 0), (int) ($a['row']['id'] ?? $a['index']),
            ] <=> [
                (int) ($b['row']['page_id'] ?? 0), $b['depth'],
                (int) ($b['row']['parent_section_id'] ?? 0), (string) ($b['row']['parent_slot'] ?? ''),
                (int) ($b['row']['sort_order'] ?? 0), (int) ($b['row']['id'] ?? $b['index']),
            ]
        );
        return array_column($indexed, 'row');
    }

    private function insertNavMenu(array $n): ?int
    {
        $newPageId = !empty($n['page_id']) ? ($this->idMap['pages'][(int) $n['page_id']] ?? null) : null;
        $this->db->query(
            "INSERT INTO nav_menus (label, url, sort_order, is_active, page_id, icon, target_blank)
             VALUES (:label, :url, :order, :active, :page_id, :icon, :tb)"
        );
        $this->db->bind(':label',   (string) ($n['label'] ?? ''));
        $this->db->bind(':url',     (string) ($n['url']   ?? ''));
        $this->db->bind(':order',   (int) ($n['sort_order'] ?? 0));
        $this->db->bind(':active',  (int) ($n['is_active'] ?? 1));
        $this->db->bind(':page_id', $newPageId);
        $this->db->bind(':icon',    $this->iconRefs[$n['icon'] ?? ''] ?? $n['icon'] ?? null);
        $this->db->bind(':tb',      (int) ($n['target_blank'] ?? 0));
        return $this->db->execute() ? (int) $this->db->lastInsertId() : null;
    }

    private function upsertSetting(string $key, string $jsonValue): bool
    {
        $this->db->query("REPLACE INTO settings (`key`, `value`) VALUES (:k, :v)");
        $this->db->bind(':k', $key);
        $this->db->bind(':v', $jsonValue);
        return (bool) $this->db->execute();
    }

    // ─── Backup ───────────────────────────────────────────────────────────

    /**
     * Snapshot the affected tables to a JSON file. Lightweight (no mysqldump),
     * sufficient for the restore flow which simply truncates + reinserts the
     * captured rows.
     */
    private function takePreInstallBackup(): string
    {
        $backupId = date('Ymd-His') . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
        $payload = [
            'taken_at' => date('c'),
            'tables'   => [
                'pages'        => $this->fetchAll("SELECT * FROM pages"),
                'sections'     => $this->fetchAll("SELECT * FROM sections"),
                'reusable_sections' => $this->fetchAll("SELECT * FROM reusable_sections"),
                'custom_forms' => $this->fetchAll("SELECT * FROM custom_forms"),
                'custom_form_fields' => $this->fetchAll("SELECT * FROM custom_form_fields"),
                'media'        => $this->fetchAll("SELECT * FROM media"),
                'custom_icons' => $this->fetchAll("SELECT * FROM custom_icons"),
                'nav_menus'    => $this->fetchAll("SELECT * FROM nav_menus"),
                'settings'     => $this->fetchAll("SELECT * FROM settings"),
            ],
        ];
        $path = $this->backupsRoot . '/' . $backupId . '.json';
        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (file_put_contents($path, $json) !== strlen($json)) {
            throw new \RuntimeException('No se pudo guardar la copia anterior a la instalación.');
        }
        return $backupId;
    }

    private function fetchAll(string $sql): array
    {
        return $this->db->getPdo()->query($sql)->fetchAll(\PDO::FETCH_ASSOC);
    }

    // ─── Misc ─────────────────────────────────────────────────────────────

    private function fetchExistingPageSlugs(): array
    {
        $this->db->query("SELECT slug FROM pages");
        $out = [];
        foreach ($this->db->resultSet() ?: [] as $r) $out[(string) $r->slug] = true;
        return $out;
    }

    public static function rrmdir(string $dir): void
    {
        if (!is_dir($dir)) return;
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            /** @var \SplFileInfo $f */
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($dir);
    }

    /**
     * Restore a pre-install backup. Hard restore — truncates + reinserts
     * the affected tables. Only callable from the controller after explicit
     * confirmation.
     */
    public function restorePreInstallBackup(string $backupId): void
    {
        if (!preg_match('/^[0-9]{8}-[0-9]{6}-[a-f0-9]{4}$/', $backupId)) {
            throw new \InvalidArgumentException('Backup id inválido.');
        }
        $path = $this->backupsRoot . '/' . $backupId . '.json';
        if (!is_file($path)) throw new \RuntimeException('Backup no encontrado.');

        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data) || empty($data['tables'])) {
            throw new \RuntimeException('Backup corrupto.');
        }

        $pdo = $this->db->getPdo();
        $pdo->beginTransaction();
        try {
            // Order matters: child tables first.
            $pdo->exec("SET FOREIGN_KEY_CHECKS=0");
            foreach (['sections', 'pages', 'nav_menus', 'custom_icons', 'media', 'settings', 'custom_form_fields', 'custom_forms', 'reusable_sections'] as $tbl) {
                if (!array_key_exists($tbl, $data['tables'])) continue;
                $pdo->exec("DELETE FROM $tbl");
            }
            foreach ($data['tables'] as $tbl => $rows) {
                if (!is_array($rows)) continue;
                foreach ($rows as $row) {
                    $cols = array_keys($row);
                    $colsSql = '`' . implode('`,`', $cols) . '`';
                    $vals = ':' . implode(', :', $cols);
                    $pdo->prepare("INSERT INTO `$tbl` ($colsSql) VALUES ($vals)")
                        ->execute(array_combine(array_map(fn($c) => ':' . $c, $cols), array_values($row)));
                }
            }
            $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
            throw $e;
        }

        (new CustomIconModel())->regenerateManifest();
        (new \App\Core\CacheService())->clearAll();
    }
}
