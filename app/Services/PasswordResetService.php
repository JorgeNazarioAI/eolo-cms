<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\MailService;
use App\Core\Security;
use App\Models\UserModel;

/** Password reset by expiring, hashed, single-use email tokens. */
final class PasswordResetService
{
    public function __construct(private ?Database $db = null, private ?UserModel $users = null, private ?AuthEventService $events = null)
    {
        $this->db ??= Database::getInstance();
        $this->users ??= new UserModel();
        $this->events ??= new AuthEventService();
    }

    public function request(mixed $emailInput): bool
    {
        $email = is_string($emailInput) ? trim($emailInput) : '';
        if (!is_string($emailInput) || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 254) return false;
        $bucket = 'password_reset_' . hash_hmac('sha256', mb_strtolower($email), \App\Core\Crypto::keySecret());
        if (!Security::checkRateLimit($bucket, 3, 900, false)) return false;
        $user = $this->users->findByEmailAnyStatus($email);
        if (!$user || ($user->status ?? '') !== 'ACTIVE') { $this->events->record(null, 'password_reset_request', 'neutral'); return true; }
        $token = bin2hex(random_bytes(32));
        $pdo = $this->db->getPdo();
        $pdo->prepare('UPDATE password_reset_tokens SET consumed_at = NOW() WHERE user_id = ? AND consumed_at IS NULL')->execute([(int) $user->id]);
        $pdo->prepare('INSERT INTO password_reset_tokens (token_hash,user_id,expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))')->execute([hash('sha256', $token), (int) $user->id]);
        $url = rtrim((string) URLROOT, '/') . '/admin/reset-password?token=' . rawurlencode($token);
        $sent = (new MailService())->send((string) $user->email, 'Recuperación de acceso — ' . SITENAME, '<p>Solicitaste restablecer tu contraseña.</p><p><a href="' . htmlspecialchars($url, ENT_QUOTES) . '">Continuar con la recuperación</a></p><p>El enlace caduca en 30 minutos y no inicia sesión automáticamente.</p>');
        $this->events->record((int) $user->id, 'password_reset_request', $sent ? 'sent' : 'mail_failed');
        return true;
    }

    public function reset(mixed $tokenInput, mixed $passwordInput): bool
    {
        if (!is_string($tokenInput) || !preg_match('/^[a-f0-9]{64}$/', $tokenInput) || !is_string($passwordInput) || strlen($passwordInput) > 4096) return false;
        $pdo = $this->db->getPdo();
        $pdo->beginTransaction();
        try {
            $q = $pdo->prepare('SELECT id,user_id FROM password_reset_tokens WHERE token_hash = ? AND consumed_at IS NULL AND expires_at > NOW() FOR UPDATE');
            $q->execute([hash('sha256', $tokenInput)]);
            $row = $q->fetch(\PDO::FETCH_ASSOC);
            if (!$row) { $pdo->commit(); return false; }
            $user = $this->users->findActiveById((int) $row['user_id']);
            if (!$user || (new PasswordPolicyService())->validate($passwordInput, (string) $user->email)) { $pdo->commit(); return false; }
            $u = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ? AND status = 'ACTIVE'");
            $u->execute([password_hash($passwordInput, PASSWORD_DEFAULT), (int) $row['user_id']]);
            if ($u->rowCount() !== 1) { $pdo->rollBack(); return false; }
            $pdo->prepare('UPDATE password_reset_tokens SET consumed_at = NOW() WHERE id = ? AND consumed_at IS NULL')->execute([(int) $row['id']]);
            $pdo->prepare("UPDATE user_sessions SET revoked_at = COALESCE(revoked_at,NOW()), revoked_reason = COALESCE(revoked_reason,'password_reset') WHERE user_id = ?")->execute([(int) $row['user_id']]);
            $pdo->prepare('UPDATE auth_challenges SET consumed_at = COALESCE(consumed_at,NOW()) WHERE user_id = ? AND consumed_at IS NULL')->execute([(int) $row['user_id']]);
            $pdo->commit();
            $this->events->record((int) $row['user_id'], 'password_reset', 'success');
            return true;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $this->events->record(null, 'password_reset', 'storage_failed');
            return false;
        }
    }
}
