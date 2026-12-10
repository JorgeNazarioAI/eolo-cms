<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<div class="page-header">
    <h1>Gestión de Backups</h1>
    <div style="display: flex; gap: 10px;">
        <form action="<?php echo URLROOT; ?>/admin/backups/create" method="POST" style="display: flex; gap: 10px; align-items: center;">
            <?= csrf_field() ?>
            <label style="font-size: 13px; color: var(--text-muted);">
                <input type="checkbox" name="include_db" checked> SQL
            </label>
            <label style="font-size: 13px; color: var(--text-muted);">
                <input type="checkbox" name="include_files" checked> Archivos
            </label>
            <button type="submit" class="btn btn-primary" style="background: var(--brand-orange);">Crear Backup</button>
        </form>
    </div>
</div>

<?php if (isset($_GET['success'])): ?>
    <div style="background: #d1fae5; color: #065f46; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
        Backup creado con éxito.
    </div>
<?php endif; ?>

<?php if (isset($_GET['restored'])): ?>
    <div style="background: #d1fae5; color: #065f46; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
        El sistema ha sido restaurado con éxito. Se creó un backup automático previo por seguridad.
    </div>
<?php endif; ?>

<?php if (isset($_GET['deleted'])): ?>
    <div style="background: #fee2e2; color: #991b1b; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
        Backup eliminado permanentemente.
    </div>
<?php endif; ?>

<div class="card">
    <table style="width: 100%; border-collapse: collapse;">
        <thead>
            <tr style="border-bottom: 2px solid var(--border-color); text-align: left;">
                <th scope="col" style="padding: 15px 10px;">Archivo</th>
                <th scope="col" style="padding: 15px 10px;">Tamaño</th>
                <th scope="col" style="padding: 15px 10px;">Fecha</th>
                <th scope="col" style="padding: 15px 10px; text-align: right;">Acciones</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($backups as $backup): ?>
            <tr style="border-bottom: 1px solid var(--border-color); <?php echo $backup['is_rollback'] ? 'background: rgba(245, 158, 11, 0.03);' : ''; ?>">
                <td style="padding: 15px 10px; font-weight: 500; font-family: monospace;">
                    <?php if ($backup['is_rollback']): ?>
                        <span class="tag" style="background: #fef3c7; color: #92400e; margin-bottom: 5px; display: inline-block;">Rollback AUTO</span><br>
                    <?php endif; ?>
                    <?= e($backup['filename']) ?>
                </td>
                <td style="padding: 15px 10px;"><?= e((string)round($backup['size'] / 1024 / 1024, 2)) ?> MB</td>
                <td style="padding: 15px 10px;"><?= e($backup['date']) ?></td>
                <td style="padding: 15px 10px; text-align: right; display: flex; gap: 5px; justify-content: flex-end;">
                    <a href="<?php echo URLROOT; ?>/admin/backups/download/<?= e($backup['filename']) ?>" class="btn btn-outline" style="padding: 6px 12px; font-size: 12px;" data-tooltip="Descargar archivo">
                        <i data-lucide="download" class="u-icon-14"></i>
                    </a>
                    <?php if ($_SESSION['user_role'] === 'SUPER_ADMIN'): ?>
                    <form method="POST" action="<?php echo URLROOT; ?>/admin/backups/restore/<?php echo e($backup['filename']); ?>" style="display:inline;" onsubmit="return confirm('¿Está seguro de restaurar este backup? El sistema se sobrescribirá por completo.');">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline" style="padding: 6px 12px; font-size: 12px; border-color: #10b981; color: #10b981;" data-tooltip="Restaurar este punto">
                            <i data-lucide="rotate-ccw" class="u-icon-14"></i> Restaurar
                        </button>
                    </form>
                    <form method="POST" action="<?php echo URLROOT; ?>/admin/backups/delete/<?php echo e($backup['filename']); ?>" style="display:inline;" onsubmit="return confirm('¿Seguro que desea eliminar?');">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline" style="padding: 6px 12px; font-size: 12px; border-color: #ef4444; color: #ef4444;" data-tooltip="Eliminar para siempre">
                            <i data-lucide="trash-2" class="u-icon-14"></i>
                        </button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($backups)): ?>
            <tr>
                <td colspan="4" style="padding: 40px; text-align: center; color: var(--text-muted);">No hay backups disponibles.</td>
            </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<div class="card" style="margin-top: 30px; background: #fffbeb; border-left: 5px solid #f59e0b;">
    <h3 style="font-size: 16px; margin-bottom: 10px;"><i data-lucide="alert-triangle" style="width: 18px; vertical-align: middle;"></i> Sistema de Rollback</h3>
    <p style="font-size: 14px; color: #92400e;">Al restaurar cualquier backup, el sistema crea automáticamente un punto de <b>Rollback AUTO</b> con el estado actual. Esto te permite deshacer la restauración si algo no sale como esperabas.</p>
</div>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>
