(function (editor) {
    'use strict';

    function createMedia({sectionsList = null, urlRoot, mediaUrl}) {
        const mediaModal = document.getElementById('mediaModal');
        const mediaContent = document.getElementById('mediaModalContent');
        const mediaFolders = document.getElementById('mediaModalFolders');
        const mediaStatus = document.getElementById('mediaModalStatus');
        const selectionStatus = document.getElementById('mediaSelectionStatus');
        const breadcrumbs = document.getElementById('mediaBreadcrumbs');
        const applyMedia = document.getElementById('applyMediaSelection');
        const searchForm = document.getElementById('mediaSearchForm');
        const search = document.getElementById('mediaSearch');
        const scope = document.getElementById('mediaSearchScope');
        const more = document.getElementById('mediaLoadMore');
        const retry = document.getElementById('mediaRetry');
        const uploadPanel = document.getElementById('mediaUploadPanel');
        const uploadForm = document.getElementById('mediaUploadForm');
        const uploadFile = document.getElementById('mediaUploadFile');
        const uploadDetails = document.getElementById('mediaUploadDetails');
        const uploadPreview = document.getElementById('mediaUploadPreview');
        const uploadError = document.getElementById('mediaUploadError');
        const uploadStatus = document.getElementById('mediaUploadStatus');
        const closeButton = document.getElementById('closeMediaModalBtn');
        const cancelButton = document.getElementById('cancelMediaSelection');
        let mediaSelection = null;
        let request = null;
        let requestNumber = 0;
        let uploadUrl = '';
        let uploading = false;

        const assetUrl = path => /^https?:|^blob:|^data:/.test(path) ? path : urlRoot + path;
        const itemName = item => item.title || item.url.split('/').pop();
        function button(text, className, action) {
            const el = document.createElement('button');
            el.type = 'button';
            el.className = className;
            el.textContent = text;
            el.addEventListener('click', action);
            return el;
        }

        function initMediaFields(scope) {
            scope.querySelectorAll('select.media-picker').forEach(select => {
                if (select.dataset.pbBound) return;
                select.dataset.pbBound = '1';
                const kind = select.dataset.kind;
                const video = kind === 'video';
                let target = document.getElementById(select.dataset.target);
                const controls = document.createElement('div');
                controls.className = 'pb-media-field';
                const name = document.createElement('span');
                name.className = 'pb-media-field-name';
                const choose = button('', 'btn btn-outline', () => openMediaModal({
                    selectedId: select.value,
                    kind: video ? 'video' : 'image',
                    apply: ([item]) => {
                        if (!select.querySelector('option[value="' + item.id + '"]')) {
                            const option = new Option(itemName(item), item.id);
                            option.dataset.url = item.url;
                            select.add(option);
                        }
                        select.value = String(item.id);
                        select.dispatchEvent(new Event('change', {bubbles: true}));
                    }
                }));
                const remove = button(video ? 'Quitar video' : 'Quitar imagen', 'btn btn-outline', () => {
                    select.value = '';
                    select.dispatchEvent(new Event('change', {bubbles: true}));
                    choose.focus();
                });
                controls.append(name, choose, remove);
                select.after(controls);
                select.hidden = true;
                if (!target) {
                    target = document.createElement('div');
                    target.className = 'pb-media-field-preview';
                    controls.prepend(target);
                }

                function update() {
                    const option = select.selectedOptions[0];
                    const url = select.value && option?.dataset.url;
                    name.textContent = select.value ? option.textContent.trim() : (video ? 'Sin video' : 'Sin imagen');
                    choose.textContent = select.value ? (video ? 'Cambiar video' : 'Cambiar imagen') : (video ? 'Elegir video' : 'Elegir imagen');
                    remove.hidden = !select.value;
                    target.replaceChildren();
                    if (url) {
                        const preview = document.createElement(video ? 'video' : 'img');
                        preview.src = assetUrl(url);
                        preview.className = 'pb-media-field-image';
                        if (video) {
                            preview.muted = preview.playsInline = true;
                            preview.controls = true;
                        } else preview.alt = '';
                        target.append(preview);
                    } else target.textContent = video ? 'Sin video' : 'Sin imagen';
                }
                select.addEventListener('change', update);
                update();
            });

            scope.querySelectorAll('input[type="text"][name*="image"], input[type="text"][name*="bg"], input[type="text"][name*="logo"], input[type="text"][name*="picture"]').forEach(input => {
                if (input.closest('[data-gallery]') || input.dataset.pbBound) return;
                // Color, style and position fields also contain "bg"/"image".
                if (!/\[(?:image|image_url|bg_image|background_image|logo|logo_url|picture|picture_url)\]$/.test(input.name)) return;
                input.dataset.pbBound = '1';
                const choose = button('Elegir imagen', 'btn btn-outline', () => openMediaModal({
                    selectedUrl: input.value.replace(urlRoot, ''),
                    apply: ([item]) => {
                        input.value = item.url;
                        input.dispatchEvent(new Event('input', {bubbles: true}));
                        input.dispatchEvent(new Event('change', {bubbles: true}));
                    }
                }));
                input.after(choose);
            });
        }

        function updateSelection() {
            if (!mediaSelection) return;
            const selected = mediaSelection.items;
            applyMedia.disabled = selected.size === 0 || uploading;
            selectionStatus.textContent = mediaSelection.limit
                ? selected.size + ' de ' + mediaSelection.limit + ' seleccionadas'
                : (selected.size ? itemName([...selected.values()][0]) : (mediaSelection.kind === 'video' ? 'Elige un video y confirma la selección.' : 'Elige una imagen y confirma la selección.'));
            for (const choice of mediaContent.querySelectorAll('[data-media-id]')) {
                choice.setAttribute('aria-pressed', String(selected.has(choice.dataset.mediaId)));
            }
        }

        function renderItem(item) {
            const selection = mediaSelection;
            if (selection.exclude.has(String(item.id)) || mediaContent.querySelector('[data-media-id="' + item.id + '"]')) return;
            const choice = button('', 'pb-media-choice', () => {
                const key = String(item.id);
                if (selection.items.has(key)) selection.items.delete(key);
                else if (!selection.limit) {
                    selection.items.clear();
                    selection.items.set(key, item);
                } else if (selection.items.size < selection.limit) selection.items.set(key, item);
                else {
                    selectionStatus.textContent = 'Puedes elegir hasta ' + selection.limit + ' imágenes.';
                    return;
                }
                updateSelection();
            });
            choice.dataset.mediaId = item.id;
            const label = document.createElement('span');
            label.textContent = itemName(item);
            if (item.mime?.startsWith('image/')) {
                const image = document.createElement('img');
                image.src = assetUrl(item.preview_url || item.url);
                image.alt = '';
                image.loading = 'lazy';
                choice.append(image);
            }
            choice.append(label);
            if (scope.value === 'all' && item.path) {
                const path = document.createElement('small');
                path.textContent = item.path;
                choice.append(path);
            }
            mediaContent.append(choice);
        }

        function navigate(folder) {
            mediaSelection.folder = folder;
            search.value = '';
            scope.value = 'folder';
            uploadForm.reset();
            showUploadFile();
            uploadError.textContent = '';
            uploadStatus.textContent = '';
            loadMedia();
        }

        async function jsonResponse(response) {
            if (response.redirected) throw new Error('La sesión puede haber caducado. Guarda tus cambios y vuelve a iniciar sesión.');
            let data;
            try { data = await response.json(); }
            catch (_) { throw new Error('No se pudo leer la respuesta. Inténtalo de nuevo.'); }
            if (!response.ok || data.status === 'error') throw new Error(data.message || 'No se pudo completar la operación.');
            return data;
        }

        async function loadMedia(append = false) {
            const selection = mediaSelection;
            request?.abort();
            request = new AbortController();
            const number = ++requestNumber;
            const params = new URLSearchParams({
                kind: selection.kind, search: search.value.trim(), scope: scope.value,
                offset: append ? selection.next : 0
            });
            if (selection.folder !== undefined) params.set('folder', selection.folder || 'root');
            else if (selection.selectedId) params.set('selected_id', selection.selectedId);
            else if (selection.selectedUrl) params.set('selected_url', selection.selectedUrl);
            if (!append) {
                mediaContent.replaceChildren();
                mediaFolders.replaceChildren();
            }
            retry.hidden = true;
            more.hidden = true;
            uploadPanel.inert = true;
            mediaContent.setAttribute('aria-busy', 'true');
            mediaStatus.textContent = 'Cargando biblioteca…';
            try {
                const data = await jsonResponse(await fetch(mediaUrl + '?' + params, {
                    signal: request.signal, headers: {'Accept': 'application/json'}
                }));
                if (!mediaModal.open || mediaSelection !== selection || number !== requestNumber) return;
                selection.folder = data.folder_id;
                selection.next = data.next_offset;
                if (!selection.located) {
                    selection.located = true;
                    if (data.selected) selection.items.set(String(data.selected.id), data.selected);
                }
                breadcrumbs.replaceChildren(button('Biblioteca', 'pb-media-crumb', () => navigate(null)));
                for (const crumb of data.trail) {
                    const separator = document.createElement('span');
                    separator.textContent = '›';
                    separator.setAttribute('aria-hidden', 'true');
                    breadcrumbs.append(separator, button(crumb.name, 'pb-media-crumb', () => navigate(crumb.id)));
                }
                breadcrumbs.lastElementChild.setAttribute('aria-current', 'page');
                const path = ['Biblioteca', ...data.trail.map(crumb => crumb.name)].join(' › ');
                document.getElementById('mediaUploadFolder').value = data.folder_id || '';
                document.getElementById('mediaUploadDestination').textContent = path;
                if (!append) for (const folder of data.folders) {
                    const folderButton = button('▸ ' + folder.name, 'pb-media-folder', () => navigate(folder.id));
                    mediaFolders.append(folderButton);
                }
                // Show the current asset first, including when it is beyond the first page.
                if (!append && !search.value && scope.value === 'folder') {
                    for (const item of selection.items.values()) {
                        if (item.folder_id === data.folder_id) renderItem(item);
                    }
                }
                for (const item of data.items) renderItem(item);
                more.hidden = data.next_offset === null;
                mediaStatus.textContent = mediaContent.children.length
                    ? mediaContent.children.length + ' archivos disponibles.'
                    : (search.value ? 'No hay resultados. Prueba otro nombre o busca en toda la biblioteca.'
                        : (selection.kind === 'video' ? 'Esta carpeta no tiene videos disponibles.' : 'Esta carpeta no tiene imágenes disponibles. Abre una subcarpeta o sube una imagen.'));
                updateSelection();
                uploadPanel.inert = false;
            } catch (error) {
                if (error.name === 'AbortError' || number !== requestNumber) return;
                mediaStatus.textContent = error.message;
                retry.hidden = false;
            } finally {
                if (number === requestNumber) mediaContent.setAttribute('aria-busy', 'false');
            }
        }

        function openMediaModal({apply, limit = 0, kind = 'image', exclude = new Set(), selectedId = '', selectedUrl = ''}) {
            if (mediaModal.open || typeof mediaModal.showModal !== 'function') return;
            mediaModal.returnValue = '';
            mediaSelection = {apply, limit, kind, exclude, selectedId, selectedUrl, items: new Map(), opener: document.activeElement};
            search.value = '';
            search.placeholder = kind === 'video' ? 'Nombre del video' : 'Nombre de la imagen';
            scope.value = 'folder';
            uploadPanel.hidden = kind === 'video';
            uploadPanel.open = false;
            uploadForm.reset();
            showUploadFile();
            uploadError.textContent = '';
            uploadStatus.textContent = '';
            applyMedia.textContent = limit ? 'Añadir selección' : (kind === 'video' ? 'Usar video' : 'Usar imagen');
            updateSelection();
            mediaModal.showModal();
            loadMedia();
        }

        function closeMedia() { if (!uploading) mediaModal.close(); }
        closeButton.addEventListener('click', closeMedia);
        cancelButton.form.addEventListener('submit', event => { if (uploading) event.preventDefault(); });
        mediaModal.addEventListener('cancel', event => { if (uploading) event.preventDefault(); });
        mediaModal.addEventListener('close', () => {
            request?.abort();
            requestNumber++;
            const selection = mediaSelection;
            mediaSelection = null;
            if (selection?.opener?.isConnected) selection.opener.focus({preventScroll: true});
            if (selection && mediaModal.returnValue === 'apply') selection.apply([...selection.items.values()]);
        });
        applyMedia.addEventListener('click', () => {
            if (!mediaSelection?.items.size || uploading) return;
            mediaModal.close('apply');
        });
        searchForm.addEventListener('submit', event => { event.preventDefault(); loadMedia(); });
        scope.addEventListener('change', () => loadMedia());
        search.addEventListener('search', () => { if (!search.value) loadMedia(); });
        more.addEventListener('click', () => loadMedia(true));
        retry.addEventListener('click', () => loadMedia());

        function showUploadFile() {
            URL.revokeObjectURL(uploadUrl);
            uploadPreview.removeAttribute('src');
            const file = uploadFile.files[0];
            uploadDetails.hidden = !file;
            uploadPreview.hidden = !file;
            document.getElementById('mediaUploadFilename').textContent = file ? file.name : '';
            if (file) {
                uploadUrl = URL.createObjectURL(file);
                uploadPreview.src = uploadUrl;
            }
        }
        uploadFile.addEventListener('change', () => {
            const file = uploadFile.files[0];
            const message = file ? window.EoloMediaFiles.validate(file, uploadFile.accept) : '';
            if (message) uploadFile.value = '';
            uploadError.textContent = message;
            showUploadFile();
        });
        window.EoloMediaFiles.bindDrop(document.getElementById('mediaDropZone'), uploadFile, () => {
            uploadError.textContent = '';
            showUploadFile();
            document.getElementById('mediaUploadAlt').focus();
        }, message => { uploadError.textContent = message; });

        uploadForm.addEventListener('submit', async event => {
            event.preventDefault();
            if (uploading) return;
            const selection = mediaSelection;
            if (selection.limit && selection.items.size >= selection.limit) {
                uploadError.textContent = 'Quita una imagen de la selección antes de subir y añadir otra.';
                return;
            }
            const payload = new FormData(uploadForm);
            uploading = true;
            uploadStatus.textContent = 'Subiendo imagen…';
            uploadError.textContent = '';
            // Keep destination and editor selection stable during the request.
            closeButton.disabled = cancelButton.disabled = true;
            searchForm.inert = breadcrumbs.inert = true;
            uploadPanel.querySelectorAll('input, button').forEach(el => { el.disabled = true; });
            more.disabled = true;
            updateSelection();
            try {
                const data = await jsonResponse(await fetch(uploadForm.action, {
                    method: 'POST', body: payload, headers: {'Accept': 'application/json'}
                }));
                selection.folder = data.item.folder_id;
                if (!selection.limit) selection.items.clear();
                selection.items.set(String(data.item.id), data.item);
                selection.located = true;
                search.value = '';
                scope.value = 'folder';
                uploadForm.reset();
                showUploadFile();
                await loadMedia();
                uploadStatus.textContent = 'Imagen subida y seleccionada. Confirma para usarla en la sección.';
            } catch (error) {
                uploadError.textContent = error.message;
                uploadStatus.textContent = '';
            } finally {
                uploading = false;
                closeButton.disabled = cancelButton.disabled = more.disabled = false;
                searchForm.inert = breadcrumbs.inert = false;
                uploadPanel.querySelectorAll('input, button').forEach(el => { el.disabled = false; });
                updateSelection();
            }
        });

        function updateGallery(gallery) {
            const count = gallery.querySelector('[data-gallery-items]').children.length;
            const limit = Number(gallery.dataset.galleryLimit);
            gallery.querySelector('[data-gallery-empty]').hidden = count !== 0;
            gallery.querySelector('[data-gallery-count]').textContent = count + ' de ' + limit + ' elementos';
            gallery.querySelectorAll('[data-gallery-add], [data-gallery-add-empty]').forEach(button => { button.disabled = count >= limit; });
            gallery.dispatchEvent(new Event('change', {bubbles: true}));
        }

        function setGalleryImage(row, item) {
            row.querySelector('[data-gallery-id]').value = item.id;
            const image = row.querySelector('.pb-gallery-thumb');
            image.src = urlRoot + item.url;
            image.hidden = false;
            row.querySelector('[data-gallery-no-image]').hidden = true;
            row.querySelector('[data-gallery-replace]').textContent = 'Cambiar imagen';
        }

        function appendGalleryItem(gallery, item) {
            const row = gallery.querySelector('template').content.firstElementChild.cloneNode(true);
            const index = Number(gallery.dataset.galleryNext);
            gallery.dataset.galleryNext = index + 1;
            for (const attr of ['name', 'id', 'for']) {
                row.querySelectorAll('[' + attr + ']').forEach(el => {
                    el.setAttribute(attr, el.getAttribute(attr).replace('__INDEX__', index));
                });
            }
            if (item) setGalleryImage(row, item);
            gallery.querySelector('[data-gallery-items]').append(row);
            return row;
        }

        sectionsList?.addEventListener('click', event => {
            const button = event.target.closest('button');
            const gallery = button?.closest('[data-gallery]');
            if (!gallery) return;
            const row = button.closest('.pb-gallery-item');
            if (button.hasAttribute('data-gallery-remove')) {
                const next = row.nextElementSibling || row.previousElementSibling;
                row.remove();
                updateGallery(gallery);
                (next?.querySelector('[data-gallery-remove]') || gallery.querySelector('[data-gallery-add]')).focus();
            } else if (button.hasAttribute('data-gallery-replace')) {
                openMediaModal({selectedId: row.querySelector('[data-gallery-id]').value, apply: ([item]) => {
                    setGalleryImage(row, item);
                    updateGallery(gallery);
                }});
            } else if (button.hasAttribute('data-gallery-add-empty')) {
                const added = appendGalleryItem(gallery);
                updateGallery(gallery);
                added.querySelector('input[type="text"]').focus();
            } else if (button.hasAttribute('data-gallery-add')) {
                const ids = Array.from(gallery.querySelectorAll('[data-gallery-items] [data-gallery-id]'), input => input.value);
                openMediaModal({
                    limit: Number(gallery.dataset.galleryLimit) - ids.length,
                    exclude: new Set(ids),
                    apply: items => {
                        const added = items.map(item => appendGalleryItem(gallery, item));
                        updateGallery(gallery);
                        added[0]?.querySelector('input[type="text"], textarea')?.focus();
                    }
                });
            }
        });

        return {initMediaFields, openMediaModal, assetUrl};
    }

    editor.createMedia = createMedia;
    window.EoloMediaPicker = {create: createMedia};
})(window.EoloPageEditor ||= {});
