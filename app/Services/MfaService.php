<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Session;
use App\Models\UserModel;
use OTPHP\TOTP;

/** Core MFA service. It owns enrollment, challenge binding and replay control. */
final class MfaService
{
    private const SESSION_TOKEN = 'auth_challenge_token';
    private const SESSION_SECRET = 'auth_enrollment_secret';

    public function __construct(private ?Database $db = null, private ?LoginSecurityPolicyService $policy = null, private ?UserModel $users = null)
    {
        $this->db ??= Database::getInstance();
        $this->policy ??= new LoginSecurityPolicyService();
        $this->users ??= new UserModel();
    }

    /** @return array{token:string,uri:string} */
    public function beginEnrollment(object $user): array
    {
        Session::ensureStarted();
        $totp = TOTP::generate()->withLabel((string) $user->email)->withIssuer((string) (defined('SITENAME') ? SITENAME : 'Eolo Web CMS'))->withDigits(6);
        $_SESSION[self::SESSION_SECRET] = Crypto::encrypt($totp->getSecret());
        $token = $this->createChallenge((int) $user->id, 'enroll');
        return ['token' => $token, 'uri' => $totp->getProvisioningUri()];
    }

    /** Start a challenge without placing identity or role in the PHP session. */
    public function beginChallenge(object $user): string
    {
        return $this->createChallenge((int) $user->id, 'mfa');
    }

    /** @return object|false */
    public function pending(): object|false
    {
        Session::ensureStarted();
        $token = $_SESSION[self::SESSION_TOKEN] ?? null;
        if (!is_string($token) || $token === '') return false;
        $stmt = $this->db->getPdo()->prepare('SELECT * FROM auth_challenges WHERE token_hash = ? AND session_binding_hash = ? AND consumed_at IS NULL AND expires_at > NOW() LIMIT 1');
        $stmt->execute([$this->hash($token), $this->sessionHash()]);
        return $stmt->fetch(\PDO::FETCH_OBJ) ?: false;
    }

    /** @return array{ok:bool,reason:string,user:?object,recovery:bool} */
    public function verifyPending(mixed $code): array
    {
        $row = $this->pending();
        if (!$row || !is_string($code) || strlen($code) > 128) return ['ok' => false, 'reason' => 'invalid', 'user' => null, 'recovery' => false];
        $max = $this->policy->get()['challenge_attempts'];
        $claim = $this->db->getPdo()->prepare('UPDATE auth_challenges SET attempts = attempts + 1 WHERE id = ? AND consumed_at IS NULL AND expires_at > NOW() AND attempts < ?');
        $claim->execute([(int) $row->id, $max]);
        if ($claim->rowCount() !== 1) return ['ok' => false, 'reason' => 'exhausted', 'user' => null, 'recovery' => false];

        $user = $this->users->findActiveById((int) $row->user_id);
        if (!$user) return ['ok' => false, 'reason' => 'invalid', 'user' => null, 'recovery' => false];
        $isRecovery = $row->purpose !== 'enroll' && !preg_match('/^\d{6}$/', $code);
        if ($row->purpose === 'enroll' && !preg_match('/^\d{6}$/', $code)) return ['ok' => false, 'reason' => 'invalid', 'user' => null, 'recovery' => false];
        $valid = $isRecovery ? $this->consumeRecoveryCode((int) $user->id, $code) : $this->verifyTotp((int) $user->id, $code, $row->purpose === 'enroll');
        if (!$valid) return ['ok' => false, 'reason' => 'invalid', 'user' => null, 'recovery' => $isRecovery];

        $done = $this->db->getPdo()->prepare('UPDATE auth_challenges SET consumed_at = NOW() WHERE id = ? AND consumed_at IS NULL');
        $done->execute([(int) $row->id]);
        if ($done->rowCount() !== 1) return ['ok' => false, 'reason' => 'replayed', 'user' => null, 'recovery' => $isRecovery];
        return ['ok' => true, 'reason' => 'ok', 'user' => $user, 'recovery' => $isRecovery];
    }

    /** Confirm a pending enrollment and return fresh recovery codes exactly once. */
    public function confirmEnrollment(object $user, string $secret): array
    {
        $pdo = $this->db->getPdo();
        $pdo->beginTransaction();
        try {
            $cipher = Crypto::encrypt($secret);
            $stmt = $pdo->prepare('INSERT INTO user_mfa (user_id, secret_ciphertext, enabled_at, last_used_step) VALUES (?, ?, NOW(), NULL) ON DUPLICATE KEY UPDATE secret_ciphertext = VALUES(secret_ciphertext), enabled_at = NOW(), last_used_step = NULL');
            $stmt->execute([(int) $user->id, $cipher]);
            $pdo->prepare('DELETE FROM user_recovery_codes WHERE user_id = ?')->execute([(int) $user->id]);
            $codes = [];
            $insert = $pdo->prepare('INSERT INTO user_recovery_codes (user_id, code_hash) VALUES (?, ?)');
            for ($i = 0; $i < 10; $i++) {
                $code = strtoupper(bin2hex(random_bytes(5)));
                $codes[] = $code;
                $insert->execute([(int) $user->id, password_hash($code, PASSWORD_DEFAULT)]);
            }
            $pdo->commit();
            unset($_SESSION[self::SESSION_SECRET]);
            return $codes;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public function pendingEnrollmentSecret(): ?string
    {
        Session::ensureStarted();
        $cipher = $_SESSION[self::SESSION_SECRET] ?? null;
        if (!is_string($cipher) || $cipher === '') return null;
        return Crypto::decrypt($cipher);
    }

    private function createChallenge(int $userId, string $purpose): string
    {
        Session::ensureStarted();
        $token = bin2hex(random_bytes(32));
        $ttl = $this->policy->get()['challenge_ttl'];
        $expiresAt = date('Y-m-d H:i:s', time() + $ttl);
        $stmt = $this->db->getPdo()->prepare('INSERT INTO auth_challenges (token_hash,user_id,session_binding_hash,purpose,expires_at) VALUES (?,?,?,?,?)');
        $stmt->execute([$this->hash($token), $userId, $this->sessionHash(), $purpose, $expiresAt]);
        $_SESSION[self::SESSION_TOKEN] = $token;
        $_SESSION['auth_challenge_purpose'] = $purpose;
        return $token;
    }

    private function verifyTotp(int $userId, string $code, bool $enrollment): bool
    {
        $secret = $enrollment ? $this->pendingEnrollmentSecret() : $this->secretFor($userId);
        if (!is_string($secret) || $secret === '') return false;
        $totp = TOTP::createFromSecret($secret)->withDigits(6);
        $now = time();
        $matchedStep = null;
        foreach ([-30, 0, 30] as $offset) {
            if (hash_equals($totp->at($now + $offset), $code)) { $matchedStep = intdiv($now + $offset, 30); break; }
        }
        if ($matchedStep === null) return false;
        if ($enrollment) return true;
        $stmt = $this->db->getPdo()->prepare('UPDATE user_mfa SET last_used_step = ? WHERE user_id = ? AND enabled_at IS NOT NULL AND (last_used_step IS NULL OR last_used_step < ?)');
        $stmt->execute([$matchedStep, $userId, $matchedStep]);
        return $stmt->rowCount() === 1;
    }

    private function consumeRecoveryCode(int $userId, string $code): bool
    {
        if (!preg_match('/^[A-Fa-f0-9]{10}$/', $code)) return false;
        $pdo = $this->db->getPdo();
        $pdo->beginTransaction();
        try {
            $q = $pdo->prepare('SELECT id, code_hash FROM user_recovery_codes WHERE user_id = ? AND consumed_at IS NULL FOR UPDATE');
            $q->execute([$userId]);
            foreach ($q->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                if (password_verify(strtoupper($code), $row['code_hash'])) {
                    $u = $pdo->prepare('UPDATE user_recovery_codes SET consumed_at = NOW() WHERE id = ? AND consumed_at IS NULL');
                    $u->execute([(int) $row['id']]);
                    $ok = $u->rowCount() === 1;
                    $pdo->commit();
                    return $ok;
                }
            }
            $pdo->commit();
            return false;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            return false;
        }
    }

    private function secretFor(int $userId): ?string
    {
        $q = $this->db->getPdo()->prepare('SELECT secret_ciphertext FROM user_mfa WHERE user_id = ? AND enabled_at IS NOT NULL LIMIT 1');
        $q->execute([$userId]);
        $cipher = $q->fetchColumn();
        return is_string($cipher) ? Crypto::decrypt($cipher) : null;
    }

    private function sessionHash(): string { return $this->hash(session_id()); }
    private function hash(string $value): string { return hash('sha256', $value); }
}
