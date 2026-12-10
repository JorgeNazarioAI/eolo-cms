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
namespace App\Models;

use App\Core\Database;

class MediaModel
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Listing for the media library.
     *
     * @param string|int|null $folder_id 'root' for top-level, an int id, or null for all.
     * @param string $kind  'image' (default, hides icons from generic pickers),
     *                      'icon' (only icons), or 'all' (every row including icons).
     */
    public function getAll($folder_id = null, string $kind = 'image')
    {
        $kindClause = match ($kind) {
            'all'   => '',
            'icon'  => " AND kind = 'icon' ",
            'video' => " AND kind = 'video' ",
            default => " AND kind = 'image' ",
        };

        // Soft-deleted rows (deleted_at set) live in the trash and must never
        // appear in the active library or any picker.
        if ($folder_id === 'root') {
            $this->db->query("SELECT * FROM media WHERE folder_id IS NULL AND deleted_at IS NULL $kindClause ORDER BY created_at DESC");
        } elseif ($folder_id) {
            $this->db->query("SELECT * FROM media WHERE folder_id = :folder_id AND deleted_at IS NULL $kindClause ORDER BY created_at DESC");
            $this->db->bind(':folder_id', $folder_id);
        } else {
            $this->db->query("SELECT * FROM media WHERE deleted_at IS NULL $kindClause ORDER BY created_at DESC");
        }
        return $this->db->resultSet();
    }

    public function add($data)
    {
        $this->db->query("INSERT INTO media (file_path, url, thumb_url, webp_url, width, height, alt, title, mime, kind, processing_status, size, folder_id) VALUES (:file_path, :url, :thumb_url, :webp_url, :width, :height, :alt, :title, :mime, :kind, :processing_status, :size, :folder_id)");
        $this->db->bind(':file_path', $data['file_path']);
        $this->db->bind(':url', $data['url']);
        $this->db->bind(':thumb_url', $data['thumb_url'] ?? null);
        $this->db->bind(':webp_url', $data['webp_url'] ?? null);
        $this->db->bind(':width', !empty($data['width']) ? (int) $data['width'] : null);
        $this->db->bind(':height', !empty($data['height']) ? (int) $data['height'] : null);
        $this->db->bind(':alt', $data['alt'] ?? '');
        $this->db->bind(':title', $data['title'] ?? '');
        $this->db->bind(':mime', $data['mime']);
        // 'image' (default — generic uploads) or 'icon' (custom icon library).
        $this->db->bind(':kind', $data['kind'] ?? 'image');
        // 'completed' for everything ready to use; 'processing' for videos that
        // still need the background FFmpeg worker to finish.
        $this->db->bind(':processing_status', $data['processing_status'] ?? 'completed');
        $this->db->bind(':size', $data['size']);
        // Coerce empty/blank folder_id to a real NULL — an empty string from a
        // form select is rejected by an INT column under strict SQL mode.
        $folderId = $data['folder_id'] ?? null;
        $this->db->bind(':folder_id', ($folderId === '' || $folderId === null) ? null : (int) $folderId);

        if ($this->db->execute()) {
            return $this->db->lastInsertId();
        }
        return false;
    }

    // --- Background transcode worker hooks ---

    /** Stamp the start of a transcode so orphaned 'processing' rows are detectable. */
    public function markProcessingStarted($id): bool
    {
        $this->db->query("UPDATE media SET processing_status = 'processing', processing_started_at = NOW() WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->execute();
    }

    /**
     * Finalise a successfully transcoded video: point the row at the compressed
     * MP4 + generated thumbnail and flip it back to 'completed'.
     * $data: file_path, url, thumb_url, mime, size.
     */
    public function markProcessed($id, array $data): bool
    {
        $this->db->query("UPDATE media SET file_path = :file_path, url = :url, thumb_url = :thumb_url, mime = :mime, size = :size, processing_status = 'completed' WHERE id = :id");
        $this->db->bind(':file_path', $data['file_path']);
        $this->db->bind(':url', $data['url']);
        $this->db->bind(':thumb_url', $data['thumb_url'] ?? null);
        $this->db->bind(':mime', $data['mime'] ?? 'video/mp4');
        $this->db->bind(':size', $data['size'] ?? 0);
        $this->db->bind(':id', $id);
        return $this->db->execute();
    }

    /** Mark a transcode as failed so the library can show an error state. */
    public function markFailed($id): bool
    {
        $this->db->query("UPDATE media SET processing_status = 'failed' WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->execute();
    }

    public function findById($id)
    {
        $this->db->query("SELECT * FROM media WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->single();
    }

    /**
     * Batch-load several media rows by ID. Returns a map keyed by id.
     * Used by the frontend section preparer so a page with N images
     * issues ONE query instead of N.
     */
    public function findByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (empty($ids)) return [];

        // Build "?, ?, ?" placeholders with positional binds.
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $this->db->query("SELECT * FROM media WHERE id IN ($placeholders)");
        foreach ($ids as $i => $id) {
            $this->db->bind($i + 1, $id);
        }
        $rows = $this->db->resultSet() ?: [];

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->id] = $row;
        }
        return $map;
    }

    /** Return the places where each selected file is used, in one content scan. */
    public function usageIndex(array $files): array
    {
        if (!$files) return [];
        $usage = [];
        $byPath = [];
        foreach ($files as $file) {
            $id = (int) $file->id;
            $usage[$id] = [];
            foreach ([$file->url ?? '', $file->thumb_url ?? '', $file->file_path ?? ''] as $url) {
                $path = $this->uploadPath((string) $url);
                if ($path !== null) $byPath[$path][$id] = true;
            }
        }

        $pdo = $this->db->getPdo();
        $tables = array_flip($pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN));
        $sources = [
            ['sections', "SELECT p.title AS label,s.content_json,s.settings_json FROM sections s JOIN pages p ON p.id=s.page_id", 'Página'],
            ['reusable_sections', "SELECT name AS label,content_json,settings_json FROM reusable_sections", 'Bloque global'],
            ['page_working_versions', "SELECT p.title AS label,w.payload_json FROM page_working_versions w JOIN pages p ON p.id=w.page_id", 'Borrador'],
            ['page_revisions', "SELECT p.title AS label,r.payload_json FROM page_revisions r JOIN pages p ON p.id=r.page_id", 'Historial'],
            ['blog_posts', "SELECT title AS label,featured_image_id,content FROM blog_posts", 'Blog'],
            ['seo_meta', "SELECT CONCAT(entity_type,' #',entity_id) AS label,og_image,og_image_id AS media_id FROM seo_meta", 'SEO'],
            ['custom_icons', "SELECT label,media_id FROM custom_icons", 'Icono'],
            ['settings', 'SELECT `key` AS label,value AS content_json FROM settings', 'Configuración'],
            ['apps', "SELECT name AS label,settings AS settings_json FROM apps", 'Aplicación'],
        ];
        foreach ($sources as [$table, $sql, $kind]) {
            if (!isset($tables[$table])) continue;
            $result = $pdo->query($sql);
            while ($row = $result->fetch(\PDO::FETCH_ASSOC)) {
                $label = $kind . ': ' . $row['label'];
                unset($row['label']);
                $this->indexMediaReferences($row, $label, $usage, $byPath);
            }
        }
        return array_map('array_keys', $usage);
    }

    private function indexMediaReferences(array $fields, string $label, array &$usage, array $byPath): void
    {
        $fields = $this->decodeReferenceFields($fields);
        foreach (\App\Core\SectionMedia::idsFrom($fields) as $id) {
            if (isset($usage[$id])) $usage[$id][$label] = true;
        }
        array_walk_recursive($fields, function ($value) use ($label, &$usage, $byPath): void {
            if (!is_string($value) || !str_contains($value, 'uploads/')) return;
            $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            preg_match_all('~(?:^|/)uploads/[^\s"\'<>,;)]+~', $value, $matches);
            foreach ($matches[0] as $url) {
                $path = $this->uploadPath($url);
                foreach ($byPath[$path] ?? [] as $id => $_) $usage[$id][$label] = true;
            }
        });
    }

    private function decodeReferenceFields(array $fields): array
    {
        foreach ($fields as $key => &$value) {
            if (is_string($value) && str_ends_with((string) $key, '_json')) {
                $decoded = json_decode($value, true);
                if (is_array($decoded)) $value = $decoded;
            }
            if (is_array($value)) $value = $this->decodeReferenceFields($value);
        }
        return $fields;
    }

    private function uploadPath(string $url): ?string
    {
        $path = parse_url($url, PHP_URL_PATH);
        if (!is_string($path)) return null;
        $path = rawurldecode('/' . ltrim($path, '/'));
        $start = strpos($path, '/uploads/');
        return $start === false ? null : substr($path, $start);
    }

    public function delete($id)
    {
        $this->db->query("DELETE FROM media WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->execute();
    }

    // --- Soft delete / Trash ---

    /**
     * Normalise a list of IDs to a clean, deduped array of positive ints.
     * Empty result means "nothing to do" — callers should bail early.
     */
    private function normalizeIds(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids))));
    }

    /** Move a single file to the trash (reversible). */
    public function softDelete($id): bool
    {
        $this->db->query("UPDATE media SET deleted_at = NOW() WHERE id = :id AND deleted_at IS NULL");
        $this->db->bind(':id', $id);
        return $this->db->execute();
    }

    /** Move a batch of files to the trash. Returns false on empty input. */
    public function softDeleteBatch(array $ids): bool
    {
        $ids = $this->normalizeIds($ids);
        if (empty($ids)) return false;
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $this->db->query("UPDATE media SET deleted_at = NOW() WHERE id IN ($placeholders) AND deleted_at IS NULL");
        foreach ($ids as $i => $id) {
            $this->db->bind($i + 1, $id);
        }
        return $this->db->execute();
    }

    /** All trashed rows. $kind: 'all' (default), 'image', or 'icon'. */
    public function getTrashed(string $kind = 'all')
    {
        $kindClause = match ($kind) {
            'icon'  => " AND kind = 'icon' ",
            'image' => " AND kind = 'image' ",
            default => '',
        };
        $this->db->query("SELECT * FROM media WHERE deleted_at IS NOT NULL $kindClause ORDER BY deleted_at DESC");
        return $this->db->resultSet();
    }

    /** Restore a single file from the trash to the active library. */
    public function restore($id): bool
    {
        $this->db->query("UPDATE media SET deleted_at = NULL WHERE id = :id AND deleted_at IS NOT NULL");
        $this->db->bind(':id', $id);
        return $this->db->execute();
    }

    /** Restore a batch of files from the trash. Returns false on empty input. */
    public function restoreBatch(array $ids): bool
    {
        $ids = $this->normalizeIds($ids);
        if (empty($ids)) return false;
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $this->db->query("UPDATE media SET deleted_at = NULL WHERE id IN ($placeholders) AND deleted_at IS NOT NULL");
        foreach ($ids as $i => $id) {
            $this->db->bind($i + 1, $id);
        }
        return $this->db->execute();
    }

    /** Permanently delete a batch of rows from the DB. Returns false on empty input. */
    public function deletePermanentBatch(array $ids): bool
    {
        $ids = $this->normalizeIds($ids);
        if (empty($ids)) return false;
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $this->db->query("DELETE FROM media WHERE id IN ($placeholders)");
        foreach ($ids as $i => $id) {
            $this->db->bind($i + 1, $id);
        }
        return $this->db->execute();
    }

    /**
     * Remove the physical files backing a set of media rows: the original in
     * /uploads (file_path is the absolute server path) and the thumbnail in
     * /uploads/thumbs (thumb_url is web-relative, resolved against the public
     * dir). Best-effort — missing files are ignored. Does NOT touch the DB.
     *
     * Single source of truth for on-disk cleanup: MediaController and the
     * permanent-delete orphan sweep both funnel through here so the path
     * resolution can never drift between call sites.
     *
     * @param array<object> $rows media rows (need ->file_path and ->thumb_url)
     */
    public function deletePhysicalFiles(array $rows): void
    {
        $publicDir = defined('PUBLICROOT') ? PUBLICROOT : (is_dir(APPROOT . '/public') ? APPROOT . '/public' : APPROOT);
        $mediaRoot = realpath($publicDir . '/uploads');
        if ($mediaRoot === false) return;
        foreach ($rows as $row) {
            foreach ([$row->file_path ?? '', $row->thumb_url ?? '', $row->webp_url ?? ''] as $url) {
                $relative = $this->uploadPath((string) $url);
                if ($relative === null) continue;
                $path = $publicDir . $relative;
                $real = realpath($path);
                if ($real !== false && str_starts_with($real, $mediaRoot . DIRECTORY_SEPARATOR) && is_file($real)) {
                    @unlink($path);
                }
            }
        }
    }

    /**
     * Fully purge a set of media ids — DB rows AND their files. The row is
     * loaded first so we still know the paths, files are unlinked only after
     * the DB delete succeeds (a failed delete must not leave a live row
     * pointing at a vanished file). Returns false on empty input / failure.
     */
    public function purgePermanent(array $ids): bool
    {
        $ids = $this->normalizeIds($ids);
        if (empty($ids)) return false;

        $rows = $this->findByIds($ids);
        if (!$this->deletePermanentBatch($ids)) {
            return false;
        }
        $this->deletePhysicalFiles($rows);
        return true;
    }

    /** Only hydrate assets referenced by the editor, independent of library size. */
    public function forSections(array $sections): array
    {
        $ids = [];
        foreach ($sections as $section) {
            foreach (['content_json', 'settings_json'] as $key) {
                $ids = array_merge($ids, \App\Core\SectionMedia::idsFrom($section->{$key} ?? null));
            }
        }
        return array_values(array_filter($this->findByIds($ids), static fn ($file) => empty($file->deleted_at)));
    }

    /** Breadcrumbs also guard against corrupt parent loops. */
    public function folderTrail(?int $id): array
    {
        $trail = [];
        $seen = [];
        while ($id) {
            if (isset($seen[$id])) {
                throw new \DomainException('No se pudo resolver la ruta de la carpeta.');
            }
            $seen[$id] = true;
            $folder = $this->getFolder($id);
            if (!$folder) {
                throw new \DomainException('La carpeta ya no está disponible. Vuelve a la biblioteca.');
            }
            array_unshift($trail, ['id' => (int) $folder->id, 'name' => $folder->name]);
            $id = $folder->parent_id ? (int) $folder->parent_id : null;
        }
        return $trail;
    }

    public function allFolderOptions(): array
    {
        $this->db->query('SELECT * FROM media_folders ORDER BY name ASC');
        $folders = $this->db->resultSet() ?: [];
        foreach ($folders as $folder) {
            $folder->path = implode(' › ', array_column($this->folderTrail((int) $folder->id), 'name'));
        }
        usort($folders, static fn ($a, $b) => strnatcasecmp($a->path, $b->path));
        return $folders;
    }

    /** Public metadata only. Never expose file_path through the picker. */
    public function pickerItem(object $file): array
    {
        return [
            'id' => (int) $file->id,
            'url' => $file->url,
            'preview_url' => $file->thumb_url ?: $file->url,
            'title' => $file->title ?: basename($file->url),
            'mime' => $file->mime,
            'alt' => $file->alt ?? '',
            'folder_id' => $file->folder_id ? (int) $file->folder_id : null,
        ];
    }

    public function browse(?int $folder, string $search, bool $global, string $kind, int $offset): array
    {
        $trail = $this->folderTrail($folder);
        $where = ["deleted_at IS NULL", "kind = :kind"];
        $params = [':kind' => $kind === 'video' ? 'video' : 'image'];
        if (!$global) {
            $where[] = $folder ? 'folder_id = :folder' : 'folder_id IS NULL';
            if ($folder) $params[':folder'] = $folder;
        }
        if ($search !== '') {
            // LOCATE treats %, _ and backslashes as literal search characters.
            $where[] = 'LOCATE(:search, title) > 0';
            $params[':search'] = $search;
        }
        $limit = 36;
        $offset = max(0, $offset);
        $this->db->query('SELECT id,url,thumb_url,title,mime,alt,folder_id FROM media WHERE '
            . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT ' . ($limit + 1) . ' OFFSET ' . $offset);
        foreach ($params as $key => $value) $this->db->bind($key, $value);
        $rows = $this->db->resultSet();
        if ($rows === false) throw new \RuntimeException('Media listing failed');
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        $paths = [];
        $items = [];
        foreach ($rows as $file) {
            $item = $this->pickerItem($file);
            $parent = $item['folder_id'] ?? 0;
            $paths[$parent] ??= array_merge(['Biblioteca'], array_column($this->folderTrail($item['folder_id']), 'name'));
            $item['path'] = implode(' › ', $paths[$parent]);
            $items[] = $item;
        }
        return [
            'folder_id' => $folder, 'trail' => $trail,
            'folders' => $search === '' && !$global ? array_map(static fn ($f) => ['id' => (int) $f->id, 'name' => $f->name], $this->getFolders($folder) ?: []) : [],
            'items' => $items, 'next_offset' => $more ? $offset + $limit : null,
        ];
    }

    public function locatePickerItem(?int $id, string $url, string $kind): ?object
    {
        if (!$id && $url === '') return null;
        $this->db->query('SELECT id,url,thumb_url,title,mime,alt,folder_id FROM media WHERE deleted_at IS NULL AND kind = :kind AND '
            . ($id ? 'id = :value' : 'url = :value') . ' LIMIT 1');
        $this->db->bind(':kind', $kind === 'video' ? 'video' : 'image');
        $this->db->bind(':value', $id ?: $url);
        return $this->db->single() ?: null;
    }

    // --- Folder Management ---

    public function getFolders($parent_id = null)
    {
        if ($parent_id) {
            $this->db->query("SELECT * FROM media_folders WHERE parent_id = :parent_id ORDER BY name ASC");
            $this->db->bind(':parent_id', $parent_id);
        } else {
            $this->db->query("SELECT * FROM media_folders WHERE parent_id IS NULL ORDER BY name ASC");
        }
        return $this->db->resultSet();
    }

    public function createFolder($name, $parent_id = null)
    {
        $this->db->query("INSERT INTO media_folders (name, parent_id) VALUES (:name, :parent_id)");
        $this->db->bind(':name', $name);
        $this->db->bind(':parent_id', $parent_id);
        return $this->db->execute();
    }

    public function deleteFolder($id)
    {
        $this->db->query("DELETE FROM media_folders WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->execute();
    }

    public function getFolder($id)
    {
        $this->db->query("SELECT * FROM media_folders WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->single();
    }

    public function moveToFileFolder($file_id, $folder_id)
    {
        $this->db->query("UPDATE media SET folder_id = :folder_id WHERE id = :id");
        $this->db->bind(':folder_id', $folder_id === 'root' ? null : $folder_id);
        $this->db->bind(':id', $file_id);
        return $this->db->execute();
    }
}
