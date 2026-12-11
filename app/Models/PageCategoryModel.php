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
 * Page categories — supports a parent_id hierarchy, mirroring
 * BlogCategoryModel so the admin UX stays identical for both content types.
 *
 *   getAll   — flat list with parent_name for the admin list/select.
 *   getById  — single category lookup.
 *   getTree  — nested ['cat' => ['children' => [...]]] for the tree picker.
 *
 * Kept separate from BlogCategoryModel on purpose: page and blog taxonomies
 * live in different tables and must not mix.
 */
class PageCategoryModel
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
               FROM page_categories c
               LEFT JOIN page_categories p ON c.parent_id = p.id
              ORDER BY c.name ASC"
        );
        return $this->db->resultSet() ?: [];
    }

    public function getById(int $id): ?object
    {
        $this->db->query("SELECT * FROM page_categories WHERE id = :id LIMIT 1");
        $this->db->bind(':id', $id);
        return $this->db->single() ?: null;
    }

    public function findBySlug(string $slug): ?object
    {
        $this->db->query("SELECT * FROM page_categories WHERE slug = :slug LIMIT 1");
        $this->db->bind(':slug', $slug);
        return $this->db->single() ?: null;
    }

    /**
     * Nested tree for the page form's category picker.
     *
     * @return object[]  each row carries a ->children array (possibly empty).
     */
    public function getTree(): array
    {
        $flat = $this->getAll();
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

    public function create(string $name, string $slug, ?int $parentId = null): bool
    {
        $this->db->query(
            "INSERT INTO page_categories (name, slug, parent_id)
             VALUES (:name, :slug, :parent_id)"
        );
        $this->db->bind(':name', $name);
        $this->db->bind(':slug', $slug);
        $this->db->bind(':parent_id', $parentId);
        return (bool) $this->db->execute();
    }

    public function update(int $id, string $name, string $slug, ?int $parentId = null): bool
    {
        $this->db->query(
            "UPDATE page_categories
                SET name = :name, slug = :slug, parent_id = :parent_id
              WHERE id = :id"
        );
        $this->db->bind(':name', $name);
        $this->db->bind(':slug', $slug);
        $this->db->bind(':parent_id', $parentId);
        $this->db->bind(':id', $id);
        return (bool) $this->db->execute();
    }

    public function delete(int $id): bool
    {
        $this->db->query("DELETE FROM page_categories WHERE id = :id");
        $this->db->bind(':id', $id);
        return (bool) $this->db->execute();
    }
}
