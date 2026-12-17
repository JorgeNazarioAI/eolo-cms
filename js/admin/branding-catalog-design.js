(function () {
    'use strict';

    const preview = document.getElementById('catalogDesignPreview');
    const summary = document.getElementById('catalogDesignSummary');
    if (!preview) return;

    const selects = Array.from(document.querySelectorAll('[data-catalog-preview]'));
    const modeButtons = Array.from(document.querySelectorAll('[data-preview-mode]'));
    const selectFor = (key) => document.querySelector(`[data-catalog-preview="${key}"]`);
    const selectedLabel = (key) => {
        const select = selectFor(key);
        return select ? select.options[select.selectedIndex].text : '';
    };

    function updatePreview() {
        const mobile = selectFor('columns_mobile');
        const tablet = selectFor('columns_tablet');
        const desktop = selectFor('columns_desktop');
        const ratio = selectFor('ratio');
        const fit = selectFor('fit');
        const gap = selectFor('gap');
        const density = selectFor('density');
        const radius = selectFor('radius');

        if (mobile) preview.style.setProperty('--preview-cols-mobile', mobile.value);
        if (tablet) preview.style.setProperty('--preview-cols-tablet', tablet.value);
        if (desktop) preview.style.setProperty('--preview-cols-desktop', desktop.value);
        if (ratio) preview.style.setProperty('--preview-ratio', ratio.value.replace('/', ' / '));
        if (fit) preview.dataset.fit = fit.value;

        const gapPixels = { small: '8px', medium: '14px', large: '20px' };
        const cardPadding = { compact: '5px', normal: '9px', spacious: '14px' };
        if (gap) preview.style.setProperty('--preview-gap', gapPixels[gap.value] || '14px');
        if (density) preview.style.setProperty('--preview-card-pad', cardPadding[density.value] || '9px');
        if (radius) preview.style.setProperty('--preview-radius', `${Number.parseInt(radius.value, 10) || 0}px`);

        if (summary) {
            summary.textContent = [
                `Muestra: ${preview.dataset.viewport === 'mobile' ? 'móvil' : preview.dataset.viewport === 'tablet' ? 'tableta' : 'escritorio'}`,
                `Móvil: ${selectedLabel('columns_mobile')}`,
                `Tableta: ${selectedLabel('columns_tablet')}`,
                `Escritorio: ${selectedLabel('columns_desktop')}`,
                selectedLabel('ratio'),
                selectedLabel('gap'),
            ].filter(Boolean).join(' · ');
        }
    }

    selects.forEach((select) => select.addEventListener('change', updatePreview));
    modeButtons.forEach((button) => button.addEventListener('click', () => {
        const mode = button.dataset.previewMode;
        if (!['mobile', 'tablet', 'desktop'].includes(mode)) return;
        preview.dataset.viewport = mode;
        modeButtons.forEach((item) => item.setAttribute('aria-pressed', String(item === button)));
        updatePreview();
    }));
    updatePreview();
}());
