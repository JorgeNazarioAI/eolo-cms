/* ============================================================================
 * Módulo de Iconografía — banco de iconos + IconPicker reutilizable.
 *
 * Un solo archivo, cargado una vez en el layout admin. Funciona por delegación,
 * así que no importa cuántos IconPicker haya en una página (ni que se inserten
 * después). No hace nada si la página no tiene ni banco ni modal.
 *
 * Powers:
 *   - #iconBank          la página /admin/icons (banco a pantalla completa)
 *   - #iconPickerModal   el modal compartido que abre cualquier campo .icn-field
 *   - .icn-field         el control de selección dentro de formularios
 *
 * El catálogo (icon-catalog.json) se descarga una sola vez, de forma perezosa.
 * ========================================================================= */
(function () {
    'use strict';

    var RENDER_CAP = 300;          // celdas pintadas inicialmente y por cada carga de scroll infinito
    var catalog = null;            // {version, icons:[{n,l,s,c,t}], categories:[]}
    var catalogPromise = null;
    var activeField = null;        // .icn-field que abrió el modal

    // Catálogo custom (iconos de la marca). Se carga perezosamente la 1ª vez
    // que el usuario abre la pestaña "custom". Cacheado en sessionStorage 60s.
    var customCatalog = null;      // {count, items:[{id,slug,label,is_svg,preview_url,…}]}
    var customCatalogPromise = null;
    var customCatalogTS = 0;
    var CUSTOM_TTL_MS = 60 * 1000;

    /* ── Catálogo ──────────────────────────────────────────────────────── */
    function catalogUrl() {
        var el = document.querySelector('[data-catalog-url]');
        return el ? el.getAttribute('data-catalog-url') : '';
    }

    function loadCatalog() {
        if (catalog) return Promise.resolve(catalog);
        if (catalogPromise) return catalogPromise;
        var url = catalogUrl();
        if (!url) return Promise.reject(new Error('catalog url missing'));
        catalogPromise = fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.json();
            })
            .then(function (data) { catalog = data; return catalog; })
            .catch(function (err) { catalogPromise = null; throw err; });
        return catalogPromise;
    }

    /* ── Valor de icono ────────────────────────────────────────────────── */
    // Cadena almacenable de una entrada del catálogo (FA/Lucide).
    function entryValue(e) {
        return e.l === 'fa' ? ('fa:' + e.s + ':' + e.n) : ('lucide:' + e.n);
    }

    var NAME_RE = /^[a-z0-9][a-z0-9-]*$/;

    // Espejo en JS de IconService::parse — sólo para pintar previsualizaciones.
    function parseValue(v) {
        v = (v || '').trim().toLowerCase();
        if (!v) return null;
        if (v.indexOf('fa:') === 0) {
            var p = v.split(':');
            if (p.length !== 3) return null;
            if (['solid', 'regular', 'brands'].indexOf(p[1]) < 0) return null;
            return NAME_RE.test(p[2]) ? { library: 'fa', style: p[1], name: p[2] } : null;
        }
        if (v.indexOf('lucide:') === 0) {
            var n = v.slice(7);
            return NAME_RE.test(n) ? { library: 'lucide', style: '', name: n } : null;
        }
        if (v.indexOf('custom:') === 0) {
            var s = v.slice(7);
            return NAME_RE.test(s) ? { library: 'custom', style: '', name: s } : null;
        }
        if (v.indexOf(':') >= 0) return null;
        return NAME_RE.test(v) ? { library: 'lucide', style: '', name: v } : null;
    }

    // Construye un elemento de previsualización para un valor.
    // Para FA → <i class="fa-..">. Para Lucide → <i data-lucide=..>.
    // Para custom: si el catálogo ya está cargado se devuelve <img>; si no, un
    // placeholder Lucide y se dispara la carga en background.
    function iconEl(value) {
        var p = parseValue(value);
        if (!p) return document.createElement('i');
        if (p.library === 'fa') {
            var fa = document.createElement('i');
            fa.className = 'fa-' + p.style + ' fa-' + p.name;
            fa.setAttribute('aria-hidden', 'true');
            return fa;
        }
        if (p.library === 'lucide') {
            var lu = document.createElement('i');
            lu.setAttribute('data-lucide', p.name);
            return lu;
        }
        // custom
        var entry = customCatalogEntry(p.name);
        if (entry && entry.preview_url) {
            var img = document.createElement('img');
            img.src = entry.preview_url;
            img.alt = entry.label || '';
            img.className = 'icn-custom-img';
            return img;
        }
        // Lazy-load + placeholder. The DOM will be refreshed by callers when the
        // catalog resolves (they invoke syncFieldPreview again on 'change').
        loadCustomCatalog(false).then(function () {
            if (activeField) syncFieldPreview(activeField);
        }, function () { /* swallow */ });
        var ph = document.createElement('i');
        ph.setAttribute('data-lucide', 'image');
        ph.title = 'Cargando icono…';
        return ph;
    }

    /* ── Catálogo custom (iconos de la marca) ──────────────────────────── */
    function customConfig() {
        var el = document.querySelector('[data-custom-url]');
        return el ? {
            listUrl:   el.getAttribute('data-custom-url'),
            uploadUrl: el.getAttribute('data-custom-upload-url'),
            csrf:      el.getAttribute('data-csrf-token') || ''
        } : null;
    }

    function customCatalogEntry(slug) {
        if (!customCatalog || !customCatalog.items) return null;
        for (var i = 0; i < customCatalog.items.length; i++) {
            if (customCatalog.items[i].slug === slug) return customCatalog.items[i];
        }
        return null;
    }

    function loadCustomCatalog(force) {
        var now = Date.now();
        if (!force && customCatalog && (now - customCatalogTS) < CUSTOM_TTL_MS) {
            return Promise.resolve(customCatalog);
        }
        if (!force && customCatalogPromise) return customCatalogPromise;
        var cfg = customConfig();
        if (!cfg || !cfg.listUrl) return Promise.reject(new Error('custom url missing'));

        customCatalogPromise = fetch(cfg.listUrl, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            credentials: 'same-origin'
        })
            .then(function (r) {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.json();
            })
            .then(function (data) {
                customCatalog = data;
                customCatalogTS = Date.now();
                customCatalogPromise = null;
                return customCatalog;
            })
            .catch(function (err) { customCatalogPromise = null; throw err; });
        return customCatalogPromise;
    }

    function filterCustom(items, q) {
        q = (q || '').trim().toLowerCase();
        if (!q) return items;
        return items.filter(function (e) {
            return (e.label || '').toLowerCase().indexOf(q) >= 0
                || (e.slug  || '').toLowerCase().indexOf(q) >= 0;
        });
    }

    // Sin scroll infinito: el catálogo custom está topado server-side por
    // cap_hard (~200 por defecto), muy por debajo de RENDER_CAP — se pinta
    // completo de una vez.
    function renderCustomGrid(gridEl, items, onPick) {
        gridEl.replaceChildren();
        var frag = document.createDocumentFragment();
        items.forEach(function (e) {
            var val = 'custom:' + e.slug;
            var cell = document.createElement('button');
            cell.type = 'button';
            cell.className = 'icn-cell';
            cell.dataset.value = val;
            cell.title = val;

            var img = document.createElement('img');
            img.src = e.preview_url;
            img.alt = e.label || e.slug;
            img.className = 'icn-custom-img';
            cell.appendChild(img);

            var name = document.createElement('span');
            name.className = 'icn-cell-name';
            name.textContent = e.label || e.slug;
            cell.appendChild(name);

            if (!e.is_svg) {
                var badge = document.createElement('span');
                badge.className = 'icn-cell-badge';
                badge.textContent = 'Color ignorado';
                badge.title = 'Los iconos rasterizados (PNG/WebP) no heredan el color de acento.';
                cell.appendChild(badge);
            }

            cell.addEventListener('click', function () { onPick(val, e); });
            frag.appendChild(cell);
        });
        gridEl.appendChild(frag);
        return items.length;
    }

    function refreshLucide() {
        if (window.lucide && typeof window.lucide.createIcons === 'function') {
            window.lucide.createIcons();
        }
    }

    /* ── Filtrado + render del grid ────────────────────────────────────── */
    function filterIcons(lib, cat, q) {
        q = (q || '').trim().toLowerCase();
        return catalog.icons.filter(function (e) {
            if (e.l !== lib) return false;
            if (cat && e.c !== cat) return false;
            if (q && String(e.n).indexOf(q) === -1 && (e.t || '').indexOf(q) === -1) return false;
            return true;
        });
    }

    function buildIconCell(e, onPick) {
        var val = entryValue(e);
        var cell = document.createElement('button');
        cell.type = 'button';
        cell.className = 'icn-cell';
        cell.dataset.value = val;
        cell.title = val;
        cell.appendChild(iconEl(val));
        var name = document.createElement('span');
        name.className = 'icn-cell-name';
        name.textContent = e.n;
        cell.appendChild(name);
        cell.addEventListener('click', function () { onPick(val, e); });
        return cell;
    }

    // Pinta desde cero, hasta `limit` items. Usar en el render inicial y cada
    // vez que cambian tab/categoría/búsqueda.
    function renderGrid(gridEl, items, onPick, limit) {
        gridEl.replaceChildren();
        return appendGridBatch(gridEl, items, onPick, 0, limit);
    }

    // Añade sólo el rango [from, to) sin tocar las celdas ya pintadas —
    // usado por el scroll infinito para no reconstruir todo el grid en
    // cada carga.
    function appendGridBatch(gridEl, items, onPick, from, to) {
        var end = Math.min(to, items.length);
        var frag = document.createDocumentFragment();
        for (var i = from; i < end; i++) {
            frag.appendChild(buildIconCell(items[i], onPick));
        }
        gridEl.appendChild(frag);
        refreshLucide();
        return end;
    }

    /* ── "Browser": cablea una toolbar + grid (banco o modal) ──────────── */
    function createBrowser(root, onPick) {
        var search = root.querySelector('[data-icn-search]');
        var filter = root.querySelector('[data-icn-filter]');
        var grid   = root.querySelector('[data-icn-grid]');
        var count  = root.querySelector('[data-icn-count]');
        var empty  = root.querySelector('[data-icn-empty]');
        var tabs   = root.querySelectorAll('[data-lib]');
        var customCounter = root.querySelector('[data-icn-custom-counter]');
        var customUploadBtn = root.querySelector('[data-icn-custom-upload]');
        var state  = { lib: 'fa', cat: '', q: '', limit: RENDER_CAP };
        var ready  = false;
        var currentItems = [];

        // El modal scrollea dentro de .icn-modal-body (overflow-y:auto); el
        // banco a pantalla completa scrollea la página normal. El root del
        // IntersectionObserver tiene que ser ese contenedor real — con
        // root:null (viewport) el centinela nunca intersecta correctamente
        // si está clippeado dentro de un ancestro con su propio scroll.
        var scrollRootEl = root.querySelector('.icn-modal-body') || null;
        var sentinel = null;
        var sentinelObserver = null;

        function populateCategories() {
            if (!filter || !catalog.categories) return;
            catalog.categories.forEach(function (c) {
                var o = document.createElement('option');
                o.value = c;
                o.textContent = c.charAt(0).toUpperCase() + c.slice(1).replace(/-/g, ' ');
                filter.appendChild(o);
            });
        }

        function resetScroll() {
            // Inside the modal, jump back to the top of the scrollable body.
            // On the full-page bank the page itself scrolls: calling
            // grid.scrollIntoView() there fought the user's scroll position and
            // felt like a jump, so we leave it untouched.
            if (scrollRootEl) scrollRootEl.scrollTop = 0;
        }

        function updateCountText(total, shown) {
            if (!count) return;
            count.textContent = total + ' iconos' +
                (shown < total ? ' · mostrando ' + shown + ' · sigue bajando para ver más' : '');
        }

        function ensureObserver() {
            if (sentinelObserver || typeof IntersectionObserver === 'undefined') return;
            sentinelObserver = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (!entry.isIntersecting) return;
                    sentinelObserver.unobserve(entry.target);
                    loadMore();
                });
            }, { root: scrollRootEl, rootMargin: '200px' });
        }

        function removeSentinel() {
            if (!sentinel) return;
            if (sentinelObserver) sentinelObserver.unobserve(sentinel);
            sentinel.remove();
            sentinel = null;
        }

        // Crea (o quita) el centinela + botón de respaldo "Cargar más" según
        // si aún quedan iconos por pintar. El botón cubre a quienes no
        // disparan el IntersectionObserver de forma fiable (teclado/lectores
        // de pantalla).
        function updateSentinel(total, shown) {
            removeSentinel();
            if (!grid || shown >= total) return;
            ensureObserver();
            sentinel = document.createElement('div');
            sentinel.className = 'icn-sentinel';
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'icn-load-more';
            btn.textContent = 'Cargar más iconos';
            btn.addEventListener('click', function () {
                if (sentinelObserver) sentinelObserver.unobserve(sentinel);
                loadMore();
            });
            sentinel.appendChild(btn);
            grid.insertAdjacentElement('afterend', sentinel);
            if (sentinelObserver) sentinelObserver.observe(sentinel);
        }

        function loadMore() {
            if (state.lib === 'custom' || !currentItems.length) return;
            var prevLimit = state.limit;
            state.limit = Math.min(state.limit + RENDER_CAP, currentItems.length);
            var shown = appendGridBatch(grid, currentItems, onPick, prevLimit, state.limit);
            updateCountText(currentItems.length, shown);
            updateSentinel(currentItems.length, shown);
        }

        function refresh() {
            if (state.lib === 'custom') {
                refreshCustom();
                return;
            }
            if (!ready) return;
            currentItems = filterIcons(state.lib, state.cat, state.q);
            state.limit = RENDER_CAP;
            resetScroll();
            var shown = renderGrid(grid, currentItems, onPick, state.limit);
            updateCountText(currentItems.length, shown);
            if (empty) empty.hidden = currentItems.length > 0;
            updateSentinel(currentItems.length, shown);
        }

        function refreshCustom() {
            removeSentinel(); // sin scroll infinito en la pestaña custom
            loadCustomCatalog(false).then(function (cat) {
                var items = filterCustom(cat.items || [], state.q);
                var shown = renderCustomGrid(grid, items, onPick);
                updateCountText(items.length, shown);
                if (empty) empty.hidden = items.length > 0;
                updateCustomCounter(cat);
                refreshLucide();
            }).catch(function () {
                if (grid) grid.replaceChildren();
                if (empty) {
                    empty.hidden = false;
                    empty.textContent = 'No se pudo cargar los iconos de la marca.';
                }
            });
        }

        function updateCustomCounter(cat) {
            if (!customCounter || !cat) return;
            var c = cat.count || 0;
            var max = cat.cap_hard || 200;
            var warn = cat.cap_warn || 150;
            customCounter.textContent = c + ' / ' + max;
            customCounter.classList.remove('warn', 'full');
            if (c >= max) customCounter.classList.add('full');
            else if (c >= warn) customCounter.classList.add('warn');
        }

        function toggleCustomChrome(show) {
            if (customCounter) customCounter.hidden = !show;
            if (customUploadBtn) customUploadBtn.hidden = !show;
            if (filter) filter.hidden = show;
        }

        if (search) {
            var t;
            search.addEventListener('input', function () {
                clearTimeout(t);
                t = setTimeout(function () { state.q = search.value; refresh(); }, 120);
            });
        }
        if (filter) {
            filter.addEventListener('change', function () { state.cat = filter.value; refresh(); });
        }
        Array.prototype.forEach.call(tabs, function (tab) {
            tab.addEventListener('click', function () {
                Array.prototype.forEach.call(tabs, function (x) { x.classList.remove('active'); });
                tab.classList.add('active');
                state.lib = tab.getAttribute('data-lib');
                toggleCustomChrome(state.lib === 'custom');
                if (filter) {
                    filter.disabled = state.lib !== 'fa';
                    if (state.lib !== 'fa') { filter.value = ''; state.cat = ''; }
                }
                // Reset search when switching tabs — different vocabularies.
                if (search) { search.value = ''; state.q = ''; }
                refresh();
            });
        });

        return {
            start: function () {
                // Load FA/Lucide catalog regardless — the user usually starts there.
                loadCatalog().then(function () {
                    if (!ready) { populateCategories(); ready = true; }
                    refresh();
                }).catch(function () {
                    if (grid) grid.replaceChildren();
                    if (empty) {
                        empty.hidden = false;
                        empty.textContent = 'No se pudo cargar el catálogo de iconos. Recarga la página.';
                    }
                });
            },
            focusSearch: function () { if (search) search.focus(); },
            refresh: refresh,
            refreshCustom: function () {
                customCatalog = null; customCatalogTS = 0;
                refreshCustom();
            }
        };
    }

    /* ── Campo IconPicker (.icn-field) ─────────────────────────────────── */
    // Repinta preview/label/botón-limpiar de un campo según su <input> oculto.
    function syncFieldPreview(field) {
        var input   = field.querySelector('.icn-field-input');
        var preview = field.querySelector('.icn-field-preview');
        var label   = field.querySelector('.icn-field-label');
        var clear   = field.querySelector('.icn-field-clear');
        if (!input) return;
        var value = input.value || '';

        if (preview) {
            preview.replaceChildren();
            if (value) {
                preview.appendChild(iconEl(value));
                preview.classList.remove('is-empty');
            } else {
                preview.classList.add('is-empty');
            }
        }
        if (label) label.textContent = value || 'Elegir icono';
        if (clear) clear.hidden = !value;
        refreshLucide();
    }

    // Fija el valor de un campo. El repintado corre por el listener de 'change',
    // así código externo que sólo haga input.value=… + dispatch('change')
    // (p. ej. el modal de menú) queda igual de sincronizado.
    function setFieldValue(field, value) {
        var input = field.querySelector('.icn-field-input');
        if (!input) return;
        input.value = value || '';
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function initFields() {
        document.addEventListener('change', function (e) {
            var input = e.target;
            if (!input || !input.classList || !input.classList.contains('icn-field-input')) return;
            var field = input.closest('.icn-field');
            if (field) syncFieldPreview(field);
        });
    }

    /* ── Modal de subida (anidado) ─────────────────────────────────────── */
    // Wires the small "Subir nuevo" form embedded next to the picker modal.
    // Returns a hook: open() and an onUploaded callback to refresh the grid.
    function initUploadModal(onUploaded) {
        var modal = document.getElementById('iconCustomUploadModal');
        if (!modal) return { open: function () {} };

        var form  = modal.querySelector('[data-icn-upload-form]');
        var fileInput = form.querySelector('input[name="file"]');
        var labelInput = form.querySelector('input[name="label"]');
        var preview = form.querySelector('[data-icn-upload-preview]');
        var svgOnly = form.querySelector('.icn-upload-svg-only');
        var errorEl = form.querySelector('[data-icn-upload-error]');

        var previewUrl;

        function clearPreview() {
            if (previewUrl) URL.revokeObjectURL(previewUrl);
            previewUrl = null;
            if (preview) { preview.hidden = true; preview.replaceChildren(); }
        }

        function reset() {
            form.reset();
            clearPreview();
            if (svgOnly) svgOnly.hidden = true;
            if (errorEl) { errorEl.hidden = true; errorEl.textContent = ''; }
        }

        modal.addEventListener('close', reset);
        modal.addEventListener('click', function (e) {
            if (e.target === modal || e.target.closest('[data-icn-upload-close]')) modal.close();
        });

        fileInput.addEventListener('change', function () {
            clearPreview();
            var file = fileInput.files[0];
            var isSvg = file && (/svg/i.test(file.type) || /\.svg$/i.test(file.name));
            if (svgOnly) svgOnly.hidden = !isSvg;
            if (!file) return;
            if (labelInput && !labelInput.value) {
                labelInput.value = file.name.replace(/\.[^.]+$/, '');
            }
            if (!preview) return;

            // Keep the SVG in the browser's image context.
            var image = document.createElement('img');
            var source = isSvg && file.type !== 'image/svg+xml'
                ? file.slice(0, file.size, 'image/svg+xml') : file;
            previewUrl = URL.createObjectURL(source);
            image.src = previewUrl;
            image.alt = '';
            image.className = 'icn-upload-img';
            preview.append(image);
            preview.hidden = false;
        });

        if (form) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var cfg = customConfig();
                if (!cfg || !cfg.uploadUrl) return;
                if (errorEl) errorEl.hidden = true;

                var fd = new FormData(form);
                if (cfg.csrf) fd.append('csrf_token', cfg.csrf);

                var submitBtn = form.querySelector('button[type="submit"]');
                if (submitBtn?.disabled) return;
                if (submitBtn) submitBtn.disabled = true;

                fetch(cfg.uploadUrl, {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                })
                    .then(function (r) {
                        return r.json().then(function (body) { return { ok: r.ok, status: r.status, body: body }; });
                    })
                    .then(function (resp) {
                        if (!resp.ok) {
                            if (errorEl) {
                                errorEl.hidden = false;
                                errorEl.textContent = resp.body && resp.body.message ? resp.body.message : 'Error al subir.';
                            }
                            return;
                        }
                        if (modal.open) modal.close();
                        if (typeof onUploaded === 'function') onUploaded(resp.body);
                        modal.dispatchEvent(new CustomEvent('eolo:icon-uploaded'));
                    })
                    .catch(function () {
                        if (errorEl) {
                            errorEl.hidden = false;
                            errorEl.textContent = 'Error de red al subir.';
                        }
                    })
                    .finally(function () {
                        if (submitBtn) submitBtn.disabled = false;
                    });
            });
        }

        return { open: function () {
            if (!modal.open) {
                reset();
                modal.showModal();
                refreshLucide();
            }
        } };
    }

    /* ── Modal ─────────────────────────────────────────────────────────── */
    function initModal() {
        var modal = document.getElementById('iconPickerModal');
        if (!modal) return;

        var browser = createBrowser(modal, function (value) {
            if (activeField) setFieldValue(activeField, value);
            closeModal();
        });

        var uploadModal = initUploadModal(function () {
            // After a successful upload, force-refresh the custom catalog
            // and re-render the grid (the user is presumably on the custom tab).
            browser.refreshCustom();
        });
        var uploadBtn = modal.querySelector('[data-icn-custom-upload]');
        if (uploadBtn) {
            uploadBtn.addEventListener('click', function () { uploadModal.open(); });
        }

        function openModal(field) {
            if (modal.open) return;
            activeField = field;
            modal.showModal();
            browser.start();
            browser.focusSearch();
            refreshLucide();
        }

        function closeModal() {
            activeField = null;
            if (modal.open) modal.close();
        }

        modal.addEventListener('close', function () {
            if (!modal.open) activeField = null;
        });
        modal.addEventListener('click', function (e) {
            if (e.target === modal || e.target.closest('[data-icn-close]')) closeModal();
        });

        // Delegación: cualquier disparador / botón de limpiar, presente o futuro.
        document.addEventListener('click', function (e) {
            var trigger = e.target.closest('[data-icon-picker-open]');
            if (trigger) {
                var field = trigger.closest('.icn-field');
                if (field) openModal(field);
                return;
            }
            var clear = e.target.closest('.icn-field-clear');
            if (clear) {
                var f = clear.closest('.icn-field');
                if (f) setFieldValue(f, '');
            }
        });
    }

    /* ── Banco a pantalla completa ─────────────────────────────────────── */
    function initBank() {
        var bank = document.getElementById('iconBank');
        if (!bank) return;

        var toast = document.createElement('div');
        toast.className = 'icn-toast';
        document.body.appendChild(toast);
        var toastTimer;
        function showToast(msg) {
            toast.textContent = msg;
            toast.classList.add('show');
            clearTimeout(toastTimer);
            toastTimer = setTimeout(function () { toast.classList.remove('show'); }, 1800);
        }

        function copy(value) {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(value)
                    .then(function () { showToast('Copiado: ' + value); })
                    .catch(function () { showToast('Valor: ' + value); });
            } else {
                var ta = document.createElement('textarea');
                ta.value = value;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                try { document.execCommand('copy'); showToast('Copiado: ' + value); }
                catch (err) { showToast('Valor: ' + value); }
                document.body.removeChild(ta);
            }
        }

        var browser = createBrowser(bank, function (value) { copy(value); });
        browser.start();
    }

    /* ── Init ──────────────────────────────────────────────────────────── */
    function init() {
        initFields();
        initModal();
        initBank();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
