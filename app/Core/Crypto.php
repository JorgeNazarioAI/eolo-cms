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
 * Authenticated symmetric encryption at rest.
 *
 * Uses libsodium's secretbox (XSalsa20 + Poly1305): confidentiality AND
 * integrity in one primitive. Ciphertext format:
 *
 *   "v1:" || base64( nonce(24) || ct_with_mac )
 *
 * Key sourcing order:
 *   1. Env var EOLO_ENCRYPTION_KEY (base64-encoded 32 bytes) — recommended in
 *      production so the key never lives next to the codebase.
 *   2. PHP constant EOLO_ENCRYPTION_KEY (same format) — useful if defined in
 *      config/config.php.
 *   3. A private file outside the public directory, with migration of the
 *      previous storage/keys/encryption.key when applicable.
 *
 * Keep a protected backup of the resolved key: existing ciphertext needs
 * exactly that key.
 */
class Crypto
{
    private const VERSION = 'v1';
    private static ?string $key = null;

    /**
     * Encrypt a UTF-8 string. Returns the versioned, base64-wrapped ciphertext.
     * An empty input returns an empty string (so callers can use it for empty
     * settings fields without checking).
     */
    public static function encrypt(string $plaintext): string
    {
        if ($plaintext === '') return '';
        $key = self::key();
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ct = sodium_crypto_secretbox($plaintext, $nonce, $key);
        return self::VERSION . ':' . base64_encode($nonce . $ct);
    }

    /**
     * Decrypt a value produced by encrypt(). Returns null on any error
     * (tampered, wrong key, malformed) so callers must NOT trust failures.
     */
    public static function decrypt(string $encrypted): ?string
    {
        if ($encrypted === '') return '';
        if (strncmp($encrypted, self::VERSION . ':', strlen(self::VERSION) + 1) !== 0) {
            return null;
        }
        $raw = base64_decode(substr($encrypted, strlen(self::VERSION) + 1), true);
        if ($raw === false || strlen($raw) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            return null;
        }
        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ct    = substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        try {
            $plain = sodium_crypto_secretbox_open($ct, $nonce, self::key());
            return $plain === false ? null : $plain;
        } catch (\Throwable $e) {
            app_log('Crypto::decrypt failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Migration-friendly read: decrypts if value looks encrypted, else returns
     * the value as-is. Lets the app upgrade from plaintext to ciphertext
     * gradually without breaking existing rows.
     */
    public static function ensureDecrypted(?string $value): ?string
    {
        if ($value === null || $value === '') return $value;
        if (self::looksEncrypted($value)) {
            return self::decrypt($value);
        }
        return $value;
    }

    /** True if $value is in our versioned ciphertext format. */
    public static function looksEncrypted(string $value): bool
    {
        return strncmp($value, self::VERSION . ':', strlen(self::VERSION) + 1) === 0;
    }

    /**
     * Base64 form of the resolved encryption key, for call sites that need a
     * per-install secret for hashing/HMAC (e.g. GDPR-safe IP hashing) but not
     * full encrypt/decrypt. Goes through the same env → constant →
     * auto-generated-file chain as encrypt()/decrypt(), so every install gets
     * a real random secret instead of a hardcoded fallback string.
     */
    public static function keySecret(): string
    {
        return base64_encode(self::key());
    }

    // ─── Key bootstrap ────────────────────────────────────────────────────

    private static function key(): string
    {
        if (self::$key !== null) return self::$key;

        foreach ([getenv('EOLO_ENCRYPTION_KEY'), defined('EOLO_ENCRYPTION_KEY') ? EOLO_ENCRYPTION_KEY : null] as $configured) {
            if ($configured === false || $configured === null || $configured === '') continue;
            $raw = is_string($configured) ? base64_decode(trim($configured), true) : false;
            if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
                throw new \RuntimeException('La clave de cifrado configurada no tiene un formato válido.');
            }
            return self::$key = $raw;
        }

        $appRoot = realpath(defined('APPROOT') ? APPROOT : dirname(__DIR__, 2));
        if ($appRoot === false) throw new \RuntimeException('No se pudo identificar la instalación.');
        $public = realpath(defined('PUBLICROOT') ? PUBLICROOT : $appRoot . '/public_html') ?: $appRoot;
        $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
        $webRoots = [$public];
        if (is_string($documentRoot) && $documentRoot !== '' && realpath($documentRoot) !== false) {
            $webRoots[] = realpath($documentRoot);
        }

        $configuredDir = getenv('EOLO_ENCRYPTION_KEY_DIR');
        if ($configuredDir === false || $configuredDir === '') {
            $configuredDir = defined('EOLO_ENCRYPTION_KEY_DIR') ? EOLO_ENCRYPTION_KEY_DIR : null;
        }

        return self::$key = CryptoKeyStore::load($appRoot, $webRoots, $configuredDir);
    }
}
