(() => {
    const settings = document.getElementById('footer-logo-settings');
    if (!settings) return;

    const modes = [...settings.querySelectorAll('input[name="footer_logo[mode]"]')];
    const file = settings.querySelector('#file-footer-logo');
    const fileName = settings.querySelector('[data-file-name]');
    const fileFeedback = settings.querySelector('#footer-logo-file-feedback');
    const clearFile = settings.querySelector('[data-clear-file]');
    const remove = settings.querySelector('[data-remove-logo]');
    const status = settings.querySelector('[data-preview-status]');
    const widths = [...settings.querySelectorAll('[data-width]')];
    const currentMode = () => modes.find(input => input.checked).value;
    const selectMode = value => { modes.find(input => input.value === value).checked = true; };
    const savedMode = currentMode();
    const savedWidths = widths.map(input => input.value);
    let selectedUrl = '';
    let modeBeforeFile = '';

    function updatePreview() {
        const mode = currentMode();
        const custom = selectedUrl || (remove?.checked ? '' : settings.dataset.customLogo);
        const source = {main: settings.dataset.mainLogo, custom, none: ''}[mode];
        if (remove) {
            remove.setCustomValidity(remove.checked && mode === 'custom' && !selectedUrl
                ? 'Elige el logo principal o mostrar el pie sin logo.'
                : '');
        }
        file.setCustomValidity(fileFeedback.textContent || (mode === 'custom' && !custom && !remove?.checked
            ? 'Selecciona un archivo para usar como logo del pie.' : ''));
        widths.forEach((input, index) => {
            const image = settings.querySelector(`[data-preview="${input.dataset.width}"]`);
            const placeholder = image.nextElementSibling;
            const limit = settings.querySelector(`[data-preview-width="${input.dataset.width}"]`);
            const width = input.value && input.validity.valid ? input.value : savedWidths[index];
            image.style.maxWidth = `min(100%, ${width}px)`;
            image.hidden = !source;
            placeholder.hidden = Boolean(source);
            placeholder.textContent = mode === 'custom' ? 'Selecciona un logo del pie' : 'Sin logo';
            limit.textContent = `Máx. ${width} px`;
            limit.hidden = !source;
            if (source && image.getAttribute('src') !== source) image.src = source;
            if (!source) image.removeAttribute('src');
        });
        clearFile.hidden = file.files.length === 0;
        const pending = mode !== savedMode || file.files.length > 0 || Boolean(remove?.checked)
            || widths.some((input, index) => input.value !== savedWidths[index]);
        const message = pending ? 'Cambios sin guardar' : 'Configuración guardada';
        status.toggleAttribute('data-pending', pending);
        if (status.textContent !== message) status.textContent = message;
    }

    function updateFile() {
        if (selectedUrl) URL.revokeObjectURL(selectedUrl);
        const image = file.files[0];
        fileName.textContent = image?.name || 'Ningún archivo elegido';
        const oversized = image && image.size > Number(file.dataset.maxMb) * 1048576;
        fileFeedback.textContent = oversized ? `Selecciona una imagen de hasta ${file.dataset.maxMb} MB.` : '';
        fileFeedback.hidden = !oversized;
        selectedUrl = image && !oversized ? URL.createObjectURL(image) : '';
    }

    file.addEventListener('change', () => {
        updateFile();
        if (selectedUrl) {
            modeBeforeFile ||= currentMode();
            selectMode('custom');
            if (remove) remove.checked = false;
        } else if (!file.files.length && modeBeforeFile) {
            if (currentMode() === 'custom') selectMode(modeBeforeFile);
            modeBeforeFile = '';
        }
        updatePreview();
    });
    clearFile.addEventListener('click', () => {
        file.value = '';
        if (currentMode() === 'custom' && modeBeforeFile) selectMode(modeBeforeFile);
        modeBeforeFile = '';
        updateFile();
        updatePreview();
        file.focus();
    });
    remove?.addEventListener('change', () => {
        if (remove.checked && currentMode() === 'custom') selectMode('main');
        if (remove.checked && file.files.length) {
            file.value = '';
            modeBeforeFile = '';
            updateFile();
        }
        updatePreview();
    });
    modes.forEach(input => input.addEventListener('change', updatePreview));
    widths.forEach(input => input.addEventListener('input', updatePreview));
    settings.querySelector('[data-reset-widths]').addEventListener('click', () => {
        widths.forEach(input => { input.value = input.dataset.default; });
        updatePreview();
    });
    updatePreview();
})();
