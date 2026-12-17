<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<!-- Native WYSIWYG Editor Styles -->


<div class="page-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <div>
        <a href="<?php echo URLROOT; ?>/admin/blog" style="color: var(--text-muted); font-size: 14px; text-decoration: none; margin-bottom: 5px; display: inline-block;">&larr; Volver a Artículos</a>
        <h1 style="margin: 0;"><?php echo htmlspecialchars($title); ?></h1>
    </div>
</div>

<form action="<?php echo URLROOT; ?>/admin/blog/save" method="POST" id="blogForm">
    <?= csrf_field() ?>
    <?php if ($post): ?>
        <input type="hidden" name="id" value="<?= (int)$post->id ?>">
        <input type="hidden" name="edit_version" value="<?= (int) ($post->edit_version ?? 0) ?>">
    <?php endif; ?>

    <div style="display: grid; grid-template-columns: 3fr 1fr; gap: 20px;">
        
        <!-- Contenedor Principal (Izquierda) -->
        <div style="display: flex; flex-direction: column; gap: 20px;">
            <div class="card" style="padding: 20px;">
                <div class="form-group" style="margin-bottom: 20px;">
                    <label style="font-weight: bold; margin-bottom: 8px; display: block;">Título del Artículo *</label>
                    <input type="text" name="title" required value="<?php echo $post ? htmlspecialchars($post->title) : ''; ?>" 
                           style="width: 100%; padding: 12px; font-size: 16px; border: 1px solid #ccc; border-radius: 6px;">
                </div>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label style="font-weight: bold; margin-bottom: 8px; display: block;">Slug (URL amigable)</label>
                    <input type="text" name="slug" value="<?php echo $post ? htmlspecialchars($post->slug) : ''; ?>" 
                           placeholder="Dejar en blanco para generar automáticamente"
                           style="width: 100%; padding: 10px; font-size: 14px; border: 1px solid #ccc; border-radius: 6px; background: #f8fafc;">
                    <small style="color: #64748b; margin-top: 5px; display: block;">Ej: mi-primer-articulo</small>
                </div>

                <div class="form-group">
                    <label style="font-weight: bold; margin-bottom: 8px; display: block;">Contenido del Artículo</label>
                    
                    <textarea id="eoloSource" name="content" rows="18" class="input"
                              aria-label="<?= e(t('blog_editor_content')) ?>"><?= e(\App\Core\HtmlSanitizer::clean((string) ($post->content ?? ''))) ?></textarea>
                </div>
            </div>

            <div class="card" style="padding: 20px;">
                <h3 style="margin-top: 0; margin-bottom: 15px; font-size: 16px;">Extracto / Resumen</h3>
                <textarea name="excerpt" rows="3" style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 6px;" placeholder="Breve resumen para mostrar en el listado del blog..."><?php echo $post ? htmlspecialchars($post->excerpt) : ''; ?></textarea>
            </div>
        </div>

        <!-- Barra Lateral (Derecha) -->
        <div style="display: flex; flex-direction: column; gap: 20px;">
            <div class="card" style="padding: 20px;">
                <h3 style="margin-top: 0; margin-bottom: 15px; font-size: 16px;">Publicación</h3>
                
                <div class="form-group" style="margin-bottom: 20px;">
                    <label style="display: block; margin-bottom: 8px;">Estado</label>
                    <select name="status" style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 6px;">
                        <option value="draft" <?php echo ($post && $post->status === 'draft') ? 'selected' : ''; ?>>Borrador</option>
                        <option value="published" <?php echo ($post && $post->status === 'published') ? 'selected' : ''; ?>>Publicado</option>
                    </select>
                </div>

                <button type="submit" class="btn btn-primary" style="width: 100%; justify-content: center; padding: 12px;">
                    <i data-lucide="save" style="width: 18px;"></i> Guardar Artículo
                </button>
            </div>

            <div class="card" style="padding: 20px;">
                <h3 style="margin-top: 0; margin-bottom: 15px; font-size: 16px;">Imagen Destacada</h3>
                <p style="font-size: 13px; color: var(--text-muted); margin-bottom: 15px;">ID de la imagen del Gestor de Medios</p>
                <input type="number" name="featured_image_id" value="<?= $post && $post->featured_image_id ? (int)$post->featured_image_id : '' ?>"
                       style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 6px;" placeholder="Ej: 12">
            </div>
        </div>

    </div>
</form>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>
