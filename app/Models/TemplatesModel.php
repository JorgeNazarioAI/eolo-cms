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
 * CRUD for `templates`. Thin layer — the heavy lifting (file IO, FK remap)
 * lives in TemplateExporter / TemplateInstaller.
 */
class TemplatesModel
{
    /** Retention cap surfaced in UI. Enforced by the controller, not the DB. */
    public const MAX_TEMPLATES = 20;

    /** Soft warning when total storage of templates exceeds this. */
    public const STORAGE_WARN_BYTES = 2 * 1024 * 1024 * 1024; // 2 GB

    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function findById(int $id): ?object
    {
        $this->db->query("SELECT * FROM templates WHERE id = :id LIMIT 1");
        $this->db->bind(':id', $id);
        $row = $this->db->single();
        return $row ?: null;
    }

    public function findBySlug(string $slug): ?object
    {
        $this->db->query("SELECT * FROM templates WHERE slug = :slug LIMIT 1");
        $this->db->bind(':slug', $slug);
        $row = $this->db->single();
        return $row ?: null;
    }

    /** @return object[] */
    public function listAll(): array
    {
        $this->db->query("SELECT * FROM templates ORDER BY created_at DESC");
        return $this->db->resultSet() ?: [];
    }

    public function count(): int
    {
        $this->db->query("SELECT COUNT(*) AS n FROM templates");
        $row = $this->db->single();
        return (int) ($row->n ?? 0);
    }

    /**
     * Insert from a validated manifest. Caller is responsible for placing
     * files under storage/templates/{slug}/ first.
     */
    public function create(array $manifest, string $folderPath): int
    {
        $this->db->query(
            "INSERT INTO templates
                (name, slug, description, author, version, min_cms_version,
                 schema_version, section_types, scope, folder_path, screenshot)
             VALUES
                (:name, :slug, :desc, :author, :version, :min_cms_version,
                 :schema_version, :section_types, :scope, :folder_path, :screenshot)"
        );
        $this->db->bind(':name',            (string) $manifest['name']);
        $this->db->bind(':slug',            (string) $manifest['slug']);
        $this->db->bind(':desc',            (string) ($manifest['description'] ?? ''));
        $this->db->bind(':author',          (string) ($manifest['author'] ?? ''));
        $this->db->bind(':version',         (string) ($manifest['version'] ?? '1.0.0'));
        $this->db->bind(':min_cms_version', $manifest['min_cms_version'] ?? null);
        $this->db->bind(':schema_version',  $manifest['schema_version'] ?? null);
        $this->db->bind(':section_types',   isset($manifest['section_types']) ? json_encode($manifest['section_types']) : null);
        $this->db->bind(':scope',           isset($manifest['scope']) ? json_encode($manifest['scope']) : null);
        $this->db->bind(':folder_path',     $folderPath);
        $this->db->bind(':screenshot',      $manifest['screenshot'] ?? null);
        if (!$this->db->execute()) {
            throw new \RuntimeException('Failed to insert template registry row.');
        }
        return (int) $this->db->lastInsertId();
    }

    public function markInstalled(int $id): bool
    {
        $this->db->query("UPDATE templates SET last_installed_at = NOW() WHERE id = :id");
        $this->db->bind(':id', $id);
        return (bool) $this->db->execute();
    }

    public function delete(int $id): bool
    {
        $this->db->query("DELETE FROM templates WHERE id = :id");
        $this->db->bind(':id', $id);
        return (bool) $this->db->execute();
    }

    /** Sum of `folder_path` directory sizes — used by the storage-budget warning. */
    public function totalStorageBytes(): int
    {
        $total = 0;
        foreach ($this->listAll() as $tpl) {
            if (!empty($tpl->folder_path) && is_dir($tpl->folder_path)) {
                $total += self::dirSize($tpl->folder_path);
            }
        }
        return $total;
    }

    private static function dirSize(string $dir): int
    {
        $size = 0;
        if (!is_dir($dir)) return 0;
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $file) {
            /** @var \SplFileInfo $file */
            if ($file->isFile()) $size += $file->getSize();
        }
        return $size;
    }
}
