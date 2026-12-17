(() => {
    const appearance = document.querySelector('.brand-menu-appearance');
    if (!appearance) return;

    const stateButtons = Array.from(appearance.querySelectorAll('[data-brand-menu-state]'));
    const panels = appearance.querySelectorAll('[data-brand-menu-state-panel]');
    const automatic = document.getElementById('autoDistribute');
    const modeText = appearance.querySelector('[data-brand-menu-color-mode]');
    const autoText = appearance.querySelector('[data-brand-menu-color-auto]');
    const manualText = appearance.querySelector('[data-brand-menu-color-manual]');
    const pendingText = appearance.querySelector('[data-brand-menu-color-pending]');
    const personalize = appearance.querySelector('.js-btn-unlock-manual');
    const keepAutomatic = appearance.querySelector('[data-brand-menu-undo-auto]');
    const header = document.getElementById('brandingHeaderForm');
    const initialHint = document.getElementById('brandMenuInitialHint');
    const initialColor = document.getElementById('menu_bg_trans_enabled');
    const initialBarsHint = appearance.querySelector('[data-brand-menu-initial-bars]');
    let savedAutomatic = automatic.checked;
    let state = 'trans';

    function selectState(next) {
        state = next;
        stateButtons.forEach(button => {
            button.setAttribute('aria-pressed', String(button.dataset.brandMenuState === state));
        });
        panels.forEach(panel => {
            panel.hidden = panel.dataset.brandMenuStatePanel !== state;
        });
        syncPreview();
    }

    function syncPreview() {
        appearance.dispatchEvent(new CustomEvent('brand-menu-state', {bubbles: true, detail: state}));
    }

    function syncColorMode() {
        const auto = automatic.checked;
        const switchingToManual = savedAutomatic && !auto;
        modeText.textContent = auto ? 'Colores automáticos de la marca' : 'Colores personalizados';
        autoText.hidden = !auto;
        manualText.hidden = auto || switchingToManual;
        pendingText.hidden = !switchingToManual;
        personalize.hidden = !auto;
        keepAutomatic.hidden = !switchingToManual;
    }

    function syncHeaderContext() {
        const extended = header?.elements.header_layout?.value === 'extended';
        const overlay = extended && header.elements.extended_transparent_hero?.checked;
        if (overlay) {
            initialHint.textContent = 'Al superponer varias barras sobre la portada, el fondo es transparente. Comprueba el contraste sobre la imagen.';
        } else {
            initialHint.textContent = initialColor.checked
                ? 'El color se ajusta en «Fondo de la cabecera».'
                : 'Activa esta opción para aplicar el color de fondo.';
        }
        initialBarsHint.hidden = !extended || !!overlay;

    }

    stateButtons.forEach(button => {
        button.addEventListener('click', () => selectState(button.dataset.brandMenuState));
    });
    appearance.querySelectorAll('[data-brand-menu-go]').forEach(button => {
        button.addEventListener('click', () => {
            selectState(button.dataset.brandMenuGo);
            stateButtons.find(option => option.dataset.brandMenuState === state)?.focus();
        });
    });
    ['input', 'change'].forEach(type => {
        appearance.addEventListener(type, ({target}) => {
            if (!target.matches('input, select')) return;
            if (target === initialColor) syncHeaderContext();
            if (state === 'mobile' && target.closest('.brand-menu-link-style, .brand-menu-style-grid')) {
                selectState('scrolled');
            } else {
                syncPreview();
            }
        });
    });
    appearance.querySelector('[data-brand-menu-preview]').addEventListener('click', syncPreview);

    // Reveal an invalid field before the browser tries to focus it.
    appearance.addEventListener('invalid', ({target}) => {
        const panel = target.closest('[data-brand-menu-state-panel]');
        if (panel) selectState(panel.dataset.brandMenuStatePanel);
        const details = target.closest('details');
        if (details) details.open = true;
    }, true);

    document.addEventListener('change', ({target}) => {
        if (header && target.form === header) syncHeaderContext();
    });

    automatic.addEventListener('change', syncColorMode);
    keepAutomatic.addEventListener('click', () => {
        automatic.checked = true;
        automatic.dispatchEvent(new Event('change', {bubbles: true}));
        personalize.focus();
    });
    document.addEventListener('brand-menu-appearance-saved', event => {
        savedAutomatic = event.detail.automatic;
        syncColorMode();
    });

    selectState(state);
    syncColorMode();
    syncHeaderContext();
})();
