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

use App\Core\Database;

/**
 * Auxiliary tracking of active admin sessions.
 *
 * PHP file sessions aren't enumerable from another request, so we mirror
 * a hash of session_id into the user_sessions table on login. The admin
 * dashboard can then list / kill them.
 *
 * "Kill" works because BaseAdminController checks via `isLiveSession()`
 * before honoring the session — once the row is gone or revoked_at is
 * set, the next request from that browser is bounced to /admin/login.
 *
 * Privacy: we never store the raw session id, only sha256(session_id).
 * The IP is hashed too, same pattern as blog_comments.
 */
final class UserSessionsService
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    /** Insert a session row. Called by AuthController right after grantSession. */
    public function register(int $userId, string $sessionId, string $ip, string $userAgent, int $ttl = 43200): void
    {
        $expiresAt = date('Y-m-d H:i:s', time() + max(60, min(172800, $ttl)));
        $this->db->query(
            "INSERT INTO user_sessions
                (user_id, session_token_hash, ip_hash, user_agent, created_at, last_seen_at, expires_at, revoked_at, revoked_reason)
             VALUES
                (:uid, :tok, :iph, :ua, NOW(), NOW(), :expires, NULL, NULL)
             ON DUPLICATE KEY UPDATE last_seen_at = NOW(), expires_at = :expires2"
        );
        $this->db->bind(':uid', $userId);
        $this->db->bind(':tok', self::hashToken($sessionId));
        $this->db->bind(':iph', $this->hashIp($ip));
        $this->db->bind(':ua',  mb_substr($userAgent, 0, 255));
        $this->db->bind(':expires', $expiresAt);
        $this->db->bind(':expires2', $expiresAt);
        if (!$this->db->execute()) throw new \RuntimeException('Session registration failed.');
    }

    /**
     * Bump last_seen_at. Called by BaseAdminController on every admin hit.
     * Returns false if the session is not registered or has been revoked —
     * caller should then destroy the PHP session.
     */
    public function touch(string $sessionId): bool
    {
        $this->db->query(
            "UPDATE user_sessions
                SET last_seen_at = NOW()
              WHERE session_token_hash = :tok AND revoked_at IS NULL
                AND (expires_at IS NULL OR expires_at > NOW())"
        );
        $this->db->bind(':tok', self::hashToken($sessionId));
        $this->db->execute();
        if ($this->db->rowCount() > 0) return true;

        // Missing, revoked, and expired rows all fail closed. In particular,
        // cleanup must never turn a revoked session into a valid one.
        $this->db->query("SELECT revoked_at, expires_at FROM user_sessions WHERE session_token_hash = :tok LIMIT 1");
        $this->db->bind(':tok', self::hashToken($sessionId));
        $row = $this->db->single();
        return (bool) ($row && $row->revoked_at === null
            && ($row->expires_at === null || strtotime((string) $row->expires_at) > time()));
    }

    /** List active sessions for a user, newest activity first. */
    public function listForUser(int $userId): array
    {
        $this->db->query(
            "SELECT id, ip_hash, user_agent, created_at, last_seen_at
               FROM user_sessions
              WHERE user_id = :uid AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at > NOW())
              ORDER BY last_seen_at DESC"
        );
        $this->db->bind(':uid', $userId);
        return $this->db->resultSet() ?: [];
    }

    /** List ALL active sessions across users — SUPER_ADMIN dashboard view. */
    public function listAll(): array
    {
        $this->db->query(
            "SELECT s.id, s.user_id, s.ip_hash, s.user_agent, s.created_at, s.last_seen_at,
                    u.name AS user_name, u.email AS user_email, u.role AS user_role
               FROM user_sessions s
               JOIN users u ON u.id = s.user_id
              WHERE s.revoked_at IS NULL AND (s.expires_at IS NULL OR s.expires_at > NOW())
              ORDER BY s.last_seen_at DESC
              LIMIT 200"
        );
        return $this->db->resultSet() ?: [];
    }

    /** Revoke one session by its row id. */
    public function revoke(int $sessionRowId): bool
    {
        $this->db->query("UPDATE user_sessions SET revoked_at = NOW(), revoked_reason = 'manual' WHERE id = :id AND revoked_at IS NULL");
        $this->db->bind(':id', $sessionRowId);
        return (bool) $this->db->execute();
    }

    public function revokeCurrent(string $sessionId): bool
    {
        $this->db->query("UPDATE user_sessions SET revoked_at = NOW(), revoked_reason = 'logout' WHERE session_token_hash = :tok AND revoked_at IS NULL");
        $this->db->bind(':tok', self::hashToken($sessionId));
        return (bool) $this->db->execute();
    }

    /** Revoke every session of a user except the current one. */
    public function revokeAllForUserExcept(int $userId, string $currentSessionId): int
    {
        $this->db->query(
            "UPDATE user_sessions
                SET revoked_at = NOW(), revoked_reason = 'user_revoke_all'
              WHERE user_id = :uid
                AND revoked_at IS NULL
                AND session_token_hash <> :tok"
        );
        $this->db->bind(':uid', $userId);
        $this->db->bind(':tok', self::hashToken($currentSessionId));
        $this->db->execute();
        return $this->db->rowCount();
    }

    /** GC sessions inactive for $minutes minutes. Call from a cron or login. */
    public function purgeInactive(int $minutes = 120): int
    {
        $this->db->query("UPDATE user_sessions SET revoked_at = COALESCE(revoked_at, NOW()), revoked_reason = COALESCE(revoked_reason, 'expired') WHERE last_seen_at < (NOW() - INTERVAL :m MINUTE) AND revoked_at IS NULL");
        $this->db->bind(':m', $minutes);
        $this->db->execute();
        return $this->db->rowCount();
    }

    // ─── Helpers ──────────────────────────────────────────────────────────

    private static function hashToken(string $sessionId): string
    {
        return hash('sha256', $sessionId);
    }

    private function hashIp(string $ip): string
    {
        return hash('sha256', $ip . '|' . \App\Core\Crypto::keySecret());
    }
}
