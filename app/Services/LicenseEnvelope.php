<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\CmsVersion;

final class LicenseEnvelope
{
    public static function decode(array $envelope, ?string $publicKey): ?array
    {
        if ($publicKey === null || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            || !is_string($envelope['payload'] ?? null) || !is_string($envelope['signature'] ?? null)) {
            return null;
        }
        $payload = base64_decode($envelope['payload'], true);
        $signature = base64_decode($envelope['signature'], true);
        if ($payload === false || $signature === false || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
            || !sodium_crypto_sign_verify_detached($signature, $payload, $publicKey)) {
            return null;
        }
        $data = json_decode($payload, true, 16);
        return is_array($data) ? $data : null;
    }

    /** Null and an omitted expiry preserve perpetual licences. */
    public static function expiryProblem(array $license, int $now): ?string
    {
        $expiry = $license['expires_at'] ?? null;
        if ($expiry === null) {
            return null;
        }
        if (!is_string($expiry) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})$/D', $expiry)) {
            return 'invalid_expiry';
        }
        try {
            $timestamp = new \DateTimeImmutable($expiry);
            $diagnostics = \DateTimeImmutable::getLastErrors();
            if ($diagnostics && ($diagnostics['warning_count'] || $diagnostics['error_count'])) {
                return 'invalid_expiry';
            }
        } catch (\Exception) {
            return 'invalid_expiry';
        }
        return $timestamp->getTimestamp() <= $now ? 'expired' : null;
    }

    public static function catalogue(
        array $envelope,
        ?string $publicKey,
        string $installation,
        string $currentVersion,
        string $nonce,
        UpdateSignatureService $updates,
    ): ?array {
        $data = self::decode($envelope, $publicKey);
        if ($data === null || ($data['purpose'] ?? null) !== 'update_catalogue'
            || ($data['installation_id'] ?? null) !== $installation
            || ($data['current_version'] ?? null) !== $currentVersion
            || ($data['nonce'] ?? null) !== $nonce) {
            return null;
        }
        if (($data['available'] ?? null) === false) {
            return ['available' => false];
        }
        $version = $data['version'] ?? null;
        $url = $data['download_url'] ?? null;
        $parts = is_string($url) ? parse_url($url) : false;
        $digest = $data['sha256'] ?? null;
        $signature = $data['signature'] ?? null;
        if (($data['available'] ?? null) !== true || !CmsVersion::isValid($version)
            || !CmsVersion::isValid($currentVersion) || CmsVersion::compare($version, $currentVersion) <= 0
            || !is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || preg_match('/[\x00-\x20\x7f\\\\]/', $url)
            || !is_string($digest) || !is_string($signature) || !$updates->verifyHash($digest, $signature)) {
            return null;
        }
        return ['available' => true, 'version' => $version, 'url' => $url, 'sha256' => strtolower($digest), 'signature' => $signature];
    }
}
