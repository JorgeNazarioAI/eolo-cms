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

class MenuModel
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function getAll($activeOnly = false, $includeDeleted = false)
    {
        $sql = "SELECT m.*, p.title as page_title 
                FROM nav_menus m 
                LEFT JOIN pages p ON m.page_id = p.id 
                WHERE " . ($includeDeleted ? "m.deleted_at IS NOT NULL" : "m.deleted_at IS NULL");
        
        if ($activeOnly && !$includeDeleted) {
            $sql .= " AND m.is_active = 1";
        }
        $sql .= " ORDER BY m.sort_order ASC";
        
        $this->db->query($sql);
        $results = $this->db->resultSet();
        return $results ? $results : [];
    }

    public function getByPageId($pageId)
    {
        $this->db->query("SELECT * FROM nav_menus WHERE page_id = :page_id");
        $this->db->bind(':page_id', $pageId);
        return $this->db->single();
    }

    public function getById($id, $includeDeleted = false)
    {
        $sql = "SELECT * FROM nav_menus WHERE id = :id";
        if (!$includeDeleted) {
            $sql .= " AND deleted_at IS NULL";
        }
        $this->db->query($sql);
        $this->db->bind(':id', $id);
        return $this->db->single();
    }

    public function create($data)
    {
        $this->db->query("INSERT INTO nav_menus (label, url, sort_order, is_active, parent_id, page_id, icon, target_blank) VALUES (:label, :url, :sort_order, :is_active, :parent_id, :page_id, :icon, :target_blank)");
        $this->db->bind(':label', $data['label']);
        $this->db->bind(':url', $data['url']);
        $this->db->bind(':sort_order', $data['sort_order'] ?? 0);
        $this->db->bind(':is_active', $data['is_active'] ?? 1);
        $this->db->bind(':parent_id', $data['parent_id'] ?? null);
        $this->db->bind(':page_id', $data['page_id'] ?? null);
        $this->db->bind(':icon', $data['icon'] ?? null);
        $this->db->bind(':target_blank', $data['target_blank'] ?? 0);
        
        return $this->db->execute();
    }

    public function update($id, $data)
    {
        $this->db->query("UPDATE nav_menus SET label = :label, url = :url, sort_order = :sort_order, is_active = :is_active, parent_id = :parent_id, page_id = :page_id, icon = :icon, target_blank = :target_blank WHERE id = :id");
        $this->db->bind(':id', $id);
        $this->db->bind(':label', $data['label']);
        $this->db->bind(':url', $data['url']);
        $this->db->bind(':sort_order', $data['sort_order']);
        $this->db->bind(':is_active', $data['is_active']);
        $this->db->bind(':parent_id', $data['parent_id'] ?? null);
        $this->db->bind(':page_id', $data['page_id'] ?? null);
        $this->db->bind(':icon', $data['icon'] ?? null);
        $this->db->bind(':target_blank', $data['target_blank'] ?? 0);
        
        return $this->db->execute();
    }

    public function delete($id)
    {
        $this->db->query("UPDATE nav_menus SET deleted_at = CURRENT_TIMESTAMP WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->execute();
    }

    public function restore($id)
    {
        $this->db->query("UPDATE nav_menus SET deleted_at = NULL WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->execute();
    }

    public function permanentDelete($id)
    {
        $this->db->query("DELETE FROM nav_menus WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->execute();
    }

    public function reorder($orderedIds)
    {
        foreach ($orderedIds as $index => $id) {
            $this->db->query("UPDATE nav_menus SET sort_order = :sort_order WHERE id = :id");
            $this->db->bind(':sort_order', $index);
            $this->db->bind(':id', $id);
            $this->db->execute();
        }
        return true;
    }
}
