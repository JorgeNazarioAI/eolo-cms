<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<div class="page-header">
    <h1>Configuración Global y SEO</h1>
</div>

<?php if (isset($_GET['success'])): ?>
    <div style="background: #d1fae5; color: #065f46; padding: 15px; border-radius: 6px; margin-bottom: 20px;">
        Configuración guardada exitosamente.
    </div>
<?php endif; ?>

<style nonce="<?= csp_nonce() ?>">
.image-upload-wrapper {
    border: 2px dashed var(--border-color);
    border-radius: 8px;
    padding: 20px;
    position: relative;
    background: var(--bg-light);
    text-align: center;
    transition: all 0.3s;
    margin-top: 10px;
}
.image-upload-wrapper:hover {
    border-color: var(--brand-orange);
}
.image-preview-container {
    position: relative;
    display: inline-block;
    max-width: 100%;
}
.image-preview-container img {
    max-width: 100%;
    max-height: 150px;
    border-radius: 4px;
    border: 1px solid var(--border-color);
    background: var(--white);
    padding: 10px;
    object-fit: contain;
}
.remove-btn {
    position: absolute;
    top: -10px;
    right: -10px;
    background: #ef4444;
    color: white;
    border: none;
    border-radius: 50%;
    width: 30px;
    height: 30px;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 2px 5px rgba(0,0,0,0.2);
    z-index: 10;
}
.remove-btn:hover {
    background: #dc2626;
}
.restore-btn {
    background: #64748b;
    color: white;
    border: none;
    padding: 6px 12px;
    border-radius: 4px;
    cursor: pointer;
    font-size: 13px;
    margin-top: 10px;
    display: none;
    margin-left: auto;
    margin-right: auto;
}
.restore-btn:hover {
    background: #475569;
}
.file-info {
    font-size: 13px;
    color: var(--text-muted);
    margin-top: 8px;
}
.upload-btn {
    display: inline-block;
    background: var(--bg-light);
    border: 1px solid var(--border-color);
    padding: 8px 16px;
    border-radius: 4px;
    cursor: pointer;
    font-weight: 500;
    color: var(--text-muted);
    margin-bottom: 10px;
    transition: background 0.2s;
}
.upload-btn:hover {
    background: var(--bg-light);
}
.file-input-hidden {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    white-space: nowrap;
    border-width: 0;
}
</style>

<div class="card">
    <form action="<?php echo URLROOT; ?>/admin/settings/update-seo" method="POST" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <h3 style="margin-bottom: 20px; color: var(--text-main);">Valores SEO por defecto</h3>
        <div class="form-group" style="margin-bottom: 18px;">
            <label for="site_title">Título del sitio</label>
            <input type="text" name="site_title" id="site_title" value="<?php echo htmlspecialchars($seo->site_title ?? SITENAME, ENT_QUOTES, 'UTF-8'); ?>" maxlength="160" style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px;">
        </div>
        <div class="form-group" style="margin-bottom: 30px;">
            <label for="meta_description">Descripción SEO por defecto</label>
            <textarea name="meta_description" id="meta_description" rows="3" maxlength="320" style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px;"><?php echo htmlspecialchars($seo->meta_description ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
        </div>
        <h3 style="margin-bottom: 20px; color: var(--text-main);"><i data-lucide="bar-chart-2" style="width: 20px; vertical-align: middle;"></i> Google Analytics 4</h3>
        <div class="form-group" style="margin-bottom: 30px;">
            <label for="ga4_id" style="font-weight: 600; display: block; margin-bottom: 8px;">Measurement ID (GA4)</label>
            <input type="text" name="ga4_id" id="ga4_id" value="<?php echo htmlspecialchars($seo->ga4_id ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="G-XXXXXXXXXX" style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px;">
            <small style="color: var(--text-muted); display: block; margin-top: 5px;">Deja en blanco si no utilizas Google Analytics.</small>
        </div>

        <h3 style="margin-bottom: 20px; color: var(--text-main);"><i data-lucide="facebook" style="width: 20px; vertical-align: middle;"></i> Meta Pixel</h3>
        <div class="form-group" style="margin-bottom: 30px;">
            <label for="pixel_id" style="font-weight: 600; display: block; margin-bottom: 8px;">Pixel ID</label>
            <input type="text" name="pixel_id" id="pixel_id" value="<?php echo htmlspecialchars($seo->pixel_id ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="123456789012345" style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px;">
            <small style="color: var(--text-muted); display: block; margin-top: 5px;">Deja en blanco si no utilizas Facebook Pixel.</small>
        </div>

        <h3 style="margin-bottom: 20px; color: var(--text-main);"><i data-lucide="image" style="width: 20px; vertical-align: middle;"></i> Imágenes y Marca</h3>
        
        <!-- Logo Principal -->
        <div class="form-group" style="margin-bottom: 30px;">
            <label style="font-weight: 600; display: block; margin-bottom: 8px;">Logo Principal (Para fondo claro)</label>
            <small style="color: var(--text-muted); display: block;">Logo principal a todo color o para fondo blanco.</small>
            
            <input type="hidden" name="site_logo_light" value="<?php echo htmlspecialchars($seo->site_logo_light ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="delete_site_logo_light" id="delete_site_logo_light" value="0">
            
            <div class="image-upload-wrapper" id="wrapper_site_logo_light">
                <label class="upload-btn">
                    <i data-lucide="upload" style="width: 16px; margin-right: 5px; vertical-align: text-bottom;"></i> Seleccionar Imagen
                    <input type="file" name="file_site_logo_light" id="file_site_logo_light" class="file-input-hidden" accept="image/png, image/jpeg, image/svg+xml, image/webp" onchange="previewFile(this, 'preview_site_logo_light')">
                </label>
                
                <div id="preview_container_site_logo_light" class="image-preview-container" style="<?php echo empty($seo->site_logo_light) ? 'display:none;' : ''; ?>">
                    <button type="button" class="remove-btn" title="Eliminar imagen" onclick="removeImage('site_logo_light')"><i data-lucide="trash-2" class="u-icon-16"></i></button>
                    <img id="preview_img_site_logo_light" src="<?php echo !empty($seo->site_logo_light) ? htmlspecialchars($seo->site_logo_light, ENT_QUOTES, 'UTF-8') : ''; ?>" alt="Logo Principal">
                </div>
                
                <div id="no_image_text_site_logo_light" style="color: #999; margin-top: 15px; <?php echo !empty($seo->site_logo_light) ? 'display:none;' : ''; ?>">Ninguna imagen seleccionada</div>
                
                <button type="button" id="restore_btn_site_logo_light" class="restore-btn" onclick="restoreImage('site_logo_light', '<?php echo htmlspecialchars($seo->site_logo_light ?? '', ENT_QUOTES, 'UTF-8'); ?>')"><i data-lucide="rotate-ccw" style="width: 14px; margin-right: 5px; vertical-align: middle;"></i> Restablecer Anterior</button>
            </div>
            <div class="file-info">Formatos: PNG, JPG, SVG, WEBP. Peso máximo: 2MB.</div>
        </div>

        <!-- Logo Alternativo -->
        <div class="form-group" style="margin-bottom: 30px;">
            <label style="font-weight: 600; display: block; margin-bottom: 8px;">Logo Alternativo (Para fondo oscuro/transparente)</label>
            <small style="color: var(--text-muted); display: block;">Logo en blanco o versión clara, usado en fondos oscuros o barras transparentes.</small>
            
            <input type="hidden" name="site_logo_dark" value="<?php echo htmlspecialchars($seo->site_logo_dark ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="delete_site_logo_dark" id="delete_site_logo_dark" value="0">
            
            <div class="image-upload-wrapper" id="wrapper_site_logo_dark">
                <label class="upload-btn">
                    <i data-lucide="upload" style="width: 16px; margin-right: 5px; vertical-align: text-bottom;"></i> Seleccionar Imagen
                    <input type="file" name="file_site_logo_dark" id="file_site_logo_dark" class="file-input-hidden" accept="image/png, image/jpeg, image/svg+xml, image/webp" onchange="previewFile(this, 'preview_site_logo_dark')">
                </label>
                
                <div id="preview_container_site_logo_dark" class="image-preview-container" style="background:#334155; padding: 5px; border-radius: 4px; <?php echo empty($seo->site_logo_dark) ? 'display:none;' : ''; ?>">
                    <button type="button" class="remove-btn" title="Eliminar imagen" onclick="removeImage('site_logo_dark')"><i data-lucide="trash-2" class="u-icon-16"></i></button>
                    <img id="preview_img_site_logo_dark" src="<?php echo !empty($seo->site_logo_dark) ? htmlspecialchars($seo->site_logo_dark, ENT_QUOTES, 'UTF-8') : ''; ?>" alt="Logo Alternativo" style="background:transparent; border:none; padding:0;">
                </div>
                
                <div id="no_image_text_site_logo_dark" style="color: #999; margin-top: 15px; <?php echo !empty($seo->site_logo_dark) ? 'display:none;' : ''; ?>">Ninguna imagen seleccionada</div>
                
                <button type="button" id="restore_btn_site_logo_dark" class="restore-btn" onclick="restoreImage('site_logo_dark', '<?php echo htmlspecialchars($seo->site_logo_dark ?? '', ENT_QUOTES, 'UTF-8'); ?>')"><i data-lucide="rotate-ccw" style="width: 14px; margin-right: 5px; vertical-align: middle;"></i> Restablecer Anterior</button>
            </div>
            <div class="file-info">Formatos: PNG, JPG, SVG, WEBP. Peso máximo: 2MB.</div>
        </div>

        <!-- Favicon -->
        <div class="form-group" style="margin-bottom: 30px;">
            <label style="font-weight: 600; display: block; margin-bottom: 8px;">Favicon</label>
            <small style="color: var(--text-muted); display: block;">Ruta a la imagen que aparece en la pestaña del navegador.</small>
            
            <input type="hidden" name="favicon" value="<?php echo htmlspecialchars($seo->favicon ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="delete_favicon" id="delete_favicon" value="0">
            
            <div class="image-upload-wrapper" id="wrapper_favicon">
                <label class="upload-btn">
                    <i data-lucide="upload" style="width: 16px; margin-right: 5px; vertical-align: text-bottom;"></i> Seleccionar Imagen
                    <input type="file" name="file_favicon" id="file_favicon" class="file-input-hidden" accept="image/png, image/x-icon, image/ico, image/svg+xml, image/webp" onchange="previewFile(this, 'preview_favicon')">
                </label>
                
                <div id="preview_container_favicon" class="image-preview-container" style="<?php echo empty($seo->favicon) ? 'display:none;' : ''; ?>">
                    <button type="button" class="remove-btn" title="Eliminar imagen" onclick="removeImage('favicon')"><i data-lucide="trash-2" class="u-icon-16"></i></button>
                    <img id="preview_img_favicon" src="<?php echo !empty($seo->favicon) ? htmlspecialchars($seo->favicon, ENT_QUOTES, 'UTF-8') : ''; ?>" alt="Favicon" style="max-height: 50px;">
                </div>
                
                <div id="no_image_text_favicon" style="color: #999; margin-top: 15px; <?php echo !empty($seo->favicon) ? 'display:none;' : ''; ?>">Ninguna imagen seleccionada</div>
                
                <button type="button" id="restore_btn_favicon" class="restore-btn" onclick="restoreImage('favicon', '<?php echo htmlspecialchars($seo->favicon ?? '', ENT_QUOTES, 'UTF-8'); ?>')"><i data-lucide="rotate-ccw" style="width: 14px; margin-right: 5px; vertical-align: middle;"></i> Restablecer Anterior</button>
            </div>
            <div class="file-info">Formatos recomendados: PNG, ICO, SVG. Peso máximo: 1MB. Resolución: 32x32px a 512x512px.</div>
        </div>

        <!-- OG Image -->
        <div class="form-group" style="margin-bottom: 30px;">
            <label style="font-weight: 600; display: block; margin-bottom: 8px;">Open Graph Image (OG:Image)</label>
            <small style="color: var(--text-muted); display: block;">Imagen a mostrar por defecto cuando se comparte un enlace del sitio web en redes sociales.</small>
            
            <input type="hidden" name="og_image" value="<?php echo htmlspecialchars($seo->og_image ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="delete_og_image" id="delete_og_image" value="0">
            
            <div class="image-upload-wrapper" id="wrapper_og_image">
                <label class="upload-btn">
                    <i data-lucide="upload" style="width: 16px; margin-right: 5px; vertical-align: text-bottom;"></i> Seleccionar Imagen
                    <input type="file" name="file_og_image" id="file_og_image" class="file-input-hidden" accept="image/png, image/jpeg, image/webp" onchange="previewFile(this, 'preview_og_image')">
                </label>
                
                <div id="preview_container_og_image" class="image-preview-container" style="<?php echo empty($seo->og_image) ? 'display:none;' : ''; ?>">
                    <button type="button" class="remove-btn" title="Eliminar imagen" onclick="removeImage('og_image')"><i data-lucide="trash-2" class="u-icon-16"></i></button>
                    <img id="preview_img_og_image" src="<?php echo !empty($seo->og_image) ? htmlspecialchars($seo->og_image, ENT_QUOTES, 'UTF-8') : ''; ?>" alt="OG Image">
                </div>
                
                <div id="no_image_text_og_image" style="color: #999; margin-top: 15px; <?php echo !empty($seo->og_image) ? 'display:none;' : ''; ?>">Ninguna imagen seleccionada</div>
                
                <button type="button" id="restore_btn_og_image" class="restore-btn" onclick="restoreImage('og_image', '<?php echo htmlspecialchars($seo->og_image ?? '', ENT_QUOTES, 'UTF-8'); ?>')"><i data-lucide="rotate-ccw" style="width: 14px; margin-right: 5px; vertical-align: middle;"></i> Restablecer Anterior</button>
            </div>
            <div class="file-info">Formatos: JPG, PNG, WEBP. Peso máximo: 2MB. (Resolución recomendada: 1200x630px).</div>
        </div>

        <div style="margin-top: 30px; text-align: right; border-top: 1px solid var(--border-color); padding-top: 20px;">
            <button type="submit" class="btn btn-primary" style="background: var(--brand-orange); color: white; padding: 12px 24px; border: none; border-radius: 6px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 10px rgba(212, 117, 47, 0.3);">
                <i data-lucide="save" class="u-icon-18"></i> Guardar Configuración
            </button>
        </div>
    </form>
</div>

<script nonce="<?= csp_nonce() ?>">
    lucide.createIcons();

    function previewFile(input, prefixId) {
        const fieldName = input.id.replace('file_', '');
        const previewContainer = document.getElementById('preview_container_' + fieldName);
        const previewImg = document.getElementById('preview_img_' + fieldName);
        const noImageText = document.getElementById('no_image_text_' + fieldName);
        const deleteInput = document.getElementById('delete_' + fieldName);
        const restoreBtn = document.getElementById('restore_btn_' + fieldName);
        
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            
            reader.onload = function(e) {
                previewImg.src = e.target.result;
                previewContainer.style.display = 'inline-block';
                noImageText.style.display = 'none';
                deleteInput.value = '0'; // If they upload a new one, don't just delete old, the new one will replace
                
                // Show restore button if we are replacing an existing image conceptually
                const originalInput = document.querySelector('input[name="'+fieldName+'"]');
                if (originalInput && originalInput.value !== '') {
                    restoreBtn.style.display = 'inline-flex';
                } else {
                    restoreBtn.style.display = 'inline-flex'; // Also show it to remove the uploaded file
                }
            }
            
            reader.readAsDataURL(input.files[0]);
        }
    }

    function removeImage(fieldName) {
        const previewContainer = document.getElementById('preview_container_' + fieldName);
        const noImageText = document.getElementById('no_image_text_' + fieldName);
        const deleteInput = document.getElementById('delete_' + fieldName);
        const fileInput = document.getElementById('file_' + fieldName);
        const restoreBtn = document.getElementById('restore_btn_' + fieldName);
        const originalInput = document.querySelector('input[name="'+fieldName+'"]');
        
        // Hide preview, clear it
        previewContainer.style.display = 'none';
        noImageText.style.display = 'block';
        
        // Clear file input
        fileInput.value = '';
        
        // Mark for deletion if there was an original image
        if (originalInput && originalInput.value !== '') {
            deleteInput.value = '1';
            restoreBtn.style.display = 'inline-flex';
        } else {
            // Nothing was originally there, we just cleared an unsaved upload
            restoreBtn.style.display = 'none';
            deleteInput.value = '0';
        }
    }

    function restoreImage(fieldName, originalValue) {
        const previewContainer = document.getElementById('preview_container_' + fieldName);
        const previewImg = document.getElementById('preview_img_' + fieldName);
        const noImageText = document.getElementById('no_image_text_' + fieldName);
        const deleteInput = document.getElementById('delete_' + fieldName);
        const fileInput = document.getElementById('file_' + fieldName);
        const restoreBtn = document.getElementById('restore_btn_' + fieldName);
        
        // Clear file input
        fileInput.value = '';
        // Reset delete intent
        deleteInput.value = '0';
        // Hide restore button
        restoreBtn.style.display = 'none';
        
        if (originalValue !== '') {
            previewImg.src = originalValue;
            previewContainer.style.display = 'inline-block';
            noImageText.style.display = 'none';
        } else {
            previewContainer.style.display = 'none';
            noImageText.style.display = 'block';
        }
    }
</script>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>
