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

/**
 * Blog comments — full model.
 *
 *   create()              insert with anti-spam-aware status
 *   findById()            single lookup
 *   getByPost()           public listing — approved only, threaded
 *   getAll()              admin listing with status/q/post_id filters + paging
 *   countByStatus()       tab badges
 *   setStatus()           approve / spam / pending
 *   permanentDelete()     hard delete (CASCADE cleans threading via SET NULL)
 *   bulkSetStatus(),
 *   bulkPermanentDelete() — moderation in batches
 *   ipHash()              SHA-256(ip + secret) for GDPR-safer storage
 *
 * The `ip` column stores the hash, not the raw address — `ipHash()` is the
 * canonical entry point. The original IP never leaves the request scope.
 */
class BlogCommentModel
{
    public const STATUSES = ['pending', 'approved', 'spam'];

    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    // ─── Reads ───────────────────────────────────────────────────────────

    public function findById(int $id): ?object
    {
        $this->db->query("SELECT * FROM blog_comments WHERE id = :id LIMIT 1");
        $this->db->bind(':id', $id);
        return $this->db->single() ?: null;
    }

    /**
     * Public listing for a post. Returns approved comments only, ordered
     * oldest-first so threads read top-down. parent_id is preserved; the
     * Twig template walks the list once and builds the tree client-side.
     *
     * @return object[]
     */
    public function getByPost(int $postId, int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        $this->db->query(
            "SELECT id, post_id, parent_id, author_name, author_email,
                    content, created_at
               FROM blog_comments
              WHERE post_id = :pid
                AND status = 'approved'
                AND deleted_at IS NULL
              ORDER BY created_at ASC
              LIMIT $limit"
        );
        $this->db->bind(':pid', $postId);
        return $this->db->resultSet() ?: [];
    }

    public function countApproved(int $postId): int
    {
        $this->db->query(
            "SELECT COUNT(*) AS n FROM blog_comments
              WHERE post_id = :id AND status = 'approved' AND deleted_at IS NULL"
        );
        $this->db->bind(':id', $postId);
        return (int) (($this->db->single()->n) ?? 0);
    }

    public function countPending(): int
    {
        $this->db->query(
            "SELECT COUNT(*) AS n FROM blog_comments
              WHERE status = 'pending' AND deleted_at IS NULL"
        );
        return (int) (($this->db->single()->n) ?? 0);
    }

    /**
     * Admin listing.
     *
     * @param array $filters status, q, post_id, limit, offset
     * @return object[]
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
        return (int) (($this->db->single()->n) ?? 0);
    }

    private function buildListQuery(array $filters, bool $countOnly): array
    {
        // JOIN blog_posts to expose the post title in the admin listing.
        $select = $countOnly
            ? 'SELECT COUNT(*) AS n'
            : 'SELECT c.*, p.title AS post_title, p.slug AS post_slug';
        $sql = "$select FROM blog_comments c
                  LEFT JOIN blog_posts p ON p.id = c.post_id";

        $where = [];
        $params = [];

        // Soft-delete handling: 'trash' status special case shows soft-deleted.
        $status = $filters['status'] ?? null;
        if ($status === 'trash') {
            $where[] = 'c.deleted_at IS NOT NULL';
        } else {
            $where[] = 'c.deleted_at IS NULL';
            if ($status !== null && in_array($status, self::STATUSES, true)) {
                $where[] = 'c.status = :status';
                $params[':status'] = $status;
            }
        }

        if (!empty($filters['post_id'])) {
            $where[] = 'c.post_id = :pid';
            $params[':pid'] = (int) $filters['post_id'];
        }

        if (!empty($filters['q'])) {
            $q = (string) $filters['q'];
            $q = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
            $where[] = '(c.author_name LIKE :q OR c.content LIKE :q)';
            $params[':q'] = '%' . $q . '%';
        }

        $sql .= ' WHERE ' . implode(' AND ', $where);
        if ($countOnly) return [$sql, $params];

        $sql .= ' ORDER BY c.created_at DESC';
        $limit  = max(1, min(200, (int) ($filters['limit']  ?? 50)));
        $offset = max(0, (int) ($filters['offset'] ?? 0));
        $sql .= " LIMIT $limit OFFSET $offset";

        return [$sql, $params];
    }

    /** Tab counts: pending / approved / spam / trashed / all. */
    public function countByStatus(): array
    {
        $this->db->query(
            "SELECT
                SUM(CASE WHEN deleted_at IS NULL THEN 1 ELSE 0 END) AS all_active,
                SUM(CASE WHEN deleted_at IS NULL AND status = 'pending'  THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN deleted_at IS NULL AND status = 'approved' THEN 1 ELSE 0 END) AS approved,
                SUM(CASE WHEN deleted_at IS NULL AND status = 'spam'     THEN 1 ELSE 0 END) AS spam,
                SUM(CASE WHEN deleted_at IS NOT NULL THEN 1 ELSE 0 END) AS trashed
               FROM blog_comments"
        );
        $r = $this->db->single();
        return [
            'all'      => (int) ($r->all_active ?? 0),
            'pending'  => (int) ($r->pending ?? 0),
            'approved' => (int) ($r->approved ?? 0),
            'spam'     => (int) ($r->spam ?? 0),
            'trashed'  => (int) ($r->trashed ?? 0),
        ];
    }

    // ─── Writes ──────────────────────────────────────────────────────────

    /**
     * Insert a comment. Caller (CommentSpamFilter + controller) decides the
     * status — 'pending' for normal flow, 'spam' for auto-flagged content.
     */
    public function create(array $d): int|false
    {
        $this->db->query(
            "INSERT INTO blog_comments
               (post_id, parent_id, author_name, author_email, content,
                status, ip, user_agent)
             VALUES
               (:pid, :parent, :name, :email, :content,
                :status, :ip, :ua)"
        );
        $this->db->bind(':pid',     (int) $d['post_id']);
        $this->db->bind(':parent',  !empty($d['parent_id']) ? (int) $d['parent_id'] : null);
        $this->db->bind(':name',    mb_substr((string) $d['author_name'], 0, 100));
        $this->db->bind(':email',   mb_substr((string) ($d['author_email'] ?? ''), 0, 255));
        $this->db->bind(':content', (string) $d['content']);
        $this->db->bind(':status',  in_array($d['status'] ?? 'pending', self::STATUSES, true) ? $d['status'] : 'pending');
        $this->db->bind(':ip',      (string) ($d['ip_hash'] ?? ''));
        $this->db->bind(':ua',      isset($d['user_agent']) ? mb_substr((string) $d['user_agent'], 0, 255) : null);
        if (!$this->db->execute()) return false;
        return (int) $this->db->lastInsertId();
    }

    public function setStatus(int $id, string $status): bool
    {
        if (!in_array($status, self::STATUSES, true)) return false;
        $this->db->query("UPDATE blog_comments SET status = :s WHERE id = :id");
        $this->db->bind(':s', $status);
        $this->db->bind(':id', $id);
        return (bool) $this->db->execute();
    }

    public function softDelete(int $id): bool
    {
        $this->db->query("UPDATE blog_comments SET deleted_at = NOW() WHERE id = :id AND deleted_at IS NULL");
        $this->db->bind(':id', $id);
        return (bool) $this->db->execute();
    }

    public function permanentDelete(int $id): bool
    {
        $this->db->query("DELETE FROM blog_comments WHERE id = :id");
        $this->db->bind(':id', $id);
        return (bool) $this->db->execute();
    }

    /**
     * @param int[] $ids
     * @return int Number of input ids if the UPDATE succeeded; -1 on failure.
     *             Database::execute() swallows PDOException — we propagate
     *             the failure as -1 so the controller can react.
     */
    public function bulkSetStatus(array $ids, string $status): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids || !in_array($status, self::STATUSES, true)) return 0;
        $place = implode(',', array_fill(0, count($ids), '?'));
        $this->db->query("UPDATE blog_comments SET status = ? WHERE id IN ($place)");
        $i = 1;
        $this->db->bind($i++, $status);
        foreach ($ids as $id) $this->db->bind($i++, $id);
        return $this->db->execute() ? count($ids) : -1;
    }

    /**
     * @param int[] $ids
     * @return int Number of input ids if DELETE succeeded; -1 on failure.
     */
    public function bulkPermanentDelete(array $ids): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) return 0;
        $place = implode(',', array_fill(0, count($ids), '?'));
        $this->db->query("DELETE FROM blog_comments WHERE id IN ($place)");
        foreach ($ids as $i => $id) $this->db->bind($i + 1, $id);
        return $this->db->execute() ? count($ids) : -1;
    }

    // ─── Helpers ─────────────────────────────────────────────────────────

    /**
     * GDPR-safer IP storage: SHA-256(ip + per-install secret). The raw IP
     * is never stored. Same input → same hash, so rate-limiting and per-IP
     * blocking still work. Secret rotates only on key migration.
     */
    public static function ipHash(string $ip): string
    {
        return hash('sha256', $ip . '|' . \App\Core\Crypto::keySecret());
    }

    /**
     * Auto-approval bypass (WordPress-style "established commenter"):
     * returns true iff the email has at least one approved comment AND
     * has NOT been marked as spam in any non-deleted comment.
     *
     * Defenses baked in:
     *   - Empty / whitespace email never matches (would auto-approve mass
     *     legacy comments with no email).
     *   - Normalized with LOWER(TRIM()) so "Ana@Test.com" matches "ana@test.com".
     *   - Excluded entirely when ANY comment from that email is spam — kills
     *     the trivial spoof "I'll just claim to be Ana".
     */
    public function hasApprovedComments(string $email): bool
    {
        $email = strtolower(trim($email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        // Spam blacklist takes priority — if the email ever spammed, no bypass.
        $this->db->query(
            "SELECT COUNT(*) AS n FROM blog_comments
              WHERE LOWER(TRIM(author_email)) = :email
                AND status = 'spam'
                AND deleted_at IS NULL"
        );
        $this->db->bind(':email', $email);
        $spamCount = (int) (($this->db->single()->n) ?? 0);
        if ($spamCount > 0) {
            return false;
        }

        $this->db->query(
            "SELECT 1 FROM blog_comments
              WHERE LOWER(TRIM(author_email)) = :email
                AND status = 'approved'
                AND deleted_at IS NULL
              LIMIT 1"
        );
        $this->db->bind(':email', $email);
        return (bool) $this->db->single();
    }
}
