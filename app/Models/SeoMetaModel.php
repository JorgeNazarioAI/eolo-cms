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
 * Per-entity SEO metadata (the `seo_meta` table).
 *
 * One polymorphic record per content item — keyed by (entity_type, entity_id).
 * Covers pages, blog posts, categories, tags and forms with a single table
 * instead of bolting columns onto each.
 *
 * Source-of-truth note:
 *   - PAGES keep their title/description in `pages.meta_title` / `meta_desc`
 *     (the page editor already owns those fields). seo_meta stores only the
 *     *new* layer for pages: canonical, robots, focus keyword, OG overrides.
 *   - BLOG POSTS have no meta columns, so seo_meta is the source of truth for
 *     their title/description too.
 *   The `$useBasic` flag on toHead() encodes that distinction.
 */
class SeoMetaModel
{
    public const ENTITY_TYPES = ['page', 'post', 'category', 'page_category', 'tag', 'form'];

    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?: Database::getInstance();
    }

    /** Fetch the seo_meta row for an entity, or null. */
    public function get(string $type, int $id): ?object
    {
        $this->db->query("SELECT * FROM seo_meta WHERE entity_type = :t AND entity_id = :i");
        $this->db->bind(':t', $type);
        $this->db->bind(':i', $id);
        $row = $this->db->single();
        return $row ?: null;
    }

    /** @return array<int,object> Rows indexed by entity ID. */
    public function getMany(string $type, array $ids): array
    {
        $rows = [];
        $ids = array_values(array_unique(array_map('intval', $ids)));
        foreach (array_chunk($ids, 250) as $batch) {
            $placeholders = implode(',', array_fill(0, count($batch), '?'));
            $this->db->query("SELECT * FROM seo_meta WHERE entity_type = ? AND entity_id IN ($placeholders)");
            $this->db->bind(1, $type);
            foreach ($batch as $index => $id) {
                $this->db->bind($index + 2, $id);
            }
            foreach ($this->db->resultSet() ?: [] as $row) {
                $rows[(int) $row->entity_id] = $row;
            }
        }

        return $rows;
    }

    /**
     * Insert or update the row. $d is the sanitized array from fromPost().
     * Returns true on success.
     */
    public function save(string $type, int $id, array $d): bool
    {
        $this->db->query(
            "INSERT INTO seo_meta
                (entity_type, entity_id, meta_title, meta_description, canonical_url,
                 focus_keyword, og_title, og_description, og_image, robots_index, robots_follow, schema_json, sitemap_exclude)
             VALUES (:t, :i, :mt, :md, :cu, :fk, :ot, :od, :oi, :ri, :rf, :sj, COALESCE(:sxi, 0))
             ON DUPLICATE KEY UPDATE
                meta_title       = VALUES(meta_title),
                meta_description = VALUES(meta_description),
                canonical_url    = VALUES(canonical_url),
                focus_keyword    = VALUES(focus_keyword),
                og_title         = VALUES(og_title),
                og_description   = VALUES(og_description),
                og_image         = VALUES(og_image),
                robots_index     = VALUES(robots_index),
                robots_follow    = VALUES(robots_follow),
                schema_json      = VALUES(schema_json),
                sitemap_exclude = COALESCE(:sxu, sitemap_exclude)"
        );
        $this->db->bind(':t',  $type);
        $this->db->bind(':i',  $id);
        $this->db->bind(':mt', $d['meta_title']);
        $this->db->bind(':md', $d['meta_description']);
        $this->db->bind(':cu', $d['canonical_url']);
        $this->db->bind(':fk', $d['focus_keyword']);
        $this->db->bind(':ot', $d['og_title']);
        $this->db->bind(':od', $d['og_description']);
        $this->db->bind(':oi', $d['og_image'] ?? null);
        $this->db->bind(':ri', $d['robots_index']);
        $this->db->bind(':rf', $d['robots_follow']);
        $this->db->bind(':sj', $d['schema_json']);
        $this->db->bind(':sxi', $d['sitemap_exclude']);
        $this->db->bind(':sxu', $d['sitemap_exclude']);
        return $this->db->execute();
    }

    /** Remove the row for an entity (used when content is permanently deleted). */
    public function delete(string $type, int $id): bool
    {
        $this->db->query("DELETE FROM seo_meta WHERE entity_type = :t AND entity_id = :i");
        $this->db->bind(':t', $type);
        $this->db->bind(':i', $id);
        return $this->db->execute();
    }

    /**
     * Sanitize raw form POST into the storable shape. Empty text fields become
     * null so Twig's |default / COALESCE fallbacks kick in. Checkboxes follow
     * the "present = on" convention.
     *
     * @param array<string,mixed> $post
     * @return array<string,mixed>
     */
    public static function fromPost(array $post): array
    {
        $str = static function (string $key, int $max) use ($post): ?string {
            $v = trim((string) ($post[$key] ?? ''));
            return $v === '' ? null : mb_substr($v, 0, $max);
        };

        return [
            'meta_title'       => $str('seo_meta_title', 255),
            'meta_description' => $str('seo_meta_description', 320),
            'canonical_url'    => $str('seo_meta_canonical', 255),
            'focus_keyword'    => $str('seo_meta_focus_keyword', 120),
            'og_title'         => $str('seo_meta_og_title', 255),
            'og_description'   => $str('seo_meta_og_description', 320),
            'og_image'         => $str('seo_meta_og_image', 255),
            // noindex/nofollow checkboxes invert the stored index/follow flags.
            'robots_index'     => empty($post['seo_meta_noindex'])  ? 1 : 0,
            'robots_follow'    => empty($post['seo_meta_nofollow']) ? 1 : 0,
            'sitemap_exclude'  => array_key_exists('seo_meta_sitemap_exclude', $post)
                ? (empty($post['seo_meta_sitemap_exclude']) ? 0 : 1)
                : null,
            // Custom JSON-LD — stored only if it parses as valid JSON, so the
            // public head never emits a broken <script type="ld+json">.
            'schema_json'      => self::validJsonOrNull((string) ($post['seo_meta_schema'] ?? '')),
        ];
    }

    /** Return the trimmed JSON when valid (capped), else null. */
    private static function validJsonOrNull(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') return null;
        json_decode($raw);
        return json_last_error() === JSON_ERROR_NONE ? mb_substr($raw, 0, 20000) : null;
    }

    /**
     * Translate a seo_meta row into the head-variable overrides consumed by
     * frontendLayoutData()/base.twig. Only emits keys that should override the
     * computed defaults.
     *
     * @param bool $useBasic also override title/meta_description (blog posts);
     *                        pages pass false since their meta lives elsewhere.
     * @return array<string,string>
     */
    public static function toHead(?object $seo, bool $useBasic): array
    {
        if (!$seo) return [];
        $out = [];

        if ($useBasic) {
            if (!empty($seo->meta_title))       $out['title']            = $seo->meta_title;
            if (!empty($seo->meta_description)) $out['meta_description'] = $seo->meta_description;
        }
        if (!empty($seo->canonical_url)) $out['canonical_url'] = $seo->canonical_url;

        $idx = (int) ($seo->robots_index  ?? 1);
        $fol = (int) ($seo->robots_follow ?? 1);
        $out['meta_robots'] = ($idx ? 'index' : 'noindex') . ', ' . ($fol ? 'follow' : 'nofollow');

        if (!empty($seo->og_title))       $out['og_title']       = $seo->og_title;
        if (!empty($seo->og_description)) $out['og_description'] = $seo->og_description;
        if (!empty($seo->og_image)) {
            $out['og_image'] = preg_match('#^https?://#i', (string) $seo->og_image)
                ? (string) $seo->og_image
                : URLROOT . '/' . ltrim((string) $seo->og_image, '/');
        }

        return $out;
    }
}
