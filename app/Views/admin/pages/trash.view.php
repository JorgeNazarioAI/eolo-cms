<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<div class="page-header">
    <div style="display:flex; align-items:center; gap:15px;">
        <a href="<?php echo URLROOT; ?>/admin/pages" style="color: var(--text-muted);"><i
                data-lucide="arrow-left"></i></a>
        <h1>Papelera de Páginas</h1>
    </div>
</div>

<div class="card">
    <p style="margin-bottom: 20px; color: var(--text-muted); font-size: 14px;">Aquí se muestran las páginas eliminadas.
        Puedes restaurarlas o eliminarlas permanentemente.</p>

    <table style="width: 100%; border-collapse: collapse;">
        <thead>
            <tr style="border-bottom: 2px solid var(--border-color); text-align: left;">
                <th scope="col" style="padding: 15px 10px;">Título</th>
                <th scope="col" style="padding: 15px 10px;">Eliminada el</th>
                <th scope="col" style="padding: 15px 10px; text-align: right;">Acciones</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($pages)): ?>
            <tr>
                <td colspan="3" style="padding: 40px; text-align: center; color: var(--text-muted);">
                    <i data-lucide="trash-2" style="width: 48px; height: 48px; opacity: 0.2; margin-bottom: 15px;"></i>
                    <p>La papelera está vacía.</p>
                </td>
            </tr>
            <?php
else: ?>
            <?php foreach ($pages as $page): ?>
            <tr style="border-bottom: 1px solid var(--border-color);">
                <td style="padding: 15px 10px;">
                    <span style="font-weight: 600;">
                        <?= e($page->title) ?>
                    </span>
                    <div style="font-size: 12px; color: var(--text-muted);">/
                        <?= e($page->slug) ?>
                    </div>
                </td>
                <td style="padding: 15px 10px; color: var(--text-muted); font-size: 14px;">
                    <?= e(date('d/m/Y H:i', strtotime($page->deleted_at))) ?>
                </td>
                <td style="padding: 15px 10px; text-align: right;">
                    <div style="display: flex; gap: 15px; justify-content: flex-end; align-items: center;">
                        <form method="POST" action="<?php echo URLROOT; ?>/admin/pages/restore/<?php echo (int)$page->id; ?>" style="display:inline;">
                            <?= csrf_field() ?>
                            <button type="submit" style="background:none; border:0; padding:0; cursor:pointer; color:#10b981; font-size:14px; font-weight:600; display:flex; align-items:center; gap:5px;">
                                <i data-lucide="rotate-ccw" class="u-icon-16"></i> Restaurar
                            </button>
                        </form>
                        <form method="POST" action="<?php echo URLROOT; ?>/admin/pages/permanent-delete/<?php echo (int)$page->id; ?>"
                              style="display:inline;"
                              onsubmit="return confirm('¿Eliminar PERMANENTEMENTE? Esta acción no se puede deshacer.');">
                            <?= csrf_field() ?>
                            <button type="submit" style="background:none; border:0; padding:0; cursor:pointer; color:#ef4444; font-size:14px; font-weight:600; display:flex; align-items:center; gap:5px;">
                                <i data-lucide="trash-2" class="u-icon-16"></i> Eliminar Definitivamente
                            </button>
                        </form>
                    </div>
                </td>
            </tr>
            <?php
    endforeach; ?>
            <?php
endif; ?>
        </tbody>
    </table>
</div>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>