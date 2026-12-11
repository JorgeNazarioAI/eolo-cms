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
use SodiumException;

/**
 * Licenciamiento híbrido (plan de arquitectura de seguridad y
 * licenciamiento, sección 4 — Opción C). Verificación de firma Ed25519
 * local + chequeo periódico online tolerante a desconexión (grace period).
 *
 * Diseño deliberado, ver revisión del plan:
 *   - El chequeo remoto NUNCA se hace en cada request. Sigue el mismo patrón
 *     que BlogModel::publishDueScheduled() (ejecución diferida vía sentinel,
 *     ver database/cron_blog_scheduled.php): solo se dispara cuando ya toca
 *     (CMS_LICENSE_CHECK_INTERVAL_DAYS) y con timeout corto, para no
 *     bloquear el panel si licensing.eolohosting.com está caído.
 *   - Un fallo de RED nunca suspende de inmediato — eso es exactamente lo
 *     que el plan descartó en la Opción B ("extremadamente alto riesgo de
 *     falsos bloqueos"). Solo se suspende si el grace period expiró.
 *   - La verificación de dominio usa SERVER_NAME, no HTTP_HOST (falsificable
 *     por el cliente HTTP) — ver la nota de seguridad en la sección 5 del
 *     plan.
 *   - Usa una clave pública Ed25519 propia (CMS_LICENSE_PUBLIC_KEY),
 *     independiente de CMS_UPDATE_PUBLIC_KEY, para que una filtración de un
 *     flujo no comprometa el otro (ver custodia de claves, sección 7).
 */
class LicenseService
{
    public const STATE_NOT_ACTIVATED = 'not_activated';
    public const STATE_ACTIVE        = 'active';
    public const STATE_SUSPENDED     = 'suspended';

    private const DEFAULT_CHECK_INTERVAL_DAYS = 7;
    private const DEFAULT_GRACE_DAYS          = 14;

    /** Dominios de desarrollo autorizados automáticamente, sin consumir la
     *  ranura de dominio de la licencia (plan, sección 14, decisión #4). */
    private const DEV_DOMAIN_PATTERNS = [
        '/^localhost$/i',
        '/^127\.0\.0\.1$/',
        '/\.local$/i',
        '/\.test$/i',
        '/^dev\./i',
        '/^staging\./i',
    ];

    private Database $db;
    private string $licenseFile;
    private string $installationFile;
    private ?string $publicKey;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
        $this->licenseFile     = APPROOT . '/config/license.key';
        $this->installationFile = APPROOT . '/config/installation.json';
        $this->publicKey = self::decodePublicKey(
            \defined('CMS_LICENSE_PUBLIC_KEY') ? (string) CMS_LICENSE_PUBLIC_KEY : null
        );
    }

    /**
     * Punto de entrada para BaseAdminController. Nunca lanza — cualquier
     * fallo inesperado degrada a "suspended" con motivo, nunca revienta el
     * panel.
     *
     * @return array{state:string, reason:?string, grace_days_left:?int}
     */
    public function checkStatus(): array
    {
        try {
            return $this->checkStatusInner();
        } catch (\Throwable $e) {
            app_log('[LicenseService] checkStatus failed: ' . $e->getMessage());
            return ['state' => self::STATE_SUSPENDED, 'reason' => 'internal_error', 'grace_days_left' => null];
        }
    }

    private function checkStatusInner(): array
    {
        if (!$this->publicKey) {
            // Sin clave pública configurada, el licenciamiento está
            // deshabilitado a propósito (entorno de desarrollo sin
            // CMS_LICENSE_PUBLIC_KEY definida) — nunca bloquear en ese caso.
            return ['state' => self::STATE_ACTIVE, 'reason' => 'licensing_disabled', 'grace_days_left' => null];
        }

        $license = $this->loadLocalLicense();
        if ($license === null) {
            return ['state' => self::STATE_NOT_ACTIVATED, 'reason' => 'no_license_file', 'grace_days_left' => null];
        }

        $domain = $this->canonicalDomain();
        if (!$this->isDomainAuthorized($license['domain'], $domain)) {
            return ['state' => self::STATE_SUSPENDED, 'reason' => 'domain_mismatch', 'grace_days_left' => null];
        }

        $state = $this->loadState();
        $checkIntervalDays = \defined('CMS_LICENSE_CHECK_INTERVAL_DAYS') ? (int) CMS_LICENSE_CHECK_INTERVAL_DAYS : self::DEFAULT_CHECK_INTERVAL_DAYS;
        $graceDays         = \defined('CMS_LICENSE_GRACE_DAYS') ? (int) CMS_LICENSE_GRACE_DAYS : self::DEFAULT_GRACE_DAYS;

        $dueForCheck = $state === null
            || $state->last_check_at === null
            || strtotime((string) $state->last_check_at) <= (time() - $checkIntervalDays * 86400);

        if (!$dueForCheck) {
            // Last successful check (or activation) is still within the
            // interval — nothing to reconcile. Must still honor the last
            // persisted verdict (bug caught in manual E2E testing: this
            // path used to hardcode STATE_ACTIVE, so a license that had
            // just been revoked_remotely would flip back to "active" on the
            // very next request, before its next periodic check was due —
            // the suspension would silently self-heal every 7 days without
            // the server ever confirming it was safe to do so).
            if ($state !== null && $state->status === self::STATE_SUSPENDED) {
                return ['state' => self::STATE_SUSPENDED, 'reason' => $state->last_error, 'grace_days_left' => null];
            }
            if ($state->last_error === 'remote_unreachable') {
                return self::offlineStatus($state, $graceDays);
            }
            return ['state' => self::STATE_ACTIVE, 'reason' => null, 'grace_days_left' => null];
        }

        $remote = $this->remoteVerify($license);
        if ($remote !== null) {
            $this->saveState($remote === 'active' ? self::STATE_ACTIVE : self::STATE_SUSPENDED, true, $remote === 'active' ? null : 'revoked_remotely');
            if ($remote !== 'active') {
                return ['state' => self::STATE_SUSPENDED, 'reason' => 'revoked_remotely', 'grace_days_left' => null];
            }
            return ['state' => self::STATE_ACTIVE, 'reason' => null, 'grace_days_left' => null];
        }

        // Remote check failed (timeout/offline) — record the attempt but do
        // NOT flip to success; grace period below decides the verdict. This
        // is the "Opción B descartada" trap the plan warns about — a network
        // blip must never suspend immediately.
        $this->saveState(null, false, 'remote_unreachable');
        return self::offlineStatus($this->loadState(), $graceDays);
    }

    private static function offlineStatus(?object $state, int $graceDays): array
    {
        if ($state !== null && $state->status === self::STATE_SUSPENDED) {
            return ['state' => self::STATE_SUSPENDED, 'reason' => $state->last_error, 'grace_days_left' => null];
        }

        // No successful remote check yet ever (fresh activation whose very
        // first periodic check already failed) — grace clock starts now.
        if ($state === null || $state->last_success_at === null) {
            return ['state' => self::STATE_ACTIVE, 'reason' => 'grace_period', 'grace_days_left' => $graceDays];
        }

        $daysSinceSuccess = (int) floor((time() - strtotime((string) $state->last_success_at)) / 86400);
        $graceLeft = $graceDays - $daysSinceSuccess;
        if ($graceLeft > 0) {
            return ['state' => self::STATE_ACTIVE, 'reason' => 'grace_period', 'grace_days_left' => $graceLeft];
        }
        return ['state' => self::STATE_SUSPENDED, 'reason' => 'grace_expired', 'grace_days_left' => 0];
    }

    /**
     * Activa una licencia contra CMS_LICENSE_API_URL, guarda el payload
     * firmado en config/license.key. Lanza Exception con mensaje apto para
     * mostrar al usuario en cualquier fallo.
     */
    public function activate(string $licenseKey): void
    {
        $apiUrl = \defined('CMS_LICENSE_API_URL') ? (string) CMS_LICENSE_API_URL : '';
        if ($apiUrl === '') {
            throw new \RuntimeException('CMS_LICENSE_API_URL no está configurado.');
        }
        $domain = $this->canonicalDomain();
        $response = $this->httpPostJson(rtrim($apiUrl, '/') . '/api/activate', [
            'license_key'     => $licenseKey,
            'domain'          => $domain,
            'installation_id' => $this->installationId(),
        ], 8);

        if ($response === null || !isset($response['payload'], $response['signature'])) {
            throw new \RuntimeException($response['error'] ?? 'No se pudo contactar al servidor de licencias.');
        }

        $payload = base64_decode((string) $response['payload'], true);
        $sig     = base64_decode((string) $response['signature'], true);
        if ($payload === false || $sig === false || !$this->verify($payload, $sig)) {
            throw new \RuntimeException('El servidor de licencias devolvió una firma inválida.');
        }

        file_put_contents($this->licenseFile, json_encode([
            'payload'   => base64_encode($payload),
            'signature' => base64_encode($sig),
        ], JSON_PRETTY_PRINT));

        $this->saveState(self::STATE_ACTIVE, true, null);
    }

    /** Payload local desencadenado tras verificar firma, o null si no hay
     *  licencia / la firma no es válida. */
    private function loadLocalLicense(): ?array
    {
        if (!is_file($this->licenseFile)) return null;
        $raw = json_decode((string) file_get_contents($this->licenseFile), true);
        if (!is_array($raw) || !isset($raw['payload'], $raw['signature'])) return null;

        $payload = base64_decode((string) $raw['payload'], true);
        $sig     = base64_decode((string) $raw['signature'], true);
        if ($payload === false || $sig === false || !$this->verify($payload, $sig)) return null;

        $data = json_decode($payload, true);
        if (!is_array($data) || empty($data['domain']) || empty($data['license_key'])) return null;
        return $data;
    }

    private function verify(string $payload, string $sig): bool
    {
        if ($this->publicKey === null || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) return false;
        try {
            return sodium_crypto_sign_verify_detached($sig, $payload, $this->publicKey);
        } catch (SodiumException $e) {
            return false;
        }
    }

    /**
     * Dominio "real" del servidor, resuelto de una fuente que el cliente
     * HTTP no puede falsificar por request — nunca $_SERVER['HTTP_HOST'].
     */
    private function canonicalDomain(): string
    {
        $serverName = $_SERVER['SERVER_NAME'] ?? '';
        if ($serverName !== '') return mb_strtolower($serverName);
        $host = parse_url(\defined('URLROOT') ? URLROOT : '', PHP_URL_HOST);
        return $host ? mb_strtolower($host) : 'localhost';
    }

    private function isDomainAuthorized(string $licensedDomain, string $currentDomain): bool
    {
        if ($this->isDevDomain($currentDomain)) return true;
        $licensedDomain = mb_strtolower($licensedDomain);
        return $currentDomain === $licensedDomain || $currentDomain === 'www.' . $licensedDomain;
    }

    private function isDevDomain(string $domain): bool
    {
        foreach (self::DEV_DOMAIN_PATTERNS as $pattern) {
            if (preg_match($pattern, $domain)) return true;
        }
        return false;
    }

    /** installation_id estable, generado una única vez por instalación. */
    public function installationId(): string
    {
        if (is_file($this->installationFile)) {
            $data = json_decode((string) file_get_contents($this->installationFile), true);
            if (is_array($data) && !empty($data['installation_id'])) {
                return (string) $data['installation_id'];
            }
        }
        $id = 'inst_' . bin2hex(random_bytes(8));
        file_put_contents($this->installationFile, json_encode([
            'installation_id' => $id,
            'created_at'      => gmdate('Y-m-d\TH:i:s\Z'),
        ], JSON_PRETTY_PRINT));
        return $id;
    }

    /** @return 'active'|'revoked'|null null = no se pudo contactar */
    private function remoteVerify(array $license): ?string
    {
        $apiUrl = \defined('CMS_LICENSE_API_URL') ? (string) CMS_LICENSE_API_URL : '';
        if ($apiUrl === '') return null;
        $response = $this->httpPostJson(rtrim($apiUrl, '/') . '/api/verify', [
            'license_key'     => $license['license_key'],
            'installation_id' => $license['installation_id'] ?? $this->installationId(),
            'domain'          => $license['domain'],
        ], 3);
        if ($response === null || !isset($response['status'])) return null;
        return $response['status'] === 'active' ? 'active' : 'revoked';
    }

    /** POST JSON con timeout corto — mismo patrón que
     *  SecurityAuditService::httpHeadStatus() (stream_context, sin curl). */
    private function httpPostJson(string $url, array $body, int $timeoutSec): ?array
    {
        $json = json_encode($body);
        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => "Content-Type: application/json\r\n",
                'content'       => $json,
                'timeout'       => $timeoutSec,
                'ignore_errors' => true,
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) return null;
        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }

    private function loadState(): ?object
    {
        $this->db->query('SELECT * FROM license_state WHERE id = 1');
        $row = $this->db->single();
        return $row ?: null;
    }

    private function saveState(?string $status, bool $checkSucceeded, ?string $error): void
    {
        $this->db->query(
            'INSERT INTO license_state (id, status, last_check_at, last_success_at, last_error, updated_at)
             VALUES (1, COALESCE(:status, :initial_status), NOW(), ' . ($checkSucceeded ? 'NOW()' : 'NULL') . ', :error, NOW())
             ON DUPLICATE KEY UPDATE
                status = COALESCE(:status2, status),
                last_check_at = NOW(),
                last_success_at = IF(:check_ok, NOW(), last_success_at),
                last_error = IF(:preserve_suspension AND status = :suspended, last_error, :error2),
                updated_at = NOW()'
        );
        $this->db->bind(':status', $status);
        $this->db->bind(':initial_status', self::STATE_ACTIVE);
        $this->db->bind(':preserve_suspension', $status === null ? 1 : 0);
        $this->db->bind(':suspended', self::STATE_SUSPENDED);
        $this->db->bind(':error', $error);
        $this->db->bind(':status2', $status);
        $this->db->bind(':check_ok', $checkSucceeded ? 1 : 0);
        $this->db->bind(':error2', $error);
        $this->db->execute();
    }

    private static function decodePublicKey(?string $b64): ?string
    {
        if (!is_string($b64) || trim($b64) === '') return null;
        $raw = base64_decode(trim($b64), true);
        if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) return null;
        return $raw;
    }
}
