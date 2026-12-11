<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Security;
use App\Core\Session;
use App\Services\AuthenticationService;
use App\Services\PasswordResetService;

final class AuthController extends Controller
{
    public function __construct() { Session::ensureStarted(); }

    public function login(): void
    {
        if (isset($_SESSION['user_id'])) { header('Location: ' . URLROOT . '/admin'); exit; }
        $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Security::verifyCsrf(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : null)) { $this->renderLogin('Token CSRF inválido. Recarga la página.', $email); return; }
            try { $result = (new AuthenticationService())->authenticate($_POST['email'] ?? null, $_POST['password'] ?? null); }
            catch (\Throwable $e) { app_log('[auth] login transition failed: ' . $e->getMessage()); $this->renderLogin('No se pudo completar el acceso. Inténtalo nuevamente.', $email); return; }
            if ($result['status'] === 'success') { header('Location: ' . URLROOT . '/admin'); exit; }
            $this->renderLogin('Credenciales inválidas o cuenta inactiva.', $email); return;
        }
        $this->renderLogin(null, '');
    }

    public function forgotPassword(): void
    {
        $message = null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Security::verifyCsrf(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : null)) $message = 'Solicitud inválida.';
            else { (new PasswordResetService())->request($_POST['email'] ?? null); $message = 'Si la cuenta existe, recibirás instrucciones por correo.'; }
        }
        $this->twig('admin/auth/forgot-password', ['message' => $message]);
    }

    public function resetPassword(): void
    {
        $token = is_string($_GET['token'] ?? null) ? $_GET['token'] : (is_string($_POST['token'] ?? null) ? $_POST['token'] : ''); $message = null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Security::verifyCsrf(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : null)) $message = 'Solicitud inválida.';
            elseif (!is_string($_POST['password_confirm'] ?? null) || !is_string($_POST['password'] ?? null) || $_POST['password'] !== $_POST['password_confirm']) $message = 'Las contraseñas no coinciden.';
            elseif ((new PasswordResetService())->reset($token, $_POST['password'])) { header('Location: ' . URLROOT . '/admin/login?reset=1'); exit; }
            else $message = 'El enlace no es válido, ya fue usado o venció.';
        }
        $this->twig('admin/auth/reset-password', ['token' => $token, 'message' => $message]);
    }

    public function logout(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !Security::verifyCsrf(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : null)) { http_response_code(405); exit('Logout requiere POST y CSRF.'); }
        $userId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
        if ($userId) (new \App\Models\AuditModel())->log($userId, 'LOGOUT', 'users', $userId);
        try { (new \App\Services\UserSessionsService())->revokeCurrent(session_id()); } catch (\Throwable $e) { app_log('[auth] logout revoke failed: ' . $e->getMessage()); }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) { $p = session_get_cookie_params(); setcookie(session_name(), '', ['expires' => time() - 42000, 'path' => $p['path'], 'domain' => $p['domain'], 'secure' => $p['secure'], 'httponly' => $p['httponly'], 'samesite' => $p['samesite'] ?? 'Lax']); }
        session_destroy(); header('Location: ' . URLROOT . '/admin/login'); exit;
    }

    private function renderLogin(?string $error, string $email): void { $this->twig('admin/auth/login', ['error' => $error, 'email' => $email]); }
}
