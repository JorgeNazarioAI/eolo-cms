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

class AuditModel
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function getAll($limit = 50)
    {
        $this->db->query("SELECT a.*, u.name as user_name FROM audit_logs a LEFT JOIN users u ON a.user_id = u.id ORDER BY a.created_at DESC LIMIT :limit");
        $this->db->bind(':limit', $limit);
        return $this->db->resultSet();
    }

    public function log($user_id, $action, $entity, $entity_id = null, $diff = null)
    {
        $this->db->query("INSERT INTO audit_logs (user_id, action, entity, entity_id, diff_json) VALUES (:user_id, :action, :entity, :entity_id, :diff)");
        $this->db->bind(':user_id', $user_id);
        $this->db->bind(':action', $action);
        $this->db->bind(':entity', $entity);
        $this->db->bind(':entity_id', $entity_id);
        $this->db->bind(':diff', $diff ? json_encode($diff) : null);
        return $this->db->execute();
    }

    /**
     * Delete all audit logs
     */
    public function clearAll()
    {
        $this->db->query("DELETE FROM audit_logs");
        return $this->db->execute();
    }

    /**
     * Delete logs older than X days
     */
    public function cleanup($days)
    {
        if ($days <= 0) return;
        $this->db->query("DELETE FROM audit_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL :days DAY)");
        $this->db->bind(':days', $days);
        return $this->db->execute();
    }
}