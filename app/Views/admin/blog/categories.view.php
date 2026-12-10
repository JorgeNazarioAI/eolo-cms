<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<div class="page-header" style="margin-bottom: 20px;">
    <h1><?php echo htmlspecialchars($title); ?></h1>
</div>

<?php if (isset($_GET['success'])): ?>
    <div style="background: #d1fae5; color: #065f46; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
        <i data-lucide="check-circle" style="width: 18px; vertical-align: middle;"></i> Acción completada con éxito.
    </div>
<?php endif; ?>

<div style="display: grid; grid-template-columns: 1fr 2fr; gap: 30px;">
    
    <!-- Formulario para Añadir Categoría -->
    <div class="card" style="padding: 20px; align-self: start;">
        <h3 style="margin-top: 0; margin-bottom: 20px; font-size: 16px;">Añadir Nueva Categoría</h3>
        <form action="<?php echo URLROOT; ?>/admin/blog/categories/save" method="POST">
            <?= csrf_field() ?>
            <div class="form-group" style="margin-bottom: 15px;">
                <label style="display: block; margin-bottom: 8px; font-weight: bold;">Nombre *</label>
                <input type="text" name="name" required style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 6px;">
            </div>
            
            <div class="form-group" style="margin-bottom: 15px;">
                <label style="display: block; margin-bottom: 8px; font-weight: bold;">Categoría Padre</label>
                <select name="parent_id" style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 6px;">
                    <option value="">Ninguna</option>
                    <?php foreach($categories as $cat): ?>
                        <option value="<?php echo $cat->id; ?>"><?php echo htmlspecialchars($cat->name); ?></option>
                    <?php endforeach; ?>
                </select>
                <small style="color: var(--text-muted); margin-top: 5px; display: block;">Las categorías pueden tener jerarquía.</small>
            </div>
            
            <button type="submit" class="btn btn-primary" style="width: 100%; justify-content: center;">
                Añadir Categoría
            </button>
        </form>
    </div>

    <!-- Lista de Categorías -->
    <div class="card" style="padding: 20px;">
        <h3 style="margin-top: 0; margin-bottom: 20px; font-size: 16px;">Listado de Categorías</h3>
        <table class="table" style="width: 100%; border-collapse: collapse;">
            <thead>
                <tr style="border-bottom: 2px solid #e2e8f0; text-align: left;">
                    <th style="padding: 12px; color: var(--text-muted);">Nombre</th>
                    <th style="padding: 12px; color: var(--text-muted);">Padre</th>
                    <th style="padding: 12px; text-align: right; color: var(--text-muted);">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($categories)): ?>
                <tr>
                    <td colspan="3" style="padding: 30px; text-align: center; color: var(--text-muted);">No hay categorías creadas.</td>
                </tr>
                <?php else: ?>
                    <?php foreach($categories as $cat): ?>
                    <tr style="border-bottom: 1px solid #f1f5f9;">
                        <td style="padding: 12px;">
                            <strong style="color: var(--text-main); font-size: 14px;"><?php echo htmlspecialchars($cat->name); ?></strong>
                            <div style="font-size: 12px; color: var(--text-muted);">/blog/categoria/<?php echo htmlspecialchars($cat->slug); ?></div>
                        </td>
                        <td style="padding: 12px; color: var(--text-muted); font-size: 13px;">
                            <?php echo htmlspecialchars($cat->parent_name ?? '-'); ?>
                        </td>
                        <td style="padding: 12px; text-align: right;">
                            <form action="<?php echo URLROOT; ?>/admin/blog/categories/delete/<?= (int)$cat->id ?>" method="POST" style="display:inline;" onsubmit="return confirm('¿Eliminar esta categoría?');">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-danger" style="padding: 4px 8px; font-size: 12px; background: #fee2e2; color: #b91c1c; border-color: #fecaca;">
                                    <i data-lucide="trash-2" style="width: 14px;"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

</div>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>
