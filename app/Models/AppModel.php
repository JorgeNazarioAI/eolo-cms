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

    /** Count persisted instances separately from working copies and library entries. */
    public function sectionDependencies(): ?array
    {
        $counts = [];
        $add = static function (string $type, string $source, int $count) use (&$counts): void {
            if (!\App\Core\SectionSchema::isOpaqueAppType($type)) return;
            $slug = explode('_', $type, 3)[1];
            $counts[$slug][$source] = ($counts[$slug][$source] ?? 0) + $count;
        };
        try {
            $pdo = $this->db->getPdo();
            foreach (['sections', 'reusable_sections'] as $table) {
                foreach ($pdo->query("SELECT type, COUNT(*) AS total FROM $table WHERE type LIKE 'app%' GROUP BY type") as $row) {
                    $add($row->type, $table, (int) $row->total);
                }
            }
            foreach ($pdo->query("SELECT payload_json FROM page_working_versions WHERE payload_json LIKE '%app_%'") as $row) {
                $draft = json_decode($row->payload_json, true, 512, JSON_THROW_ON_ERROR);
                foreach ($draft['sections'] ?? [] as $section) {
                    $add((string) ($section['type'] ?? ''), 'drafts', 1);
                }
            }
        } catch (\PDOException | \JsonException $exception) {
            return null;
        }
        return $counts;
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

        $this->ensureUninstalledSchema();
        $pdo = $this->db->getPdo();
        $prior = $pdo->prepare('SELECT settings FROM app_uninstalled_apps WHERE slug=?');
        $prior->execute([$slug]);
        $settings = $prior->fetchColumn();
        $insert = $pdo->prepare("INSERT INTO apps (slug,name,version,status,settings,installed_at,updated_at) VALUES (?,?,?,'inactive',?,NOW(),NOW())");
        $ok = $insert->execute([$slug, $name, $version, is_string($settings) ? $settings : null]);
        if ($ok) $pdo->prepare('DELETE FROM app_uninstalled_apps WHERE slug=?')->execute([$slug]);
        return $ok;
    }

    public function setStatus(string $slug, string $status): bool
    {
        $status = $status === 'active' ? 'active' : 'inactive';
        $this->db->query("UPDATE apps SET status = :status, updated_at = NOW() WHERE slug = :slug");
        $this->db->bind(':status', $status);
        $this->db->bind(':slug', $slug);
        return $this->db->execute();
    }

    public function uninstall(string $slug, bool $preserveSettings = false): bool
    {
        if ($preserveSettings) {
            $this->ensureUninstalledSchema();
            $row = $this->find($slug);
            if ($row) {
                $stmt = $this->db->getPdo()->prepare('INSERT INTO app_uninstalled_apps (slug,name,version,settings,removed_at) VALUES (?,?,?,?,NOW()) '
                    . 'ON DUPLICATE KEY UPDATE name=VALUES(name),version=VALUES(version),settings=VALUES(settings),removed_at=NOW()');
                $stmt->execute([$slug, $row->name, $row->version, $row->settings]);
            }
        } else {
            try { $stmt = $this->db->getPdo()->prepare('DELETE FROM app_uninstalled_apps WHERE slug=?'); $stmt->execute([$slug]); }
            catch (\PDOException $ignored) {}
        }
        try {
            $this->db->query("DELETE FROM app_package_installations WHERE slug = :slug");
            $this->db->bind(':slug', $slug);
            $this->db->execute();
        } catch (\PDOException $ignored) { /* Older installs may not have the package registry yet. */ }
        $this->db->query("DELETE FROM apps WHERE slug = :slug");
        $this->db->bind(':slug', $slug);
        return $this->db->execute();
    }

    private function ensureUninstalledSchema(): void
    {
        $this->db->getPdo()->exec('CREATE TABLE IF NOT EXISTS app_uninstalled_apps ('
            . 'slug VARCHAR(100) NOT NULL PRIMARY KEY,name VARCHAR(150) NOT NULL,version VARCHAR(64) NOT NULL,settings JSON NULL,'
            . 'removed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    /** Decoded settings object for an App, or null if none stored. */
    public function getSettings(string $slug): mixed
    {
        $row = $this->find($slug);
        if (!$row) {
            try {
                $stmt = $this->db->getPdo()->prepare('SELECT settings FROM app_uninstalled_apps WHERE slug=?');
                $stmt->execute([$slug]);
                $stored = $stmt->fetchColumn();
                return is_string($stored) && $stored !== '' ? json_decode($stored) : null;
            } catch (\PDOException $ignored) { return null; }
        }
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

    /** Atomic optimistic write for an App settings subdocument. */
    public function compareAndSetSettingsVersion(string $slug, string $versionKey, int $expected, mixed $value): bool
    {
        $pdo = $this->db->getPdo();
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT settings FROM apps WHERE slug=? FOR UPDATE');
            $stmt->execute([$slug]);
            $raw = $stmt->fetchColumn();
            if (!is_string($raw)) { $pdo->rollBack(); return false; }
            $settings = json_decode($raw, true) ?: [];
            if ((int) ($settings[$versionKey] ?? 0) !== $expected) { $pdo->rollBack(); return false; }
            $settings = is_object($value) ? json_decode(json_encode($value), true) : (array) $value;
            $settings[$versionKey] = $expected + 1;
            $update = $pdo->prepare('UPDATE apps SET settings=?,updated_at=NOW() WHERE slug=?');
            $update->execute([json_encode($settings, JSON_THROW_ON_ERROR), $slug]);
            $pdo->commit();
            return true;
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            return false;
        }
    }

    public function ensurePackageSchema(): void
    {
        $pdo = $this->db->getPdo();
        $pdo->exec('CREATE TABLE IF NOT EXISTS app_package_installations ('
            . 'slug VARCHAR(100) NOT NULL PRIMARY KEY, version VARCHAR(64) NOT NULL, sha256 CHAR(64) NOT NULL, '
            . 'catalog_version INT UNSIGNED NOT NULL, installed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, '
            . 'updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    public function recordPackage(string $slug, string $version, string $sha256, int $catalogVersion): void
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/', $sha256)) throw new \InvalidArgumentException('Hash de paquete inválido.');
        $this->ensurePackageSchema();
        $pdo = $this->db->getPdo();
        $stmt = $pdo->prepare('INSERT INTO app_package_installations (slug,version,sha256,catalog_version) VALUES (?,?,?,?) '
            . 'ON DUPLICATE KEY UPDATE version=VALUES(version),sha256=VALUES(sha256),catalog_version=VALUES(catalog_version),updated_at=CURRENT_TIMESTAMP');
        $stmt->execute([$slug, $version, $sha256, $catalogVersion]);
    }

    public function packageInfo(string $slug): ?object
    {
        try {
            $stmt = $this->db->getPdo()->prepare('SELECT slug,version,sha256,catalog_version FROM app_package_installations WHERE slug=?');
            $stmt->execute([$slug]);
            $row = $stmt->fetch(\PDO::FETCH_OBJ);
            return $row ?: null;
        } catch (\PDOException $ignored) { return null; }
    }

    public function removePackageInfo(string $slug): void
    {
        try {
            $stmt = $this->db->getPdo()->prepare('DELETE FROM app_package_installations WHERE slug=?');
            $stmt->execute([$slug]);
        } catch (\PDOException $ignored) {}
    }

    /** @return array<string,object> */
    public function packageInstallations(): array
    {
        try {
            $rows = $this->db->getPdo()->query('SELECT slug,version,sha256,catalog_version FROM app_package_installations')->fetchAll(\PDO::FETCH_OBJ);
            $out = [];
            foreach ($rows as $row) $out[$row->slug] = $row;
            return $out;
        } catch (\PDOException $ignored) {
            return [];
        }
    }
}
