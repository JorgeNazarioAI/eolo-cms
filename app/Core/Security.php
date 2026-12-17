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

class Security
{
    /**
     * Generate CSRF Token. Delegates the session lifecycle (lazy start,
     * cookie params) to Session — see App\Core\Session.
     */
    public static function csrfToken()
    {
        return Session::csrfToken();
    }

    /**
     * Verify CSRF Token (constant-time). Session::ensureStarted() runs first
     * so this works even on a request that never touched $_SESSION yet.
     */
    public static function verifyCsrf($token)
    {
        Session::ensureStarted();
        if (!isset($_SESSION['csrf_token']) || !is_string($token) || $token === '') {
            app_log("CSRF verification failed (missing token).");
            return false;
        }
        if (!hash_equals($_SESSION['csrf_token'], $token)) {
            app_log("CSRF verification failed (mismatch).", [
                'uri' => $_SERVER['REQUEST_URI'] ?? '',
                'method' => $_SERVER['REQUEST_METHOD'] ?? '',
            ]);
            return false;
        }
        return true;
    }

    /**
     * Hash Password
     */
    public static function hashPassword($password)
    {
        return password_hash($password, PASSWORD_BCRYPT);
    }

    /**
     * Verify Password
     */
    public static function verifyPassword($password, $hash)
    {
        return password_verify($password, $hash);
    }

    /**
     * Rate limit a bucket.
     *
     * Persists hits in the `rate_limits` MySQL table (run
     * database/migrate_rate_limits.php once). Each call:
     *   1. Garbage-collects expired hits for this bucket
     *   2. Counts remaining hits inside the window
     *   3. If under the limit, records the new hit and returns true
     *   4. Else returns false (no new hit recorded)
     *
     * Truncates bucket keys longer than 120 bytes to fit the column.
     * On DB error the caller chooses the failure posture. Public endpoints
     * keep the legacy fail-open behaviour (availability), while authentication
     * passes false so a storage outage cannot silently disable the control.
     *
     * Optional opportunistic global GC runs ~1% of the time to keep the
     * table from growing unbounded across cold buckets.
     */
    public static function checkRateLimit($key, $limit = 5, $window = 300, bool $failOpen = true)
    {
        $bucket = substr((string) $key, 0, 120);
        $now    = time();
        $cutoff = $now - (int) $window;
        $ownsTransaction = false;

        try {
            $db = Database::getInstance();

            // The upsert takes an exclusive row lock even for an existing
            // bucket. INSERT IGNORE followed by FOR UPDATE can deadlock when
            // concurrent callers holding shared locks try to upgrade.
            $pdo = $db->getPdo();
            $pdo->beginTransaction();
            $ownsTransaction = true;

            $lock = $pdo->prepare('INSERT INTO rate_limit_buckets (bucket, updated_at) VALUES (?, NOW())
                ON DUPLICATE KEY UPDATE updated_at = NOW()');
            $lock->execute([$bucket]);

            // 1. Drop expired hits for this bucket (scoped, uses idx_rl_bucket_time)
            $db->query("DELETE FROM rate_limits WHERE bucket = :b AND hit_at < :cutoff");
            $db->bind(':b', $bucket);
            $db->bind(':cutoff', $cutoff);
            if (!$db->execute()) throw new \RuntimeException('Rate-limit cleanup failed.');

            // 2. Count active hits in the window
            $countHits = $pdo->prepare('SELECT COUNT(*) FROM rate_limits WHERE bucket = ?');
            $countHits->execute([$bucket]);
            $count = (int) $countHits->fetchColumn();

            if ($count >= (int) $limit) {
                $pdo->rollBack();
                return false;
            }

            // 3. Record this hit
            $db->query("INSERT INTO rate_limits (bucket, hit_at) VALUES (:b, :t)");
            $db->bind(':b', $bucket);
            $db->bind(':t', $now);
            if (!$db->execute()) throw new \RuntimeException('Rate-limit hit could not be stored.');
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            app_log('Rate limiter error: ' . $e->getMessage(), [
                'bucket' => $bucket,
                'fail_open' => $failOpen,
            ]);
            return $failOpen;
        }

        // Maintenance must not turn a successfully recorded hit into a denial.
        if (mt_rand(0, 99) === 0) {
            try {
                $pdo->prepare('DELETE FROM rate_limits WHERE hit_at < ?')->execute([$now - 86400]);
            } catch (\Throwable $e) {
                app_log('Rate limiter cleanup error: ' . $e->getMessage());
            }
        }
        return true;
    }

    /**
     * Snapshot of the rate-limit state for a bucket.
     * Returns ['hits' => int, 'limit' => int, 'remaining' => int, 'reset_in' => int|null]
     * where reset_in is the seconds until the oldest hit in the window expires.
     */
    public static function rateLimitStatus($key, $limit = 5, $window = 300)
    {
        $bucket = substr((string) $key, 0, 120);
        $now    = time();
        $cutoff = $now - (int) $window;

        try {
            $db = Database::getInstance();
            $db->query("SELECT hit_at FROM rate_limits WHERE bucket = :b AND hit_at >= :c ORDER BY hit_at ASC");
            $db->bind(':b', $bucket);
            $db->bind(':c', $cutoff);
            $rows = $db->resultSet() ?: [];

            $hits = count($rows);
            $oldest = $hits ? (int) $rows[0]->hit_at : null;
            return [
                'hits'      => $hits,
                'limit'     => (int) $limit,
                'remaining' => max(0, (int) $limit - $hits),
                'reset_in'  => $oldest === null ? null : max(0, $oldest + (int) $window - $now),
            ];
        } catch (\Throwable $e) {
            app_log('rateLimitStatus error: ' . $e->getMessage(), ['bucket' => $bucket]);
            return ['hits' => 0, 'limit' => (int) $limit, 'remaining' => (int) $limit, 'reset_in' => null];
        }
    }

    /**
     * Wipe all hits for a bucket. Useful after a successful login or a
     * successful 2FA challenge so a legitimate user isn't punished by their
     * earlier failed attempts.
     */
    public static function clearRateLimit($key): bool
    {
        $bucket = substr((string) $key, 0, 120);
        try {
            $db = Database::getInstance();
            $db->query("DELETE FROM rate_limits WHERE bucket = :b");
            $db->bind(':b', $bucket);
            return (bool) $db->execute();
        } catch (\Throwable $e) {
            app_log('clearRateLimit error: ' . $e->getMessage(), ['bucket' => $bucket]);
            return false;
        }
    }

    /**
     * Security Headers + Content-Security-Policy.
     *
     * CSP design:
     *   - script-src and style-src REQUIRE a matching nonce (no 'unsafe-inline').
     *     Every <script>/<style> block emitted by the app gets nonce="..." via
     *     csp_nonce(). External scripts/styles use the host-source whitelist.
     *   - Inline event handlers are blocked. Style attributes remain supported
     *     for block styling and editor controls.
     */
    public static function sendHeaders()
    {
        $nonce = csp_nonce();

        header("X-Frame-Options: SAMEORIGIN");
        header("X-Content-Type-Options: nosniff");
        header("Referrer-Policy: strict-origin-when-cross-origin");
        header("Permissions-Policy: camera=(), microphone=(), geolocation=()");

        // HSTS only makes sense once we know the visitor actually arrived over
        // HTTPS — sending it over plain HTTP is a no-op per spec but still
        // misleading. Starting at a low max-age (5 min) so a misconfigured
        // cert or a temporary HTTP fallback doesn't lock visitors out of the
        // site for a long window while this is being verified in production.
        // Raise gradually once confirmed stable; add includeSubDomains/preload
        // only with explicit sign-off, since preload is effectively irreversible.
        if (Session::requestIsHttps()) {
            header('Strict-Transport-Security: max-age=' . self::hstsMaxAge());
        }

        $directives = [
            "default-src 'self'",
            // Inline <script>/<style> blocks must carry our nonce
            "script-src 'self' 'nonce-$nonce' https://www.googletagmanager.com/gtag/ https://connect.facebook.net/ https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js",
            "style-src 'self' 'nonce-$nonce' https://fonts.googleapis.com",
            "script-src-attr 'none'",
            "style-src-attr 'unsafe-inline'",
            "img-src 'self' data: blob: https://images.unsplash.com https://www.gravatar.com https://www.facebook.com",
            // Local Hero background videos served from /uploads (same-origin).
            "media-src 'self' blob:",
            "font-src 'self' https://fonts.gstatic.com",
            "frame-src 'self' https://www.youtube.com https://www.youtube-nocookie.com https://player.vimeo.com",
            "connect-src 'self' https://www.google-analytics.com https://stats.g.doubleclick.net https://region1.google-analytics.com",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
            // Browsers POST a JSON beacon to this URL on any CSP violation.
            // The endpoint (CspReportController) rate-limits per-IP and
            // persists into csp_violations for the security dashboard.
            "report-uri " . (defined('URLROOT') ? URLROOT : '') . "/csp-report",
        ];
        header("Content-Security-Policy: " . implode('; ', $directives));
    }

    public static function hstsMaxAge(): int
    {
        $configured = defined('CMS_HSTS_MAX_AGE') ? CMS_HSTS_MAX_AGE : 300;
        $seconds = filter_var($configured, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => 63072000],
        ]);
        return $seconds === false ? 300 : $seconds;
    }
}
