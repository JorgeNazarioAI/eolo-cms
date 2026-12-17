(function (editor) {
    'use strict';

    editor.bindResponsiveDesign = function ({sectionsList, previewFrame, sectionUrls, pageId}) {
        const history = new WeakMap();
        const overlays = new Map();
        const fields = panel => [...panel.querySelectorAll('[name^="settings[responsive_design]["]')];
        const snapshot = panel => fields(panel).map(input => input.value);
        function updateInheritance(panel) {
            const devices = ['desktop', 'tablet', 'mobile'];
            for (const field of panel.querySelectorAll('[data-design-field]')) {
                const control = field.querySelector('input, select');
                const status = field.querySelector('[data-override-status]');
                const clear = field.querySelector('[data-clear-override]');
                if (!control || !status || !clear) continue;
                clear.disabled = control.value.trim() === '';
                if (control.value.trim()) {
                    status.textContent = field.dataset.localLabel;
                    continue;
                }
                const index = devices.indexOf(field.dataset.device);
                const prior = [...devices.slice(0, index)].reverse().map(device =>
                    [...panel.querySelectorAll('[data-design-field]')].find(candidate =>
                        candidate.dataset.device === device && candidate.dataset.property === field.dataset.property
                    )
                ).find(candidate => candidate?.querySelector('input,select')?.value.trim());
                status.textContent = prior
                    ? `${field.dataset.fromLabel} ${prior.dataset.deviceLabel}`
                    : field.dataset.inheritedLabel;
            }
        }
        const updateButtons = (panel, state) => {
            panel.querySelector('[data-design-undo]').disabled = !state.undo.length;
            panel.querySelector('[data-design-redo]').disabled = !state.redo.length;
        };
        function ensure(panel) {
            if (!history.has(panel)) history.set(panel, {current: snapshot(panel), undo: [], redo: []});
            return history.get(panel);
        }
        function apply(id, css) {
            const doc = previewFrame.contentDocument;
            if (!doc || !/^-?[1-9]\d*$/.test(id)) return;
            const section = doc.querySelector('[data-preview-section="' + id + '"]');
            const nonce = doc.querySelector('script[nonce], style[nonce]')?.nonce;
            if (!section || !nonce) return;
            section.classList.add('pb-design-' + (id.startsWith('-') ? '0' + id.slice(1) : '1' + id));
            let sheet = doc.querySelector('[data-responsive-sheet="' + id + '"]');
            if (!sheet) {
                sheet = doc.createElement('style');
                sheet.nonce = nonce;
                sheet.dataset.responsiveSheet = id;
                section.before(sheet);
            }
            sheet.textContent = css;
        }
        function preview(panel, state) {
            clearTimeout(state.timer);
            state.request?.abort();
            const id = panel.closest('[data-section-id]').dataset.sectionId;
            state.timer = setTimeout(async () => {
                const design = {};
                for (const control of fields(panel)) {
                    const [, device, property] = control.name.match(/\[responsive_design\]\[([^\]]+)\]\[([^\]]+)\]$/);
                    if (control.value.trim()) (design[device] ??= {})[property] = control.value;
                }
                const controller = new AbortController();
                state.request = controller;
                try {
                    const query = new URLSearchParams({page_id: pageId, design_preview: JSON.stringify(design)});
                    const response = await fetch(sectionUrls + '/form/' + id + '?' + query, {signal: controller.signal, cache: 'no-store'});
                    if (!response.ok) throw new Error('preview');
                    const result = await response.json();
                    if (controller.signal.aborted || !panel.isConnected || !sectionsList.querySelector('[data-section-id="' + id + '"]')) return;
                    if (result.status !== 'success' || typeof result.css !== 'string') throw new Error('preview');
                    overlays.set(id, result.css);
                    apply(id, result.css);
                    panel.querySelector('[data-design-status]').textContent = result.valid ? '' : 'Revisa los valores de diseño.';
                } catch (error) {
                    if (!controller.signal.aborted) panel.querySelector('[data-design-status]').textContent = 'La vista previa no pudo actualizarse.';
                }
            }, 100);
        }
        const showHidden = document.getElementById('previewShowHidden');
        function syncHidden() {
            previewFrame.contentDocument?.documentElement.toggleAttribute('data-preview-show-hidden', showHidden.checked);
        }
        showHidden.addEventListener('change', syncHidden);
        previewFrame.addEventListener('load', () => {
            syncHidden();
            for (const [id, css] of overlays) {
                if (sectionsList.querySelector('[data-section-id="' + id + '"]')) apply(id, css);
                else overlays.delete(id);
            }
        });
        sectionsList.addEventListener('focusin', event => {
            const panel = event.target.closest('[data-responsive-design]');
            if (panel) {
                ensure(panel);
                updateInheritance(panel);
            }
        });
        for (const type of ['input', 'change']) {
            sectionsList.addEventListener(type, event => {
                const panel = event.target.closest('[data-responsive-design]');
                if (!panel) return;
                const state = ensure(panel);
                updateInheritance(panel);
                if (type === 'change') {
                    const next = snapshot(panel);
                    if (next.some((value, index) => value !== state.current[index])) {
                        state.undo.push(state.current);
                        if (state.undo.length > 50) state.undo.shift();
                        state.current = next;
                        state.redo.length = 0;
                        updateButtons(panel, state);
                    }
                }
                preview(panel, state);
            });
        }
        sectionsList.addEventListener('click', event => {
            const clear = event.target.closest('[data-clear-override]');
            if (clear) {
                const field = clear.closest('[data-design-field]');
                const control = field?.querySelector('input,select');
                if (!control) return;
                control.value = '';
                control.dispatchEvent(new Event('change', {bubbles: true}));
                control.focus();
                return;
            }
            const button = event.target.closest('[data-design-undo], [data-design-redo]');
            if (!button) return;
            const panel = button.closest('[data-responsive-design]');
            const state = ensure(panel);
            const undo = button.hasAttribute('data-design-undo');
            const from = undo ? state.undo : state.redo;
            const to = undo ? state.redo : state.undo;
            if (!from.length) return;
            to.push(state.current);
            state.current = from.pop();
            fields(panel).forEach((input, index) => {
                if (input.value === state.current[index]) return;
                input.value = state.current[index];
                input.dispatchEvent(new Event('change'));
            });
            panel.dispatchEvent(new Event('input', {bubbles: true}));
            updateButtons(panel, state);
            if (button.disabled) panel.querySelector(undo ? '[data-design-redo]' : '[data-design-undo]').focus();
        });
    };
})(window.EoloPageEditor ||= {});
