<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<div class="page-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h1><?php echo htmlspecialchars($title); ?></h1>
    <a href="<?php echo URLROOT; ?>/admin/blog/create" class="btn btn-primary" style="display: flex; align-items: center; gap: 8px;">
        <i data-lucide="plus-circle" class="u-icon-18"></i> Añadir Nuevo
    </a>
</div>

<?php if (isset($_GET['success'])): ?>
    <div style="background: #d1fae5; color: #065f46; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
        <i data-lucide="check-circle" style="width: 18px; vertical-align: middle;"></i> Acción completada con éxito.
    </div>
<?php endif; ?>

<div class="card" style="padding: 20px;">
    <table class="table" style="width: 100%; border-collapse: collapse;">
        <thead>
            <tr style="border-bottom: 2px solid var(--border-color); text-align: left;">
                <th scope="col" style="padding: 12px; color: var(--text-muted);">Título</th>
                <th scope="col" style="padding: 12px; color: var(--text-muted);">Autor</th>
                <th scope="col" style="padding: 12px; color: var(--text-muted);">Estado</th>
                <th scope="col" style="padding: 12px; color: var(--text-muted);">Fecha</th>
                <th scope="col" style="padding: 12px; text-align: right; color: var(--text-muted);">Acciones</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($posts)): ?>
            <tr>
                <td colspan="5" style="padding: 30px; text-align: center; color: var(--text-muted);">
                    No hay artículos todavía. <a href="<?php echo URLROOT; ?>/admin/blog/create" style="color: var(--text-main);">Crea el primero.</a>
                </td>
            </tr>
            <?php else: ?>
                <?php foreach($posts as $post): ?>
                <tr style="border-bottom: 1px solid var(--border-color);">
                    <td style="padding: 15px;">
                        <strong style="color: var(--text-main); font-size: 15px;"><?php echo htmlspecialchars($post->title); ?></strong>
                        <div style="font-size: 12px; color: var(--text-muted); margin-top: 4px;">/blog/<?php echo htmlspecialchars($post->slug); ?></div>
                    </td>
                    <td style="padding: 15px; color: var(--text-main); font-size: 14px;">
                        <?php echo htmlspecialchars($post->author_name ?? 'Desconocido'); ?>
                    </td>
                    <td style="padding: 15px;">
                        <?php if ($post->status === 'published'): ?>
                            <span style="background: #dcfce7; color: #166534; padding: 4px 8px; border-radius: 4px; font-size: 12px; font-weight: bold;">Publicado</span>
                        <?php else: ?>
                            <span style="background: var(--bg-light); color: var(--text-muted); padding: 4px 8px; border-radius: 4px; font-size: 12px; font-weight: bold;">Borrador</span>
                        <?php endif; ?>
                    </td>
                    <td style="padding: 15px; color: var(--text-muted); font-size: 13px;">
                        <?php echo $post->published_at ? date('d/m/Y', strtotime($post->published_at)) : '-'; ?>
                    </td>
                    <td style="padding: 15px; text-align: right;">
                        <a href="<?php echo URLROOT; ?>/admin/blog/edit/<?php echo $post->id; ?>" class="btn btn-secondary" style="padding: 6px 12px; font-size: 13px;">
                            <i data-lucide="edit-3" class="u-icon-14"></i> Editar
                        </a>
                        <form action="<?php echo URLROOT; ?>/admin/blog/delete/<?php echo $post->id; ?>" method="POST" style="display:inline;" onsubmit="return confirm('¿Seguro que deseas eliminar este artículo? Esta acción no se puede deshacer.');">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-danger" style="padding: 6px 12px; font-size: 13px; background: #fee2e2; color: #b91c1c; border-color: #fecaca;">
                                <i data-lucide="trash-2" class="u-icon-14"></i>
                            </button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>
