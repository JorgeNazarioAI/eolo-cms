(function (editor) {
    'use strict';

    const scripts = new Map();
    function loadEditorScript(src) {
        const url = new URL(src, location.href);
        if (url.origin !== location.origin || !/\/apps\/[a-z0-9_-]+\/assets\/[a-z0-9_/-]+\.js$/i.test(url.pathname)) {
            throw new Error('Recurso de editor no válido.');
        }
        if (!scripts.has(src)) {
            scripts.set(src, new Promise((resolve, reject) => {
                const script = document.createElement('script');
                script.onload = resolve;
                script.onerror = () => {
                    scripts.delete(src);
                    script.remove();
                    reject(new Error('No se pudo cargar el editor de la App.'));
                };
                script.src = url.href;
                document.head.append(script);
            }));
        }
        return scripts.get(src);
    }

    editor.createForms = function ({loadForm, trackSection, initMediaFields, labels}) {
        const textColorControls = new WeakMap();

        function initTextColor(group) {
            if (textColorControls.has(group)) return;
            const mode = group.querySelector('[data-text-color-mode]');
            const custom = group.querySelector('[data-text-color-custom]');
            const picker = group.querySelector('[data-text-color-picker]');
            const value = group.querySelector('[data-text-color-value]');
            const library = group.querySelector('[data-text-color-library]');
            const choice = group.querySelector('[data-text-color-choice]');
            const reference = group.querySelector('[data-text-color-reference]');
            const swatch = group.querySelector('[data-color-swatch]');
            const libraryMode = mode.querySelector('option[value="library"]');
            const retained = choice.querySelector('[data-retained-color]');
            const pickerHex = /^#[0-9a-f]{6}$/i;
            const legacyHex = group.dataset.textColor === 'background_color' && /^#(?:[0-9a-f]{5}|[0-9a-f]{7})$/i.test(value.defaultValue)
                ? value.defaultValue
                : '';
            const swatchHex = /^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i;
            const validHex = group.dataset.textColor === 'background_color' ? swatchHex : pickerHex;

            const chosenHex = () => choice.selectedOptions[0]?.dataset.colorHex || '';
            const checkColor = () => {
                const valid = validHex.test(value.value) || (legacyHex && value.value === legacyHex);
                value.setCustomValidity(value.required && !valid ? 'Escribe un color hexadecimal como #155AA6.' : '');
                if (pickerHex.test(value.value)) picker.value = value.value;
            };
            const setValue = color => {
                value.value = color;
                value.dispatchEvent(new Event('input', {bubbles: true}));
            };
            const render = () => {
                const librarySelected = mode.value === 'library';
                const customSelected = mode.value === 'custom';
                custom.hidden = !customSelected;
                library.hidden = !librarySelected;
                value.readOnly = !customSelected;
                value.required = customSelected;
                choice.required = librarySelected;
                const hex = chosenHex();
                swatch.style.backgroundColor = swatchHex.test(hex) ? hex : '';
                if (retained) retained.disabled = !librarySelected || choice.value !== retained.value;
                if (libraryMode) libraryMode.disabled = !Array.from(choice.options).some(option => option.value && !option.disabled);
                checkColor();
            };
            const sync = () => {
                const previousLinkedHex = reference.value ? chosenHex() : '';
                if (mode.value !== 'library') choice.value = '';
                render();
                if (mode.value === 'library' && !choice.value) return;
                reference.value = mode.value === 'library' ? choice.value : '';
                if (mode.value === 'custom' && pickerHex.test(previousLinkedHex)) picker.value = previousLinkedHex;
                setValue(mode.value === 'custom' ? picker.value : mode.value === 'library' ? chosenHex() : '');
            };
            for (const select of [mode, choice]) {
                select.addEventListener('input', event => event.stopPropagation());
                select.addEventListener('change', event => {
                    if (select === mode) event.stopPropagation();
                    sync();
                });
            }
            const usePicker = () => { if (value.value !== picker.value) setValue(picker.value); };
            picker.addEventListener('input', usePicker);
            picker.addEventListener('change', usePicker);
            value.addEventListener('input', checkColor);
            value.addEventListener('blur', () => { if (value.required) value.checkValidity(); });

            textColorControls.set(group, {
                label: group.dataset.colorLabel,
                reference: () => reference.value,
                effectiveHex: () => mode.value === 'library' && choice.value ? chosenHex() : value.value,
                apply: id => {
                    mode.value = 'library';
                    choice.value = id;
                    sync();
                },
            });
            render();
        }

        function initSectionPalette(group) {
            const choice = group.querySelector('[data-palette-choice]');
            if (!choice || group.dataset.pbBound) return;
            group.dataset.pbBound = '1';
            const preview = group.querySelector('[data-palette-preview]');
            const apply = group.querySelector('[data-palette-apply]');
            const summary = group.querySelector('[data-palette-summary]');
            const sample = group.querySelector('[data-palette-sample]');
            const sampleTitle = sample.querySelector('[data-palette-sample-title]');
            const sampleBody = sample.querySelector('[data-palette-sample-body]');
            const contrast = group.querySelector('[data-palette-contrast]');
            const fields = Object.fromEntries(Array.from(group.querySelectorAll('[data-text-color]'), field =>
                [field.dataset.textColor, textColorControls.get(field)]
            ));
            for (const field of choice.form.querySelectorAll('[data-text-color]')) {
                fields[field.dataset.textColor] = textColorControls.get(field);
            }

            function selectedEntries() {
                return Object.entries(JSON.parse(choice.selectedOptions[0]?.dataset.paletteRoles || '{}'))
                    .filter(([role]) => fields[role]);
            }

            function showContrast(background, text) {
                const form = choice.form;
                const overlay = form.elements.namedItem('settings[cover_height]')?.checked
                    && form.elements.namedItem('settings[text_overlay]')?.checked;
                contrast.hidden = overlay || ![background, text].every(hex => /^#[0-9a-f]{6}$/i.test(hex));
                if (contrast.hidden) return;
                const luminance = hex => [1, 3, 5].reduce((sum, offset, index) => {
                    const channel = parseInt(hex.slice(offset, offset + 2), 16) / 255;
                    const linear = channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4;
                    return sum + linear * [0.2126, 0.7152, 0.0722][index];
                }, 0);
                const values = [luminance(background), luminance(text)];
                const ratio = (Math.max(...values) + 0.05) / (Math.min(...values) + 0.05);
                const display = ratio.toLocaleString('es', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                contrast.textContent = `Contraste de la descripción sobre el fondo: ${display}:1. ${ratio >= 4.5 ? 'Adecuado para texto normal.' : 'Por debajo de 4,5:1 para texto normal.'}`;
            }

            function renderPreview() {
                const entries = selectedEntries();
                preview.hidden = entries.length === 0;
                const changed = entries.filter(([role, color]) => fields[role].reference() !== color.id);
                apply.disabled = changed.length === 0;
                const palette = Object.fromEntries(entries);
                const proposedHex = role => palette[role]?.hex ?? fields[role]?.effectiveHex() ?? '';
                sample.style.backgroundColor = proposedHex('background_color');
                sampleTitle.style.color = proposedHex('title_color');
                sampleBody.style.color = proposedHex('body_color');
                showContrast(proposedHex('background_color'), proposedHex('body_color'));
                const items = changed.map(([role, color]) => {
                    const item = document.createElement('li');
                    const swatch = document.createElement('span');
                    swatch.className = 'pb-color-swatch';
                    swatch.style.backgroundColor = color.hex;
                    swatch.setAttribute('aria-hidden', 'true');
                    item.append(swatch, document.createTextNode(`${fields[role].label} · ${color.name} (${color.hex})`));
                    return item;
                });
                if (entries.length && !items.length) {
                    const item = document.createElement('li');
                    item.textContent = 'La sección ya usa estos colores.';
                    items.push(item);
                }
                summary.replaceChildren(...items);
            }

            // Selecting a combination is only a draft preview. Apply explicitly
            // writes the color fields through the section's normal event path.
            choice.addEventListener('input', event => event.stopPropagation());
            choice.addEventListener('change', event => {
                event.stopPropagation();
                renderPreview();
            });
            choice.form.addEventListener('input', renderPreview);
            choice.form.addEventListener('change', event => {
                if (['settings[cover_height]', 'settings[text_overlay]'].includes(event.target.name)) renderPreview();
            });
            apply.addEventListener('click', () => {
                for (const [role, color] of selectedEntries()) {
                    if (fields[role].reference() !== color.id) fields[role].apply(color.id);
                }
                choice.focus();
            });
        }

        async function openEditPanel(id, {focus = true} = {}) {
            const box = document.getElementById('edit-' + id);
            if (!box) return;

            const opener = box.closest('.section-item').querySelector('[data-toggle-edit]');
            const focusContent = () => {
                if (!focus || box.style.display === 'none') return;
                const fields = Array.from(box.querySelectorAll('[data-editor-content] :is(input:not([type="hidden"]), textarea, select)'));
                const field = fields.find(control => !control.disabled && control.getClientRects().length && !control.hidden);
                (box.querySelector("[data-app-unavailable]") || field || box.querySelector('[data-editor-content] button, details summary') || opener).focus();
            };
            if (box.dataset.loaded === '1') {
                box.style.display = 'block';
                opener.setAttribute('aria-expanded', 'true');
                focusContent();
                return;
            }
            // Loading in progress → ignore repeated clicks.
            if (box.dataset.loading === '1') return;

            box.dataset.loading = '1';
            opener.setAttribute('aria-expanded', 'true');
            box.style.display = 'block';
            box.textContent = labels.loading;
            try {
                const data = await loadForm(id);
                box.replaceChildren(editor.parseFragment(data.html));
                for (const src of data.editor_scripts || []) await loadEditorScript(src);
                box.dispatchEvent(new CustomEvent('eolo:section-mounted', {bubbles: true}));
                initFormPlugins(box);
                const form = box.querySelector('form');
                if (form) trackSection(form);
                if (window.lucide) lucide.createIcons();
                box.dataset.loaded = '1';
                focusContent();
            } catch (err) {
                box.textContent = err.message;
                if (focus && box.style.display !== 'none') opener.focus();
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
                form.querySelectorAll('[data-px-field]').forEach(field => {
                    const feedback = document.createElement('small');
                    feedback.className = 'hero-px-error';
                    feedback.hidden = true;
                    feedback.setAttribute('role', 'alert');
                    field.closest('.hero-px-input')?.insertAdjacentElement('afterend', feedback);
                    const validate = normalize => {
                        const raw = field.value.trim();
                        const match = raw.match(/^(-?\d+(?:\.\d+)?)\s*(?:px)?$/i);
                        let message = '';
                        if (raw && !match) message = 'Escribe una medida en píxeles, por ejemplo 900 o 900px.';
                        if (match) {
                            const value = Number(match[1]);
                            const min = Number(field.min);
                            const max = Number(field.max);
                            if (value < min || value > max) message = `Usa un valor entre ${min} y ${max} px.`;
                            if (!message && normalize) field.value = String(Math.round(value));
                        }
                        field.setCustomValidity(message);
                        feedback.textContent = message;
                        feedback.hidden = !message;
                    };
                    field.addEventListener('input', () => validate(false));
                    field.addEventListener('blur', () => validate(true));
                });
                form.addEventListener('invalid', event => {
                    for (let details = event.target.closest('details'); details; details = details.parentElement.closest('details')) {
                        details.open = true;
                    }
                }, true);
                form.addEventListener('click', event => {
                    const button = event.target.closest('[data-color-shortcut]');
                    if (!button) return;
                    const target = document.getElementById(button.dataset.colorShortcut);
                    if (target?.form !== form) return;
                    const design = target.closest('[data-editor-details="design"]');
                    if (design) design.open = true;
                    target.focus({preventScroll: true});
                    target.scrollIntoView({block: 'center', inline: 'nearest'});
                });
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

            scope.querySelectorAll('[data-text-color]').forEach(initTextColor);
            scope.querySelectorAll('[data-section-palette]').forEach(initSectionPalette);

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
            window.EoloSectionRichText?.init(scope);
        }

        async function applySaved(form, data) {
            const card = form.closest('.section-item');
            if (data.display_label) card.querySelector('.js-section-label').textContent = data.display_label;
            if (data.is_global === false) {
                card.querySelector('.pb-global-badge')?.remove();
                form.querySelector('.global-edit-scope')?.remove();
            }
            if (data.refresh_form) {
                const panel = form.closest('.section-edit-panel');
                window.EoloSectionRichText?.destroy(panel);
                panel.dataset.loaded = '0';
                if (panel.style.display !== 'none') await openEditPanel(data.section_id, {focus: false});
            }
        }

        return {openEditPanel, initFormPlugins, applySaved};
    };
})(window.EoloPageEditor ||= {});
