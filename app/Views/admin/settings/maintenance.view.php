<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<?php $maintenance = $data['maintenance'] ?? null; ?>

<div class="page-header">
    <h1>Mantenimiento del Sitio</h1>
</div>

<?php if (isset($_GET['success'])): ?>
    <div style="background: #d1fae5; color: #065f46; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
        Configuración guardada correctamente.
    </div>
<?php endif; ?>

<div class="card">
    <form action="<?php echo URLROOT; ?>/admin/settings/maintenance/update" method="POST">
        <?= csrf_field() ?>
        <div style="margin-bottom: 30px; padding: 20px; background: #fff7ed; border-radius: 8px; border: 1px solid #ffedd5;">
            <label style="display: flex; align-items: center; gap: 15px; cursor: pointer;">
                <input type="checkbox" name="enabled" style="width: 20px; height: 20px;" <?php echo ($maintenance && $maintenance->enabled) ? 'checked' : ''; ?>>
                <div>
                    <strong style="display: block; font-size: 16px; color: #9a3412;">Activar Modo Mantenimiento</strong>
                    <span style="font-size: 13px; color: #c2410c;">Cuando está activo, solo los administradores pueden ver el sitio público.</span>
                </div>
            </label>
        </div>

        <div class="form-group" style="margin-bottom: 25px;">
            <label style="display: block; margin-bottom: 10px; font-weight: 600;">Mensaje para los Visitantes</label>
            <textarea name="message" rows="4" style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 8px; font-family: inherit;"><?= e($maintenance->message ?? '') ?></textarea>
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; padding-top: 20px; border-top: 1px solid var(--border-color);">
            <div class="form-group">
                <label style="display: block; margin-bottom: 10px; font-weight: 600;">Usuario de Acceso Especial</label>
                <input type="text" name="bypass_user" value="<?= e($maintenance->bypass_user ?? '') ?>" style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 8px;">
                <small style="color: var(--text-muted);">Permite ver el sitio sin ser admin con estas credenciales.</small>
            </div>
            <div class="form-group">
                <label style="display: block; margin-bottom: 10px; font-weight: 600;">Contraseña de Acceso Especial</label>
                <input type="password" name="bypass_pass" value="<?= e($maintenance->bypass_pass ?? '') ?>" autocomplete="new-password" style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 8px;">
                <small style="color: #b91c1c;">⚠ Esta contraseña se almacena en texto plano. Considera no usarla en producción crítica.</small>
            </div>
        </div>

        <div style="margin-top: 30px;">
            <button type="submit" class="btn btn-primary" style="background: var(--brand-orange);">Guardar Cambios</button>
        </div>
    </form>
</div>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>
