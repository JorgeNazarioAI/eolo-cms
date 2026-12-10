<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Session;
use App\Models\SettingsModel;

/** Single validated source for authentication policy; never delegated to hooks. */
final class LoginSecurityPolicyService
{
    /** MFA/TOTP is intentionally disabled for the current Eolo login flow. */
    public const MFA_ENABLED = false;

    public const DEFAULTS = [
        'idle_timeout' => 1800,
        'absolute_timeout' => 43200,
        'mfa_required_roles' => [],
        'login_ip_limit' => 10,
        'login_account_limit' => 8,
        'login_window' => 900,
        'challenge_ttl' => 300,
        'challenge_attempts' => 5,
    ];

    public function __construct(private ?SettingsModel $settings = null)
    {
        $this->settings ??= new SettingsModel();
    }

    /** @return array<string,mixed> */
    public function get(): array
    {
        $stored = $this->settings->get('security_policy');
        $stored = is_object($stored) ? get_object_vars($stored) : (is_array($stored) ? $stored : []);
        return $this->validate($stored, false)['policy'];
    }

    /** @return array{ok:bool,errors:string[],policy:array<string,mixed>} */
    public function validate(array $input, bool $partial = true): array
    {
        $base = self::DEFAULTS;
        $errors = [];
        $out = $base;
        foreach ($base as $key => $default) {
            if ($partial && !array_key_exists($key, $input)) continue;
            $value = $input[$key] ?? $default;
            if (in_array($key, ['idle_timeout', 'absolute_timeout', 'login_ip_limit', 'login_account_limit', 'login_window', 'challenge_ttl', 'challenge_attempts'], true)) {
                if (!is_int($value) && !(is_string($value) && ctype_digit($value))) { $errors[] = $key; continue; }
                $value = (int) $value;
                $ranges = [
                    'idle_timeout' => [300, 7200], 'absolute_timeout' => [3600, 172800],
                    'login_ip_limit' => [3, 50], 'login_account_limit' => [3, 30],
                    'login_window' => [60, 3600], 'challenge_ttl' => [60, 900], 'challenge_attempts' => [1, 10],
                ];
                [$min, $max] = $ranges[$key];
                if ($value < $min || $value > $max) { $errors[] = $key; continue; }
            } elseif ($key === 'mfa_required_roles') {
                if (!is_array($value)) { $errors[] = $key; continue; }
                // Kept in the persisted shape for compatibility with older
                // policies, but ignored while MFA is disabled.
                $value = [];
            }
            $out[$key] = $value;
        }
        if ($out['absolute_timeout'] < $out['idle_timeout']) $errors[] = 'absolute_timeout';
        return ['ok' => $errors === [], 'errors' => array_values(array_unique($errors)), 'policy' => $out];
    }

    public function save(array $input): bool
    {
        $result = $this->validate($input, true);
        if (!$result['ok']) return false;
        return (bool) $this->settings->set('security_policy', $result['policy']);
    }

    public function roleRequiresMfa(string $role): bool
    {
        return self::MFA_ENABLED && in_array($role, $this->get()['mfa_required_roles'], true);
    }

    public function reauthenticationIsFresh(int $maxAge = 600): bool
    {
        return isset($_SESSION['reauthenticated_at']) && is_int($_SESSION['reauthenticated_at'])
            && $_SESSION['reauthenticated_at'] >= time() - $maxAge;
    }

    public function markReauthenticated(): void
    {
        Session::ensureStarted();
        $_SESSION['reauthenticated_at'] = time();
    }
}
