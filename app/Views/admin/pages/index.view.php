<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<div class="page-header">
    <h1>Todas las Páginas</h1>
    <div style="display: flex; gap: 10px; align-items: center;">
        <a href="<?php echo URLROOT; ?>/admin/pages/trash" class="btn" style="background: var(--bg-light); color: var(--text-muted);">
            <i data-lucide="trash"></i> Ver Papelera
        </a>
        <a href="<?php echo URLROOT; ?>/admin/pages/create" class="btn btn-primary">
            <i data-lucide="plus"></i> Crear Nueva
        </a>
    </div>
</div>

<div class="card">
    <table style="width: 100%; border-collapse: collapse; margin-top: 10px;">
        <thead>
            <tr style="border-bottom: 2px solid var(--border-color); text-align: left;">
                <th scope="col" style="padding: 15px 10px;">Título</th>
                <th scope="col" style="padding: 15px 10px;">Slug</th>
                <th scope="col" style="padding: 15px 10px;">Estado</th>
                <th scope="col" style="padding: 15px 10px;">Creada</th>
                <th scope="col" style="padding: 15px 10px; text-align: right;">Acciones</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($pages as $page): ?>
            <tr style="border-bottom: 1px solid var(--border-color);">
                <td style="padding: 15px 10px; font-weight: 600;">
                    <?= e($page->title) ?>
                </td>
                <td style="padding: 15px 10px; color: var(--text-muted); font-size: 14px;">/
                    <?= e($page->slug) ?>
                </td>
                <td style="padding: 15px 10px;">
                    <span class="tag <?php echo ($page->status === 'PUBLISHED') ? 'tag-success' : ''; ?>"
                        style="background: <?php echo ($page->status === 'PUBLISHED') ? '#d1fae5' : '#eee'; ?>; color: <?php echo ($page->status === 'PUBLISHED') ? '#065f46' : '#666'; ?>;">
                        <?= e($page->status) ?>
                    </span>
                </td>
                <td style="padding: 15px 10px; color: var(--text-muted); font-size: 14px;">
                    <?= e(date('d/m/Y', strtotime($page->created_at))) ?>
                </td>
                <td style="padding: 15px 10px; text-align: right;">
                    <div style="display: flex; gap: 10px; justify-content: flex-end;">
                        <a href="<?= e(URLROOT . '/' . $page->slug) ?>" target="_blank"
                            style="color: var(--brand-orange);" title="Ver"><i data-lucide="external-link" class="u-icon-18"></i></a>
                        <a href="<?php echo URLROOT; ?>/admin/pages/edit/<?= (int)$page->id ?>"
                            style="color: var(--brand-navy);" title="Editar"><i data-lucide="edit" class="u-icon-18"></i></a>
                        <form method="POST" action="<?php echo URLROOT; ?>/admin/pages/delete/<?php echo (int)$page->id; ?>"
                              style="display:inline;"
                              onsubmit="return confirm('¿Mover esta página a la papelera? Podrás recuperarla más tarde.');">
                            <?= csrf_field() ?>
                            <button type="submit" style="background:none; border:0; padding:0; cursor:pointer; color:#ef4444;" title="Eliminar">
                                <i data-lucide="trash-2" class="u-icon-18"></i>
                            </button>
                        </form>
                    </div>
                </td>
            </tr>
            <?php
endforeach; ?>
        </tbody>
    </table>
</div>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>