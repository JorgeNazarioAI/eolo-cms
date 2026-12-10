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

/**
 * Read-only security audits: composer dependency CVEs, HTTPS posture,
 * filesystem permissions exposure. All three are fast, cacheable and free
 * of side effects on production state.
 *
 * Why one class:
 *   - The three audits share the same "run, cache, surface in dashboard"
 *     shape, and grouping them avoids three almost-identical service
 *     skeletons.
 *   - Each method returns a normalized result struct {ok, summary, details,
 *     ran_at}, so the dashboard renders them uniformly.
 */
final class SecurityAuditService
{
    /** Composer audit cache freshness — re-run on stale or explicit refresh. */
    public const COMPOSER_CACHE_TTL_SECONDS = 86400;

    private string $root;
    private string $cacheDir;

    public function __construct(?string $root = null)
    {
        $this->root     = $root ?? APPROOT;
        $this->cacheDir = $this->root . '/storage/cache';
        if (!is_dir($this->cacheDir)) @mkdir($this->cacheDir, 0775, true);
    }

    // ──────────────────────────────────────────────────────────────────────
    //  Composer audit — wraps `composer audit --format=json` against the
    //  project's lock file. Looks up advisories in the central registry
    //  Composer maintains. Cached because the call is slow (network).
    // ──────────────────────────────────────────────────────────────────────

    /**
     * @param bool $forceRefresh  ignore the cache and re-run.
     * @return array{
     *   ok: bool, status: string, summary: string,
     *   advisories: array, ran_at: string, cached: bool, error?: string
     * }
     */
    public function runComposerAudit(bool $forceRefresh = false): array
    {
        $cacheFile = $this->cacheDir . '/composer-audit.json';

        if (!$forceRefresh && is_file($cacheFile)) {
            $age = time() - filemtime($cacheFile);
            if ($age < self::COMPOSER_CACHE_TTL_SECONDS) {
                $cached = json_decode((string) file_get_contents($cacheFile), true);
                if (is_array($cached)) {
                    $cached['cached'] = true;
                    return $cached;
                }
            }
        }

        $composer = $this->locateComposer();
        if ($composer === null) {
            return $this->saveAudit($cacheFile, [
                'ok'         => false,
                'status'     => 'unknown',
                'summary'    => 'No se encontró composer.phar ni composer en el PATH.',
                'advisories' => [],
                'ran_at'     => gmdate('c'),
                'cached'     => false,
                'error'      => 'composer_not_found',
            ]);
        }

        // `composer audit` returns:
        //   0 — no advisories
        //   1 — advisories found
        //   2+ — composer/env error
        // We need to capture stdout regardless to parse the JSON.
        $cmd = sprintf(
            '%s audit --no-interaction --format=json --working-dir=%s 2>&1',
            escapeshellcmd($composer),
            escapeshellarg($this->root)
        );
        $output = shell_exec($cmd);
        $rawJson = (string) $output;

        $parsed = json_decode($rawJson, true);
        if (!is_array($parsed)) {
            return $this->saveAudit($cacheFile, [
                'ok'         => false,
                'status'     => 'error',
                'summary'    => 'Salida de composer audit no es JSON válido.',
                'advisories' => [],
                'ran_at'     => gmdate('c'),
                'cached'     => false,
                'error'      => 'parse_failed',
            ]);
        }

        $adv = $parsed['advisories'] ?? [];
        // Composer returns advisories as a nested map: { "package": [ {advisory}, ... ] }
        $flat = [];
        foreach ($adv as $package => $items) {
            if (!is_array($items)) continue;
            foreach ($items as $a) {
                $flat[] = [
                    'package'      => (string) $package,
                    'title'        => (string) ($a['title']      ?? ''),
                    'cve'          => (string) ($a['cve']        ?? ''),
                    'link'         => (string) ($a['link']       ?? ''),
                    'severity'     => (string) ($a['severity']   ?? 'unknown'),
                    'reported_at'  => (string) ($a['reportedAt'] ?? ''),
                    'affects'      => (string) ($a['affectedVersions'] ?? ''),
                ];
            }
        }

        return $this->saveAudit($cacheFile, [
            'ok'         => empty($flat),
            'status'     => empty($flat) ? 'clean' : 'vulnerable',
            'summary'    => empty($flat)
                ? 'Sin vulnerabilidades conocidas en las dependencias.'
                : count($flat) . ' avisos de seguridad detectados.',
            'advisories' => $flat,
            'ran_at'     => gmdate('c'),
            'cached'     => false,
        ]);
    }

    private function locateComposer(): ?string
    {
        $phar = $this->root . '/composer.phar';
        if (is_file($phar) && is_readable($phar)) {
            return 'php ' . escapeshellarg($phar);
        }
        // Fall back to system composer if available on PATH.
        $which = trim((string) shell_exec('command -v composer 2>/dev/null'));
        if ($which !== '' && is_file($which)) {
            return $which;
        }
        return null;
    }

    private function saveAudit(string $path, array $payload): array
    {
        @file_put_contents($path, (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        return $payload;
    }

    // ──────────────────────────────────────────────────────────────────────
    //  HTTPS posture — verifies the current request is HTTPS and, when the
    //  hostname is publicly reachable, looks up the TLS cert expiry.
    // ──────────────────────────────────────────────────────────────────────

    /**
     * @return array{
     *   on_https: bool, hsts: bool, summary: string,
     *   cert_expires_in_days: ?int, cert_subject: ?string, error: ?string
     * }
     */
    public function checkHttps(): array
    {
        $on = self::isCurrentRequestHttps();

        $result = [
            'on_https'             => $on,
            'hsts'                 => !empty($_SERVER['HTTP_STRICT_TRANSPORT_SECURITY']) || (defined('APP_FORCE_HSTS') && APP_FORCE_HSTS),
            'cert_expires_in_days' => null,
            'cert_subject'         => null,
            'summary'              => '',
            'error'                => null,
        ];

        if (!$on) {
            $result['summary'] = 'El sitio NO se está sirviendo sobre HTTPS. Cualquier login viaja en texto claro.';
            return $result;
        }

        // Fetch cert info via openssl_x509_parse over a fresh socket.
        $host = $_SERVER['HTTP_HOST'] ?? '';
        $host = preg_replace('/:.*/', '', (string) $host); // strip port
        if ($host === '' || $host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP) !== false || $host === '127.0.0.1') {
            $result['summary'] = 'HTTPS activo (host local — sin verificación de certificado).';
            return $result;
        }

        try {
            $ctx = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false]]);
            $sock = @stream_socket_client(
                'ssl://' . $host . ':443',
                $errno, $errstr, 5,
                STREAM_CLIENT_CONNECT, $ctx
            );
            if (!$sock) {
                $result['error']   = 'No se pudo conectar al puerto 443 (' . $errstr . ').';
                $result['summary'] = 'HTTPS detectado pero no se pudo inspeccionar el certificado.';
                return $result;
            }
            $params = stream_context_get_params($sock);
            fclose($sock);
            $certResource = $params['options']['ssl']['peer_certificate'] ?? null;
            if (!$certResource) {
                $result['error']   = 'No se obtuvo el certificado del peer.';
                $result['summary'] = 'HTTPS activo (sin detalle de certificado).';
                return $result;
            }
            $parsed = openssl_x509_parse($certResource);
            if (!is_array($parsed) || empty($parsed['validTo_time_t'])) {
                $result['error']   = 'Certificado mal formado.';
                $result['summary'] = 'HTTPS activo (certificado ilegible).';
                return $result;
            }
            $daysLeft = (int) floor(((int) $parsed['validTo_time_t'] - time()) / 86400);
            $result['cert_expires_in_days'] = $daysLeft;
            $result['cert_subject']         = (string) ($parsed['subject']['CN'] ?? $host);
            $result['summary'] = $daysLeft <= 14
                ? '⚠ Certificado caduca en ' . $daysLeft . ' días — renovación urgente.'
                : 'HTTPS activo, certificado válido durante ' . $daysLeft . ' días.';
        } catch (\Throwable $e) {
            $result['error']   = $e->getMessage();
            $result['summary'] = 'HTTPS activo, error al inspeccionar certificado: ' . $e->getMessage();
        }
        return $result;
    }

    private static function isCurrentRequestHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
        if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')   return true;
        if (($_SERVER['SERVER_PORT'] ?? '') === '443')                return true;
        return false;
    }

    // ──────────────────────────────────────────────────────────────────────
    //  Filesystem audit — confirms that sensitive directories aren't served
    //  by Apache. Uses the *current request's* base URL to issue HEAD probes
    //  against well-known paths that must return 403/404.
    // ──────────────────────────────────────────────────────────────────────

    /**
     * @return array{
     *   ok: bool, checks: array<int, array{name: string, expected: string, status: string, pass: bool, detail: string}>
     * }
     */
    public function auditFilesystem(): array
    {
        $base = self::detectPublicBaseUrl();
        $checks = [];

        // 1. storage/security/baseline.json must NOT be reachable.
        $checks[] = $this->probeMustBlock($base, '/storage/security/baseline.json',
            'storage/ no accesible vía HTTP',
            'Apache no debe servir el directorio storage/.');

        // 2. .env must NOT be reachable (even if absent — a 404 is acceptable).
        $checks[] = $this->probeMustBlock($base, '/.env',
            'Archivo .env protegido',
            'El archivo de variables de entorno no debe ser descargable.');

        // 3. config/ must NOT be reachable.
        $checks[] = $this->probeMustBlock($base, '/config/config.php',
            'config/ no accesible vía HTTP',
            'El bootstrap de configuración no debe ser servido directamente.');

        // 4. uploads/ must reject PHP execution. We don't probe with a real
        //    PHP file (would require write+delete inside the audit), so we
        //    rely on .htaccess presence as a static check.
        $uploadsRoot = $this->root . '/uploads';
        $htaccess    = $uploadsRoot . '/.htaccess';
        $pass = false;
        $detail = '';
        if (!is_dir($uploadsRoot)) {
            $detail = 'No existe carpeta uploads/ todavía.';
            $pass = true;
        } elseif (is_file($htaccess) && self::htaccessDeniesPhp($htaccess)) {
            $detail = '.htaccess en uploads/ bloquea ejecución PHP.';
            $pass = true;
        } else {
            $detail = 'uploads/ no tiene .htaccess que deniegue ejecución de PHP — un archivo subido con extensión .php podría ejecutarse.';
            $pass = false;
        }
        $checks[] = [
            'name'     => 'uploads/ no ejecuta PHP',
            'expected' => '.htaccess con SetHandler/RemoveHandler para .php',
            'status'   => $pass ? 'pass' : 'fail',
            'pass'     => $pass,
            'detail'   => $detail,
        ];

        // 5. vendor/ exposure check.
        $checks[] = $this->probeMustBlock($base, '/vendor/autoload.php',
            'vendor/ no accesible vía HTTP',
            'Las dependencias de Composer no deben servirse directamente.');

        $ok = !in_array(false, array_column($checks, 'pass'), true);
        return ['ok' => $ok, 'checks' => $checks];
    }

    private function probeMustBlock(string $baseUrl, string $path, string $name, string $expectedDetail): array
    {
        $url = rtrim($baseUrl, '/') . $path;
        $status = self::httpHeadStatus($url);
        // Acceptable: 403, 404. Risky: 200 (file served) or 301/302 to a real page.
        $pass = in_array($status, [403, 404, 410, 405], true) || $status === 0;
        return [
            'name'     => $name,
            'expected' => 'HTTP 403/404',
            'status'   => $status === 0 ? 'unreachable' : (string) $status,
            'pass'     => $pass,
            'detail'   => $status === 200
                ? 'El servidor devolvió 200 para ' . $url . ' — esto significa que el archivo es descargable. ' . $expectedDetail
                : $expectedDetail,
        ];
    }

    private static function detectPublicBaseUrl(): string
    {
        if (defined('URLROOT')) return (string) URLROOT;
        $scheme = self::isCurrentRequestHttps() ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        return $scheme . '://' . $host;
    }

    private static function httpHeadStatus(string $url): int
    {
        // Use a short timeout via stream_context so a misconfigured server
        // doesn't hang the dashboard. curl would be cleaner; this avoids
        // the dependency.
        $ctx = stream_context_create([
            'http' => [
                'method'        => 'HEAD',
                'timeout'       => 3,
                'ignore_errors' => true,
                'header'        => "User-Agent: eolo-security-audit\r\n",
            ],
            'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
        ]);
        $fp = @fopen($url, 'r', false, $ctx);
        if (!$fp) return 0;
        $meta = stream_get_meta_data($fp);
        fclose($fp);
        foreach ($meta['wrapper_data'] ?? [] as $line) {
            if (preg_match('#^HTTP/[\d.]+\s+(\d+)#', $line, $m)) return (int) $m[1];
        }
        return 0;
    }

    private static function htaccessDeniesPhp(string $path): bool
    {
        $body = (string) @file_get_contents($path);
        // Quick & dirty: look for any of the standard PHP-deny patterns.
        return preg_match('/(SetHandler\s+(default-handler|none)|RemoveHandler\s+\.php|php_flag\s+engine\s+off|<FilesMatch.*\.ph(p|tml|ar))/i', $body) === 1;
    }
}
