<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<div class="page-header">
    <h1>Informe de Integridad</h1>
    <a href="<?php echo URLROOT; ?>/admin/security" class="btn btn-outline">Volver al Dashboard</a>
</div>

<div class="card">
    <?php if (empty($results['added']) && empty($results['modified']) && empty($results['missing']) && empty($results['suspicious'])): ?>
        <div style="text-align: center; padding: 40px;">
            <i data-lucide="check-circle" style="width: 48px; height: 48px; color: #059669; margin-bottom: 20px;"></i>
            <h2 style="color: #059669;">Sistema Íntegro</h2>
            <p style="color: var(--text-muted);">No se detectaron cambios en los archivos críticos desde la última línea base.</p>
        </div>
    <?php else: ?>
        
        <?php if (!empty($results['suspicious'])): ?>
            <div style="background: #fef2f2; border: 1px solid #fecaca; padding: 20px; border-radius: 8px; margin-bottom: 25px;">
                <h3 style="color: #991b1b; margin-bottom: 10px;"><i data-lucide="alert-octagon" style="vertical-align: middle;"></i> ¡ALERTA CRÍTICA!</h3>
                <p style="font-size: 14px; color: #991b1b; margin-bottom: 10px;">Se han detectado archivos sospechosos que podrían indicar una infiltración:</p>
                <ul style="color: #991b1b; font-size: 13px; font-family: monospace;">
                    <?php foreach ($results['suspicious'] as $s): ?>
                        <li><?= e($s['path']) ?> (<?= e($s['reason']) ?>)</li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div style="display: grid; gap: 20px;">
            <?php if (!empty($results['modified'])): ?>
                <div style="border-left: 4px solid #f59e0b; padding-left: 15px;">
                    <h4 style="color: #92400e;">Archivos Modificados (<?php echo count($results['modified']); ?>)</h4>
                    <ul style="font-size: 12px; font-family: monospace; color: var(--text-muted); margin-top: 10px;">
                        <?php foreach ($results['modified'] as $f): ?><li><?= e($f) ?></li><?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php if (!empty($results['added'])): ?>
                <div style="border-left: 4px solid #3b82f6; padding-left: 15px;">
                    <h4 style="color: #1e40af;">Archivos Nuevos (<?php echo count($results['added']); ?>)</h4>
                    <ul style="font-size: 12px; font-family: monospace; color: var(--text-muted); margin-top: 10px;">
                        <?php foreach ($results['added'] as $f): ?><li><?= e($f) ?></li><?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php if (!empty($results['missing'])): ?>
                <div style="border-left: 4px solid #ef4444; padding-left: 15px;">
                    <h4 style="color: #991b1b;">Archivos Faltantes (<?php echo count($results['missing']); ?>)</h4>
                    <ul style="font-size: 12px; font-family: monospace; color: var(--text-muted); margin-top: 10px;">
                        <?php foreach ($results['missing'] as $f): ?><li><?= e($f) ?></li><?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </div>

    <?php endif; ?>
</div>

<div style="margin-top: 20px; text-align: right; color: #999; font-size: 12px;">
    Escaneo completado el <?php echo date('Y-m-d H:i:s'); ?>
</div>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>
