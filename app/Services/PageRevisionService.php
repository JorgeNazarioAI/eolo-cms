<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/** Persistent page snapshots, optimistic locking and private draft storage. */
final class PageRevisionService
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?: Database::getInstance();
    }

    public function version(int $pageId): int
    {
        $this->db->query('SELECT edit_version FROM pages WHERE id = :id');
        $this->db->bind(':id', $pageId);
        $row = $this->db->single();
        return max(1, (int) ($row->edit_version ?? 1));
    }

    /** Atomically claims the expected page version. Returns false on conflict. */
    public function claimVersion(int $pageId, int $expected): bool
    {
        $stmt = $this->db->getPdo()->prepare('UPDATE pages SET edit_version=edit_version+1, updated_at=updated_at WHERE id=? AND edit_version=? AND deleted_at IS NULL');
        $stmt->execute([$pageId, $expected]);
        return $stmt->rowCount() === 1;
    }

    /** Capture the current page, sections and SEO/category state. */
    public function capture(int $pageId): array
    {
        $pdo = $this->db->getPdo();
        $pageStmt = $pdo->prepare('SELECT * FROM pages WHERE id = ?');
        $pageStmt->execute([$pageId]);
        $page = $pageStmt->fetch(\PDO::FETCH_ASSOC);
        if (!$page) return [];
        $sectionStmt = $pdo->prepare('SELECT * FROM sections WHERE page_id = ? ORDER BY sort_order, id');
        $sectionStmt->execute([$pageId]);
        $sections = $sectionStmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($sections && $pdo->query("SHOW TABLES LIKE 'reusable_sections'")->fetchColumn()) {
            $blocks = [];
            foreach ((new \App\Models\ReusableSectionModel())->getAll() as $block) $blocks[$block->id] = (array) $block;
            foreach ($sections as &$section) {
                $block = $blocks[$section['reusable_id'] ?? 0] ?? null;
                if ($block) self::attachGlobal($section, $block);
                else self::detachGlobal($section);
            }
            unset($section);
        }
        $seo = [];
        if ($pdo->query("SHOW TABLES LIKE 'seo_meta'")->fetchColumn()) {
            $seoStmt = $pdo->prepare('SELECT * FROM seo_meta WHERE entity_type = ? AND entity_id = ? LIMIT 1');
            $seoStmt->execute(['page', $pageId]);
            $seo = $seoStmt->fetch(\PDO::FETCH_ASSOC) ?: [];
        }
        $categories = [];
        if ($pdo->query("SHOW TABLES LIKE 'page_page_categories'")->fetchColumn()) {
            $catStmt = $pdo->prepare('SELECT category_id FROM page_page_categories WHERE page_id = ? ORDER BY category_id');
            $catStmt->execute([$pageId]);
            $categories = array_map('intval', $catStmt->fetchAll(\PDO::FETCH_COLUMN));
        }
        return [
            'page' => $page,
            'sections' => $sections,
            'seo' => $seo,
            'category_ids' => $categories,
        ];
    }

    public function record(int $pageId, ?int $userId, string $kind = 'manual', bool $bumpVersion = false): bool
    {
        try {
            if ($bumpVersion) {
                $this->db->query('UPDATE pages SET edit_version = edit_version + 1 WHERE id = :id');
                $this->db->bind(':id', $pageId);
                if (!$this->db->execute()) return false;
            }
            $payload = $this->capture($pageId);
            if (!$payload) return false;
            $version = $this->version($pageId);
            $this->db->query('INSERT INTO page_revisions (page_id, user_id, version, kind, payload_json) VALUES (:p,:u,:v,:k,:j)');
            $this->db->bind(':p', $pageId);
            $this->db->bind(':u', $userId);
            $this->db->bind(':v', $version);
            $this->db->bind(':k', in_array($kind, ['manual', 'autosave', 'restore'], true) ? $kind : 'manual');
            $this->db->bind(':j', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return (bool) $this->db->execute();
        } catch (\Throwable $e) {
            app_log('[revisions] record skipped: ' . $e->getMessage(), ['page_id' => $pageId]);
            return false;
        }
    }

    public function list(int $pageId, int $limit = 20): array
    {
        try {
            $this->db->query('SELECT r.id,r.version,r.kind,r.created_at,u.name AS user_name FROM page_revisions r LEFT JOIN users u ON u.id = r.user_id WHERE r.page_id = :p ORDER BY r.created_at DESC, r.id DESC LIMIT :l');
            $this->db->bind(':p', $pageId);
            $this->db->bind(':l', max(1, min(100, $limit)));
            return $this->db->resultSet() ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Store a private autosave; it can never change the public pages row. */
    public function saveAutosave(int $pageId, int $userId, int $baseVersion, int $expected, array $payload): array
    {
        $pdo = $this->db->getPdo();
        try {
            $pdo->beginTransaction();
            $page = $pdo->prepare('SELECT edit_version FROM pages WHERE id=? AND deleted_at IS NULL FOR UPDATE');
            $page->execute([$pageId]);
            $version = (int) $page->fetchColumn();
            $row = $pdo->prepare('SELECT save_version FROM page_autosaves WHERE page_id=? AND user_id=?');
            $row->execute([$pageId, $userId]);
            $saveVersion = (int) $row->fetchColumn();
            if (!$version || $version !== $baseVersion || $saveVersion !== $expected) {
                $pdo->rollBack();
                return ['ok' => false, 'conflict' => true, 'version' => $version];
            }
            $next = $saveVersion + 1;
            $stmt = $pdo->prepare('INSERT INTO page_autosaves (page_id,user_id,base_version,save_version,payload_json)
                VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE base_version=VALUES(base_version),save_version=VALUES(save_version),payload_json=VALUES(payload_json),saved_at=CURRENT_TIMESTAMP');
            $stmt->execute([$pageId, $userId, $baseVersion, $next, json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
            $pdo->commit();
            return ['ok' => true, 'version' => $version, 'save_version' => $next];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            app_log('[revisions] autosave skipped: ' . $e->getMessage(), ['page_id' => $pageId]);
            return ['ok' => false];
        }
    }

    public function getAutosave(int $pageId, int $userId): ?array
    {
        try {
            $this->db->query('SELECT * FROM page_autosaves WHERE page_id = :p AND user_id = :u');
            $this->db->bind(':p', $pageId); $this->db->bind(':u', $userId);
            $row = $this->db->single();
            if (!$row) return null;
            $row->payload = json_decode((string) $row->payload_json, true) ?: [];
            return (array) $row;
        } catch (\Throwable $e) { return null; }
    }

    /** Clear the recovered values without reusing an autosave version number. */
    public function clearAutosave(int $pageId, int $userId, int $version): void
    {
        $this->db->getPdo()->prepare("UPDATE page_autosaves SET payload_json='{}' WHERE page_id=? AND user_id=? AND save_version=?")
            ->execute([$pageId, $userId, $version]);
    }

    /** Working rows keep live section IDs; new sections use page-local negative IDs. */
    public function working(int $pageId): array
    {
        $stmt = $this->db->getPdo()->prepare('SELECT payload_json FROM page_working_versions WHERE page_id=?');
        $stmt->execute([$pageId]);
        $json = $stmt->fetchColumn();
        return $json === false ? $this->capture($pageId) : json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    public function sectionObjects(array $draft, bool $deleted = false, bool $enabledOnly = false): array
    {
        $rows = [];
        foreach ($draft['sections'] ?? [] as $row) {
            if ($deleted !== !empty($row['deleted_at']) || ($enabledOnly && empty($row['is_enabled']))) continue;
            $row['content'] = json_decode($row['content_json'] ?? '{}');
            $row['settings'] = json_decode($row['settings_json'] ?? '{}');
            $rows[] = (object) $row;
        }
        usort($rows, static fn ($a, $b) => [$a->sort_order, $a->id] <=> [$b->sort_order, $b->id]);
        return $rows;
    }

    public function mutateWorking(int $pageId, int $userId, int $version, callable $change, ?string $revisionKind = null): array
    {
        $pdo = $this->db->getPdo();
        try {
            $pdo->beginTransaction();
            if (!$version || !$this->claimVersion($pageId, $version)) {
                $pdo->rollBack();
                return ['ok' => false, 'conflict' => true];
            }
            $draft = $this->working($pageId);
            $result = $change($draft);
            $stmt = $pdo->prepare('INSERT INTO page_working_versions (page_id,payload_json) VALUES (?,?)
                ON DUPLICATE KEY UPDATE payload_json=VALUES(payload_json)');
            $stmt->execute([$pageId, json_encode($draft, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
            if ($revisionKind !== null) $this->insertRevision($pageId, $userId, $version + 1, $revisionKind, $draft);
            $pdo->commit();
            return ['ok' => true, 'version' => $version + 1, 'value' => $result];
        } catch (\DomainException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            return ['ok' => false, 'message' => $e->getMessage(), 'code' => 422];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            app_log('[pages] working save failed: ' . $e->getMessage(), ['page_id' => $pageId]);
            return ['ok' => false];
        }
    }

    public static function globalHash(array $row): string
    {
        return hash('sha256', ($row['content_json'] ?? '') . "\0" . ($row['settings_json'] ?? ''));
    }

    public static function attachGlobal(array &$row, array $block): void
    {
        $row['reusable_id'] = (int) $block['id'];
        $row['reusable_name'] = $block['name'];
        $row['content_json'] = $block['content_json'];
        $row['settings_json'] = $block['settings_json'];
        $row['global_hash'] = self::globalHash($block);
        unset($row['global_pending']);
    }

    public static function detachGlobal(array &$row): void
    {
        $row['reusable_id'] = null;
        unset($row['reusable_name'], $row['global_hash'], $row['global_pending']);
    }

    private function insertRevision(int $pageId, ?int $userId, int $version, string $kind, array $draft): void
    {
        $stmt = $this->db->getPdo()->prepare('INSERT INTO page_revisions (page_id,user_id,version,kind,payload_json) VALUES (?,?,?,?,?)');
        $stmt->execute([$pageId, $userId, $version, $kind, json_encode($draft, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
    }

    /** Summarize the saved draft using local data only. */
    public function publicationReview(int $pageId): array
    {
        $draft = $this->working($pageId);
        $warnings = [];
        $globals = [];
        $mediaIds = [];
        $sections = array_filter($draft['sections'], static fn ($section) =>
            empty($section['deleted_at']) && !empty($section['is_enabled']));
        if (!$sections) $warnings[] = 'La página no tiene bloques visibles.';
        if (empty($draft['seo']['meta_description']) && empty($draft['page']['meta_desc'])) {
            $warnings[] = 'La página no tiene una descripción SEO propia.';
        }
        foreach ($sections as $section) {
            $label = trim((string) ($section['title'] ?? '')) ?: $section['type'];
            $content = json_decode($section['content_json'] ?? '{}', true);
            $settings = json_decode($section['settings_json'] ?? '{}', true);
            $content = is_array($content) ? $content : [];
            $settings = is_array($settings) ? $settings : [];
            [, , $errors] = \App\Core\SectionSchema::validate($section['type'], $content, $settings);
            foreach ($errors as $error) $warnings[] = $label . ' — ' . $error;
            $hasUnfinishedLink = false;
            foreach ([$content, $settings] as $fields) {
                array_walk_recursive($fields, static function ($value, $key) use (&$hasUnfinishedLink) {
                    if (is_string($value) && preg_match('/(?:^|_)(?:url|href|link)$/', (string) $key)
                        && (trim($value) === '#' || preg_match('/^(?:https?:\/\/\s*$)/i', trim($value)))) {
                        $hasUnfinishedLink = true;
                    }
                });
                foreach (\App\Core\SectionMedia::idsFrom($fields) as $id) $mediaIds[$id] = true;
            }
            if ($hasUnfinishedLink) $warnings[] = $label . ' — hay un enlace sin destino.';
        }
        foreach ($draft['sections'] as $section) {
            // A disabled section can still publish changes to a shared block.
            if (!empty($section['global_pending']) && empty($section['deleted_at']) && !empty($section['reusable_id'])) {
                $globals[(int) $section['reusable_id']] = true;
            }
        }
        if ($mediaIds) {
            $ids = array_keys($mediaIds);
            $marks = implode(',', array_fill(0, count($ids), '?'));
            $query = $this->db->getPdo()->prepare("SELECT id, alt, kind FROM media WHERE id IN ($marks) AND deleted_at IS NULL");
            $query->execute($ids);
            foreach ($query->fetchAll(\PDO::FETCH_ASSOC) as $file) {
                unset($mediaIds[(int) $file['id']]);
                if ($file['kind'] === 'image' && trim((string) $file['alt']) === '') {
                    $warnings[] = 'Revisa el texto alternativo de la imagen #' . $file['id'] . '.';
                }
            }
            foreach (array_keys($mediaIds) as $id) $warnings[] = 'El medio #' . $id . ' no está disponible.';
        }
        $affected = [];
        if ($globals) {
            $library = new \App\Models\ReusableSectionModel();
            foreach (array_keys($globals) as $id) {
                foreach ($library->referencingPages($id) as $page) $affected[$page->id] = $page->title;
            }
        }
        unset($affected[$pageId]);
        return [
            'title' => $draft['page']['title'],
            'slug' => $draft['page']['slug'],
            'warnings' => array_values(array_unique($warnings)),
            'affected_pages' => array_values($affected),
        ];
    }

    /** Publish only the saved version that the editor submitted. */
    public function publishWorking(int $pageId, int $userId, int $version): PagePublicationResult
    {
        $pdo = $this->db->getPdo();
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT * FROM pages WHERE id=? AND deleted_at IS NULL FOR UPDATE');
            $stmt->execute([$pageId]);
            $live = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$live || $version !== (int) $live['edit_version']) {
                $pdo->rollBack();
                return new PagePublicationResult(conflict: true);
            }

            $draft = $this->working($pageId);
            $data = $draft['page'];
            $data['_edit_version'] = $version;
            // Use the same clock/timezone as getBySlug() and the scheduler.
            $now = (string) $pdo->query('SELECT NOW()')->fetchColumn();
            $data['publish_at'] = $data['publish_at'] ?: $now;
            if (!empty($data['unpublish_at']) && $data['unpublish_at'] <= max($now, $data['publish_at'])) {
                throw new \DomainException('Revisa las fechas de publicación y expiración en el borrador.');
            }
            $data['status'] = $data['publish_at'] > $now ? 'SCHEDULED' : 'PUBLISHED';

            $this->insertRevision($pageId, $userId, $version, 'manual', $this->capture($pageId));
            $affected = $this->publishGlobals($draft['sections'], $pageId);
            $model = new \App\Models\PageModel();
            $result = $model->updateBundle($pageId, $data, $draft['seo'] ?? [], $draft['category_ids'] ?? [], true);
            if (!$result['ok']) throw new \RuntimeException('Page bundle could not be written.');
            $this->applySections($pageId, $draft['sections']);
            if ($live['slug'] !== $data['slug'] && $live['slug'] !== 'inicio'
                && !(new \App\Models\RedirectModel())->autoOnSlugChange($live['slug'], $data['slug'], $userId)) {
                throw new \RuntimeException('Page redirect could not be written.');
            }
            $pdo->prepare('DELETE FROM page_working_versions WHERE page_id=?')->execute([$pageId]);
            $this->insertRevision($pageId, $userId, $result['version'], 'manual', $this->capture($pageId));
            $pdo->commit();
            (new \App\Core\CacheService())->clearAll();
            return new PagePublicationResult(
                version: $result['version'],
                status: $data['status'],
                pageData: $data,
                affectedPageIds: $affected,
            );
        } catch (\DomainException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            return new PagePublicationResult(message: $e->getMessage(), errorCode: 422);
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            app_log('[pages] publish failed: ' . $e->getMessage(), ['page_id' => $pageId]);
            return new PagePublicationResult();
        }
    }

    /** Keep references shared; validate the version of each reviewed global. */
    private function publishGlobals(array &$sections, int $pageId): array
    {
        $pdo = $this->db->getPdo();
        $library = [];
        $pending = [];
        foreach ($sections as $key => $row) {
            $id = (int) ($row['reusable_id'] ?? 0);
            if (!$id) continue;
            $library[$id][] = $key;
            if (!empty($row['global_pending']) && empty($row['deleted_at'])) $pending[$id] = $row;
        }
        ksort($library);
        $affected = [];
        foreach ($library as $id => $refs) {
            $stmt = $pdo->prepare('SELECT * FROM reusable_sections WHERE id=? FOR UPDATE');
            $stmt->execute([$id]);
            $current = $stmt->fetch(\PDO::FETCH_ASSOC);
            foreach ($refs as $key) {
                $row = $sections[$key];
                if (!$current || self::globalHash($current) !== ($row['global_hash'] ?? '')) {
                    if (!empty($row['deleted_at'])) {
                        self::detachGlobal($sections[$key]);
                        continue;
                    }
                    throw new \DomainException('Cambió un bloque global. Abre el bloque y revisa qué versión quieres aplicar antes de publicar.');
                }
            }
            if (!isset($pending[$id])) continue;
            $row = $pending[$id];
            $pdo->prepare('UPDATE reusable_sections SET content_json=?, settings_json=? WHERE id=?')
                ->execute([$row['content_json'], $row['settings_json'], $id]);
            $refsStmt = $pdo->prepare('SELECT DISTINCT page_id FROM sections WHERE reusable_id=? AND page_id<>?');
            $refsStmt->execute([$id, $pageId]);
            $bump = $pdo->prepare('UPDATE pages SET edit_version=edit_version+1,updated_at=updated_at WHERE id=?');
            foreach ($refsStmt->fetchAll(\PDO::FETCH_COLUMN) as $ref) {
                if (isset($affected[$ref])) continue;
                $bump->execute([$ref]);
                $affected[$ref] = (int) $ref;
            }
        }
        return array_values($affected);
    }

    private function applySections(int $pageId, array $sections): void
    {
        $pdo = $this->db->getPdo();
        $q = $pdo->prepare('SELECT id FROM sections WHERE page_id=?');
        $q->execute([$pageId]);
        $remaining = array_fill_keys($q->fetchAll(\PDO::FETCH_COLUMN), true);
        $hasReusable = (bool) $pdo->query("SHOW COLUMNS FROM sections LIKE 'reusable_id'")->fetchColumn();
        $columns = ['title','type','sort_order','is_enabled','settings_json','content_json','deleted_at'];
        if ($hasReusable) $columns[] = 'reusable_id';
        $assignments = implode('=?,', $columns) . '=?';
        $insert = $pdo->prepare("INSERT INTO sections SET page_id=?, $assignments");
        $update = $pdo->prepare("UPDATE sections SET $assignments WHERE id=? AND page_id=?");
        foreach ($sections as $row) {
            $id = (int) $row['id'];
            $values = array_map(static fn ($key) => $row[$key] ?? null, $columns);
            if (isset($remaining[$id])) {
                $update->execute([...$values, $id, $pageId]);
                unset($remaining[$id]);
            } else {
                $insert->execute([$pageId, ...$values]);
            }
        }
        $delete = $pdo->prepare('DELETE FROM sections WHERE id=? AND page_id=?');
        foreach (array_keys($remaining) as $id) $delete->execute([$id, $pageId]);
    }

    public function unpublish(int $pageId, int $userId, int $version): array
    {
        $pdo = $this->db->getPdo();
        try {
            $pdo->beginTransaction();
            if (!$version || !$this->claimVersion($pageId, $version)) {
                $pdo->rollBack();
                return ['ok' => false, 'conflict' => true];
            }
            $this->insertRevision($pageId, $userId, $version, 'manual', $this->capture($pageId));
            $pdo->prepare("UPDATE pages SET status='DRAFT',publish_at=NULL,unpublish_at=NULL WHERE id=?")->execute([$pageId]);
            $pdo->prepare('UPDATE nav_menus SET is_active=0 WHERE page_id=? AND deleted_at IS NULL')->execute([$pageId]);
            $pdo->commit();
            (new \App\Core\CacheService())->clearAll();
            return ['ok' => true, 'version' => $version + 1];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            app_log('[pages] unpublish failed: ' . $e->getMessage(), ['page_id' => $pageId]);
            return ['ok' => false];
        }
    }

    /** Restore to the working copy. A historical global never changes the library. */
    public function restoreRevision(int $revisionId, int $pageId, int $userId, int $version): array
    {
        return $this->mutateWorking($pageId, $userId, $version, function (array &$draft) use ($revisionId, $pageId, $userId, $version) {
            $stmt = $this->db->getPdo()->prepare('SELECT payload_json FROM page_revisions WHERE id=? AND page_id=?');
            $stmt->execute([$revisionId, $pageId]);
            $payload = json_decode((string) $stmt->fetchColumn(), true);
            if (!is_array($payload) || (int) ($payload['page']['id'] ?? 0) !== $pageId) {
                throw new \DomainException('No se encontró esa revisión de la página.');
            }
            $this->insertRevision($pageId, $userId, $version, 'manual', $draft);
            $reusable = new \App\Models\ReusableSectionModel();
            foreach ($payload['sections'] as &$row) {
                if (empty($row['reusable_id'])) continue;
                $block = $reusable->getById((int) $row['reusable_id']);
                // Old revisions lack a fingerprint; use their stored fallback
                // rather than publishing a newer, unreviewed global edit.
                if (!$block || self::globalHash((array) $block) !== self::globalHash($row)) self::detachGlobal($row);
                else self::attachGlobal($row, (array) $block);
            }
            unset($row);
            $draft = $payload;
            return true;
        }, 'restore');
    }
}
