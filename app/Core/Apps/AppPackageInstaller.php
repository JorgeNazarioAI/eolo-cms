<?php
declare(strict_types=1);

namespace App\Core\Apps;

use App\Models\AppModel;
use App\Services\BackupService;
use RuntimeException;

/** Stages, installs and restores already verified local catalog packages. */
final class AppPackageInstaller
{
    private string $root;
    private string $appsRoot;

    public function __construct(private AppPackageVerifier $verifier, private AppManager $manager, private AppModel $apps, ?string $root = null)
    {
        $base = $root ?? (defined('APPROOT') ? APPROOT : dirname(__DIR__, 4));
        $this->root = rtrim(realpath($base) ?: $base, '/\\');
        $this->appsRoot = $this->root . '/apps';
    }

    /** @return array{ok:bool,message:string,backup?:string,version?:string} */
    public function installOrUpdate(string $slug, string $version, \App\Core\Router $router, HookManager $hooks, bool $confirmDatabaseBackup): array
    {
        try { $lock = AppOperationLock::acquire($slug, $this->root); }
        catch (\Throwable $error) { return ['ok' => false, 'message' => $error->getMessage()]; }
        $staged = null; $previous = null; $databaseBackup = null; $target = $this->appsRoot . '/' . $slug;
        $row = $this->apps->find($slug);
        $previousPackageInfo = null;
        try {
            $this->apps->ensurePackageSchema();
            $previousPackageInfo = $this->apps->packageInfo($slug);
            $staged = $this->verifier->stage($slug, $version);
            $packageHash = $staged['sha256'];
            $catalogVersion = (int) ($staged['release']['_catalog_version'] ?? 0);
            $migrationFiles = glob($staged['stage'] . '/migrations/*.php') ?: [];
            if ($migrationFiles && !$confirmDatabaseBackup) throw new RuntimeException('Esta App trae migraciones. Confirma la copia de base de datos antes de continuar.');
            if (is_link($target)) throw new RuntimeException('El destino de la App es un enlace y no se puede reemplazar.');
            if ($row === null && file_exists($target)) throw new RuntimeException('Ya existe una carpeta con este slug. Se requiere una revisión manual antes de reemplazarla.');
            if ($row !== null && !is_dir($target)) throw new RuntimeException('La instalación registrada no tiene carpeta para actualizar.');
            if ($row !== null && $row->status === 'active') throw new RuntimeException('Desactiva la App antes de actualizarla. Sus ajustes y contenido se conservarán.');

            if ($migrationFiles) {
                $databaseBackup = (new BackupService($this->root))->createBackup(['include_db' => true, 'include_files' => false]);
            }
            $historyId = null;
            $baseline = [];
            if ($row !== null) {
                $historyId = date('YmdHis') . '-' . bin2hex(random_bytes(4));
                $historyDir = $this->historyDir($slug, $historyId);
                if (!mkdir($historyDir, 0700, true)) throw new RuntimeException('No se pudo reservar el punto de recuperación.');
                $this->renameDirectory($target, $historyDir . '/app');
                $previous = $historyDir . '/app';
                $baseline = $this->migrationHashes($previous);
                $this->writeHistory($historyDir, [
                    'slug' => $slug, 'version' => (string) $row->version, 'created_at' => date(DATE_ATOM),
                    'code_sha256' => $this->treeHash($previous), 'database_backup' => $databaseBackup['filename'] ?? null,
                    'package_info' => $previousPackageInfo ? (array) $previousPackageInfo : null,
                    'source' => $previousPackageInfo ? 'verified-package-snapshot' : 'previous-local-installation',
                ]);
            }

            if (!rename($staged['stage'], $target)) throw new RuntimeException('No se pudo activar la carpeta verificada.');
            $staged = null;
            $result = $row === null
                ? $this->manager->installVerifiedPackage($slug, $router, $hooks)
                : $this->manager->upgrade($slug, $router, $hooks, $baseline);
            if (!$result[0]) {
                $this->removeTree($target);
                if ($previous !== null && is_dir($previous)) $this->renameDirectory($previous, $target);
                return ['ok' => false, 'message' => $result[1] . ($databaseBackup ? ' La base no se restauró automáticamente. Copia disponible: ' . $databaseBackup['filename'] . '.' : ''), 'backup' => $databaseBackup['filename'] ?? ''];
            }
            $this->apps->recordPackage($slug, $version, $packageHash, $catalogVersion);
            $this->invalidateOpcache($target);
            (new \App\Core\CacheService())->clearAll();
            return ['ok' => true, 'message' => $result[1] . ($databaseBackup ? ' Copia de base de datos: ' . $databaseBackup['filename'] . '.' : ''), 'backup' => $databaseBackup['filename'] ?? '', 'version' => $version];
        } catch (\Throwable $error) {
            if (is_dir($target) && $previous !== null && is_dir($previous)) {
                $this->removeTree($target);
                $this->renameDirectory($previous, $target);
                $this->apps->install($slug, (string) $row->name, (string) $row->version);
                if ($previousPackageInfo) $this->apps->recordPackage($slug, (string) $previousPackageInfo->version, (string) $previousPackageInfo->sha256, (int) $previousPackageInfo->catalog_version);
                else $this->apps->removePackageInfo($slug);
            } elseif ($row === null && is_dir($target)) {
                $this->removeTree($target);
                $this->apps->uninstall($slug);
                $this->apps->removePackageInfo($slug);
            }
            return ['ok' => false, 'message' => $error->getMessage() . ($databaseBackup ? ' La base no se restauró automáticamente. Copia disponible: ' . $databaseBackup['filename'] . '.' : ''), 'backup' => $databaseBackup['filename'] ?? ''];
        } finally {
            if (is_array($staged) && isset($staged['stage'])) $this->removeTree($staged['stage']);
            AppOperationLock::release($lock);
        }
    }

    /** Restore code from a retained snapshot. Database restore is explicitly opt-in because it replaces the whole DB. */
    public function rollback(string $slug, string $historyId, bool $confirmDatabaseRestore): array
    {
        try { $lock = AppOperationLock::acquire($slug, $this->root); }
        catch (\Throwable $error) { return ['ok' => false, 'message' => $error->getMessage()]; }
        $target = $this->appsRoot . '/' . $slug;
        $history = $this->historyDir($slug, $historyId);
        $current = null;
        $databaseRestored = false;
        try {
            if (!preg_match('/\A[0-9]{14}-[a-f0-9]{8}\z/', $historyId) || is_link($history) || !is_dir($history . '/app') || is_link($history . '/app')) {
                throw new RuntimeException('El punto de recuperación no existe.');
            }
            $meta = json_decode((string) file_get_contents($history . '/history.json'), true);
            if (!is_array($meta) || ($meta['slug'] ?? '') !== $slug || !hash_equals((string) ($meta['code_sha256'] ?? ''), $this->treeHash($history . '/app'))) {
                throw new RuntimeException('La copia de código está incompleta o cambió.');
            }
            $row = $this->apps->find($slug);
            if (!$row || !is_dir($target) || $row->status === 'active') throw new RuntimeException('Desactiva la App antes de recuperar su código.');
            $dbBackup = $meta['database_backup'] ?? null;
            if (is_string($dbBackup) && $dbBackup !== '') {
                if (!$confirmDatabaseRestore) throw new RuntimeException('La reversión requiere confirmación. Restaurar reemplaza toda la base con la copia anterior.');
            }
            $currentId = date('YmdHis') . '-' . bin2hex(random_bytes(4));
            $currentDir = $this->historyDir($slug, $currentId);
            if (!mkdir($currentDir, 0700, true)) throw new RuntimeException('No se pudo guardar el código actual.');
            $this->renameDirectory($target, $currentDir . '/app');
            $current = $currentDir . '/app';
            if (!rename($history . '/app', $target)) throw new RuntimeException('No se pudo restaurar el código anterior.');
            if (is_string($dbBackup) && $dbBackup !== '') {
                (new BackupService($this->root))->restoreBackup($dbBackup);
                $databaseRestored = true;
            }
            $this->apps->install($slug, (string) ($meta['name'] ?? $row->name), (string) $meta['version']);
            $packageInfo = $meta['package_info'] ?? null;
            if (is_array($packageInfo) && isset($packageInfo['version'], $packageInfo['sha256'], $packageInfo['catalog_version'])) {
                $this->apps->recordPackage($slug, (string) $packageInfo['version'], (string) $packageInfo['sha256'], (int) $packageInfo['catalog_version']);
            } else {
                $this->apps->removePackageInfo($slug);
            }
            $this->invalidateOpcache($target);
            (new \App\Core\CacheService())->clearAll();
            return ['ok' => true, 'message' => 'Código restaurado a ' . $meta['version'] . '. La App sigue inactiva hasta que la revises y la actives.'];
        } catch (\Throwable $error) {
            if (!$databaseRestored && $current !== null && is_dir($current)) {
                if (is_dir($target)) $this->removeTree($target);
                if (!is_dir($target)) $this->renameDirectory($current, $target);
            }
            return ['ok' => false, 'message' => $error->getMessage()];
        } finally {
            AppOperationLock::release($lock);
        }
    }

    /** @return list<array{id:string,version:string,created_at:string,database_backup:?string}> */
    public function history(string $slug): array
    {
        if (!preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug)) return [];
        $dir = $this->root . '/storage/app-rollback/' . $slug;
        $rows = [];
        foreach (glob($dir . '/*/history.json') ?: [] as $file) {
            if (is_link($file)) continue;
            $data = json_decode((string) file_get_contents($file), true);
            if (!is_array($data) || ($data['slug'] ?? '') !== $slug) continue;
            $appDir = dirname($file) . '/app';
            try {
                if (!is_dir($appDir) || is_link($appDir) || !hash_equals((string) ($data['code_sha256'] ?? ''), $this->treeHash($appDir))) continue;
            } catch (\Throwable $ignored) { continue; }
            $rows[] = ['id' => basename(dirname($file)), 'version' => (string) ($data['version'] ?? ''), 'created_at' => (string) ($data['created_at'] ?? ''), 'database_backup' => $data['database_backup'] ?? null];
        }
        usort($rows, static fn($a, $b) => strcmp($b['id'], $a['id']));
        return $rows;
    }

    private function historyDir(string $slug, string $id): string { return $this->root . '/storage/app-rollback/' . $slug . '/' . $id; }

    private function migrationHashes(string $appDir): array
    {
        $out = [];
        foreach (glob($appDir . '/migrations/*.php') ?: [] as $file) {
            if (is_link($file) || !is_file($file)) throw new RuntimeException('La App anterior tiene una migración no regular.');
            $out[basename($file)] = hash_file('sha256', $file);
        }
        return $out;
    }

    private function treeHash(string $directory): string
    {
        $items = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $item) {
            if ($item->isLink() || !$item->isFile()) throw new RuntimeException('La copia contiene un enlace o elemento no regular.');
            $relative = substr($item->getPathname(), strlen($directory) + 1);
            $items[$relative] = hash_file('sha256', $item->getPathname());
        }
        ksort($items);
        return hash('sha256', json_encode($items, JSON_THROW_ON_ERROR));
    }

    private function writeHistory(string $dir, array $data): void
    {
        $data['name'] = json_decode((string) file_get_contents($dir . '/app/app.json'), true)['name'] ?? '';
        $raw = json_encode($data, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        if (file_put_contents($dir . '/history.json', $raw, LOCK_EX) !== strlen($raw)) throw new RuntimeException('No se pudo registrar la copia de recuperación.');
    }

    private function renameDirectory(string $from, string $to): void
    {
        if (is_link($from) || !is_dir($from) || !rename($from, $to)) throw new RuntimeException('No se pudo mover una carpeta de App.');
    }

    private function invalidateOpcache(string $directory): void
    {
        if (!function_exists('opcache_invalidate')) return;
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) if ($file->isFile() && str_ends_with($file->getFilename(), '.php')) @opcache_invalidate($file->getPathname(), true);
    }

    private function removeTree(string $path): void
    {
        if (!is_dir($path) || is_link($path)) return;
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $item) $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        @rmdir($path);
    }
}
