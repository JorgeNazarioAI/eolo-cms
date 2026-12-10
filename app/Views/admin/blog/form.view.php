<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<!-- Native WYSIWYG Editor Styles -->
<style nonce="<?= csp_nonce() ?>">
    .eolo-editor-container {
        border: 1px solid #cbd5e1;
        border-radius: 6px;
        overflow: hidden;
        background: white;
        display: flex;
        flex-direction: column;
    }
    .eolo-editor-toolbar {
        display: flex; gap: 4px; padding: 10px; background: #f8fafc; border-bottom: 1px solid #cbd5e1;
        flex-wrap: wrap; align-items: center;
    }
    .eolo-editor-group {
        display: flex; gap: 2px; align-items: center;
    }
    .eolo-editor-divider {
        width: 1px; background: #cbd5e1; height: 24px; margin: 0 6px;
    }
    .eolo-editor-toolbar button, .eolo-editor-toolbar label {
        background: transparent; border: none; padding: 6px; cursor: pointer; border-radius: 4px; color: #475569;
        display: flex; align-items: center; justify-content: center; transition: all 0.2s; position: relative;
    }
    .eolo-editor-toolbar button:hover, .eolo-editor-toolbar label:hover { 
        background: #e2e8f0; color: var(--brand-navy); 
    }
    .eolo-editor-toolbar button.active {
        background: var(--brand-navy); color: white;
    }
    .eolo-editor-toolbar input[type="color"] {
        display: none;
    }
    .eolo-editor-area {
        min-height: 500px; padding: 25px; background: white; font-family: 'Inter', sans-serif; font-size: 16px; outline: none; line-height: 1.6; flex: 1; overflow-y: auto;
    }
    .eolo-editor-area:empty:before {
        content: attr(data-placeholder); color: #94a3b8; pointer-events: none; display: block;
    }
    .eolo-editor-source {
        display: none; width: 100%; min-height: 500px; padding: 20px; font-family: monospace; font-size: 14px; background: #1e293b; color: #f8fafc; border: none; outline: none; resize: vertical; line-height: 1.5;
    }
    
    .eolo-editor-select {
        border: 1px solid #cbd5e1;
        border-radius: 4px;
        padding: 4px 6px;
        font-size: 12px;
        color: #475569;
        background: white;
        cursor: pointer;
        outline: none;
        height: 28px;
    }
    .eolo-editor-select:focus {
        border-color: var(--brand-navy);
    }
    
    /* Native Tooltip implementation for buttons */
    .eolo-btn-tooltip {
        position: relative;
    }
    .eolo-btn-tooltip::after {
        content: attr(data-title);
        position: absolute; top: 100%; left: 50%; transform: translateX(-50%);
        background: #1e293b; color: white; font-size: 11px; padding: 4px 8px; border-radius: 4px;
        white-space: nowrap; opacity: 0; pointer-events: none; transition: opacity 0.2s;
        margin-top: 5px; z-index: 10; font-family: 'Inter', sans-serif; font-weight: normal;
    }
    .eolo-btn-tooltip:hover::after {
        opacity: 1;
    }
</style>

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
                    
                    <div class="eolo-editor-container">
                        <div class="eolo-editor-toolbar" id="toolbar">
                            <!-- Actions -->
                            <div class="eolo-editor-group">
                                <button type="button" class="eolo-btn-tooltip" data-title="<?php echo \App\Core\LanguageService::translate('editor_undo'); ?>" onclick="formatDoc('undo')"><i data-lucide="undo" style="width: 16px;"></i></button>
                                <button type="button" class="eolo-btn-tooltip" data-title="<?php echo \App\Core\LanguageService::translate('editor_redo'); ?>" onclick="formatDoc('redo')"><i data-lucide="redo" style="width: 16px;"></i></button>
                            </div>
                            
                            <div class="eolo-editor-divider"></div>

                            <!-- Typography -->
                            <div class="eolo-editor-group">
                                <select class="eolo-editor-select" onchange="formatDoc('fontName', this.value); this.selectedIndex=0;" title="<?php echo \App\Core\LanguageService::translate('editor_font_family'); ?>">
                                    <option value="">Fuente...</option>
                                    <option value="Inter">Inter</option>
                                    <option value="Arial">Arial</option>
                                    <option value="Verdana">Verdana</option>
                                    <option value="Georgia">Georgia</option>
                                    <option value="Times New Roman">Times New Roman</option>
                                    <option value="Courier New">Courier New</option>
                                    <option value="Impact">Impact</option>
                                    <option value="Comic Sans MS">Comic Sans</option>
                                </select>
                                
                                <select class="eolo-editor-select" onchange="formatDoc('fontSize', this.value); this.selectedIndex=0;" title="<?php echo \App\Core\LanguageService::translate('editor_font_size'); ?>">
                                    <option value="">Tamaño...</option>
                                    <option value="1">Muy Pequeño</option>
                                    <option value="2">Pequeño</option>
                                    <option value="3">Normal</option>
                                    <option value="4">Mediano</option>
                                    <option value="5">Grande</option>
                                    <option value="6">Muy Grande</option>
                                    <option value="7">Enorme</option>
                                </select>

                                <div class="eolo-editor-divider" style="margin: 0 2px;"></div>

                                <button type="button" class="eolo-btn-tooltip format-btn" data-cmd="bold" data-title="<?php echo \App\Core\LanguageService::translate('editor_bold'); ?>" onclick="formatDoc('bold')"><i data-lucide="bold" style="width: 16px;"></i></button>
                                <button type="button" class="eolo-btn-tooltip format-btn" data-cmd="italic" data-title="<?php echo \App\Core\LanguageService::translate('editor_italic'); ?>" onclick="formatDoc('italic')"><i data-lucide="italic" style="width: 16px;"></i></button>
                                <button type="button" class="eolo-btn-tooltip format-btn" data-cmd="underline" data-title="<?php echo \App\Core\LanguageService::translate('editor_underline'); ?>" onclick="formatDoc('underline')"><i data-lucide="underline" style="width: 16px;"></i></button>
                                <button type="button" class="eolo-btn-tooltip format-btn" data-cmd="strikeThrough" data-title="<?php echo \App\Core\LanguageService::translate('editor_strike'); ?>" onclick="formatDoc('strikeThrough')"><i data-lucide="strikethrough" style="width: 16px;"></i></button>
                                <button type="button" class="eolo-btn-tooltip format-btn" data-cmd="subscript" data-title="<?php echo \App\Core\LanguageService::translate('editor_subscript'); ?>" onclick="formatDoc('subscript')"><i data-lucide="subscript" style="width: 16px;"></i></button>
                                <button type="button" class="eolo-btn-tooltip format-btn" data-cmd="superscript" data-title="<?php echo \App\Core\LanguageService::translate('editor_superscript'); ?>" onclick="formatDoc('superscript')"><i data-lucide="superscript" style="width: 16px;"></i></button>
                            </div>

                            <div class="eolo-editor-divider"></div>

                            <!-- Colors -->
                            <div class="eolo-editor-group">
                                <label class="eolo-btn-tooltip" data-title="<?php echo \App\Core\LanguageService::translate('editor_color_text'); ?>">
                                    <i data-lucide="palette" style="width: 16px; color: var(--brand-orange);"></i>
                                    <input type="color" oninput="formatDoc('foreColor', this.value);">
                                </label>
                                <label class="eolo-btn-tooltip" data-title="<?php echo \App\Core\LanguageService::translate('editor_color_bg'); ?>">
                                    <i data-lucide="highlighter" style="width: 16px; color: #fbbf24;"></i>
                                    <input type="color" oninput="formatDoc('hiliteColor', this.value);">
                                </label>
                            </div>

                            <div class="eolo-editor-divider"></div>

                            <!-- Blocks & Alignments -->
                            <div class="eolo-editor-group">
                                <button type="button" class="eolo-btn-tooltip format-btn" data-cmd="justifyLeft" data-title="<?php echo \App\Core\LanguageService::translate('editor_align_left'); ?>" onclick="formatDoc('justifyLeft')"><i data-lucide="align-left" style="width: 16px;"></i></button>
                                <button type="button" class="eolo-btn-tooltip format-btn" data-cmd="justifyCenter" data-title="<?php echo \App\Core\LanguageService::translate('editor_align_center'); ?>" onclick="formatDoc('justifyCenter')"><i data-lucide="align-center" style="width: 16px;"></i></button>
                                <button type="button" class="eolo-btn-tooltip format-btn" data-cmd="justifyRight" data-title="<?php echo \App\Core\LanguageService::translate('editor_align_right'); ?>" onclick="formatDoc('justifyRight')"><i data-lucide="align-right" style="width: 16px;"></i></button>
                                <button type="button" class="eolo-btn-tooltip format-btn" data-cmd="justifyFull" data-title="<?php echo \App\Core\LanguageService::translate('editor_align_justify'); ?>" onclick="formatDoc('justifyFull')"><i data-lucide="align-justify" style="width: 16px;"></i></button>
                            </div>

                            <div class="eolo-editor-divider"></div>

                            <!-- Headings & Lists -->
                            <div class="eolo-editor-group">
                                <button type="button" class="eolo-btn-tooltip" data-title="<?php echo \App\Core\LanguageService::translate('editor_h1'); ?>" onclick="formatDoc('formatBlock', 'H1')"><i data-lucide="heading-1" style="width: 16px;"></i></button>
                                <button type="button" class="eolo-btn-tooltip" data-title="<?php echo \App\Core\LanguageService::translate('editor_h2'); ?>" onclick="formatDoc('formatBlock', 'H2')"><i data-lucide="heading-2" style="width: 16px;"></i></button>
                                <button type="button" class="eolo-btn-tooltip" data-title="<?php echo \App\Core\LanguageService::translate('editor_h3'); ?>" onclick="formatDoc('formatBlock', 'H3')"><i data-lucide="heading-3" style="width: 16px;"></i></button>
                                <button type="button" class="eolo-btn-tooltip" data-title="<?php echo \App\Core\LanguageService::translate('editor_p'); ?>" onclick="formatDoc('formatBlock', 'P')"><i data-lucide="type" style="width: 16px;"></i></button>
                                
                                <button type="button" class="eolo-btn-tooltip format-btn" data-cmd="insertUnorderedList" data-title="<?php echo \App\Core\LanguageService::translate('editor_list_ul'); ?>" onclick="formatDoc('insertUnorderedList')"><i data-lucide="list" style="width: 16px;"></i></button>
                                <button type="button" class="eolo-btn-tooltip format-btn" data-cmd="insertOrderedList" data-title="<?php echo \App\Core\LanguageService::translate('editor_list_ol'); ?>" onclick="formatDoc('insertOrderedList')"><i data-lucide="list-ordered" style="width: 16px;"></i></button>
                            </div>

                            <div class="eolo-editor-divider"></div>

                            <!-- Media & Insertions -->
                            <div class="eolo-editor-group">
                                <button type="button" class="eolo-btn-tooltip" data-title="<?php echo \App\Core\LanguageService::translate('editor_link'); ?>" onclick="addLink()"><i data-lucide="link" style="width: 16px;"></i></button>
                                <button type="button" class="eolo-btn-tooltip" data-title="<?php echo \App\Core\LanguageService::translate('editor_unlink'); ?>" onclick="formatDoc('unlink')"><i data-lucide="unlink" style="width: 16px;"></i></button>
                                <button type="button" class="eolo-btn-tooltip" data-title="<?php echo \App\Core\LanguageService::translate('editor_image'); ?>" onclick="addImage()"><i data-lucide="image" style="width: 16px;"></i></button>
                                <button type="button" class="eolo-btn-tooltip" data-title="<?php echo \App\Core\LanguageService::translate('editor_video'); ?>" onclick="addVideo()"><i data-lucide="video" style="width: 16px;"></i></button>
                                <button type="button" class="eolo-btn-tooltip" data-title="<?php echo \App\Core\LanguageService::translate('editor_hr'); ?>" onclick="formatDoc('insertHorizontalRule')"><i data-lucide="minus" style="width: 16px;"></i></button>
                                <button type="button" class="eolo-btn-tooltip" data-title="<?php echo \App\Core\LanguageService::translate('editor_quote'); ?>" onclick="formatDoc('formatBlock', 'BLOCKQUOTE')"><i data-lucide="text-quote" style="width: 16px;"></i></button>
                            </div>

                            <div style="flex-grow: 1;"></div>

                            <!-- Tools -->
                            <div class="eolo-editor-group">
                                <button type="button" class="eolo-btn-tooltip" data-title="<?php echo \App\Core\LanguageService::translate('editor_clear'); ?>" onclick="formatDoc('removeFormat')"><i data-lucide="eraser" style="width: 16px;"></i></button>
                                <button type="button" class="eolo-btn-tooltip" data-title="<?php echo \App\Core\LanguageService::translate('editor_source'); ?>" onclick="toggleSource()" id="btnSource"><i data-lucide="code" style="width: 16px;"></i></button>
                            </div>
                        </div>
                        
                        <div class="eolo-editor-area" contenteditable="true" id="eoloEditor" data-placeholder="<?= e(\App\Core\LanguageService::translate('editor_placeholder')) ?>"><?php
                        // INTENTIONALLY UNESCAPED: WYSIWYG-authored HTML. EDITOR+ only.
                        // TODO: HTMLPurifier sanitization once Composer is added.
                        echo $post ? $post->content : '';
                        ?></div>
                        <textarea class="eolo-editor-source" id="eoloSource" placeholder="<h1>Código HTML aquí...</h1>"></textarea>
                        
                        <input type="hidden" name="content" id="hidden_content">
                    </div>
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

<script nonce="<?= csp_nonce() ?>">
    const editor = document.getElementById('eoloEditor');
    const source = document.getElementById('eoloSource');
    const hiddenContent = document.getElementById('hidden_content');
    let isSourceMode = false;

    // Ejecutar Comandos
    function formatDoc(cmd, value=null) {
        if(isSourceMode) return;
        document.execCommand(cmd, false, value);
        editor.focus();
        checkActiveStates();
    }
    
    // Funciones Especiales de Inserción
    function addLink() {
        if(isSourceMode) return;
        let url = prompt('Inserta la URL del enlace (ej: https://google.com):');
        if (url) formatDoc('createLink', url);
    }

    function addImage() {
        if(isSourceMode) return;
        let url = prompt('Ingresa la URL de la imagen:');
        if (url) formatDoc('insertImage', url);
    }

    function addVideo() {
        if(isSourceMode) return;
        let url = prompt('Ingresa la URL del video (YouTube/Vimeo) o el código Iframe:');
        if (url) {
            // Conversión básica de URL de Youtube a embed si es posible
            if(url.includes('youtube.com/watch?v=')) {
                let id = url.split('v=')[1];
                let ampersandPosition = id.indexOf('&');
                if(ampersandPosition != -1) id = id.substring(0, ampersandPosition);
                url = `https://www.youtube.com/embed/${id}`;
            }
            let iframeHTML = url.includes('<iframe') ? url : `<iframe width="100%" height="400" src="${url}" frameborder="0" allowfullscreen></iframe>`;
            formatDoc('insertHTML', iframeHTML + '<br>');
        }
    }

    // Toggle Código Fuente HTML
    function toggleSource() {
        isSourceMode = !isSourceMode;
        if(isSourceMode) {
            source.value = editor.innerHTML;
            editor.style.display = 'none';
            source.style.display = 'block';
            document.getElementById('toolbar').style.opacity = '0.5';
            document.getElementById('toolbar').style.pointerEvents = 'none';
            document.getElementById('btnSource').style.pointerEvents = 'auto'; // Keep toggle active
            document.getElementById('btnSource').parentElement.style.pointerEvents = 'auto';
            document.getElementById('btnSource').classList.add('active');
        } else {
            editor.innerHTML = source.value;
            source.style.display = 'none';
            editor.style.display = 'block';
            document.getElementById('toolbar').style.opacity = '1';
            document.getElementById('toolbar').style.pointerEvents = 'auto';
            document.getElementById('btnSource').classList.remove('active');
        }
    }

    // Verificación de estados activos (Iluminar botones)
    function checkActiveStates() {
        if(isSourceMode) return;
        const buttons = document.querySelectorAll('.format-btn');
        buttons.forEach(btn => {
            const cmd = btn.getAttribute('data-cmd');
            if (cmd && document.queryCommandState(cmd)) {
                btn.classList.add('active');
            } else {
                btn.classList.remove('active');
            }
        });
    }

    // Eventos del Editor
    editor.addEventListener('keyup', checkActiveStates);
    editor.addEventListener('mouseup', checkActiveStates);
    editor.addEventListener('click', checkActiveStates);

    // Guardado Final
    document.getElementById('blogForm').addEventListener('submit', function() {
        let html = isSourceMode ? source.value : editor.innerHTML;
        if(html === '<br>') html = '';
        hiddenContent.value = html;
    });

    // Inicializar Iconos Lucide
    document.addEventListener('DOMContentLoaded', function() {
        if(typeof lucide !== 'undefined') { 
            lucide.createIcons(); 
        }
    });
</script>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>
