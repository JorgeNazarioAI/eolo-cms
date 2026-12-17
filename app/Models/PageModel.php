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

class PageModel
{
    private $db;

    /** Cached: does the reusable-blocks schema (Fase 6.3 migration) exist? */
    private static $reusableSupported = null;
    private static $reusableVersionsSupported = null;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Graceful degradation: the global-blocks feature requires the
     * `reusable_sections` table + `sections.reusable_id` column created by
     * database/migrate_reusable_sections.php. If that migration has not been
     * run, the page builder must keep working with the legacy (no-JOIN)
     * queries instead of breaking every section query. Checked once per
     * request and cached.
     */
    private function reusableSupported(): bool
    {
        if (self::$reusableSupported === null) {
            try {
                $stmt = $this->db->getPdo()->query("SHOW TABLES LIKE 'reusable_sections'");
                self::$reusableSupported = (bool) $stmt->fetch();
            } catch (\Throwable $e) {
                self::$reusableSupported = false;
            }
        }
        return self::$reusableSupported;
    }

    private function reusableVersionsSupported(): bool
    {
        if (self::$reusableVersionsSupported === null) {
            try {
                $pdo = $this->db->getPdo();
                $column = $pdo->query("SHOW COLUMNS FROM sections LIKE 'reusable_version'")->fetch();
                $table = $pdo->query("SHOW TABLES LIKE 'reusable_component_versions'")->fetch();
                self::$reusableVersionsSupported = (bool) ($column && $table);
            } catch (\Throwable) {
                self::$reusableVersionsSupported = false;
            }
        }
        return self::$reusableVersionsSupported;
    }

    /**
     * Get page metadata by slug
     */
    public function getBySlug($slug, $publishedOnly = true)
    {
        $sql = "SELECT * FROM pages WHERE slug = :slug AND deleted_at IS NULL";
        if ($publishedOnly) {
            $sql .= " AND status IN ('PUBLISHED', 'SCHEDULED') 
                      AND (publish_at IS NULL OR publish_at <= NOW()) 
                      AND (unpublish_at IS NULL OR unpublish_at > NOW())";
        }

        $this->db->query($sql);
        $this->db->bind(':slug', $slug);
        return $this->db->single();
    }

    public function findById($id, $includeDeleted = false)
    {
        $sql = "SELECT * FROM pages WHERE id = :id";
        if (!$includeDeleted) {
            $sql .= " AND deleted_at IS NULL";
        }
        $this->db->query($sql);
        $this->db->bind(':id', $id);
        return $this->db->single();
    }

    public function getAll($includeDeleted = false)
    {
        $sql = "SELECT * FROM pages WHERE " . ($includeDeleted ? "deleted_at IS NOT NULL" : "deleted_at IS NULL");
        $sql .= " ORDER BY sort_order ASC, created_at DESC";
        return $this->db->getPdo()->query($sql)->fetchAll();
    }

    public static function publicPath(string $slug): string
    {
        return $slug === 'inicio' ? '/' : '/' . $slug;
    }

    /**
     * Get all sections for a specific page (including disabled ones for admin)
     */
    public function getSections($pageId, $enabledOnly = true, $includeDeleted = false)
    {
        if ($this->reusableVersionsSupported()) {
            $sql = "SELECT s.*,
                           CASE WHEN s.reusable_version IS NULL THEN r.content_json ELSE v.content_json END AS r_content_json,
                           CASE WHEN s.reusable_version IS NULL THEN r.settings_json ELSE v.settings_json END AS r_settings_json,
                           COALESCE(v.name,r.name) AS reusable_name
                      FROM sections s
                      LEFT JOIN reusable_sections r ON r.id=s.reusable_id
                      LEFT JOIN reusable_component_versions v ON v.reusable_id=s.reusable_id AND v.version=s.reusable_version
                     WHERE s.page_id=:page_id";
        } elseif ($this->reusableSupported()) {
            $sql = "SELECT s.*, r.content_json AS r_content_json, r.settings_json AS r_settings_json, r.name AS reusable_name
                      FROM sections s LEFT JOIN reusable_sections r ON r.id=s.reusable_id WHERE s.page_id=:page_id";
        } else {
            $sql = "SELECT s.* FROM sections s WHERE s.page_id=:page_id";
        }
        if ($enabledOnly) {
            $sql .= " AND s.is_enabled = 1";
        }
        if (!$includeDeleted) {
            $sql .= " AND s.deleted_at IS NULL";
        }
        else {
            $sql .= " AND s.deleted_at IS NOT NULL";
        }
        // Stable sibling ordering is required by composition rows and also
        // keeps historic flat pages deterministic when sort_order ties.
        $sql .= " ORDER BY s.sort_order ASC, s.id ASC";

        $this->db->query($sql);
        $this->db->bind(':page_id', $pageId);
        $results = $this->db->resultSet();

        if ($results) {
            foreach ($results as $section) {
                $this->applyReusable($section);
            }
        }

        return $results;
    }

    public function create($data)
    {
        // Save-guard: resolve any collision (system route, taken slug, redirect)
        // to a free slug before insert, in case the editor JS was bypassed.
        $data['slug'] = $this->guardSlug($data['slug'], null);

        $this->db->query("INSERT INTO pages (title, slug, status, layout, meta_title, meta_desc, publish_at, unpublish_at) VALUES (:title, :slug, :status, :layout, :meta_title, :meta_desc, :publish_at, :unpublish_at)");
        $this->db->bind(':title', $data['title']);
        $this->db->bind(':slug', $data['slug']);
        // Draft by default as requested
        $this->db->bind(':status', 'DRAFT');
        $this->db->bind(':layout', $data['layout'] ?? 'default');
        $this->db->bind(':meta_title', $data['meta_title'] ?? '');
        $this->db->bind(':meta_desc', $data['meta_desc'] ?? '');
        $this->db->bind(':publish_at', null);
        $this->db->bind(':unpublish_at', null);

        if ($this->db->execute()) {
            if (!$this->db->getPdo()->inTransaction()) (new \App\Core\CacheService())->clearAll();
            return $this->db->lastInsertId();
        }
        return false;
    }

    public function update($id, $data)
    {
        // Save-guard: never persist a colliding slug (excludes the page itself).
        $data['slug'] = $this->guardSlug($data['slug'], (int) $id);

        $hasExpectedVersion = array_key_exists('_edit_version', $data);
        $sql = "UPDATE pages SET title = :title, slug = :slug, status = :status, layout = :layout, meta_title = :meta_title, meta_desc = :meta_desc, publish_at = :publish_at, unpublish_at = :unpublish_at";
        if ($hasExpectedVersion) $sql .= ", edit_version = edit_version + 1";
        $sql .= " WHERE id = :id";
        if ($hasExpectedVersion) $sql .= " AND edit_version = :edit_version";
        $this->db->query($sql);
        $this->db->bind(':id', $id);
        $this->db->bind(':title', $data['title']);
        $this->db->bind(':slug', $data['slug']);
        $this->db->bind(':status', $data['status']);
        $this->db->bind(':layout', $data['layout']);
        $this->db->bind(':meta_title', $data['meta_title']);
        $this->db->bind(':meta_desc', $data['meta_desc']);
        
        $publish_at = !empty($data['publish_at']) ? $data['publish_at'] : null;
        $unpublish_at = !empty($data['unpublish_at']) ? $data['unpublish_at'] : null;
        $this->db->bind(':publish_at', $publish_at);
        $this->db->bind(':unpublish_at', $unpublish_at);
        if ($hasExpectedVersion) $this->db->bind(':edit_version', max(1, (int) $data['_edit_version']));

        $result = $this->db->execute();
        // A conditional version update that touched no row is an editor
        // conflict, not a successful no-op. Callers can preserve the form and
        // ask the user to reload/compare instead of overwriting someone else's work.
        if ($result && $hasExpectedVersion && $this->db->rowCount() !== 1) return false;
        if ($result) {
            (new \App\Core\CacheService())->clearAll();
        }
        return $result;
    }

    /**
     * Persist page metadata, SEO, categories and its linked menu item as one
     * transaction. External hooks/cache invalidation are intentionally left to
     * the controller after this method returns successfully.
     */
    public function updateBundle(int $id, array $data, array $seo, array $categoryIds, bool $insidePublication = false): array
    {
        $pdo = $this->db->getPdo();
        $slug = $this->guardSlug((string) ($data['slug'] ?? ''), $id);
        if ($insidePublication && $slug !== $data['slug']) {
            throw new \DomainException('El slug dejó de estar disponible. Corrígelo en el borrador antes de publicar.');
        }
        try {
            if (!$insidePublication) $pdo->beginTransaction();
            $previous = $pdo->prepare('SELECT title, slug FROM pages WHERE id=? AND edit_version=? AND deleted_at IS NULL FOR UPDATE');
            $previous->execute([$id, max(1, (int) ($data['_edit_version'] ?? 1))]);
            $oldPage = $previous->fetch(\PDO::FETCH_ASSOC);
            if (!$oldPage) {
                if (!$insidePublication) $pdo->rollBack();
                return ['ok' => false, 'conflict' => true];
            }
            $stmt = $pdo->prepare('UPDATE pages SET title=?, slug=?, status=?, layout=?, meta_title=?, meta_desc=?, publish_at=?, unpublish_at=?, edit_version=edit_version+1 WHERE id=? AND edit_version=? AND deleted_at IS NULL');
            $stmt->execute([(string) ($data['title'] ?? ''), $slug, (string) ($data['status'] ?? 'DRAFT'), (string) ($data['layout'] ?? 'default'), $data['meta_title'] ?? null, $data['meta_desc'] ?? null, $data['publish_at'] ?? null, $data['unpublish_at'] ?? null, $id, max(1, (int) ($data['_edit_version'] ?? 1))]);
            if ($stmt->rowCount() !== 1) {
                if (!$insidePublication) $pdo->rollBack();
                return ['ok' => false, 'conflict' => true];
            }

            if ($pdo->query("SHOW TABLES LIKE 'seo_meta'")->fetchColumn()) {
                $seoModel = new SeoMetaModel();
                $seoOk = $seo === []
                    ? $seoModel->delete('page', $id)
                    : $seoModel->save('page', $id, $seo + SeoMetaModel::fromPost([]));
                if (!$seoOk) throw new \RuntimeException('Page SEO could not be written.');
            }
            if ($pdo->query("SHOW TABLES LIKE 'page_page_categories'")->fetchColumn()) {
                $this->savePageCategories($id, $categoryIds);
            }
            if ($pdo->query("SHOW TABLES LIKE 'nav_menus'")->fetchColumn()) {
                $m = $pdo->prepare('UPDATE nav_menus
                    SET label=CASE WHEN label=? THEN ? ELSE label END,
                        url=CASE WHEN ? <> ? AND url IN (?, ?) THEN ? ELSE url END,
                        is_active=?
                    WHERE page_id=? AND deleted_at IS NULL');
                $m->execute([
                    mb_substr($oldPage['title'], 0, 100), mb_substr((string) ($data['title'] ?? ''), 0, 100),
                    $oldPage['slug'], $slug, self::publicPath($oldPage['slug']), '/' . $oldPage['slug'], self::publicPath($slug),
                    (($data['status'] ?? 'DRAFT') === 'PUBLISHED') ? 1 : 0, $id,
                ]);
            }
            if (!$insidePublication) {
                $pdo->commit();
                (new \App\Core\CacheService())->clearAll();
            }
            return ['ok' => true, 'conflict' => false, 'slug' => $slug, 'version' => (int) $data['_edit_version'] + 1];
        } catch (\Throwable $e) {
            if ($insidePublication) throw $e;
            if ($pdo->inTransaction()) $pdo->rollBack();
            app_log('[pages] atomic bundle failed: ' . $e->getMessage(), ['page_id' => $id]);
            return ['ok' => false, 'conflict' => false];
        }
    }

    public function delete($id)
    {
        return $this->setTrashed((int) $id, true);
    }

    /**
     * Duplicate a page with all active sections in one shot.
     *
     *   - Title: "Copia: <original>"
     *   - Slug:  <slug>-copia (deduped via -2, -3 on collision)
     *   - Status: DRAFT (clone is never auto-published)
     *   - Sections: only deleted_at IS NULL are copied, preserving sort_order
     *
     * Returns the new page id, or false on failure.
     */
    public function duplicate($sourceId)
    {
        $src = $this->findById($sourceId);
        if (!$src) return false;

        $newTitle = mb_substr('Copia: ' . $src->title, 0, 200);
        $newSlug = $this->guardSlug(rtrim(substr($src->slug, 0, 194), '-') . '-copia', null);

        // 1. Clone the page row — status forced to DRAFT.
        $this->db->query(
            "INSERT INTO pages
               (title, slug, status, layout, meta_title, meta_desc,
                publish_at, unpublish_at)
             VALUES
               (:title, :slug, 'DRAFT', :layout, :meta_title, :meta_desc,
                NULL, NULL)"
        );
        $this->db->bind(':title',      $newTitle);
        $this->db->bind(':slug',       $newSlug);
        $this->db->bind(':layout',     $src->layout ?? 'default');
        $this->db->bind(':meta_title', $src->meta_title ?? '');
        $this->db->bind(':meta_desc',  $src->meta_desc ?? '');
        if (!$this->db->execute()) return false;

        $newId = (int) $this->db->lastInsertId();

        // 2. Clone all active sections in a single INSERT … SELECT.
        //    Excludes id (autoincrement) + created_at/updated_at (auto-set)
        //    + skipping soft-deleted sections.
        $this->db->query(
            "INSERT INTO sections
                (page_id, title, type, sort_order, is_enabled,
                 settings_json, content_json)
             SELECT :new_id, title, type, sort_order, is_enabled,
                    settings_json, content_json
               FROM sections
              WHERE page_id = :src_id AND deleted_at IS NULL
              ORDER BY sort_order ASC"
        );
        $this->db->bind(':new_id', $newId);
        $this->db->bind(':src_id', $sourceId);
        $this->db->execute();

        // 3. No cache invalidation — clone is DRAFT, public layout never sees it.
        return $newId;
    }

    /**
     * Cross-namespace save-guard. Resolves the slug against system routes,
     * existing pages and redirects in both web and command-line calls.
     */
    private function guardSlug(string $slug, ?int $excludeId): string
    {
        return (new \App\Core\SlugValidator())->resolve($slug, 'page', $excludeId);
    }

    public function restore($id)
    {
        return $this->setTrashed((int) $id, false);
    }

    private function setTrashed(int $id, bool $trashed): bool
    {
        $pdo = $this->db->getPdo();
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT deleted_at FROM pages WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $page = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$page || ($page['deleted_at'] !== null) === $trashed) {
                $pdo->commit();
                return $page !== false;
            }
            $hasMenus = $pdo->query("SHOW TABLES LIKE 'nav_menus'")->fetchColumn();
            if ($trashed) {
                $pdo->prepare('UPDATE pages SET deleted_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$id]);
                if ($hasMenus) {
                    $pdo->prepare('UPDATE nav_menus AS m JOIN pages AS p ON p.id = m.page_id
                        SET m.deleted_at = p.deleted_at WHERE p.id = ? AND m.deleted_at IS NULL')->execute([$id]);
                }
            } else {
                // Only restore links that were archived together with this page.
                if ($hasMenus) {
                    $pdo->prepare('UPDATE nav_menus SET deleted_at = NULL WHERE page_id = ? AND deleted_at = ?')
                        ->execute([$id, $page['deleted_at']]);
                }
                $pdo->prepare('UPDATE pages SET deleted_at = NULL WHERE id = ?')->execute([$id]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            app_log('[pages] page trash or restore failed: ' . $e->getMessage(), ['page_id' => $id]);
            return false;
        }
        (new \App\Core\CacheService())->clearAll();
        return true;
    }

    /**
     * Permanently delete a page and everything that belongs only to it:
     *   - its sections (MySQL ON DELETE CASCADE on sections.page_id),
     *   - its category pivots (page_page_categories, also CASCADE),
     *   - its polymorphic SEO row (seo_meta has no FK — deleted explicitly),
     *   - any media used ONLY by this page's sections (orphan sweep + file).
     *
     * Media referenced elsewhere (other pages, blog, branding, icons) is kept.
     */
    public function permanentDelete($id)
    {
        $id = (int) $id;

        // Collect the page's media BEFORE the sections vanish; the orphan check
        // runs AFTER the delete so this page never counts itself as a user.
        $cleanup    = new \App\Services\MediaCleanupService();
        $candidates = $cleanup->collectPageMediaIds($id);

        $pdo = $this->db->getPdo();
        try {
            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT id FROM pages WHERE id = ? FOR UPDATE');
            $lock->execute([$id]);
            if (!$lock->fetchColumn()) {
                $pdo->rollBack();
                return false;
            }
            if ($pdo->query("SHOW TABLES LIKE 'nav_menus'")->fetchColumn()) {
                $pdo->prepare('DELETE FROM nav_menus WHERE page_id = ?')->execute([$id]);
            }
            $pdo->prepare('DELETE FROM pages WHERE id = ?')->execute([$id]);
            // Polymorphic SEO row (no FK to cascade it).
            if (!(new SeoMetaModel($this->db))->delete('page', $id)) {
                throw new \RuntimeException('No se pudieron eliminar los datos SEO.');
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            app_log('[pages] page deletion failed: ' . $e->getMessage(), ['page_id' => $id]);
            return false;
        }

        // Purge media now orphaned by the deletion (DB rows + files on disk).
        $cleanup->purgeOrphans($candidates);

        (new \App\Core\CacheService())->clearAll();
        return true;
    }

    /* Category Management Methods */

    /** Replace the page↔category pivots, propagating failures to the caller. */
    public function savePageCategories($pageId, array $categoryIds): void
    {
        $pdo = $this->db->getPdo();
        $pdo->prepare('DELETE FROM page_page_categories WHERE page_id = ?')->execute([$pageId]);
        $ids = array_values(array_unique(array_filter(array_map('intval', $categoryIds))));
        if (!$ids) return;

        $values = implode(',', array_fill(0, count($ids), '(?, ?)'));
        $parameters = [];
        foreach ($ids as $id) array_push($parameters, (int) $pageId, $id);
        $pdo->prepare("INSERT INTO page_page_categories (page_id, category_id) VALUES $values")->execute($parameters);
    }

    /**
     * Batch loader (no N+1): categories assigned to a set of pages.
     *
     * @param int[] $pageIds
     * @return array<int,array<int,object>>  map page_id => [{id, name, slug}]
     */
    public function getPageCategories(array $pageIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $pageIds))));
        if (!$ids) return [];

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $this->db->query(
            "SELECT pc.page_id, c.id, c.name, c.slug
               FROM page_page_categories pc
               JOIN page_categories c ON c.id = pc.category_id
              WHERE pc.page_id IN ($placeholders)
              ORDER BY c.name"
        );
        foreach ($ids as $i => $id) $this->db->bind($i + 1, $id);
        $rows = $this->db->resultSet() ?: [];

        $map = [];
        foreach ($rows as $r) {
            $pid = (int) $r->page_id;
            $map[$pid] ??= [];
            $map[$pid][] = (object) ['id' => (int) $r->id, 'name' => $r->name, 'slug' => $r->slug];
        }
        return $map;
    }

    /**
     * Published pages assigned to a category — for the public category listing.
     * Mirrors getBySlug()'s visibility rules (published/scheduled, within the
     * publish window, not soft-deleted).
     *
     * @return object[]
     */
    public function getPublishedByCategory(int $categoryId): array
    {
        $this->db->query(
            "SELECT p.*
               FROM pages p
               JOIN page_page_categories pc ON pc.page_id = p.id
              WHERE pc.category_id = :cid
                AND p.deleted_at IS NULL
                AND p.status IN ('PUBLISHED', 'SCHEDULED')
                AND (p.publish_at IS NULL OR p.publish_at <= NOW())
                AND (p.unpublish_at IS NULL OR p.unpublish_at > NOW())
              ORDER BY p.created_at DESC"
        );
        $this->db->bind(':cid', $categoryId);
        return $this->db->resultSet() ?: [];
    }

    /* Section Management Methods */

    public function getSectionById($id)
    {
        if ($this->reusableVersionsSupported()) {
            $this->db->query(
                "SELECT s.*,
                        CASE WHEN s.reusable_version IS NULL THEN r.content_json ELSE v.content_json END AS r_content_json,
                        CASE WHEN s.reusable_version IS NULL THEN r.settings_json ELSE v.settings_json END AS r_settings_json,
                        COALESCE(v.name,r.name) AS reusable_name
                   FROM sections s
                   LEFT JOIN reusable_sections r ON r.id=s.reusable_id
                   LEFT JOIN reusable_component_versions v ON v.reusable_id=s.reusable_id AND v.version=s.reusable_version
                  WHERE s.id=:id"
            );
        } elseif ($this->reusableSupported()) {
            $this->db->query(
                "SELECT s.*, r.content_json AS r_content_json, r.settings_json AS r_settings_json, r.name AS reusable_name
                   FROM sections s
                   LEFT JOIN reusable_sections r ON r.id = s.reusable_id
                  WHERE s.id = :id"
            );
        } else {
            $this->db->query("SELECT * FROM sections WHERE id = :id");
        }
        $this->db->bind(':id', $id);
        return $this->applyReusable($this->db->single());
    }

    /**
     * Resolve a section row against its linked reusable block (Fase 6.3).
     * When reusable_id is set, the block's content overrides the section's own
     * snapshot (so edits propagate); otherwise the section renders its own
     * content. Always decodes content/settings into objects.
     */
    private function applyReusable($section)
    {
        if (!$section) return $section;
        if (!empty($section->reusable_id) && !empty($section->r_content_json)) {
            $section->content_json  = $section->r_content_json;
            $section->settings_json = $section->r_settings_json;
        }
        unset($section->r_content_json, $section->r_settings_json);
        $section->settings = json_decode($section->settings_json);
        $section->content  = json_decode($section->content_json);
        return $section;
    }

    public function addSection($pageId, $type)
    {
        // Get max order
        $this->db->query("SELECT MAX(sort_order) as max_order FROM sections WHERE page_id = :page_id");
        $this->db->bind(':page_id', $pageId);
        $row = $this->db->single();
        $order = ($row->max_order ?? -1) + 1;

        $this->db->query("INSERT INTO sections (page_id, type, sort_order, is_enabled, content_json, settings_json) VALUES (:page_id, :type, :sort_order, 1, '{}', '{}')");
        $this->db->bind(':page_id', $pageId);
        $this->db->bind(':type', $type);
        $this->db->bind(':sort_order', $order);
        
        if ($this->db->execute()) {
            (new \App\Core\CacheService())->clearAll();
            return $this->db->lastInsertId();
        }
        return false;
    }

    /**
     * Promote a section to a global/reusable block (Fase 6.3): create a
     * reusable_sections row from its current content and link the section to
     * it. Returns the new reusable id, or false. No-op (returns existing id)
     * if the section is already global.
     */
    public function saveSectionAsReusable($sectionId, string $name)
    {
        if (!$this->reusableSupported()) return false;
        $section = $this->getSectionById($sectionId);
        if (!$section) return false;
        if (!empty($section->reusable_id)) return (int) $section->reusable_id;

        $reusableId = (new \App\Models\ReusableSectionModel())->create(
            $name !== '' ? $name : ucfirst(str_replace('_', ' ', $section->type)),
            $section->type,
            $section->content_json ?? '{}',
            $section->settings_json ?? '{}'
        );
        if (!$reusableId) return false;

        $this->db->query("UPDATE sections SET reusable_id = :rid WHERE id = :id");
        $this->db->bind(':rid', $reusableId);
        $this->db->bind(':id', $sectionId);
        if (!$this->db->execute()) return false;
        (new \App\Core\CacheService())->clearAll();
        return (int) $reusableId;
    }

    /**
     * Insert a section that references an existing reusable block. The block's
     * current content is copied into the section as a snapshot fallback while
     * reusable_id drives what actually renders. Returns the new section id.
     */
    public function addSectionReference($pageId, $reusableId)
    {
        if (!$this->reusableSupported()) return false;
        $block = (new \App\Models\ReusableSectionModel())->getById($reusableId);
        if (!$block) return false;

        $this->db->query("SELECT MAX(sort_order) as max_order FROM sections WHERE page_id = :page_id");
        $this->db->bind(':page_id', $pageId);
        $row = $this->db->single();
        $order = ($row->max_order ?? -1) + 1;

        if ($this->reusableVersionsSupported()) {
            $this->db->query("INSERT INTO sections (page_id,reusable_id,reusable_version,type,sort_order,is_enabled,content_json,settings_json)
                              VALUES (:page_id,:rid,:rversion,:type,:sort_order,1,:content,:settings)");
            $this->db->bind(':rversion', (int) ($block->version ?? 1));
        } else {
            $this->db->query("INSERT INTO sections (page_id, reusable_id, type, sort_order, is_enabled, content_json, settings_json)
                              VALUES (:page_id, :rid, :type, :sort_order, 1, :content, :settings)");
        }
        $this->db->bind(':page_id', $pageId);
        $this->db->bind(':rid', $reusableId);
        $this->db->bind(':type', $block->type);
        $this->db->bind(':sort_order', $order);
        $this->db->bind(':content', $block->content_json ?? '{}');
        $this->db->bind(':settings', $block->settings_json ?? '{}');
        if ($this->db->execute()) {
            (new \App\Core\CacheService())->clearAll();
            return $this->db->lastInsertId();
        }
        return false;
    }

    public function updateSection($id, $content_json, $settings_json)
    {
        $this->db->query("UPDATE sections SET content_json = :content, settings_json = :settings WHERE id = :id");
        $this->db->bind(':id', $id);
        $this->db->bind(':content', $content_json);
        $this->db->bind(':settings', $settings_json);
        $result = $this->db->execute();
        if ($result) (new \App\Core\CacheService())->clearAll();
        return $result;
    }

    public function deleteSection($id)
    {
        $this->db->query("UPDATE sections SET deleted_at = CURRENT_TIMESTAMP WHERE id = :id");
        $this->db->bind(':id', $id);
        $result = $this->db->execute();
        if ($result) (new \App\Core\CacheService())->clearAll();
        return $result;
    }

    public function restoreSection($id)
    {
        $this->db->query("UPDATE sections SET deleted_at = NULL WHERE id = :id");
        $this->db->bind(':id', $id);
        $result = $this->db->execute();
        if ($result) (new \App\Core\CacheService())->clearAll();
        return $result;
    }

    public function permanentDeleteSection($id)
    {
        $this->db->query("DELETE FROM sections WHERE id = :id");
        $this->db->bind(':id', $id);
        $result = $this->db->execute();
        if ($result) (new \App\Core\CacheService())->clearAll();
        return $result;
    }

    public function toggleSection($id, $isEnabled)
    {
        $this->db->query("UPDATE sections SET is_enabled = :is_enabled WHERE id = :id");
        $this->db->bind(':id', $id);
        $this->db->bind(':is_enabled', $isEnabled ? 1 : 0);
        $result = $this->db->execute();
        if ($result) (new \App\Core\CacheService())->clearAll();
        return $result;
    }

    public function reorderSections($pageId, $orderedIds)
    {
        foreach ($orderedIds as $index => $id) {
            $this->db->query("UPDATE sections SET sort_order = :sort_order WHERE id = :id AND page_id = :page_id");
            $this->db->bind(':sort_order', $index);
            $this->db->bind(':id', $id);
            $this->db->bind(':page_id', $pageId);
            if (!$this->db->execute()) return false;
        }
        (new \App\Core\CacheService())->clearAll();
        return true;
    }

    public function duplicateSection($id)
    {
        $section = $this->getSectionById($id);
        if (!$section) return false;

        $this->db->query("UPDATE sections SET sort_order = sort_order + 1 WHERE page_id = :page_id AND sort_order > :sort_order");
        $this->db->bind(':page_id', $section->page_id);
        $this->db->bind(':sort_order', $section->sort_order);
        if (!$this->db->execute()) return false;

        // Carry the reusable link so duplicating a global block keeps it in
        // sync; only when the reusable schema exists (graceful degradation).
        if ($this->reusableVersionsSupported()) {
            $this->db->query("INSERT INTO sections (page_id,reusable_id,reusable_version,type,sort_order,is_enabled,content_json,settings_json) VALUES (:page_id,:reusable_id,:reusable_version,:type,:sort_order,:is_enabled,:content_json,:settings_json)");
            $this->db->bind(':reusable_version', (int) ($section->reusable_version ?? 1));
            $this->db->bind(':reusable_id', $section->reusable_id ?? null);
        } elseif ($this->reusableSupported()) {
            $this->db->query("INSERT INTO sections (page_id, reusable_id, type, sort_order, is_enabled, content_json, settings_json) VALUES (:page_id, :reusable_id, :type, :sort_order, :is_enabled, :content_json, :settings_json)");
            $this->db->bind(':reusable_id', $section->reusable_id ?? null);
        } else {
            $this->db->query("INSERT INTO sections (page_id, type, sort_order, is_enabled, content_json, settings_json) VALUES (:page_id, :type, :sort_order, :is_enabled, :content_json, :settings_json)");
        }
        $this->db->bind(':page_id', $section->page_id);
        $this->db->bind(':type', $section->type);
        $this->db->bind(':sort_order', $section->sort_order + 1);
        $this->db->bind(':is_enabled', $section->is_enabled);
        $this->db->bind(':content_json', $section->content_json ?? '{}');
        $this->db->bind(':settings_json', $section->settings_json ?? '{}');

        if ($this->db->execute()) {
            (new \App\Core\CacheService())->clearAll();
            
            $newId = $this->db->lastInsertId();
            
            // Log to audit
            if (isset($_SESSION['user_id'])) {
                $audit = new \App\Models\AuditModel();
                $audit->log($_SESSION['user_id'], 'section_duplicate', 'section', $newId, json_encode(['fromSectionId' => $id, 'pageId' => $section->page_id]));
            }
            return $newId;
        }
        return false;
    }

    /**
     * Actualiza el orden de las páginas en lote.
     * 
     * @param int[] $orderedIds Lista de IDs de páginas en el nuevo orden.
     * @return bool
     */
    public function reorderPages(array $orderedIds): bool
    {
        foreach ($orderedIds as $index => $id) {
            $this->db->query("UPDATE pages SET sort_order = :sort_order WHERE id = :id AND deleted_at IS NULL");
            $this->db->bind(':sort_order', $index);
            $this->db->bind(':id', $id);
            $this->db->execute();
        }
        (new \App\Core\CacheService())->clearAll();
        return true;
    }
}
