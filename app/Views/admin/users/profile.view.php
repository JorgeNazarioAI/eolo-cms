<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<div class="page-header">
    <h1>Mi Perfil</h1>
</div>

<?php if (isset($_SESSION['success'])): ?>
    <div style="background: #d1fae5; color: #065f46; padding: 15px; border-radius: 6px; margin-bottom: 20px;">
        <?= e($_SESSION['success']) ?><?php unset($_SESSION['success']); ?>
    </div>
<?php endif; ?>

<?php if (isset($_SESSION['error'])): ?>
    <div style="background: #fee2e2; color: #991b1b; padding: 15px; border-radius: 6px; margin-bottom: 20px;">
        <?= e($_SESSION['error']) ?><?php unset($_SESSION['error']); ?>
    </div>
<?php endif; ?>

<div class="card" style="max-width: 600px;">
    <form action="<?php echo URLROOT; ?>/admin/users_update_profile" method="POST">
        <?= csrf_field() ?>
        <div class="form-group u-mb-20">
            <label style="display: block; margin-bottom: 8px; font-weight: 600;">Nombre Completo</label>
            <input type="text" name="name" value="<?= e($user->name) ?>" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;" required>
        </div>

        <div class="form-group u-mb-20">
            <label style="display: block; margin-bottom: 8px; font-weight: 600;">Correo Electrónico</label>
            <input type="email" value="<?= e($user->email) ?>" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px; background: var(--bg-light);" disabled>
            <small style="color: var(--text-muted);">El correo no puede ser modificado.</small>
        </div>

        <div class="form-group u-mb-20">
            <label style="display: block; margin-bottom: 8px; font-weight: 600;">Rol</label>
            <input type="text" value="<?= e($user->role) ?>" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px; background: var(--bg-light);" disabled>
        </div>

        <hr style="border: 0; border-top: 1px solid var(--border-color); margin: 30px 0;">
        <h3 class="u-mb-20">Cambiar Contraseña</h3>

        <div class="form-group u-mb-20">
            <label style="display: block; margin-bottom: 8px; font-weight: 600;">Contraseña Actual</label>
            <input type="password" name="current_password" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;">
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 30px;">
            <div class="form-group">
                <label style="display: block; margin-bottom: 8px; font-weight: 600;">Nueva Contraseña</label>
                <input type="password" name="password" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;">
            </div>
            <div class="form-group">
                <label style="display: block; margin-bottom: 8px; font-weight: 600;">Confirmar Contraseña</label>
                <input type="password" name="confirm_password" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;">
            </div>
        </div>

        <button type="submit" class="btn btn-primary" style="width: 100%; justify-content: center;">Actualizar Perfil</button>
    </form>
</div>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>
