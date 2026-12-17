(function (editor) {
    'use strict';

    editor.createState = function ({
        pageForm, sectionsList, pageId, csrf, reorderUrl,
        labels, saveMessage, onDraftSaved, onOrderSaved, onSectionSaved,
    }) {
        let autosaveTimer;
        let autosaveBusy = false;
        let generation = 0;
        let savedGeneration = 0;
        let sectionGeneration = 0;
        let conflict = false;
        let writeTail = Promise.resolve();
        const dirtySections = new Set();
        const sectionBaselines = new WeakMap();
        const fieldErrors = new WeakMap();
        const formData = form => {
            window.EoloSectionRichText?.sync(form);
            return new FormData(form);
        };
        const formValue = form => JSON.stringify([...formData(form)].filter(([name]) =>
            !['csrf_token', 'edit_version', 'autosave_version'].includes(name)));
        let orderDirty = false;
        let draftSavedGeneration = 0;
        let sectionWrites = 0;
        let flushing = null;
        const settingsDirty = () => generation !== draftSavedGeneration;

        function clearFieldError(field) {
            const error = fieldErrors.get(field);
            if (!error) return;
            const {feedback, anchor} = error;
            feedback.remove();
            const descriptions = (anchor.getAttribute('aria-describedby') || '').split(' ').filter(id => id && id !== feedback.id);
            if (descriptions.length) anchor.setAttribute('aria-describedby', descriptions.join(' '));
            else anchor.removeAttribute('aria-describedby');
            anchor.removeAttribute('aria-invalid');
            fieldErrors.delete(field);
        }

        function showFieldError(field, message) {
            clearFieldError(field);
            const anchor = field.closest('[data-text-color]')?.querySelector('[data-text-color-library]:not([hidden]) [data-text-color-choice]') || field;
            const feedback = document.createElement('small');
            const sectionId = field.form.closest('[data-section-id]')?.dataset.sectionId || field.form.action.split('/').pop();
            feedback.id = 'section-error-' + sectionId + '-' + (field.name || field.id).replace(/[^\w-]/g, '-');
            feedback.className = 'editor-field-error';
            feedback.textContent = message;
            anchor.setAttribute('aria-invalid', 'true');
            anchor.setAttribute('aria-describedby', [anchor.getAttribute('aria-describedby'), feedback.id].filter(Boolean).join(' '));
            anchor.insertAdjacentElement('afterend', feedback);
            fieldErrors.set(field, {feedback, anchor});
            return anchor;
        }

        function collectPendingSections() {
            sectionsList.querySelectorAll('form[action*="/sections/update/"]').forEach(form => {
                if (sectionBaselines.has(form) && sectionBaselines.get(form) !== formValue(form)) dirtySections.add(form);
            });
        }

        function hasPending() {
            collectPendingSections();
            return settingsDirty() || dirtySections.size > 0 || orderDirty;
        }

        function scheduleAutosave() {
            generation++;
            if (!conflict) saveMessage(labels.dirty);
            armAutosave();
        }

        function armAutosave() {
            clearTimeout(autosaveTimer);
            if (!autosaveBusy && !conflict && !flushing) autosaveTimer = setTimeout(runAutosave, 1200);
        }

        async function runAutosave() {
            if (conflict || (generation === savedGeneration && !dirtySections.size)) return;
            const sent = generation;
            const sentSections = sectionGeneration;
            autosaveBusy = true;
            saveMessage(labels.saving);
            try {
                if (sent !== savedGeneration) {
                    await ajax(pageForm.dataset.autosaveUrl, {body: new FormData(pageForm)});
                    savedGeneration = sent;
                }
                // Section writes use the same version-checked private draft
                // path as the explicit section save.
                for (const form of Array.from(dirtySections)) {
                    if (form.isConnected && !Array.from(form.elements).some(field => field.willValidate && !field.validity.valid)) {
                        await saveSectionForm(form, true);
                    }
                }
                if (sent === generation) saveMessage(hasPending() ? labels.dirty : labels.draft);
            } catch (err) {
                saveMessage(conflict ? labels.conflict : err.message + ' ' + labels.retry);
            } finally {
                autosaveBusy = false;
                // A late keystroke may arrive after the payload has been
                // captured. Always schedule the newer generation.
                if (generation !== sent || (sectionGeneration !== sentSections && dirtySections.size)) armAutosave();
            }
        }

        function flushWorking(forceSettings = false) {
            if (flushing) return flushing;
            clearTimeout(autosaveTimer);
            flushing = (async () => {
                if (conflict) throw new Error('Resuelve el conflicto antes de continuar.');
                await writeTail;
                let data;
                do {
                    collectPendingSections();
                    for (const form of Array.from(dirtySections)) await saveSectionForm(form);
                    if (orderDirty) await commitReorder();
                    if (forceSettings || settingsDirty()) {
                        const sent = generation;
                        if (!pageForm.reportValidity()) throw new Error('Revisa los campos obligatorios de la página.');
                        saveMessage(labels.saving);
                        data = await ajax(pageForm.action, {body: new FormData(pageForm)});
                        draftSavedGeneration = savedGeneration = sent;
                        forceSettings = false;
                        if (sent === generation && data.slug) pageForm.elements.slug.value = data.slug;
                    }
                } while (hasPending());
                saveMessage(labels.draft);
                onDraftSaved();
            })().finally(() => {
                flushing = null;
                if (generation !== savedGeneration) armAutosave();
            });
            return flushing;
        }

        function ajax(url, {method = 'POST', body = null} = {}) {
            const request = async () => {
                if (method === 'POST') {
                    if (conflict) throw new Error('Hay un conflicto pendiente. Tu edición sigue en esta pestaña.');
                    body ||= new FormData();
                    body.set('page_id', pageId);
                    body.set('edit_version', pageForm.elements.edit_version.value);
                    body.set('autosave_version', pageForm.elements.autosave_version.value);
                }
                const res = await fetch(url, {
                    method,
                    body,
                    headers: {'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf, 'Accept': 'application/json'}
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || data.status !== 'success') {
                    if (res.status === 409 || data.status === 'conflict') {
                        conflict = true;
                        clearTimeout(autosaveTimer);
                        saveMessage(labels.conflict);
                    }
                    const error = new Error(data.message || 'No se pudo confirmar el guardado.');
                    error.fields = data.errors || {};
                    throw error;
                }
                if (method === 'POST') {
                    if (data.version != null) document.querySelectorAll('input[name="edit_version"]').forEach(field => { field.value = data.version; });
                    if (data.autosave_version != null) pageForm.elements.autosave_version.value = data.autosave_version;
                }
                return data;
            };
            if (method === 'GET') return request();
            const write = writeTail.then(request);
            writeTail = write.catch(() => {});
            return write;
        }

        const sectionSaves = new WeakMap();
        function saveSectionForm(form, automatic = false) {
            if (sectionSaves.has(form)) return sectionSaves.get(form);
            const task = (async () => {
                const buttons = form.querySelectorAll('button[type="submit"]');
                buttons.forEach(btn => { btn.disabled = true; });
                sectionWrites++;
                dirtySections.add(form);
                try {
                    if (!conflict) saveMessage(labels.saving);
                    let data;
                    do {
                        if (!automatic && !form.reportValidity()) throw new Error('Revisa los campos de la sección.');
                        dirtySections.delete(form);
                        const sent = formValue(form);
                        sectionBaselines.set(form, sent);
                        data = await ajax(form.action, {body: formData(form)});
                        if (formValue(form) !== sent) dirtySections.add(form);
                    } while (dirtySections.has(form));
                    const refresh = onSectionSaved(form, data, automatic);
                    if (data.is_global === false) trackSection(form);
                    await refresh;
                } catch (err) {
                    dirtySections.add(form);
                    let firstError;
                    for (const [name, message] of Object.entries(err.fields || {})) {
                        const field = form.elements.namedItem('content[' + name + ']') || form.elements.namedItem('settings[' + name + ']');
                        if (!(field instanceof HTMLElement)) continue;
                        const anchor = showFieldError(field, message);
                        firstError ||= anchor;
                    }
                    if (!automatic && firstError) {
                        for (let details = firstError.closest('details'); details; details = details.parentElement.closest('details')) {
                            details.open = true;
                        }
                        firstError.focus();
                    }
                    throw err;
                } finally {
                    sectionWrites--;
                    buttons.forEach(btn => { btn.disabled = false; });
                }
            })().finally(() => sectionSaves.delete(form));
            sectionSaves.set(form, task);
            return task;
        }

        function persistOrder(list = sectionsList) {
            const ids = Array.from(list.querySelectorAll(':scope > .section-item > .section-id-data')).map(i => i.value);
            const fd = new FormData();
            ids.forEach(id => fd.append('order[]', id));
            fd.set('parent_section_id', list.dataset.parentId || '');
            fd.set('parent_slot', list.dataset.slot || '');
            return ajax(reorderUrl, { body: fd });
        }

        let orderGeneration = 0;
        async function commitReorder(list = sectionsList) {
            const sent = ++orderGeneration;
            orderDirty = true;
            await persistOrder(list);
            if (sent === orderGeneration) orderDirty = false;
            onOrderSaved();
        }

        function trackSection(form) {
            sectionBaselines.set(form, formValue(form));
            if (form.dataset.fieldFeedback) return;
            form.dataset.fieldFeedback = 'true';
            form.addEventListener('invalid', event => showFieldError(event.target, event.target.validationMessage), true);
            form.addEventListener('input', event => clearFieldError(event.target));
            form.addEventListener('change', event => clearFieldError(event.target));
        }

        return {
            ajax,
            scheduleAutosave,
            flushWorking,
            hasPending,
            hasConflict: () => conflict,
            isWriting: () => Boolean(flushing || autosaveBusy || sectionWrites),
            waitForWrites: () => writeTail,
            saveSectionForm,
            trackSection,
            markSection: form => {
                if (!conflict) saveMessage(labels.dirty);
                dirtySections.add(form);
                sectionGeneration++;
                armAutosave();
            },
            isSectionDirty: form => dirtySections.has(form),
            forgetSection: form => dirtySections.delete(form),
            commitReorder,
        };
    };
})(window.EoloPageEditor ||= {});
