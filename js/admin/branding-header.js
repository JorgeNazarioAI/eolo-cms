(() => {
    const section = document.getElementById('brandingHeaderDesign');
    const form = document.getElementById('brandingHeaderForm');
    if (!section || !form) return;

    const extendedFields = section.querySelectorAll('[data-bm-extended]');
    const classicHelp = document.getElementById('bm-classic-scroll');
    const opacityBottom = document.getElementById('bgOpacityBottomWrap');
    const opacityTopLabel = document.getElementById('bgOpacityTopLabelText');

    function syncVisibility() {
        const extended = form.elements.header_layout.value === 'extended';
        for (const field of extendedFields) field.hidden = !extended;
        classicHelp.hidden = extended;

        const gradient = form.elements.bg_style.value === 'gradient';
        opacityBottom.hidden = !gradient;
        opacityTopLabel.textContent = gradient ? 'Opacidad arriba' : 'Opacidad del fondo';

    }

    function syncValues() {

        document.getElementById('bgOpacityLabel').value = form.elements.bg_opacity.value + '%';
        document.getElementById('bgOpacityBottomLabel').value = form.elements.bg_opacity_bottom.value + '%';
    }

    section.addEventListener('change', syncVisibility);
    const slider = document.getElementById('logoSizeRange');
    const height = form.elements.extended_logo_size;
    section.addEventListener('input', event => {
        const input = event.target;
        if (input === slider) height.value = slider.value;
        if (input === height && height.validity.valid) slider.value = height.value;
        if (input === slider || input === height || input.name?.startsWith('logo_')) {
            form.elements.logo_sizing_enabled.value = '1';
        }
        syncValues();
    });
    document.getElementById('logoSizesReset').addEventListener('click', () => {
        for (const key of ['logo_max_width','logo_scroll_height','logo_tablet_height','logo_tablet_width']) {
            form.elements[key].value = '';
        }
        height.value = '40';
        height.dispatchEvent(new Event('input', { bubbles:true }));
    });
    function syncControls() {
        const mode = form.elements.mobile_logo_mode.value;
        document.getElementById('mobileLogoLimits').hidden = mode === 'inherit';
        document.getElementById('mobileLogoVariants').hidden = mode !== 'compact';
        for (const key of ['mobile_logo_max_width', 'mobile_logo_max_height']) form.elements[key].disabled = mode === 'inherit';
    }
    syncControls();
    form.elements.mobile_logo_mode.addEventListener('change', syncControls);
    document.getElementById('mobileLogoReset').addEventListener('click', () => {
        form.elements.mobile_logo_max_width.value = 160;
        form.elements.mobile_logo_max_height.value = 40;
        form.elements.mobile_logo_max_height.dispatchEvent(new Event('input', {bubbles:true}));
    });
    document.getElementById('mobileLogoVariants').addEventListener('click', () => {
        document.querySelector('.js-branding-tab[data-tab="logos"]').click();
        document.getElementById('mobileVariants').focus();
    });
    syncVisibility();
    syncValues();
})();
