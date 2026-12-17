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
            <textarea name="message" rows="4" style="width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 8px; font-family: inherit;"><?= e($maintenance->message ?? '') ?></textarea>
        </div>

        <fieldset class="form-group">
            <legend>Acceso especial durante el mantenimiento</legend>
            <p>Las cuentas administrativas pueden entrar desde el panel. Para cambiar el acceso especial, confirma tu contraseña del panel.</p>
            <label for="bypass_action">Acción</label>
            <select id="bypass_action" name="bypass_action" class="input">
                <option value="keep">Conservar la configuración</option>
                <option value="replace">Configurar nuevas credenciales</option>
                <option value="retire">Retirar el acceso especial</option>
            </select>
            <label for="bypass_user">Nuevo usuario de acceso especial</label>
            <input id="bypass_user" name="bypass_user" class="input" type="text" maxlength="100" autocomplete="off">
            <label for="bypass_pass">Nueva contraseña de acceso especial</label>
            <input id="bypass_pass" name="bypass_pass" class="input" type="password" minlength="12" maxlength="72" autocomplete="new-password">
            <label for="account_password">Tu contraseña del panel</label>
            <input id="account_password" name="account_password" class="input" type="password" autocomplete="current-password">
        </fieldset>

        <div style="margin-top: 30px;">
            <button type="submit" class="btn btn-primary" style="background: var(--brand-orange);">Guardar Cambios</button>
        </div>
    </form>
</div>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>
