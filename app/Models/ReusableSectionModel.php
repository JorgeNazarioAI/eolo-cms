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

/**
 * Global / reusable blocks (Page Builder Fase 6.3).
 *
 * A reusable block stores a section's content once; pages reference it via
 * sections.reusable_id. Editing the block propagates to every page that
 * references it. Each referencing section keeps its own content_json as a
 * frozen snapshot, used as a graceful fallback if the block is removed.
 */
class ReusableSectionModel
{
    private $db;
    private ?array $columns = null;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** All reusable blocks (most recent first) for the library picker. */
    public function getAll(bool $includeArchived = false): array
    {
        $where = $this->hasColumn('archived_at') && !$includeArchived ? ' WHERE archived_at IS NULL' : '';
        $hasThumbnail = $this->hasColumn('thumbnail_media_id');
        $thumbnail = $hasThumbnail ? ', m.url AS thumbnail_url' : ', NULL AS thumbnail_url';
        $join = $hasThumbnail ? ' LEFT JOIN media m ON m.id=r.thumbnail_media_id AND m.deleted_at IS NULL' : '';
        $this->db->query("SELECT r.*,
                    (SELECT COUNT(*) FROM sections s WHERE s.reusable_id=r.id AND s.deleted_at IS NULL) AS references_count{$thumbnail}
                FROM reusable_sections r{$join}{$where} ORDER BY r.updated_at DESC");
        return $this->db->resultSet() ?: [];
    }

    /** One block with decoded content/settings, or null. */
    public function getById($id)
    {
        $this->db->query("SELECT * FROM reusable_sections WHERE id = :id");
        $this->db->bind(':id', $id);
        $row = $this->db->single();
        if ($row) {
            $row->settings = json_decode($row->settings_json);
            $row->content  = json_decode($row->content_json);
        }
        return $row;
    }

    /** Create a block from raw JSON strings. Returns the new id or false. */
    public function create(string $name, string $type, string $contentJson, string $settingsJson, array $metadata = [])
    {
        if ($this->hasColumn('category')) {
            $this->db->query("INSERT INTO reusable_sections (name, type, content_json, settings_json, category, description, thumbnail_media_id) VALUES (:name, :type, :content, :settings, :category, :description, :thumbnail)");
            $this->db->bind(':category', mb_substr(trim((string) ($metadata['category'] ?? 'general')), 0, 80));
            $this->db->bind(':description', mb_substr(trim((string) ($metadata['description'] ?? '')), 0, 500));
            $thumbnail = filter_var($metadata['thumbnail_media_id'] ?? null, FILTER_VALIDATE_INT);
            $this->db->bind(':thumbnail', $thumbnail && $thumbnail > 0 ? $thumbnail : null);
        } else {
            $this->db->query("INSERT INTO reusable_sections (name, type, content_json, settings_json) VALUES (:name, :type, :content, :settings)");
        }
        $this->db->bind(':name', $name);
        $this->db->bind(':type', $type);
        $this->db->bind(':content', $contentJson);
        $this->db->bind(':settings', $settingsJson);
        if ($this->db->execute()) {
            $id = (int) $this->db->lastInsertId();
            if (($block = $this->getById($id)) && $this->versionTableExists()) {
                $block->content_json = $contentJson;
                $block->settings_json = $settingsJson;
                $this->recordVersion($block, (int) ($block->version ?? 1));
            }
            (new \App\Core\CacheService())->clearAll();
            return $id;
        }
        return false;
    }

    public function updateMetadata(int $id, string $name, string $category, string $description, ?int $thumbnailMediaId = null, ?int $expectedVersion = null): bool
    {
        if (!$this->hasColumn('category')) return false;
        $block = $this->getById($id);
        if (!$block) return false;
        $block->name = mb_substr(trim($name), 0, 150);
        $block->category = mb_substr(trim($category) ?: 'general', 0, 80);
        $block->description = mb_substr(trim($description), 0, 500);
        $block->thumbnail_media_id = $thumbnailMediaId && $thumbnailMediaId > 0 ? $thumbnailMediaId : null;
        $pdo = $this->db->getPdo();
        $versioned = $this->hasColumn('version') && $this->versionTableExists();
        if ($expectedVersion !== null && (int) ($block->version ?? 1) !== $expectedVersion) return false;
        $nextVersion = $versioned ? (int) $block->version + 1 : (int) ($block->version ?? 1);
        try {
            if ($versioned) $pdo->beginTransaction();
            $statement = $pdo->prepare('UPDATE reusable_sections SET name=?,category=?,description=?,thumbnail_media_id=?' . ($versioned ? ',version=?' : '') . ' WHERE id=?' . ($expectedVersion !== null && $versioned ? ' AND version=?' : ''));
            $values = [$block->name, $block->category, $block->description, $block->thumbnail_media_id];
            if ($versioned) $values[] = $nextVersion;
            $values[] = $id;
            if ($expectedVersion !== null && $versioned) $values[] = $expectedVersion;
            $statement->execute($values);
            if ($statement->rowCount() !== 1) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                return false;
            }
            if ($versioned) {
                $block->version = $nextVersion;
                $this->recordVersion($block, $nextVersion);
                $pdo->commit();
            }
            (new \App\Core\CacheService())->clearAll();
            return true;
        } catch (\Throwable) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            return false;
        }
    }

    public function archive(int $id, ?int $expectedVersion = null): bool
    {
        if (!$this->hasColumn('archived_at')) return false;
        $sql = 'UPDATE reusable_sections SET archived_at=NOW() WHERE id=:id AND archived_at IS NULL';
        if ($expectedVersion !== null && $this->hasColumn('version')) $sql .= ' AND version=:version';
        $this->db->query($sql);
        $this->db->bind(':id', $id);
        if ($expectedVersion !== null && $this->hasColumn('version')) $this->db->bind(':version', $expectedVersion);
        $ok = (bool) $this->db->execute() && $this->db->rowCount() === 1;
        if ($ok) (new \App\Core\CacheService())->clearAll();
        return $ok;
    }

    public function duplicate(int $id, string $name): int|false
    {
        $block = $this->getById($id);
        if (!$block) return false;
        return $this->create($name, (string) $block->type, (string) $block->content_json, (string) $block->settings_json, [
            'category' => $block->category ?? 'general', 'description' => $block->description ?? '',
            'thumbnail_media_id' => $block->thumbnail_media_id ?? null,
        ]);
    }

    private function hasColumn(string $name): bool
    {
        if ($this->columns === null) {
            $this->columns = [];
            try {
                foreach ($this->db->getPdo()->query('SHOW COLUMNS FROM reusable_sections')->fetchAll(\PDO::FETCH_ASSOC) as $column) {
                    $this->columns[(string) $column['Field']] = true;
                }
            } catch (\Throwable) {
                return false;
            }
        }
        return isset($this->columns[$name]);
    }

    private function versionTableExists(): bool
    {
        try {
            return (bool) $this->db->getPdo()->query("SHOW TABLES LIKE 'reusable_component_versions'")->fetchColumn();
        } catch (\Throwable) {
            return false;
        }
    }

    private function recordVersion(object $block, int $version): void
    {
        if (!$this->versionTableExists()) return;
        $statement = $this->db->getPdo()->prepare('INSERT INTO reusable_component_versions (reusable_id,version,name,type,category,description,thumbnail_media_id,content_json,settings_json,created_at) VALUES (?,?,?,?,?,?,?,?,?,NOW())');
        $statement->execute([
            (int) $block->id, $version, (string) $block->name, (string) $block->type,
            (string) ($block->category ?? 'general'), (string) ($block->description ?? ''),
            $block->thumbnail_media_id ?? null, (string) $block->content_json, (string) $block->settings_json,
        ]);
    }

    /** Immutable snapshots, newest first. */
    public function versions(int $id): array
    {
        if (!$this->versionTableExists()) return [];
        $statement = $this->db->getPdo()->prepare('SELECT * FROM reusable_component_versions WHERE reusable_id=? ORDER BY version DESC');
        $statement->execute([$id]);
        return $statement->fetchAll(\PDO::FETCH_OBJ) ?: [];
    }

    public function version(int $id, int $version): ?object
    {
        if ($version < 1 || !$this->versionTableExists()) return null;
        $statement = $this->db->getPdo()->prepare('SELECT * FROM reusable_component_versions WHERE reusable_id=? AND version=?');
        $statement->execute([$id, $version]);
        return $statement->fetch(\PDO::FETCH_OBJ) ?: null;
    }

    /** Load referenced snapshots in one query for a page revision capture. */
    public function snapshotsForSections(array $sections): array
    {
        if (!$this->versionTableExists()) return [];
        $pairs = [];
        foreach ($sections as $section) {
            $id = (int) ($section['reusable_id'] ?? 0);
            $version = (int) ($section['reusable_version'] ?? 0);
            if ($id > 0 && $version > 0) $pairs[$id . ':' . $version] = [$id, $version];
        }
        if (!$pairs) return [];
        $where = implode(' OR ', array_fill(0, count($pairs), '(reusable_id=? AND version=?)'));
        $params = [];
        foreach ($pairs as [$id, $version]) array_push($params, $id, $version);
        $statement = $this->db->getPdo()->prepare("SELECT * FROM reusable_component_versions WHERE {$where}");
        $statement->execute($params);
        $rows = [];
        foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) as $row) $rows[$row['reusable_id'] . ':' . $row['version']] = $row;
        return $rows;
    }

    /** Restore a previous snapshot as a new immutable version. */
    public function restoreVersion(int $id, int $version): bool
    {
        if ($version < 1 || !$this->hasColumn('version') || !$this->versionTableExists()) return false;
        $pdo = $this->db->getPdo();
        $statement = $pdo->prepare('SELECT * FROM reusable_component_versions WHERE reusable_id=? AND version=?');
        $statement->execute([$id, $version]);
        $snapshot = $statement->fetch(\PDO::FETCH_OBJ);
        $block = $this->getById($id);
        if (!$snapshot || !$block) return false;
        $nextVersion = (int) $block->version + 1;
        try {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE reusable_sections SET name=?,type=?,category=?,description=?,thumbnail_media_id=?,content_json=?,settings_json=?,version=? WHERE id=?')
                ->execute([$snapshot->name, $snapshot->type, $snapshot->category, $snapshot->description, $snapshot->thumbnail_media_id, $snapshot->content_json, $snapshot->settings_json, $nextVersion, $id]);
            $block->name = $snapshot->name;
            $block->type = $snapshot->type;
            $block->category = $snapshot->category;
            $block->description = $snapshot->description;
            $block->thumbnail_media_id = $snapshot->thumbnail_media_id;
            $block->content_json = $snapshot->content_json;
            $block->settings_json = $snapshot->settings_json;
            $block->version = $nextVersion;
            $this->recordVersion($block, $nextVersion);
            if ($this->hasColumnOnTable('sections', 'reusable_version')) $this->publishVersionToReferences($pdo, $id, $nextVersion);
            $pdo->commit();
            (new \App\Core\CacheService())->clearAll();
            return true;
        } catch (\Throwable) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            return false;
        }
    }

    private function hasColumnOnTable(string $table, string $column): bool
    {
        if (!in_array($table, ['sections'], true)) return false;
        try {
            $statement = $this->db->getPdo()->query("SHOW COLUMNS FROM `{$table}` LIKE " . $this->db->getPdo()->quote($column));
            return (bool) $statement->fetch();
        } catch (\Throwable) {
            return false;
        }
    }

    private function publishVersionToReferences(\PDO $pdo, int $id, int $version): void
    {
        $pdo->prepare('UPDATE sections SET reusable_version=? WHERE reusable_id=?')->execute([$version, $id]);
        $query = $pdo->prepare('SELECT DISTINCT page_id FROM sections WHERE reusable_id=? AND deleted_at IS NULL');
        $query->execute([$id]);
        $pageIds = array_map('intval', $query->fetchAll(\PDO::FETCH_COLUMN));
        $bump = $pdo->prepare('UPDATE pages SET edit_version=edit_version+1,updated_at=updated_at WHERE id=?');
        $revisions = new \App\Services\PageRevisionService();
        foreach ($pageIds as $pageId) {
            $bump->execute([$pageId]);
            if (!$revisions->record($pageId, null, 'manual', false)) {
                throw new \RuntimeException('No se pudo guardar el historial de una página referenciada.');
            }
        }
    }

    /** Update a block's content; propagates to all referencing pages. */
    public function update($id, string $contentJson, string $settingsJson): bool
    {
        $block = $this->getById((int) $id);
        if (!$block) return false;
        $pdo = $this->db->getPdo();
        $versioned = $this->hasColumn('version') && $this->versionTableExists() && $this->hasColumnOnTable('sections', 'reusable_version');
        $nextVersion = $versioned ? (int) $block->version + 1 : (int) ($block->version ?? 1);
        try {
            if ($versioned) $pdo->beginTransaction();
            $statement = $pdo->prepare('UPDATE reusable_sections SET content_json=?, settings_json=?' . ($versioned ? ',version=?' : '') . ' WHERE id=?');
            $values = [$contentJson, $settingsJson];
            if ($versioned) $values[] = $nextVersion;
            $values[] = (int) $id;
            $statement->execute($values);
            if ($versioned) {
                $block->content_json = $contentJson;
                $block->settings_json = $settingsJson;
                $block->version = $nextVersion;
                $this->recordVersion($block, $nextVersion);
                $this->publishVersionToReferences($pdo, (int) $id, $nextVersion);
                $pdo->commit();
            }
            $result = true;
        } catch (\Throwable) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            return false;
        }
        // Whole-cache purge keeps it simple + consistent with the rest of the
        // app (every section write already calls clearAll()).
        if ($result) (new \App\Core\CacheService())->clearAll();
        return $result;
    }

    /** Rename a block. */
    public function rename($id, string $name): bool
    {
        $block = $this->getById((int) $id);
        if (!$block) return false;
        if ($this->hasColumn('category')) {
            return $this->updateMetadata((int) $id, $name, (string) ($block->category ?? 'general'), (string) ($block->description ?? ''), isset($block->thumbnail_media_id) ? (int) $block->thumbnail_media_id : null);
        }
        $this->db->query("UPDATE reusable_sections SET name = :name WHERE id = :id");
        $this->db->bind(':id', $id);
        $this->db->bind(':name', $name);
        return $this->db->execute();
    }

    /** How many sections currently reference this block. */
    public function countReferences($id): int
    {
        $this->db->query("SELECT COUNT(*) AS c FROM sections WHERE reusable_id = :id AND deleted_at IS NULL");
        $this->db->bind(':id', $id);
        $row = $this->db->single();
        return (int) ($row->c ?? 0);
    }

    /** @return array<int,object> Active pages that will change on update. */
    public function referencingPages($id): array
    {
        $pages = [];
        $this->db->query("SELECT DISTINCT p.id,p.title FROM sections s JOIN pages p ON p.id=s.page_id
            WHERE s.reusable_id=:id AND s.deleted_at IS NULL AND p.deleted_at IS NULL");
        $this->db->bind(':id', (int) $id);
        foreach ($this->db->resultSet() ?: [] as $page) $pages[(int) $page->id] = $page;
        try {
            if ($this->db->getPdo()->query("SHOW TABLES LIKE 'page_working_versions'")->fetchColumn()) {
                $rows = $this->db->getPdo()->query('SELECT w.page_id,w.payload_json,p.title FROM page_working_versions w JOIN pages p ON p.id=w.page_id WHERE p.deleted_at IS NULL')->fetchAll(\PDO::FETCH_ASSOC);
                foreach ($rows as $row) {
                    $payload = json_decode((string) $row['payload_json'], true);
                    foreach ($payload['sections'] ?? [] as $section) {
                        if ((int) ($section['reusable_id'] ?? 0) === (int) $id && empty($section['deleted_at'])) {
                            $page = (object) ['id' => (int) $row['page_id'], 'title' => (string) ($payload['page']['title'] ?? $row['title'])];
                            $pages[(int) $row['page_id']] = $page;
                            break;
                        }
                    }
                }
            }
        } catch (\Throwable $error) {
            app_log('[reusable_sections] draft impact lookup failed: ' . $error->getMessage());
        }
        usort($pages, static fn ($a, $b) => strcasecmp((string) $a->title, (string) $b->title));
        return array_values($pages);
    }

    /**
     * Delete a block losslessly: bake its current content into every
     * referencing section's own content_json snapshot, drop the link, then
     * remove the block. Sections keep rendering their last-known content.
     */
    public function delete($id, ?int $userId = null, ?int $expectedVersion = null): bool
    {
        $pdo = $this->db->getPdo();
        try {
            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT * FROM reusable_sections WHERE id=? FOR UPDATE');
            $lock->execute([(int) $id]);
            $block = $lock->fetch(\PDO::FETCH_ASSOC);
            if (!$block) { $pdo->rollBack(); return false; }
            if ($expectedVersion !== null && (int) ($block['version'] ?? 1) !== $expectedVersion) {
                $pdo->rollBack();
                return false;
            }
            $pages = $pdo->prepare('SELECT DISTINCT page_id FROM sections WHERE reusable_id=? AND deleted_at IS NULL');
            $pages->execute([(int) $id]);
            $pageIds = array_map('intval', $pages->fetchAll(\PDO::FETCH_COLUMN));
            // Bake the exact latest component snapshot into each section and clear
            // the version pointer in the same transaction as deleting its history.
            if ($this->versionTableExists() && $this->hasColumnOnTable('sections', 'reusable_version')) {
                $pdo->prepare('UPDATE sections s JOIN reusable_component_versions v ON v.reusable_id=s.reusable_id AND v.version=s.reusable_version
                    SET s.content_json=v.content_json,s.settings_json=v.settings_json,s.reusable_id=NULL,s.reusable_version=NULL WHERE s.reusable_id=?')
                    ->execute([(int) $id]);
                $pdo->prepare('UPDATE sections SET content_json=?,settings_json=?,reusable_id=NULL,reusable_version=NULL WHERE reusable_id=?')
                    ->execute([$block['content_json'], $block['settings_json'], (int) $id]);
            } else {
                $pdo->prepare('UPDATE sections SET content_json=?,settings_json=?,reusable_id=NULL WHERE reusable_id=?')
                    ->execute([$block['content_json'], $block['settings_json'], (int) $id]);
            }
            if ($pdo->query("SHOW TABLES LIKE 'page_working_versions'")->fetchColumn()) {
                $drafts = $pdo->query('SELECT page_id,payload_json FROM page_working_versions FOR UPDATE')->fetchAll(\PDO::FETCH_ASSOC);
                $saveDraft = $pdo->prepare('UPDATE page_working_versions SET payload_json=? WHERE page_id=?');
                foreach ($drafts as $draftRow) {
                    $payload = json_decode((string) $draftRow['payload_json'], true, 512, JSON_THROW_ON_ERROR);
                    $changed = false;
                    if (is_array($payload['sections'] ?? null)) {
                        foreach ($payload['sections'] as &$section) {
                            if ((int) ($section['reusable_id'] ?? 0) !== (int) $id) continue;
                            $section['reusable_id'] = null;
                            $section['reusable_version'] = null;
                            unset($section['reusable_name'], $section['global_hash'], $section['global_pending']);
                            $changed = true;
                        }
                        unset($section);
                    }
                    if ($changed) {
                        $pageIds[] = (int) $draftRow['page_id'];
                        $saveDraft->execute([json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), (int) $draftRow['page_id']]);
                    }
                }
            }
            $pageIds = array_values(array_unique($pageIds));
            if ($this->versionTableExists()) {
                $pdo->prepare('DELETE FROM reusable_component_versions WHERE reusable_id=?')->execute([(int) $id]);
            }
            $pdo->prepare('DELETE FROM reusable_sections WHERE id=?')->execute([(int) $id]);
            $revisions = new \App\Services\PageRevisionService();
            foreach ($pageIds as $pageId) {
                if (!$revisions->record($pageId, $userId, 'manual', true)) {
                    throw new \RuntimeException('No se pudo registrar la eliminación del bloque en una página vinculada.');
                }
            }
            $pdo->commit();
            (new \App\Core\CacheService())->clearAll();
            return true;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            app_log('[reusable_sections] atomic delete failed: ' . $error->getMessage(), ['reusable_id' => (int) $id]);
            return false;
        }
    }
}
