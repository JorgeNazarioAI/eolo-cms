(() => {
    'use strict';

    const preview = document.querySelector('.brand-design-system-preview-card');
    if (!preview) return;

    const bindings = {
        content_width: (value) => { preview.style.maxWidth = value; },
        card_padding: (value) => { preview.style.padding = value; },
        radius_md: (value) => { preview.style.borderRadius = value; },
        radius_lg: (value) => {
            const frame = preview.closest('.brand-design-system-preview');
            if (frame) frame.style.borderRadius = value;
        },
        shadow_level: (value) => {
            preview.style.boxShadow = value === 'none'
                ? 'none'
                : (value === 'raised' ? '0 12px 30px rgba(0, 0, 0, .12)' : '0 4px 12px rgba(0, 0, 0, .05)');
        }
    };

    Object.entries(bindings).forEach(([key, apply]) => {
        const control = document.getElementById(`design_token_${key}`);
        if (!control) return;
        const update = () => apply(control.value);
        control.addEventListener('change', update);
        update();
    });
})();
