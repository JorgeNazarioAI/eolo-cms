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

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Security;

/**
 * Receives Content-Security-Policy violation reports from browsers.
 *
 *   - Browsers POST application/csp-report (legacy) or application/reports+json
 *     to whatever URL is named in the policy's `report-uri` / `report-to`.
 *   - We capture only the fields the dashboard surfaces; nothing PII-sensitive.
 *   - Rate-limited at the IP level so a single client cannot fill the table.
 *   - Public endpoint — no CSRF check (browsers can't send the token).
 */
class CspReportController extends Controller
{
    private const PER_IP_HOURLY_LIMIT = 50;
    private const MAX_BODY_BYTES = 65536;
    private const MAX_REPORTS = 10;
    private const RETENTION_DAYS = 30;

    public function ingest(): void
    {
        http_response_code(204);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return;

        $raw = file_get_contents('php://input', false, null, 0, self::MAX_BODY_BYTES + 1);
        $reports = is_string($raw) ? self::parseReports($raw) : [];
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (!$reports || filter_var($ip, FILTER_VALIDATE_IP) === false) return;

        $ipHash = self::hashIp($ip);
        $ua     = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

        $db = Database::getInstance();
        foreach ($reports as $r) {
            if (!Security::checkRateLimit('csp_' . $ip, self::PER_IP_HOURLY_LIMIT, 3600, false)) break;
            $db->query(
                "INSERT INTO csp_violations
                    (document_uri, blocked_uri, violated_directive,
                     source_file, line_number, column_number,
                     user_agent, ip_hash)
                 VALUES
                    (:doc, :blocked, :directive,
                     :src, :line, :col,
                     :ua, :iph)"
            );
            $db->bind(':doc',       mb_substr(self::textField($r['document-uri'] ?? $r['documentURL'] ?? ''), 0, 500));
            $db->bind(':blocked',   mb_substr(self::textField($r['blocked-uri'] ?? $r['blockedURL'] ?? ''), 0, 500));
            $db->bind(':directive', mb_substr(self::textField($r['violated-directive'] ?? $r['effectiveDirective'] ?? ''), 0, 120));
            $db->bind(':src',       mb_substr(self::textField($r['source-file'] ?? $r['sourceFile'] ?? ''), 0, 500));
            $db->bind(':line',      self::position($r['line-number'] ?? $r['lineNumber'] ?? null));
            $db->bind(':col',       self::position($r['column-number'] ?? $r['columnNumber'] ?? null));
            $db->bind(':ua',        $ua);
            $db->bind(':iph',       $ipHash);
            $db->execute();
        }
    }

    /** @return list<array> */
    public static function parseReports(string $raw): array
    {
        if (strlen($raw) > self::MAX_BODY_BYTES) return [];
        $body = json_decode($raw, true, 16);
        if (!is_array($body)) return [];
        if (is_array($body['csp-report'] ?? null)) return [$body['csp-report']];
        if (!array_is_list($body)) return [];

        $reports = [];
        foreach ($body as $item) {
            if (!is_array($item) || ($item['type'] ?? '') !== 'csp-violation' || !is_array($item['body'] ?? null)) {
                continue;
            }
            $reports[] = $item['body'];
            if (count($reports) === self::MAX_REPORTS) break;
        }
        return $reports;
    }

    /** One indexed, bounded maintenance batch. Run only from the CLI cron. */
    public static function purgeExpiredReports(): int
    {
        $pdo = Database::getInstance()->getPdo();
        return (int) $pdo->exec('DELETE FROM csp_violations WHERE created_at < NOW() - INTERVAL '
            . self::RETENTION_DAYS . ' DAY ORDER BY created_at LIMIT 10000');
    }

    private static function textField(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function position(mixed $value): ?int
    {
        if (!is_int($value) && !is_string($value)) return null;
        $position = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
        return $position === false ? null : $position;
    }

    private static function hashIp(string $ip): string
    {
        return hash('sha256', $ip . '|' . \App\Core\Crypto::keySecret());
    }
}
