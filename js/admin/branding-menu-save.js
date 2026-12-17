(() => {
    const branding = document.getElementById('brandingForm');
    const menu = document.getElementById('panel-menu');
    const header = document.getElementById('brandingHeaderForm');
    const button = document.getElementById('brandingButtonForm');
    const buttonSection = document.getElementById('brandingButtonDesign');
    const appearanceSection = menu?.querySelector('.brand-menu-appearance');
    const globalActions = branding?.querySelector('.branding-actions');
    const autoColors = document.getElementById('autoDistribute');
    if (!branding || !menu || !header || !button || !buttonSection || !appearanceSection || !globalActions || !autoColors) return;

    let savedAuto = autoColors.defaultChecked;
    let saving = false;

    const inactiveButtonColor = input => input.closest('[data-brand-button-solid][hidden], [data-brand-button-element][hidden]');

    function setColorData(payload, section) {
        for (const input of section.querySelectorAll('.js-color-hex')) {
            if (inactiveButtonColor(input) && !input.validity.valid) continue;
            payload.set(input.name, input.value);
        }
    }

    const sections = {
        header: {
            form: header,
            data: () => new FormData(header),
            save: document.getElementById('saveBrandingHeader'),
            status: document.getElementById('brandingHeaderStatus'),
            pending: 'Cambios de cabecera sin guardar.'
        },
        appearance: {
            form: branding,
            data() {
                const payload = new FormData();
                payload.set('csrf_token', branding.elements.csrf_token.value);
                payload.set('branding_scope', 'menu');
                payload.set('branding_palette_version', branding.elements.branding_palette_version.value);
                payload.set('branding_draft_version', branding.elements.branding_draft_version.value);
                for (const input of appearanceSection.querySelectorAll('[name^="menu_styles["]')) {
                    if (input.type !== 'checkbox' || input.checked) payload.set(input.name, input.value);
                }
                setColorData(payload, appearanceSection);
                return payload;
            },
            save: document.getElementById('saveBrandingAppearance'),
            status: document.getElementById('brandingAppearanceStatus'),
            fields: appearanceSection,
            pending: 'Cambios de apariencia sin guardar.'
        },
        button: {
            form: button,
            data() {
                const payload = new FormData(button);
                setColorData(payload, buttonSection);
                return payload;
            },
            save: document.getElementById('saveBrandingButton'),
            status: document.getElementById('brandingButtonStatus'),
            fields: buttonSection,
            pending: 'Cambios del botón sin guardar.'
        }
    };

    const snapshot = payload => JSON.stringify([...payload.entries()]);
    for (const section of Object.values(sections)) section.saved = snapshot(section.data());

    function showStatus(section, message, error = false) {
        section.status.textContent = message;
        section.status.classList.toggle('is-error', error);
    }

    function pending(section) {
        return snapshot(section.data()) !== section.saved || (section.fields && savedAuto !== autoColors.checked);
    }

    function reflectPending(section) {
        showStatus(section, pending(section) ? section.pending : '');
    }

    function refreshActions() {
        globalActions.hidden = menu.classList.contains('active') || Boolean(document.getElementById('panel-catalog')?.classList.contains('active'));
    }

    async function save(section) {
        if (saving) return;
        const invalid = section.fields && [...section.fields.querySelectorAll('.js-color-hex')]
            .find(input => !input.disabled && !inactiveButtonColor(input) && !input.checkValidity());
        if (invalid) {
            showStatus(section, 'Revisa los colores. Escribe un código hexadecimal de seis dígitos, como #356080.', true);
            invalid.focus();
            return;
        }

        const payload = section.data();
        let submitted = snapshot(payload);
        const automatic = autoColors.checked;
        if (section.fields) {
            payload.set('menu_colors_manual', automatic ? '0' : '1');
            if (savedAuto && !automatic) payload.set('menu_disable_auto', '1');
        }

        saving = true;
        for (const item of Object.values(sections)) item.save.disabled = true;
        showStatus(section, 'Guardando…');
        try {
            const response = await fetch(section.form.action, {
                method: 'POST',
                headers: {'Accept': 'application/json'},
                body: payload
            });
            if (response.redirected || !response.headers.get('Content-Type')?.includes('application/json')) {
                throw new Error('No se pudo confirmar el guardado. Comprueba tu sesión e inténtalo de nuevo.');
            }
            const data = await response.json();
            if (section === sections.header) {
                for (const label of menu.querySelectorAll('[data-mobile-error]')) {
                    const key = label.dataset.mobileError;
                    label.textContent = data.errors?.[key] || '';
                    header.elements[key].setAttribute('aria-invalid', String(Boolean(label.textContent)));
                }
            }
            if (!response.ok || data.status !== 'success') throw new Error(data.message || 'No se pudieron guardar los cambios.');
            if ((section === sections.header || section === sections.appearance || section === sections.button) && data.draft_version) {
                branding.elements.branding_draft_version.value = data.draft_version;
                header.elements.branding_draft_version.value = data.draft_version;
                button.elements.branding_draft_version.value = data.draft_version;
                payload.set('branding_draft_version', data.draft_version);
                submitted = snapshot(payload);
            }
            section.saved = submitted;
            if (section === sections.header) document.dispatchEvent(new CustomEvent('brand-header-saved', {detail:payload}));
            if (section.fields && savedAuto !== automatic) {
                savedAuto = automatic;
                document.dispatchEvent(new CustomEvent('brand-menu-appearance-saved', {detail: {automatic: savedAuto}}));
                reflectPending(section === sections.button ? sections.appearance : sections.button);
            }
            if (menu.classList.contains('active')) {
                const url = new URL(location.href);
                url.searchParams.set('tab', 'menu');
                url.searchParams.delete('success');
                history.replaceState(history.state, '', url);
            }
            showStatus(section, data.message + (pending(section) ? ' Hay cambios sin guardar.' : ''));
            if ((section === sections.header || section === sections.appearance || section === sections.button) && !pending(section)) {
                window.setTimeout(() => window.location.reload(), 300);
            }
        } catch (error) {
            showStatus(section, error.message, true);
        } finally {
            saving = false;
            for (const item of Object.values(sections)) item.save.disabled = false;
        }
    }

    sections.appearance.save.addEventListener('click', () => save(sections.appearance));
    branding.addEventListener('submit', event => {
        if (menu.classList.contains('active')) {
            event.preventDefault();
            save(buttonSection.contains(document.activeElement) ? sections.button : sections.appearance);
        }
    });
    for (const section of [sections.header, sections.button]) {
        section.form.addEventListener('submit', event => {
            event.preventDefault();
            save(section);
        });
    }
    for (const event of ['input', 'change']) {
        document.addEventListener(event, ({target}) => {
            if (target.form === header) reflectPending(sections.header);
            else if (target === autoColors) {
                reflectPending(sections.appearance);
                reflectPending(sections.button);
            } else if (buttonSection.contains(target)) reflectPending(sections.button);
            else if (appearanceSection.contains(target)) reflectPending(sections.appearance);
        });
    }
    new MutationObserver(refreshActions).observe(menu, {attributes: true, attributeFilter: ['class']});
    const catalogPanel = document.getElementById('panel-catalog');
    if (catalogPanel) new MutationObserver(refreshActions).observe(catalogPanel, {attributes:true, attributeFilter:['class']});
    refreshActions();
})();
