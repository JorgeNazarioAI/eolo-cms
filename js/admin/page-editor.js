(function (editor) {
    'use strict';

    const layout = document.getElementById('pageBuilderLayout');
    const sectionsList = document.getElementById('sections-list');
    const {pageId, sectionUrls, urlRoot, mediaUrl} = layout.dataset;
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const pageForm = document.getElementById('pageSettingsForm');
    const saveStatus = document.getElementById('pageSaveStatus');
    const commandStatus = document.getElementById('editorCommandStatus');
    const media = editor.createMedia({sectionsList, urlRoot, mediaUrl});
    const editorState = editor.createState({
        pageForm,
        sectionsList,
        pageId,
        csrf,
        reorderUrl: sectionUrls + '/reorder/' + pageId,
        saveMessage,
        onDraftSaved: reloadPreview,
        onOrderSaved: () => { renumberCards(); reloadPreview(); },
        onSectionSaved: async (form, data, automatic) => {
            await forms.applySaved(form, data);
            if (automatic) reloadPreview();
            if (!automatic) showToast(data.message || 'Sección guardada.');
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
    });
    const {toggleEditPanel} = forms;

    function saveMessage(message) {
        saveStatus.textContent = message;
        commandStatus.textContent = message;
    }

    pageForm.addEventListener('input', scheduleAutosave);
    pageForm.addEventListener('change', scheduleAutosave);
    pageForm.addEventListener('invalid', () => {
        if (layout.classList.contains('sidebar-collapsed')) setSidebarCollapsed(false);
    }, true);
    pageForm.addEventListener('submit', async event => {
        event.preventDefault();
        try { await flushWorking(true); }
        catch (err) { saveMessage(err.message); }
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


    function showToast(msg, type) {
        let host = document.getElementById('pb-toasts');
        if (!host) {
            host = document.createElement('div');
            host.id = 'pb-toasts';
            host.style.cssText = 'position:fixed;bottom:20px;right:20px;max-width:calc(100% - 40px);z-index:3000;display:flex;flex-direction:column;gap:10px;pointer-events:none;';
            document.body.appendChild(host);
        }
        const t = document.createElement('div');
        t.setAttribute('role', type === 'error' ? 'alert' : 'status');
        t.textContent = msg;
        t.style.cssText = 'padding:12px 18px;border-radius:8px;color:#fff;font-size:14px;box-shadow:0 8px 20px rgba(0,0,0,.2);opacity:0;transform:translateY(10px);transition:.25s;background:' + (type === 'error' ? '#ef4444' : '#10b981');
        host.appendChild(t);
        requestAnimationFrame(() => { t.style.opacity = '1'; t.style.transform = 'none'; });
        setTimeout(() => { t.style.opacity = '0'; setTimeout(() => t.remove(), 250); }, 3200);
    }

    function reloadPreview() {
        const f = document.getElementById('iframePreview');
        if (f?.hasAttribute('src')) {
            try { f.contentWindow.location.reload(); } catch (_) { f.src = f.dataset.src; }
        }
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
        try { localStorage.setItem('keepLivePreviewOpen', open ? 'true' : 'false'); } catch (_) {}
    }
    toggleBtn.addEventListener('click', async () => {
        const open = side.style.display === 'none';
        try { if (open && hasPending()) await flushWorking(); setLivePreviewOpen(open); }
        catch (err) { showToast(err.message, 'error'); }
    });
    if (localStorage.getItem('keepLivePreviewOpen') === 'true') {
        setLivePreviewOpen(true);
    }

    // ─── Toggle "Mostrar ayuda" — persistido en localStorage ────
    const helpToggle = document.getElementById('pageHelpToggle');
    const HELP_KEY = 'pageHelpOn';
    function setHelp(on) {
        document.body.classList.toggle('page-help-on', on);
        helpToggle.checked = on;
        try { localStorage.setItem(HELP_KEY, on ? '1' : '0'); } catch (_) {}
    }
    setHelp(localStorage.getItem(HELP_KEY) === '1');
    helpToggle.addEventListener('change', () => setHelp(helpToggle.checked));

    // ─── Toggle "Ocultar Config." — colapsa el aside con persistencia
    const toggleSidebarBtn = document.getElementById('toggleSidebar');
    const sidebarLabel     = document.getElementById('toggleSidebarLabel');
    const SIDEBAR_KEY      = 'pageSidebarCollapsed';
    function setSidebarCollapsed(collapsed) {
        layout.classList.toggle('sidebar-collapsed', collapsed);
        sidebarLabel.textContent = collapsed ? 'Mostrar Config.' : 'Ocultar Config.';
        const iconEl = toggleSidebarBtn.querySelector('i, svg');
        if (iconEl) iconEl.setAttribute('data-lucide', collapsed ? 'panel-left-open' : 'panel-left-close');
        toggleSidebarBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        if (window.lucide) lucide.createIcons();
        try { localStorage.setItem(SIDEBAR_KEY, collapsed ? '1' : '0'); } catch (_) {}
    }
    // Default: collapsed. Only when the user has explicitly opened it
    // ('0' stored) do we start expanded; null/'1' both mean collapsed.
    setSidebarCollapsed(localStorage.getItem(SIDEBAR_KEY) !== '0');
    toggleSidebarBtn.addEventListener('click', () => {
        setSidebarCollapsed(!layout.classList.contains('sidebar-collapsed'));
    });

    // Keep the document's viewport independent of the available panel width.
    const previewWorkspace = side.querySelector('.preview-workspace');
    const previewStage = side.querySelector('.preview-stage');
    const previewFrame = document.getElementById('iframePreview');
    const previewButtons = Array.from(side.querySelectorAll('[data-preview-width]'));
    let previewDevice = previewButtons[2];
    function fitPreview() {
        const {previewWidth, previewHeight} = previewDevice.dataset;
        const scale = Math.min(1, previewWorkspace.clientWidth / previewWidth);
        previewFrame.style.width = previewWidth + 'px';
        previewFrame.style.height = previewHeight + 'px';
        previewFrame.style.transform = 'scale(' + scale + ')';
        previewStage.style.width = Math.floor(previewWidth * scale) + 'px';
        previewStage.style.height = Math.ceil(previewHeight * scale) + 'px';
        document.getElementById('previewSize').textContent = previewWidth + ' × ' + previewHeight;
        previewButtons.forEach(button => button.setAttribute('aria-pressed', String(button === previewDevice)));
    }
    previewButtons.forEach(button => button.addEventListener('click', () => {
        previewDevice = button;
        fitPreview();
    }));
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
    const smGrid     = document.getElementById('sectionGrid');
    const smEmpty    = document.getElementById('sectionEmpty');
    const smCount    = document.getElementById('sectionResultCount');
    const smCats     = document.querySelectorAll('.sm-cat');
    const smCards    = smGrid ? Array.from(smGrid.querySelectorAll('.js-section-card')) : [];
    let smActiveCat = 'all';
    let smPreviousFocus = null;
    let smAfterId = '';
    let smAdding = false;
    const favorites = new Set();
    try {
        for (const key of JSON.parse(localStorage.getItem('eoloSectionFavorites') || '[]')) favorites.add(key);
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
            try { localStorage.setItem('eoloSectionFavorites', JSON.stringify([...favorites])); } catch (_) {}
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
            card.hidden = !matchCat || !normalize(card.dataset.search).includes(q);
            if (!card.hidden) visible++;
        });
        smEmpty.hidden = visible !== 0;
        smCount.textContent = visible === 1 ? '1 bloque disponible' : visible + ' bloques disponibles';
    }
    function smOpen(opener) {
        if (smAdding) return;
        smPreviousFocus = opener;
        smAfterId = opener.dataset.addAfter ?? '';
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
    smCats.forEach(btn => btn.addEventListener('click', () => {
        smCats.forEach(cat => {
            cat.classList.toggle('is-active', cat === btn);
            cat.setAttribute('aria-pressed', String(cat === btn));
        });
        smActiveCat = btn.dataset.cat;
        smFilter();
    }));


    // ─── Section actions (delegated so AJAX-injected cards work too) ──
    if (sectionsList) {
        // Edit panel toggle (lazy-loads the form on first open)
        sectionsList.addEventListener('click', (e) => {
            const gap = e.target.closest('[data-add-after]');
            if (gap) { smOpen(gap); return; }
            const tog = e.target.closest('[data-toggle-edit]');
            if (tog && sectionsList.contains(tog)) {
                toggleEditPanel(tog.dataset.toggleEdit);
                return;
            }
            const btn = e.target.closest('.js-action');
            if (btn && sectionsList.contains(btn)) handleAction(btn);
        });

        // Reorder via chevrons
        sectionsList.addEventListener('click', (e) => {
            const mv = e.target.closest('.js-move');
            if (mv && sectionsList.contains(mv)) moveSection(parseInt(mv.dataset.index, 10), mv.dataset.move);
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
            try { await saveSectionForm(form); reloadPreview(); }
            catch (err) { showToast(err.message, 'error'); }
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
            saveMessage(err.message);
            showToast(err.message, 'error');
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
        try {
            const data = await ajax(btn.dataset.actionUrl);
            btn.closest('[data-trash-id]')?.remove();
            updateTrashVisibility();
            if (data.html) insertCard(data);
            reloadPreview();
        } catch (err) { showToast(err.message, 'error'); }
    });

    function insertCard(data, after = null) {
        const card = window.EoloPageEditor.parseFragment(data.html).firstElementChild;
        if (!card.matches('.section-item[data-section-id]')) {
            throw new Error('El servidor no devolvió una tarjeta de sección válida.');
        }
        if (after) after.after(card);
        else sectionsList.insertBefore(card, sectionsList.children[data.position] || null);
        document.getElementById('no-sections')?.remove();
        renumberCards();
        if (window.lucide) lucide.createIcons();
    }

    function updateTrashVisibility() {
        document.getElementById('draft-trash').hidden = !document.getElementById('draft-trash-list').children.length;
    }

    function addTrashRow(card, restoreUrl, data) {
        const row = document.createElement('div');
        row.className = 'card';
        row.dataset.trashId = data.section_id;
        const label = document.createElement('span');
        label.textContent = card.querySelector('h4').textContent.trim() + ' · ' + data.deleted_at;
        row.append(label);
        for (const [url, text, action] of [[restoreUrl, 'Restaurar', 'restore'], [sectionUrls + '/permanent-delete/' + data.section_id, 'Eliminar del borrador', 'purge']]) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn-outline js-action js-trash-' + action;
            button.dataset.actionUrl = url;
            if (action === 'purge') button.dataset.confirm = '¿Eliminar definitivamente del borrador?';
            button.textContent = text;
            row.append(button);
        }
        document.getElementById('draft-trash-list').append(row);
        updateTrashVisibility();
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
                const result = await ajax(form.action, {body: data});
                if (result.html) insertCard(result);
                smModal.close('added');
                reloadPreview();
                showToast(result.message);
                await toggleEditPanel(result.section_id, {open: true});
            } catch (err) { showToast(err.message, 'error'); }
            finally {
                smAdding = false;
                smModal.removeAttribute('aria-busy');
            }
        });
    }


    async function handleAction(btn) {
        if (btn.dataset.confirm && !await window.EoloAdminDialog.confirm(btn.dataset.confirm)) return;
        const card = btn.closest('.section-item');

        if (btn.classList.contains('js-save-global')) {
            const name = await window.EoloAdminDialog.name('Nombre de la copia que se añadirá a la biblioteca compartida:');
            if (name === null) return;
            try {
                const form = card.querySelector('form');
                if (form && editorState.isSectionDirty(form)) await saveSectionForm(form);
                const fd = new FormData();
                fd.append('name', name);
                const data = await ajax(btn.dataset.actionUrl, {body: fd});
                if (data.html && (!form || !editorState.isSectionDirty(form))) { insertCard(data, card); card.remove(); renumberCards(); }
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
                addTrashRow(card, restoreUrl, data);
                if (form) editorState.forgetSection(form);
                card.remove();
                renumberCards();
                reloadPreview();
                showUndoBanner('Sección movida a la papelera del borrador.', async () => {
                    const restored = await ajax(restoreUrl);
                    document.querySelector('[data-trash-id="' + data.section_id + '"]')?.remove();
                    updateTrashVisibility();
                    if (restored.html) insertCard(restored);
                    reloadPreview();
                    showToast(restored.message);
                });
            } catch (err) { showToast(err.message, 'error'); }
            return;
        }

        // Toggle visibility → flip card opacity + eye icon, no reload.
        if (btn.classList.contains('js-toggle')) {
            try {
                const data = await ajax(btn.dataset.actionUrl);
                applyToggleState(card, btn, data.enabled);
                reloadPreview();
            } catch (err) { showToast(err.message, 'error'); }
            return;
        }

        // Duplicate → inject the returned card HTML right after this one.
        if (btn.classList.contains('js-duplicate')) {
            try {
                const data = await ajax(btn.dataset.actionUrl);
                if (data.html) insertCard(data, card);
                reloadPreview();
                showToast(data.message || 'Sección duplicada.');
            } catch (err) { showToast(err.message, 'error'); }
            return;
        }
    }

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
        const cards = Array.from(sectionsList.querySelectorAll('.section-item'));
        cards.forEach((card, i) => {
            const num = card.querySelector('.js-section-num');
            if (num) num.textContent = 'SECCIÓN # ' + (i + 1);
            const up   = card.querySelector('.js-move[data-move="up"]');
            const down = card.querySelector('.js-move[data-move="down"]');
            if (up)   { up.dataset.index = i;   up.disabled = (i === 0); }
            if (down) { down.dataset.index = i; down.disabled = (i === cards.length - 1); }
        });
    }

    function saveOrder() {
        commitReorder().catch(err => {
            renumberCards();
            showToast(err.message, 'error');
        });
    }

    // Chevron move: swap the card node in the DOM, then commit.
    function moveSection(index, direction) {
        const cards = Array.from(sectionsList.querySelectorAll('.section-item'));
        const card = cards[index];
        if (!card) return;
        if (direction === 'up' && index > 0) {
            sectionsList.insertBefore(card, cards[index - 1]);
        } else if (direction === 'down' && index < cards.length - 1) {
            sectionsList.insertBefore(cards[index + 1], card);
        } else { return; }
        renumberCards();
        (card.querySelector('.js-move[data-move="' + direction + '"]:enabled') ||
            card.querySelector('.js-move:enabled')).focus();
        saveOrder();
    }

    // Drag & drop via SortableJS (handle = grip icon).
    if (sectionsList && window.Sortable) {
        window.Sortable.create(sectionsList, {
            handle: '.sort-handle',
            animation: 180,
            ghostClass: 'sortable-placeholder',
            onEnd: saveOrder
        });
    }

    forms.initFormPlugins(document);
    if (window.lucide) lucide.createIcons();
})(window.EoloPageEditor);
