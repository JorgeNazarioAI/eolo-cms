(() => {
    async function rasterFormat(file) {
        const b = new Uint8Array(await file.slice(0, 12).arrayBuffer());
        const tag = String.fromCharCode(...b);
        if (tag.startsWith('\x89PNG\r\n\x1a\n')) return 'png';
        if (tag.startsWith('\xff\xd8\xff')) return 'jpg';
        if (tag.startsWith('RIFF') && tag.slice(8) === 'WEBP') return 'webp';
        if (tag.startsWith('\0\0\x01\0')) return 'ico';
        return '';
    }

    function transparentMargin(img) {
        const canvas = document.createElement('canvas');
        canvas.width = canvas.height = 64;
        const context = canvas.getContext('2d', {willReadFrequently: true});
        context.drawImage(img, 0, 0, 64, 64);
        const pixels = context.getImageData(0, 0, 64, 64).data;
        let left = 64, top = 64, right = -1, bottom = -1;
        for (let y = 0; y < 64; y++) {
            for (let x = 0; x < 64; x++) {
                if (pixels[(64 * y + x) * 4 + 3] < 24) continue;
                left = Math.min(left, x);
                right = Math.max(right, x);
                top = Math.min(top, y);
                bottom = Math.max(bottom, y);
            }
        }
        return right - left < 40 || bottom - top < 40;
    }

    for (const card of document.querySelectorAll('.brand-image[data-field]')) {
        const input = card.querySelector('[type=file]');
        const deletion = card.querySelector('[name^=delete_]');
        const status = card.querySelector('[data-status]');
        const error = card.querySelector('[data-error]');
        const tip = card.querySelector('[data-tip]');
        const preview = card.querySelector('[data-preview]');
        const images = preview.querySelectorAll('img');
        const remove = card.querySelector('[data-remove]');
        const restore = card.querySelector('[data-restore]');
        const original = card.dataset.original;
        const icon = card.dataset.field === 'favicon';
        let version = 0;
        let objectUrl = '';

        function display(src) {
            for (const img of images) {
                if (src) img.src = src;
                else img.removeAttribute('src');
            }
            card.dataset.selection = src;
            document.dispatchEvent(new Event('brand-image-selection'));
            preview.hidden = !src;
            remove.hidden = !src;
        }

        function reset(src) {
            version++;
            input.value = '';
            input.setCustomValidity('');
            input.removeAttribute('aria-invalid');
            error.textContent = status.textContent = tip.textContent = '';
            deletion.value = original && !src ? '1' : '0';
            restore.hidden = src === original;
            if (deletion.value === '1' && card.dataset.field.endsWith('_mobile')) {
                status.textContent = 'Retirada pendiente. Se usará el logo ' + (card.dataset.field.includes('_dark') ? 'principal' : 'alternativo') + ' habitual.';
            }
            display(src);
            URL.revokeObjectURL(objectUrl);
            objectUrl = '';
        }
        remove.onclick = () => reset('');
        restore.onclick = () => reset(original);
        input.addEventListener('invalid', () => document.querySelector('[data-tab="logos"]')?.click());

        input.onchange = async () => {
            const file = input.files[0];
            if (!file) { reset(original); return; }
            const revision = ++version;
            display(original);
            URL.revokeObjectURL(objectUrl);
            deletion.value = '0';
            restore.hidden = false;
            input.setCustomValidity('Espera a que termine la lectura.');
            error.textContent = tip.textContent = '';
            status.textContent = 'Leyendo imagen…';
            try {
                const ext = file.name.split('.').pop().toLowerCase();
                if (!input.accept.split(',').includes('.' + ext)) throw Error('Elige uno de los formatos indicados.');
                if (file.size > Number(card.dataset.max) * 1048576) throw Error('Reduce el archivo a ' + card.dataset.max + ' MB o menos.');
                let box;
                if (ext === 'svg') {
                    const doc = new DOMParser().parseFromString(await file.text(), 'image/svg+xml');
                    if (doc.documentElement.localName !== 'svg') throw Error('Exporta de nuevo la imagen como SVG.');
                    const raw = doc.documentElement.getAttribute('viewBox');
                    if (raw) box = raw.trim().split(/[\s,]+/).map(Number);
                } else if (await rasterFormat(file) !== (ext === 'jpeg' ? 'jpg' : ext)) {
                    throw Error('El contenido no coincide con el formato. Exporta de nuevo la imagen.');
                }
                if (revision !== version) return;
                // Some file pickers omit the SVG MIME type, even for valid SVG documents.
                const source = ext === 'svg' ? file.slice(0, file.size, 'image/svg+xml') : file;
                objectUrl = URL.createObjectURL(source);
                const img = new Image();
                img.src = objectUrl;
                await img.decode();
                if (revision !== version) return;
                const w = img.naturalWidth, h = img.naturalHeight;
                if (icon && (box ? box[2] !== box[3] : w !== h)) throw Error('Exporta el favicon en un lienzo cuadrado.');
                if (ext !== 'svg' && w * h > 16000000) throw Error('Reduce la resolución a 16 megapíxeles o menos.');
                display(objectUrl);
                const details = [ext.toUpperCase(), (file.size / 1024).toLocaleString('es', {maximumFractionDigits: 1}) + ' KB', w + '×' + h + ' px'];
                if (box) details.push('Área de dibujo ' + box[2] + ' × ' + box[3]);
                const tips = [];
                if (file.size > Number(card.dataset.targetKb) * 1024) tips.push('Comprime el archivo para que cargue más rápido.');
                if (!icon) {
                    const frames = Array.from(images, sample => sample.getBoundingClientRect());
                    const scales = frames.map(frame => Math.min(frame.width / w, frame.height / h));
                    if (ext !== 'svg' && scales.some(scale => scale > 0.5)) tips.push('Exporta una versión con más píxeles para pantallas de alta densidad.');
                    if (scales.some(scale => scale * Math.min(w, h) < 16)) tips.push('La marca se verá pequeña. Prueba una variante más compacta.');
                    if (transparentMargin(img)) tips.push('Recorta el margen transparente para aprovechar el espacio.');
                }
                status.textContent = 'Selección pendiente: ' + file.name + ' · ' + details.join(' · ');
                tip.textContent = tips.length ? 'Sugerencia: ' + tips.join(' ') : '';
                input.setCustomValidity('');
                input.removeAttribute('aria-invalid');
            } catch (reason) {
                if (revision !== version) return;
                const message = reason instanceof DOMException ? 'No se pudo leer la imagen. Vuelve a exportarla.' : reason.message;
                error.textContent = message;
                input.setCustomValidity(message);
                input.setAttribute('aria-invalid', 'true');
                status.textContent = '';
                display(original);
            }
        };
    }
})();
