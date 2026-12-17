<?php
declare(strict_types=1);

namespace App\Services;

final class HeadlessFormGrant
{
    public const TTL_SECONDS = 600;
    public const MAX_BODY_BYTES = 65536;

    public static function allowsOrigin(mixed $rules, string $slug, string $origin): bool
    {
        if (!is_array($rules) || !is_array($rules[$slug] ?? null) || !in_array($origin, $rules[$slug], true)
            || strlen($origin) > 255 || preg_match('/[\x00-\x20\x7f]/', $origin)) {
            return false;
        }
        $url = parse_url($origin);
        if (!is_array($url) || empty($url['host']) || isset($url['user']) || isset($url['pass'])
            || isset($url['path']) || isset($url['query']) || isset($url['fragment'])) {
            return false;
        }
        return ($url['scheme'] ?? '') === 'https'
            || (($url['scheme'] ?? '') === 'http' && in_array($url['host'], ['localhost', '127.0.0.1', '[::1]'], true));
    }

    public static function allowsPreflight(string $expectedMethod, string $requestMethod, string $headers): bool
    {
        return $requestMethod === $expectedMethod && in_array(strtolower(trim($headers)), ['', 'content-type'], true);
    }

    public static function issue(int $formId, string $origin, string $secret, int $nowMs): string
    {
        $claims = $nowMs . '.' . bin2hex(random_bytes(24));
        return $claims . '.' . self::signature($claims, $formId, $origin, $secret);
    }

    /** @return array{form_t:int,submission_token:string}|null */
    public static function verify(string $grant, int $formId, string $origin, string $secret, int $nowMs): ?array
    {
        if (strlen($grant) !== 127 || !preg_match('/^(\d{13})\.([0-9a-f]{48})\.([0-9a-f]{64})$/D', $grant, $parts)) {
            return null;
        }
        [, $issuedAt, $key, $signature] = $parts;
        $ageMs = $nowMs - (int) $issuedAt;
        if ($ageMs < 0 || $ageMs >= self::TTL_SECONDS * 1000
            || !hash_equals(self::signature($issuedAt . '.' . $key, $formId, $origin, $secret), $signature)) {
            return null;
        }
        return ['form_t' => (int) $issuedAt, 'submission_token' => $key];
    }

    private static function signature(string $claims, int $formId, string $origin, string $secret): string
    {
        return hash_hmac('sha256', "eolo.form.grant.v1\n$formId\n$origin\n$claims", $secret);
    }
}
