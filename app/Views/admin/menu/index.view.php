<?php require APPROOT . '/app/Views/admin/layout/header.view.php'; ?>

<div class="page-header">
    <h1 style="display: flex; align-items: center; gap: 12px;">
        <?php echo isset($is_trash) ? 'Papelera de Menú' : 'Gestor de Menú de Navegación'; ?>
        <span data-tooltip="Administra los enlaces de la barra de navegación. Puedes crear sub-enlaces asignando un 'Enlace Superior'." style="cursor: help; display: flex;">
            <i data-lucide="help-circle" size="20" style="color: var(--text-muted); opacity: 0.6;"></i>
        </span>
    </h1>
    <div style="display: flex; gap: 10px; align-items: center;">
        <?php if (isset($is_trash) && $is_trash): ?>
            <a href="<?php echo URLROOT; ?>/admin/menu" class="btn" style="background: var(--bg-light); color: var(--text-muted);">
                <i data-lucide="arrow-left"></i> Volver a Menú
            </a>
        <?php else: ?>
            <button id="saveOrderBtn" onclick="saveNewOrder()" class="btn" style="background: var(--bg-light); color: #0369a1; display: none; align-items: center; gap: 8px;">
                <i data-lucide="save"></i> Guardar Orden
            </button>
            <a href="<?php echo URLROOT; ?>/admin/menu/trash" class="btn" style="background: var(--bg-light); color: var(--text-muted);">
                <i data-lucide="trash"></i> Ver Papelera
            </a>
            <button onclick="openMenuSettingsModal()" class="btn" style="background: var(--bg-light); color: var(--text-muted); display: inline-flex; align-items: center; gap: 8px;">
                <i data-lucide="palette"></i> Configuración Visual
            </button>
            <button onclick="openMenuModal()" class="btn btn-primary" style="background: var(--brand-orange); color: white; display: inline-flex; align-items: center; gap: 8px;">
                <i data-lucide="plus"></i> Crear Nueva
            </button>
        <?php endif; ?>
    </div>
</div>

<?php if (isset($_GET['success'])): ?>
    <div style="background: #d1fae5; color: #065f46; padding: 15px; border-radius: 6px; margin-bottom: 20px;">
        Menú actualizado correctamente.
    </div>
<?php endif;?><style nonce="<?= csp_nonce() ?>">
    /* Card-style list appearance */
    #menuList {
        display: block;
        padding: 5px 0;
    }
    .menu-item {
        display: grid;
        grid-template-columns: 40px 100px 1.5fr 1fr 100px 120px;
        align-items: center;
        background: var(--white);
        border: 1px solid var(--border-color);
        border-radius: 10px;
        margin-bottom: 8px;
        padding: 6px 15px;
        transition: all 0.2s ease;
        box-shadow: 0 2px 4px rgba(0,0,0,0.02);
        position: relative;
        overflow: hidden;
    }
    /* Branding accent */
    .menu-item::before {
        content: '';
        position: absolute;
        left: 0;
        top: 0;
        bottom: 0;
        width: 4px;
        background: var(--brand-navy);
        opacity: 0.8;
    }
    .menu-item:hover {
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        border-color: #d1d5db;
    }
    
    /* Highlight for parent vs children */
    .menu-item.is-parent { border-left: 4px solid var(--brand-orange); }
    .menu-item.is-child { 
        margin-left: 30px; 
        border-left: 4px solid var(--border-color); 
        background: var(--bg-light); 
        grid-template-columns: 40px 100px 1.5fr 1fr 100px 120px; 
        margin-top: -4px;
        z-index: 1;
    }

    /* Compact Order Controls */
    .order-container {
        display: flex;
        align-items: center;
        gap: 8px;
        background: var(--bg-light);
        padding: 2px 8px;
        border-radius: 6px;
        border: 1px solid var(--border-color);
        justify-content: center;
        margin-right: 20px; /* Stronger separation from name */
    }
    .order-num {
        font-weight: 800;
        font-family: 'JetBrains Mono', 'Courier New', monospace;
        color: var(--text-main);
        font-size: 14px;
        min-width: 16px;
        text-align: center;
    }
    .btn-micro {
        background: none;
        border: none;
        cursor: pointer;
        padding: 2px;
        color: var(--text-muted);
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.2s;
    }
    .btn-micro:hover { color: var(--brand-orange); transform: scale(1.2); }
    
    .drag-handle { 
        cursor: grab; 
        color: #cbd5e1; 
        display: flex; 
        align-items: center; 
        justify-content: center; 
        padding: 4px;
        transition: color 0.2s;
    }
    .drag-handle:hover { color: var(--brand-orange); }
    .drag-handle:active { cursor: grabbing; }
    .drag-handle i, .drag-handle svg { pointer-events: none; }

    /* Label Styling */
    .menu-label-box { line-height: 1.2; padding-left: 10px; }
    .menu-label { font-weight: 700; color: var(--text-main); font-size: 14px; display: block; text-transform: uppercase; }
    .page-link-tag { font-size: 11px; color: var(--brand-orange); display: flex; align-items: center; gap: 4px; margin-top: 2px; }

    .url-slug { font-family: monospace; color: var(--text-muted); font-size: 12px; background: var(--bg-light); padding: 2px 6px; border-radius: 4px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 100%; border: 1px dashed var(--border-color); }

    /* Action Icons (Exactly like Pages index) */
    .action-btns { display: flex; gap: 12px; justify-content: flex-end; align-items: center; }
    .action-icon { transition: transform 0.2s; display: inline-flex; align-items: center; }
    .action-icon:hover { transform: scale(1.15); }

    @media (max-width: 768px) {
        .menu-item { grid-template-columns: 30px 40px 1fr 80px; gap: 5px; }
        .url-slug, .is-active-col { display: none; }
    }
</style>

<div class="card" style="background: transparent; box-shadow: none; border: none; padding: 0;">
    <!-- Headings -->
    <div style="display: grid; grid-template-columns: 40px 100px 1.5fr 1fr 100px 120px; padding: 0 15px 10px; color: var(--text-muted); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em;">
        <div></div>
        <div style="text-align:center;">Orden</div>
        <div style="padding-left:10px;">Etiqueta</div>
        <div>URL / Slug</div>
        <div style="text-align:center;">Estado</div>
        <div style="text-align:right;">Acciones</div>
    </div>

    <div id="menuList">
        <?php 
        // Group menus by parent
        $topLevel = array_filter($menus, function($m) { return is_null($m->parent_id); });
        $children = array_filter($menus, function($m) { return !is_null($m->parent_id); });
        
        foreach ($topLevel as $menu): 
        ?>
            <div class="menu-group" data-id="<?php echo $menu->id; ?>">
                <div class="menu-item is-parent" data-id="<?php echo $menu->id; ?>">
                    <div class="drag-handle"><i data-lucide="grip-vertical" style="width:18px;"></i></div>
                    <div class="order-container">
                        <button onclick="moveItem(this, 'up')" class="btn-micro" title="Subir"><i data-lucide="chevron-up" style="width:16px;"></i></button>
                        <span class="order-num"><?php echo $menu->sort_order; ?></span>
                        <button onclick="moveItem(this, 'down')" class="btn-micro" title="Bajar"><i data-lucide="chevron-down" style="width:16px;"></i></button>
                    </div>
                    <div class="menu-label-box">
                        <span class="menu-label"><?= e($menu->label) ?></span>
                        <?php if($menu->page_title): ?>
                            <span class="page-link-tag"><i data-lucide="file-text" style="width:12px;"></i> <?= e($menu->page_title) ?></span>
                        <?php endif; ?>
                    </div>
                    <div><span class="url-slug"><?= e($menu->url) ?></span></div>
                    <div class="is-active-col" style="text-align:center;">
                        <?php if($menu->icon): ?>
                            <i data-lucide="<?= e($menu->icon) ?>" style="width:14px; vertical-align:middle; margin-right:4px; color: var(--text-main);"></i>
                        <?php endif; ?>
                        <span style="background: <?php echo $menu->is_active ? '#d1fae5' : '#fee2e2'; ?>; color: <?php echo $menuStyle->is_active ? '#065f46' : '#991b1b'; ?>; padding: 4px 8px; border-radius: 4px; font-size: 10px; font-weight: 700;">
                            <?php echo $menu->is_active ? 'PUBLISHED' : 'DRAFT'; ?>
                        </span>
                    </div>
                    <div class="action-btns">
                        <?php if (isset($is_trash) && $is_trash): ?>
                            <button type="button" onclick="postWithCsrf('<?php echo URLROOT; ?>/admin/menu/restore/<?php echo (int)$menu->id; ?>')"
                                class="action-icon" style="color: var(--text-main); background:none; border:0; cursor:pointer;" title="Restaurar"><i data-lucide="rotate-ccw" class="u-icon-18"></i></button>
                            <button type="button" onclick="postWithCsrf('<?php echo URLROOT; ?>/admin/menu/deletePermanent/<?php echo (int)$menu->id; ?>', '¿Eliminar permanentemente?')"
                                class="action-icon" style="color: #ef4444; background:none; border:0; cursor:pointer;" title="Eliminar Permanente"><i data-lucide="trash-2" class="u-icon-18"></i></button>
                        <?php else: ?>
                            <a href="<?= e($menu->url) ?>" target="_blank" rel="noopener noreferrer"
                                class="action-icon" style="color: var(--brand-orange);" title="Ver"><i data-lucide="external-link" class="u-icon-18"></i></a>
                            <a href="javascript:void(0)" onclick='editMenu(<?= json_encode($menu, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                                class="action-icon" style="color: var(--text-main);" title="Editar"><i data-lucide="edit" class="u-icon-18"></i></a>
                            <button type="button" onclick="postWithCsrf('<?php echo URLROOT; ?>/admin/menu/delete/<?php echo (int)$menu->id; ?>', '¿Mover este enlace a la papelera?')"
                                class="action-icon" style="color: #ef4444; background:none; border:0; cursor:pointer;" title="Eliminar"><i data-lucide="trash-2" class="u-icon-18"></i></button>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="children-container">
                    <?php 
                    // Render children
                    foreach ($children as $child):
                        if ($child->parent_id == $menu->id):
                    ?>
                        <div class="menu-item is-child" data-id="<?php echo $child->id; ?>">
                            <div class="drag-handle"><i data-lucide="grip-vertical" style="width:16px;"></i></div>
                            <div class="order-container">
                                <button onclick="moveItem(this, 'up')" class="btn-micro" title="Subir"><i data-lucide="chevron-up" class="u-icon-14"></i></button>
                                <span class="order-num" style="font-size:12px; opacity:0.6;"><?php echo $child->sort_order; ?></span>
                                <button onclick="moveItem(this, 'down')" class="btn-micro" title="Bajar"><i data-lucide="chevron-down" class="u-icon-14"></i></button>
                            </div>
                            <div class="menu-label-box" style="padding-left:15px; border-left: 1px solid var(--border-color); margin-left: 5px;">
                                <span class="menu-label" style="font-weight:600; font-size:13px; color: var(--text-muted);"><?= e($child->label) ?></span>
                                <?php if($child->page_title): ?>
                                    <span class="page-link-tag" style="opacity:0.8;"><i data-lucide="file-text" style="width:10px;"></i> <?= e($child->page_title) ?></span>
                                <?php endif; ?>
                            </div>
                            <div><span class="url-slug" style="background:var(--white);"><?= e($child->url) ?></span></div>
                            <div class="is-active-col" style="text-align:center;">
                                <span style="font-size:9px; color: <?php echo $child->is_active ? '#22c55e' : '#64748b'; ?>; font-weight:800; border: 1px solid currentColor; padding: 1px 4px; border-radius: 3px;">
                                    <?php echo $child->is_active ? 'ON' : 'OFF'; ?>
                                </span>
                            </div>
                            <div class="action-btns">
                                <?php if (isset($is_trash) && $is_trash): ?>
                                    <button type="button" onclick="postWithCsrf('<?php echo URLROOT; ?>/admin/menu/restore/<?php echo (int)$child->id; ?>')"
                                        class="action-icon" style="color: var(--text-main); background:none; border:0; cursor:pointer;" title="Restaurar"><i data-lucide="rotate-ccw" class="u-icon-16"></i></button>
                                    <button type="button" onclick="postWithCsrf('<?php echo URLROOT; ?>/admin/menu/deletePermanent/<?php echo (int)$child->id; ?>', '¿Eliminar permanentemente?')"
                                        class="action-icon" style="color: #ef4444; background:none; border:0; cursor:pointer;" title="Eliminar Permanente"><i data-lucide="trash-2" class="u-icon-16"></i></button>
                                <?php else: ?>
                                    <a href="<?= e($child->url) ?>" target="_blank" rel="noopener noreferrer"
                                        class="action-icon" style="color: var(--brand-orange);" title="Ver"><i data-lucide="external-link" class="u-icon-16"></i></a>
                                    <a href="javascript:void(0)" onclick='editMenu(<?= json_encode($child, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                                        class="action-icon" style="color: var(--text-main);" title="Editar"><i data-lucide="edit" class="u-icon-16"></i></a>
                                    <button type="button" onclick="postWithCsrf('<?php echo URLROOT; ?>/admin/menu/delete/<?php echo (int)$child->id; ?>', '¿Mover este enlace a la papelera?')"
                                        class="action-icon" style="color: #ef4444; background:none; border:0; cursor:pointer;" title="Eliminar"><i data-lucide="trash-2" class="u-icon-16"></i></button>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php 
                        endif;
                    endforeach; 
                    ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Modal for Create/Edit -->
<div id="menuModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 2000; align-items: center; justify-content: center;">
    <div style="background: var(--white); width: 90%; max-width: 500px; border-radius: 8px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.2);">
        <div style="padding: 20px; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center;">
            <h3 id="modalTitle" style="margin: 0;">Agregar Enlace</h3>
            <button onclick="closeMenuModal()" style="background: none; border: none; cursor: pointer; color: var(--text-muted);"><i data-lucide="x"></i></button>
        </div>
        <form id="menuForm" method="POST" action="<?php echo URLROOT; ?>/admin/menu/create" style="padding: 20px;">
            <?= csrf_field() ?>
            <div class="form-group u-mb-15">
                <label style="display: block; margin-bottom: 5px; font-weight: 600;">Etiqueta (Texto visible)</label>
                <div style="display: flex; gap: 10px;">
                    <input type="text" name="label" id="menuLabel" style="flex: 1; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;" required>
                    <div style="width: 100px;">
                        <input type="text" name="icon" id="menuIcon" placeholder="Icono (Lucide)" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;" title="Nombre de icono Lucide (ej: home, star, info)">
                    </div>
                </div>
                <small style="color: #888;">Ejemplos de iconos: home, star, mail, info, phone.</small>
            </div>
            <div class="form-group u-mb-15">
                <label style="display: block; margin-bottom: 5px; font-weight: 600;">Vincular a Página <small style="color:#888; font-weight:normal;">(Autocompleta URL)</small></label>
                <select name="page_id" id="menuPageId" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;" onchange="suggestUrlFromPage(this)">
                    <option value="">-- Personalizado (Escribir URL abajo) --</option>
                    <?php if(isset($pages)): ?>
                        <?php foreach($pages as $p): ?>
                            <option value="<?= (int)$p->id ?>" data-slug="/<?= e($p->slug) ?>"><?= e($p->title) ?></option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>
            <div class="form-group u-mb-15">
                <label style="display: block; margin-bottom: 5px; font-weight: 600;">URL / Slug</label>
                <input type="text" name="url" id="menuUrl" placeholder="/nosotros o http://..." style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;" required>
            </div>
            <div class="form-group u-mb-15">
                <label style="display: block; margin-bottom: 5px; font-weight: 600;">Enlace Superior (Opcional)</label>
                <select name="parent_id" id="menuParent" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;">
                    <option value="">-- Ninguno (Enlace de nivel superior) --</option>
                    <?php if(isset($parentOptions)): ?>
                        <?php foreach($parentOptions as $parent): ?>
                            <option value="<?= (int)$parent->id ?>"><?= e($parent->label) ?></option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>
            <div class="form-group u-mb-15">
                <label style="display: block; margin-bottom: 5px; font-weight: 600;">Orden</label>
                <input type="number" name="sort_order" id="menuOrder" value="0" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;" required>
            </div>
            <div class="form-group" style="margin-bottom: 20px; display: flex; gap: 20px;">
                <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                    <input type="checkbox" name="is_active" id="menuActive" checked> Enlace activo
                </label>
                <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                    <input type="checkbox" name="target_blank" id="menuTarget"> Abrir en nueva pestaña
                </label>
            </div>
            <div style="text-align: right; border-top: 1px solid var(--border-color); padding-top: 20px;">
                <button type="button" onclick="closeMenuModal()" class="btn" style="margin-right: 10px;">Cancelar</button>
                <button type="submit" class="btn btn-primary" style="background: var(--brand-orange); color: white;">Guardar Enlace</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal for Visual Settings -->
<div id="menuSettingsModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 2000; align-items: center; justify-content: center;">
    <div style="background: var(--white); width: 90%; max-width: 600px; border-radius: 8px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.2);">
        <div style="padding: 20px; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0; display:flex; align-items:center; gap:8px;"><i data-lucide="palette"></i> Configuración Visual del Menú</h3>
            <button onclick="closeMenuSettingsModal()" style="background: none; border: none; cursor: pointer; color: var(--text-muted);"><i data-lucide="x"></i></button>
        </div>
        <form method="POST" action="<?php echo URLROOT; ?>/admin/menu/settings" style="padding: 20px; max-height: 70vh; overflow-y: auto;">
            <?= csrf_field() ?>
            <h4 style="margin-top: 0; margin-bottom: 15px; color: var(--text-main);">Estilos Generales</h4>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 15px;">
                <div class="form-group">
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">Color Fondo Navbar</label>
                    <input type="color" name="bg_color" value="<?php echo $menuStyle->bg_color ?? '#ffffff'; ?>" style="width: 100%; padding: 5px; border: 1px solid var(--border-color); border-radius: 6px; height: 40px;">
                </div>
                <div class="form-group">
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">Transparencia de Fondo (%)</label>
                    <input type="range" name="bg_opacity" min="0" max="100" value="<?php echo $menuStyle->bg_opacity ?? '98'; ?>" style="width: 100%; margin-top: 10px;" oninput="this.nextElementSibling.innerText = this.value + '%'">
                    <span style="font-size: 12px; font-weight: bold; color: var(--text-main);"><?php echo $menuStyle->bg_opacity ?? '98'; ?>%</span>
                </div>
            </div>
            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px; margin-bottom: 20px;">
                <div class="form-group">
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">Color de Enlaces</label>
                    <input type="color" name="link_color" value="<?php echo $menuStyle->link_color ?? '#1c2234'; ?>" style="width: 100%; padding: 5px; border: 1px solid var(--border-color); border-radius: 6px; height: 40px;">
                </div>
                <div class="form-group">
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">Color Enlaces (Hover)</label>
                    <input type="color" name="link_hover_color" value="<?php echo $menuStyle->link_hover_color ?? '#20c997'; ?>" style="width: 100%; padding: 5px; border: 1px solid var(--border-color); border-radius: 6px; height: 40px;">
                </div>
                <div class="form-group">
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">Velocidad Transición</label>
                    <select name="transition_speed" style="width: 100%; padding: 8px; border: 1px solid var(--border-color); border-radius: 6px;">
                        <option value="0.2s" <?php echo (($menuStyle->transition_speed ?? '') == '0.2s') ? 'selected' : ''; ?>>Rápida (0.2s)</option>
                        <option value="0.3s" <?php echo (($menuStyle->transition_speed ?? '0.3s') == '0.3s') ? 'selected' : ''; ?>>Normal (0.3s)</option>
                        <option value="0.5s" <?php echo (($menuStyle->transition_speed ?? '') == '0.5s') ? 'selected' : ''; ?>>Lenta (0.5s)</option>
                    </select>
                </div>
            </div>

            <h4 style="margin-top: 10px; margin-bottom: 15px; color: var(--text-main); border-top: 1px solid var(--border-color); padding-top: 15px;">Botón Superior Derecho (CTA)</h4>
            <div class="form-group u-mb-15">
                <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 600;">
                    <input type="checkbox" name="cta_enabled" value="1" <?php echo (!isset($menuStyle->cta_enabled) || $menuStyle->cta_enabled) ? 'checked' : ''; ?>> Mostrar botón
                </label>
            </div>
            
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 15px;">
                <div class="form-group">
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">Texto del Botón</label>
                    <input type="text" name="cta_text" value="<?php echo $menuStyle->cta_text ?? 'Contacto'; ?>" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;">
                </div>
                <div class="form-group">
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">URL / Enlace</label>
                    <input type="text" name="cta_url" value="<?php echo $menuStyle->cta_url ?? '/solicitar-informacion'; ?>" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px;">
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px; margin-bottom: 20px;">
                <div class="form-group">
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">Fondo Botón</label>
                    <input type="color" name="cta_bg_color" value="<?php echo $menuStyle->cta_bg_color ?? '#20c997'; ?>" style="width: 100%; padding: 5px; border: 1px solid var(--border-color); border-radius: 6px; height: 40px;">
                </div>
                <div class="form-group">
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">Fondo (Hover)</label>
                    <input type="color" name="cta_hover_color" value="<?php echo $menuStyle->cta_hover_color ?? '#17a589'; ?>" style="width: 100%; padding: 5px; border: 1px solid var(--border-color); border-radius: 6px; height: 40px;">
                </div>
                <div class="form-group">
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">Texto Botón</label>
                    <input type="color" name="cta_text_color" value="<?php echo $menuStyle->cta_text_color ?? '#ffffff'; ?>" style="width: 100%; padding: 5px; border: 1px solid var(--border-color); border-radius: 6px; height: 40px;">
                </div>
            </div>

            <div style="text-align: right; border-top: 1px solid var(--border-color); padding-top: 20px;">
                <button type="button" onclick="closeMenuSettingsModal()" class="btn" style="margin-right: 10px;">Cancelar</button>
                <button type="submit" class="btn btn-primary" style="background: var(--brand-orange); color: white;">Guardar Configuración</button>
            </div>
        </form>
    </div>
</div>

<style nonce="<?= csp_nonce() ?>">
    .btn-micro {
        background: none;
        border: none;
        cursor: pointer;
        padding: 2px;
        color: #999;
        line-height: 1;
        transition: color 0.2s, transform 0.1s;
    }
    .btn-micro:hover { color: var(--brand-orange); transform: scale(1.2); }
    .menu-item.sortable-ghost { opacity: 0.4; background: var(--bg-light) !important; }
    .menu-item.sortable-drag { background: var(--white) !important; box-shadow: 0 10px 20px rgba(0,0,0,0.1); }
</style>

<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js" integrity="sha384-eeLEhtwdMwD3X9y+8P3Cn7Idl/M+w8H4uZqkgD/2eJVkWIN1yKzEj6XegJ9dL3q0" crossorigin="anonymous"></script>
<script nonce="<?= csp_nonce() ?>">
    let hasOrderChanges = false;

    function openMenuModal() {
        document.getElementById('modalTitle').innerText = 'Crear Nueva';
        document.getElementById('menuForm').action = '<?php echo URLROOT; ?>/admin/menu/create';
        document.getElementById('menuLabel').value = '';
        document.getElementById('menuUrl').value = '';
        document.getElementById('menuParent').value = '';
        document.getElementById('menuPageId').value = '';
        document.getElementById('menuIcon').value = '';
        document.getElementById('menuTarget').checked = false;
        document.getElementById('menuOrder').value = '0';
        document.getElementById('menuActive').checked = true;
        document.getElementById('menuModal').style.display = 'flex';
    }

    function closeMenuModal() {
        document.getElementById('menuModal').style.display = 'none';
    }

    function openMenuSettingsModal() {
        document.getElementById('menuSettingsModal').style.display = 'flex';
    }

    function closeMenuSettingsModal() {
        document.getElementById('menuSettingsModal').style.display = 'none';
    }

    function editMenu(menu) {
        document.getElementById('modalTitle').innerText = 'Editar Enlace';
        document.getElementById('menuForm').action = '<?php echo URLROOT; ?>/admin/menu/update/' + menu.id;
        document.getElementById('menuLabel').value = menu.label;
        document.getElementById('menuUrl').value = menu.url;
        document.getElementById('menuParent').value = menu.parent_id || '';
        document.getElementById('menuPageId').value = menu.page_id || '';
        document.getElementById('menuIcon').value = menu.icon || '';
        document.getElementById('menuTarget').checked = menu.target_blank == 1;
        document.getElementById('menuOrder').value = menu.sort_order;
        document.getElementById('menuActive').checked = menu.is_active == 1;
        document.getElementById('menuModal').style.display = 'flex';
    }

    function suggestUrlFromPage(select) {
        const opt = select.options[select.selectedIndex];
        const slug = opt.getAttribute('data-slug');
        if (slug) {
            document.getElementById('menuUrl').value = slug;
        }
    }

    // Reordering Logic
    const menuList = document.getElementById('menuList');
    if (menuList && !<?php echo isset($is_trash) ? 'true' : 'false'; ?>) {
        // Parent items (Groups)
        new Sortable(menuList, {
            animation: 150,
            handle: '.is-parent > .drag-handle',
            draggable: '.menu-group',
            ghostClass: 'sortable-ghost',
            dragClass: 'sortable-drag',
            onEnd: function() {
                updateVisualNumbers();
                notifyChanges();
            }
        });

        // Child items (Inside groups)
        document.querySelectorAll('.children-container').forEach(container => {
            new Sortable(container, {
                animation: 150,
                handle: '.is-child > .drag-handle',
                draggable: '.is-child',
                ghostClass: 'sortable-ghost',
                onEnd: function() {
                    updateVisualNumbers();
                    notifyChanges();
                }
            });
        });
    }

    function moveItem(btn, direction) {
        const item = btn.closest('.menu-item');
        const container = item.parentElement;
        const target = item.classList.contains('is-parent') ? item.closest('.menu-group') : item;
        const parent = target.parentElement;

        if (direction === 'up') {
            const prev = target.previousElementSibling;
            if (prev) parent.insertBefore(target, prev);
        } else {
            const next = target.nextElementSibling;
            if (next) parent.insertBefore(next, target);
        }
        updateVisualNumbers();
        notifyChanges();
    }

    function updateVisualNumbers() {
        const numbers = document.querySelectorAll('.order-num');
        numbers.forEach((span, idx) => {
            span.innerText = idx;
        });
    }

    function notifyChanges() {
        hasOrderChanges = true;
        const btn = document.getElementById('saveOrderBtn');
        if (btn) {
            btn.style.display = 'inline-flex';
            btn.classList.add('pulse'); // hypothetical pulse class
        }
    }

    async function saveNewOrder() {
        const items = document.querySelectorAll('.menu-item');
        const ids = Array.from(items).map(item => item.dataset.id);
        
        const saveBtn = document.getElementById('saveOrderBtn');
        const originalHtml = saveBtn.innerHTML;
        saveBtn.innerHTML = '<i data-lucide="loader-2" class="spin"></i> Guardando...';
        lucide.createIcons();

        try {
            const formData = new FormData();
            ids.forEach(id => formData.append('ids[]', id));
            formData.append('csrf_token', document.querySelector('meta[name="csrf-token"]').content);

            const response = await fetch('<?php echo URLROOT; ?>/admin/menu/reorder', {
                method: 'POST',
                body: formData
            });

            const res = await response.json();
            if (res.status === 'success') {
                saveBtn.style.background = '#d1fae5';
                saveBtn.style.color = '#065f46';
                saveBtn.innerHTML = '<i data-lucide="check"></i> ¡Guardado!';
                lucide.createIcons();
                setTimeout(() => {
                    saveBtn.style.display = 'none';
                    saveBtn.innerHTML = originalHtml;
                    saveBtn.style.background = '';
                    saveBtn.style.color = '';
                    lucide.createIcons();
                    hasOrderChanges = false;
                }, 2000);
            } else {
                alert('Error al guardar el orden');
                saveBtn.innerHTML = originalHtml;
                lucide.createIcons();
            }
        } catch (err) {
            console.error(err);
            alert('Error de conexión');
            saveBtn.innerHTML = originalHtml;
            lucide.createIcons();
        }
    }

    window.onbeforeunload = function() {
        if (hasOrderChanges) return "¿Deseas salir sin guardar los cambios de orden?";
    };

    lucide.createIcons();
</script>

<?php require APPROOT . '/app/Views/admin/layout/footer.view.php'; ?>
