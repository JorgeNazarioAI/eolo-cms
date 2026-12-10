<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Crypto;
use App\Core\Database;

/** Security telemetry with a deliberately narrow, secret-free payload. */
final class AuthEventService
{
    public function __construct(private ?Database $db = null)
    {
        $this->db ??= Database::getInstance();
    }

    public function record(?int $userId, string $event, string $outcome): void
    {
        try {
            $pdo = $this->db->getPdo();
            $stmt = $pdo->prepare('INSERT INTO auth_events (user_id,event,outcome,ip_hmac,user_agent,request_id) VALUES (?,?,?,?,?,?)');
            $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
            $ua = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
            $requestId = isset($_SERVER['HTTP_X_REQUEST_ID']) && is_string($_SERVER['HTTP_X_REQUEST_ID'])
                ? mb_substr($_SERVER['HTTP_X_REQUEST_ID'], 0, 36) : null;
            $stmt->execute([$userId, mb_substr($event, 0, 64), mb_substr($outcome, 0, 24), hash_hmac('sha256', $ip, Crypto::keySecret()), $ua, $requestId]);
        } catch (\Throwable $e) {
            app_log('[auth] event storage failed: ' . $e->getMessage());
        }
    }
}
