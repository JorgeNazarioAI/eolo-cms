<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<div class="page-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1>Registro de Auditoría</h1>
    <div style="display: flex; gap: 10px;">
        <button onclick="document.getElementById('settingsModal').style.display = 'flex'" class="btn btn-outline" style="display: flex; align-items: center; gap: 8px;">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"></path><circle cx="12" cy="12" r="3"></circle></svg>
            Configuración
        </button>
        <form action="<?php echo URLROOT; ?>/admin/audit/reset" method="POST" onsubmit="return confirm('¿Está seguro de que desea eliminar todos los registros de auditoría? Esta acción no se puede deshacer.')">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-outline" style="color: #ef4444; border-color: #fecaca; display: flex; align-items: center; gap: 8px;">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"></path><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"></path><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                Limpiar Registros
            </button>
        </form>
    </div>
</div>

<?php if (isset($_GET['success'])): ?>
    <div style="background: #d1fae5; color: #065f46; padding: 15px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #10b981;">
        <?php 
            if($_GET['success'] === 'reset') echo 'Todos los registros han sido eliminados correctamente.';
            if($_GET['success'] === 'settings') echo 'La configuración de retención ha sido guardada.';
        ?>
    </div>
<?php endif; ?>

<div style="margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
    <div style="background: var(--white); padding: 10px 15px; border-radius: 4px; border: 1px solid var(--border-color); color: var(--text-muted); font-size: 13px; flex-grow: 1;">
        Mostrando los últimos registros del sistema.
    </div>
    <?php if ($data['settings'] && $data['settings']->retention_days > 0): ?>
        <div style="background: #eff6ff; padding: 10px 15px; border-radius: 4px; border: 1px solid #bfdbfe; color: #1e40af; font-size: 13px;">
            <strong>Limpieza automática:</strong> Cada <?= (int)$data['settings']->retention_days ?> días.
        </div>
    <?php endif; ?>
</div>

<div class="card">
    <table style="width: 100%; border-collapse: collapse;">
        <thead>
            <tr style="border-bottom: 2px solid var(--border-color); text-align: left;">
                <th scope="col" style="padding: 15px 10px;">Usuario</th>
                <th scope="col" style="padding: 15px 10px;">Acción</th>
                <th scope="col" style="padding: 15px 10px;">Entidad</th>
                <th scope="col" style="padding: 15px 10px;">Fecha</th>
                <th scope="col" style="padding: 15px 10px;">Detalles</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($logs as $log): ?>
            <tr style="border-bottom: 1px solid var(--border-color);">
                <td style="padding: 15px 10px;">
                    <span style="font-weight: 600;">
                        <?= e($log->user_name ?? 'Sistema') ?>
                    </span>
                </td>
                <td style="padding: 15px 10px;">
                    <span
                        style="font-size: 11px; font-weight: 700; background: <?php echo ($log->action === 'DELETE') ? '#fee2e2' : '#f0f9ff'; ?>; color: <?php echo ($log->action === 'DELETE') ? '#ef4444' : '#0369a1'; ?>; padding: 4px 8px; border-radius: 4px;">
                        <?= e($log->action) ?>
                    </span>
                </td>
                <td style="padding: 15px 10px; color: var(--text-muted);">
                    <?= e($log->entity) ?> (ID:
                    <?= (int)$log->entity_id ?>)
                </td>
                <td style="padding: 15px 10px; font-size: 13px; color: var(--text-muted);">
                    <?= e(date('d/m/Y H:i', strtotime($log->created_at))) ?>
                </td>
                <td style="padding: 15px 10px;">
                    <?php if (!empty($log->diff_json)): ?>
                    <?php
                    // Pass the raw JSON string to JS via a data-attribute.
                    // The button's onclick parses it — no eval, no innerHTML.
                    ?>
                    <button class="btn btn-outline audit-detail-btn" style="font-size: 11px; padding: 4px 10px;"
                            data-json="<?= e($log->diff_json) ?>">
                        Ver Detalle
                    </button>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<!-- Modal para Detalles -->
<div id="auditModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; justify-content: center; align-items: center;">
    <div style="background: var(--white); padding: 25px; border-radius: 8px; width: 500px; max-width: 90%; max-height: 80vh; overflow-y: auto; box-shadow: 0 10px 25px rgba(0,0,0,0.1);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h2 style="font-size: 18px; margin: 0;">Detalles del Evento</h2>
            <button onclick="document.getElementById('auditModal').style.display = 'none'" style="border: none; background: none; cursor: pointer; font-size: 20px;">&times;</button>
        </div>
        <pre id="auditJson" style="background: var(--bg-light); padding: 15px; border-radius: 6px; border: 1px solid var(--border-color); font-family: monospace; font-size: 12px; white-space: pre-wrap;"></pre>
    </div>
</div>

<!-- Modal para Configuración -->
<div id="settingsModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; justify-content: center; align-items: center;">
    <div style="background: var(--white); padding: 30px; border-radius: 12px; width: 450px; max-width: 90%; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
            <h2 style="font-size: 20px; font-weight: 700; color: var(--text-main); margin: 0;">Configuración de Auditoría</h2>
            <button onclick="document.getElementById('settingsModal').style.display = 'none'" style="border: none; background: var(--bg-light); cursor: pointer; font-size: 18px; width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: #6b7280;">&times;</button>
        </div>
        
        <form action="<?php echo URLROOT; ?>/admin/audit/settings" method="POST">
            <?= csrf_field() ?>
            <div class="form-group" style="margin-bottom: 25px;">
                <label style="display: block; margin-bottom: 10px; font-weight: 600; color: var(--text-muted);">Días de Retención</label>
                <select name="retention_days" style="width: 100%; padding: 12px; border: 1px solid #d1d5db; border-radius: 8px; background-color: var(--bg-light); font-size: 15px;">
                    <option value="0" <?php echo ($data['settings'] && $data['settings']->retention_days == 0) ? 'selected' : ''; ?>>Mantener siempre (Sin límite)</option>
                    <option value="7" <?php echo ($data['settings'] && $data['settings']->retention_days == 7) ? 'selected' : ''; ?>>7 días (1 semana)</option>
                    <option value="15" <?php echo ($data['settings'] && $data['settings']->retention_days == 15) ? 'selected' : ''; ?>>15 días</option>
                    <option value="30" <?php echo ($data['settings'] && $data['settings']->retention_days == 30) ? 'selected' : ''; ?>>30 días (1 mes)</option>
                    <option value="60" <?php echo ($data['settings'] && $data['settings']->retention_days == 60) ? 'selected' : ''; ?>>60 días (2 meses)</option>
                    <option value="90" <?php echo ($data['settings'] && $data['settings']->retention_days == 90) ? 'selected' : ''; ?>>90 días (3 meses)</option>
                    <option value="180" <?php echo ($data['settings'] && $data['settings']->retention_days == 180) ? 'selected' : ''; ?>>180 días (6 meses)</option>
                </select>
                <p style="font-size: 12px; color: #6b7280; margin-top: 8px; line-height: 1.5;">
                    Los registros más antiguos que este período se eliminarán automáticamente cada vez que se acceda a esta página.
                </p>
            </div>

            <div style="display: flex; gap: 12px; margin-top: 10px;">
                <button type="button" onclick="document.getElementById('settingsModal').style.display = 'none'" class="btn btn-outline" style="flex: 1; justify-content: center;">Cancelar</button>
                <button type="submit" class="btn btn-primary" style="flex: 1; justify-content: center; background: var(--brand-orange); border: none;">Guardar Cambios</button>
            </div>
        </form>
    </div>
</div>

<script nonce="<?= csp_nonce() ?>">
document.querySelectorAll('.audit-detail-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        let pretty;
        try {
            pretty = JSON.stringify(JSON.parse(btn.dataset.json), null, 2);
        } catch (e) {
            pretty = btn.dataset.json;
        }
        document.getElementById('auditJson').textContent = pretty;
        document.getElementById('auditModal').style.display = 'flex';
    });
});

window.onclick = function(event) {
    let auditModal = document.getElementById('auditModal');
    let settingsModal = document.getElementById('settingsModal');
    if (event.target == auditModal) {
        auditModal.style.display = "none";
    }
    if (event.target == settingsModal) {
        settingsModal.style.display = "none";
    }
}
</script>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>