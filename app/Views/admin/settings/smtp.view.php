<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<div class="page-header">
    <h1>Configuración de Correo (SMTP)</h1>
</div>

<?php if (isset($_GET['success'])): ?>
    <div style="background: #d1fae5; color: #065f46; padding: 15px; border-radius: 6px; margin-bottom: 20px;">
        Configuración de correo guardada exitosamente.
    </div>
<?php endif; ?>

<div class="card">
    <p style="margin-bottom: 25px; color: var(--text-muted); line-height: 1.5;">Configura los datos del servidor de correo para que los formularios de contacto se envíen de forma confiable a través de SMTP, evitando que lleguen a Spam.</p>

    <form action="<?php echo URLROOT; ?>/admin/settings/update-smtp" method="POST">
        <?= csrf_field() ?>
        <div class="form-group u-mb-20">
            <label for="host" style="font-weight: 600; display: block; margin-bottom: 8px;">Servidor SMTP (Host)</label>
            <input type="text" name="host" id="host" value="<?= e($smtp->host ?? '') ?>" placeholder="smtp.gmail.com o mail.tuempresa.com" style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px;" required>
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
            <div class="form-group">
                <label for="port" style="font-weight: 600; display: block; margin-bottom: 8px;">Puerto</label>
                <input type="text" name="port" id="port" value="<?= e($smtp->port ?? '587') ?>" placeholder="587 o 465" style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px;" required>
            </div>
            <div class="form-group">
                <label for="encryption" style="font-weight: 600; display: block; margin-bottom: 8px;">Encriptación</label>
                <select name="encryption" id="encryption" style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px;">
                    <option value="tls" <?php echo ($smtp->encryption ?? '') === 'tls' ? 'selected' : ''; ?>>TLS (Recomendado)</option>
                    <option value="ssl" <?php echo ($smtp->encryption ?? '') === 'ssl' ? 'selected' : ''; ?>>SSL</option>
                    <option value="none" <?php echo ($smtp->encryption ?? '') === 'none' ? 'selected' : ''; ?>>Ninguna</option>
                </select>
            </div>
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
            <div class="form-group">
                <label for="user" style="font-weight: 600; display: block; margin-bottom: 8px;">Usuario / Email</label>
                <input type="text" name="user" id="user" value="<?= e($smtp->user ?? '') ?>" placeholder="usuario@tunombre.com" style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px;" required>
            </div>
            <div class="form-group">
                <label for="pass" style="font-weight: 600; display: block; margin-bottom: 8px;">Contraseña</label>
                <input type="password" name="pass" id="pass" value="<?= e($smtp->pass ?? '') ?>" placeholder="********" autocomplete="new-password" style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px;" required>
            </div>
        </div>

        <hr style="margin: 30px 0; border: none; border-top: 1px solid var(--border-color);">

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
            <div class="form-group">
                <label for="from_email" style="font-weight: 600; display: block; margin-bottom: 8px;">Email del Remitente</label>
                <input type="email" name="from_email" id="from_email" value="<?= e($smtp->from_email ?? '') ?>" placeholder="no-reply@tuempresa.com" style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px;" required>
            </div>
            <div class="form-group">
                <label for="from_name" style="font-weight: 600; display: block; margin-bottom: 8px;">Nombre del Remitente</label>
                <input type="text" name="from_name" id="from_name" value="<?= e($smtp->from_name ?? SITENAME) ?>" placeholder="Eolo Web" style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px;" required>
            </div>
        </div>

        <div style="margin-top: 30px; text-align: right;">
            <button type="submit" class="btn btn-primary" style="background: var(--brand-orange); color: white; padding: 12px 24px; border: none; border-radius: 6px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 10px rgba(212, 117, 47, 0.3);">
                <i data-lucide="mail" class="u-icon-18"></i> Guardar Configuración
            </button>
        </div>
    </form>
</div>

<script nonce="<?= csp_nonce() ?>">
    lucide.createIcons();
</script>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>
