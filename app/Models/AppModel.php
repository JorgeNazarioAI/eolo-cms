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
 * Persistence for the `apps` registry table — one row per installed App.
 *
 * Schema (see database/migrate_apps.php):
 *   slug (PK), name, version, status ENUM('active','inactive'),
 *   settings JSON NULL, installed_at, updated_at
 *
 * This model is the source of truth for *installed* state. Whether the files
 * for an App exist on disk is the AppManager's concern; this model only
 * tracks what has been installed and its activation status + settings.
 */
class AppModel
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** All registered Apps, newest install first. */
    public function all(): array
    {
        $this->db->query("SELECT * FROM apps ORDER BY installed_at DESC, slug ASC");
        return $this->db->resultSet() ?: [];
    }

    /** A single App row by slug, or null. */
    public function find(string $slug): ?object
    {
        $this->db->query("SELECT * FROM apps WHERE slug = :slug");
        $this->db->bind(':slug', $slug);
        $row = $this->db->single();
        return $row ?: null;
    }

    /** Map of slug => status for every installed App. */
    public function statusMap(): array
    {
        $map = [];
        foreach ($this->all() as $row) {
            $map[$row->slug] = $row->status;
        }
        return $map;
    }

    /** Slugs of Apps currently active. */
    public function activeSlugs(): array
    {
        $this->db->query("SELECT slug FROM apps WHERE status = 'active'");
        $rows = $this->db->resultSet() ?: [];
        return array_map(static fn($r) => $r->slug, $rows);
    }

    public function isInstalled(string $slug): bool
    {
        return $this->find($slug) !== null;
    }

    public function isActive(string $slug): bool
    {
        $row = $this->find($slug);
        return $row !== null && $row->status === 'active';
    }

    /**
     * Insert (or refresh) an install record. Activation status defaults to
     * 'inactive' on first install and is preserved on re-install/upgrade.
     */
    public function install(string $slug, string $name, string $version): bool
    {
        $existing = $this->find($slug);
        if ($existing) {
            $this->db->query(
                "UPDATE apps SET name = :name, version = :version, updated_at = NOW() WHERE slug = :slug"
            );
            $this->db->bind(':name', $name);
            $this->db->bind(':version', $version);
            $this->db->bind(':slug', $slug);
            return $this->db->execute();
        }

        $this->db->query(
            "INSERT INTO apps (slug, name, version, status, installed_at, updated_at)
             VALUES (:slug, :name, :version, 'inactive', NOW(), NOW())"
        );
        $this->db->bind(':slug', $slug);
        $this->db->bind(':name', $name);
        $this->db->bind(':version', $version);
        return $this->db->execute();
    }

    public function setStatus(string $slug, string $status): bool
    {
        $status = $status === 'active' ? 'active' : 'inactive';
        $this->db->query("UPDATE apps SET status = :status, updated_at = NOW() WHERE slug = :slug");
        $this->db->bind(':status', $status);
        $this->db->bind(':slug', $slug);
        return $this->db->execute();
    }

    public function uninstall(string $slug): bool
    {
        $this->db->query("DELETE FROM apps WHERE slug = :slug");
        $this->db->bind(':slug', $slug);
        return $this->db->execute();
    }

    /** Decoded settings object for an App, or null if none stored. */
    public function getSettings(string $slug): mixed
    {
        $row = $this->find($slug);
        if (!$row || $row->settings === null || $row->settings === '') {
            return null;
        }
        return json_decode($row->settings);
    }

    public function setSettings(string $slug, mixed $value): bool
    {
        $this->db->query("UPDATE apps SET settings = :settings, updated_at = NOW() WHERE slug = :slug");
        $this->db->bind(':settings', json_encode($value));
        $this->db->bind(':slug', $slug);
        return $this->db->execute();
    }
}
