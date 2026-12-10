(() => {
    const form = document.getElementById('libraryUploadForm');
    const zone = document.getElementById('libraryDrop');
    const input = document.getElementById('fileInput');
    const details = document.getElementById('libraryUploadDetails');
    const selection = document.getElementById('librarySelection');
    const preview = document.getElementById('libraryPreview');
    const status = document.getElementById('libraryFileStatus');
    const error = document.getElementById('libraryUploadError');
    const cancel = document.getElementById('cancelUpload');
    const submit = form.querySelector('[type=submit]');
    const imageExtensions = ['.jpg', '.jpeg', '.png', '.gif', '.webp'];
    let previewUrl = '';

    function showError(message = '') {
        error.hidden = !message;
        error.textContent = message;
    }

    function showSelection() {
        URL.revokeObjectURL(previewUrl);
        preview.removeAttribute('src');
        preview.hidden = true;
        const [file] = input.files;
        details.hidden = selection.hidden = !file;
        status.textContent = file ? file.name : '';
        if (file && imageExtensions.some(ext => file.name.toLowerCase().endsWith(ext))) {
            previewUrl = URL.createObjectURL(file);
            preview.src = previewUrl;
            preview.hidden = false;
        }
    }

    input.addEventListener('change', () => {
        const [file] = input.files;
        const message = file ? window.EoloMediaFiles.validate(file, input.accept) : '';
        if (message) input.value = '';
        showError(message);
        showSelection();
    });

    window.EoloMediaFiles.bindDrop(zone, input, () => {
        showError();
        showSelection();
        document.getElementById('libraryFileAlt').focus();
    }, showError);

    cancel.addEventListener('click', () => {
        form.reset();
        showError();
        showSelection();
        input.focus();
    });
    form.addEventListener('submit', () => {
        submit.disabled = true;
        status.textContent = 'Subiendo ' + input.files[0].name + '…';
    });
    window.addEventListener('pageshow', () => {
        submit.disabled = false;
        showSelection();
    });
    cancel.hidden = false;
    showSelection();
})();
