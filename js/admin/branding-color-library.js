(() => {
    'use strict';

    const root = document.getElementById('brand-color-library');
    const form = document.getElementById('brandingColorLibraryForm');
    if (!root || !form) return;

    const payload = form.elements.color_library;
    const {colors = [], palettes = [], assignments = {}} = JSON.parse(payload.value);
    const data = {colors, palettes: palettes.map(palette => ({...palette, roles: {...palette.roles}})), assignments: {...assignments}};
    const original = JSON.parse(JSON.stringify(data));
    const roles = JSON.parse(root.dataset.roles);
    const tokenLabels = JSON.parse(root.dataset.globalOptions);
    const savedUsage = JSON.parse(root.dataset.usage);
    const base = JSON.parse(root.dataset.baseColors);
    const colorList = root.querySelector('[data-library-colors]');
    const paletteList = root.querySelector('[data-library-palettes]');
    const tokenList = root.querySelector('[data-library-assignments]');
    const status = root.querySelector('[data-library-status]');
    const impact = root.querySelector('[data-library-impact]');
    const impactEmpty = root.querySelector('[data-library-impact-empty]');
    const hexPattern = /^#[0-9a-f]{6}$/i;
    const fallbackTokens = {
        background_color: 'bg_section',
        title_color: 'text_heading',
        body_color: 'text_body',
        link_color: 'link',
        button_bg_color: 'btn_primary_bg',
        button_text_color: 'btn_primary_text',
    };
    const fallbackHex = {
        background_color: '#ffffff',
        title_color: '#1a202c',
        body_color: '#1a202c',
        link_color: '#0d47a1',
        button_bg_color: '#0d47a1',
        button_text_color: '#ffffff',
    };

    function uuid() {
        if (crypto.randomUUID) return crypto.randomUUID();
        const bytes = crypto.getRandomValues(new Uint8Array(16));
        bytes[6] = (bytes[6] & 15) | 64;
        bytes[8] = (bytes[8] & 63) | 128;
        const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
        return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
    }

    const findColor = id => data.colors.find(color => color.id === id);
    const savedColor = id => original.colors.find(color => color.id === id);
    const safeHex = (value, fallback) => hexPattern.test(value) ? value : fallback;

    function emptyMessage(text) {
        const message = document.createElement('p');
        message.className = 'brand-library-help';
        message.textContent = text;
        return message;
    }

    function optionLabels(select, selected, neutral) {
        select.replaceChildren(new Option(neutral, ''));
        data.colors.forEach(color => {
            if (color.archived && color.id !== selected) return;
            const name = color.name.trim() || 'Color sin nombre';
            const description = hexPattern.test(color.hex) ? ` · ${color.hex.toUpperCase()}` : '';
            const badge = color.archived ? ' · Archivado' : '';
            select.add(new Option(name + description + badge, color.id));
        });
        select.value = selected || '';
    }

    function addPicker(container, label, binding, key, selected, empty) {
        const wrapper = document.createElement('label');
        wrapper.className = 'brand-library-field';
        const title = document.createElement('span');
        title.textContent = label;
        const select = document.createElement('select');
        select.className = 'input';
        select.setAttribute('form', form.id);
        select.dataset[binding] = key;
        optionLabels(select, selected, empty);
        wrapper.append(title, select);
        container.append(wrapper);
    }

    function linkFieldError(input, id) {
        input.parentElement.querySelector('[data-library-field-error]').id = id;
        input.setAttribute('aria-describedby', id);
    }

    function renderColors() {
        colorList.replaceChildren();
        if (!data.colors.length) colorList.append(emptyMessage('Todavía no hay colores añadidos.'));
        data.colors.forEach((color, index) => {
            const card = root.querySelector('[data-library-color-template]').content.firstElementChild.cloneNode(true);
            card.dataset.libraryColor = color.id;
            const name = card.querySelector('[data-color-name]');
            name.value = color.name;
            linkFieldError(name, `brand-color-name-${color.id}`);
            const hex = card.querySelector('[data-color-hex]');
            hex.value = color.hex;
            hex.readOnly = color.archived;
            linkFieldError(hex, `brand-color-hex-${color.id}`);
            const swatch = card.querySelector('[data-color-swatch]');
            swatch.value = safeHex(color.hex, '#155aa6');
            swatch.disabled = color.archived;
            card.querySelector('[data-color-archived]').hidden = !color.archived;
            const archive = card.querySelector('[data-library-action=archive]');
            archive.textContent = color.archived ? 'Reactivar' : (savedColor(color.id) ? 'Archivar' : 'Quitar color');
            card.querySelector('[data-library-action=up]').disabled = index === 0;
            card.querySelector('[data-library-action=down]').disabled = index === data.colors.length - 1;
            colorList.append(card);
        });
        refreshUsage();
        colorList.querySelectorAll('[data-color-usage]:not([hidden])').forEach(details => { details.open = true; });
    }

    function changeSettingsLabels() {
        root.querySelectorAll('[data-palette-role]').forEach(select => {
            const palette = data.palettes.find(item => item.id === select.closest('[data-library-palette]').dataset.libraryPalette);
            optionLabels(select, palette.roles[select.dataset.paletteRole], 'Sin asignar');
        });
        root.querySelectorAll('[data-global-token]').forEach(select => {
            optionLabels(select, data.assignments[select.dataset.globalToken], 'Usar valor del tema');
        });
    }

    function renderPalettes() {
        paletteList.replaceChildren();
        if (!data.palettes.length) paletteList.append(emptyMessage('Todavía no hay paletas de apoyo.'));
        data.palettes.forEach(palette => {
            const card = root.querySelector('[data-library-palette-template]').content.firstElementChild.cloneNode(true);
            card.dataset.libraryPalette = palette.id;
            const name = card.querySelector('[data-palette-name]');
            name.value = palette.name;
            linkFieldError(name, `brand-palette-name-${palette.id}`);
            const fields = card.querySelector('[data-palette-roles]');
            Object.entries(roles).forEach(([key, label]) => {
                addPicker(fields, label, 'paletteRole', key, palette.roles[key], 'Sin asignar');
            });
            paletteList.append(card);
            updatePreview(card, palette);
        });
    }

    function renderAssignments() {
        tokenList.replaceChildren();
        const groups = new Map();
        Object.entries(tokenLabels).forEach(([key, fullLabel]) => {
            const [group, label] = fullLabel.split(' · ');
            if (!groups.has(group)) {
                const fieldset = document.createElement('fieldset');
                fieldset.className = 'brand-library-assignment-group';
                const legend = document.createElement('legend');
                legend.textContent = group;
                const fields = document.createElement('div');
                fields.className = 'brand-library-grid';
                fieldset.append(legend, fields);
                tokenList.append(fieldset);
                groups.set(group, fields);
            }
            addPicker(groups.get(group), label || group, 'globalToken', key, data.assignments[key], 'Usar valor del tema');
        });
    }

    function effectiveToken(key, library = data) {
        return safeHex(library.colors.find(color => color.id === library.assignments[key])?.hex, base[key]);
    }

    function ratio(foreground, background) {
        const luminance = color => color.slice(1).match(/.{2}/g).reduce((value, hex, index) => {
            const s = parseInt(hex, 16) / 255;
            return value + (s <= 0.04045 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4) * [0.2126, 0.7152, 0.0722][index];
        }, 0);
        const a = luminance(foreground);
        const b = luminance(background);
        return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
    }

    function updatePreview(card, palette) {
        const preview = card.querySelector('[data-palette-preview]');
        const resolved = key => safeHex(findColor(palette.roles[key])?.hex, safeHex(effectiveToken(fallbackTokens[key]), fallbackHex[key]));
        const bg = resolved('background_color');
        const heading = resolved('title_color');
        const body = resolved('body_color');
        const link = resolved('link_color');
        const actionBg = resolved('button_bg_color');
        const actionText = resolved('button_text_color');
        preview.style.backgroundColor = bg;
        preview.querySelector('strong').style.color = heading;
        preview.querySelector('p').style.color = body;
        preview.querySelector('.brand-library-preview-link').style.color = link;
        const button = preview.querySelector('.brand-library-preview-button');
        button.style.backgroundColor = actionBg;
        button.style.color = actionText;
        const low = [[heading, bg, 'título'], [body, bg, 'descripción'], [link, bg, 'enlace'], [actionText, actionBg, 'botón']]
            .filter(([a, b]) => ratio(a, b) < 4.5)
            .map(([, , label]) => label);
        const notice = card.querySelector('[data-palette-contrast]');
        notice.textContent = low.length
            ? `Revisa el contraste de estos elementos: ${low.join(', ')}.`
            : 'Los textos de esta muestra tienen contraste de al menos 4.5:1.';
    }

    function refreshUsage() {
        colorList.querySelectorAll('[data-library-color]').forEach(card => {
            const id = card.dataset.libraryColor;
            const labels = new Set(savedUsage[id] || []);
            data.palettes.forEach(palette => Object.entries(palette.roles).forEach(([role, colorId]) => {
                if (colorId === id && roles[role]) labels.add(`Paleta «${palette.name.trim() || 'Sin nombre'}» · ${roles[role]}`);
            }));
            Object.entries(data.assignments).forEach(([key, colorId]) => {
                if (colorId === id && tokenLabels[key]) labels.add(tokenLabels[key]);
            });
            const details = card.querySelector('[data-color-usage]');
            details.hidden = labels.size === 0;
            details.querySelector('summary').textContent = `Dónde se usa (${labels.size})`;
            const list = details.querySelector('ul');
            list.replaceChildren(...Array.from(labels, label => {
                const item = document.createElement('li');
                item.textContent = label;
                return item;
            }));
        });
    }

    function refreshImpact() {
        const items = Object.entries(tokenLabels).flatMap(([key, label]) => {
            const before = effectiveToken(key, original);
            const after = effectiveToken(key);
            const linkingChanged = data.assignments[key] !== original.assignments[key];
            if (before?.toLowerCase() === after?.toLowerCase() && !linkingChanged) return [];
            const item = document.createElement('li');
            const beforeLabel = before?.toUpperCase() || 'valor del tema';
            const afterLabel = after?.toUpperCase() || 'valor del tema';
            const named = findColor(data.assignments[key])?.name.trim();
            const source = named ? ` · ${named}` : ' · Usa el tema';
            item.textContent = `${label} · ${beforeLabel} → ${afterLabel}${source}`;
            return [item];
        });
        impact.replaceChildren(...items);
        impactEmpty.hidden = items.length > 0;
    }

    function refresh() {
        paletteList.querySelectorAll('[data-library-palette]').forEach(card => {
            updatePreview(card, data.palettes.find(palette => palette.id === card.dataset.libraryPalette));
        });
        refreshImpact();
        status.textContent = JSON.stringify(data) === JSON.stringify(original) ? '' : 'Cambios sin guardar.';
    }

    function setReference(object, key, value) {
        if (value) object[key] = value;
        else delete object[key];
    }

    function hasNewReferences(id) {
        const added = (next, previous = {}) => Object.entries(next).some(([key, value]) => value === id && previous[key] !== id);
        return added(data.assignments, original.assignments) || data.palettes.some(palette => {
            return added(palette.roles, original.palettes.find(item => item.id === palette.id)?.roles);
        });
    }

    function clearArchiveNotice(card) {
        const notice = card.querySelector('[data-archive-notice]');
        notice.textContent = '';
        notice.hidden = true;
    }

    root.addEventListener('input', event => {
        const field = event.target;
        if (field.hasAttribute('aria-invalid')) {
            field.removeAttribute('aria-invalid');
            field.parentElement.querySelector('[data-library-field-error]').hidden = true;
        }
        const colorCard = field.closest('[data-library-color]');
        const paletteCard = field.closest('[data-library-palette]');
        if (colorCard) {
            const color = findColor(colorCard.dataset.libraryColor);
            clearArchiveNotice(colorCard);
            if (field.matches('[data-color-name]')) color.name = field.value;
            if (field.matches('[data-color-hex]')) {
                color.hex = field.value;
                if (hexPattern.test(color.hex)) colorCard.querySelector('[data-color-swatch]').value = color.hex;
            }
            if (field.matches('[data-color-swatch]')) {
                color.hex = field.value;
                const hex = colorCard.querySelector('[data-color-hex]');
                hex.value = color.hex;
                hex.removeAttribute('aria-invalid');
                hex.parentElement.querySelector('[data-library-field-error]').hidden = true;
            }
        }
        if (paletteCard && field.matches('[data-palette-name]')) {
            data.palettes.find(palette => palette.id === paletteCard.dataset.libraryPalette).name = field.value;
        }
        refresh();
    });

    root.addEventListener('change', event => {
        const field = event.target;
        if (field.matches('[data-palette-role]')) {
            const palette = data.palettes.find(item => item.id === field.closest('[data-library-palette]').dataset.libraryPalette);
            setReference(palette.roles, field.dataset.paletteRole, field.value);
        } else if (field.matches('[data-global-token]')) {
            setReference(data.assignments, field.dataset.globalToken, field.value);
        } else if (field.closest('[data-library-color]')) {
            changeSettingsLabels();
        }
        colorList.querySelectorAll('[data-library-color]').forEach(clearArchiveNotice);
        refreshUsage();
        refresh();
    });

    root.addEventListener('click', event => {
        const button = event.target.closest('[data-library-action]');
        if (!button) return;
        const action = button.dataset.libraryAction;
        if (action === 'add-color') {
            data.colors.push({id: uuid(), name: '', hex: '#155aa6', archived: false});
            renderColors();
            changeSettingsLabels();
            colorList.lastElementChild.querySelector('[data-color-name]').focus();
        } else if (action === 'add-palette') {
            data.palettes.push({id: uuid(), name: '', roles: {}});
            renderPalettes();
            paletteList.lastElementChild.querySelector('[data-palette-name]').focus();
        } else if (action === 'remove-palette') {
            const id = button.closest('[data-library-palette]').dataset.libraryPalette;
            data.palettes.splice(data.palettes.findIndex(palette => palette.id === id), 1);
            renderPalettes();
            root.querySelector('[data-library-action=add-palette]').focus();
        } else {
            const row = button.closest('[data-library-color]');
            const id = row.dataset.libraryColor;
            const index = data.colors.findIndex(color => color.id === id);
            const color = data.colors[index];
            if (action === 'archive') {
                const saved = savedColor(id);
                let message = '';
                if (!color.archived && hasNewReferences(id)) {
                    message = saved
                        ? 'Guarda o desvincula las nuevas asignaciones antes de archivar este color.'
                        : 'Desvincula el color de sus asignaciones antes de quitarlo.';
                } else if (!color.archived && saved && color.hex.toLowerCase() !== saved.hex.toLowerCase()) {
                    message = 'Guarda el nuevo valor o restablece el hexadecimal guardado antes de archivar este color.';
                }
                if (message) {
                    const notice = row.querySelector('[data-archive-notice]');
                    notice.hidden = false;
                    notice.textContent = message;
                    return;
                }
                if (saved) color.archived = !color.archived;
                else data.colors.splice(index, 1);
            } else {
                const destination = index + (action === 'up' ? -1 : 1);
                data.colors.splice(index, 1);
                data.colors.splice(destination, 0, color);
            }
            renderColors();
            changeSettingsLabels();
            const card = Array.from(colorList.children).find(row => row.dataset.libraryColor === id);
            const next = card?.querySelector(`[data-library-action="${action}"]`);
            if (!next) root.querySelector('[data-library-action=add-color]').focus();
            else if (next.disabled) card.querySelector('[data-color-name]').focus();
            else next.focus();
        }
        refreshUsage();
        refresh();
    });

    form.addEventListener('submit', event => {
        const invalid = Array.from(root.querySelectorAll('input[data-color-name], input[data-color-hex], input[data-palette-name]'))
            .find(input => !input.checkValidity() || (input.required && !input.value.trim()));
        if (invalid) {
            event.preventDefault();
            let section = invalid.closest('details');
            while (section) {
                section.open = true;
                section = section.parentElement.closest('details');
            }
            const error = invalid.parentElement.querySelector('[data-library-field-error]');
            error.textContent = invalid.matches('[data-color-hex]')
                ? 'Escribe un hexadecimal en el formato #RRGGBB.'
                : 'Introduce un nombre.';
            error.hidden = false;
            invalid.setAttribute('aria-invalid', 'true');
            invalid.focus();
            return;
        }
        payload.value = JSON.stringify(data);
    });

    renderColors();
    renderPalettes();
    renderAssignments();
    refresh();
    root.querySelector('[data-library-editor]').hidden = false;
})();
