<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<div class="page-header">
    <h1>Actualización de Sistema</h1>
</div>

<?php if (isset($_GET['success'])): ?>
    <div style="background: #d1fae5; color: #065f46; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
        <i data-lucide="check-circle" style="width: 18px; vertical-align: middle;"></i> Actualización aplicada correctamente.
    </div>
<?php endif; ?>
<?php if (!empty($_GET['error'])): ?>
    <div style="background: #fef2f2; color: #991b1b; padding: 15px; border-radius: 8px; margin-bottom: 20px; border: 1px solid #fecaca;">
        <i data-lucide="alert-triangle" style="width: 18px; vertical-align: middle;"></i> <?= e($_GET['error']) ?>
    </div>
<?php endif; ?>

<?php if (empty($upload_enabled)): ?>
    <div style="background: #fef3c7; color: #92400e; padding: 18px; border-radius: 8px; margin-bottom: 20px; border: 1px solid #fcd34d;">
        <strong>Actualización por upload deshabilitada.</strong>
        Por seguridad, esta función requiere habilitar <code>CMS_ALLOW_UPDATE_UPLOAD</code> y configurar <code>CMS_UPDATE_PUBLIC_KEY</code> en <code>config/config.php</code>.
        Mientras no esté implementada la firma criptográfica del paquete, deja esta opción <strong>desactivada</strong> y aplica las actualizaciones por SSH/SFTP.
    </div>
<?php endif; ?>

<div class="card" style="display: flex; gap: 30px; align-items: center;">
    <div style="flex: 1;">
        <h3 style="margin-bottom: 10px; color: var(--text-main);">Estado Actual</h3>
        <p style="color: var(--text-muted); font-size: 14px;">Versión instalada: <strong style="color: var(--brand-navy);"><?php echo $current_version; ?></strong></p>
    </div>
    <div style="text-align: right;">
        <span class="tag" style="background: #f1f5f9; color: #64748b; padding: 8px 12px; font-size: 13px;">
            <i data-lucide="info" style="width: 14px; height: 14px; display: inline-block; vertical-align: text-bottom;"></i> Modo de actualización manual por ZIP
        </span>
    </div>
</div>

<div class="card" style="border-top: 4px solid var(--brand-orange);">
    <h3 style="margin-bottom: 20px;">Subir Paquete de Actualización</h3>
    
    <div style="background: #f8fafc; padding: 20px; border-radius: 8px; margin-bottom: 25px;">
        <h4 style="font-size: 14px; margin-bottom: 15px; text-transform: uppercase; letter-spacing: 1px; color: var(--text-main);">Arquitectura de Actualización Segura:</h4>
        
        <div style="margin-bottom: 15px;">
            <div style="background: #fff; border: 1px solid #e2e8f0; padding: 15px; border-radius: 6px;">
                <h5 style="color: #0369a1; margin-bottom: 10px; font-size: 13px; display: flex; align-items: center; gap: 5px;">
                    <i data-lucide="refresh-cw" style="width: 14px;"></i> Carpetas Actualizadas (Core)
                </h5>
                <ul style="padding-left: 20px; font-size: 13px; color: var(--text-muted); margin: 0; line-height: 1.6;">
                    <li><code>app/</code> - Lógica PHP (Controladores, Modelos, Vistas del admin)</li>
                    <li><code>css/</code>, <code>js/</code>, <code>imag/</code> - Estilos, scripts e iconos del backend</li>
                    <li><code>index.php</code> - Punto de entrada principal</li>
                </ul>
            </div>
        </div>
        
        <p style="font-size: 13px; color: var(--text-muted); margin: 0;">
            <i data-lucide="info" style="width: 14px; vertical-align: middle;"></i> Sube el archivo <strong>.zip</strong> oficial. El sistema sobrescribirá el código core de forma limpia sin tocar tus contenidos.
        </p>
    </div>

    <div style="background: #fffbeb; border: 1px solid #fde68a; padding: 15px; border-radius: 8px; margin-bottom: 25px; display: flex; gap: 15px; align-items: center;">
        <i data-lucide="shield-check" style="color: #d97706; width: 32px; height: 32px;"></i>
        <p style="font-size: 13px; color: #92400e;">
            <strong>Proceso Seguro:</strong> Antes de aplicar los cambios, el sistema realizará automáticamente un **Rollback Snapshot** completo para que puedas revertir si es necesario.
        </p>
    </div>

    <form action="<?php echo URLROOT; ?>/admin/update/upload" method="POST" enctype="multipart/form-data" id="updateForm" <?= empty($upload_enabled) ? 'style="opacity:.5;pointer-events:none;"' : '' ?>>
        <?= csrf_field() ?>
        <div class="form-group" style="margin-bottom: 20px;">
            <label>Seleccionar archivo .zip de actualización</label>
            <input type="file" name="update_zip" accept=".zip" required style="width: 100%; padding: 10px; border: 1px dashed #ccc; border-radius: 6px;" <?= empty($upload_enabled) ? 'disabled' : '' ?>>
        </div>
        <div class="form-group" style="margin-bottom: 20px;">
            <label>SHA-256 oficial del paquete (64 caracteres hex)</label>
            <input type="text" name="expected_sha256" pattern="[a-fA-F0-9]{64}" placeholder="ej: 9f2c…" required style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 6px; font-family: monospace;" <?= empty($upload_enabled) ? 'disabled' : '' ?>>
            <small style="color: var(--text-muted); display:block; margin-top:6px;">El sistema rechazará el ZIP si su hash no coincide exactamente con este valor.</small>
        </div>
        <div class="form-group">
            <label for="updateSignature">Firma Ed25519 oficial (Base64)</label>
            <input type="text" name="update_signature" id="updateSignature" maxlength="88" required
                   autocomplete="off" spellcheck="false" <?= empty($upload_enabled) ? 'disabled' : '' ?>>
        </div>
        <button type="submit" class="btn btn-primary" style="width: 100%; justify-content: center; padding: 15px;" id="submitBtn" <?= empty($upload_enabled) ? 'disabled' : '' ?>>
            <i data-lucide="upload-cloud" style="width: 20px;"></i> Aplicar Actualización Ahora
        </button>
    </form>
    
    <div id="loadingMsg" style="display: none; text-align: center; margin-top: 20px;">
        <div class="spinner" style="margin-bottom: 10px;"></div>
        <p style="color: var(--brand-orange); font-weight: 700;">Aplicando cambios y creando punto de restauración... No cierres esta ventana.</p>
    </div>
</div>

<script nonce="<?= csp_nonce() ?>">
    document.getElementById('updateForm').onsubmit = function() {
        document.getElementById('submitBtn').disabled = true;
        document.getElementById('submitBtn').style.opacity = '0.5';
        document.getElementById('loadingMsg').style.display = 'block';
    };
</script>

<style nonce="<?= csp_nonce() ?>">
    .spinner {
        width: 40px;
        height: 40px;
        border: 4px solid #f3f3f3;
        border-top: 4px solid var(--brand-orange);
        border-radius: 50%;
        animation: spin 1s linear infinite;
        margin: 0 auto;
    }
    @keyframes spin {
        0% { transform: rotate(0deg); }
        100% { transform: rotate(360deg); }
    }
</style>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>
