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
namespace App\Services;

use App\Core\Database;
use App\Core\CmsVersion;
use ZipArchive;
use Exception;

class BackupService
{
    private $db;
    private $root;
    private $backupPath;
    private $excludePaths = [
        'storage/backups',
        'storage/logs',
        'storage/cache',
        'storage/keys',
        'storage/tmp_restore',
        'storage/update.lock', // transient updater marker and stable lock guard
        'storage/tmp_update', // updater staging (timestamped) — never snapshot it
        'node_modules',
        '.git',
        '.codegraph',
        'dist',
    ];

    /**
     * @param string|null $root Project root override. Production passes nothing
     *                          and we fall back to APPROOT; tests (and the
     *                          updater's rollback flow) pass a temp dir so
     *                          snapshot/restore operate on an isolated tree.
     */
    public function __construct(?string $root = null)
    {
        $this->db = Database::getInstance();
        $real = realpath($root ?? APPROOT);
        $this->root = $real !== false ? $real : ($root ?? APPROOT);
        $this->backupPath = $this->root . '/storage/backups';
        if (!is_dir($this->backupPath)) {
            mkdir($this->backupPath, 0755, true);
        }
    }

    public function createBackup($options = [])
    {
        $includeDb = $options['include_db'] ?? true;
        $includeFiles = $options['include_files'] ?? true;
        $isRollback = $options['is_rollback'] ?? false;
        if (!$includeDb && !$includeFiles) {
            throw new Exception('Elige base de datos, archivos o ambos.');
        }
        // Extra paths (relative to APPROOT) to exclude from the file archive on
        // top of the always-excluded runtime dirs. The updater passes
        // ['uploads'] so a pre-update snapshot does not zip the (potentially
        // multi-GB) media library — the updater never touches uploads anyway,
        // so excluding it keeps the safety snapshot fast and disk-cheap.
        $extraExcludes = $options['exclude'] ?? [];

        $prefix = $isRollback ? 'rollback_AUTO_' : 'backup_';
        $backupName = $prefix . date('Ymd_His') . '_' . bin2hex(random_bytes(4));
        $zipFile = $this->backupPath . '/' . $backupName . '.zip';

        $zip = new ZipArchive();
        if ($zip->open($zipFile, ZipArchive::CREATE) !== TRUE) {
            throw new Exception("No se pudo crear el archivo ZIP.");
        }

        $manifest = [
            'timestamp' => time(),
            'date' => date('Y-m-d H:i:s'),
            'cms_version' => CmsVersion::installed(),
            'includes' => [],
            'php_version' => PHP_VERSION,
            'files' => []
        ];

        // 1. Database Backup
        if ($includeDb) {
            $sqlContent = $this->exportDatabase();
            $zip->addFromString('db.sql', $sqlContent);
            $manifest['includes'][] = 'database';
        }

        // 2. Files Backup
        if ($includeFiles) {
            $zip->addEmptyDir('files');
            $this->addFilesToZip($zip, $extraExcludes);
            $manifest['includes'][] = 'files';
        }

        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT));
        if (!$zip->close()) throw new Exception('No se pudo guardar la copia.');

        return [
            'filename' => $backupName . '.zip',
            'path' => $zipFile,
            'hash' => hash_file('sha256', $zipFile)
        ];
    }

    private function exportDatabase()
    {
        // Direct PDO handle so we can quote identifiers/values correctly.
        // The previous version used addslashes() + unquoted identifiers, which
        // corrupted binary/BLOB columns and produced a syntax error for any
        // reserved-word column name (e.g. `settings`.`key`) — silently breaking
        // every restore of that table.
        $pdo = $this->db->getPdo();

        $tables = $pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);

        $sql  = "-- Eolo Web database backup\n";
        $sql .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

        foreach ($tables as $table) {
            $ident = $this->quoteIdent($table);

            // Structure — DROP first so a restore is a clean replace.
            $create = $pdo->query('SHOW CREATE TABLE ' . $ident)->fetch(\PDO::FETCH_ASSOC);
            $createSql = $create['Create Table'] ?? ($create['Create View'] ?? null);
            if ($createSql === null) continue; // skip anything without a CREATE

            $sql .= 'DROP TABLE IF EXISTS ' . $ident . ";\n";
            $sql .= $createSql . ";\n\n";

            // Data — every value is either NULL, a hex literal (binary) or a
            // fully-escaped single-line string literal, so the only ";\n" in
            // the output is a real statement terminator.
            $stmt = $pdo->query('SELECT * FROM ' . $ident);
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $dataRow) {
                $cols = array_map([$this, 'quoteIdent'], array_keys($dataRow));
                $vals = array_map([$this, 'sqlValue'], array_values($dataRow));
                $sql .= 'INSERT INTO ' . $ident
                     . ' (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ");\n";
            }
            $sql .= "\n";
        }
        $sql .= "SET FOREIGN_KEY_CHECKS=1;";
        return $sql;
    }

    private function addFilesToZip($zip, array $extraExcludes = [])
    {
        $rootPath = $this->root;
        $excludes = array_merge($this->excludePaths, $extraExcludes);
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($rootPath),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($files as $name => $file) {
            if ($file->isFile() && !$file->isLink()) {
                $filePath = $file->getRealPath();
                $relativePath = substr($filePath, strlen($rootPath) + 1);

                // Check exclusions
                foreach ($excludes as $exclude) {
                    if ($relativePath === $exclude || str_starts_with($relativePath, $exclude . '/')) {
                        continue 2;
                    }
                }

                $zip->addFile($filePath, 'files/' . $relativePath);
            }
        }
    }

    public function listBackups()
    {
        $backups = [];
        foreach (glob($this->backupPath . '/*.zip') ?: [] as $file) {
            if (is_link($file)) continue;
            $size = filesize($file);
            $mtime = filemtime($file);
            $zip = new ZipArchive();
            $includes = [];
            if ($zip->open($file, ZipArchive::RDONLY) === true) {
                try {
                    $includes = $this->backupContents($zip);
                } catch (Exception) {
                    // The row stays visible so the operator can remove or inspect it.
                } finally {
                    $zip->close();
                }
            }
            $status = $this->readBackupResult($file, 'verify', $mtime, $size);
            $restore = $this->readBackupResult($file, 'restore', $mtime, $size);
            $backups[] = [
                'filename' => basename($file),
                'size' => $size,
                'date' => date('Y-m-d H:i:s', $mtime),
                'is_rollback' => str_starts_with(basename($file), 'rollback_'),
                'includes' => $includes,
                'verification_status' => $status['status'] ?? ($includes ? 'unchecked' : 'failed'),
                'verified_at' => $status['verified_at'] ?? null,
                'restored_at' => $restore['restored_at'] ?? null,
                'restore_status' => $restore['status'] ?? null,
            ];
        }
        usort($backups, static fn ($a, $b) => strcmp($b['date'], $a['date']));
        return $backups;
    }

    private function readBackupResult(string $file, string $type, int $mtime, int $size): array
    {
        $sidecar = $file . '.' . $type . '.json';
        if (!is_file($sidecar)) return [];
        $data = json_decode((string) file_get_contents($sidecar), true) ?: [];
        if (isset($data['mtime'], $data['size'])) {
            return $data['mtime'] === $mtime && $data['size'] === $size ? $data : [];
        }
        // Compatibility with verification files written before stat metadata.
        return isset($data['sha256']) && hash_file('sha256', $file) === $data['sha256'] ? $data : [];
    }

    private function writeBackupResult(string $file, string $type, array $data): void
    {
        $payload = json_encode($data + ['mtime' => filemtime($file), 'size' => filesize($file)], JSON_THROW_ON_ERROR);
        if (file_put_contents($file . '.' . $type . '.json', $payload, LOCK_EX) !== strlen($payload)) {
            app_log('[backup] could not store ' . $type . ' result', ['filename' => basename($file)]);
        }
    }

    private function backupContents(ZipArchive $zip): array
    {
        $manifest = json_decode((string) $zip->getFromName('manifest.json', 65536), true);
        $includes = $manifest['includes'] ?? [];
        if (!is_array($includes) || !$includes || !array_is_list($includes) ||
            array_filter($includes, static fn ($entry) => !in_array($entry, ['database', 'files'], true))) {
            throw new Exception('El manifiesto de la copia es inválido.');
        }
        if (in_array('database', $includes, true) && empty($zip->statName('db.sql')['size'])) {
            throw new Exception('La copia declara una base de datos, pero falta el volcado SQL.');
        }
        if (in_array('files', $includes, true) && $zip->locateName('files/') === false) {
            $hasFiles = false;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                if (str_starts_with((string) $zip->getNameIndex($i), 'files/')) {
                    $hasFiles = true;
                    break;
                }
            }
            if (!$hasFiles) throw new Exception('La copia declara archivos, pero no contiene su carpeta.');
        }
        return array_values(array_unique($includes));
    }

    private function backupFile(string $filename): string
    {
        if (!preg_match('/^[A-Za-z0-9._-]+\.zip$/', $filename)) throw new Exception('Nombre de backup inválido.');
        $file = $this->backupPath . '/' . $filename;
        if (!is_file($file) || is_link($file)) throw new Exception('Backup no encontrado.');
        return $file;
    }

    private function extractBackup(string $file, string $destination): array
    {
        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::CHECKCONS | ZipArchive::RDONLY) !== true) {
            throw new Exception('No se pudo abrir la copia ZIP.');
        }
        try {
            $includes = $this->backupContents($zip);
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = (string) $zip->getNameIndex($i);
                $unsafeAttributes = TemplateValidator::hasUnsafeZipAttributes($zip, $i);
                if ($entry === '' || str_starts_with($entry, '/') || str_contains($entry, "\\")
                    || str_contains($entry, "\0") || in_array('..', explode('/', $entry), true)
                    || preg_match('/^[a-z]:/i', $entry) || $unsafeAttributes) {
                    throw new Exception('La copia contiene una ruta o enlace no permitido.');
                }
            }
            if (!$zip->extractTo($destination)) throw new Exception('No se pudo extraer la copia.');
            return $includes;
        } finally {
            $zip->close();
        }
    }

    private function backupTempDir(): string
    {
        $path = sys_get_temp_dir() . '/eolo-restore-' . bin2hex(random_bytes(8));
        if (!mkdir($path, 0700)) throw new Exception('No se pudo crear el directorio temporal.');
        return $path;
    }

    /** Check archive integrity independently of a full restore. */
    public function verifyBackup(string $filename): array
    {
        $file = $this->backupFile($filename);
        $temp = $this->backupTempDir();
        try {
            $includes = $this->extractBackup($file, $temp);
            $result = ['status' => 'verified', 'verified_at' => date('Y-m-d H:i:s'), 'sha256' => hash_file('sha256', $file), 'includes' => $includes];
            $this->writeBackupResult($file, 'verify', $result);
            return $result;
        } catch (Exception $e) {
            $this->writeBackupResult($file, 'verify', ['status' => 'failed', 'verified_at' => date('Y-m-d H:i:s')]);
            throw $e;
        } finally {
            $this->deleteDirectory($temp);
        }
    }

    public function restoreBackup($filename)
    {
        $file = $this->backupFile($filename);
        $temp = $this->backupTempDir();
        try {
            $includes = $this->extractBackup($file, $temp);
            if (!str_starts_with($filename, 'rollback_')) {
                $this->createBackup(['include_db' => true, 'include_files' => true, 'is_rollback' => true]);
            }
            if (in_array('database', $includes, true)) $this->importDatabase($temp . '/db.sql');
            if (in_array('files', $includes, true)) $this->copyDirectory($temp . '/files', $this->root);
            (new \App\Core\CacheService())->clearAll();
            $this->writeBackupResult($file, 'restore', ['status' => 'restored', 'restored_at' => date('Y-m-d H:i:s')]);
            return true;
        } catch (Exception $e) {
            $previous = $this->readBackupResult($file, 'restore', filemtime($file), filesize($file));
            $this->writeBackupResult($file, 'restore', ['status' => 'failed', 'restored_at' => $previous['restored_at'] ?? null]);
            throw $e;
        } finally {
            $this->deleteDirectory($temp);
        }
    }

    private function importDatabase($sqlFile)
    {
        if (!file_exists($sqlFile)) return;

        $sql = (string) file_get_contents($sqlFile);
        $pdo = $this->db->getPdo();

        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');

        // Drop every existing table so the restore is a true replace — this
        // removes tables that no longer exist in the backup.
        foreach ($pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN) as $table) {
            $pdo->exec('DROP TABLE IF EXISTS ' . $this->quoteIdent($table));
        }

        // Split into statements. exportDatabase() escapes every control
        // character inside string literals and hex-encodes binary, so the only
        // ";\n" left in the file are genuine statement terminators — making
        // this split reliable for our own dumps (unlike the old explode()).
        $statements = preg_split('/;\s*\n/', $sql) ?: [];

        $errors = 0;
        $firstError = '';
        foreach ($statements as $stmt) {
            $stmt = trim($stmt);
            if ($stmt === '' || str_starts_with($stmt, '--')) continue;
            try {
                $pdo->exec($stmt);
            } catch (\PDOException $e) {
                $errors++;
                if ($firstError === '') $firstError = $e->getMessage();
                app_log('[restore] statement failed', ['error' => $e->getMessage()]);
            }
        }

        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');

        // A partial restore is the worst possible outcome for a safety net —
        // it must be loud. Both callers (BackupController::restore and
        // UpdateService's rollback) catch this and surface it to the operator.
        if ($errors > 0) {
            throw new Exception(
                "Restauración de BD incompleta: {$errors} sentencia(s) fallaron. Primer error: {$firstError}"
            );
        }
    }

    /** Backtick-quote a table/column identifier, escaping embedded backticks. */
    private function quoteIdent(string $name): string
    {
        return '`' . str_replace('`', '``', $name) . '`';
    }

    /**
     * Render a scalar column value as a safe SQL literal:
     *   - NULL            → NULL
     *   - binary / non-UTF-8 → 0x… hex literal (lossless, avoids charset issues)
     *   - everything else → single-quoted, single-line, fully-escaped string
     */
    private function sqlValue($v): string
    {
        if ($v === null) return 'NULL';
        $s = (string) $v;
        if ($this->looksBinary($s)) {
            return '0x' . bin2hex($s);
        }
        return $this->escapeString($s);
    }

    /**
     * Escape a UTF-8 string into a single-line MySQL string literal. Control
     * characters (newline, CR, NUL, Ctrl-Z) are turned into escape sequences
     * so no emitted INSERT ever spans multiple lines — which is what keeps the
     * statement splitter in importDatabase() correct. Assumes the default
     * sql_mode (NO_BACKSLASH_ESCAPES off), as MySQL/MariaDB ship by default.
     */
    private function escapeString(string $s): string
    {
        $s = str_replace(
            ['\\',   "\0",  "\n",  "\r",  "'",   "\x1a"],
            ['\\\\', '\\0', '\\n', '\\r', "\\'", '\\Z'],
            $s
        );
        return "'" . $s . "'";
    }

    /** Binary if it holds a NUL byte or is not valid UTF-8. */
    private function looksBinary(string $s): bool
    {
        if ($s === '') return false;
        if (strpos($s, "\0") !== false) return true;
        if (function_exists('mb_check_encoding')) {
            return !mb_check_encoding($s, 'UTF-8');
        }
        // Fallback: preg with /u fails to match on invalid UTF-8.
        return preg_match('//u', $s) !== 1;
    }

    private function copyDirectory(string $source, string $destination): void
    {
        if (is_link($destination) || (!is_dir($destination) && !mkdir($destination, 0755))) {
            throw new Exception('No se pudo crear la carpeta de destino de la restauración.');
        }
        foreach (new \FilesystemIterator($source, \FilesystemIterator::SKIP_DOTS) as $file) {
            $path = $destination . '/' . $file->getFilename();
            if ($file->isDir()) {
                $this->copyDirectory($file->getPathname(), $path);
            } elseif (is_link($path) || !copy($file->getPathname(), $path)) {
                throw new Exception('No se pudo restaurar uno de los archivos.');
            }
        }
    }

    private function deleteDirectory($dir)
    {
        if (!file_exists($dir)) return true;
        if (!is_dir($dir)) return unlink($dir);
        foreach (scandir($dir) as $item) {
            if ($item == '.' || $item == '..') continue;
            if (!$this->deleteDirectory($dir . DIRECTORY_SEPARATOR . $item)) return false;
        }
        return rmdir($dir);
    }
}
