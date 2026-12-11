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

namespace App\Services;

use App\Core\Database;
use App\Models\SettingsModel;
use ZipArchive;
use Exception;
use Throwable;

/**
 * Layout-aware, non-destructive, transactional CMS updater.
 *
 * Replaces the old destructive BackupService::applyUpdate(). Key properties:
 *
 *   - Layout-aware: routes each package entry to APPROOT (core: app/, vendor/,
 *     apps/, eolo-setup/) or PUBLICROOT (docroot: css/, js/, imag/, index.php,
 *     .htaccess) so a cPanel split install (core outside public_html) updates
 *     the *real* docroot — not the core folder.
 *   - Non-destructive: user-modifiable design/view files (css/js/imag and all
 *     non-admin Twig views) are SHA-256 checked against the trusted baseline.
 *     Pristine files are overwritten; customized files are preserved and the
 *     new core version is dropped beside them as `*.new-system` for review.
 *   - Config-safe: config/config.php is never overwritten. New constants the
 *     release needs are appended (scalar-only, validated). `.htaccess` is kept
 *     when locally modified, shipping the new rules as `.htaccess.dist`.
 *   - Transactional: a lock blocks concurrent runs, the site enters
 *     maintenance mode, a snapshot (DB + core files, minus uploads) is taken,
 *     and ANY failure restores that snapshot before re-raising.
 *
 * The package routing map ({@see dirPrefixes()}, {@see fileTargets()},
 * {@see metaFiles()}) is the single source of truth shared with
 * UpdateController's pre-extraction whitelist.
 */
class UpdateService
{
    /** A lock older than this (seconds) is treated as a crashed run. */
    private const LOCK_TTL = 1800;

    /** File classification used to decide overwrite vs. protect. */
    public const CLASS_CORE     = 'core';
    public const CLASS_USER     = 'user';     // SHA-256 protected
    public const CLASS_HTACCESS = 'htaccess';

    private string $appRoot;
    private string $publicRoot;
    private ?BackupService $backup;
    private ?IntegrityService $integrity;
    private ?SettingsModel $settings;
    private string $lockFile;
    private string $configFile;
    private UpdateSignatureService $signatures;

    public function __construct(
        ?string $appRoot = null,
        ?string $publicRoot = null,
        ?BackupService $backup = null,
        ?IntegrityService $integrity = null,
        ?SettingsModel $settings = null,
        ?UpdateSignatureService $signatures = null
    ) {
        $this->appRoot    = rtrim($appRoot ?? APPROOT, '/');
        $this->publicRoot = rtrim($publicRoot ?? (\defined('PUBLICROOT') ? PUBLICROOT : $this->appRoot), '/');
        $this->backup     = $backup;
        $this->integrity  = $integrity;
        $this->settings   = $settings;
        $this->signatures = $signatures ?? new UpdateSignatureService();
        $this->lockFile   = $this->appRoot . '/storage/update.lock';
        $this->configFile = $this->appRoot . '/config/config.php';
    }

    // ── Routing map: single source of truth ──────────────────────────────────

    /**
     * Directory prefixes a package may contain → destination tree
     * ('app' = core root / APPROOT, 'public' = docroot / PUBLICROOT).
     *
     * @return array<string, string>
     */
    public static function dirPrefixes(): array
    {
        return [
            'app/'     => 'app',
            'vendor/'  => 'app',
            'apps/'    => 'app',
            'eolo-setup/' => 'app',
            'css/'     => 'public',
            'js/'      => 'public',
            'imag/'    => 'public',
        ];
    }

    /** Individual root files a package may contain → destination tree. */
    public static function fileTargets(): array
    {
        return [
            'index.php' => 'public',
            '.htaccess' => 'public',
        ];
    }

    /** Non-asset metadata files allowed at the ZIP root. */
    public static function metaFiles(): array
    {
        return ['update.sql', 'update_manifest.json', 'version.txt'];
    }

    /**
     * Whitelist gate shared with the controller. Files must match exactly
     * (so `index.php.bak` is rejected); directory entries must sit under an
     * allowed prefix. Rejects path traversal and absolute paths.
     */
    public static function isEntryAllowed(string $normalized): bool
    {
        $normalized = str_replace('\\', '/', $normalized);
        if ($normalized === ''
            || $normalized[0] === '/'
            || str_contains($normalized, '../')
            || str_contains($normalized, "\0")) {
            return false;
        }
        if (\in_array($normalized, self::metaFiles(), true)) return true;
        if (\array_key_exists($normalized, self::fileTargets())) return true;
        foreach (array_keys(self::dirPrefixes()) as $prefix) {
            if (str_starts_with($normalized, $prefix)) return true;
        }
        return false;
    }

    // ── Public orchestration ─────────────────────────────────────────────────

    /**
     * Apply an update package transactionally. Returns a structured report.
     * On any failure after the snapshot is taken, the snapshot is restored and
     * the original exception is rethrown.
     *
     * @return array<string, mixed>
     */
    public function apply(string $zipFile, string $expectedHash, string $signature): array
    {
        $sha256 = $this->signatures->assertAuthentic($zipFile, $expectedHash, $signature);

        $this->acquireLock();

        $staging         = $this->appRoot . '/storage/tmp_update_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4));
        $snapshotFile    = null;
        $prevMaintenance = null;
        $report          = $this->emptyReport();
        $report['trusted'] = true;
        $report['sha256'] = $sha256;

        try {
            // 1. Extract package into staging.
            $this->ensureDir($staging);
            $this->extractZip($zipFile, $staging);

            // 2. Read + validate manifest (version compatibility).
            $manifest = $this->readManifest($staging);
            $this->assertVersionCompatible($manifest);

            // 3. Maintenance ON (visitors see the maintenance page).
            $prevMaintenance = $this->enterMaintenance();

            // 4. Snapshot — the rollback point (DB + core files, minus uploads).
            $snapshotFile       = $this->snapshot();
            $report['snapshot'] = basename($snapshotFile);

            // 5. Merge files (layout-aware + SHA-256 protection).
            $report = array_merge($report, $this->mergeFiles($staging));

            // 6. Manifest side effects (config constants, obsolete deletions).
            //    Gated on signature trust.
            if ($manifest) {
                $this->applyManifest($manifest, $report);
            }

            // 7. Database migrations (idempotent; failure triggers rollback).
            $this->runMigrations($staging, $report);

            // 8. Version bump + integrity baseline regeneration.
            $newVersion = $this->resolveTargetVersion($manifest, $staging);
            if ($newVersion !== null) {
                $this->writeVersion($newVersion);
                $report['version'] = $newVersion;
            }
            $this->integrity->setBaseline();
            $report['rebaselined'] = true;
            $report['status']      = 'ok';
        } catch (Throwable $e) {
            $report['status'] = 'error';
            $report['error']  = $e->getMessage();

            if ($snapshotFile !== null) {
                try {
                    $this->backup->restoreBackup(basename($snapshotFile));
                    $report['rolled_back'] = true;
                } catch (Throwable $re) {
                    $report['rolled_back']    = false;
                    $report['rollback_error'] = $re->getMessage();
                    app_log('[update] ROLLBACK FAILED', ['error' => $re->getMessage()]);
                }
            }
            app_log('[update] failed: ' . $e->getMessage());
            $this->cleanup($staging, $prevMaintenance);
            throw new Exception($e->getMessage(), 0, $e);
        }

        $this->cleanup($staging, $prevMaintenance);
        return $report;
    }

    // ── File merge (pure filesystem; unit-testable, no DB/lock/maintenance) ──

    /**
     * Apply the staged package's files onto the live trees with layout routing
     * and SHA-256 protection of user-modifiable files. vendor/ and apps/<slug>
     * are swapped as units; everything else is merged file-by-file.
     *
     * @return array<string, mixed>
     */
    public function mergeFiles(string $srcDir): array
    {
        $srcDir   = rtrim($srcDir, '/');
        $this->integrity ??= new IntegrityService($this->appRoot, $this->publicRoot);
        $baseline = $this->integrity->getBaselineHashes();
        $report   = [
            'updated'       => [],
            'added'         => [],
            'conflicts'     => [],
            'removed'       => [],
            'apps'          => [],
            'htaccess_dist' => false,
            'vendor'        => false,
            'skipped'       => [],
        ];

        foreach (scandir($srcDir) ?: [] as $top) {
            if ($top === '.' || $top === '..') continue;
            $srcTop = $srcDir . '/' . $top;

            // eolo-setup/ — never (re)deploy the installer onto an already
            // configured site. Defensive: with the installer's physical
            // self-delete removed, this directory should never exist without
            // its own install.lock/install.enable gates on a live site, but a
            // manual backup restore could leave it in an inconsistent state.
            if ($top === 'eolo-setup' && is_dir($srcTop) && $this->siteIsConfigured()) {
                $report['skipped']['eolo-setup'] = 'site already configured';
                continue;
            }

            // vendor/ — replace as a unit (move-swap with rollback).
            if ($top === 'vendor' && is_dir($srcTop)) {
                $this->swapDirectory($srcTop, $this->appRoot . '/vendor');
                $report['vendor'] = true;
                continue;
            }

            // apps/ — per-plugin clean replace; never wipe sibling plugins.
            if ($top === 'apps' && is_dir($srcTop)) {
                foreach (scandir($srcTop) ?: [] as $slug) {
                    if ($slug === '.' || $slug === '..') continue;
                    if (!preg_match('/^[a-zA-Z0-9._-]+$/', $slug)) continue;
                    if (!is_dir($srcTop . '/' . $slug)) continue;
                    $this->swapDirectory($srcTop . '/' . $slug, $this->appRoot . '/apps/' . $slug);
                    $report['apps'][] = $slug;
                }
                continue;
            }

            // Routed file (index.php, .htaccess)?
            if (!is_dir($srcTop) && \array_key_exists($top, self::fileTargets())) {
                $this->applyFile($top, $srcTop, $baseline, $report);
                continue;
            }

            // Routed directory (app/, eolo-setup/, css/, js/, imag/)?
            if (is_dir($srcTop) && \array_key_exists($top . '/', self::dirPrefixes())) {
                $it = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($srcTop, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::LEAVES_ONLY
                );
                foreach ($it as $file) {
                    if ($file->isDir()) continue;
                    $rel = $top . '/' . str_replace('\\', '/', substr($file->getPathname(), strlen($srcTop) + 1));
                    $this->applyFile($rel, $file->getPathname(), $baseline, $report);
                }
                continue;
            }

            // Anything else (config/, storage/, uploads/, meta files) is left
            // to dedicated steps or deliberately ignored.
        }

        return $report;
    }

    /**
     * @param array<string, string> $baseline
     * @param array<string, mixed>  $report
     */
    private function applyFile(string $rel, string $srcAbs, array $baseline, array &$report): void
    {
        $destAbs = $this->destRootFor($rel) . '/' . $rel;
        $class   = self::classify($rel);

        $this->ensureDir(dirname($destAbs));

        if ($class === self::CLASS_CORE) {
            copy($srcAbs, $destAbs);
            $report['updated'][] = $rel;
            return;
        }

        if ($class === self::CLASS_HTACCESS) {
            if (!file_exists($destAbs) || $this->isPristine($rel, $destAbs, $baseline)) {
                copy($srcAbs, $destAbs);
                $report['updated'][] = $rel;
            } else {
                copy($srcAbs, $destAbs . '.dist');   // customized → preserve
                $report['htaccess_dist'] = true;
            }
            return;
        }

        // CLASS_USER — protect customized design/view files.
        if (!file_exists($destAbs)) {
            copy($srcAbs, $destAbs);                  // brand-new core file
            $report['added'][] = $rel;
        } elseif ($this->isPristine($rel, $destAbs, $baseline)) {
            copy($srcAbs, $destAbs);                  // untouched → safe to update
            $report['updated'][] = $rel;
        } else {
            copy($srcAbs, $destAbs . '.new-system');  // customized → keep + report
            $report['conflicts'][] = $rel;
        }
    }

    /**
     * A destination file is "pristine" only if the trusted baseline knows it
     * AND the on-disk hash still matches. With no baseline (or an unknown
     * path) we conservatively treat the file as customized so it is never
     * destroyed.
     *
     * @param array<string, string> $baseline
     */
    private function isPristine(string $rel, string $destAbs, array $baseline): bool
    {
        if (!isset($baseline[$rel])) return false;
        return hash_equals($baseline[$rel], (string) @hash_file('sha256', $destAbs));
    }

    /** Destination tree (APPROOT vs PUBLICROOT) for a relative package path. */
    private function destRootFor(string $rel): string
    {
        if (\array_key_exists($rel, self::fileTargets())) {
            return self::fileTargets()[$rel] === 'public' ? $this->publicRoot : $this->appRoot;
        }
        foreach (self::dirPrefixes() as $prefix => $tree) {
            if (str_starts_with($rel, $prefix)) {
                return $tree === 'public' ? $this->publicRoot : $this->appRoot;
            }
        }
        return $this->appRoot; // defensive default (already whitelisted)
    }

    /**
     * "Configurado" = config/config.php existe y define DB_HOST con un valor
     * no vacío. Deliberadamente estructural, no basado en strings de defaults
     * de MAMP/desarrollo (duplicado por diseño de eolo-setup/index.php — ver
     * el comentario allí para el razonamiento completo).
     */
    private function siteIsConfigured(): bool
    {
        if (!is_file($this->configFile)) {
            return false;
        }
        $cfgContent = (string) file_get_contents($this->configFile);
        return (bool) preg_match("/define\\(\\s*'DB_HOST'\\s*,\\s*'[^']+'\\s*\\)/", $cfgContent);
    }

    /** Classify a relative path: core / user-protected / htaccess. */
    private static function classify(string $rel): string
    {
        if ($rel === '.htaccess') return self::CLASS_HTACCESS;
        if (str_starts_with($rel, 'css/')
            || str_starts_with($rel, 'js/')
            || str_starts_with($rel, 'imag/')) {
            return self::CLASS_USER;
        }
        // Non-admin Twig views are user-editable design; admin views are core.
        if (str_starts_with($rel, 'app/Views/') && !str_starts_with($rel, 'app/Views/admin/')) {
            return self::CLASS_USER;
        }
        return self::CLASS_CORE;
    }

    // ── Manifest side effects ────────────────────────────────────────────────

    /**
     * @param array<string, mixed> $manifest
     * @param array<string, mixed> $report
     * @param bool $trusted When false (unsigned package), the powerful
     *                      side-effects are skipped and reported instead of
     *                      applied.
     */
    public function applyManifest(array $manifest, array &$report, bool $trusted = true): void
    {
        if (!$trusted) {
            $skipped = [];
            if (!empty($manifest['config_constants'])) $skipped[] = 'config_constants';
            if (!empty($manifest['obsolete']))         $skipped[] = 'obsolete';
            if ($skipped) {
                $report['skipped_untrusted'] = $skipped;
                app_log('[update] manifest side-effects skipped (paquete sin firmar)', ['skipped' => $skipped]);
            }
            return;
        }

        $constants = $manifest['config_constants'] ?? [];
        if (\is_array($constants) && $constants) {
            $this->injectConfigConstants($constants, $report);
        }

        $obsolete = $manifest['obsolete'] ?? [];
        if (\is_array($obsolete)) {
            foreach ($obsolete as $relRaw) {
                $rel = str_replace('\\', '/', (string) $relRaw);
                if (!$this->isDeletableCorePath($rel)) {
                    app_log('[update] obsolete entry rejected', ['path' => $rel]);
                    continue;
                }
                $abs = $this->destRootFor($rel) . '/' . $rel;
                if (is_file($abs) && @unlink($abs)) {
                    $report['removed'][] = $rel;
                }
            }
        }
    }

    /**
     * Append config constants the release needs, scalar-only and validated,
     * never overwriting an existing definition (so DB credentials/URLs are
     * untouched). var_export keeps the written value a safe PHP literal.
     *
     * @param array<string, mixed> $constants
     * @param array<string, mixed> $report
     */
    private function injectConfigConstants(array $constants, array &$report): void
    {
        if (!is_file($this->configFile)) return;
        $content = (string) file_get_contents($this->configFile);
        $append  = '';

        foreach ($constants as $name => $value) {
            $name = (string) $name;
            if (!preg_match('/^[A-Z][A-Z0-9_]*$/', $name)) {
                app_log('[update] config constant name rejected', ['name' => $name]);
                continue;
            }
            if ($value !== null && !is_scalar($value)) {
                app_log('[update] config constant value rejected (non-scalar)', ['name' => $name]);
                continue;
            }
            if (\defined($name)
                || strpos($content, "define('" . $name . "'") !== false
                || strpos($content, 'define("' . $name . '"') !== false) {
                continue; // already present — do not touch
            }
            $append .= "define('" . $name . "', " . var_export($value, true) . ");\n";
            $report['config_constants'][] = $name;
        }

        if ($append !== '') {
            $trimmed = rtrim($content);
            if (str_ends_with($trimmed, '?>')) {
                $trimmed = rtrim(substr($trimmed, 0, -2));
            }
            file_put_contents($this->configFile, $trimmed . "\n\n// Added by updater\n" . $append, LOCK_EX);
        }
    }

    /** Only core/app/public paths may be deleted — never config/uploads/storage/whole plugins. */
    private function isDeletableCorePath(string $rel): bool
    {
        if ($rel === '' || $rel[0] === '/' || str_contains($rel, '../') || str_contains($rel, "\0")) {
            return false;
        }
        foreach (['config/', 'uploads/', 'storage/', 'vendor/', 'apps/'] as $protected) {
            if (str_starts_with($rel, $protected)) return false;
        }
        foreach (array_keys(self::dirPrefixes()) as $prefix) {
            if (str_starts_with($rel, $prefix)) return true;
        }
        return \array_key_exists($rel, self::fileTargets());
    }

    // ── Migrations ───────────────────────────────────────────────────────────

    /** @param array<string, mixed> $report */
    private function runMigrations(string $srcDir, array &$report): void
    {
        $sqlFile = $srcDir . '/update.sql';
        if (!is_file($sqlFile)) return;
        $sql = (string) file_get_contents($sqlFile);
        if (trim($sql) === '') return;

        $db = Database::getInstance();
        $this->ensureMigrationsTable($db);

        $migrationId = hash('sha256', $sql);
        if ($this->migrationApplied($db, $migrationId)) {
            $report['migration_skipped'] = true;
            return;
        }

        foreach ($this->splitSql($sql) as $stmt) {
            $db->query($stmt);
            if ($db->execute() === false) {
                throw new Exception('Falló una sentencia de migración SQL.');
            }
        }
        $this->recordMigration($db, $migrationId);
        $report['migrated'] = true;
    }

    /**
     * Split a SQL script into statements. Strips full-line `--` / `#` comments
     * and splits on a semicolon that ends a line. Pragmatic (not a full SQL
     * parser) but far safer than the old explode(";\n") — migrations are
     * authored to be one-statement-per-line-terminated.
     *
     * @return string[]
     */
    private function splitSql(string $sql): array
    {
        $clean = [];
        foreach (preg_split('/\R/', $sql) ?: [] as $line) {
            $t = ltrim($line);
            if ($t === '' || str_starts_with($t, '--') || str_starts_with($t, '#')) continue;
            $clean[] = $line;
        }
        $parts = preg_split('/;\s*(?:\n|$)/', implode("\n", $clean)) ?: [];
        return array_values(array_filter(array_map('trim', $parts), static fn($s) => $s !== ''));
    }

    private function ensureMigrationsTable(Database $db): void
    {
        $db->query(
            'CREATE TABLE IF NOT EXISTS schema_migrations (' .
            'id VARCHAR(64) NOT NULL PRIMARY KEY, ' .
            'applied_at DATETIME NOT NULL' .
            ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $db->execute();
    }

    private function migrationApplied(Database $db, string $id): bool
    {
        $db->query('SELECT 1 FROM schema_migrations WHERE id = :id');
        $db->bind(':id', $id);
        return $db->single() !== false;
    }

    private function recordMigration(Database $db, string $id): void
    {
        $db->query('INSERT INTO schema_migrations (id, applied_at) VALUES (:id, NOW())');
        $db->bind(':id', $id);
        $db->execute();
    }

    // ── Version + manifest helpers ───────────────────────────────────────────

    /** @return array<string, mixed>|null */
    private function readManifest(string $srcDir): ?array
    {
        $f = $srcDir . '/update_manifest.json';
        if (!is_file($f)) return null;
        $data = json_decode((string) file_get_contents($f), true);
        if (!\is_array($data)) {
            throw new Exception('update_manifest.json no es JSON válido.');
        }
        return $data;
    }

    /** @param array<string, mixed>|null $manifest */
    private function assertVersionCompatible(?array $manifest): void
    {
        if (!$manifest) return;
        $min = $manifest['min_version'] ?? null;
        if ($min && \defined('CMS_VERSION') && version_compare(CMS_VERSION, (string) $min, '<')) {
            throw new Exception(sprintf(
                'Este paquete requiere la versión %s o superior (actual: %s).',
                (string) $min,
                CMS_VERSION
            ));
        }
    }

    /** @param array<string, mixed>|null $manifest */
    private function resolveTargetVersion(?array $manifest, string $srcDir): ?string
    {
        if ($manifest && !empty($manifest['target_version'])) {
            return (string) $manifest['target_version'];
        }
        $vf = $srcDir . '/version.txt';
        if (is_file($vf)) {
            $v = trim((string) file_get_contents($vf));
            if ($v !== '') return $v;
        }
        return null;
    }

    /** Update CMS_VERSION in config.php — the single source of truth for the version. */
    private function writeVersion(string $version): void
    {
        if (!is_file($this->configFile)) return;
        $safe    = preg_replace('/[^0-9A-Za-z._-]/', '', $version) ?? '';
        if ($safe === '') return;
        $content = (string) file_get_contents($this->configFile);
        $pattern = "/define\\(\\s*'CMS_VERSION'\\s*,\\s*'[^']*'\\s*\\);/";
        if (preg_match($pattern, $content)) {
            $content = preg_replace($pattern, "define('CMS_VERSION', '" . $safe . "');", $content);
        } else {
            $content = rtrim($content) . "\ndefine('CMS_VERSION', '" . $safe . "');\n";
        }
        file_put_contents($this->configFile, (string) $content, LOCK_EX);
    }

    // ── Concurrency lock ─────────────────────────────────────────────────────

    private function acquireLock(): void
    {
        $this->ensureDir(dirname($this->lockFile));
        if (is_file($this->lockFile)) {
            $age = time() - (int) @filemtime($this->lockFile);
            if ($age < self::LOCK_TTL) {
                throw new Exception('Ya hay una actualización en curso. Inténtalo de nuevo en unos minutos.');
            }
            app_log('[update] stale lock reclaimed', ['age_s' => $age]);
        }
        @file_put_contents(
            $this->lockFile,
            (string) json_encode(['pid' => getmypid(), 'started_at' => date('c')]),
            LOCK_EX
        );
    }

    private function releaseLock(): void
    {
        if (is_file($this->lockFile)) @unlink($this->lockFile);
    }

    // ── Maintenance mode ─────────────────────────────────────────────────────

    private function settings(): SettingsModel
    {
        return $this->settings ??= new SettingsModel();
    }

    /** @return bool the previous "enabled" state, to restore on the way out */
    private function enterMaintenance(): bool
    {
        $cur  = $this->settings()->get('maintenance');
        $prev = \is_object($cur) && !empty($cur->enabled);
        $data = \is_object($cur) ? (array) $cur : ['message' => 'Sitio en mantenimiento por actualización.'];
        $data['enabled'] = true;
        $this->settings()->set('maintenance', $data);
        return $prev;
    }

    private function exitMaintenance(bool $prevEnabled): void
    {
        $cur  = $this->settings()->get('maintenance');
        $data = \is_object($cur) ? (array) $cur : [];
        $data['enabled'] = $prevEnabled;
        $this->settings()->set('maintenance', $data);
    }

    // ── Snapshot ─────────────────────────────────────────────────────────────

    private function snapshot(): string
    {
        $this->backup ??= new BackupService($this->appRoot);
        $res = $this->backup->createBackup($this->snapshotOptions());
        return $res['path'];
    }

    /**
     * Options for the pre-update rollback snapshot. Protected so tests can
     * narrow it (e.g. file-only) without the destructive full-DB dump/restore.
     *
     * @return array<string, mixed>
     */
    protected function snapshotOptions(): array
    {
        return [
            'include_db'    => true,
            'include_files' => true,
            'is_rollback'   => true,
            'exclude'       => ['uploads'], // never zip the media library
        ];
    }

    // ── ZIP extraction ───────────────────────────────────────────────────────

    private function extractZip(string $zipFile, string $dest): void
    {
        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== true) {
            throw new Exception('No se pudo abrir el ZIP de actualización.');
        }
        if (TemplateValidator::auditZipEntries($zip, $dest)) {
            $zip->close();
            throw new Exception('El ZIP contiene rutas o metadatos no permitidos.');
        }
        // Apply the update-specific path allowlist before extracting.
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name === false) continue;
            $norm = str_replace('\\', '/', $name);
            if (substr($norm, -1) === '/') continue; // directory entry
            if (!self::isEntryAllowed($norm)) {
                $zip->close();
                throw new Exception('Entrada no permitida en el paquete: ' . $name);
            }
        }
        if (!$zip->extractTo($dest)) {
            $zip->close();
            throw new Exception('No se pudo extraer el ZIP.');
        }
        $zip->close();
    }

    // ── Filesystem utilities ─────────────────────────────────────────────────

    /**
     * Replace $dest with $src as a unit. Prefers an atomic rename (same
     * filesystem — the package extracts under APPROOT/storage), falling back
     * to a deep copy. Restores the previous version if replacement fails.
     */
    private function swapDirectory(string $src, string $dest): void
    {
        if (!is_dir($src)) return;
        $this->ensureDir(dirname($dest));
        $old      = $dest . '_old_' . bin2hex(random_bytes(4));
        $movedOld = false;

        if (is_dir($dest)) {
            if (!@rename($dest, $old)) {
                throw new Exception('No se pudo apartar el directorio: ' . $dest);
            }
            $movedOld = true;
        }

        $ok = @rename($src, $dest);
        if (!$ok) {
            $ok = $this->copyTree($src, $dest);
        }

        if (!$ok) {
            if (is_dir($dest)) $this->rrmdir($dest);
            if ($movedOld) @rename($old, $dest);
            throw new Exception('No se pudo reemplazar el directorio: ' . $dest);
        }

        if ($movedOld && is_dir($old)) $this->rrmdir($old);
    }

    private function ensureDir(string $dir): void
    {
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
    }

    private function copyTree(string $src, string $dest): bool
    {
        $this->ensureDir($dest);
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $item) {
            $target = $dest . '/' . $it->getSubPathName();
            if ($item->isDir()) {
                $this->ensureDir($target);
            } else {
                $this->ensureDir(dirname($target));
                if (!@copy($item->getPathname(), $target)) return false;
            }
        }
        return true;
    }

    private function rrmdir(string $dir): void
    {
        if (!is_dir($dir)) {
            if (is_file($dir)) @unlink($dir);
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }

    private function cleanup(string $staging, ?bool $prevMaintenance): void
    {
        if (is_dir($staging)) $this->rrmdir($staging);
        if ($prevMaintenance !== null) {
            try {
                $this->exitMaintenance($prevMaintenance);
            } catch (Throwable $e) {
                app_log('[update] could not restore maintenance flag: ' . $e->getMessage());
            }
        }
        $this->releaseLock();
    }

    /** @return array<string, mixed> */
    private function emptyReport(): array
    {
        return [
            'status'           => 'pending',
            'updated'          => [],
            'added'            => [],
            'conflicts'        => [],
            'removed'          => [],
            'apps'             => [],
            'config_constants' => [],
            'htaccess_dist'    => false,
            'vendor'           => false,
        ];
    }
}
