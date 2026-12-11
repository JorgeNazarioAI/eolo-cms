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

use App\Models\UserModel;

class UsersController extends BaseAdminController
{
    public function __construct()
    {
        parent::__construct();
        // Removed global CLIENT_ADMIN requirement to allow profile access
    }

    public function index()
    {
        $this->requireRole('CLIENT_ADMIN');
        $allUsers = $this->userModel->getAll() ?: [];

        // Visibility + per-row delete capability resolved server-side, not in Twig.
        $currentRole = $_SESSION['user_role'];
        $currentId   = $_SESSION['user_id'] ?? null;

        $rows = [];
        foreach ($allUsers as $u) {
            if (!$this->userModel->canManage($currentRole, $u->role)) continue;
            $rows[] = [
                'id'         => (int) $u->id,
                'name'       => (string) $u->name,
                'email'      => (string) $u->email,
                'role'       => (string) $u->role,
                'status'     => (string) ($u->status ?? ''),
                'can_delete' => $this->userModel->canManage($currentRole, $u->role) && (int) $u->id !== (int) $currentId,
            ];
        }

        $this->twig('admin/users/index', $this->adminLayoutData([
            'active_key' => 'users',
            'title'      => 'Usuarios',
            'users'      => $rows,
            'can_invite' => in_array($currentRole, ['SUPER_ADMIN', 'CLIENT_ADMIN'], true),
        ]));
    }

    public function create()
    {
        $this->requireRole('CLIENT_ADMIN');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $_POST = filter_input_array(INPUT_POST, FILTER_SANITIZE_FULL_SPECIAL_CHARS);

            $role = $_POST['role'];
            
            // Check if user is allowed to assign this role (can only assign roles <= their own level)
            $currentUserLevel = $this->userModel->getRoleLevel($_SESSION['user_role']);
            $targetRoleLevel = $this->userModel->getRoleLevel($role);

            if ($targetRoleLevel > $currentUserLevel) {
                $_SESSION['error'] = 'No tienes permiso para asignar este rol.';
                header('Location: ' . URLROOT . '/admin/users/create');
                exit;
            }

            $password = $_POST['password'];
            $confirm_password = $_POST['confirm_password'] ?? '';

            if ($password !== $confirm_password) {
                $_SESSION['error'] = 'Las contraseñas no coinciden.';
                header('Location: ' . URLROOT . '/admin/users/create');
                exit;
            }

            // Enforce the password policy (security_policy setting).
            $policy = new \App\Services\PasswordPolicyService();
            $policyErrors = $policy->validate($password, trim($_POST['email'] ?? ''));
            if ($policyErrors) {
                $_SESSION['error'] = 'Contraseña insegura: ' . implode(' ', $policyErrors);
                header('Location: ' . URLROOT . '/admin/users/create');
                exit;
            }

            $user_data = [
                'name' => trim($_POST['name']),
                'email' => trim($_POST['email']),
                'password' => $password,
                'role' => $role
            ];

            if ($this->userModel->create($user_data)) {
                $this->auditModel->log($this->currentUser->id, 'CREATE_USER', 'users', null, ['email' => $user_data['email']]);
                $_SESSION['success'] = 'Usuario creado correctamente.';
                header('Location: ' . URLROOT . '/admin/users');
                exit;
            }
        }

        $this->twig('admin/users/create', $this->adminLayoutData([
            'active_key'    => 'users',
            'title'         => 'Crear Usuario',
            'role_options'  => $this->roleOptions(),
            'flash_error'   => $this->consumeFlash('error'),
        ]));
    }

    public function edit($id)
    {
        $this->requireRole('CLIENT_ADMIN');
        $user = $this->userModel->findById($id);
        if (!$user) {
            header('Location: ' . URLROOT . '/admin/users');
            exit;
        }

        // Check if user is allowed to edit this user
        if (!$this->userModel->canManage($_SESSION['user_role'], $user->role)) {
            $_SESSION['error'] = 'No tienes permiso para editar este usuario.';
            header('Location: ' . URLROOT . '/admin/users');
            exit;
        }

        $canChangeRole = $this->userModel->hasPermission($_SESSION['user_role'], 'CLIENT_ADMIN')
            && $this->userModel->canManage($_SESSION['user_role'], $user->role);

        $this->twig('admin/users/edit', $this->adminLayoutData([
            'active_key'      => 'users',
            'title'           => 'Editar Usuario',
            'user'            => $user,
            'role_options'    => $this->roleOptions(),
            'can_change_role' => $canChangeRole,
            'flash_error'     => $this->consumeFlash('error'),
            'flash_success'   => $this->consumeFlash('success'),
        ]));
    }

    /**
     * Roles the current user is allowed to assign, ordered by privilege level.
     * Tooltips ship with the option so the Twig template stays presentation-only.
     */
    private function roleOptions(): array
    {
        $tooltips = [
            'VIEWER'       => 'Capacidad: Ver Dashboard, Páginas, Medios, Menú. Sin permisos de guardado.',
            'EDITOR'       => 'Capacidad: Editar Páginas, Secciones, Menú y Biblioteca de Medios.',
            'CLIENT_ADMIN' => 'Capacidad: Configuraciones Globales (SEO, SMTP), Backups, Seguridad y Gestión de Usuarios.',
            'SUPER_ADMIN'  => 'Capacidad: Acceso Total, Auditoría de Registros y Control Crítico del Sistema.',
        ];
        $currentLevel = $this->userModel->getRoleLevel($_SESSION['user_role']);
        $out = [];
        foreach (UserModel::getRoles() as $role => $level) {
            if ($level <= $currentLevel) {
                $out[] = ['value' => $role, 'tooltip' => $tooltips[$role] ?? ''];
            }
        }
        return $out;
    }

    /** One-shot read of $_SESSION[$key]. */
    private function consumeFlash(string $key): ?string
    {
        if (empty($_SESSION[$key])) return null;
        $v = (string) $_SESSION[$key];
        unset($_SESSION[$key]);
        return $v;
    }

    public function update($id)
    {
        $this->requireRole('CLIENT_ADMIN');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $_POST = filter_input_array(INPUT_POST, FILTER_SANITIZE_FULL_SPECIAL_CHARS);

            $user = $this->userModel->findById($id);
            if (!$user) {
                $_SESSION['error'] = 'Usuario no encontrado.';
                header('Location: ' . URLROOT . '/admin/users');
                exit;
            }

            // Check if user is allowed to edit this user
            if (!$this->userModel->canManage($_SESSION['user_role'], $user->role)) {
                $_SESSION['error'] = 'No tienes permiso para editar este usuario.';
                header('Location: ' . URLROOT . '/admin/users');
                exit;
            }

            $role = $_POST['role'] ?? $user->role;
            
            // Validate role update (cannot promote above own level)
            $currentUserLevel = $this->userModel->getRoleLevel($_SESSION['user_role']);
            $targetRoleLevel = $this->userModel->getRoleLevel($role);

            if ($targetRoleLevel > $currentUserLevel) {
                $_SESSION['error'] = 'No tienes permiso para asignar este rol.';
                header('Location: ' . URLROOT . '/admin/users/edit/' . $id);
                exit;
            }

            $user_data = [
                'name' => trim($_POST['name']),
                'email' => trim($_POST['email']),
                'role' => $role,
                'password' => ''
            ];

            // Password change logic
            if (!empty($_POST['password'])) {
                $current_password = $_POST['current_password'] ?? '';
                $new_password = $_POST['password'];
                $confirm_password = $_POST['confirm_password'] ?? '';

                // 1. Verify current password
                if (!$this->userModel->checkPassword($current_password, $user->password_hash)) {
                    $_SESSION['error'] = 'La contraseña actual no es correcta.';
                    header('Location: ' . URLROOT . '/admin/users/edit/' . $id);
                    exit;
                }

                // 2. Check if new passwords match
                if ($new_password !== $confirm_password) {
                    $_SESSION['error'] = 'Las nuevas contraseñas no coinciden.';
                    header('Location: ' . URLROOT . '/admin/users/edit/' . $id);
                    exit;
                }

                // 3. Policy
                $policyErrors = (new \App\Services\PasswordPolicyService())->validate($new_password, $user->email);
                if ($policyErrors) {
                    $_SESSION['error'] = 'Contraseña insegura: ' . implode(' ', $policyErrors);
                    header('Location: ' . URLROOT . '/admin/users/edit/' . $id);
                    exit;
                }

                $user_data['password'] = $new_password;
            }

            if ($this->userModel->update($id, $user_data)) {
                $this->auditModel->log($this->currentUser->id, 'UPDATE_USER', 'users', $id, ['name' => $user_data['name']]);
                $_SESSION['success'] = 'Usuario actualizado correctamente.';
                header('Location: ' . URLROOT . '/admin/users/edit/' . $id);
                exit;
            }
        }

        header('Location: ' . URLROOT . '/admin/users/edit/' . $id);
        exit;
    }

    public function profile()
    {
        $user = $this->userModel->findById($_SESSION['user_id']);

        // Consume one-shot session flashes — Twig can't unset session keys.
        $flashSuccess = $_SESSION['success'] ?? null; unset($_SESSION['success']);
        $flashError   = $_SESSION['error']   ?? null; unset($_SESSION['error']);

        $this->twig('admin/users/profile', $this->adminLayoutData([
            'active_key'    => 'profile',
            'title'         => 'Mi Perfil',
            'user'          => $user,
            'flash_success' => $flashSuccess,
            'flash_error'   => $flashError,
        ]));
    }

    public function updateProfile()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $_POST = filter_input_array(INPUT_POST, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            
            $id = $_SESSION['user_id'];
            $user = $this->userModel->findById($id);

            // Limited update for users (only name and password)
            $user_data = [
                'name' => trim($_POST['name']),
                'email' => $user->email, // Locked
                'role' => $user->role,   // Locked
                'password' => ''
            ];

            if (!empty($_POST['password'])) {
                $current_password = $_POST['current_password'] ?? '';
                $new_password = $_POST['password'];
                $confirm_password = $_POST['confirm_password'] ?? '';

                if (!$this->userModel->checkPassword($current_password, $user->password_hash)) {
                    $_SESSION['error'] = 'La contraseña actual no es correcta.';
                    header('Location: ' . URLROOT . '/admin/users_profile');
                    exit;
                }

                if ($new_password !== $confirm_password) {
                    $_SESSION['error'] = 'Las nuevas contraseñas no coinciden.';
                    header('Location: ' . URLROOT . '/admin/users_profile');
                    exit;
                }

                $policyErrors = (new \App\Services\PasswordPolicyService())->validate($new_password, $user->email);
                if ($policyErrors) {
                    $_SESSION['error'] = 'Contraseña insegura: ' . implode(' ', $policyErrors);
                    header('Location: ' . URLROOT . '/admin/users_profile');
                    exit;
                }

                $user_data['password'] = $new_password;
            }

            if ($this->userModel->update($id, $user_data)) {
                $_SESSION['user_name'] = $user_data['name']; // Update session name
                $_SESSION['success'] = 'Perfil actualizado correctamente.';
                header('Location: ' . URLROOT . '/admin/users_profile');
                exit;
            }
        }
    }

    public function delete($id)
    {
        $this->requirePost();
        $this->requireRole('CLIENT_ADMIN');
        $user = $this->userModel->findById($id);

        if (!$user) {
            header('Location: ' . URLROOT . '/admin/users');
            exit;
        }

        // Defense in depth: never let an admin delete themselves
        if ((int)$user->id === (int)$this->currentUser->id) {
            $_SESSION['error'] = 'No puedes eliminar tu propia cuenta.';
            header('Location: ' . URLROOT . '/admin/users');
            exit;
        }

        // Check if user is allowed to delete this user
        if (!$this->userModel->canManage($_SESSION['user_role'], $user->role)) {
            $_SESSION['error'] = 'No tienes permiso para eliminar este usuario.';
            header('Location: ' . URLROOT . '/admin/users');
            exit;
        }

        if ($this->userModel->delete($id)) {
            $this->auditModel->log($this->currentUser->id, 'DELETE_USER', 'users', $id);
            $_SESSION['success'] = 'Usuario eliminado correctamente.';
        }
        
        header('Location: ' . URLROOT . '/admin/users');
        exit;
    }
}
