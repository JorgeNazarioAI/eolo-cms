<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<div class="page-header">
    <h1>Nuevo Usuario</h1>
    <a href="<?php echo URLROOT; ?>/admin/users" class="btn btn-outline">Volver</a>
</div>

<div class="card" style="max-width: 600px;">
    <?php if (isset($_SESSION['error'])): ?>
        <div style="background: #fee2e2; color: #991b1b; padding: 15px; border-radius: 6px; margin-bottom: 20px; font-size: 14px; border-left: 4px solid #ef4444;">
            <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
        </div>
    <?php endif; ?>

    <form action="<?php echo URLROOT; ?>/admin/users/create" method="POST">
        <?= csrf_field() ?>
        <div class="form-group" style="margin-bottom: 15px;">
            <label for="name" style="display: block; margin-bottom: 5px; font-weight: 600;">Nombre Completo</label>
            <input type="text" name="name" id="name" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;" required>
        </div>
        <div class="form-group" style="margin-bottom: 15px;">
            <label for="email" style="display: block; margin-bottom: 5px; font-weight: 600;">Email</label>
            <input type="email" name="email" id="email" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;" required>
        </div>
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 15px;">
            <div class="form-group">
                <label for="password" style="display: block; margin-bottom: 5px; font-weight: 600;">Contraseña</label>
                <input type="password" name="password" id="password" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;" required>
            </div>
            <div class="form-group">
                <label for="confirm_password" style="display: block; margin-bottom: 5px; font-weight: 600;">Confirmar Contraseña</label>
                <input type="password" name="confirm_password" id="confirm_password" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;" required>
            </div>
        </div>
        <div class="form-group">
            <label for="role" style="display: flex; align-items: center; gap: 8px; margin-bottom: 5px; font-weight: 600;">
                Rol 
                <span data-tooltip="Cada rol tiene diferentes niveles de acceso. Los tooltips en las opciones te explican qué puede hacer cada uno." style="display: flex; align-items: center; cursor: help;">
                    <i data-lucide="help-circle" size="14" style="color: var(--text-muted);"></i>
                </span>
            </label>
            <select name="role" id="role" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;">
                <?php 
                $allRoles = \App\Models\UserModel::getRoles();
                $currentUserRole = $_SESSION['user_role'];
                $userModel = new \App\Models\UserModel();
                $currentUserLevel = $userModel->getRoleLevel($currentUserRole);

                $tooltips = [
                    'VIEWER' => 'Solo lectura. Puede ver contenidos pero no modificarlos.',
                    'EDITOR' => 'Gestión de contenidos. Puede crear y editar páginas, medios y menús.',
                    'CLIENT_ADMIN' => 'Gestión administrativa. Puede cambiar configuraciones generales y gestionar usuarios de menor rango.',
                    'SUPER_ADMIN' => 'Acceso total. Control completo del sistema, incluyendo auditorías y seguridad crítica.'
                ];

                foreach ($allRoles as $roleName => $level):
                    // Show only roles that the current user can assign (<= their own level)
                    if ($level <= $currentUserLevel):
                ?>
                <option value="<?php echo $roleName; ?>" data-tooltip="<?php echo $tooltips[$roleName]; ?>">
                    <?php echo $roleName; ?>
                </option>
                <?php 
                    endif;
                endforeach; 
                ?>
            </select>
            <p style="font-size: 11px; color: var(--text-muted); margin-top: 5px;">Pasa el mouse sobre el rol para ver sus capacidades.</p>
        </div>
        <div style="margin-top: 20px;">
            <button type="submit" class="btn btn-primary" style="width: 100%;">Crear Usuario</button>
        </div>
    </form>
</div>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>