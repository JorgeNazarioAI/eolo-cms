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

use App\Core\Controller;
use App\Core\Security;
use App\Models\UserModel;

class BaseAdminController extends Controller
{
    protected $userModel;
    protected $auditModel;
    protected $currentUser;

    /**
     * Controladores accesibles aunque la licencia esté suspendida o sin
     * activar (plan de arquitectura de seguridad y licenciamiento, sección
     * 5 — "Modo de Suspensión Administrativa"). Sin esta excepción, un
     * cliente con licencia inválida no podría ni ver el aviso ni
     * reactivarla desde el propio panel — quedaría completamente bloqueado,
     * justo el "falso bloqueo" que el plan busca evitar.
     */
    private const LICENSE_EXEMPT_CONTROLLERS = [
        LicenseController::class,
        AboutController::class,
    ];

    public function __construct()
    {
        // The whole admin area always needs an active session (auth check
        // right below) — unlike the public frontend, there's no lazy-start
        // benefit here, so start it unconditionally same as before.
        \App\Core\Session::ensureStarted();

        $this->userModel = new UserModel();
        $this->auditModel = new \App\Models\AuditModel();

        // Check if logged in
        if (!isset($_SESSION['user_id'])) {
            header('Location: ' . URLROOT . '/admin/login');
            exit;
        }

        $this->currentUser = $this->userModel->findActiveById((int) $_SESSION['user_id']);

        if (!$this->currentUser) {
            session_destroy();
            header('Location: ' . URLROOT . '/admin/login');
            exit;
        }

        // Do not trust a role copied into the PHP session. A role/status change
        // takes effect on the very next administrative request.
        if (isset($_SESSION['user_role']) && $_SESSION['user_role'] !== $this->currentUser->role) {
            $_SESSION = [];
            session_destroy();
            header('Location: ' . URLROOT . '/admin/login?session_reauth=1');
            exit;
        }

        $policy = (new \App\Services\LoginSecurityPolicyService())->get();
        $now = time();
        if (!isset($_SESSION['login_time']) || $now - (int) $_SESSION['login_time'] > $policy['absolute_timeout']
            || (isset($_SESSION['last_activity_at']) && $now - (int) $_SESSION['last_activity_at'] > $policy['idle_timeout'])) {
            $_SESSION = [];
            session_destroy();
            header('Location: ' . URLROOT . '/admin/login?session_expired=1');
            exit;
        }

        // CSRF enforcement on every state-changing request that reaches an admin
        // controller. Read-only requests (GET/HEAD/OPTIONS) are not checked.
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
            if (!Security::verifyCsrf($token)) {
                $this->abortCsrf();
            }
        }

        // Session activity tracking: bump last_seen_at in user_sessions and
        // bounce the user if the session was killed from the dashboard.
        // ensureTracked grandfathers in pre-existing sessions that started
        // before the user_sessions table existed.
        try {
            $sessions = new \App\Services\UserSessionsService();
            $sid = session_id();
            $alive = $sessions->touch($sid);
            if (!$alive) {
                $_SESSION = [];
                session_destroy();
                header('Location: ' . URLROOT . '/admin/login?session_revoked=1');
                exit;
            }
            $_SESSION['last_activity_at'] = $now;
        } catch (\Throwable $e) {
            // Session tracking is part of authorization now; fail closed.
            error_log('[user_sessions] base touch failed: ' . $e->getMessage());
            $_SESSION = [];
            session_destroy();
            header('Location: ' . URLROOT . '/admin/login?session_storage=1');
            exit;
        }

        // License enforcement. No-op (state=active) when CMS_LICENSE_PUBLIC_KEY
        // isn't configured — opt-in feature, same posture as CMS_UPDATE_PUBLIC_KEY.
        if (!in_array(static::class, self::LICENSE_EXEMPT_CONTROLLERS, true)) {
            $licenseStatus = (new \App\Services\LicenseService())->checkStatus();
            if ($licenseStatus['state'] !== \App\Services\LicenseService::STATE_ACTIVE) {
                header('Location: ' . URLROOT . '/admin/license');
                exit;
            }
        }
    }

    /**
     * Does the client expect a JSON reply? True for XHR (fetch with
     * X-Requested-With) or an explicit Accept: application/json. Lets a single
     * handler serve both the AJAX page-builder and a no-JS form fallback.
     */
    protected function wantsJson(): bool
    {
        $xrw    = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        return $xrw === 'XMLHttpRequest'
            || strpos($accept, 'application/json') !== false;
    }

    /** Emit a terminal JSON response. */
    protected function json(array $payload, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload);
        exit;
    }

    /**
     * Reply according to the client: JSON for XHR, classic redirect otherwise.
     * Centralises the "AJAX or full reload" branch used by every section
     * handler so the no-JS fallback keeps working transparently.
     */
    protected function respond(array $json, string $redirectPath): void
    {
        if ($this->wantsJson()) {
            $this->json($json);
        }
        header('Location: ' . URLROOT . '/' . ltrim($redirectPath, '/'));
        exit;
    }

    /** Invoked by Router after authenticated construction and before the action. */
    final public function authorizeRoute(string $role): void
    {
        $this->requireRole($role);
    }

    protected function requireRole($role)
    {
        if (!$this->userModel->hasPermission($this->currentUser->role, $role)) {
            if ($this->wantsJson()) {
                $this->json(['status' => 'error', 'message' => 'No tienes permiso para acceder a esta sección.'], 403);
            }
            http_response_code(403);
            die("Access Denied: You do not have permission to access this area.");
        }
    }

    /**
     * Block any non-POST request to a destructive action. Call from the first
     * line of methods like delete/restore/toggle so a hand-crafted GET URL
     * cannot bypass the form-level CSRF protection.
     */
    protected function requirePost()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            echo '<!doctype html><meta charset="utf-8"><title>405</title>';
            echo '<h1>405 — Método no permitido</h1>';
            echo '<p>Esta acción requiere POST.</p>';
            exit;
        }
    }

    /**
     * Reject the current request with 403 due to a missing/invalid CSRF token.
     * Replies in JSON for XHR clients, in plain HTML otherwise.
     */
    private function abortCsrf()
    {
        http_response_code(403);
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $xrw    = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
        $wantsJson = $xrw === 'XMLHttpRequest' || strpos($accept, 'application/json') !== false;

        app_log('Admin CSRF blocked', [
            'user_id' => $this->currentUser->id ?? null,
            'uri'     => $_SERVER['REQUEST_URI'] ?? '',
            'method'  => $_SERVER['REQUEST_METHOD'] ?? '',
        ]);

        if ($wantsJson) {
            header('Content-Type: application/json');
            echo json_encode(['status' => 'error', 'message' => 'CSRF token inválido. Recarga la página.']);
        } else {
            echo '<!doctype html><meta charset="utf-8"><title>403</title>';
            echo '<h1>403 — Token CSRF inválido</h1>';
            echo '<p>Tu sesión puede haber expirado. <a href="' . htmlspecialchars(URLROOT, ENT_QUOTES) . '/admin">Volver al panel</a>.</p>';
        }
        exit;
    }
}
