(function () {
    'use strict';

    const form = document.getElementById('blogForm');
    if (!form || !form.dataset.autosaveUrl) return;
    const editVersion = form.elements.edit_version;
    const draftVersion = form.elements.draft_version;
    const status = document.getElementById('blogDraftStatus');
    const conflict = document.getElementById('blogDraftConflict');
    const recovery = document.getElementById('blogDraftRecovery');
    const submit = form.querySelector('[type="submit"]');
    const draft = JSON.parse(form.dataset.draft || '{}');
    let generation = 0;
    let savedGeneration = 0;
    let timer;
    let currentWrite = null;
    let publishing = false;
    let blocked = false;
    let restoring = false;

    function conflictNotice(message) {
        blocked = true;
        clearTimeout(timer);
        status.textContent = '';
        conflict.hidden = false;
        conflict.querySelector('p').textContent = message || form.dataset.conflict;
    }

    async function post(url, body) {
        const response = await fetch(url, {
            method: 'POST', body, credentials: 'same-origin', cache: 'no-store',
            headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
        });
        if (response.redirected || !response.headers.get('content-type')?.includes('application/json')) {
            throw new Error(form.dataset.session);
        }
        return [response.status, await response.json()];
    }

    async function saveDraft() {
        if (blocked || publishing || currentWrite || savedGeneration === generation) return;
        const writing = generation;
        status.textContent = form.dataset.savingDraft;
        currentWrite = post(form.dataset.autosaveUrl, new FormData(form));
        try {
            const [code, result] = await currentWrite;
            if (code === 409) {
                conflictNotice(result.message);
            } else if (!result.ok) {
                throw new Error(result.message || form.dataset.draftError);
            } else {
                draftVersion.value = String(result.save_version);
                savedGeneration = writing;
                status.textContent = form.dataset.savedDraft;
            }
        } catch (error) {
            status.textContent = error.message === 'Failed to fetch' ? form.dataset.draftError : error.message;
        } finally {
            currentWrite = null;
            if (!blocked && !publishing && writing !== generation) schedule();
        }
    }

    function schedule() {
        clearTimeout(timer);
        if (!blocked && !publishing) timer = setTimeout(() => void saveDraft(), 1200);
    }

    function changed() {
        if (restoring) return;
        generation++;
        schedule();
    }

    form.addEventListener('input', changed);
    form.addEventListener('change', changed);
    window.addEventListener('online', schedule);
    window.addEventListener('beforeunload', event => {
        if (savedGeneration === generation && !publishing) return;
        event.preventDefault();
        event.returnValue = '';
    });

    document.getElementById('blogDraftReload')?.addEventListener('click', async () => {
        if (await window.EoloAdminDialog?.confirm(form.dataset.reloadQuestion)) {
            savedGeneration = generation;
            location.reload();
        }
    });
    document.getElementById('blogDraftKeep')?.addEventListener('click', () => {
        conflict.hidden = true;
        status.textContent = form.dataset.keepLocal;
        document.getElementById('blogTitle').focus();
    });
    document.getElementById('blogDraftDismiss')?.addEventListener('click', () => {
        recovery.hidden = true;
        document.getElementById('blogTitle').focus();
    });

    document.getElementById('blogDraftRestore')?.addEventListener('click', () => {
        if (!draft.payload) return;
        restoring = true;
        for (const [name, value] of Object.entries(draft.payload)) {
            if (name === 'featured_image_id' || name === 'categories') continue;
            const field = form.elements.namedItem(name);
            if (field instanceof RadioNodeList) {
                const controls = Array.from(field);
                const checkbox = controls.find(control => control instanceof HTMLInputElement && control.type === 'checkbox');
                if (checkbox) {
                    checkbox.checked = value !== '' && value !== '0';
                    controls.filter(control => control instanceof HTMLInputElement && control.type === 'hidden')
                        .forEach(control => { control.value = '0'; });
                }
            }
            else if (field instanceof HTMLInputElement && field.type === 'checkbox') field.checked = value !== '' && value !== '0';
            else if (field && typeof value === 'string' && ['INPUT', 'SELECT', 'TEXTAREA'].includes(field.tagName)) field.value = value;
        }
        const categoryIds = (draft.payload.categories || []).map(String);
        form.querySelectorAll('[name="categories[]"]').forEach(input => { input.checked = categoryIds.includes(input.value); });
        form.elements.content.dispatchEvent(new Event('eolo:blog-restore'));
        form.elements.status.dispatchEvent(new Event('change', {bubbles: true}));
        form.dispatchEvent(new CustomEvent('eolo:blog-draft-restored', {detail: {featured: draft.featured}}));
        recovery.hidden = true;
        restoring = false;
        generation++;
        // A recovered draft should be promoted to the current edit version on the next edit.
        if (Number(draft.base_version) === Number(editVersion.value)) savedGeneration = generation;
        else schedule();
        status.textContent = form.dataset.draftRestored;
        document.getElementById('blogTitle').focus();
    });

    form.addEventListener('submit', async event => {
        if (event.defaultPrevented) return;
        event.preventDefault();
        if (publishing) return;
        clearTimeout(timer);
        publishing = true;
        if (submit) submit.disabled = true;
        try {
            if (currentWrite) await currentWrite.catch(() => {});
            const submittedGeneration = generation;
            const body = new FormData(form);
            const [code, result] = await post(form.action, body);
            if (code === 409) {
                conflictNotice(result.message);
                return;
            }
            if (!result.ok || !result.redirect) throw new Error(result.message || form.dataset.draftError);
            if (generation !== submittedGeneration) {
                conflictNotice(form.dataset.conflict);
                return;
            }
            savedGeneration = generation;
            publishing = false;
            location.assign(result.redirect);
        } catch (error) {
            status.textContent = error.message === 'Failed to fetch' ? form.dataset.draftError : error.message;
        } finally {
            publishing = false;
            if (submit) submit.disabled = false;
        }
    });
})();
