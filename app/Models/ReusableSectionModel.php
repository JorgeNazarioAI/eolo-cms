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

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** All reusable blocks (most recent first) for the library picker. */
    public function getAll(): array
    {
        $this->db->query("SELECT * FROM reusable_sections ORDER BY updated_at DESC");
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
    public function create(string $name, string $type, string $contentJson, string $settingsJson)
    {
        $this->db->query("INSERT INTO reusable_sections (name, type, content_json, settings_json) VALUES (:name, :type, :content, :settings)");
        $this->db->bind(':name', $name);
        $this->db->bind(':type', $type);
        $this->db->bind(':content', $contentJson);
        $this->db->bind(':settings', $settingsJson);
        if ($this->db->execute()) {
            (new \App\Core\CacheService())->clearAll();
            return $this->db->lastInsertId();
        }
        return false;
    }

    /** Update a block's content; propagates to all referencing pages. */
    public function update($id, string $contentJson, string $settingsJson): bool
    {
        $this->db->query("UPDATE reusable_sections SET content_json = :content, settings_json = :settings WHERE id = :id");
        $this->db->bind(':id', $id);
        $this->db->bind(':content', $contentJson);
        $this->db->bind(':settings', $settingsJson);
        $result = $this->db->execute();
        // Whole-cache purge keeps it simple + consistent with the rest of the
        // app (every section write already calls clearAll()).
        if ($result) (new \App\Core\CacheService())->clearAll();
        return $result;
    }

    /** Rename a block. */
    public function rename($id, string $name): bool
    {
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
        $this->db->query(
            "SELECT DISTINCT p.id, p.title
               FROM sections s
               JOIN pages p ON p.id = s.page_id
              WHERE s.reusable_id = :id
                AND s.deleted_at IS NULL
                AND p.deleted_at IS NULL
              ORDER BY p.title"
        );
        $this->db->bind(':id', (int) $id);
        return $this->db->resultSet() ?: [];
    }

    /**
     * Delete a block losslessly: bake its current content into every
     * referencing section's own content_json snapshot, drop the link, then
     * remove the block. Sections keep rendering their last-known content.
     */
    public function delete($id): bool
    {
        $block = $this->getById($id);
        if (!$block) return false;

        // Bake current content into referencing sections + detach.
        $this->db->query("UPDATE sections SET content_json = :content, settings_json = :settings, reusable_id = NULL WHERE reusable_id = :id");
        $this->db->bind(':content', $block->content_json);
        $this->db->bind(':settings', $block->settings_json);
        $this->db->bind(':id', $id);
        $this->db->execute();

        $this->db->query("DELETE FROM reusable_sections WHERE id = :id");
        $this->db->bind(':id', $id);
        $result = $this->db->execute();
        if ($result) (new \App\Core\CacheService())->clearAll();
        return $result;
    }
}
