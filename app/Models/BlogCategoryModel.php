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
 * Blog categories — supports a parent_id hierarchy (max 2 levels in practice).
 *
 *   getAll              — flat list with parent_name for the legacy admin UI.
 *   getAllWithCounts    — flat list + published post count (sidebar widget).
 *   getTree             — nested ['cat' => ['children' => [...]]] for tree UI.
 *   findBySlug          — frontend lookup for /blog/categoria/:slug.
 */
class BlogCategoryModel
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function getAll(): array
    {
        $this->db->query(
            "SELECT c.*, p.name AS parent_name
               FROM blog_categories c
               LEFT JOIN blog_categories p ON c.parent_id = p.id
              ORDER BY c.name ASC"
        );
        return $this->db->resultSet() ?: [];
    }

    public function findBySlug(string $slug): ?object
    {
        $this->db->query("SELECT * FROM blog_categories WHERE slug = :slug LIMIT 1");
        $this->db->bind(':slug', $slug);
        return $this->db->single() ?: null;
    }

    /**
     * Categories with their published-post counts. Drives the sidebar list.
     * Single query — no N+1.
     *
     * @return object[] [{id, name, slug, parent_id, description, post_count}]
     */
    public function getAllWithCounts(): array
    {
        $this->db->query(
            "SELECT c.id, c.name, c.slug, c.parent_id, c.description,
                    COUNT(DISTINCT CASE
                        WHEN p.status = 'published' AND p.deleted_at IS NULL THEN p.id
                    END) AS post_count
               FROM blog_categories c
               LEFT JOIN blog_post_categories pc ON pc.category_id = c.id
               LEFT JOIN blog_posts p            ON p.id = pc.post_id
              GROUP BY c.id, c.name, c.slug, c.parent_id, c.description
              ORDER BY c.name ASC"
        );
        return $this->db->resultSet() ?: [];
    }

    /**
     * Nested tree for the admin form's category picker.
     *
     * @return object[]  each row has a ->children array (possibly empty).
     */
    public function getTree(): array
    {
        $flat = $this->getAllWithCounts();
        if (!$flat) return [];

        $byId = [];
        foreach ($flat as $row) {
            $row->children = [];
            $byId[(int) $row->id] = $row;
        }
        $tree = [];
        foreach ($byId as $row) {
            $pid = $row->parent_id !== null ? (int) $row->parent_id : null;
            if ($pid !== null && isset($byId[$pid])) {
                $byId[$pid]->children[] = $row;
            } else {
                $tree[] = $row;
            }
        }
        return $tree;
    }

    public function create(string $name, string $slug, ?int $parentId = null, ?string $description = null): bool
    {
        $this->db->query(
            "INSERT INTO blog_categories (name, slug, parent_id, description)
             VALUES (:name, :slug, :parent_id, :description)"
        );
        $this->db->bind(':name', $name);
        $this->db->bind(':slug', $slug);
        $this->db->bind(':parent_id', $parentId);
        $this->db->bind(':description', $description);
        return (bool) $this->db->execute();
    }

    public function update(int $id, string $name, string $slug, ?int $parentId = null, ?string $description = null): bool
    {
        $this->db->query(
            "UPDATE blog_categories
                SET name = :name, slug = :slug, parent_id = :parent_id, description = :description
              WHERE id = :id"
        );
        $this->db->bind(':name', $name);
        $this->db->bind(':slug', $slug);
        $this->db->bind(':parent_id', $parentId);
        $this->db->bind(':description', $description);
        $this->db->bind(':id', $id);
        return (bool) $this->db->execute();
    }

    public function delete(int $id): bool
    {
        $this->db->query("DELETE FROM blog_categories WHERE id = :id");
        $this->db->bind(':id', $id);
        return (bool) $this->db->execute();
    }

    public function getById(int $id): ?object
    {
        $this->db->query("SELECT * FROM blog_categories WHERE id = :id LIMIT 1");
        $this->db->bind(':id', $id);
        return $this->db->single() ?: null;
    }
}
