<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<div class="page-header">
    <h1>Editar:
        <?= e($page->title) ?>
    </h1>
    <div style="display: flex; gap: 10px;">
        <button type="button" class="btn btn-outline" id="toggleLivePreview" style="color: var(--brand-orange); border-color: var(--brand-orange);">
            <i data-lucide="layout-template"></i> Live Preview
        </button>
        <a href="<?= e(URLROOT . '/' . $page->slug) ?>" target="_blank" class="btn btn-outline">
            <i data-lucide="external-link"></i> Ver Pág
        </a>
        <a href="<?php echo URLROOT; ?>/admin/pages" class="btn btn-outline">Volver</a>
    </div>
</div>

<div class="live-preview-container" style="display: flex; gap: 30px; align-items: stretch; position: relative;">
    <div class="builder-side" style="flex: 1; transition: flex 0.3s; min-width: 0;">
        <div class="page-builder-layout" id="pageBuilderLayout">
    <!-- Config Card -->
    <aside>
        <div class="card">
            <form action="<?php echo URLROOT; ?>/admin/pages/edit/<?= (int)$page->id ?>" method="POST">
                <?= csrf_field() ?>
                <h3 class="u-mb-20">Configuración</h3>
                <div class="form-group">
                    <label for="title">Título</label>
                    <input type="text" name="title" id="title" value="<?= e($page->title) ?>" required>
                </div>
                <div class="form-group">
                    <label for="slug" style="display: flex; align-items: center; gap: 8px;">
                        Slug
                        <span data-tooltip="La parte de la URL que identifica a la página (ej: 'nosotros'). Debe ser único y sin espacios." style="cursor: help; display: flex;"><i data-lucide="help-circle" size="14" style="color: var(--text-muted);"></i></span>
                    </label>
                    <input type="text" name="slug" id="slug" value="<?= e($page->slug) ?>" required>
                </div>
                <div class="form-group">
                    <label style="display: flex; align-items: center; gap: 8px;">
                        Estado
                        <span data-tooltip="DRAFT: Solo en CMS. SCHEDULED: Publicación futura programada. PUBLISHED: Visible en web. EXPIRED: Vencida." style="cursor: help; display: flex;"><i data-lucide="help-circle" size="14" style="color: var(--text-muted);"></i></span>
                    </label>
                    <?php
                    $statusColors = [
                        'DRAFT'     => '#94a3b8',
                        'PUBLISHED' => '#10b981',
                        'SCHEDULED' => '#f59e0b',
                        'EXPIRED'   => '#ef4444',
                    ];
                    $statusLabels = [
                        'DRAFT'     => 'Borrador',
                        'PUBLISHED' => 'Publicado',
                        'SCHEDULED' => 'Programado',
                        'EXPIRED'   => 'Expirado',
                    ];
                    $sc = $statusColors[$page->status] ?? '#94a3b8';
                    $sl = $statusLabels[$page->status] ?? $page->status;
                    ?>
                    <div style="display: flex; align-items: center; gap: 10px; padding: 10px 12px; background: <?= $sc ?>18; border: 1px solid <?= $sc ?>44; border-radius: 8px;">
                        <span style="width: 8px; height: 8px; border-radius: 50%; background: <?= $sc ?>; flex-shrink:0;"></span>
                        <strong style="font-size: 13px; color: <?= $sc ?>"><?= e($sl) ?></strong>
                    </div>
                    <input type="hidden" name="status" value="<?= e($page->status) ?>">
                    <div style="display: flex; gap: 8px; margin-top: 10px;">
                        <button type="button" onclick="postWithCsrf('<?php echo URLROOT; ?>/admin/pages/publish/<?php echo (int)$page->id; ?>', '¿Publicar ahora?')" class="btn btn-primary btn-premium" style="flex:1; justify-content:center; padding: 8px 0; font-size: 13px;">
                            <i data-lucide="send" class="u-icon-14"></i> Publicar Ya
                        </button>
                        <button type="button" onclick="postWithCsrf('<?php echo URLROOT; ?>/admin/pages/draft/<?php echo (int)$page->id; ?>', '¿Volver a Borrador?')" class="btn btn-outline" style="flex:1; justify-content:center; padding: 8px 0; font-size: 13px;">
                            <i data-lucide="file" class="u-icon-14"></i> A Borrador
                        </button>
                    </div>
                </div>
                <div class="form-group">
                    <label for="layout">Layout</label>
                    <select name="layout" id="layout" class="input">
                        <option value="default" <?php echo ($page->layout == 'default') ? 'selected' : ''; ?>>Default
                        </option>
                        <option value="full-width" <?php echo ($page->layout == 'full-width') ? 'selected' : ''; ?>>Full
                            Width</option>
                    </select>
                </div>

                <hr style="margin: 20px 0; border: 0; border-top: 1px solid var(--border-color);">
                <h4 class="u-mb-15">SEO</h4>
                <div class="form-group">
                    <label for="meta_title">Meta Title</label>
                    <input type="text" name="meta_title" id="meta_title" value="<?= e($page->meta_title) ?>">
                </div>
                <div class="form-group">
                    <label for="meta_desc">Meta Description</label>
                    <textarea name="meta_desc" id="meta_desc" style="width: 100%; height: 80px;"><?= e($page->meta_desc) ?></textarea>
                </div>

                <hr style="margin: 20px 0; border: 0; border-top: 1px solid var(--border-color);">
                <h4 style="margin-bottom: 15px; display:flex; align-items:center; gap:8px;"><i data-lucide="calendar" class="u-icon-14"></i> Programación</h4>
                <div class="form-group">
                    <label for="publish_at">Publicar el (Fecha/Hora)</label>
                    <input type="datetime-local" name="publish_at" id="publish_at" class="input"
                        value="<?php echo $page->publish_at ? date('Y-m-d\TH:i', strtotime($page->publish_at)) : ''; ?>">
                    <small style="color:var(--text-muted); font-size:11px; margin-top:4px; display:block;">Deja en blanco para publicar inmediatamente.</small>
                </div>
                <div class="form-group">
                    <label for="unpublish_at">Despublicar el (Fecha/Hora)</label>
                    <input type="datetime-local" name="unpublish_at" id="unpublish_at" class="input"
                        value="<?php echo $page->unpublish_at ? date('Y-m-d\TH:i', strtotime($page->unpublish_at)) : ''; ?>">
                    <small style="color:var(--text-muted); font-size:11px; margin-top:4px; display:block;">Deja en blanco para no caducar.</small>
                </div>

                <div style="margin-top: 30px;">
                    <button type="submit" class="btn btn-primary btn-premium"
                        style="width: 100%; justify-content: center; height: 50px; font-size: 16px; box-shadow: 0 4px 12px rgba(212, 117, 47, 0.3);">
                        <i data-lucide="save"></i> Guardar Cambios
                    </button>
                </div>
            </form>
        </div>
    </aside>

    <!-- Page Builder -->
    <div>
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <h3>Secciones (Page Builder)</h3>
                <span data-tooltip="Arrastra las flechas ↑↓ para reordenar las secciones y haz clic en 'Editar' para cambiar el contenido." style="cursor: help; display: flex;"><i data-lucide="help-circle" size="16" style="color: var(--text-muted);"></i></span>
            </div>
            <div style="position: relative;">
                <button id="addSectionBtn" class="btn btn-primary">
                    <i data-lucide="plus"></i> Añadir Sección
                </button>
                <div id="sectionDropdown"
                    style="display: none; position: absolute; right: 0; top: 100%; background: var(--white); border: 1px solid var(--border-color); border-radius: 6px; box-shadow: 0 4px 10px rgba(0,0,0,0.1); width: 220px; z-index: 100; margin-top: 5px;">
                    <form action="<?php echo URLROOT; ?>/admin/pages/sections/add/<?= (int)$page->id ?>"
                        method="POST">
                        <?= csrf_field() ?>
                        <button type="submit" name="type" value="hero"
                            style="width: 100%; text-align: left; padding: 12px 15px; border: none; background: none; cursor: pointer; border-bottom: 1px solid var(--border-color);"><i
                                data-lucide="image" style="width:14px; margin-right:8px;"></i> Hero Section</button>
                        <button type="submit" name="type" value="two_column"
                            style="width: 100%; text-align: left; padding: 12px 15px; border: none; background: none; cursor: pointer; border-bottom: 1px solid var(--border-color);"><i
                                data-lucide="columns" style="width:14px; margin-right:8px;"></i> Two Column
                            (Cultura/Empresa)</button>
                        <button type="submit" name="type" value="cards_grid"
                            style="width: 100%; text-align: left; padding: 12px 15px; border: none; background: none; cursor: pointer; border-bottom: 1px solid var(--border-color);"><i
                                data-lucide="grid" style="width:14px; margin-right:8px;"></i> Cards Grid
                            (Estrategia)</button>
                        <button type="submit" name="type" value="people_two_column"
                            style="width: 100%; text-align: left; padding: 12px 15px; border: none; background: none; cursor: pointer; border-bottom: 1px solid var(--border-color);"><i
                                data-lucide="users" style="width:14px; margin-right:8px;"></i> People (Capital
                            Humano)</button>
                        <button type="submit" name="type" value="news_grid"
                            style="width: 100%; text-align: left; padding: 12px 15px; border: none; background: none; cursor: pointer; border-bottom: 1px solid var(--border-color);"><i
                                data-lucide="newspaper" style="width:14px; margin-right:8px;"></i> Entradas del Blog</button>
                        <button type="submit" name="type" value="footer"
                            style="width: 100%; text-align: left; padding: 12px 15px; border: none; background: none; cursor: pointer; border-bottom: 1px solid var(--border-color);"><i
                                data-lucide="layout" style="width:14px; margin-right:8px;"></i> Footer
                            (Links/Social)</button>
                        <button type="submit" name="type" value="rich_content"
                            style="width: 100%; text-align: left; padding: 12px 15px; border: none; background: none; cursor: pointer; border-bottom: 1px solid var(--border-color);"><i
                                data-lucide="code" style="width:14px; margin-right:8px;"></i> Rich Content
                            (HTML)</button>
                        <button type="submit" name="type" value="contact_form"
                            style="width: 100%; text-align: left; padding: 12px 15px; border: none; background: none; cursor: pointer;"><i
                                data-lucide="mail" style="width:14px; margin-right:8px;"></i> Contact Form
                            (Email)</button>
                    </form>
                </div>
            </div>
        </div>

        <?php if (empty($sections)): ?>
        <div style="padding: 40px; text-align: center; border: 2px dashed var(--border-color); border-radius: 8px;">
            <p style="color: var(--text-muted); margin-bottom: 15px;">Esta página no tiene secciones.</p>
            <p style="font-size: 14px; color: #999;">Usa el botón "Añadir Sección" para comenzar.</p>
        </div>
        <?php
else: ?>
        <div id="sections-list" class="sections-list">
            <?php foreach ($sections as $index => $section): ?>
            <div class="card section-item" style="padding: 0; margin-bottom: 20px;">
                <input type="hidden" class="section-id-data" value="<?php echo $section->id; ?>">
                <div
                    style="padding: 15px 25px; display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border-color); background: <?php echo $section->is_enabled ? '#fff' : '#f8f8f8'; ?>; border-radius: 8px 8px 0 0;">
                    <div style="display:flex; align-items:center; gap:25px;">
                        <div style="display: flex; flex-direction: column; gap: 4px;">
                            <button onclick="moveSection(<?php echo $index; ?>, 'up')" class="btn-sort" <?php echo
                                ($index==0) ? 'disabled' : '' ; ?> title="Subir"><i data-lucide="chevron-up" class="u-icon-16"></i></button>
                            <button onclick="moveSection(<?php echo $index; ?>, 'down')" class="btn-sort" <?php echo
                                ($index==count($sections) - 1) ? 'disabled' : '' ; ?> title="Bajar"><i
                                    data-lucide="chevron-down" class="u-icon-16"></i></button>
                        </div>
                        <div>
                            <span
                                style="font-size: 11px; font-weight: 800; color: var(--brand-orange); letter-spacing: 1px; display: block; margin-bottom: 2px;">SECCIÓN
                                #
                                <?php echo $index + 1; ?>
                            </span>
                            <h4
                                style="margin: 0; font-size:16px; color: var(--text-main); display: flex; align-items: center; gap: 8px;">
                                <?php
        $icons = [
            'hero' => 'image',
            'two_column' => 'columns',
            'cards_grid' => 'grid',
            'people_two_column' => 'users',
            'news_grid' => 'newspaper',
            'header' => 'layout',
            'footer' => 'layout',
            'rich_content' => 'code',
            'contact_form' => 'mail'
        ];
        $icon = $icons[$section->type] ?? 'box';
?>
                                <i data-lucide="<?= e($icon) ?>" style="width: 16px; opacity: 0.6;"></i>
                                <?= e(strtoupper(str_replace('_', ' ', $section->type))) ?>
                            </h4>
                        </div>
                    </div>
                    <div style="display: flex; gap: 12px; align-items: center;">
                        <button type="button" onclick="postWithCsrf('<?php echo URLROOT; ?>/admin/pages/sections/toggle/<?php echo (int)$section->id; ?>')"
                            class="action-icon <?php echo $section->is_enabled ? 'enabled' : 'disabled'; ?>"
                            title="<?php echo $section->is_enabled ? 'Ocultar' : 'Mostrar'; ?>"
                            style="background:none; border:0; padding:0; cursor:pointer;">
                            <i data-lucide="<?php echo $section->is_enabled ? 'eye' : 'eye-off'; ?>"
                                style="width: 20px;"></i>
                        </button>
                        <button onclick="toggleSectionEdit('<?php echo $section->id; ?>')" class="btn btn-edit-section"
                            style="padding: 8px 16px; border: 1px solid var(--border-color); background: var(--white); border-radius: 6px; font-size: 13px; display: flex; align-items: center; gap: 8px; cursor: pointer; transition: 0.2s;">
                            <i data-lucide="settings-2" class="u-icon-16"></i> Editar
                        </button>
                        <button type="button" onclick="postWithCsrf('<?php echo URLROOT; ?>/admin/pages/sections/duplicate/<?php echo (int)$section->id; ?>', '¿Duplicar esta sección?')"
                            class="btn btn-edit-section"
                            style="padding: 8px 14px; border: 1px solid var(--border-color); background: var(--white); border-radius: 6px; font-size: 13px; display: flex; align-items: center; gap: 6px; cursor: pointer; transition: 0.2s; color: var(--text-main);"
                            title="Duplicar sección">
                            <i data-lucide="copy" class="u-icon-16"></i>
                        </button>
                        <button type="button" onclick="postWithCsrf('<?php echo URLROOT; ?>/admin/pages/sections/delete/<?php echo (int)$section->id; ?>', '¿Mover esta sección a la papelera? Podrás recuperarla al final de esta página.')"
                            class="action-icon delete" style="color: #ffb8b8; transition: 0.2s; background:none; border:0; padding:0; cursor:pointer;">
                            <i data-lucide="trash-2" style="width: 20px;"></i>
                        </button>
                    </div>
                </div>

                <!-- Section Edit Form -->
                <div id="edit-<?= (int)$section->id ?>"
                    style="display: none; padding: 25px; border-top: 1px solid var(--border-color); background: var(--bg-light);">
                    <form action="<?php echo URLROOT; ?>/admin/pages/sections/update/<?= (int)$section->id ?>"
                        method="POST">
                        <?= csrf_field() ?>
                        <?php
        // Whitelist section type to prevent LFI through a tampered DB value
        $allowedSectionTypes = ['header', 'hero', 'two_column', 'cards_grid', 'people_two_column', 'news_grid', 'footer', 'rich_content', 'contact_form', 'banner_cta', 'custom_form', 'logo_carousel', 'image_gallery', 'product_gallery', 'cinematic_hero', 'hero_animated', 'accordion'];
        if (in_array($section->type, $allowedSectionTypes, true)) {
            $formFile = APPROOT . '/app/Views/admin/pages/sections/' . $section->type . '_form.php';
            if (file_exists($formFile)) {
                require $formFile;
            } else {
                echo "<p>Form definition missing.</p>";
            }
        } else {
            echo "<p>Section type not allowed.</p>";
        }
?>
                        <div
                            style="margin-top: 30px; padding-top: 20px; border-top: 1px solid var(--border-color); text-align: right;">
                            <button type="submit" class="btn btn-primary btn-premium"
                                style="background: var(--brand-navy); box-shadow: 0 4px 10px rgba(28, 34, 52, 0.2);">
                                <i data-lucide="check-circle"></i> Actualizar Sección
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            <?php
    endforeach; ?>
        </div>

        <?php if (!empty($deletedSections)): ?>
        <div style="margin-top: 80px; padding-top: 40px; border-top: 2px dashed var(--border-color);">
            <h3 style="color: var(--text-muted); display: flex; align-items: center; gap: 10px; margin-bottom: 20px;">
                <i data-lucide="trash-2" style="width: 24px;"></i> Papelera de la Página
            </h3>
            <?php foreach ($deletedSections as $dSection): ?>
            <div class="card"
                style="padding: 15px 25px; display: flex; justify-content: space-between; align-items: center; background: var(--bg-light); opacity: 0.7;">
                <div>
                    <strong style="font-size: 13px; color: var(--text-muted); text-transform: uppercase;">
                        <?php echo str_replace('_', ' ', $dSection->type); ?>
                    </strong>
                    <div style="font-size: 12px; color: #ccc;">Eliminada el
                        <?php echo date('d/m/Y H:i', strtotime($dSection->deleted_at)); ?>
                    </div>
                </div>
                <div style="display: flex; gap: 15px;">
                    <button type="button" onclick="postWithCsrf('<?php echo URLROOT; ?>/admin/pages/sections/restore/<?php echo (int)$dSection->id; ?>')"
                        style="background:none; border:0; padding:0; cursor:pointer; color:#10b981; font-weight:600; font-size:13px; display:flex; align-items:center; gap:5px;">
                        <i data-lucide="rotate-ccw" class="u-icon-14"></i> Restaurar
                    </button>
                    <button type="button" onclick="postWithCsrf('<?php echo URLROOT; ?>/admin/pages/sections/permanent-delete/<?php echo (int)$dSection->id; ?>', '¿Eliminar definitivamente?')"
                        style="background:none; border:0; padding:0; cursor:pointer; color:#ef4444; font-weight:600; font-size:13px; display:flex; align-items:center; gap:5px;">
                        <i data-lucide="trash-2" class="u-icon-14"></i> Eliminar Permanente
                    </button>
                </div>
            </div>
            <?php
        endforeach; ?>
        </div>
        <?php
    endif; ?>
        <?php endif; ?>
    </div>
</div>
    </div> <!-- end builder-side -->

    <!-- IFRAME SIDE -->
    <div class="preview-side" id="previewIframeSide" style="display: none; width: 45%; border: 1px solid var(--border-color); border-radius: 8px; overflow: hidden; position: sticky; top: 20px; height: calc(100vh - 100px); background: var(--white); box-shadow: -10px 0 30px rgba(0,0,0,0.05); z-index: 10;">
        <div style="background: var(--bg-light); padding: 10px 15px; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center;">
            <strong style="font-size: 13px; color: var(--text-main); display: flex; align-items: center; gap: 6px;">
                <i data-lucide="monitor" class="u-icon-14"></i> Vista Previa en Vivo
            </strong>
            <div style="display: flex; gap: 10px;">
                <button type="button" onclick="document.getElementById('iframePreview').style.width = '375px';" style="background:none; border:none; cursor:pointer;" title="Móvil"><i data-lucide="smartphone" class="u-icon-14"></i></button>
                <button type="button" onclick="document.getElementById('iframePreview').style.width = '100%';" style="background:none; border:none; cursor:pointer;" title="Desktop"><i data-lucide="monitor" class="u-icon-14"></i></button>
                <button type="button" onclick="document.getElementById('iframePreview').src = document.getElementById('iframePreview').src;" style="background:none; border:none; cursor:pointer;" title="Recargar"><i data-lucide="refresh-cw" class="u-icon-14"></i></button>
            </div>
        </div>
        <div style="width: 100%; height: calc(100% - 40px); display: flex; justify-content: center; background: var(--bg-light); overflow-x: auto;">
            <!-- Cache busting query param via time to ensure fresh loads if checking manually -->
            <iframe id="iframePreview" src="<?= e(URLROOT . '/' . $page->slug) ?>" style="width: 100%; height: 100%; border: none; background: var(--white); transition: width 0.3s; box-shadow: 0 0 10px rgba(0,0,0,0.1);"></iframe>
        </div>
    </div>
</div>

<script nonce="<?= csp_nonce() ?>">
    document.addEventListener('DOMContentLoaded', () => {
        const toggleBtn = document.getElementById('toggleLivePreview');
        const side = document.getElementById('previewIframeSide');
        const layout = document.getElementById('pageBuilderLayout');
        
        toggleBtn.onclick = function() {
            if (side.style.display === 'none') {
                side.style.display = 'block';
                this.style.background = 'var(--brand-orange)';
                this.style.color = 'white';
                layout.style.gridTemplateColumns = '1fr'; 
                localStorage.setItem('keepLivePreviewOpen', 'true');
            } else {
                side.style.display = 'none';
                this.style.background = 'transparent';
                this.style.color = 'var(--brand-orange)';
                layout.style.gridTemplateColumns = '300px 1fr'; 
                localStorage.setItem('keepLivePreviewOpen', 'false');
            }
        };

        if (localStorage.getItem('keepLivePreviewOpen') === 'true') {
            side.style.display = 'block';
            toggleBtn.style.background = 'var(--brand-orange)';
            toggleBtn.style.color = 'white';
            layout.style.gridTemplateColumns = '1fr';
        }
    });
</script>

<style nonce="<?= csp_nonce() ?>">
    /* ==============================================
       PAGE BUILDER LAYOUT — RESPONSIVE
    =============================================== */
    .page-builder-layout {
        display: grid;
        grid-template-columns: 300px 1fr;
        gap: 30px;
        align-items: start;
    }

    @media (max-width: 900px) {
        .page-builder-layout {
            grid-template-columns: 1fr;
        }
        .page-builder-layout aside {
            order: 2;
        }
        .page-builder-layout > div:last-child {
            order: 1;
        }
    }

    /* ==============================================
       FORM GROUPS
    =============================================== */
    .form-group {
        margin-bottom: 18px;
    }

    .form-group label {
        display: block;
        margin-bottom: 6px;
        font-weight: 600;
        font-size: 13px;
        color: var(--text-muted);
    }

    .form-group input,
    .form-group select,
    .form-group textarea {
        width: 100%;
        padding: 10px 12px;
        border-radius: 6px;
        border: 1px solid var(--border-color);
        font-size: 14px;
        box-sizing: border-box;
    }

    .form-group input:focus,
    .form-group select:focus,
    .form-group textarea:focus {
        outline: none;
        border-color: var(--brand-orange);
        box-shadow: 0 0 0 3px rgba(212,117,47,.1);
    }

    .input {
        width: 100%;
        padding: 10px 12px;
        border-radius: 6px;
        border: 1px solid var(--border-color);
        font-size: 14px;
        box-sizing: border-box;
    }

    /* ==============================================
       RESPONSIVE FORM ROWS (shared utility classes)
    =============================================== */
    .form-row-2 {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 16px;
        margin-bottom: 0;
    }

    .form-row-3 {
        display: grid;
        grid-template-columns: 1fr 1fr 1fr;
        gap: 16px;
        margin-bottom: 0;
    }

    @media (max-width: 700px) {
        .form-row-2,
        .form-row-3 {
            grid-template-columns: 1fr;
        }
    }

    /* ==============================================
       MEDIA PICKER — shared by all section forms
    =============================================== */
    .section-form-block {
        display: flex;
        flex-direction: column;
        gap: 18px;
    }

    /* Wrapper that contains preview + controls */
    .media-picker-row {
        background: var(--bg-light);
        border: 1px solid var(--border-color);
        border-radius: 8px;
        padding: 16px;
    }

    .media-preview-wrap {
        display: flex;
        gap: 16px;
        align-items: flex-start;
    }

    @media (max-width: 600px) {
        .media-preview-wrap {
            flex-direction: column;
        }
        .media-preview-box {
            width: 100% !important;
            height: 160px !important;
        }
    }

    .media-preview-box {
        width: 150px;
        height: 110px;
        border: 1px solid var(--border-color);
        border-radius: 6px;
        background: var(--bg-light);
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        flex-shrink: 0;
        text-align: center;
    }

    .media-preview-box img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .media-preview-logo {
        background: #1c2234;
    }

    .media-preview-logo img {
        object-fit: contain;
        padding: 10px;
    }

    .media-picker-controls {
        flex: 1;
        min-width: 0;
    }

    .no-img-label {
        font-size: 11px;
        color: #aaa;
        text-align: center;
        line-height: 1.4;
    }

    /* Per-card media picker (smaller) */
    .card-media-picker {
        display: flex;
        gap: 12px;
        align-items: center;
        background: var(--bg-light);
        border: 1px dashed var(--border-color);
        border-radius: 6px;
        padding: 10px;
    }

    .card-media-preview {
        width: 64px;
        height: 64px;
        border: 1px solid var(--border-color);
        border-radius: 6px;
        background: var(--bg-light);
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        flex-shrink: 0;
    }

    .card-media-preview img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        border-radius: 4px;
    }

    /* Card item blocks (inside cards grid, news grid) */
    .card-item-block {
        background: var(--white);
        border: 1px solid var(--border-color);
        border-radius: 8px;
        overflow: hidden;
        margin-bottom: 12px;
    }

    .card-item-header {
        background: linear-gradient(90deg, var(--brand-navy) 0%, #2a3352 100%);
        padding: 8px 14px;
    }

    .card-index-badge {
        font-weight: 700;
        font-size: 12px;
        color: var(--brand-orange);
        letter-spacing: .5px;
    }

    .card-item-body {
        padding: 15px;
    }

    /* ==============================================
       SECTION LIST UX
    =============================================== */
    .btn-outline {
        background: var(--white);
        border: 1px solid var(--border-color);
        color: var(--text-muted);
    }

    .btn-outline:hover {
        background: var(--bg-light);
    }

    .btn-premium {
        transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
    }

    .btn-premium:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 15px rgba(212, 117, 47, 0.4) !important;
    }

    .btn-premium:active {
        transform: translateY(0);
    }

    .section-item {
        transition: all 0.3s ease;
        border-left: 4px solid transparent;
        border-radius: 8px;
        overflow: hidden;
    }

    .section-item:hover {
        border-left: 4px solid var(--brand-orange);
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
    }

    .action-icon {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 36px;
        height: 36px;
        border-radius: 50%;
        transition: 0.2s;
        text-decoration: none;
    }

    .action-icon.enabled  { color: #10b981; background: #ecfdf5; }
    .action-icon.disabled { color: var(--text-muted); background: var(--bg-light); }
    .action-icon.delete   { color: #ef4444; background: #fef2f2; }
    .action-icon:hover    { transform: scale(1.1); }

    .btn-edit-section:hover {
        background: var(--bg-light) !important;
        border-color: var(--text-main) !important;
        color: var(--text-main);
    }

    .btn-sort {
        border: 1px solid var(--border-color);
        background: var(--white);
        border-radius: 6px;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 5px;
        color: var(--text-muted);
        transition: 0.2s;
    }

    .btn-sort:hover:not(:disabled) {
        background: var(--brand-navy);
        color: white;
        border-color: var(--text-main);
    }

    .btn-sort:disabled {
        opacity: 0.2;
        cursor: not-allowed;
    }

    /* Section header actions on mobile */
    @media (max-width: 600px) {
        .section-item > div:first-child {
            flex-wrap: wrap;
            gap: 10px;
        }
        .section-item > div:first-child > div:last-child {
            flex-wrap: wrap;
        }
        #sectionDropdown {
            right: auto !important;
            left: 0 !important;
            width: 100% !important;
        }
    }

    /* Section edit panel */
    #sections-list .card > div:last-child {
        background: var(--bg-light);
    }
</style>

<script nonce="<?= csp_nonce() ?>">
    document.getElementById('addSectionBtn').onclick = () => {
        const dropdown = document.getElementById('sectionDropdown');
        dropdown.style.display = dropdown.style.display === 'none' ? 'block' : 'none';
    };

    function toggleSectionEdit(id) {
        const element = document.getElementById('edit-' + id);
        element.style.display = element.style.display === 'none' ? 'block' : 'none';
    }

    function moveSection(index, direction) {
        const inputs = Array.from(document.getElementsByClassName('section-id-data'));
        let ids = inputs.map(el => el.value);

        if (direction === 'up' && index > 0) {
            [ids[index], ids[index - 1]] = [ids[index - 1], ids[index]];
        } else if (direction === 'down' && index < ids.length - 1) {
            [ids[index], ids[index + 1]] = [ids[index + 1], ids[index]];
        } else { return; }

        const formData = new FormData();
        ids.forEach(id => formData.append('order[]', id));
        formData.append('csrf_token', document.querySelector('meta[name="csrf-token"]').content);

        fetch('<?php echo URLROOT; ?>/admin/pages/sections/reorder/<?= (int)$page->id ?>', {
            method: 'POST',
            body: formData
        }).then(res => res.json()).then(data => {
            if (data.status === 'success') { window.location.reload(); }
        });
    }

    window.addEventListener('click', (e) => {
        if (!e.target.closest('#addSectionBtn')) {
            document.getElementById('sectionDropdown').style.display = 'none';
        }
    });

    lucide.createIcons();
</script>

<!-- Media Library Modal -->
<div id="mediaModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; align-items: center; justify-content: center;">
    <div style="background: var(--white); width: 90%; max-width: 900px; height: 80vh; border-radius: 8px; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.2);">
        <div style="padding: 20px; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0;">Seleccionar Medio</h3>
            <button onclick="closeMediaModal()" style="background: none; border: none; cursor: pointer; color: var(--text-muted);"><i data-lucide="x"></i></button>
        </div>
        <div id="mediaModalContent" style="padding: 20px; overflow-y: auto; flex: 1; display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 15px;">
            <!-- Loading -->
            <p style="grid-column: 1 / -1; text-align: center; color: #999;">Cargando medios...</p>
        </div>
    </div>
</div>

<script nonce="<?= csp_nonce() ?>">
    let currentImageInput = null;

    function openMediaModal(inputTarget) {
        currentImageInput = inputTarget;
        const modal = document.getElementById('mediaModal');
        const content = document.getElementById('mediaModalContent');
        modal.style.display = 'flex';
        
        // Fetch media
        fetch('<?php echo URLROOT; ?>/admin/media/ajax')
            .then(res => res.json())
            .then(data => {
                content.innerHTML = '';
                if (data.length === 0) {
                    content.innerHTML = '<p style="grid-column: 1 / -1; text-align: center; color: #999;">No hay medios subidos.</p>';
                } else {
                    data.forEach(item => {
                        const isImage = item.mime && item.mime.startsWith('image/');
                        const div = document.createElement('div');
                        div.style.cssText = 'border: 1px solid var(--border-color); border-radius: 6px; overflow: hidden; cursor: pointer; transition: 0.2s;';
                        div.onmouseover = () => div.style.borderColor = 'var(--brand-orange)';
                        div.onmouseout = () => div.style.borderColor = 'var(--border-color)';
                        div.onclick = () => selectMedia(item.url);
                        
                        let preview = '';
                        if (isImage) {
                            preview = `<img src="<?php echo URLROOT; ?>${item.url}" style="width: 100%; height: 120px; object-fit: cover; display: block;">`;
                        } else {
                            preview = `<div style="width: 100%; height: 120px; background: var(--bg-light); display: flex; align-items: center; justify-content: center; color: #999;"><i data-lucide="file" style="width: 40px; height: 40px;"></i></div>`;
                        }

                        div.innerHTML = `
                            ${preview}
                            <div style="padding: 8px; font-size: 11px; color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                ${item.title || 'Media'}
                            </div>
                        `;
                        content.appendChild(div);
                    });
                     if (window.lucide) lucide.createIcons();
                }
            })
            .catch(err => {
                content.innerHTML = '<p style="grid-column: 1 / -1; text-align: center; color: red;">Error cargando medios.</p>';
            });
    }

    function closeMediaModal() {
        document.getElementById('mediaModal').style.display = 'none';
        currentImageInput = null;
    }

    function selectMedia(url) {
        if (currentImageInput) {
            currentImageInput.value = url;
        }
        closeMediaModal();
    }

    // Attach to any inputs that look like image inputs
    document.addEventListener('DOMContentLoaded', () => {
        const imageInputs = document.querySelectorAll('input[type="text"][name*="image"], input[type="text"][name*="bg"], input[type="text"][name*="icon"], input[type="text"][name*="logo"], input[type="text"][name*="picture"]');
        imageInputs.forEach(input => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.innerHTML = '<i data-lucide="image" class="u-icon-16"></i> Bibli.';
            btn.style.cssText = 'margin-left: 8px; padding: 10px; border-radius: 6px; border: 1px solid var(--border-color); background: var(--bg-light); cursor: pointer; color: #555; display: inline-flex; align-items: center; gap: 5px;';
            btn.onclick = () => openMediaModal(input);
            
            // Adjust input width to fit button
            input.style.width = 'calc(100% - 95px)';
            input.style.display = 'inline-block';
            
            input.parentNode.insertBefore(btn, input.nextSibling);
        });
        if (window.lucide) lucide.createIcons();
    });
</script>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>