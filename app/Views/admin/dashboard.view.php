<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<div class="page-header">
    <h1>Bienvenido de nuevo,
        <?= e($user->name) ?>
    </h1>
    <div class="actions">
        <a href="<?php echo URLROOT; ?>" target="_blank" class="btn btn-primary">
            <i data-lucide="external-link"></i> Ver Sitio
        </a>
    </div>
</div>

<div
    style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px; margin-bottom: 40px;">
    <div class="card" style="margin-bottom: 0;">
        <span style="display: block; font-size: 14px; color: var(--text-muted); margin-bottom: 5px;">Páginas</span>
        <h3 style="font-size: 28px; font-weight: 800;">5</h3>
    </div>
    <div class="card" style="margin-bottom: 0;">
        <span style="display: block; font-size: 14px; color: var(--text-muted); margin-bottom: 5px;">Archivos
            Media</span>
        <h3 style="font-size: 28px; font-weight: 800;">12</h3>
    </div>
    <div class="card" style="margin-bottom: 0;">
        <span style="display: block; font-size: 14px; color: var(--text-muted); margin-bottom: 5px;">Usuarios</span>
        <h3 style="font-size: 28px; font-weight: 800;">1</h3>
    </div>
</div>

<div class="card">
    <h3 style="margin-bottom: 20px;">Acciones Rápidas</h3>
    <div style="display: flex; gap: 15px;">
        <a href="<?php echo URLROOT; ?>/admin/pages/create" class="btn btn-primary"
            style="background: var(--brand-navy);">
            <i data-lucide="plus"></i> Nueva Página
        </a>
        <a href="<?php echo URLROOT; ?>/admin/media" class="btn btn-primary" style="background: var(--brand-navy);">
            <i data-lucide="upload"></i> Subir Media
        </a>
    </div>
</div>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>