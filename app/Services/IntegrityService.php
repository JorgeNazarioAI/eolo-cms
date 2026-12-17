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

use App\Core\CmsVersion;

/**
 * File-integrity scanner with environment-aware path detection.
 *
 *   - Auto-detects the project layout at runtime: standard cPanel (with a
 *     dedicated `public/` directory) or "all-in-one" (assets live next to
 *     `index.php` in the project root, used by this MAMP/local install).
 *   - Stores baseline metadata (mode + path lists + generation time) so a
 *     scan can flag "baseline was taken in mode X, you're now in mode Y —
 *     regenerate" instead of silently reporting every file as missing.
 *   - Walks both directories and individual root-level files (index.php,
 *     .htaccess) so the entry point is actually covered.
 *   - Detects rogue scripts in the project root — any *.php / *.phtml /
 *     *.phar / *.html-with-<?php that isn't in the baseline is flagged.
 *   - Paths are stored with forward slashes regardless of host OS so a
 *     baseline created on Windows/macOS still matches a Linux deploy.
 *
 * Deployment note: after a deploy that changes the layout (e.g. all-in-one
 * locally → cPanel in production), the admin MUST regenerate the baseline.
 * `runScan()` warns about mode drift but does not auto-migrate.
 */
class IntegrityService
{
    public const MODE_CPANEL     = 'cpanel';
    public const MODE_ALL_IN_ONE = 'all-in-one';

    /** Baseline schema version. Bump on incompatible format changes. */
    public const BASELINE_FORMAT = 2;

    /** Extensions inspected by the rogue-script detector in project root. */
    private const ROGUE_EXT = ['php', 'phtml', 'phar'];

    private string $root;
    private string $publicRoot;
    private string $baselineFile;
    private string $mode;
    /** @var string[] */
    private array $scanPaths;
    /** @var string[] */
    private array $excludePaths;
    /**
     * Per-entry base-directory override. Maps a top-level scan entry (e.g.
     * "css", "index.php") to the absolute tree it is hashed from. Entries not
     * listed default to $this->root. Used by the cPanel split layout where
     * public assets physically live in PUBLICROOT but are keyed logically.
     * @var array<string, string>
     */
    private array $scanRoots = [];

    /**
     * @param string|null $root        Project/core root override. Production
     *                                  code passes nothing and we fall back to
     *                                  APPROOT. Tests pass a temp dir so the
     *                                  scan is hermetic.
     * @param string|null $publicRoot  Public docroot override. Defaults to the
     *                                  PUBLICROOT constant (or $root when it is
     *                                  not defined / equals the core root).
     */
    public function __construct(?string $root = null, ?string $publicRoot = null)
    {
        // realpath canonicalizes symlinks (e.g. macOS resolves /var/folders/…
        // to /private/var/folders/…). Without this, the relative-path strip
        // below would fail to match for files reached via getRealPath().
        $declared           = $root ?? APPROOT;
        $real               = realpath($declared);
        $this->root         = $real !== false ? $real : $declared;

        // Public docroot. All-in-one ⇒ equals the core root; cPanel split ⇒
        // public_html. Tests pass it explicitly; production reads PUBLICROOT.
        $declaredPublic     = $publicRoot ?? (defined('PUBLICROOT') ? PUBLICROOT : $this->root);
        $realPublic         = realpath($declaredPublic);
        $this->publicRoot   = $realPublic !== false ? $realPublic : $declaredPublic;

        $this->baselineFile = $this->root . '/storage/security/baseline.json';
        if (!is_dir(dirname($this->baselineFile))) {
            mkdir(dirname($this->baselineFile), 0755, true);
        }

        // ── Mode detection ─────────────────────────────────────────────────
        // Three layouts, in priority order:
        //   1. public/ subdirectory exists      → legacy cPanel (dir-only scan)
        //   2. PUBLICROOT differs from the core → cPanel split (assets in the
        //      docroot, core outside it) — the layout index.php actually ships
        //   3. otherwise                         → all-in-one (assets at root)
        if (is_dir($this->root . '/public')) {
            $this->mode         = self::MODE_CPANEL;
            $this->scanPaths    = ['app', 'public', 'config'];
            $this->excludePaths = ['public/uploads', 'storage'];
        } elseif ($this->publicRoot !== $this->root) {
            // cPanel split. Core (app/config/composer) is hashed from $root;
            // public assets + entry point are hashed from $publicRoot but kept
            // under their logical key (css/…, index.php) so the baseline still
            // matches an update package's ZIP entries.
            $this->mode         = self::MODE_CPANEL;
            $this->scanPaths    = ['app', 'config', 'composer.json', 'composer.lock', 'css', 'imag', 'js', 'index.php', '.htaccess'];
            $this->excludePaths = ['uploads', 'storage', 'vendor', 'database', 'tests', 'scratch'];
            $this->scanRoots    = [
                'css'       => $this->publicRoot,
                'imag'      => $this->publicRoot,
                'js'        => $this->publicRoot,
                'index.php' => $this->publicRoot,
                '.htaccess' => $this->publicRoot,
            ];
        } else {
            $this->mode         = self::MODE_ALL_IN_ONE;
            // Project-root assets + entry point + apache config get scanned.
            // composer.phar lives at root in this layout — including it in
            // the baseline turns "rogue script" alerts into proper integrity
            // tracking (any tampering with the binary is caught on the next
            // scan).
            // Order does not matter — the iterator handles dedup.
            $this->scanPaths    = ['app', 'config', 'css', 'imag', 'js', 'index.php', '.htaccess', 'composer.phar', 'composer.json', 'composer.lock'];
            // Excluded: runtime/mutable + external + non-shipped.
            //   storage  — backups, baselines, cache, template-staging.
            //   uploads  — user-uploaded media.
            //   vendor   — composer deps (audit separately).
            //   database — migration scripts run manually.
            //   tests    — not shipped to production.
            //   scratch  — local-only work area.
            $this->excludePaths = ['uploads', 'storage', 'vendor', 'database', 'tests', 'scratch'];
        }
    }

    // ── Signed manifest (Fase D) ─────────────────────────────────────────

    /**
     * Verifica el core protegido contra un manifest FIRMADO por Eolo Hosting
     * (storage/security/release-manifest.json), en vez de contra el baseline
     * local. Complementa a runScan(), no lo sustituye: el baseline local lo
     * genera y confía el propio servidor del cliente, así que un atacante
     * con acceso de escritura podría modificar un archivo y simplemente
     * volver a pulsar "Set Baseline" para blanquearlo. El manifest firmado
     * no puede regenerarse desde el panel — solo Eolo Hosting posee la
     * clave privada — así que una discrepancia aquí es una señal mucho más
     * fuerte de compromiso real.
     *
     * Nunca lanza. Degrada con gracia cuando no hay clave pública
     * configurada o no hay manifest — es una función opt-in, igual que
     * LicenseService (no hay manifest firmado real hasta la Fase E).
     *
     * @return array{status:string, modified?:string[], missing?:string[], unexpected?:string[], version?:string}
     */
    public function verifySignedManifest(): array
    {
        $publicKey = self::decodePublicKey(
            \defined('CMS_INTEGRITY_PUBLIC_KEY') ? (string) CMS_INTEGRITY_PUBLIC_KEY : null
        );
        if ($publicKey === null) {
            return ['status' => 'not_configured'];
        }

        $manifestFile = $this->root . '/storage/security/release-manifest.json';
        $updateManifest = $this->root . '/app/Release/release-manifest.json';
        if (is_file($updateManifest)) {
            $manifestFile = $updateManifest;
        }
        if (!is_file($manifestFile)) {
            return ['status' => 'no_manifest'];
        }

        $data = json_decode((string) file_get_contents($manifestFile), true);
        if (!is_array($data) || !isset($data['version'], $data['files'], $data['signature']) || !is_array($data['files'])) {
            return ['status' => 'malformed_manifest'];
        }

        $sig = base64_decode((string) $data['signature'], true);
        if ($sig === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return ['status' => 'invalid_signature'];
        }
        $canon = self::canonicalize(['version' => $data['version'], 'files' => $data['files']]);
        try {
            $valid = sodium_crypto_sign_verify_detached($sig, $canon, $publicKey);
        } catch (\SodiumException $e) {
            $valid = false;
        }
        if (!$valid) {
            // The manifest file itself was tampered with (or corrupted) —
            // its signature no longer matches its own content. Treat this as
            // its own alarm, distinct from individual file mismatches.
            return ['status' => 'invalid_signature'];
        }

        $declared = $data['files'];
        $modified = [];
        $missing  = [];
        foreach ($declared as $relPath => $expectedHash) {
            if (!is_string($relPath) || !is_string($expectedHash)
                || str_starts_with($relPath, '/') || preg_match('~(?:^|/)\.\.(?:/|$)~', $relPath) || str_contains($relPath, chr(92))) {
                return ['status' => 'malformed_manifest'];
            }
            $base = $this->root;
            foreach ($this->scanRoots as $prefix => $physicalRoot) {
                if ($relPath === $prefix || str_starts_with($relPath, $prefix . '/')) {
                    $base = $physicalRoot;
                    break;
                }
            }
            $abs = $base . '/' . $relPath;
            if (!is_file($abs)) {
                $missing[] = $relPath;
                continue;
            }
            $actual = self::safeHashFile($abs);
            if ($actual !== $expectedHash) {
                $modified[] = $relPath;
            }
        }

        // "unexpected": files present in a protected core directory that the
        // signed manifest never declared — catches a webshell dropped inside
        // app/Core (etc.) rather than tampering with an existing file.
        $unexpected = $this->findUnexpectedCoreFiles(array_keys($declared));

        if (empty($modified) && empty($missing) && empty($unexpected)) {
            return ['status' => 'ok', 'version' => (string) $data['version']];
        }
        return [
            'status'     => 'mismatch',
            'version'    => (string) $data['version'],
            'modified'   => $modified,
            'missing'    => $missing,
            'unexpected' => $unexpected,
        ];
    }

    /**
     * Files inside app/Core, app/Controllers, app/Models, app/Services that
     * aren't declared in the signed manifest — same directory scope
     * bin/integrity-sign.php hashes.
     *
     * @param string[] $declaredPaths
     * @return string[]
     */
    private function findUnexpectedCoreFiles(array $declaredPaths): array
    {
        $known = array_flip($declaredPaths);
        $unexpected = [];
        foreach (['app/Core', 'app/Controllers', 'app/Models', 'app/Services'] as $dir) {
            $abs = $this->root . '/' . $dir;
            if (!is_dir($abs)) continue;
            try {
                $items = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($abs, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::LEAVES_ONLY
                );
            } catch (\Throwable $e) {
                continue;
            }
            foreach ($items as $file) {
                /** @var \SplFileInfo $file */
                if ($file->isDir() || $file->getExtension() !== 'php') continue;
                $rel = str_replace($this->root . DIRECTORY_SEPARATOR, '', $file->getRealPath());
                $rel = str_replace(DIRECTORY_SEPARATOR, '/', $rel);
                if (!isset($known[$rel])) $unexpected[] = $rel;
            }
        }
        return $unexpected;
    }

    private static function canonicalize(array $data): string
    {
        ksort($data);
        return (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private static function decodePublicKey(?string $b64): ?string
    {
        if (!is_string($b64) || trim($b64) === '') return null;
        $raw = base64_decode(trim($b64), true);
        if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) return null;
        return $raw;
    }

    /** Absolute tree a top-level scan entry is hashed from. */
    private function baseFor(string $scanEntry): string
    {
        return $this->scanRoots[$scanEntry] ?? $this->root;
    }

    /** Exposed so tests + the UI can label the active mode. */
    public function getMode(): string
    {
        return $this->mode;
    }

    /** Resolved public docroot (equals the core root in an all-in-one install). */
    public function getPublicRoot(): string
    {
        return $this->publicRoot;
    }

    /**
     * Trusted path→sha256 map from the persisted baseline, or [] when no
     * baseline exists / it is the legacy flat format. Lets the updater decide
     * whether a user-modifiable file is still pristine before overwriting it.
     *
     * @return array<string, string>
     */
    public function getBaselineHashes(): array
    {
        if (!file_exists($this->baselineFile)) return [];
        $raw = json_decode((string) file_get_contents($this->baselineFile), true);
        if (!is_array($raw) || !isset($raw['hashes']) || !is_array($raw['hashes'])) {
            return [];
        }
        return $raw['hashes'];
    }

    // ── Baseline ──────────────────────────────────────────────────────────

    /**
     * Capture the current file-hash map and persist it as the trusted
     * baseline. Returns the number of hashed files.
     */
    public function setBaseline(): int
    {
        $hashes = $this->generateScan();
        $payload = [
            '_meta' => [
                'format'         => self::BASELINE_FORMAT,
                'mode'           => $this->mode,
                'split'          => $this->publicRoot !== $this->root,
                'scan_paths'     => $this->scanPaths,
                'exclude_paths'  => $this->excludePaths,
                'generated_at'   => gmdate('c'),
                'cms_version'    => CmsVersion::installed(),
                'php_version'    => PHP_VERSION,
            ],
            'hashes' => $hashes,
        ];
        file_put_contents(
            $this->baselineFile,
            (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
        return count($hashes);
    }

    // ── Scan ───────────────────────────────────────────────────────────────

    /**
     * Compare current state against the persisted baseline.
     *
     * Returns:
     *   - added/modified/missing: arrays of relative paths
     *   - suspicious: list of {path, reason} for PHP-in-uploads + rogue scripts
     *   - warnings:   list of human-readable warnings (mode drift, etc.)
     *   - meta:       baseline metadata snapshot for UI display
     *
     * Never throws — when there's no baseline returns ['error' => ...].
     */
    public function runScan(): array
    {
        if (!file_exists($this->baselineFile)) {
            return ['error' => 'No baseline set'];
        }

        $raw = json_decode((string) file_get_contents($this->baselineFile), true);
        if (!is_array($raw)) {
            return ['error' => 'Baseline file is not valid JSON'];
        }

        // Legacy baselines (pre-format-2) are flat {path: hash}. We reject
        // them deliberately so the admin must regenerate after the upgrade
        // — a silent migration would risk masking a real compromise.
        if (!isset($raw['_meta'], $raw['hashes']) || !is_array($raw['hashes'])) {
            return [
                'error' => 'Formato de baseline obsoleto (legacy). Regenera el baseline desde el panel.',
                'legacy' => true,
            ];
        }

        $meta     = $raw['_meta'];
        $baseline = $raw['hashes'];

        $diff = [
            'added'      => [],
            'modified'   => [],
            'missing'    => [],
            'suspicious' => [],
            'warnings'   => [],
            'meta'       => $meta,
        ];

        // ── Mode-drift warning ────────────────────────────────────────────
        if (($meta['mode'] ?? null) !== $this->mode) {
            $diff['warnings'][] = sprintf(
                'El baseline fue generado en modo "%s" y el entorno actual es "%s". Regenera el baseline para evitar falsos positivos.',
                (string) ($meta['mode'] ?? 'desconocido'),
                $this->mode
            );
        }

        $current = $this->generateScan();

        // ── Compute added/modified ────────────────────────────────────────
        foreach ($current as $path => $hash) {
            if (!isset($baseline[$path])) {
                $diff['added'][] = $path;
            } elseif ($baseline[$path] !== $hash) {
                $diff['modified'][] = $path;
            }
        }

        // ── Compute missing ───────────────────────────────────────────────
        foreach ($baseline as $path => $_hash) {
            if (!isset($current[$path])) $diff['missing'][] = $path;
        }

        // ── Suspicious: PHP in uploads (mode-aware) ───────────────────────
        $uploadsPrefix = $this->mode === self::MODE_CPANEL ? 'public/uploads/' : 'uploads/';
        foreach (array_keys($current) as $path) {
            if (str_starts_with($path, $uploadsPrefix) && self::looksLikePhp($path)) {
                $diff['suspicious'][] = [
                    'path'   => $path,
                    'reason' => 'PHP file in uploads directory',
                ];
            }
        }

        // ── Suspicious: rogue scripts in project root not in baseline ────
        foreach ($this->detectRogueRootScripts(array_keys($baseline)) as $rogue) {
            $diff['suspicious'][] = $rogue;
        }

        return $diff;
    }

    // ── Internal: hash collection ─────────────────────────────────────────

    /**
     * Compute a path→sha256 map across every entry in $scanPaths. Accepts
     * directories AND individual files (the cPanel mode is dir-only; the
     * all-in-one mode lists index.php and .htaccess directly).
     *
     * @return array<string, string>
     */
    private function generateScan(): array
    {
        $hashes = [];
        foreach ($this->scanPaths as $scanEntry) {
            // The base tree differs per entry only in the cPanel split layout
            // (public assets live in PUBLICROOT); everything else uses $root.
            $base    = $this->baseFor($scanEntry);
            $absPath = $base . '/' . $scanEntry;

            // Individual file (e.g. all-in-one's index.php / .htaccess).
            if (is_file($absPath)) {
                $hash = self::safeHashFile($absPath);
                if ($hash !== null) {
                    $hashes[$scanEntry] = $hash;
                }
                continue;
            }

            if (!is_dir($absPath)) continue;

            // Recursive walk. The iterator is wrapped because it can throw
            // UnexpectedValueException on permission denied for sub-dirs.
            try {
                $items = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator(
                        $absPath,
                        \FilesystemIterator::SKIP_DOTS
                    ),
                    \RecursiveIteratorIterator::LEAVES_ONLY
                );
            } catch (\Throwable $e) {
                error_log('[integrity] cannot iterate ' . $absPath . ': ' . $e->getMessage());
                continue;
            }

            foreach ($items as $file) {
                /** @var \SplFileInfo $file */
                if ($file->isDir()) continue;

                $filePath = $file->getRealPath();
                if ($filePath === false) continue;

                // Normalize to forward slashes so a Windows-generated baseline
                // matches a Linux scan. Strip the *entry's own base* so a file
                // hashed from PUBLICROOT (split layout) still keys as "css/…".
                $relativePath = str_replace($base . DIRECTORY_SEPARATOR, '', $filePath);
                $relativePath = str_replace(DIRECTORY_SEPARATOR, '/', $relativePath);

                if ($this->isExcluded($relativePath)) continue;

                $hash = self::safeHashFile($filePath);
                if ($hash === null) continue;
                $hashes[$relativePath] = $hash;
            }
        }
        return $hashes;
    }

    private function isExcluded(string $relativePath): bool
    {
        foreach ($this->excludePaths as $exclude) {
            // Prefix match: a literal path or a directory whose name appears
            // as the first segment. Trailing-slash-tolerant.
            $needle = rtrim($exclude, '/') . '/';
            if (str_starts_with($relativePath, $needle) || $relativePath === rtrim($exclude, '/')) {
                return true;
            }
        }
        return false;
    }

    /**
     * hash_file wrapper: returns null on permission errors / unreadable
     * files instead of letting `false` leak into the baseline as a poisoned
     * "hash". Errors are logged for forensic review.
     */
    private static function safeHashFile(string $path): ?string
    {
        $hash = @hash_file('sha256', $path);
        if ($hash === false || !is_string($hash) || strlen($hash) !== 64) {
            error_log('[integrity] failed to hash ' . $path);
            return null;
        }
        return $hash;
    }

    private static function looksLikePhp(string $path): bool
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return in_array($ext, self::ROGUE_EXT, true);
    }

    /**
     * Glob the project root for executable scripts that aren't in the
     * baseline and aren't part of the scan entry list. Catches webshells
     * dropped at root (admin.php, shell.phar, etc.) without inflating the
     * baseline with everything in /.
     *
     * Also peeks inside *.html for `<?php` opens — a common evasion.
     *
     * @param string[] $baselinePaths
     * @return array<int, array{path: string, reason: string}>
     */
    private function detectRogueRootScripts(array $baselinePaths): array
    {
        $known = array_flip($baselinePaths);
        // Also treat declared scan entries (index.php, .htaccess) as known.
        foreach ($this->scanPaths as $sp) $known[$sp] = true;

        // Scan the core root and — in a cPanel split — the public docroot too,
        // since a dropped webshell in public_html is the higher-risk location.
        // Dedup so an all-in-one install (publicRoot === root) is scanned once.
        $rogues = [];
        $bases  = array_unique([$this->root, $this->publicRoot]);
        foreach ($bases as $base) {
            foreach ($this->scanRootDirForRogues($base, $known) as $r) {
                $rogues[] = $r;
            }
        }
        return $rogues;
    }

    /**
     * @param array<string, mixed> $known
     * @return array<int, array{path: string, reason: string}>
     */
    private function scanRootDirForRogues(string $base, array $known): array
    {
        $rogues  = [];
        $entries = @scandir($base) ?: [];
        foreach ($entries as $name) {
            if ($name === '.' || $name === '..') continue;
            $abs = $base . '/' . $name;
            if (!is_file($abs)) continue;
            if (isset($known[$name])) continue;

            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

            if (in_array($ext, self::ROGUE_EXT, true)) {
                $rogues[] = [
                    'path'   => $name,
                    'reason' => 'Script ' . strtoupper($ext) . ' suelto en la raíz del proyecto, fuera del baseline',
                ];
                continue;
            }

            // HTML files with embedded <?php are a common evasion when the
            // host runs `AddHandler php-script .html`. Read only the first
            // 4 KB — any well-formed include is at the top of the file.
            if ($ext === 'html' || $ext === 'htm') {
                $head = (string) @file_get_contents($abs, false, null, 0, 4096);
                if (strpos($head, '<?php') !== false || strpos($head, '<?=') !== false) {
                    $rogues[] = [
                        'path'   => $name,
                        'reason' => 'HTML en raíz con código PHP embebido',
                    ];
                }
            }
        }
        return $rogues;
    }
}
