(() => {
    const section = document.getElementById('brandingButtonDesign');
    const button = document.getElementById('brandingButtonForm');
    const header = document.getElementById('brandingHeaderForm');
    const automatic = document.getElementById('autoDistribute');
    if (!section || !button || !header || !automatic) return;

    const location = document.getElementById('brandButtonLocation');
    const stateButtons = [...section.querySelectorAll('[data-brand-button-state]')];
    const panels = section.querySelectorAll('[data-brand-button-panel]');
    const personalize = section.querySelector('[data-brand-button-personalize]');
    const keepAutomatic = section.querySelector('[data-brand-button-undo]');
    let savedAutomatic = automatic.defaultChecked;
    let state = 'trans';

    const summary = section.querySelector('summary');
    const shortcut = document.querySelector('[data-brand-button-open]');
    shortcut?.addEventListener('click', () => {
        section.open = true;
        section.scrollIntoView({block: 'start'});
        summary.focus({preventScroll: true});
    });
    section.addEventListener('toggle', () => shortcut?.setAttribute('aria-expanded', String(section.open)));
    function revealFromUrl() {
        if (window.location.hash === '#brandingButtonDesign') section.open = true;
    }
    window.addEventListener('hashchange', revealFromUrl);
    revealFromUrl();

    function syncPreview() {
        section.dispatchEvent(new CustomEvent('brand-header-button-state', {bubbles: true, detail: state}));
    }

    function selectState(next) {
        state = next;
        stateButtons.forEach(control => control.setAttribute('aria-pressed', String(control.dataset.brandButtonState === next)));
        panels.forEach(panel => { panel.hidden = panel.dataset.brandButtonPanel !== next; });
        syncPreview();
    }

    function updateDesign() {
        const type = button.elements.right_element_type.value;
        const extended = header.elements.header_layout.value === 'extended';
        const outline = button.elements.cta_style.value === 'outline';
        const help = {
            button: extended ? 'Aparece en la barra del logo y dentro del menú móvil. Al bajar, puede ocultarse si solo queda la barra de navegación.' : 'Aparece a la derecha de los enlaces y dentro del menú móvil.',
            phone: extended ? 'El teléfono aparece en la barra del logo en escritorio.' : 'El teléfono aparece a la derecha de los enlaces y dentro del menú móvil.',
            social: extended ? 'Las redes del lado derecho se muestran con el diseño de una fila. En varias barras, puedes mostrarlas en la barra superior.' : 'Las redes aparecen a la derecha de los enlaces y dentro del menú móvil.',
            none: 'La cabecera queda sin botón, teléfono ni redes en esa ubicación.'
        };
        location.textContent = help[type];
        section.querySelectorAll('[data-brand-button-element]').forEach(panel => { panel.hidden = panel.dataset.brandButtonElement !== type; });
        section.querySelectorAll('[data-brand-button-outline]').forEach(control => { control.hidden = !outline; });
        section.querySelectorAll('[data-brand-button-solid]').forEach(control => { control.hidden = outline; });
        section.querySelectorAll('[data-brand-button-label]').forEach(row => {
            const label = row.dataset.brandButtonLabel.split('|')[outline ? 1 : 0];
            row.querySelector('label').textContent = label;
            row.querySelector('.js-color-hex').setAttribute('aria-label', label + ' — código hexadecimal');
            row.querySelector('.js-color-swatch').setAttribute('aria-label', label + ' — selector de color');
        });
    }

    function updateMode() {
        const auto = automatic.checked;
        const pending = savedAutomatic && !auto;
        section.querySelector('[data-brand-button-mode]').textContent = auto ? 'Colores automáticos de la marca' : 'Colores personalizados';
        section.querySelector('[data-brand-button-auto]').hidden = !auto;
        section.querySelector('[data-brand-button-pending]').hidden = !pending;
        personalize.hidden = !auto;
        keepAutomatic.hidden = !pending;
    }

    stateButtons.forEach(control => control.addEventListener('click', () => selectState(control.dataset.brandButtonState)));
    section.querySelector('[data-brand-button-preview]').addEventListener('click', syncPreview);
    section.querySelector('[data-brand-button-mobile-colors]').addEventListener('click', () => {
        document.querySelector('[data-brand-menu-state=mobile]').click();
    });
    section.addEventListener('change', event => {
        if (event.target.form === button) updateDesign();
        syncPreview();
    });
    section.addEventListener('input', syncPreview);
    section.addEventListener('invalid', ({target}) => {
        section.open = true;
        const panel = target.closest('[data-brand-button-panel]');
        if (panel) selectState(panel.dataset.brandButtonPanel);
    }, true);
    document.addEventListener('change', ({target}) => {
        if (target.form === header && target.name === 'header_layout') updateDesign();
    });
    automatic.addEventListener('change', updateMode);
    keepAutomatic.addEventListener('click', () => {
        automatic.checked = true;
        automatic.dispatchEvent(new Event('change', {bubbles: true}));
        personalize.focus();
    });
    document.addEventListener('brand-menu-appearance-saved', event => {
        savedAutomatic = event.detail.automatic;
        updateMode();
    });

    updateDesign();
    updateMode();
})();
