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

use App\Core\Security;
use App\Core\Session;

/** Read-only dependency, HTTPS and filesystem diagnostics for the security panel. */
final class SecurityAuditService
{
    public const COMPOSER_CACHE_TTL_SECONDS = 86400;

    private string $root;

    public function __construct(?string $root = null)
    {
        $this->root = $root ?? APPROOT;
    }

    public function readComposerAudit(): array
    {
        $cacheFile = $this->root . '/storage/cache/composer-audit.json';
        if (!is_file($cacheFile)) {
            return self::composerResult('missing', 'Aún no hay un resultado de auditoría.');
        }

        $raw = @file_get_contents($cacheFile, false, null, 0, 1024 * 1024);
        $result = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($result)
            || !in_array($result['status'] ?? null, ['clean', 'vulnerable', 'abandoned', 'error'], true)
            || !is_array($result['advisories'] ?? null)
            || !is_string($result['ran_at'] ?? null)
            || ($ranAt = strtotime($result['ran_at'])) === false) {
            return self::composerResult('error', 'El resultado guardado está incompleto.');
        }

        $bundled = $this->root . '/app/Release/composer.lock';
        $lock = @hash_file('sha256', is_file($bundled) ? $bundled : $this->root . '/composer.lock');
        $result['stale'] = $ranAt > time() || time() - $ranAt >= self::COMPOSER_CACHE_TTL_SECONDS
            || $lock === false || ($result['lock_sha256'] ?? null) !== $lock;
        $result['ok'] = $result['status'] === 'clean' && !$result['stale'];
        return $result;
    }

    private static function composerResult(string $status, string $summary): array
    {
        return ['ok' => false, 'status' => $status, 'summary' => $summary, 'advisories' => [], 'ran_at' => null, 'stale' => false];
    }

    /**
     * @return array{
     *   on_https: bool, hsts_max_age: ?int, summary: string,
     *   cert_expires_in_days: ?int, cert_subject: ?string, error: ?string
     * }
     */
    public function checkHttps(): array
    {
        $on = Session::requestIsHttps();

        $result = [
            'on_https'             => $on,
            'hsts_max_age'         => $on ? Security::hstsMaxAge() : null,
            'cert_expires_in_days' => null,
            'cert_subject'         => null,
            'summary'              => '',
            'error'                => null,
        ];

        if (!$on) {
            $result['summary'] = 'El sitio NO se está sirviendo sobre HTTPS. Cualquier login viaja en texto claro.';
            return $result;
        }

        $canonical = defined('URLROOT') ? parse_url(URLROOT) : false;
        $host = is_array($canonical) ? (string) ($canonical['host'] ?? '') : '';
        $port = (int) ($canonical['port'] ?? 443);
        if (($canonical['scheme'] ?? '') !== 'https' || $host === 'localhost'
            || filter_var($host, FILTER_VALIDATE_IP) !== false
            || filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            $result['summary'] = 'HTTPS activo. La URL canónica no identifica un dominio HTTPS para inspeccionar.';
            return $result;
        }

        try {
            $ctx = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'peer_name' => $host]]);
            $sock = @stream_socket_client(
                'tls://' . $host . ':' . $port,
                $errno, $errstr, 3,
                STREAM_CLIENT_CONNECT, $ctx
            );
            if (!$sock) {
                $result['error']   = 'No se pudo verificar el certificado de la URL canónica en el puerto ' . $port . '.';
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
        $pass = in_array($status, [403, 404, 410, 405], true);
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
        return defined('URLROOT') ? (string) URLROOT : '';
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
