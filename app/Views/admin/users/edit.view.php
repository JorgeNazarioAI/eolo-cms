<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<?php 
$user = $data['user'] ?? null; 
if (!$user): ?>
    <div class="card">No se encontró el usuario.</div>
<?php else: ?>

<div class="page-header">
    <div style="display: flex; align-items: center; gap: 15px;">
        <a href="<?php echo URLROOT; ?>/admin/users" class="btn btn-outline" style="padding: 8px;">
            <i data-lucide="arrow-left"></i>
        </a>
        <h1>Editar Usuario</h1>
    </div>
</div>

<div class="card" style="max-width: 600px;">
    <?php if (isset($_SESSION['error'])): ?>
        <div style="background: #fee2e2; color: #991b1b; padding: 15px; border-radius: 6px; margin-bottom: 20px; font-size: 14px; border-left: 4px solid #ef4444;">
            <?= e($_SESSION['error']) ?><?php unset($_SESSION['error']); ?>
        </div>
    <?php endif; ?>

    <?php if (isset($_SESSION['success'])): ?>
        <div style="background: #d1fae5; color: #065f46; padding: 15px; border-radius: 6px; margin-bottom: 20px; font-size: 14px; border-left: 4px solid #10b981;">
            <?= e($_SESSION['success']) ?><?php unset($_SESSION['success']); ?>
        </div>
    <?php endif; ?>

    <form action="<?php echo URLROOT; ?>/admin/users/update/<?= (int)$user->id ?>" method="POST" class="admin-form">
        <?= csrf_field() ?>

        <div class="form-group" style="margin-bottom: 20px;">
            <label style="display: block; margin-bottom: 8px; font-weight: 600;">Nombre Completo</label>
            <input type="text" name="name" value="<?= e($user->name) ?>" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;" required>
        </div>

        <div class="form-group" style="margin-bottom: 20px;">
            <label style="display: block; margin-bottom: 8px; font-weight: 600;">Correo Electrónico</label>
            <input type="email" name="email" value="<?= e($user->email) ?>" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;" required>
        </div>

        <div class="form-group" style="margin-bottom: 20px;">
            <label style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px; font-weight: 600;">
                Rol
                <span data-tooltip="Define las capacidades de este usuario. SUPER_ADMIN tiene acceso total, CLIENT_ADMIN gestiona el sitio, EDITOR modifica contenido y VIEWER es solo lectura." style="display: flex; align-items: center; cursor: help;">
                    <i data-lucide="help-circle" size="14" style="color: var(--text-muted);"></i>
                </span>
            </label>
            <?php 
            $userModel = new \App\Models\UserModel();
            $canChangeRole = $userModel->hasPermission($_SESSION['user_role'], 'CLIENT_ADMIN') && $userModel->canManage($_SESSION['user_role'], $user->role);
            ?>
            <select name="role" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;" <?php echo !$canChangeRole ? 'disabled' : ''; ?>>
                <?php 
                $allRoles = \App\Models\UserModel::getRoles();
                $currentUserLevel = $userModel->getRoleLevel($_SESSION['user_role']);
                
                $tooltips = [
                    'VIEWER' => 'Capacidad: Ver Dashboard, Páginas, Medios, Menú. Sin permisos de guardado.',
                    'EDITOR' => 'Capacidad: Editar Páginas, Secciones, Menú y Biblioteca de Medios.',
                    'CLIENT_ADMIN' => 'Capacidad: Configuraciones Globales (SEO, SMTP), Backups, Seguridad y Gestión de Usuarios.',
                    'SUPER_ADMIN' => 'Capacidad: Acceso Total, Auditoría de Registros y Control Crítico del Sistema.'
                ];

                foreach ($allRoles as $roleName => $level):
                    // Show only roles that the current user can assign (<= their own level)
                    if ($level <= $currentUserLevel):
                ?>
                <option value="<?= e($roleName) ?>" <?php echo $user->role === $roleName ? 'selected' : ''; ?> data-tooltip="<?= e($tooltips[$roleName] ?? '') ?>">
                    <?= e($roleName) ?>
                </option>
                <?php
                    endif;
                endforeach;
                ?>
            </select>
            <?php if (!$canChangeRole): ?>
                <input type="hidden" name="role" value="<?= e($user->role) ?>">
                <p style="font-size: 12px; color: var(--text-muted); margin-top: 5px;">No tienes permisos para cambiar el rol de este usuario.</p>
            <?php else: ?>
                <p style="font-size: 11px; color: var(--text-muted); margin-top: 5px;">Pasa el mouse sobre el rol para ver sus capacidades detalladas.</p>
            <?php endif; ?>
        </div>

        <div style="margin: 30px 0; border-top: 1px solid var(--border-color); padding-top: 20px;">
            <h3 style="margin-bottom: 10px; font-size: 16px;">Cambiar Contraseña</h3>
            <p style="font-size: 13px; color: var(--text-muted); margin-bottom: 15px;">Para cambiar la contraseña, complete todos los campos a continuación.</p>
            
            <div class="form-group" style="margin-bottom: 15px;">
                <label style="display: block; margin-bottom: 8px; font-weight: 600;">Contraseña Actual</label>
                <input type="password" name="current_password" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;" autocomplete="current-password" placeholder="Requerido para cambiar la contraseña">
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                <div class="form-group">
                    <label style="display: block; margin-bottom: 8px; font-weight: 600;">Nueva Contraseña</label>
                    <input type="password" name="password" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;" autocomplete="new-password">
                </div>

                <div class="form-group">
                    <label style="display: block; margin-bottom: 8px; font-weight: 600;">Confirmar Nueva Contraseña</label>
                    <input type="password" name="confirm_password" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;" autocomplete="new-password">
                </div>
            </div>
        </div>

        <div style="display: flex; gap: 10px; margin-top: 30px;">
            <button type="submit" class="btn btn-primary">Guardar Cambios</button>
            <a href="<?php echo URLROOT; ?>/admin/users" class="btn btn-outline" style="border-color: #ccc; color: #666;">Cancelar</a>
        </div>
    </form>
</div>
<?php endif; ?>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>
