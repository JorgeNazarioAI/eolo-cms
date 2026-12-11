(function (editor) {
    'use strict';

    editor.createForms = function ({loadForm, trackSection, initMediaFields}) {
        async function toggleEditPanel(id, {open = false, focus = true} = {}) {
            const box = document.getElementById('edit-' + id);
            if (!box) return;

            const opener = box.closest('.section-item').querySelector('[data-toggle-edit]');
            const focusContent = () => {
                if (!focus) return;
                const fields = Array.from(box.querySelectorAll('[data-editor-content] :is(input:not([type="hidden"]), textarea, select)'));
                const field = fields.find(control => !control.disabled && control.getClientRects().length && !control.hidden);
                (field || box.querySelector('[data-editor-content] button, details summary') || opener).focus();
            };
            if (box.dataset.loaded === '1') {
                const show = open || box.style.display === 'none';
                box.style.display = show ? 'block' : 'none';
                opener.setAttribute('aria-expanded', String(show));
                if (show) focusContent();
                else opener.focus();
                return;
            }
            // Loading in progress → ignore repeated clicks.
            if (box.dataset.loading === '1') return;

            box.dataset.loading = '1';
            opener.setAttribute('aria-expanded', 'true');
            box.style.display = 'block';
            box.textContent = 'Cargando…';
            try {
                const data = await loadForm(id);
                box.replaceChildren(editor.parseFragment(data.html));
                initFormPlugins(box);
                const form = box.querySelector('form');
                if (form) trackSection(form);
                if (window.lucide) lucide.createIcons();
                box.dataset.loaded = '1';
                focusContent();
            } catch (err) {
                box.textContent = err.message;
                if (focus) opener.focus();
            } finally {
                box.dataset.loading = '0';
            }
        }

        function initFormPlugins(scope) {
            scope.querySelectorAll('[data-editor-details]').forEach(details => {
                const fields = details.querySelector('[data-editor-fields]');
                details.closest('form').querySelectorAll('[data-editor-content] [data-editor-group="' + details.dataset.editorDetails + '"]').forEach(group => fields.append(group));
                details.hidden = !fields.childElementCount;
            });
            scope.querySelectorAll('form[action*="/sections/update/"]').forEach(form => {
                if (form.dataset.pbDisclosures) return;
                form.dataset.pbDisclosures = '1';
                form.addEventListener('invalid', event => {
                    for (let details = event.target.closest('details'); details; details = details.parentElement.closest('details')) {
                        details.open = true;
                    }
                }, true);
            });

            // Segmented controls (Hero: tipo de fondo + alineaciones). Each
            // button writes its value into a hidden <select> (source of truth
            // for saving) and fires 'change' so dependent toggles react. Bound
            // here so dynamically loaded section forms use the same behavior.
            scope.querySelectorAll('.seg-control').forEach(group => {
                if (group.dataset.pbBound) return; group.dataset.pbBound = '1';
                const btns = group.querySelectorAll('.seg-btn');
                btns.forEach(btn => {
                    btn.addEventListener('click', () => {
                        const target = document.querySelector(btn.dataset.segTarget);
                        if (!target) return;
                        target.value = btn.dataset.segValue;
                        target.dispatchEvent(new Event('change', { bubbles: true }));
                        btns.forEach(b => b.classList.remove('is-active'));
                        btn.classList.add('is-active');
                    });
                });
            });

            // Hero background-type toggle: show only the active type's field
            // group. Driven by the hidden <select.js-bg-type>'s change event.
            scope.querySelectorAll('.js-bg-type').forEach(sel => {
                if (sel.dataset.pbBound) return; sel.dataset.pbBound = '1';
                const sid = sel.dataset.sid;
                const refresh = () => {
                    ['image', 'video', 'youtube', 'vimeo'].forEach(type => {
                        const box = document.querySelector('.bg-field-' + type + '-' + sid);
                        if (box) box.hidden = (sel.value !== type);
                    });
                };
                sel.addEventListener('change', refresh);
                refresh();
            });

            scope.querySelectorAll('.js-accent-wrap').forEach(group => {
                if (group.dataset.pbBound) return;
                group.dataset.pbBound = '1';
                const mode = group.querySelector('.js-accent-mode');
                const picker = group.querySelector('.js-accent-picker');
                const value = group.querySelector('.js-accent-value');
                const update = () => {
                    picker.hidden = mode.value !== 'custom';
                    value.value = picker.hidden ? '' : picker.value;
                };
                mode.addEventListener('change', update);
                picker.addEventListener('input', update);
                picker.addEventListener('change', update);
            });

            // Background-color picker pairing (in animations partial)
            scope.querySelectorAll('.bg-color-picker').forEach(picker => {
                if (picker.dataset.pbBound) return; picker.dataset.pbBound = '1';
                const text = picker.parentElement.querySelector('.bg-color-text');
                const clearBtn = picker.parentElement.querySelector('.bg-color-clear');
                picker.addEventListener('input', () => { text.value = picker.value; });
                text.addEventListener('input', () => {
                    if (/^#[0-9a-f]{6}$/i.test(text.value)) picker.value = text.value;
                });
                clearBtn.addEventListener('click', () => { text.value = ''; picker.value = '#ffffff'; });
            });
            initMediaFields(scope);
        }

        async function applySaved(form, data) {
            const card = form.closest('.section-item');
            if (data.display_label) card.querySelector('.js-section-label').textContent = data.display_label;
            if (data.is_global === false) {
                card.querySelector('.pb-global-badge')?.remove();
                form.querySelector('.global-edit-scope')?.remove();
            }
            if (data.refresh_form) {
                form.closest('.section-edit-panel').dataset.loaded = '0';
                await toggleEditPanel(data.section_id, {open: true, focus: false});
            }
        }

        return {toggleEditPanel, initFormPlugins, applySaved};
    };
})(window.EoloPageEditor ||= {});
