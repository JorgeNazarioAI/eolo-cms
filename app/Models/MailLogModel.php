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

class MailLogModel
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function getAll($filters = [])
    {
        $sql = "SELECT * FROM mail_logs WHERE 1=1";
        $binds = [];

        if (!empty($filters['status'])) {
            $sql .= " AND status = :status";
            $binds[':status'] = $filters['status'];
        }
        if (!empty($filters['search'])) {
            $sql .= " AND to_email LIKE :search";
            $binds[':search'] = '%' . $filters['search'] . '%';
        }
        if (!empty($filters['date_from'])) {
            $sql .= " AND created_at >= :date_from";
            $binds[':date_from'] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $sql .= " AND created_at <= :date_to";
            $binds[':date_to'] = $filters['date_to'] . ' 23:59:59';
        }

        $sql .= " ORDER BY created_at DESC LIMIT 200";

        $this->db->query($sql);
        foreach ($binds as $k => $v) {
            $this->db->bind($k, $v);
        }
        return $this->db->resultSet();
    }

    public function log($to, $subject, $status, $errorMsg = null, $context = null, $provider = 'smtp')
    {
        $this->db->query("INSERT INTO mail_logs (to_email, subject, provider, status, error_message, context) VALUES (:to, :subject, :provider, :status, :error_msg, :context)");
        $this->db->bind(':to', $to);
        $this->db->bind(':subject', $subject);
        $this->db->bind(':provider', $provider);
        $this->db->bind(':status', $status);
        $this->db->bind(':error_msg', $errorMsg);
        $this->db->bind(':context', $context ? json_encode($context) : null);
        return $this->db->execute();
    }

    public function deleteOlder($days = 90)
    {
        $this->db->query("DELETE FROM mail_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL :days DAY)");
        $this->db->bind(':days', $days);
        return $this->db->execute();
    }
}
