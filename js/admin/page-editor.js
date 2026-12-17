(function (editor) {
    'use strict';

    const layout = document.getElementById('pageBuilderLayout');
    const sectionsList = document.getElementById('sections-list');
    const trash = document.getElementById('draft-trash');
    const trashList = document.getElementById('draft-trash-list');
    const trashCount = document.getElementById('draft-trash-count');
    const trashEmpty = document.getElementById('draft-trash-empty');
    const {pageId, sectionUrls, urlRoot, mediaUrl} = layout.dataset;
    const preferences = window.EoloAdminPreferences;
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const pageForm = document.getElementById('pageSettingsForm');
    const saveStatus = document.getElementById('pageSaveStatus');
    const commandStatus = document.getElementById('editorCommandStatus');
    const labels = JSON.parse(layout.dataset.stateLabels);
    const media = editor.createMedia({sectionsList, urlRoot, mediaUrl});
    window.EoloSectionRichText?.setMedia(media);
    const editorState = editor.createState({
        pageForm,
        sectionsList,
        pageId,
        csrf,
        reorderUrl: sectionUrls + '/reorder/' + pageId,
        labels,
        saveMessage,
        onDraftSaved: reloadPreview,
        onOrderSaved: () => { renumberCards(); reloadPreview(); },
        onSectionSaved: async (form, data) => {
            await forms.applySaved(form, data);
            reloadPreview();
            draftStatus();
        },
    });
    const {ajax, scheduleAutosave, flushWorking, hasPending, saveSectionForm, commitReorder} = editorState;
    const forms = editor.createForms({
        loadForm: async id => {
            await editorState.waitForWrites();
            return ajax(`${sectionUrls}/form/${id}?page_id=${pageId}`, {method: 'GET'});
        },
        trackSection: editorState.trackSection,
        initMediaFields: media.initMediaFields,
        labels,
    });
    const {openEditPanel} = forms;

    function saveMessage(message) {
        if (commandStatus.textContent === message) return;
        saveStatus.textContent = message;
        commandStatus.textContent = message;
    }

    function draftStatus(detail = '') {
        saveMessage([hasPending() ? labels.dirty : labels.draft, detail].filter(Boolean).join(' · '));
    }

    function saveError(err) {
        saveMessage(editorState.hasConflict() ? labels.conflict : err.message + ' ' + labels.retry);
    }

    function reloadComposition(focusId = null) {
        try {
            if (focusId !== null) sessionStorage.setItem('eolo:composition-focus', String(focusId));
        } catch (_) {}
        window.location.reload();
    }

    pageForm.addEventListener('input', scheduleAutosave);
    pageForm.addEventListener('change', scheduleAutosave);
    pageForm.addEventListener('invalid', () => {
        if (layout.classList.contains('sidebar-collapsed')) setSidebarCollapsed(false);
    }, true);
    pageForm.addEventListener('submit', async event => {
        event.preventDefault();
        try { await flushWorking(true); }
        catch (err) { saveError(err); }
    });
    window.addEventListener('beforeunload', event => {
        if (editorState.hasConflict() || hasPending() || editorState.isWriting()) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    document.querySelectorAll('.js-working-preview').forEach(link => link.addEventListener('click', async event => {
        if (!hasPending() && !editorState.hasConflict()) return;
        event.preventDefault();
        if (editorState.hasConflict()) { showToast('Resuelve el conflicto antes de abrir la vista previa.', 'error'); return; }
        const preview = window.open('about:blank', '_blank');
        if (preview) preview.opener = null;
        try {
            await flushWorking();
            if (preview) preview.location.replace(link.href);
            else showToast('Borrador guardado. Pulsa Vista previa de nuevo para abrirla.');
        } catch (err) {
            preview?.close();
            saveMessage(err.message);
            showToast(err.message, 'error');
        }
    }));

    const recovery = document.getElementById('autosaveRecovery');
    const pending = JSON.parse(layout.dataset.pendingForm);
    document.getElementById('dismissAutosave')?.addEventListener('click', () => recovery?.remove());
    document.getElementById('recoverAutosave')?.addEventListener('click', () => {
        if (!pageForm || !pending) return;
        ['title','slug','layout','publish_at','unpublish_at'].forEach(name => {
            const input = pageForm.elements[name];
            if (input && pending[name] !== undefined) input.value = pending[name] ?? '';
        });
        const seoFields = {meta_title:'seo_meta_title', meta_description:'seo_meta_description', canonical_url:'seo_meta_canonical', focus_keyword:'seo_meta_focus_keyword', og_title:'seo_meta_og_title', og_description:'seo_meta_og_description', og_image:'seo_meta_og_image', schema_json:'seo_meta_schema'};
        Object.entries(seoFields).forEach(([key, name]) => {
            const input = pageForm.elements[name];
            if (input && pending.seo && pending.seo[key] !== undefined) input.value = pending.seo[key] ?? '';
        });
        if (pending.seo) {
            const noindex = pageForm.elements['seo_meta_noindex'];
            const nofollow = pageForm.elements['seo_meta_nofollow'];
            if (noindex) noindex.checked = Number(pending.seo.robots_index) === 0;
            if (nofollow) nofollow.checked = Number(pending.seo.robots_follow) === 0;
        }
        pageForm.querySelectorAll('input[name="categories[]"]').forEach(input => {
            input.checked = (pending.categories || []).map(String).includes(input.value);
        });
        recovery?.remove();
        scheduleAutosave();
        if (commandStatus) commandStatus.textContent = 'Borrador automático recuperado; guarda para aplicar';
    });

    const historyBtn = document.getElementById('showRevisionHistory');
    const historyBox = document.getElementById('revisionHistory');
    if (historyBtn && historyBox) historyBtn.addEventListener('click', async () => {
        historyBox.hidden = false;
        historyBox.textContent = 'Cargando historial…';
        try {
            const r = await fetch(layout.dataset.revisionsUrl, {headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}});
            const data = await r.json();
            historyBox.replaceChildren();
            (data.revisions || []).forEach(rev => {
                const row = document.createElement('div'); row.style.cssText='display:flex;align-items:center;justify-content:space-between;gap:8px;padding:7px 0;border-bottom:1px solid #e2e8f0;';
                const label = document.createElement('span'); label.textContent = (rev.kind || 'manual') + ' · ' + (rev.created_at || '') + (rev.user_name ? ' · ' + rev.user_name : '');
                const restore = document.createElement('button'); restore.type='button'; restore.className='btn btn-outline'; restore.style.cssText='padding:4px 8px;font-size:11px;'; restore.textContent='Restaurar';
                restore.addEventListener('click', async () => {
                    if (!await window.EoloAdminDialog.confirm('¿Restaurar esta revisión en el borrador? La página pública seguirá igual hasta publicar.')) return;
                    await finalWrite(layout.dataset.restoreUrl + '/' + rev.id);
                });
                row.append(label, restore); historyBox.appendChild(row);
            });
            if (!historyBox.children.length) historyBox.textContent = 'Todavía no hay revisiones guardadas.';
        } catch (_) { historyBox.textContent = 'No se pudo cargar el historial.'; }
    });


    function showToast(message, type) {
        window.EoloAdminNotify.show(message, type);
    }

    let previewTimer;
    let restorePosition = null;
    function reloadPreview() {
        clearTimeout(previewTimer);
        previewTimer = setTimeout(() => {
            if (!previewFrame.hasAttribute('src') || side.style.display === 'none') return;
            restorePosition = previewPosition();
            previewFrame.src = previewFrame.dataset.src;
        }, 240);
    }

    // Temporary top banner with an Undo action (soft-deleted sections).
    function showUndoBanner(msg, onUndo) {
        const existing = document.getElementById('pb-undo');
        if (existing) existing.remove();
        const bar = document.createElement('div');
        bar.id = 'pb-undo';
        bar.style.cssText = 'position:fixed;top:0;left:0;right:0;z-index:3100;background:var(--brand-navy);color:#fff;padding:12px 20px;display:flex;align-items:center;justify-content:center;gap:18px;font-size:14px;box-shadow:0 4px 12px rgba(0,0,0,.2);';
        const span = document.createElement('span');
        span.textContent = msg;
        const btn = document.createElement('button');
        btn.textContent = 'Deshacer';
        btn.style.cssText = 'background:var(--brand-orange);color:#fff;border:0;padding:6px 16px;border-radius:6px;cursor:pointer;font-weight:600;';
        bar.appendChild(span); bar.appendChild(btn);
        document.body.appendChild(bar);
        const timer = setTimeout(() => bar.remove(), 6000);
        btn.addEventListener('click', async () => {
            clearTimeout(timer);
            bar.remove();
            try { await onUndo(); } catch (err) { showToast(err.message, 'error'); }
        });
    }

    // ─── Live Preview toggle ────────────────────────────────────
    // aria-expanded queda sincronizado con el estado real para que
    // los lectores de pantalla anuncien el panel correctamente.
    const toggleBtn = document.getElementById('toggleLivePreview');
    const side      = document.getElementById('previewIframeSide');

    function setLivePreviewOpen(open) {
        const frame = side.querySelector('iframe');
        if (open && !frame.hasAttribute('src')) frame.src = frame.dataset.src;
        side.style.display = open ? 'flex' : 'none';
        toggleBtn.style.background = open ? 'var(--brand-orange)' : 'transparent';
        toggleBtn.style.color      = open ? 'white' : 'var(--brand-orange)';
        toggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        layout.classList.toggle('with-preview', open);
        try { preferences.set('builder-live-preview', open ? 'true' : 'false'); } catch (_) {}
    }
    toggleBtn.addEventListener('click', async () => {
        const open = side.style.display === 'none';
        try { if (open && hasPending()) await flushWorking(); setLivePreviewOpen(open); }
        catch (err) { showToast(err.message, 'error'); }
    });
    if (preferences.get('builder-live-preview', 'keepLivePreviewOpen') === 'true') {
        setLivePreviewOpen(true);
    }

    // ─── Toggle "Mostrar ayuda" — persistido en localStorage ────
    const helpToggle = document.getElementById('pageHelpToggle');
    function setHelp(on) {
        document.body.classList.toggle('page-help-on', on);
        helpToggle.checked = on;
        try { preferences.set('builder-help', on ? '1' : '0'); } catch (_) {}
    }
    setHelp(preferences.get('builder-help', 'pageHelpOn') === '1');
    helpToggle.addEventListener('change', () => setHelp(helpToggle.checked));

    // ─── Toggle "Ocultar Config." — colapsa el aside con persistencia
    const toggleSidebarBtn = document.getElementById('toggleSidebar');
    const sidebarLabel     = document.getElementById('toggleSidebarLabel');
    function setSidebarCollapsed(collapsed) {
        layout.classList.toggle('sidebar-collapsed', collapsed);
        sidebarLabel.textContent = collapsed ? 'Mostrar Config.' : 'Ocultar Config.';
        const iconEl = toggleSidebarBtn.querySelector('i, svg');
        if (iconEl) iconEl.setAttribute('data-lucide', collapsed ? 'panel-left-open' : 'panel-left-close');
        toggleSidebarBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        if (window.lucide) lucide.createIcons();
        try { preferences.set('builder-sidebar', collapsed ? '1' : '0'); } catch (_) {}
    }
    // Default: collapsed. Only when the user has explicitly opened it
    // ('0' stored) do we start expanded; null/'1' both mean collapsed.
    setSidebarCollapsed(preferences.get('builder-sidebar', 'pageSidebarCollapsed') !== '0');
    toggleSidebarBtn.addEventListener('click', () => {
        setSidebarCollapsed(!layout.classList.contains('sidebar-collapsed'));
    });

    // Keep the document's viewport independent of the available panel width.
    const previewWorkspace = side.querySelector('.preview-workspace');
    const previewStage = side.querySelector('.preview-stage');
    const previewFrame = document.getElementById('iframePreview');
    const previewOrigin = new URL(previewFrame.dataset.src, location.href).origin;
    const previewTheme = document.getElementById('previewTheme');
    const previewMode = document.getElementById('previewMode');
    const validId = id => Number.isSafeInteger(id) && id !== 0;
    const findCard = id => validId(id) ? sectionsList.querySelector('[data-section-id="' + id + '"]') : null;
    let selectedCard = null;
    let revealOnLoad = false;

    function previewPosition() {
        try {
            const view = previewFrame.contentWindow;
            if (view.location.href !== previewFrame.dataset.src) return null;
            const section = view.document.querySelector('[data-preview-section="' + selectedCard?.dataset.sectionId + '"]');
            const rect = section?.getBoundingClientRect();
            return {scrollY: view.scrollY, offset: rect && rect.top < view.innerHeight && rect.bottom > 0 ? rect.top : null};
        } catch (_) { return null; }
    }

    function syncPreview({restore = false, reveal = false} = {}) {
        if (previewOrigin !== location.origin) return;
        previewFrame.contentWindow?.postMessage({
            type: 'eolo:preview-state',
            theme: previewTheme.value,
            mode: previewMode.value,
            id: selectedCard ? Number(selectedCard.dataset.sectionId) : null,
            reveal: reveal || (restore && revealOnLoad),
            ...(restore && restorePosition),
        }, previewOrigin);
        if (restore) {
            restorePosition = null;
            revealOnLoad = false;
        }
    }

    function closeSection(card, focus = true) {
        const box = card.querySelector('.section-edit-panel');
        const opener = card.querySelector('[data-toggle-edit]');
        box.style.display = 'none';
        opener.setAttribute('aria-expanded', 'false');
        if (selectedCard === card) {
            selectedCard = null;
            card.removeAttribute('data-selected');
            opener.removeAttribute('aria-current');
            document.getElementById('builderSelectionStatus').textContent = '';
            revealOnLoad = false;
            if (focus) syncPreview();
        }
        if (focus) opener.focus();
    }

    function markSelected(card) {
        if (selectedCard === card) return;
        if (selectedCard) closeSection(selectedCard, false);
        selectedCard = card;
        card?.setAttribute('data-selected', '');
        card?.querySelector('[data-toggle-edit]').setAttribute('aria-current', 'true');
    }

    function selectSection(card, {reveal = false, focus = true, announce = true} = {}) {
        markSelected(card);
        if (reveal) {
            try { revealOnLoad = !previewFrame.contentDocument?.querySelector('[data-preview-section="' + card.dataset.sectionId + '"]'); }
            catch (_) { revealOnLoad = true; }
        }
        syncPreview({reveal});
        if (announce) {
            const name = card.querySelector('.js-section-label').textContent.trim();
            document.getElementById('builderSelectionStatus').textContent = labels.selected.replace('{section}', () => name);
        }
        return openEditPanel(card.dataset.sectionId, {focus});
    }

    function focusAfterRemoval(card, next) {
        const wasSelected = card === selectedCard;
        if (wasSelected) markSelected(null);
        const target = next?.querySelector('[data-toggle-edit]') || smAddBtn;
        target.focus();
        draftStatus(wasSelected ? labels.removed : '');
    }

    // Back/forward navigation can restore an already expanded DOM.
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        sectionsList.querySelectorAll(':scope > .section-item').forEach(card => closeSection(card, false));
        sectionsList.querySelectorAll('.section-edit-panel details[open]').forEach(group => {
            group.open = false;
        });
        document.getElementById('builderSelectionStatus').textContent = '';
        revealOnLoad = false;
        restorePosition = null;
        syncPreview();
    });
    previewTheme.addEventListener('change', () => syncPreview());
    previewMode.addEventListener('change', () => {
        if (!previewPosition() && previewMode.value === 'edit') reloadPreview();
        syncPreview();
    });
    window.addEventListener('message', event => {
        if (event.origin !== previewOrigin || event.origin !== location.origin || event.source !== previewFrame.contentWindow) return;
        if (event.data?.type === 'eolo:preview-ready') {
            syncPreview({restore: true});
            return;
        }
        if (event.data?.type === 'eolo:preview-select' && previewMode.value === 'edit') {
            const card = findCard(event.data.id);
            if (card) void selectSection(card);
        }
    });

    const previewButtons = Array.from(side.querySelectorAll('[data-preview-width]'));
    let previewDevice = previewButtons[2];
    const customWidth = document.getElementById('previewCustomWidth');
    let rotated = false;
    function fitPreview() {
        const {previewWidth: width, previewHeight: height} = previewDevice.dataset;
        const previewWidth = customWidth.value && customWidth.validity.valid ? customWidth.value : (rotated ? height : width);
        const previewHeight = rotated ? width : height;
        const scale = Math.min(1, previewWorkspace.clientWidth / previewWidth);
        previewFrame.style.width = previewWidth + 'px';
        previewFrame.style.height = previewHeight + 'px';
        previewFrame.style.transform = 'scale(' + scale + ')';
        previewStage.style.width = Math.floor(previewWidth * scale) + 'px';
        previewStage.style.height = Math.ceil(previewHeight * scale) + 'px';
        document.getElementById('previewSize').textContent = previewWidth + ' × ' + previewHeight;
        previewButtons.forEach(button => button.setAttribute('aria-pressed', String(button === previewDevice && !customWidth.value)));
    }
    previewButtons.forEach(button => button.addEventListener('click', () => {
        previewDevice = button;
        customWidth.value = '';
        rotated = false;
        fitPreview();
    }));
    customWidth.addEventListener('input', fitPreview);
    document.getElementById('previewRotate').addEventListener('click', () => {
        customWidth.value = '';
        rotated = !rotated;
        fitPreview();
    });
    new ResizeObserver(fitPreview).observe(previewWorkspace);
    fitPreview();

    const reloadBtn = document.getElementById('previewReload');
    if (reloadBtn) reloadBtn.addEventListener('click', async () => {
        try { if (hasPending()) await flushWorking(); else reloadPreview(); }
        catch (err) { showToast(err.message, 'error'); }
    });

    // Add-section insert modal (categorized + live search).
    // Identifiers are sm*-prefixed to avoid clashing with the media
    // library modal declared later in this same handler scope.
    const smAddBtn   = document.getElementById('addSectionBtn');
    const smModal    = document.getElementById('sectionModal');
    const smCloseBtn = document.getElementById('sectionModalClose');
    const smSearch   = document.getElementById('sectionSearch');
    const globalInsertMode = document.getElementById('globalInsertMode');
    const globalCategoryFilter = document.getElementById('globalCategoryFilter');
    const globalTypeFilter = document.getElementById('globalTypeFilter');
    const smGrid     = document.getElementById('sectionGrid');
    const smEmpty    = document.getElementById('sectionEmpty');
    const smCount    = document.getElementById('sectionResultCount');
    const smCats     = document.querySelectorAll('.sm-cat');
    const smCards    = smGrid ? Array.from(smGrid.querySelectorAll('.js-section-card')) : [];
    let smActiveCat = 'all';
    let smPreviousFocus = null;
    let smAfterId = '';
    let smParentId = '';
    let smParentSlot = '';
    let smAdding = false;
    const favorites = new Set();
    try {
        for (const key of JSON.parse(preferences.get('builder-favorites', 'eoloSectionFavorites') || '[]')) favorites.add(key);
    } catch (_) {}
    smCards.forEach(card => {
        const toggle = card.querySelector('[data-favorite-toggle]');
        const key = card.dataset.favoriteKey;
        const paint = () => {
            const on = favorites.has(key);
            toggle.classList.toggle('is-favorite', on);
            toggle.textContent = on ? '★' : '☆';
            toggle.setAttribute('aria-pressed', String(on));
        };
        paint();
        toggle.addEventListener('click', () => {
            if (favorites.has(key)) favorites.delete(key);
            else favorites.add(key);
            try { preferences.set('builder-favorites', JSON.stringify([...favorites])); } catch (_) {}
            paint();
            smFilter();
            if (card.hidden) smSearch.focus();
        });
    });

    function smFilter() {
        const normalize = text => text.toLowerCase().normalize('NFD').replace(/\p{M}/gu, '');
        const q = normalize(smSearch.value.trim());
        let visible = 0;
        smCards.forEach(card => {
            const matchCat = smActiveCat === 'all' || (smActiveCat === 'favorites' ? favorites.has(card.dataset.favoriteKey) : card.dataset.cat === smActiveCat);
            const isGlobal = card.dataset.cat === 'globales';
            const matchLibraryCategory = !isGlobal || !globalCategoryFilter?.value || card.dataset.category === globalCategoryFilter.value;
            const matchLibraryType = !isGlobal || !globalTypeFilter?.value || card.dataset.type === globalTypeFilter.value;
            card.hidden = !matchCat || !matchLibraryCategory || !matchLibraryType || !normalize(card.dataset.search).includes(q);
            if (!card.hidden) visible++;
        });
        smEmpty.hidden = visible !== 0;
        smCount.textContent = visible === 1 ? '1 bloque disponible' : visible + ' bloques disponibles';
    }
    function smOpen(opener) {
        if (smAdding) return;
        smPreviousFocus = opener;
        smAfterId = opener.dataset.addAfter ?? '';
        smParentId = opener.dataset.parentId ?? '';
        smParentSlot = opener.dataset.slot ?? '';
        for (const formId of ['sectionAddForm', 'globalAddForm']) {
            const form = document.getElementById(formId);
            form.elements.namedItem('parent_section_id').value = smParentId;
            form.elements.namedItem('parent_slot').value = smParentSlot;
        }
        smModal.returnValue = '';
        smModal.showModal();
        smFilter();
        smSearch.focus();
    }
    const smAddBtnEmpty = document.getElementById('addSectionBtnEmpty');
    smAddBtn.addEventListener('click', () => smOpen(smAddBtn));
    smAddBtnEmpty?.addEventListener('click', () => smOpen(smAddBtnEmpty));
    smCloseBtn.addEventListener('click', () => { if (!smAdding) smModal.close(); });
    smModal.addEventListener('cancel', event => { if (smAdding) event.preventDefault(); });
    smModal.addEventListener('close', () => {
        if (smModal.returnValue !== 'added') (smPreviousFocus?.isConnected ? smPreviousFocus : smAddBtn).focus();
    });
    smSearch.addEventListener('input', smFilter);
    globalCategoryFilter?.addEventListener('change', smFilter);
    globalTypeFilter?.addEventListener('change', smFilter);
    smCats.forEach(btn => btn.addEventListener('click', () => {
        smCats.forEach(cat => {
            cat.classList.toggle('is-active', cat === btn);
            cat.setAttribute('aria-pressed', String(cat === btn));
        });
        smActiveCat = btn.dataset.cat;
        smFilter();
    }));

    smGrid?.addEventListener('click', async event => {
        const pickThumbnail = event.target.closest('[data-pick-component-thumb]');
        if (pickThumbnail && smGrid.contains(pickThumbnail)) {
            const fields = pickThumbnail.closest('.component-meta-form');
            const input = fields?.querySelector('[name="thumbnail_media_id"]');
            const preview = fields?.querySelector('.component-thumbnail-preview');
            media.openMediaModal({selectedId: input?.value || '', apply: ([item]) => {
                if (!item || !input || !preview) return;
                input.value = String(item.id);
                const image = document.createElement('img');
                image.src = media.assetUrl(item.url);
                image.alt = 'Miniatura seleccionada';
                image.width = 80;
                image.height = 48;
                preview.replaceChildren(image);
                input.dispatchEvent(new Event('change', {bubbles: true}));
            }});
            return;
        }
        const button = event.target.closest('.js-component-action');
        if (!button || !smGrid.contains(button)) return;
        event.preventDefault();
        event.stopPropagation();
        const operation = button.dataset.operation;
        const id = Number(button.dataset.id);
        if (!id || button.disabled) return;
        button.disabled = true;
        try {
            await flushWorking(true);
            const body = new FormData();
            if (button.dataset.version) body.set('version', button.dataset.version);
            if (operation === 'rename') {
                const fields = button.closest('.component-meta-form');
                if (!fields || !fields.reportValidity()) return;
                ['name','category','description','thumbnail_media_id'].forEach(name => body.set(name, fields.elements[name].value));
            } else if (operation === 'duplicate') {
                const name = await window.EoloAdminDialog.name('Nombre del nuevo componente independiente:');
                if (name === null) return;
                body.set('name', name);
            } else if (operation === 'archive') {
                if (!await window.EoloAdminDialog.confirm('El componente dejará de aparecer para nuevas inserciones. Las instancias existentes seguirán funcionando. ¿Archivar?')) return;
            } else if (operation === 'delete') {
                const impact = await ajax(button.dataset.impactUrl, {method: 'GET'});
                const pages = impact.affected_pages.length ? '\n\nPáginas que se desvincularán:\n• ' + impact.affected_pages.join('\n• ') : '\n\nNo hay páginas con instancias activas.';
                if (!await window.EoloAdminDialog.confirm('Se guardará cada instancia como copia independiente y se borrará el componente global.' + pages + '\n\n¿Continuar?')) return;
            } else return;
            const result = await ajax(button.dataset.actionUrl, {body});
            showToast(result.message || 'Biblioteca actualizada.');
            window.location.reload();
        } catch (error) { showToast(error.message, 'error'); }
        finally { button.disabled = false; }
    });


    // ─── Section actions (delegated so AJAX-injected cards work too) ──
    if (sectionsList) {
        // Edit panel toggle (lazy-loads the form on first open)
        sectionsList.addEventListener('click', (e) => {
            const addChild = e.target.closest('.js-add-composition-child');
            if (addChild) { smOpen(addChild); return; }
            const gap = e.target.closest('[data-add-after]');
            if (gap) { smOpen(gap); return; }
            const reset = e.target.closest('[data-reset-device]');
            if (reset) {
                const controls = reset.closest('fieldset').querySelectorAll('input, select');
                for (const control of controls) {
                    if (!control.value) continue;
                    control.value = '';
                    control.dispatchEvent(new Event('change'));
                }
                controls[0]?.dispatchEvent(new Event('change', {bubbles: true}));
                return;
            }
            const close = e.target.closest('[data-close-section]');
            if (close) { closeSection(close.closest('.section-item')); return; }
            const tog = e.target.closest('[data-toggle-edit]');
            if (tog && sectionsList.contains(tog)) {
                const card = tog.closest('.section-item');
                if (tog.getAttribute('aria-expanded') === 'true') closeSection(card);
                else void selectSection(card, {reveal: true});
                return;
            }
            const btn = e.target.closest('.js-action');
            if (btn && sectionsList.contains(btn)) handleAction(btn);
        });

        sectionsList.addEventListener('keydown', event => {
            const panel = event.target.closest('.section-edit-panel');
            if (panel && event.key === 'Escape' && !event.defaultPrevented && !event.target.closest('dialog[open]')) {
                event.preventDefault();
                closeSection(panel.closest('.section-item'));
            }
        });

        // Reorder via chevrons
        sectionsList.addEventListener('click', (e) => {
            const mv = e.target.closest('.js-move');
            if (mv && sectionsList.contains(mv)) moveSection(parseInt(mv.dataset.index, 10), mv.dataset.move, mv.closest('.composition-items') || sectionsList);
        });

        const mark = event => {
            const form = event.target.closest('form[action*="/sections/update/"]');
            if (form) editorState.markSection(form);
        };
        sectionsList.addEventListener('input', mark);
        sectionsList.addEventListener('change', mark);
        sectionsList.addEventListener('submit', async event => {
            const form = event.target.closest('form[action*="/sections/update/"]');
            if (!form) return;
            event.preventDefault();
            try { await saveSectionForm(form); }
            catch (err) { saveError(err); }
        });
    }


    let finalBusy = false;
    const reviewDialog = document.getElementById('publicationReview');
    let reviewedAction = '';
    const renderReviewList = (list, items) => {
        list.replaceChildren(...items.map(text => {
            const item = document.createElement('li');
            item.textContent = text;
            return item;
        }));
    };
    async function reviewPublication(button) {
        if (hasPending() || editorState.isWriting()) {
            showToast('Guarda los cambios pendientes antes de revisar.', 'error');
            return;
        }
        reviewedAction = '';
        reviewDialog.returnValue = '';
        const summary = document.getElementById('publicationSummary');
        const warnings = document.getElementById('publicationWarnings');
        const affected = document.getElementById('publicationAffected');
        const confirm = reviewDialog.querySelector('[value="confirm"]');
        warnings.hidden = affected.hidden = confirm.disabled = true;
        summary.textContent = 'Revisando el borrador guardado…';
        reviewDialog.showModal();
        try {
            const url = new URL(button.dataset.reviewUrl);
            url.searchParams.set('version', pageForm.elements.edit_version.value);
            const review = await ajax(url, {method: 'GET'});
            summary.textContent = review.title + ' · /' + review.slug;
            renderReviewList(warnings, review.warnings);
            renderReviewList(affected.querySelector('ul'), review.affected_pages);
            warnings.hidden = !review.warnings.length;
            affected.hidden = !review.affected_pages.length;
            reviewedAction = button.dataset.actionUrl;
            confirm.disabled = false;
        } catch (err) {
            summary.textContent = err.message;
        }
    }
    reviewDialog.addEventListener('close', () => {
        if (reviewDialog.returnValue === 'confirm' && reviewedAction) finalWrite(reviewedAction);
    });

    async function finalWrite(url) {
        if (finalBusy) return;
        if (hasPending() || editorState.isWriting()) {
            showToast('Guarda los cambios pendientes y revisa el borrador antes de continuar.', 'error');
            return;
        }
        finalBusy = true;
        const editor = document.querySelector('.live-preview-container');
        editor.inert = true;
        try {
            await ajax(url);
            window.location.reload();
        } catch (err) {
            saveError(err);
        } finally {
            editor.inert = false;
            finalBusy = false;
        }
    }
    document.addEventListener('click', async event => {
        const btn = event.target.closest('.js-action');
        if (!btn || sectionsList.contains(btn)) return;
        if (btn.dataset.reviewUrl) {
            await reviewPublication(btn);
            return;
        }
        if (btn.dataset.confirm && !await window.EoloAdminDialog.confirm(btn.dataset.confirm)) return;
        if (btn.classList.contains('js-final-action')) {
            await finalWrite(btn.dataset.actionUrl);
            return;
        }
        if (btn.disabled) return;
        btn.disabled = true;
        try {
            const data = await ajax(btn.dataset.actionUrl);
            if (data.reload) { reloadComposition(data.focus_id ?? data.section_id ?? null); return; }
            const card = data.html ? insertCard(data) : null;
            const trashRow = btn.closest('[data-trash-id]');
            trashRow?.remove();
            updateTrashCount();
            reloadPreview();
            draftStatus();
            if (trashRow) {
                (card?.querySelector('[data-toggle-edit]') ||
                    trashList.querySelector('.js-trash-restore') || trash).focus();
            }
        } catch (err) { saveError(err); }
        finally { btn.disabled = false; }
    });

    function insertCard(data, after = null) {
        const card = window.EoloPageEditor.parseFragment(data.html).firstElementChild;
        if (!card.matches('.section-item[data-section-id]')) {
            throw new Error('El servidor no devolvió una tarjeta de sección válida.');
        }
        if (after) after.after(card);
        else sectionsList.insertBefore(card, sectionsList.querySelectorAll(':scope > .section-item')[data.position] || null);
        renumberCards();
        if (window.lucide) lucide.createIcons();
        return card;
    }

    function updateTrashCount() {
        const count = trashList.children.length;
        trashCount.textContent = count;
        trashEmpty.hidden = count > 0;
    }

    function addTrashRow(card, restoreUrl, data) {
        const row = document.createElement('div');
        row.className = 'pb-trash-row';
        row.dataset.trashId = data.section_id;
        const description = document.createElement('div');
        const label = document.createElement('strong');
        label.textContent = card.querySelector('.js-section-label').textContent.trim();
        const date = document.createElement('span');
        date.className = 'pb-trash-date';
        date.textContent = 'Eliminada el ' + data.deleted_at_fmt;
        description.append(label, date);
        const actions = document.createElement('div');
        actions.className = 'pb-trash-actions';
        for (const [url, text, action] of [[restoreUrl, 'Restaurar', 'restore'], [sectionUrls + '/permanent-delete/' + data.section_id, 'Eliminar del borrador', 'purge']]) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn-outline js-action js-trash-' + action;
            button.dataset.actionUrl = url;
            if (action === 'purge') button.dataset.confirm = '¿Eliminar definitivamente del borrador?';
            button.textContent = text;
            actions.append(button);
        }
        row.append(description, actions);
        trashList.append(row);
        updateTrashCount();
    }

    for (const id of ['sectionAddForm', 'globalAddForm']) {
        document.getElementById(id).addEventListener('submit', async event => {
            event.preventDefault();
            if (smAdding) return;
            smAdding = true;
            const form = event.currentTarget;
            const data = new FormData(form, event.submitter);
            data.set('after_id', smAfterId);
            smModal.setAttribute('aria-busy', 'true');
            try {
                if (form.id === 'globalAddForm') {
                    data.set('insert_mode', globalInsertMode?.value || 'linked');
                }
                const result = await ajax(form.action, {body: data});
                if (result.reload) { smModal.close('added'); reloadComposition(result.focus_id ?? result.section_id); return; }
                if (result.html) insertCard(result);
                smModal.close('added');
                reloadPreview();
                showToast(result.message);
                draftStatus();
                const card = findCard(Number(result.section_id));
                if (card) await selectSection(card, {reveal: true});
            } catch (err) { saveError(err); }
            finally {
                smAdding = false;
                smModal.removeAttribute('aria-busy');
            }
        });
    }

    sectionsList.addEventListener('submit', async event => {
        const form = event.target.closest('.js-composition-form');
        if (!form) return;
        event.preventDefault();
        if (!form.reportValidity()) return;
        const submit = form.querySelector('[type="submit"]');
        submit.disabled = true;
        try {
            await flushWorking(true);
            const result = await ajax(form.action, {body: new FormData(form)});
            reloadComposition(result.focus_id ?? form.closest('[data-section-id]')?.dataset.sectionId);
        } catch (err) { saveError(err); }
        finally { submit.disabled = false; }
    });

    sectionsList.addEventListener('change', event => {
        const columns = event.target.closest('.js-composition-form [name="columns"]');
        const compositionForm = event.target.closest('.js-composition-form');
        if (compositionForm) compositionForm.dataset.dirty = '1';
        if (columns) {
            const ratio = columns.form.elements.namedItem('ratio');
            ratio.disabled = columns.value === '1';
        }
    });
    sectionsList.addEventListener('input', event => {
        const form = event.target.closest('.js-composition-form');
        if (form) form.dataset.dirty = '1';
    });

    sectionsList.addEventListener('click', async event => {
        const move = event.target.closest('.js-composition-move');
        if (!move) return;
        const card = move.closest('.section-item');
        const select = move.closest('.pb-composition-move')?.querySelector('[data-composition-destination]');
        if (!card || !select) return;
        move.disabled = true;
        try {
            await flushWorking(true);
            const body = new FormData();
            if (select.value !== 'root') {
                const [parentId, slot] = select.value.split('|', 2);
                body.set('parent_section_id', parentId || '');
                body.set('parent_slot', slot || '');
            }
            const result = await ajax(move.dataset.actionUrl, {body});
            reloadComposition(result.focus_id ?? card.dataset.sectionId);
        } catch (err) { saveError(err); }
        finally { move.disabled = false; }
    });

    document.addEventListener('click', async event => {
        const button = event.target.closest('.js-add-composition-row, .js-composition-history');
        if (!button || button.disabled) return;
        button.disabled = true;
        try {
            await flushWorking(true);
            const result = await ajax(button.dataset.actionUrl, {body: new FormData()});
            reloadComposition(result.focus_id ?? null);
        } catch (err) { saveError(err); }
        finally { button.disabled = false; }
    });

    document.getElementById('toggleCompositionTemplates')?.addEventListener('click', event => {
        const button = event.currentTarget;
        const panel = document.getElementById('compositionTemplateLibrary');
        panel.hidden = !panel.hidden;
        button.setAttribute('aria-expanded', String(!panel.hidden));
        if (!panel.hidden) panel.querySelector('button, select, input')?.focus();
    });

    document.addEventListener('click', async event => {
        const save = event.target.closest('.js-save-composition-template');
        if (save) {
            const card = save.closest('.pb-composition-row-card');
            const rowForm = card?.querySelector('.js-composition-form');
            if (!card || rowForm?.dataset.dirty === '1') {
                showToast('Guarda primero el diseño de la fila para incluir esos ajustes en la plantilla.', 'error');
                return;
            }
            const target = card.querySelector('[data-template-target]');
            const selected = target?.selectedOptions[0];
            const existingId = target?.value || '';
            let name, category, description;
            if (existingId) {
                if (!await window.EoloAdminDialog.confirm('Guardar una nueva versión de «' + selected.dataset.name + '» usando esta fila.')) return;
                name = selected.dataset.name;
                category = selected.dataset.category || 'general';
                description = selected.dataset.description || '';
            } else {
                name = await window.EoloAdminDialog.name('Nombre de la nueva plantilla:');
                if (name === null) return;
                category = await window.EoloAdminDialog.name('Categoría de la plantilla (por ejemplo: Servicios):');
                if (category === null) return;
                description = await window.EoloAdminDialog.name('Descripción opcional:');
                if (description === null) return;
            }
            save.disabled = true;
            try {
                await flushWorking();
                const body = new FormData();
                body.set('row_id', save.dataset.rowId);
                body.set('name', name);
                body.set('category', category || 'general');
                body.set('description', description || '');
                body.set('preserve_global_links', String(Boolean(card.querySelector('[data-preserve-global-links]')?.checked)) === 'true' ? '1' : '0');
                if (existingId) {
                    body.set('template_id', existingId);
                    body.set('template_version', selected.dataset.version);
                }
                const data = await ajax(save.dataset.actionUrl, {body});
                showToast(data.message || 'Plantilla guardada.');
                window.location.reload();
            } catch (err) { saveError(err); }
            finally { save.disabled = false; }
            return;
        }

        const insert = event.target.closest('.js-insert-composition-template');
        if (insert) {
            const templateCard = insert.closest('[data-template-id]');
            if (!templateCard) return;
            insert.disabled = true;
            try {
                await flushWorking(true);
                const substitutions = {};
                templateCard.querySelectorAll('[data-media-substitute]').forEach(input => {
                    if (input.value.trim()) substitutions[input.dataset.mediaSubstitute] = input.value.trim();
                });
                const body = new FormData();
                body.set('template_id', templateCard.dataset.templateId);
                body.set('insert_mode', document.getElementById('compositionTemplateInsertMode')?.value || 'copy');
                body.set('media_substitutions', JSON.stringify(substitutions));
                const data = await ajax(insert.dataset.actionUrl, {body});
                if (data.missing_apps?.length) showToast('Insertada; activa las Apps indicadas para mostrar todo el contenido: ' + data.missing_apps.join(', '), 'error');
                reloadComposition(data.focus_id ?? data.section_id);
            } catch (err) { saveError(err); }
            finally { insert.disabled = false; }
            return;
        }

        const archive = event.target.closest('.js-archive-composition-template');
        if (archive) {
            const card = archive.closest('[data-template-id]');
            if (!await window.EoloAdminDialog.confirm('Archivar esta plantilla?')) return;
            archive.disabled = true;
            try {
                const body = new FormData();
                body.set('template_version', card.dataset.templateVersion);
                const result = await ajax(archive.dataset.actionUrl, {body});
                showToast(result.message);
                window.location.reload();
            } catch (err) { showToast(err.message, 'error'); }
            finally { archive.disabled = false; }
            return;
        }

        const restore = event.target.closest('.js-restore-template-version');
        if (restore) {
            const card = restore.closest('[data-template-id]');
            if (!await window.EoloAdminDialog.confirm('Restaurar esta versión como una nueva versión actual?')) return;
            restore.disabled = true;
            try {
                const body = new FormData();
                body.set('target_version', restore.dataset.targetVersion);
                body.set('template_version', card.dataset.templateVersion);
                const result = await ajax(restore.dataset.actionUrl, {body});
                showToast(result.message);
                window.location.reload();
            } catch (err) { showToast(err.message, 'error'); }
            finally { restore.disabled = false; }
        }
    });


    async function handleAction(btn) {
        if (btn.dataset.confirm && !await window.EoloAdminDialog.confirm(btn.dataset.confirm)) return;
        const card = btn.closest('.section-item');

        if (btn.classList.contains('js-copy-section')) {
            try {
                await flushWorking(true);
                const url = new URL(btn.dataset.actionUrl, window.location.href);
                url.searchParams.set('page_id', pageId);
                const data = await ajax(url, {method: 'GET'});
                const serialized = JSON.stringify(data.section);
                localStorage.setItem('eolo:section-clipboard:v1', serialized);
                if (navigator.clipboard?.writeText) navigator.clipboard.writeText(serialized).catch(() => {});
                showToast('Sección copiada. Abre otra página del CMS y pulsa “Pegar sección copiada”.');
            } catch (err) { showToast(err.message, 'error'); }
            return;
        }

        if (btn.classList.contains('js-save-global')) {
            const name = await window.EoloAdminDialog.name('Nombre de la copia que se añadirá a la biblioteca compartida:');
            if (name === null) return;
            const category = await window.EoloAdminDialog.name('Categoría (por ejemplo: Encabezados, Servicios, Testimonios):');
            if (category === null) return;
            const description = await window.EoloAdminDialog.name('Descripción opcional del componente:');
            if (description === null) return;
            try {
                const form = card.querySelector('form');
                if (form && editorState.isSectionDirty(form)) await saveSectionForm(form);
                const fd = new FormData();
                fd.append('name', name);
                fd.append('category', category);
                fd.append('description', description);
                const data = await ajax(btn.dataset.actionUrl, {body: fd});
                if (data.html && (!form || !editorState.isSectionDirty(form))) {
                    const replacement = insertCard(data, card);
                    if (selectedCard === card) markSelected(replacement);
                    replacement.querySelector('[data-toggle-edit]').focus();
                    if (form) editorState.forgetSection(form);
                    card.remove();
                    renumberCards();
                    reloadPreview();
                }
                draftStatus();
                showToast(data.message);
            } catch (err) { showToast(err.message, 'error'); }
            return;
        }

        if (btn.classList.contains('js-delete')) {
            try {
                const form = card.querySelector('form');
                if (form && editorState.isSectionDirty(form)) await saveSectionForm(form);
                if (form) form.inert = true;
                let data;
                try { data = await ajax(btn.dataset.actionUrl); }
                finally { if (form) form.inert = false; }
                const restoreUrl = btn.dataset.restoreUrl;
                if (data.reload) { reloadComposition(data.focus_id ?? card.dataset.sectionId); return; }
                const list = card.parentElement.closest('.composition-items') || sectionsList;
                const cards = Array.from(list.querySelectorAll(':scope > .section-item'));
                const position = cards.indexOf(card);
                addTrashRow(card, restoreUrl, data);
                if (form) editorState.forgetSection(form);
                card.remove();
                renumberCards();
                focusAfterRemoval(card, cards[position + 1] || cards[position - 1]);
                reloadPreview();
                showUndoBanner('Sección movida a la papelera del borrador.', async () => {
                    const restored = await ajax(restoreUrl);
                    if (restored.reload) { reloadComposition(restored.focus_id ?? card.dataset.sectionId); return; }
                    if (restored.html) insertCard(restored);
                    trashList.querySelector('[data-trash-id="' + data.section_id + '"]')?.remove();
                    updateTrashCount();
                    reloadPreview();
                    draftStatus();
                });
            } catch (err) { saveError(err); }
            return;
        }

        // Toggle visibility → flip card opacity + eye icon, no reload.
        if (btn.classList.contains('js-toggle')) {
            try {
                const data = await ajax(btn.dataset.actionUrl);
                applyToggleState(card, btn, data.enabled);
                if (!data.enabled && selectedCard === card) focusAfterRemoval(card, card);
                else draftStatus();
                reloadPreview();
            } catch (err) { saveError(err); }
            return;
        }

        // Duplicate → inject the returned card HTML right after this one.
        if (btn.classList.contains('js-duplicate')) {
            try {
                const data = await ajax(btn.dataset.actionUrl);
                if (data.reload) { reloadComposition(data.focus_id ?? card.dataset.sectionId); return; }
                if (data.html) insertCard(data, card);
                reloadPreview();
                draftStatus();
            } catch (err) { saveError(err); }
            return;
        }
    }

    document.getElementById('pasteSectionBtn')?.addEventListener('click', async event => {
        const button = event.currentTarget;
        let source;
        try { source = JSON.parse(localStorage.getItem('eolo:section-clipboard:v1') || 'null'); }
        catch (_) { source = null; }
        if (!source || typeof source.type !== 'string' || !source.content || !source.settings) {
            showToast('No hay una sección copiada desde el editor.', 'error');
            return;
        }
        if (!await window.EoloAdminDialog.confirm('La sección se pegará como copia independiente y conservará sus ajustes responsive.')) return;
        button.disabled = true;
        try {
            await flushWorking(true);
            const body = new FormData();
            body.set('section_json', JSON.stringify(source));
            const result = await ajax(`${sectionUrls}/paste/${pageId}`, {body});
            if (result.html) insertCard(result);
            reloadPreview();
            draftStatus();
            showToast(result.message);
            const card = findCard(Number(result.section_id));
            if (card) await selectSection(card, {reveal: true});
        } catch (err) { showToast(err.message, 'error'); }
        finally { button.disabled = false; }
    });

    function applyToggleState(card, btn, enabled) {
        const header = card.querySelector('div'); // first inner row
        if (header) header.style.background = enabled ? '#fff' : '#f8f8f8';
        btn.title = enabled ? 'Ocultar' : 'Mostrar';
        btn.classList.toggle('enabled', enabled);
        btn.classList.toggle('disabled', !enabled);
        const icon = btn.querySelector('i, svg');
        if (icon) { icon.setAttribute('data-lucide', enabled ? 'eye' : 'eye-off'); if (window.lucide) lucide.createIcons(); }
    }

    // ─── Reorder (drag & drop + chevron fallback, Fase 2) ────────

    // Re-syncs the visible numbering + chevron state after a reorder,
    // so we never need a full page reload.
    function renumberCards() {
        const lists = [sectionsList, ...sectionsList.querySelectorAll('.composition-items')];
        lists.forEach(list => {
            const cards = Array.from(list.querySelectorAll(':scope > .section-item'));
            cards.forEach((card, i) => {
                const num = card.querySelector(':scope > .section-card-header .js-section-num');
                if (num) num.textContent = card.classList.contains('pb-composition-row-card') ? 'ESTRUCTURA · FILA ' + (i + 1) : 'SECCIÓN · ' + (i + 1);
                const up = card.querySelector(':scope > .section-card-header .js-move[data-move="up"]');
                const down = card.querySelector(':scope > .section-card-header .js-move[data-move="down"]');
                if (up) { up.dataset.index = i; up.disabled = i === 0; }
                if (down) { down.dataset.index = i; down.disabled = i === cards.length - 1; }
            });
        });
        document.getElementById('no-sections').hidden = sectionsList.querySelectorAll(':scope > .section-item').length > 0;
    }

    function saveOrder(card, list = sectionsList) {
        saveMessage(labels.dirty);
        commitReorder(list).then(() => {
            if (!card) { draftStatus(); return; }
            const siblings = [...list.querySelectorAll(':scope > .section-item')];
            const position = siblings.indexOf(card) + 1;
            const name = card.querySelector('.js-section-label, .composition-row-title')?.textContent.trim() || 'Sección';
            draftStatus(labels.moved.replace('{section}', () => name).replace('{position}', () => position));
        }).catch(err => {
            renumberCards();
            saveError(err);
        });
    }

    // Chevron move: swap the card node in the DOM, then commit.
    function moveSection(index, direction, list = sectionsList) {
        const cards = Array.from(list.querySelectorAll(':scope > .section-item'));
        const card = cards[index];
        if (!card) return;
        if (direction === 'up' && index > 0) {
            list.insertBefore(card, cards[index - 1]);
        } else if (direction === 'down' && index < cards.length - 1) {
            list.insertBefore(cards[index + 1], card);
        } else { return; }
        renumberCards();
        (card.querySelector('.js-move[data-move="' + direction + '"]:enabled') ||
            card.querySelector('.js-move:enabled')).focus();
        saveOrder(card);
    }

    for (const list of [sectionsList, ...sectionsList.querySelectorAll('.composition-items')]) {
        window.EoloSortable?.create(list, {
            itemSelector: '.section-item',
            handleSelector: '.sort-handle',
            positionMessage: labels.position,
            onSort: () => saveOrder(null, list),
        });
    }

    try {
        const focusId = sessionStorage.getItem('eolo:composition-focus');
        if (focusId !== null) {
            sessionStorage.removeItem('eolo:composition-focus');
            const target = sectionsList.querySelector('[data-section-id="' + CSS.escape(focusId) + '"]');
            const focus = target?.querySelector('.composition-row-title, [data-toggle-edit]') || target || document.getElementById(focusId);
            focus?.focus({preventScroll: true});
            focus?.scrollIntoView({block: 'center'});
        }
    } catch (_) {}

    window.EoloPageEditor.bindResponsiveDesign({sectionsList, previewFrame, sectionUrls, pageId});
    forms.initFormPlugins(document);
    if (window.lucide) lucide.createIcons();
})(window.EoloPageEditor);
