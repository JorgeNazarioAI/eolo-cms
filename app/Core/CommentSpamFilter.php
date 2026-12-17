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

namespace App\Core;

/**
 * Layered anti-spam filter for blog comments.
 *
 * Six independent checks, ordered by cheapness. Each returns one of:
 *
 *   - ACCEPT          → status 'pending', go to moderation queue
 *   - SOFT_REJECT     → 200 response, silent drop (don't tip off bot)
 *   - HARD_REJECT     → 4xx (CSRF / missing field / over length)
 *   - AUTO_SPAM       → store with status='spam' (visible to admin)
 *
 * Layers in this pipeline:
 *
 *   1. Honeypot field filled                 → SOFT_REJECT
 *   2. Time-trap (< 3 s page load → submit)  → SOFT_REJECT
 *   3. Rate limit per IP-hash                → SOFT_REJECT after 3/min, 30/hr
 *   4. Content length (10–2000 chars)        → HARD_REJECT
 *   5. URL count in content > 2              → AUTO_SPAM
 *   6. Spam keyword blacklist hit            → AUTO_SPAM
 *
 * The rate-limit sliding window is file-based (no Redis in this stack).
 */
final class CommentSpamFilter
{
    public const ACCEPT        = 'accept';
    public const SOFT_REJECT   = 'soft_reject';
    public const HARD_REJECT   = 'hard_reject';
    public const AUTO_SPAM     = 'auto_spam';

    public const MIN_CONTENT_LEN = 10;
    public const MAX_CONTENT_LEN = 2000;
    public const MIN_FORM_AGE_S  = 3;
    public const MAX_URLS        = 2;
    public const RATE_PER_MIN    = 3;
    public const RATE_PER_HOUR   = 30;

    /**
     * Run every layer. Returns a structured verdict.
     *
     * Pipeline order (cheap → expensive):
     *   1. Honeypot          → SOFT_REJECT
     *   2. Time-trap         → SOFT_REJECT
     *   3. Math captcha      → HARD_REJECT (if enabled in settings)
     *   4. Rate limit        → SOFT_REJECT
     *   5. Hard requirements → HARD_REJECT (name/email/length)
     *   6. URL count limit   → AUTO_SPAM
     *   7. Blacklist match   → AUTO_SPAM
     *
     * @param array $payload    name, email, content, honeypot, form_t (ms),
     *                          captcha_ans (if captcha enabled)
     * @param string $ipHash    BlogCommentModel::ipHash($ip)
     * @param array $settings   spam_keywords (string[]), max_urls (int),
     *                          math_captcha_enabled (bool), captcha_expected (int|null)
     * @return array{verdict:string, reason:string, status?:string, http?:int}
     */
    public static function evaluate(array $payload, string $ipHash, array $settings = []): array
    {
        // 1. Honeypot — if the hidden field is set, drop silently.
        $hp = trim((string) ($payload['website'] ?? ''));
        if ($hp !== '') {
            return ['verdict' => self::SOFT_REJECT, 'reason' => 'honeypot'];
        }

        // 2. Time-trap — must be ≥ MIN_FORM_AGE_S between render and submit.
        $formTms = (int) ($payload['form_t'] ?? 0);
        if ($formTms > 0) {
            $ageMs = (int) (microtime(true) * 1000) - $formTms;
            $ageS  = $ageMs / 1000;
            if ($ageS < self::MIN_FORM_AGE_S) {
                return ['verdict' => self::SOFT_REJECT, 'reason' => 'time_trap', 'http' => 200];
            }
        }

        // 3. Math captcha (optional, settings-gated). HARD_REJECT so the human
        // sees the problem and corrects; bot just sees a 422.
        if (!empty($settings['math_captcha_enabled'])) {
            $expected = $settings['captcha_expected'] ?? null;
            $answer   = trim((string) ($payload['captcha_ans'] ?? ''));
            if ($expected === null || $answer === '' || (int) $answer !== (int) $expected) {
                return ['verdict' => self::HARD_REJECT, 'reason' => 'captcha_failed', 'http' => 422];
            }
        }

        // 4. Rate limit by IP hash (sliding window via file).
        if (!self::passesRateLimit($ipHash)) {
            return ['verdict' => self::SOFT_REJECT, 'reason' => 'rate_limit'];
        }

        // 5. Hard requirements — name and content.
        $name    = trim((string) ($payload['author_name'] ?? ''));
        $content = trim((string) ($payload['content']     ?? ''));
        if ($name === '') {
            return ['verdict' => self::HARD_REJECT, 'reason' => 'missing_name', 'http' => 422];
        }
        $contentLen = mb_strlen($content);
        if ($contentLen < self::MIN_CONTENT_LEN) {
            return ['verdict' => self::HARD_REJECT, 'reason' => 'content_too_short', 'http' => 422];
        }
        if ($contentLen > self::MAX_CONTENT_LEN) {
            return ['verdict' => self::HARD_REJECT, 'reason' => 'content_too_long', 'http' => 422];
        }

        // Email obligatorio + validación (Q2: obligatorio pero NO mostrado).
        $email = trim((string) ($payload['author_email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['verdict' => self::HARD_REJECT, 'reason' => 'invalid_email', 'http' => 422];
        }

        // 6. URL count limit — now configurable via settings.
        //    -1 = sin límite (skip check); 0 = sin enlaces; ≥1 = hasta N enlaces
        $maxUrls = isset($settings['max_urls']) ? (int) $settings['max_urls'] : self::MAX_URLS;
        if ($maxUrls !== -1) {
            $urlCount = preg_match_all('#https?://#i', $content);
            if ($urlCount > $maxUrls) {
                return ['verdict' => self::AUTO_SPAM, 'reason' => 'too_many_urls', 'status' => 'spam'];
            }
        }

        // 7. Spam keyword blacklist (configurable). Lowercase substring match.
        $blacklist = $settings['spam_keywords'] ?? [];
        if ($blacklist) {
            $haystack = mb_strtolower($content . ' ' . $name);
            foreach ($blacklist as $needle) {
                $n = mb_strtolower(trim((string) $needle));
                if ($n !== '' && mb_strpos($haystack, $n) !== false) {
                    return ['verdict' => self::AUTO_SPAM, 'reason' => 'blacklist:' . $n, 'status' => 'spam'];
                }
            }
        }

        return ['verdict' => self::ACCEPT, 'reason' => 'pass', 'status' => 'pending'];
    }

    /**
     * Generate a math challenge stored in $_SESSION. Returns the operands +
     * operator for the view. Uses addition AND subtraction so the pattern
     * isn't predictable. Operands kept ≤ 9 so humans never mis-add.
     *
     * @return array{op1:int, op2:int, operator:string, expected:int}
     */
    public static function generateCaptcha(): array
    {
        $a = random_int(1, 9);
        $b = random_int(1, 9);
        // 50/50 add vs subtract. For subtract: order operands so result ≥ 0.
        if (random_int(0, 1) === 0) {
            $challenge = ['op1' => $a, 'op2' => $b, 'operator' => '+', 'expected' => $a + $b];
        } else {
            if ($b > $a) { [$a, $b] = [$b, $a]; }
            $challenge = ['op1' => $a, 'op2' => $b, 'operator' => '−', 'expected' => $a - $b];
        }
        \App\Core\Session::ensureStarted();
        $_SESSION['comment_captcha'] = $challenge;
        return $challenge;
    }

    /** Read the currently-stored expected answer, or null if absent/expired. */
    public static function expectedCaptchaAnswer(): ?int
    {
        \App\Core\Session::ensureStarted();
        $c = $_SESSION['comment_captcha'] ?? null;
        return is_array($c) && isset($c['expected']) ? (int) $c['expected'] : null;
    }

    /**
     * Sliding-window rate limit. State lives in storage/cache/rate-comments/
     * keyed by ipHash. Format: one timestamp (epoch) per line, oldest pruned.
     */
    public static function passesRateLimit(string $ipHash): bool
    {
        if ($ipHash === '') return true;
        $dir = (defined('EOLO_RUNTIME_STORAGE') ? EOLO_RUNTIME_STORAGE : APPROOT . '/storage') . '/cache/rate-comments';
        if (!is_dir($dir)) @mkdir($dir, 0775, true);

        $path = $dir . '/' . substr($ipHash, 0, 24) . '.txt';
        $now  = time();
        $hourCut = $now - 3600;
        $minCut  = $now - 60;

        $existing = is_file($path) ? @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
        if (!is_array($existing)) $existing = [];
        $existing = array_values(array_filter($existing, fn ($t) => (int) $t > $hourCut));

        $inLastMin = count(array_filter($existing, fn ($t) => (int) $t > $minCut));
        if ($inLastMin >= self::RATE_PER_MIN)  return false;
        if (count($existing) >= self::RATE_PER_HOUR) return false;

        $existing[] = (string) $now;
        @file_put_contents($path, implode("\n", $existing), LOCK_EX);
        return true;
    }

    /** Test seam — clear the rate-limit bucket for a hash. */
    public static function resetRateLimit(string $ipHash): void
    {
        $path = (defined('EOLO_RUNTIME_STORAGE') ? EOLO_RUNTIME_STORAGE : APPROOT . '/storage') . '/cache/rate-comments/' . substr($ipHash, 0, 24) . '.txt';
        if (is_file($path)) @unlink($path);
    }
}
