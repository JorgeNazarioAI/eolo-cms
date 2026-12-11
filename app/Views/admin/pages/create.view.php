<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<div class="page-header">
    <h1>Nueva Página</h1>
    <a href="<?php echo URLROOT; ?>/admin/pages" class="btn btn-outline">Cancelar</a>
</div>

<div class="card">
    <form action="<?php echo URLROOT; ?>/admin/pages/create" method="POST">
        <?= csrf_field() ?>
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
            <div class="form-group">
                <label for="title">Título de la Página</label>
                <input type="text" name="title" id="title" required placeholder="Ej: Nosotros">
            </div>
            <div class="form-group">
                <label for="slug">Slug (URL)</label>
                <input type="text" name="slug" id="slug" required placeholder="ej: nosotros">
            </div>
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
            <div class="form-group">
                <label for="status">Estado</label>
                <select name="status" id="status"
                    style="width: 100%; padding: 12px; border-radius: 6px; border: 1px solid var(--border-color);">
                    <option value="DRAFT">Borrador</option>
                    <option value="PUBLISHED">Publicado</option>
                </select>
            </div>
            <div class="form-group">
                <label for="layout">Layout</label>
                <select name="layout" id="layout"
                    style="width: 100%; padding: 12px; border-radius: 6px; border: 1px solid var(--border-color);">
                    <option value="default">Default</option>
                    <option value="full-width">Full Width</option>
                </select>
            </div>
        </div>

        <hr style="margin: 30px 0; border: 0; border-top: 1px solid var(--border-color);">

        <h3 class="u-mb-20">SEO (Opcional)</h3>
        <div class="form-group">
            <label for="meta_title">Meta Title</label>
            <input type="text" name="meta_title" id="meta_title" placeholder="Título para buscadores">
        </div>
        <div class="form-group">
            <label for="meta_desc">Meta Description</label>
            <textarea name="meta_desc" id="meta_desc"
                style="width: 100%; padding: 12px; border-radius: 6px; border: 1px solid var(--border-color); height: 100px;"
                placeholder="Descripción corta para buscadores"></textarea>
        </div>

        <div style="margin-top: 30px; text-align: right;">
            <button type="submit" class="btn btn-primary">Crear Página</button>
        </div>
    </form>
</div>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>