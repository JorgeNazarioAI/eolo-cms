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
 * Data access for `custom_icons` — the brand's uploaded icon library.
 *
 * The model owns four cross-cutting concerns:
 *   1. Slug generation with collision suffixing.
 *   2. Soft-delete-aware lookups (frontend never sees deleted icons).
 *   3. Reference counting across pages.content_json + nav_menus.icon, so
 *      the controller can block hard deletes that would orphan production
 *      content.
 *   4. Manifest regeneration → storage/cache/icn-custom-manifest.json.
 *      This is the cache that IconService::render() consumes (no APCu in
 *      this stack); regen runs on every INSERT/UPDATE/DELETE that affects
 *      visible state.
 */
class CustomIconModel
{
    public const CAP_HARD = 200;
    public const CAP_WARN = 150;

    /** Filesystem path the manifest is written to and IconService reads from. */
    public const MANIFEST_PATH = __DIR__ . '/../../storage/cache/icn-custom-manifest.json';

    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    // ─── Reads ───────────────────────────────────────────────────────────

    /** Active icon by slug; null if missing or soft-deleted. */
    public function findActiveBySlug(string $slug): ?object
    {
        $this->db->query(
            "SELECT * FROM custom_icons
              WHERE slug = :slug AND deleted_at IS NULL
              LIMIT 1"
        );
        $this->db->bind(':slug', $slug);
        $row = $this->db->single();
        return $row ?: null;
    }

    public function findById(int $id): ?object
    {
        $this->db->query("SELECT * FROM custom_icons WHERE id = :id LIMIT 1");
        $this->db->bind(':id', $id);
        $row = $this->db->single();
        return $row ?: null;
    }

    /** Paginated list of active icons, newest first. */
    public function listActive(int $limit = 100, int $offset = 0, string $search = ''): array
    {
        $where = "deleted_at IS NULL";
        if ($search !== '') {
            $where .= " AND (label LIKE :q OR slug LIKE :q)";
        }
        $this->db->query(
            "SELECT id, slug, label, mime, width_px, height_px, use_current_color, updated_at
               FROM custom_icons
              WHERE $where
              ORDER BY created_at DESC
              LIMIT $limit OFFSET $offset"
        );
        if ($search !== '') {
            $this->db->bind(':q', '%' . $search . '%');
        }
        return $this->db->resultSet() ?: [];
    }

    public function countActive(): int
    {
        $this->db->query("SELECT COUNT(*) AS n FROM custom_icons WHERE deleted_at IS NULL");
        $row = $this->db->single();
        return (int) ($row->n ?? 0);
    }

    /**
     * Count references to a slug across the data plane.
     * Used by the delete flow to block destructive operations.
     *
     * @return array{pages:int, menus:int, total:int}
     */
    public function countReferences(string $slug): array
    {
        $needle = 'custom:' . $slug;

        // pages.content_json: JSON_SEARCH walks the entire tree for the
        // exact string value. The path filter '$**.icon' restricts hits to
        // keys named "icon" — fast enough for our table size (< 100 pages).
        $this->db->query(
            "SELECT COUNT(*) AS n FROM pages
              WHERE JSON_SEARCH(content_json, 'one', :v, NULL, '$**.icon') IS NOT NULL"
        );
        $this->db->bind(':v', $needle);
        $pages = (int) (($this->db->single()->n) ?? 0);

        $this->db->query(
            "SELECT COUNT(*) AS n FROM nav_menus
              WHERE icon = :v AND deleted_at IS NULL"
        );
        $this->db->bind(':v', $needle);
        $menus = (int) (($this->db->single()->n) ?? 0);

        return ['pages' => $pages, 'menus' => $menus, 'total' => $pages + $menus];
    }

    // ─── Writes ──────────────────────────────────────────────────────────

    /**
     * Insert a new row, returning the new id. Caller must have already
     * sanitized the SVG and uploaded the file (storeFile → media_id).
     */
    public function create(array $data): int
    {
        $this->db->query(
            "INSERT INTO custom_icons
               (slug, label, media_id, mime, sanitized_markup,
                width_px, height_px, use_current_color, created_by)
             VALUES
               (:slug, :label, :media_id, :mime, :markup,
                :w, :h, :ucc, :by)"
        );
        $this->db->bind(':slug', $data['slug']);
        $this->db->bind(':label', $data['label']);
        $this->db->bind(':media_id', (int) $data['media_id']);
        $this->db->bind(':mime', $data['mime']);
        $this->db->bind(':markup', $data['sanitized_markup'] ?? null);
        $this->db->bind(':w', $data['width_px'] ?? null);
        $this->db->bind(':h', $data['height_px'] ?? null);
        $this->db->bind(':ucc', (int) ($data['use_current_color'] ?? 1));
        $this->db->bind(':by', $data['created_by'] ?? null);
        $this->db->execute();
        return (int) $this->db->lastInsertId();
    }

    /** Update label/use_current_color in-place. */
    public function updateMeta(int $id, string $label, bool $useCurrentColor): bool
    {
        $this->db->query(
            "UPDATE custom_icons
                SET label = :label, use_current_color = :ucc
              WHERE id = :id"
        );
        $this->db->bind(':label', $label);
        $this->db->bind(':ucc', $useCurrentColor ? 1 : 0);
        $this->db->bind(':id', $id);
        return (bool) $this->db->execute();
    }

    /** Replace markup + media + dimensions in-place (used by the "replace file" flow). */
    public function replaceArtwork(int $id, array $data): bool
    {
        $this->db->query(
            "UPDATE custom_icons
                SET media_id = :media_id,
                    mime = :mime,
                    sanitized_markup = :markup,
                    width_px = :w,
                    height_px = :h
              WHERE id = :id"
        );
        $this->db->bind(':media_id', (int) $data['media_id']);
        $this->db->bind(':mime', $data['mime']);
        $this->db->bind(':markup', $data['sanitized_markup'] ?? null);
        $this->db->bind(':w', $data['width_px'] ?? null);
        $this->db->bind(':h', $data['height_px'] ?? null);
        $this->db->bind(':id', $id);
        return (bool) $this->db->execute();
    }

    public function softDelete(int $id): bool
    {
        $this->db->query(
            "UPDATE custom_icons SET deleted_at = NOW() WHERE id = :id AND deleted_at IS NULL"
        );
        $this->db->bind(':id', $id);
        return (bool) $this->db->execute();
    }

    /**
     * Permanently destroy an icon: delete the custom_icons row, then purge its
     * backing media file if nothing else uses it, then regenerate the manifest.
     *
     * Order matters. custom_icons.media_id is ON DELETE RESTRICT, so the row
     * MUST go first to release the media; only then can the media be purged.
     * The orphan check runs after the row is gone, so this icon can't count
     * itself as a live reference.
     *
     * This is the destructive op — the controller is expected to have already
     * gated it behind countReferences() (an icon still used in a page/menu
     * should not reach here). Returns false if the icon doesn't exist.
     */
    public function permanentDelete(int $id): bool
    {
        $icon = $this->findById($id);
        if (!$icon) return false;
        $mediaId = (int) ($icon->media_id ?? 0);

        $this->db->query("DELETE FROM custom_icons WHERE id = :id");
        $this->db->bind(':id', $id);
        if (!$this->db->execute()) return false;

        if ($mediaId > 0) {
            (new \App\Services\MediaCleanupService($this->db))->purgeOrphans([$mediaId]);
        }

        // Drop the icon from storage/cache/icn-custom-manifest.json.
        $this->regenerateManifest();
        return true;
    }

    // ─── Slug generation ────────────────────────────────────────────────

    /** Generate a unique slug from a label. Adds -2, -3 on collision. */
    public function generateSlug(string $label): string
    {
        $base = $this->slugify($label);
        if ($base === '') $base = 'icono';

        $slug = $base;
        $n = 2;
        while ($this->slugExists($slug)) {
            $slug = $base . '-' . $n++;
            if ($n > 1000) {
                // Should never realistically happen; fail loud.
                throw new \RuntimeException('Slug collision overflow');
            }
        }
        return $slug;
    }

    /** Public so the sanitizer/controller can validate explicit user-supplied slugs. */
    public function slugify(string $label): string
    {
        $label = trim($label);
        if ($label === '') return '';

        // Try transliteration when intl is available; fall back to a tame ASCII map.
        if (class_exists(\Transliterator::class)) {
            $t = \Transliterator::create('Any-Latin; Latin-ASCII; Lower()');
            if ($t) $label = (string) $t->transliterate($label);
        } else {
            $label = strtolower($label);
        }

        $label = preg_replace('/[^a-z0-9]+/', '-', $label) ?? '';
        $label = trim($label, '-');
        return substr($label, 0, 70);
    }

    private function slugExists(string $slug): bool
    {
        $this->db->query("SELECT 1 FROM custom_icons WHERE slug = :slug LIMIT 1");
        $this->db->bind(':slug', $slug);
        return (bool) $this->db->single();
    }

    // ─── Manifest (cache for IconService::render) ───────────────────────

    /**
     * Rewrite storage/cache/icn-custom-manifest.json with all active icons.
     * O(n) with n ≤ 200 → milliseconds. Atomic via write-to-temp + rename.
     */
    public function regenerateManifest(): void
    {
        $this->db->query(
            "SELECT ci.slug, ci.mime, ci.sanitized_markup, ci.use_current_color,
                    ci.width_px, ci.height_px, m.url
               FROM custom_icons ci
               JOIN media m ON m.id = ci.media_id
              WHERE ci.deleted_at IS NULL"
        );
        $rows = $this->db->resultSet() ?: [];

        $entries = [];
        foreach ($rows as $r) {
            $entry = [
                'mime' => (string) $r->mime,
                'uc'   => (int) $r->use_current_color,
            ];
            if ($r->mime === 'image/svg+xml') {
                $entry['markup'] = (string) ($r->sanitized_markup ?? '');
            } else {
                $entry['url'] = (string) $r->url;
                $entry['w']   = (int) ($r->width_px ?? 0);
                $entry['h']   = (int) ($r->height_px ?? 0);
            }
            $entries[(string) $r->slug] = $entry;
        }

        $payload = [
            'version'      => sha1(serialize($entries)),
            'generated_at' => gmdate('c'),
            'icons'        => $entries,
        ];

        $path = self::MANIFEST_PATH;
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $tmp = $path . '.tmp';
        $bytes = file_put_contents($tmp, json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
        if ($bytes === false) {
            throw new \RuntimeException('Failed to write custom icon manifest tmp file');
        }
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException('Failed to swap custom icon manifest file');
        }
    }
}
