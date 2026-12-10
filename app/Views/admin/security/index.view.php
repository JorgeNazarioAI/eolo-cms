<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<div class="page-header">
    <h1>Security Dashboard</h1>
</div>

<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 30px;">
    <!-- Integrity Component -->
    <div class="card">
        <h3 style="margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
            <i data-lucide="shield-check"></i> Integridad de Archivos
        </h3>
        <p style="font-size: 14px; color: var(--text-muted); margin-bottom: 25px;">
            El sistema monitorea cambios no autorizados en el código fuente comparando el estado actual con una "línea base" de confianza.
        </p>

        <?php if ($has_baseline): ?>
            <div style="background: #eff6ff; border: 1px solid #bfdbfe; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
                <p style="font-size: 13px; color: #1e40af;">
                    <strong>Estado:</strong> Línea base establecida. Puedes ejecutar un escaneo en cualquier momento.
                </p>
            </div>
            <div style="display: flex; gap: 10px;">
                <a href="<?php echo URLROOT; ?>/admin/security/run-scan" class="btn btn-primary">Iniciar Escaneo</a>
                <?php if ($_SESSION['user_role'] === 'SUPER_ADMIN'): ?>
                    <a href="<?php echo URLROOT; ?>/admin/security/set-baseline" class="btn btn-outline" onclick="return confirm('¿Actualizar la línea base con el estado actual de los archivos?')">Actualizar Base</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div style="background: #fff7ed; border: 1px solid #ffedd5; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
                <p style="font-size: 13px; color: #9a3412;">
                    <strong>Atención:</strong> No se ha establecido una línea base de integridad.
                </p>
            </div>
            <?php if ($_SESSION['user_role'] === 'SUPER_ADMIN'): ?>
                <a href="<?php echo URLROOT; ?>/admin/security/set-baseline" class="btn btn-primary">Establecer Línea Base</a>
            <?php else: ?>
                <p style="color: var(--text-muted); font-size: 13px;">Se requiere un SUPER_ADMIN para inicializar la seguridad.</p>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <!-- Login Security -->
    <div class="card">
        <h3 style="margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
            <i data-lucide="key"></i> Seguridad de Acceso
        </h3>
        <ul style="list-style: none; padding: 0;">
            <li style="display: flex; justify-content: space-between; padding: 12px 0; border-bottom: 1px solid var(--border-color);">
                <span style="font-size: 14px;">Protección Brute-Force</span>
                <span class="tag tag-success">ACTIVO</span>
            </li>
            <li style="display: flex; justify-content: space-between; padding: 12px 0; border-bottom: 1px solid var(--border-color);">
                <span style="font-size: 14px;">Secure Sessions (HTTPOnly)</span>
                <span class="tag tag-success">ACTIVO</span>
            </li>
            <li style="display: flex; justify-content: space-between; padding: 12px 0;">
                <span style="font-size: 14px;">CSRF Protection</span>
                <span class="tag tag-success">ACTIVO</span>
            </li>
        </ul>
    </div>
</div>

<div class="card" style="margin-top: 30px;">
    <h3 class="u-mb-20">Seguridad de Encabezados (HTTP Headers)</h3>
    <table style="width: 100%; font-size: 14px;">
        <tr style="background: var(--bg-light);">
            <td style="padding: 10px; font-weight: 600;">Header</td>
            <td style="padding: 10px; font-weight: 600;">Estado</td>
        </tr>
        <tr>
            <td style="padding: 10px; font-family: monospace;">X-Frame-Options: DENY</td>
            <td style="padding: 10px; color: #059669;">Protegido contra Clickjacking</td>
        </tr>
        <tr>
            <td style="padding: 10px; font-family: monospace;">Content-Security-Policy</td>
            <td style="padding: 10px; color: #059669;">Restringido a dominios permitidos</td>
        </tr>
        <tr>
            <td style="padding: 10px; font-family: monospace;">X-Content-Type-Options</td>
            <td style="padding: 10px; color: #059669;">MIME-Sniffing desactivado</td>
        </tr>
    </table>
</div>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>
