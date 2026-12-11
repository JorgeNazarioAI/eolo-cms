/* Shared file selection rules for the library and the page editor. */
window.EoloMediaFiles = {
    validate(file, accept) {
        const extension = '.' + file.name.split('.').pop().toLowerCase();
        if (!accept.split(',').includes(extension)) return 'Elige un archivo en uno de los formatos indicados.';
        if (!file.size) return 'El archivo está vacío. Selecciona otro archivo.';
        const image = ['.jpg', '.jpeg', '.png', '.gif', '.webp'].includes(extension);
        const limit = image ? 5 : 100;
        return file.size > limit * 1024 * 1024 ? 'El archivo supera el máximo de ' + limit + ' MB.' : '';
    },

    bindDrop(zone, input, onFile, onError) {
        let depth = 0;
        const isFile = event => event.dataTransfer?.types.includes('Files');
        zone.addEventListener('dragenter', event => {
            if (!isFile(event)) return;
            event.preventDefault();
            depth++;
            zone.classList.add('is-dragging');
        });
        zone.addEventListener('dragover', event => {
            if (!isFile(event)) return;
            event.preventDefault();
            event.dataTransfer.dropEffect = input.disabled ? 'none' : 'copy';
        });
        zone.addEventListener('dragleave', () => {
            depth = Math.max(0, depth - 1);
            if (!depth) zone.classList.remove('is-dragging');
        });
        zone.addEventListener('drop', event => {
            if (!isFile(event)) return;
            event.preventDefault();
            depth = 0;
            zone.classList.remove('is-dragging');
            if (input.disabled) return;
            const files = event.dataTransfer.files;
            if (files.length !== 1) { onError('Arrastra un solo archivo por subida.'); return; }
            const message = this.validate(files[0], input.accept);
            if (message) { onError(message); return; }
            input.files = files;
            onFile();
        });
    }
};
