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

class RedirectModel
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function getAll()
    {
        $this->db->query("SELECT r.*, u.name as created_by_name FROM redirects r LEFT JOIN users u ON r.created_by = u.id ORDER BY r.created_at DESC");
        return $this->db->resultSet();
    }

    public function findById($id)
    {
        $this->db->query("SELECT * FROM redirects WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->single();
    }

    public function findByPath($path)
    {
        $this->db->query("SELECT * FROM redirects WHERE from_path = :path AND is_enabled = 1");
        $this->db->bind(':path', $path);
        return $this->db->single();
    }

    public function create($data, $userId = null)
    {
        $this->db->query("INSERT INTO redirects (from_path, to_url, status_code, is_enabled, created_by) VALUES (:from_path, :to_url, :status_code, :is_enabled, :created_by)");
        $this->db->bind(':from_path', $data['from_path']);
        $this->db->bind(':to_url', $data['to_url']);
        $this->db->bind(':status_code', $data['status_code'] ?? 301);
        $this->db->bind(':is_enabled', $data['is_enabled'] ?? 1);
        $this->db->bind(':created_by', $userId);

        if ($this->db->execute()) {
            return $this->db->lastInsertId();
        }
        return false;
    }

    public function update($id, $data)
    {
        $this->db->query("UPDATE redirects SET from_path = :from_path, to_url = :to_url, status_code = :status_code, is_enabled = :is_enabled WHERE id = :id");
        $this->db->bind(':id', $id);
        $this->db->bind(':from_path', $data['from_path']);
        $this->db->bind(':to_url', $data['to_url']);
        $this->db->bind(':status_code', $data['status_code'] ?? 301);
        $this->db->bind(':is_enabled', $data['is_enabled'] ?? 1);
        return $this->db->execute();
    }

    public function delete($id)
    {
        $this->db->query("DELETE FROM redirects WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->execute();
    }

    public function toggle($id)
    {
        $this->db->query("UPDATE redirects SET is_enabled = NOT is_enabled WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->execute();
    }

    public function incrementHits($id)
    {
        $this->db->query("UPDATE redirects SET hits = hits + 1 WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->execute();
    }

    /**
     * Create auto-redirect when slug changes
     */
    public function autoOnSlugChange($oldSlug, $newSlug, $userId = null)
    {
        $fromPath = '/' . ltrim($oldSlug, '/');
        $toUrl = '/' . ltrim($newSlug, '/');

        // If old redirect exists for the same from_path, update it
        $this->db->query("SELECT id FROM redirects WHERE from_path = :path");
        $this->db->bind(':path', $fromPath);
        $existing = $this->db->single();
        if ($existing) {
            return $this->update($existing->id, [
                'from_path' => $fromPath,
                'to_url' => $toUrl,
                'status_code' => 301,
                'is_enabled' => 1,
            ]);
        }

        // Also clean up old redirects pointing to the old slug to avoid chains
        $this->db->query("UPDATE redirects SET to_url = :to_url WHERE to_url = :old_url");
        $this->db->bind(':to_url', $toUrl);
        $this->db->bind(':old_url', $fromPath);
        if (!$this->db->execute()) return false;

        return $this->create([
            'from_path' => $fromPath,
            'to_url' => $toUrl,
            'status_code' => 301,
            'is_enabled' => 1,
        ], $userId);
    }
}
