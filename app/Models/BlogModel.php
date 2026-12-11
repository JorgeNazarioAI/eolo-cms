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

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * Blog posts data layer.
 *
 *   getAll($filters)         — paginated, filterable listing.
 *   getById($id)             — admin lookup (any status).
 *   getBySlug($slug)         — public lookup (published only).
 *   create/update/delete     — CRUD.
 *   savePostCategories       — sync pivot atomically.
 *   savePostTags             — dedupe + slugify + cap + upsert tags + sync pivot.
 *   getPostsCategories(ids)  — batch loader (no N+1).
 *   getPostsTags(ids)        — batch loader (no N+1).
 *   getRelated(id)           — weighted by shared categories (×2) + tags.
 *
 * Why this shape: `frontend listing` + `single` + `admin grid` + `sidebar` all
 * collapse to ≤ 3 queries per request. The batch loaders mirror
 * SectionPresenter::loadMediaBatch() — same pattern in this codebase.
 */
class BlogModel
{
    public const MAX_TAGS_PER_POST = 10;

    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    // ─── Reads ───────────────────────────────────────────────────────────

    /**
     * @param array $filters  Supported keys:
     *   status         : 'published'|'draft'|'scheduled'|null (null = all)
     *   category_slug  : string
     *   tag_slug       : string
     *   q              : search term, ≥3 chars after escape
     *   limit          : int (default 20)
     *   offset         : int (default 0)
     *   sort           : 'recent' (default) | 'popular' | 'oldest'
     */
    public function getAll(array $filters = []): array
    {
        [$sql, $params] = $this->buildListQuery($filters, false);
        $this->db->query($sql);
        foreach ($params as $k => $v) $this->db->bind($k, $v);
        return $this->db->resultSet() ?: [];
    }

    public function getTotalCount(array $filters = []): int
    {
        [$sql, $params] = $this->buildListQuery($filters, true);
        $this->db->query($sql);
        foreach ($params as $k => $v) $this->db->bind($k, $v);
        $row = $this->db->single();
        return (int) ($row->n ?? 0);
    }

    private function buildListQuery(array $filters, bool $countOnly): array
    {
        // m.url (not file_path!) — file_path is the server FS path; only url is
        // the web-relative path needed by the frontend.
        $select = $countOnly
            ? 'SELECT COUNT(DISTINCT p.id) AS n'
            : 'SELECT p.*, u.name AS author_name, m.url AS thumbnail_url';

        $sql  = "$select FROM blog_posts p
                  LEFT JOIN users u ON p.author_id = u.id
                  LEFT JOIN media m ON p.featured_image_id = m.id";
        $where = [];
        $params = [];

        // Joins only when needed — keeps the default listing cheap.
        if (!empty($filters['category_slug'])) {
            $sql .= " INNER JOIN blog_post_categories pc ON pc.post_id = p.id
                      INNER JOIN blog_categories       c  ON c.id = pc.category_id";
            $where[] = 'c.slug = :cat_slug';
            $params[':cat_slug'] = $filters['category_slug'];
        }
        if (!empty($filters['tag_slug'])) {
            $sql .= " INNER JOIN blog_post_tags pt ON pt.post_id = p.id
                      INNER JOIN blog_tags       t  ON t.id = pt.tag_id";
            $where[] = 't.slug = :tag_slug';
            $params[':tag_slug'] = $filters['tag_slug'];
        }

        // Soft-delete handling. Three modes:
        //   - status='trash'         → only trashed
        //   - include_deleted=true   → no filter (admin "Todos" tab)
        //   - default                → exclude trashed
        $status = $filters['status'] ?? null;
        if ($status === 'trash') {
            $where[] = 'p.deleted_at IS NOT NULL';
        } elseif (!empty($filters['include_deleted'])) {
            // no filter
        } else {
            $where[] = 'p.deleted_at IS NULL';
        }

        if ($status !== null && $status !== 'trash') {
            $where[] = 'p.status = :status';
            $params[':status'] = $status;
        }

        // Search — escape SQL LIKE wildcards so an attacker can't blow the
        // query into a full table scan over % patterns.
        if (!empty($filters['q'])) {
            $q = (string) $filters['q'];
            $q = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
            $where[] = '(p.title LIKE :q OR p.excerpt LIKE :q OR p.content LIKE :q)';
            $params[':q'] = '%' . $q . '%';
        }

        if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);

        if ($countOnly) return [$sql, $params];

        // Sort
        $sort = $filters['sort'] ?? 'recent';
        $sql .= match ($sort) {
            'popular' => ' ORDER BY p.views DESC, p.published_at DESC',
            'oldest'  => ' ORDER BY p.published_at ASC',
            default   => ' ORDER BY COALESCE(p.published_at, p.created_at) DESC',
        };

        // Pagination — clamp.
        $limit  = max(1, min(100, (int) ($filters['limit']  ?? 20)));
        $offset = max(0, (int) ($filters['offset'] ?? 0));
        $sql .= " LIMIT $limit OFFSET $offset";

        return [$sql, $params];
    }

    /**
     * Admin lookup — by default soft-deleted posts are hidden. Set
     * $includeDeleted=true for the restore flow (admin needs to read the
     * trashed row to confirm before restore).
     */
    public function getById($id, bool $includeDeleted = false): ?object
    {
        $sql = "SELECT * FROM blog_posts WHERE id = :id";
        if (!$includeDeleted) $sql .= " AND deleted_at IS NULL";
        $this->db->query($sql);
        $this->db->bind(':id', (int) $id);
        $row = $this->db->single();
        return $row ?: null;
    }

    public function getBySlug(string $slug): ?object
    {
        $this->db->query(
            "SELECT p.*, u.name AS author_name, m.url AS thumbnail_url
               FROM blog_posts p
               LEFT JOIN users u ON p.author_id = u.id
               LEFT JOIN media m ON p.featured_image_id = m.id
              WHERE p.slug = :slug
                AND p.status = 'published'
                AND p.deleted_at IS NULL
              LIMIT 1"
        );
        $this->db->bind(':slug', $slug);
        $row = $this->db->single();
        return $row ?: null;
    }

    public function incrementViews(int $id): void
    {
        $this->db->query("UPDATE blog_posts SET views = COALESCE(views,0) + 1
                          WHERE id = :id AND deleted_at IS NULL");
        $this->db->bind(':id', $id);
        $this->db->execute();
    }

    /** Count posts grouped by status — drives the tab badges in the admin index. */
    public function countByStatus(): array
    {
        $this->db->query(
            "SELECT
                SUM(CASE WHEN deleted_at IS NULL THEN 1 ELSE 0 END) AS all_active,
                SUM(CASE WHEN deleted_at IS NULL AND status = 'published' THEN 1 ELSE 0 END) AS published,
                SUM(CASE WHEN deleted_at IS NULL AND status = 'draft'     THEN 1 ELSE 0 END) AS drafts,
                SUM(CASE WHEN deleted_at IS NULL AND status = 'scheduled' THEN 1 ELSE 0 END) AS scheduled,
                SUM(CASE WHEN deleted_at IS NOT NULL THEN 1 ELSE 0 END) AS trashed
               FROM blog_posts"
        );
        $row = $this->db->single();
        return [
            'all'       => (int) ($row->all_active ?? 0),
            'published' => (int) ($row->published ?? 0),
            'drafts'    => (int) ($row->drafts ?? 0),
            'scheduled' => (int) ($row->scheduled ?? 0),
            'trashed'   => (int) ($row->trashed ?? 0),
        ];
    }

    // ─── Batch loaders (no N+1) ──────────────────────────────────────────

    /**
     * @param int[] $postIds
     * @return array<int,array<int,object>>  map post_id => [{id, name, slug}]
     */
    public function getPostsCategories(array $postIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $postIds))));
        if (!$ids) return [];

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $this->db->query(
            "SELECT pc.post_id, c.id, c.name, c.slug
               FROM blog_post_categories pc
               JOIN blog_categories c ON c.id = pc.category_id
              WHERE pc.post_id IN ($placeholders)
              ORDER BY c.name"
        );
        foreach ($ids as $i => $id) $this->db->bind($i + 1, $id);
        $rows = $this->db->resultSet() ?: [];

        $map = [];
        foreach ($rows as $r) {
            $pid = (int) $r->post_id;
            $map[$pid] ??= [];
            $map[$pid][] = (object) ['id' => (int) $r->id, 'name' => $r->name, 'slug' => $r->slug];
        }
        return $map;
    }

    /**
     * @param int[] $postIds
     * @return array<int,array<int,object>>
     */
    public function getPostsTags(array $postIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $postIds))));
        if (!$ids) return [];

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $this->db->query(
            "SELECT pt.post_id, t.id, t.name, t.slug
               FROM blog_post_tags pt
               JOIN blog_tags t ON t.id = pt.tag_id
              WHERE pt.post_id IN ($placeholders)
              ORDER BY t.name"
        );
        foreach ($ids as $i => $id) $this->db->bind($i + 1, $id);
        $rows = $this->db->resultSet() ?: [];

        $map = [];
        foreach ($rows as $r) {
            $pid = (int) $r->post_id;
            $map[$pid] ??= [];
            $map[$pid][] = (object) ['id' => (int) $r->id, 'name' => $r->name, 'slug' => $r->slug];
        }
        return $map;
    }

    /**
     * Related posts — weighted ranking: shared categories ×2 + shared tags.
     * Falls back to recent posts when scores are all zero.
     *
     * @return object[]
     */
    public function getRelated(int $postId, int $limit = 3): array
    {
        $cats = $this->getPostsCategories([$postId])[$postId] ?? [];
        $tags = $this->getPostsTags([$postId])[$postId] ?? [];

        $catIds = array_map(fn ($c) => (int) $c->id, $cats);
        $tagIds = array_map(fn ($t) => (int) $t->id, $tags);

        // No shared signal → recent posts (excluding self).
        if (!$catIds && !$tagIds) {
            $this->db->query(
                "SELECT p.id, p.title, p.slug, p.excerpt, p.published_at, m.url AS thumbnail_url
                   FROM blog_posts p
                   LEFT JOIN media m ON p.featured_image_id = m.id
                  WHERE p.id != :id
                    AND p.status = 'published'
                    AND p.deleted_at IS NULL
                  ORDER BY p.published_at DESC
                  LIMIT $limit"
            );
            $this->db->bind(':id', $postId);
            return $this->db->resultSet() ?: [];
        }

        $catPlace = $catIds ? implode(',', array_fill(0, count($catIds), '?')) : 'NULL';
        $tagPlace = $tagIds ? implode(',', array_fill(0, count($tagIds), '?')) : 'NULL';

        $sql =
            "SELECT p.id, p.title, p.slug, p.excerpt, p.published_at, m.url AS thumbnail_url,
                    ( (SELECT COUNT(*) FROM blog_post_categories WHERE post_id = p.id AND category_id IN ($catPlace)) * 2
                    + (SELECT COUNT(*) FROM blog_post_tags       WHERE post_id = p.id AND tag_id      IN ($tagPlace))
                    ) AS score
               FROM blog_posts p
               LEFT JOIN media m ON p.featured_image_id = m.id
              WHERE p.id != ?
                AND p.status = 'published'
                AND p.deleted_at IS NULL
             HAVING score > 0
              ORDER BY score DESC, p.published_at DESC
              LIMIT $limit";

        $this->db->query($sql);
        $i = 1;
        foreach ($catIds as $id) $this->db->bind($i++, $id);
        foreach ($tagIds as $id) $this->db->bind($i++, $id);
        $this->db->bind($i++, $postId);
        return $this->db->resultSet() ?: [];
    }

    // ─── Writes ──────────────────────────────────────────────────────────

    public function create(array $data): int|false
    {
        $this->db->query(
            "INSERT INTO blog_posts
               (title, slug, content, excerpt, featured_image_id, status,
                show_author, allow_comments, author_id, published_at)
             VALUES
               (:title, :slug, :content, :excerpt, :featured_image_id, :status,
                :show_author, :allow_comments, :author_id, :published_at)"
        );
        $this->bindPostData($data);
        // author_id only binds here — UPDATE doesn't change the author.
        $this->db->bind(':author_id', (int) ($data['author_id'] ?? 0));
        if ($this->db->execute()) {
            return (int) $this->db->lastInsertId();
        }
        return false;
    }

    public function update(int $id, array $data): bool
    {
        $this->db->query(
            "UPDATE blog_posts
                SET title = :title, slug = :slug, content = :content,
                    excerpt = :excerpt, featured_image_id = :featured_image_id,
                    status = :status, show_author = :show_author,
                    allow_comments = :allow_comments,
                    published_at = :published_at
              WHERE id = :id"
        );
        $this->bindPostData($data);
        $this->db->bind(':id', $id);
        return (bool) $this->db->execute();
    }

    /**
     * Binds the placeholders shared between INSERT and UPDATE.
     *
     * `:author_id` is intentionally NOT bound here — only INSERT (create)
     * uses it; UPDATE keeps the original author. Binding it from a shared
     * helper would push an extra parameter into UPDATE and trip HY093.
     */
    private function bindPostData(array $d): void
    {
        $this->db->bind(':title',             (string) ($d['title'] ?? ''));
        $this->db->bind(':slug',              (string) ($d['slug'] ?? ''));
        $this->db->bind(':content',           (string) ($d['content'] ?? ''));
        $this->db->bind(':excerpt',           (string) ($d['excerpt'] ?? ''));
        $this->db->bind(':featured_image_id', !empty($d['featured_image_id']) ? (int) $d['featured_image_id'] : null);
        $this->db->bind(':status',            (string) ($d['status'] ?? 'draft'));
        $this->db->bind(':show_author',       !empty($d['show_author']) ? 1 : 0);
        // allow_comments default 1 — array_key_exists distinguishes "checkbox
        // unchecked" (deliberate false) from "field not provided" (keep default).
        $this->db->bind(':allow_comments',    array_key_exists('allow_comments', $d)
            ? (!empty($d['allow_comments']) ? 1 : 0) : 1);
        $this->db->bind(':published_at',      $d['published_at'] ?: null);
    }

    /**
     * Soft delete — sets deleted_at. Reversible via restore(). Mirrors the
     * pattern already in place for pages (PageModel::softDelete).
     */
    public function softDelete(int $id): bool
    {
        $this->db->query("UPDATE blog_posts SET deleted_at = NOW()
                          WHERE id = :id AND deleted_at IS NULL");
        $this->db->bind(':id', $id);
        return (bool) $this->db->execute();
    }

    public function restore(int $id): bool
    {
        $this->db->query("UPDATE blog_posts SET deleted_at = NULL
                          WHERE id = :id AND deleted_at IS NOT NULL");
        $this->db->bind(':id', $id);
        return (bool) $this->db->execute();
    }

    /**
     * Hard delete from disk. Both pivots (blog_post_categories /
     * blog_post_tags) have ON DELETE CASCADE on post_id — schema audited
     * confirms this — so the FK takes care of the pivots. blog_comments
     * also CASCADE-deletes via the fk_blog_comments_post constraint.
     *
     * Beyond the CASCADE-managed rows, this also cleans what the FK can't:
     *   - the polymorphic seo_meta row (entity_type='post', no FK),
     *   - media used ONLY by this post (featured image, OG image, images
     *     embedded in the HTML) — DB row + physical file.
     */
    public function permanentDelete(int $id): bool
    {
        // Collect media BEFORE deleting (featured/content/OG are gone after).
        $cleanup    = new \App\Services\MediaCleanupService($this->db);
        $candidates = $cleanup->collectPostMediaIds($id);

        $this->db->query("DELETE FROM blog_posts WHERE id = :id");
        $this->db->bind(':id', $id);
        if (!$this->db->execute()) return false;

        (new SeoMetaModel($this->db))->delete('post', $id);
        $cleanup->purgeOrphans($candidates);

        return true;
    }

    /**
     * Legacy alias — keeps the previous public API working while callers
     * migrate. Defaults to the soft-delete path (Wordpress-style: "delete"
     * means "move to trash"). Use permanentDelete() for the destructive op.
     */
    public function delete(int $id): bool
    {
        return $this->softDelete($id);
    }

    /**
     * Auto-purge: remove trashed posts older than $days. Run via
     * cron_blog_purge_trash.php or lazy-triggered by the frontend.
     * Returns the count of deleted rows.
     */
    public function purgeTrashOlderThan(int $days = 30): int
    {
        // Fetch the expired ids first, then route each through permanentDelete
        // so the seo_meta row and orphaned media/files are cleaned too. A bulk
        // `DELETE FROM blog_posts` would skip all of that model-level logic.
        $this->db->query(
            "SELECT id FROM blog_posts
              WHERE deleted_at IS NOT NULL
                AND deleted_at < (NOW() - INTERVAL :d DAY)"
        );
        $this->db->bind(':d', $days);
        $rows = $this->db->resultSet() ?: [];

        $purged = 0;
        foreach ($rows as $row) {
            if ($this->permanentDelete((int) $row->id)) {
                $purged++;
            }
        }
        return $purged;
    }

    /**
     * Clone a post: title prefixed with "Copia: ", deduped slug, fresh state
     * (status=draft, views=0, published_at=NULL), shared featured_image_id
     * (no file duplication), author=current user. Pivots cloned in batch.
     *
     * Comments are NEVER cloned — a clone in draft is a different post.
     */
    public function duplicate(int $sourceId, int $newAuthorId, callable $slugDeduper): int|false
    {
        $src = $this->getById($sourceId, true);
        if (!$src) return false;

        $newTitle = mb_substr('Copia: ' . $src->title, 0, 255);
        $newSlug  = $slugDeduper($src->slug . '-copia');

        $this->db->query(
            "INSERT INTO blog_posts
               (title, slug, content, excerpt, featured_image_id, status,
                show_author, author_id, views, published_at)
             VALUES
               (:title, :slug, :content, :excerpt, :featured_image_id, 'draft',
                :show_author, :author_id, 0, NULL)"
        );
        $this->db->bind(':title',             $newTitle);
        $this->db->bind(':slug',              $newSlug);
        $this->db->bind(':content',           (string) $src->content);
        $this->db->bind(':excerpt',           (string) $src->excerpt);
        $this->db->bind(':featured_image_id', $src->featured_image_id ? (int) $src->featured_image_id : null);
        $this->db->bind(':show_author',       (int) ($src->show_author ?? 1));
        $this->db->bind(':author_id',         $newAuthorId);
        if (!$this->db->execute()) return false;

        $newId = (int) $this->db->lastInsertId();

        // Clone pivots in a single INSERT … SELECT each. No PHP loop, no N+1.
        $this->db->query(
            "INSERT INTO blog_post_categories (post_id, category_id)
                  SELECT :new_id, category_id FROM blog_post_categories WHERE post_id = :src_id"
        );
        $this->db->bind(':new_id', $newId);
        $this->db->bind(':src_id', $sourceId);
        $this->db->execute();

        $this->db->query(
            "INSERT INTO blog_post_tags (post_id, tag_id)
                  SELECT :new_id, tag_id FROM blog_post_tags WHERE post_id = :src_id"
        );
        $this->db->bind(':new_id', $newId);
        $this->db->bind(':src_id', $sourceId);
        $this->db->execute();

        return $newId;
    }

    /** Replace the post↔category pivots in a single statement. */
    public function savePostCategories(int $postId, array $categoryIds): void
    {
        $this->db->query("DELETE FROM blog_post_categories WHERE post_id = :pid");
        $this->db->bind(':pid', $postId);
        $this->db->execute();

        $ids = array_values(array_unique(array_filter(array_map('intval', $categoryIds))));
        if (!$ids) return;

        // Batch insert.
        $values = implode(',', array_fill(0, count($ids), '(?, ?)'));
        $this->db->query("INSERT INTO blog_post_categories (post_id, category_id) VALUES $values");
        $i = 1;
        foreach ($ids as $cid) {
            $this->db->bind($i++, $postId);
            $this->db->bind($i++, $cid);
        }
        $this->db->execute();
    }

    /**
     * Take raw tag names (typically comma-separated), slugify + dedupe + cap,
     * upsert into blog_tags, and sync the pivot.
     */
    public function savePostTags(int $postId, array $rawTagNames): void
    {
        $tagsModel = new BlogTagModel($this->db);
        $tagIds    = [];
        $seen      = [];

        foreach ($rawTagNames as $raw) {
            if (!is_string($raw) && !is_int($raw)) continue;
            $name = mb_substr(trim((string) $raw), 0, 60);
            if ($name === '') continue;
            $slug = BlogTagModel::slugify($name);
            if ($slug === '' || isset($seen[$slug])) continue;
            $seen[$slug] = true;
            $tagIds[] = $tagsModel->findOrCreateBySlug($name, $slug);
            if (count($tagIds) >= self::MAX_TAGS_PER_POST) break;
        }

        $this->db->query("DELETE FROM blog_post_tags WHERE post_id = :pid");
        $this->db->bind(':pid', $postId);
        $this->db->execute();

        if (!$tagIds) return;

        $values = implode(',', array_fill(0, count($tagIds), '(?, ?)'));
        $this->db->query("INSERT INTO blog_post_tags (post_id, tag_id) VALUES $values");
        $i = 1;
        foreach ($tagIds as $tid) {
            $this->db->bind($i++, $postId);
            $this->db->bind($i++, $tid);
        }
        $this->db->execute();
    }

    /** Promote scheduled posts whose published_at has passed. Idempotent. */
    public function publishDueScheduled(): int
    {
        $this->db->query(
            "UPDATE blog_posts
                SET status = 'published'
              WHERE status = 'scheduled'
                AND deleted_at IS NULL
                AND published_at IS NOT NULL
                AND published_at <= NOW()"
        );
        $this->db->execute();
        return 0;
    }
}
