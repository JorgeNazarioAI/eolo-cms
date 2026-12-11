<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Security;
use App\Core\Session;
use App\Models\UserModel;

/** Password authentication and the only complete-session grant point. */
final class AuthenticationService
{
    private const DUMMY_HASH = '$2y$12$eGf6F1aKspFwEPi/DE2p7unbvcchMwpXEVGm5E0c/QanvH0iZdkdG';

    public function __construct(
        private ?UserModel $users = null,
        private ?LoginSecurityPolicyService $policy = null,
        private ?AuthEventService $events = null,
    ) {
        $this->users ??= new UserModel();
        $this->policy ??= new LoginSecurityPolicyService();
        $this->events ??= new AuthEventService();
    }

    /** @return array{status:string,user:?object,email:string} */
    public function authenticate(mixed $emailInput, mixed $passwordInput): array
    {
        $email = is_string($emailInput) ? trim($emailInput) : '';
        $password = is_string($passwordInput) ? $passwordInput : '';
        $p = $this->policy->get();
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $secret = \App\Core\Crypto::keySecret();
        $ipBucket = 'login_ip_' . hash_hmac('sha256', $ip, $secret);
        if (!Security::checkRateLimit($ipBucket, $p['login_ip_limit'], $p['login_window'], false)) {
            return ['status' => 'rate_limited', 'user' => null, 'email' => $email];
        }
        if (!is_string($emailInput) || !is_string($passwordInput) || $email === '' || mb_strlen($email) > 254 || mb_strlen($password) > 4096 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->events->record(null, 'login', 'invalid_input');
            return ['status' => 'invalid', 'user' => null, 'email' => $email];
        }

        // Scope the account budget to the source so someone else cannot lock it globally.
        $identityBucket = 'login_identity_' . hash_hmac('sha256', $ip . "\0" . mb_strtolower($email), $secret);
        if (!Security::checkRateLimit($identityBucket, $p['login_account_limit'], $p['login_window'], false)) {
            $this->events->record(null, 'login', 'rate_limited');
            return ['status' => 'rate_limited', 'user' => null, 'email' => $email];
        }

        $user = $this->users->findByEmailAnyStatus($email);
        $valid = $user && ($user->status ?? '') === 'ACTIVE' && is_string($user->password_hash ?? null)
            ? $this->users->checkPassword($password, $user->password_hash) : $this->dummyVerify($password);
        if (!$valid || !$user || ($user->status ?? '') !== 'ACTIVE') {
            $this->events->record($user ? (int) $user->id : null, 'login', 'denied');
            return ['status' => 'invalid', 'user' => null, 'email' => $email];
        }

        Security::clearRateLimit($identityBucket);
        $this->events->record((int) $user->id, 'password_verified', 'success');
        $this->grantFullSession($user);
        return ['status' => 'success', 'user' => $user, 'email' => $email];
    }

    /** Rotate and register the complete password-authenticated session. */
    public function grantFullSession(object $user): void
    {
        if (($user->status ?? '') !== 'ACTIVE' || !in_array((string) ($user->role ?? ''), ['SUPER_ADMIN', 'CLIENT_ADMIN', 'EDITOR', 'VIEWER'], true)) {
            throw new \RuntimeException('User is not eligible for an admin session.');
        }
        Session::ensureStarted();
        // regenerate_id() requires an active session; if headers were already
        // sent, ensureStarted() fails closed and this would only emit a warning.
        if (!Session::ensureStarted()) {
            throw new \RuntimeException('No se pudo iniciar la sesión: las cabeceras ya fueron enviadas.');
        }
        session_regenerate_id(true);
        $_SESSION = ['csrf_token' => bin2hex(random_bytes(32)), 'login_time' => time(), 'last_activity_at' => time(), 'reauthenticated_at' => time()];
        $_SESSION['user_id'] = (int) $user->id;
        $_SESSION['user_email'] = (string) $user->email;
        $_SESSION['user_name'] = (string) $user->name;
        $_SESSION['user_role'] = (string) $user->role;
        $_SESSION['user_lang'] = !empty($user->language) ? $user->language : \App\Core\LanguageService::resolveDefault();
        try {
            (new UserSessionsService())->register((int) $user->id, session_id(), (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), $this->policy->get()['absolute_timeout']);
        } catch (\Throwable $e) {
            $_SESSION = [];
            session_destroy();
            $this->events->record((int) $user->id, 'login', 'session_storage_failed');
            throw new \RuntimeException('No se pudo registrar la sesión.', 0, $e);
        }
        (new \App\Models\AuditModel())->log((int) $user->id, 'LOGIN', 'users', (int) $user->id);
        $this->events->record((int) $user->id, 'login', 'success');
        try { \App\Core\Apps\HookManager::instance()->doAction('user.login', $user); } catch (\Throwable $e) { app_log('[hooks] user.login failed: ' . $e->getMessage()); }
    }

    public function verifyReauthentication(object $user, mixed $password): bool
    {
        if (!is_string($password) || strlen($password) > 4096 || !is_string($user->password_hash ?? null)) return false;
        $ok = password_verify($password, $user->password_hash);
        if ($ok) $this->policy->markReauthenticated();
        return $ok;
    }

    private function dummyVerify(string $password): bool
    {
        password_verify($password, self::DUMMY_HASH);
        return false;
    }
}
