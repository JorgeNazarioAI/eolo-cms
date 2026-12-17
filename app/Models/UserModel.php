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
namespace App\Models;

use App\Core\Database;

class UserModel
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function findByEmail($email)
    {
        $this->db->query("SELECT * FROM users WHERE email = :email AND status = 'ACTIVE'");
        $this->db->bind(':email', $email);
        return $this->db->single();
    }

    /** Lookup for authentication only; caller must still enforce ACTIVE. */
    public function findByEmailAnyStatus(string $email)
    {
        $this->db->query('SELECT * FROM users WHERE email = :email LIMIT 1');
        $this->db->bind(':email', $email);
        return $this->db->single();
    }

    /** Administrative authorization must never use an inactive account. */
    public function findActiveById(int $id)
    {
        $this->db->query("SELECT * FROM users WHERE id = :id AND status = 'ACTIVE' LIMIT 1");
        $this->db->bind(':id', $id);
        return $this->db->single();
    }

    public function findById($id)
    {
        $this->db->query("SELECT * FROM users WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->single();
    }

    public function checkPassword($password, $hash)
    {
        return password_verify($password, $hash);
    }

    public function getAll()
    {
        $this->db->query("SELECT * FROM users ORDER BY name ASC");
        return $this->db->resultSet();
    }

    public static function getRoles()
    {
        return [
            'VIEWER' => 1,
            'EDITOR' => 2,
            'CLIENT_ADMIN' => 3,
            'SUPER_ADMIN' => 4
        ];
    }

    public function getRoleLevel($role)
    {
        $roles = self::getRoles();
        return $roles[$role] ?? 0;
    }

    public function hasPermission($role, $requiredRole)
    {
        return self::roleAllows((string) $role, (string) $requiredRole);
    }

    public static function roleAllows(string $role, string $requiredRole): bool
    {
        $levels = self::getRoles();
        return isset($levels[$role], $levels[$requiredRole]) && $levels[$role] >= $levels[$requiredRole];
    }

    /**
     * True when the user has finalised 2FA enrollment.
     */
    public function has2faEnabled($user): bool
    {
        try {
            $this->db->query('SELECT enabled_at FROM user_mfa WHERE user_id = :id LIMIT 1');
            $this->db->bind(':id', (int) ($user->id ?? 0));
            $row = $this->db->single();
            return (bool) ($row && $row->enabled_at !== null);
        } catch (\Throwable $e) {
            // Missing migration means MFA is unavailable; required roles are
            // handled by the caller as an enrollment-pending state.
            app_log('[auth] MFA state lookup failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Determines if a user role can manage (view/edit/delete) a target role.
     * Hierarchy: 4 (SUPER) > 3 (CLIENT) > 2 (EDITOR) > 1 (VIEWER)
     * Rule: Level N can manage N and below, but NOT higher.
     * The user specified: "cannot touch the super administrator" for Level 2 (CLIENT_ADMIN).
     */
    public function canManage($userRole, $targetRole)
    {
        $userLevel = $this->getRoleLevel($userRole);
        $targetLevel = $this->getRoleLevel($targetRole);

        // SUPER_ADMIN (4) can manage everyone including other SUPER_ADMINs
        if ($userLevel === 4) {
            return true;
        }

        // Other roles can only manage their own level or lower
        return $userLevel >= $targetLevel && $targetLevel < 4;
    }

    public function create($data)
    {
        $this->db->query("INSERT INTO users (name, email, password_hash, role, status) VALUES (:name, :email, :password_hash, :role, 'ACTIVE')");
        $this->db->bind(':name', $data['name']);
        $this->db->bind(':email', $data['email']);
        $this->db->bind(':password_hash', password_hash($data['password'], PASSWORD_DEFAULT));
        $this->db->bind(':role', $data['role']);
        return $this->db->execute();
    }

    public function update($id, $data)
    {
        if (!empty($data['password'])) {
            $this->db->query("UPDATE users SET name = :name, email = :email, password_hash = :password_hash, role = :role WHERE id = :id");
            $this->db->bind(':password_hash', password_hash($data['password'], PASSWORD_DEFAULT));
        } else {
            $this->db->query("UPDATE users SET name = :name, email = :email, role = :role WHERE id = :id");
        }

        $this->db->bind(':id', $id);
        $this->db->bind(':name', $data['name']);
        $this->db->bind(':email', $data['email']);
        $this->db->bind(':role', $data['role']);

        return $this->db->execute();
    }

    public function delete($id)
    {
        $this->db->query("DELETE FROM users WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->execute();
    }

    public function updateLanguage($id, $lang)
    {
        $this->db->query("UPDATE users SET language = :lang WHERE id = :id");
        $this->db->bind(':id', $id);
        $this->db->bind(':lang', $lang);
        return $this->db->execute();
    }

    public function updateUIPrefs($id, $prefs)
    {
        $this->db->query("UPDATE users SET ui_prefs = :prefs WHERE id = :id");
        $this->db->bind(':id', $id);
        $this->db->bind(':prefs', json_encode($prefs));
        return $this->db->execute();
    }

}
