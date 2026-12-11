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
 * Broken-URL log (seo_404_logs). One row per path; repeat hits bump a counter
 * instead of inserting duplicates, so the admin sees the worst offenders first.
 */
class Seo404Model
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?: Database::getInstance();
    }

    /** Record a 404 hit. Upserts on path so repeats just increment `hits`. */
    public function log(string $path, ?string $referer = null): void
    {
        $path = mb_substr($path, 0, 255);
        $referer = $referer !== null ? mb_substr($referer, 0, 255) : null;
        $this->db->query(
            "INSERT INTO seo_404_logs (path, referer, hits)
             VALUES (:p, :r, 1)
             ON DUPLICATE KEY UPDATE hits = hits + 1, referer = VALUES(referer),
                                     resolved = 0, last_seen = CURRENT_TIMESTAMP"
        );
        $this->db->bind(':p', $path);
        $this->db->bind(':r', $referer);
        $this->db->execute();
    }

    /** @return array<int,object> */
    public function getAll(bool $unresolvedOnly = true): array
    {
        $sql = "SELECT * FROM seo_404_logs";
        if ($unresolvedOnly) $sql .= " WHERE resolved = 0";
        $sql .= " ORDER BY hits DESC, last_seen DESC LIMIT 500";
        $this->db->query($sql);
        return $this->db->resultSet() ?: [];
    }

    public function findById(int $id): ?object
    {
        $this->db->query("SELECT * FROM seo_404_logs WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->single() ?: null;
    }

    /** Mark a logged path as handled (e.g. once a redirect was created). */
    public function markResolved(int $id): void
    {
        $this->db->query("UPDATE seo_404_logs SET resolved = 1 WHERE id = :id");
        $this->db->bind(':id', $id);
        $this->db->execute();
    }

    public function delete(int $id): void
    {
        $this->db->query("DELETE FROM seo_404_logs WHERE id = :id");
        $this->db->bind(':id', $id);
        $this->db->execute();
    }

    public function countUnresolved(): int
    {
        $this->db->query("SELECT COUNT(*) AS n FROM seo_404_logs WHERE resolved = 0");
        $row = $this->db->single();
        return (int) ($row->n ?? 0);
    }
}
