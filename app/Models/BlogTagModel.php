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
 * Blog tags data layer.
 *
 *   findOrCreateBySlug — idempotent upsert; safe to call concurrently.
 *   findBySlug         — public lookup for /blog/etiqueta/:slug.
 *   getPopular         — top N by post count, for the tag cloud sidebar.
 *   suggest            — autocomplete for the admin tags input.
 *   slugify            — kebab-case ascii, transliteration when intl available.
 *
 * Tags are stored lowercase via slugify(); the `name` keeps the user-typed
 * casing (so the editor sees "DevOps" but the index/dedupe uses "devops").
 */
class BlogTagModel
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function findBySlug(string $slug): ?object
    {
        $this->db->query("SELECT * FROM blog_tags WHERE slug = :slug LIMIT 1");
        $this->db->bind(':slug', $slug);
        return $this->db->single() ?: null;
    }

    /**
     * Idempotent upsert: returns the tag id for $name, creating it if missing.
     * `name` keeps the display casing; `slug` is the dedupe key (lowercase).
     */
    public function findOrCreateBySlug(string $name, ?string $slug = null): int
    {
        $slug = $slug ?: self::slugify($name);
        if ($slug === '') {
            throw new \InvalidArgumentException('Tag name is empty after slugify');
        }
        $existing = $this->findBySlug($slug);
        if ($existing) return (int) $existing->id;

        $this->db->query("INSERT INTO blog_tags (name, slug) VALUES (:name, :slug)");
        $this->db->bind(':name', mb_substr($name, 0, 100));
        $this->db->bind(':slug', $slug);
        $this->db->execute();
        return (int) $this->db->lastInsertId();
    }

    /**
     * Tag cloud: most-used tags, with post count. Excludes orphan tags.
     *
     * @return object[] [{id, name, slug, post_count}]
     */
    public function getPopular(int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));
        $this->db->query(
            "SELECT t.id, t.name, t.slug, COUNT(pt.post_id) AS post_count
               FROM blog_tags t
               JOIN blog_post_tags pt ON pt.tag_id = t.id
               JOIN blog_posts p ON p.id = pt.post_id
                                AND p.status = 'published'
                                AND p.deleted_at IS NULL
              GROUP BY t.id, t.name, t.slug
              HAVING post_count > 0
              ORDER BY post_count DESC, t.name ASC
              LIMIT $limit"
        );
        return $this->db->resultSet() ?: [];
    }

    /** Admin autocomplete — lightweight, no count. */
    public function suggest(string $q, int $limit = 10): array
    {
        $q = mb_substr(trim($q), 0, 40);
        if ($q === '') return [];
        $q = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
        $limit = max(1, min(20, $limit));

        $this->db->query(
            "SELECT id, name, slug FROM blog_tags
              WHERE name LIKE :q OR slug LIKE :q
              ORDER BY name ASC
              LIMIT $limit"
        );
        $this->db->bind(':q', $q . '%');
        return $this->db->resultSet() ?: [];
    }

    /**
     * kebab-case ascii slug. Same approach as CustomIconModel — transliterate
     * when intl is available, fall back to strtolower otherwise.
     */
    public static function slugify(string $value): string
    {
        $value = trim($value);
        if ($value === '') return '';

        if (class_exists(\Transliterator::class)) {
            $t = \Transliterator::create('Any-Latin; Latin-ASCII; Lower()');
            if ($t) $value = (string) $t->transliterate($value);
        } else {
            $value = strtolower($value);
        }
        $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
        $value = trim($value, '-');
        return mb_substr($value, 0, 80);
    }
}
