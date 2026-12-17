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
namespace App\Core;

/**
 * Single entry point for PHP session lifecycle.
 *
 * The session is started lazily, not unconditionally at bootstrap: a fresh
 * anonymous visitor reading a plain page never gets a `Set-Cookie` or the
 * `Cache-Control: no-store` header PHP's session cache limiter adds on
 * session_start(), so that response stays cacheable. Anything that actually
 * needs $_SESSION (CSRF token issuance/verification, the comment captcha,
 * admin auth, maintenance-mode auth) calls ensureStarted() itself — session
 * cookies/config only ever get configured once, here.
 *
 * A visitor who already carries a session cookie resumes it immediately at
 * bootstrap (see index.php) so flash messages and language preference stay
 * consistent across requests.
 */
class Session
{
    private static bool $configured = false;

    /** Configure cookie params. Safe to call repeatedly; only applies once. */
    public static function configure(): void
    {
        if (self::$configured) {
            return;
        }
        self::$configured = true;
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => self::requestIsHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    public static function requestIsHttps(): bool
    {
        $proxies = defined('CMS_TRUSTED_HTTPS_PROXIES') ? CMS_TRUSTED_HTTPS_PROXIES : [];
        return self::isHttps($_SERVER, is_array($proxies) ? $proxies : []);
    }

    /** Trust scheme headers only from explicitly configured immediate peers. */
    public static function isHttps(array $server, array $trustedProxies): bool
    {
        if (in_array(strtolower((string) ($server['HTTPS'] ?? '')), ['on', '1'], true)) {
            return true;
        }

        $peer = $server['REMOTE_ADDR'] ?? '';
        return filter_var($peer, FILTER_VALIDATE_IP) !== false
            && in_array($peer, $trustedProxies, true)
            && strtolower(trim((string) ($server['HTTP_X_FORWARDED_PROTO'] ?? ''))) === 'https';
    }

    /** True when this request already carries a session cookie. */
    public static function hasExistingCookie(): bool
    {
        return isset($_COOKIE[session_name()]);
    }

    /**
     * Start the session if it isn't already active. Idempotent — safe to
     * call from every code path that touches $_SESSION.
     */
    public static function ensureStarted(): bool
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return true;
        }
        if (headers_sent()) {
            // Too late to start a session — every caller fails closed (CSRF
            // checks return false, tokens can't be minted) rather than fatal.
            app_log('Session::ensureStarted() called after headers were sent.');
            return false;
        }
        self::configure();
        session_start();
        return true;
    }

    /** Get-or-create the per-session CSRF token. */
    public static function csrfToken(): string
    {
        self::ensureStarted();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    /** Constant-time CSRF verification. */
    public static function verifyCsrf(?string $token): bool
    {
        self::ensureStarted();
        if (empty($_SESSION['csrf_token']) || !is_string($token) || $token === '') {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], $token);
    }
}
