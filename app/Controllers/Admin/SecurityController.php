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
namespace App\Controllers\Admin;

use App\Services\IntegrityService;
use App\Services\SecurityAuditService;
use App\Services\PasswordPolicyService;
use App\Services\UserSessionsService;
use App\Models\SettingsModel;
use App\Core\Database;

class SecurityController extends BaseAdminController
{
    private const LAST_SCAN_FILE = '/storage/security/last-scan.json';

    private $integrityService;
    private SecurityAuditService $audit;
    private UserSessionsService  $sessions;
    private SettingsModel        $settings;

    public function __construct()
    {
        parent::__construct();
        $this->integrityService = new IntegrityService();
        $this->audit            = new SecurityAuditService();
        $this->sessions         = new UserSessionsService();
        $this->settings         = new SettingsModel();
        $this->requireRole('CLIENT_ADMIN');
    }

    // ─── Dashboard ─────────────────────────────────────────────────────────

    public function index()
    {
        $composer = $this->audit->readComposerAudit();
        $https    = $this->audit->checkHttps();
        $fsAudit  = $this->settings->get('security_filesystem_diagnostic');
        $loginStats = $this->failedLoginStats();
        $cspStats   = $this->cspStats();
        $policy   = $this->settings->get('security_policy');
        $policyArr = is_object($policy) ? json_decode((string) json_encode($policy), true) : (is_array($policy) ? $policy : []);
        // Signed-manifest check (Fase D) — independent of the client-writable
        // local baseline above. ~0.2s for the protected-core file set
        // (measured), cheap enough to run on every dashboard view per the
        // plan's trigger list (login / security view / update).
        $signedManifest = $this->integrityService->verifySignedManifest();

        $this->twig('admin/security/index', $this->adminLayoutData([
            'active_key'      => 'security',
            'title'           => 'Security Dashboard',
            'has_baseline'    => file_exists(APPROOT . '/storage/security/baseline.json'),
            'is_super_admin'  => ($_SESSION['user_role'] ?? '') === 'SUPER_ADMIN',
            'mode'            => $this->integrityService->getMode(),
            'composer'        => $composer,
            'https_check'     => $https,
            'fs_audit'        => $fsAudit,
            'login_stats'     => $loginStats,
            'csp_stats'       => $cspStats,
            'active_sessions' => $this->sessions->listAll(),
            'signed_manifest' => $signedManifest,
            'password_policy'=> (new PasswordPolicyService($this->settings))->describe(),
            'policy'         => $policyArr,
        ]));
    }

    public function checkFilesystem(): void
    {
        $this->requirePost();
        $result = $this->audit->auditFilesystem();
        $saved = $this->settings->set('security_filesystem_diagnostic', [
            'checked_at' => gmdate(DATE_ATOM),
            'ok' => $result['ok'],
            'checks' => $result['checks'],
        ]);
        header('Location: ' . URLROOT . '/admin/security' . ($saved ? '' : '?filesystem_error=1') . '#filesystem-diagnostic', true, 303);
        exit;
    }

    // ─── Integrity (existing) ──────────────────────────────────────────────

    public function setBaseline()
    {
        $this->requirePost();
        $this->requireRole('SUPER_ADMIN');
        $count = $this->integrityService->setBaseline();
        $this->auditModel->log($_SESSION['user_id'], 'SET_BASELINE', 'security', null, ['file_count' => $count]);
        header('Location: ' . URLROOT . '/admin/security?baseline_set=1');
        exit;
    }

    public function runScan()
    {
        $this->requirePost();
        $results = $this->integrityService->runScan();
        $scannedAt = date('Y-m-d H:i:s');

        $snapshot = [
            'scanned_at' => $scannedAt,
            'mode'       => $this->integrityService->getMode(),
            'results'    => $results,
            'summary'    => self::summarize($results),
        ];
        $saved = @file_put_contents(
            APPROOT . self::LAST_SCAN_FILE,
            (string) json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );
        if ($saved === false) {
            header('Location: ' . URLROOT . '/admin/security?scan_error=1', true, 303);
            exit;
        }

        $this->auditModel->log($_SESSION['user_id'], 'RUN_SCAN', 'security', null, $snapshot['summary']);
        header('Location: ' . URLROOT . '/admin/security/report', true, 303);
        exit;
    }

    public function report()
    {
        $snapshot = $this->loadLastScan();
        if (!$snapshot) {
            http_response_code(404);
            return;
        }
        $this->twig('admin/security/report', $this->adminLayoutData([
            'active_key' => 'security',
            'title'      => 'Resultado de Escaneo',
            'results'    => $snapshot['results'],
            'scanned_at' => $snapshot['scanned_at'],
            'mode'       => $snapshot['mode'],
            'summary'    => $snapshot['summary'],
            'can_export' => true,
        ]));
    }

    public function downloadJson()
    {
        $snapshot = $this->loadLastScan();
        if (!$snapshot) { http_response_code(404); die('No hay un escaneo previo.'); }
        $this->auditModel->log($_SESSION['user_id'], 'EXPORT_SCAN_JSON', 'security');

        $filename = 'eolo-integrity-scan-' . date('Ymd-His') . '.json';
        $body = (string) json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($body));
        echo $body; exit;
    }

    public function downloadMarkdown()
    {
        $snapshot = $this->loadLastScan();
        if (!$snapshot) { http_response_code(404); die('No hay un escaneo previo.'); }
        $this->auditModel->log($_SESSION['user_id'], 'EXPORT_SCAN_MD', 'security');

        $filename = 'eolo-integrity-scan-' . date('Ymd-His') . '.md';
        $body = self::renderMarkdown($snapshot);
        header('Content-Type: text/markdown; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($body));
        echo $body; exit;
    }

    // ─── Session management ────────────────────────────────────────────────

    public function killSession($id)
    {
        $this->requirePost();
        $this->requireRole('CLIENT_ADMIN');
        $ok = $this->sessions->revoke((int) $id);
        $this->auditModel->log($_SESSION['user_id'], 'KILL_SESSION', 'user_sessions', (int) $id, ['ok' => $ok]);
        header('Location: ' . URLROOT . '/admin/security?session_killed=1');
        exit;
    }

    public function killOtherSessions()
    {
        $this->requirePost();
        $n = $this->sessions->revokeAllForUserExcept((int) $_SESSION['user_id'], session_id());
        $this->auditModel->log($_SESSION['user_id'], 'KILL_OWN_SESSIONS', 'user_sessions', null, ['count' => $n]);
        header('Location: ' . URLROOT . '/admin/security?sessions_killed=' . $n);
        exit;
    }

    // ─── Security policy (password rules) ──────────────────────────────────

    public function updatePolicy()
    {
        $this->requirePost();
        $this->requireRole('SUPER_ADMIN');

        $current = $this->settings->get('security_policy');
        $next = is_object($current) ? (array) $current : (is_array($current) ? $current : []);

        $next['password_min_length']    = max(6, min(64, (int) ($_POST['password_min_length'] ?? 10)));
        $next['password_require_upper'] = isset($_POST['password_require_upper']);
        $next['password_require_digit'] = isset($_POST['password_require_digit']);
        $next['password_block_common']  = isset($_POST['password_block_common']);

        $this->settings->set('security_policy', $next);
        $this->auditModel->log($_SESSION['user_id'], 'UPDATE_SECURITY_POLICY', 'settings', null, $next);
        header('Location: ' . URLROOT . '/admin/security?policy_saved=1');
        exit;
    }

    // ─── Stats queries ─────────────────────────────────────────────────────

    /**
     * Aggregate failed/blocked logins from the audit log. Two windows:
     * last 24h (acute) and last 7d (trend). Action names match what
     * AuthController + Security::checkRateLimit emit.
     */
    private function failedLoginStats(): array
    {
        $db = Database::getInstance();
        $actions = ['LOGIN_FAILED', 'LOGIN_BLOCKED', 'LOGIN_AWAITING_2FA'];
        $placeholders = implode(',', array_fill(0, count($actions), '?'));

        $r = ['last_24h' => 0, 'last_7d' => 0, 'top' => []];

        $db->query("SELECT COUNT(*) AS n FROM audit_logs WHERE action IN ($placeholders) AND created_at > (NOW() - INTERVAL 1 DAY)");
        foreach ($actions as $i => $a) $db->bind($i + 1, $a);
        $r['last_24h'] = (int) (($db->single()->n) ?? 0);

        $db->query("SELECT COUNT(*) AS n FROM audit_logs WHERE action IN ($placeholders) AND created_at > (NOW() - INTERVAL 7 DAY)");
        foreach ($actions as $i => $a) $db->bind($i + 1, $a);
        $r['last_7d'] = (int) (($db->single()->n) ?? 0);

        // Top targeted emails (from the diff_json) in last 7d. Limit small —
        // this is a heads-up for the admin, not a forensic tool.
        $db->query(
            "SELECT diff_json, COUNT(*) AS n
               FROM audit_logs
              WHERE action IN ($placeholders)
                AND created_at > (NOW() - INTERVAL 7 DAY)
                AND diff_json IS NOT NULL
              GROUP BY diff_json
              ORDER BY n DESC
              LIMIT 5"
        );
        foreach ($actions as $i => $a) $db->bind($i + 1, $a);
        $rows = $db->resultSet() ?: [];
        foreach ($rows as $row) {
            $d = json_decode((string) $row->diff_json, true);
            $email = is_array($d) ? ($d['email'] ?? null) : null;
            if ($email) {
                $r['top'][] = ['email' => $email, 'count' => (int) $row->n];
            }
        }
        return $r;
    }

    private function cspStats(): array
    {
        $db = Database::getInstance();
        $db->query("SELECT COUNT(*) AS n FROM csp_violations WHERE created_at > (NOW() - INTERVAL 1 DAY)");
        $r24 = (int) (($db->single()->n) ?? 0);
        $db->query("SELECT COUNT(*) AS n FROM csp_violations WHERE created_at > (NOW() - INTERVAL 7 DAY)");
        $r7  = (int) (($db->single()->n) ?? 0);
        $db->query(
            "SELECT violated_directive, COUNT(*) AS n
               FROM csp_violations
              WHERE created_at > (NOW() - INTERVAL 7 DAY)
              GROUP BY violated_directive
              ORDER BY n DESC
              LIMIT 5"
        );
        $top = $db->resultSet() ?: [];
        return ['last_24h' => $r24, 'last_7d' => $r7, 'top' => $top];
    }

    // ─── Helpers ──────────────────────────────────────────────────────────

    private function loadLastScan(): ?array
    {
        $p = APPROOT . self::LAST_SCAN_FILE;
        if (!is_file($p)) return null;
        $d = json_decode((string) file_get_contents($p), true);
        return is_array($d) ? $d : null;
    }

    private static function summarize(array $results): array
    {
        if (isset($results['error'])) return ['error' => $results['error']];
        return [
            'added'      => count($results['added']      ?? []),
            'modified'   => count($results['modified']   ?? []),
            'missing'    => count($results['missing']    ?? []),
            'suspicious' => count($results['suspicious'] ?? []),
            'warnings'   => count($results['warnings']   ?? []),
        ];
    }

    private static function renderMarkdown(array $snapshot): string
    {
        $r = $snapshot['results'] ?? [];
        $s = $snapshot['summary'] ?? [];
        $meta = $r['meta'] ?? [];

        $out  = "# Auditoría de integridad — Eolo Web\n\n";
        $out .= "**Ejecutado:** " . ($snapshot['scanned_at'] ?? '—') . "  \n";
        $out .= "**Modo del entorno actual:** `" . ($snapshot['mode'] ?? '—') . "`  \n";
        if (!empty($meta)) {
            $out .= "**Modo del baseline:** `" . ($meta['mode'] ?? '—') . "`  \n";
            $out .= "**Baseline generado:** " . ($meta['generated_at'] ?? '—') . "  \n";
        }
        $out .= "\n";

        if (isset($r['error'])) return $out . "> ❌ **Error:** " . $r['error'] . "\n\n";

        $out .= "## Resumen\n\n";
        $out .= "| Categoría | Conteo |\n|---|---:|\n";
        $out .= "| Sospechosos | " . ($s['suspicious'] ?? 0) . " |\n";
        $out .= "| Modificados | " . ($s['modified']   ?? 0) . " |\n";
        $out .= "| Añadidos    | " . ($s['added']      ?? 0) . " |\n";
        $out .= "| Faltantes   | " . ($s['missing']    ?? 0) . " |\n";
        $out .= "| Avisos      | " . ($s['warnings']   ?? 0) . " |\n\n";

        if (!empty($r['warnings'])) {
            $out .= "## Avisos\n\n";
            foreach ($r['warnings'] as $w) $out .= "- ⚠ " . $w . "\n";
            $out .= "\n";
        }
        if (!empty($r['suspicious'])) {
            // Mirror the on-screen "ALERTA CRÍTICA" callout so the
            // downloaded report carries the same urgency as the dashboard
            // view — analysts who only see the file shouldn't have to
            // re-derive the severity.
            $out .= "## 🚨 ¡ALERTA CRÍTICA!\n\n";
            $out .= "> Se han detectado archivos sospechosos que podrían indicar una infiltración.\n";
            $out .= "> Revisa la guía de respuesta antes de continuar (panel: pestaña **Si algo está en rojo**).\n\n";
            $out .= "### Archivos sospechosos\n\n";
            $out .= "| Archivo | Motivo |\n|---|---|\n";
            foreach ($r['suspicious'] as $item) {
                $p = is_array($item) ? ($item['path'] ?? '') : (string) $item;
                $rs = is_array($item) ? ($item['reason'] ?? '') : '';
                $out .= "| `$p` | $rs |\n";
            }
            $out .= "\n";
        }
        foreach (['modified' => 'Archivos modificados', 'added' => 'Archivos añadidos', 'missing' => 'Archivos faltantes'] as $k => $t) {
            if (empty($r[$k])) continue;
            $out .= "## $t (" . count($r[$k]) . ")\n\n";
            foreach ($r[$k] as $p) $out .= "- `$p`\n";
            $out .= "\n";
        }
        if (empty($r['suspicious']) && empty($r['modified']) && empty($r['added']) && empty($r['missing'])) {
            $out .= "## ✅ Sistema íntegro\n\nNo se detectaron diferencias con el baseline.\n";
        }
        return $out;
    }
}
