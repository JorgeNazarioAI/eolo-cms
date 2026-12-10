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

use SodiumException;

/**
 * Ed25519 signature verification for update packages.
 *
 * The admin-pasted SHA-256 only proves *integrity* (the upload matches a hash
 * the admin also typed) — it does nothing against a package the admin was
 * tricked into installing. A detached Ed25519 signature over that digest,
 * checked against a public key pinned in config, proves *authenticity*: only
 * the holder of the release private key (never on the server) can produce a
 * signature the CMS accepts.
 *
 * The signed message is the package's lowercase-hex SHA-256 digest — the exact
 * value the admin already handles — so signing binds the signature to content
 * without re-hashing the (potentially large) ZIP inside the verifier.
 *
 * Configure in config/config.php:
 *   define('CMS_UPDATE_PUBLIC_KEY', '<base64 Ed25519 public key>');
 * Both a matching hash and a valid signature are required before application.
 */
class UpdateSignatureService
{
    /** Raw 32-byte Ed25519 public key, or null when none is configured. */
    private ?string $publicKey;

    /**
     * @param string|null $publicKeyB64 Base64 public key override (tests pass
     *                    this). Production reads CMS_UPDATE_PUBLIC_KEY.
     */
    public function __construct(?string $publicKeyB64 = null)
    {
        $b64 = $publicKeyB64
            ?? (\defined('CMS_UPDATE_PUBLIC_KEY') ? (string) CMS_UPDATE_PUBLIC_KEY : null);
        $this->publicKey = self::decodeKey($b64);
    }

    /** A valid Ed25519 public key is configured. */
    public function isConfigured(): bool
    {
        return $this->publicKey !== null;
    }

    /** Check integrity and authenticity of the exact file to be applied. */
    public function assertAuthentic(string $zipFile, string $expectedHash, string $signature): string
    {
        $expectedHash = strtolower(trim($expectedHash));
        if (!preg_match('/^[a-f0-9]{64}$/D', $expectedHash)) {
            throw new \RuntimeException('El SHA-256 oficial debe tener 64 caracteres hexadecimales.');
        }
        $actualHash = is_file($zipFile) ? @hash_file('sha256', $zipFile) : false;
        if ($actualHash === false || !hash_equals($expectedHash, $actualHash)) {
            throw new \RuntimeException('El SHA-256 no coincide. Paquete rechazado.');
        }
        if (!$this->isConfigured()) {
            throw new \RuntimeException('SHA-256 correcto. Falta configurar la clave pública de actualizaciones.');
        }
        if (!$this->verifyHash($actualHash, $signature)) {
            throw new \RuntimeException('SHA-256 correcto. Firma Ed25519 ausente o inválida. Paquete rechazado.');
        }
        return $actualHash;
    }

    /**
     * Verify a detached Ed25519 signature over the package's lowercase-hex
     * SHA-256 digest. Never throws — any malformed input returns false.
     *
     * @param string $sha256Hex   64-char lowercase hex digest of the package
     * @param string $signatureB64 Base64-encoded 64-byte Ed25519 signature
     */
    public function verifyHash(string $sha256Hex, string $signatureB64): bool
    {
        if ($this->publicKey === null) {
            return false;
        }
        $sha256Hex = strtolower(trim($sha256Hex));
        if (!preg_match('/^[a-f0-9]{64}$/', $sha256Hex)) {
            return false;
        }
        $sig = base64_decode(trim($signatureB64), true);
        if ($sig === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return false;
        }
        try {
            return sodium_crypto_sign_verify_detached($sig, $sha256Hex, $this->publicKey);
        } catch (SodiumException $e) {
            return false;
        }
    }

    /** Decode + validate a base64 Ed25519 public key; null when unusable. */
    private static function decodeKey(?string $b64): ?string
    {
        if (!extension_loaded('sodium') || !is_string($b64) || trim($b64) === '') {
            return null;
        }
        $raw = base64_decode(trim($b64), true);
        if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return null;
        }
        return $raw;
    }
}
