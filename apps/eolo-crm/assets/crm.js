/* Eolo Leads — Kanban: drag & drop nativo + modal de detalle. */
(function () {
    'use strict';

    // Works on both the Kanban board and the table view. The board drives
    // drag&drop; the modal/detail logic runs wherever a [data-id]/[data-lead-id]
    // element exists. URLs + CSRF come from the board or, on the table page,
    // from the modal element.
    var board   = document.querySelector('.crm-board');
    var modalEl = document.getElementById('crmModal');
    var dataEl  = board || modalEl;
    if (!dataEl) return;

    var UPDATE_URL = board ? board.dataset.updateUrl : null;
    var LEAD_URL   = dataEl.dataset.leadUrl; // .../lead  -> + /:id
    var CSRF       = dataEl.dataset.csrf;

    /* fetch helper: siempre envía el token CSRF en cabecera (rutas admin lo exigen). */
    function postJSON(url, payload) {
        return fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': CSRF,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(payload || {})
        }).then(function (r) { return r.json().catch(function () { return { status: 'error' }; }); });
    }

    /* ── Drag & Drop (solo en la vista Kanban) ────────────────────────── */
    var dragged = null;

    if (board) {
    board.addEventListener('dragstart', function (e) {
        var card = e.target.closest('.crm-card');
        if (!card) return;
        dragged = card;
        card.classList.add('is-dragging');
        e.dataTransfer.effectAllowed = 'move';
    });

    board.addEventListener('dragend', function () {
        if (dragged) dragged.classList.remove('is-dragging');
        dragged = null;
        document.querySelectorAll('.crm-col__body.is-dragover')
            .forEach(function (z) { z.classList.remove('is-dragover'); });
    });

    board.addEventListener('dragover', function (e) {
        var zone = e.target.closest('[data-dropzone]');
        if (!zone || !dragged) return;
        e.preventDefault();
        zone.classList.add('is-dragover');

        // Inserta visualmente la tarjeta en la posición bajo el cursor.
        var after = cardAfter(zone, e.clientY);
        if (after == null) zone.appendChild(dragged);
        else zone.insertBefore(dragged, after);
    });

    board.addEventListener('dragleave', function (e) {
        var zone = e.target.closest('[data-dropzone]');
        if (zone && !zone.contains(e.relatedTarget)) zone.classList.remove('is-dragover');
    });

    board.addEventListener('drop', function (e) {
        var zone = e.target.closest('[data-dropzone]');
        if (!zone || !dragged) return;
        e.preventDefault();
        zone.classList.remove('is-dragover');

        var col    = zone.closest('.crm-col');
        var status = col.dataset.status;
        var leadId = parseInt(dragged.dataset.id, 10);
        var orderedIds = Array.prototype.map.call(
            zone.querySelectorAll('.crm-card'),
            function (c) { return parseInt(c.dataset.id, 10); }
        );

        refreshCounts();
        updateEmptyStates();

        postJSON(UPDATE_URL, { leadId: leadId, status: status, orderedIds: orderedIds })
            .then(function (res) {
                if (!res || res.status !== 'ok') {
                    alert('No se pudo guardar el cambio. Recarga la página.');
                }
            });
    });
    } // end if (board)

    function cardAfter(zone, y) {
        var cards = Array.prototype.slice.call(
            zone.querySelectorAll('.crm-card:not(.is-dragging)')
        );
        return cards.reduce(function (closest, card) {
            var box = card.getBoundingClientRect();
            var offset = y - box.top - box.height / 2;
            if (offset < 0 && offset > closest.offset) return { offset: offset, el: card };
            return closest;
        }, { offset: -Infinity, el: null }).el;
    }

    function refreshCounts() {
        document.querySelectorAll('.crm-col').forEach(function (col) {
            var n = col.querySelectorAll('.crm-card').length;
            var badge = col.querySelector('.crm-col__count');
            if (badge) badge.textContent = n;
        });
    }

    /* Muestra "Sin leads" en columnas vacías y lo quita en las que tienen tarjetas. */
    function updateEmptyStates() {
        document.querySelectorAll('.crm-col__body').forEach(function (zone) {
            var hasCards = zone.querySelector('.crm-card');
            var empty = zone.querySelector('[data-empty]');
            if (hasCards && empty) {
                empty.remove();
            } else if (!hasCards && !empty) {
                var ph = document.createElement('div');
                ph.className = 'crm-col__empty';
                ph.setAttribute('data-empty', '');
                ph.textContent = 'Sin leads';
                zone.appendChild(ph);
            }
        });
    }

    /* ── Drawer de detalle (Kanban y tabla) ────────────────────────────── */
    var modal = modalEl;
    var modalBody = document.getElementById('crmModalBody');

    // Abre el detalle desde una tarjeta del Kanban o una fila de la tabla.
    document.addEventListener('click', function (e) {
        var el = e.target.closest('.crm-card, .crm-row');
        // Prevent opening if the click originated on a link inside the card
        if (e.target.closest('a') && e.target.closest('.crm-card')) return;
        if (!el || !el.dataset.id) return;
        openLead(parseInt(el.dataset.id, 10));
    });

    modal.addEventListener('click', function (e) {
        if (e.target.closest('[data-close]')) closeModal();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !modal.hidden) closeModal();
    });

    function openLead(id) {
        modal.hidden = false;
        modal.offsetHeight; // Force reflow
        modal.classList.add('is-open');
        modalBody.innerHTML = '<div class="crm-drawer__loading">Cargando…</div>';

        fetch(LEAD_URL + '/' + id, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res || res.status !== 'ok') {
                    modalBody.innerHTML = '<div class="crm-drawer__loading">No se pudo cargar el lead.</div>';
                    return;
                }
                renderLead(res);
            })
            .catch(function () {
                modalBody.innerHTML = '<div class="crm-drawer__loading">Error de red.</div>';
            });
    }

    function closeModal() {
        modal.classList.remove('is-open');
        setTimeout(function () {
            if (!modal.classList.contains('is-open')) {
                modal.hidden = true;
                modalBody.innerHTML = '';
            }
        }, 300);
    }

    function esc(s) {
        var d = document.createElement('div');
        d.textContent = s == null ? '' : String(s);
        return d.innerHTML;
    }

    function jsInitials(name) {
        var p = String(name || '?').trim().split(/\s+/);
        return ((p.length > 1 ? (p[0][0] + p[1][0]) : String(name || '?').slice(0, 2))).toUpperCase();
    }

    function renderLead(res) {
        var lead = res.lead;
        var html = '';

        // Datos básicos editables (Fase 5).
        var statuses = res.statuses || [];
        var cur = res.currency || { symbol: '€' };

        // Cabecera premium: avatar + título + estado + valor.
        var sMeta = statuses.filter(function (s) { return s.key === lead.status; })[0] || { label: lead.status, color: '#94a3b8' };
        html += '<div class="crm-md-head" style="--c:' + esc(sMeta.color) + ';">' +
                '<span class="crm-md-avatar">' + esc(jsInitials(lead.client_name || lead.title)) + '</span>' +
                '<div class="crm-md-head__info">' +
                    '<div class="crm-md-title">' + esc(lead.title) + '</div>' +
                    (lead.client_name ? '<div class="crm-md-sub">' + esc(lead.client_name) + '</div>' : '') +
                '</div>' +
                '<span class="crm-md-status">' + esc(sMeta.label) + '</span>' +
                '</div>';

        var statusOpts = statuses.map(function (s) {
            return '<option value="' + esc(s.key) + '"' + (s.key === lead.status ? ' selected' : '') + '>' + esc(s.label) + '</option>';
        }).join('');
        html += '<form class="crm-edit-form" id="crmEditForm">' +
                '<div class="crm-cf-row"><label>Título</label><input type="text" data-edit="title" value="' + esc(lead.title) + '"></div>' +
                '<div class="crm-edit-grid">' +
                    '<div class="crm-cf-row"><label>Estado</label><select data-edit="status">' + statusOpts + '</select></div>' +
                    '<div class="crm-cf-row"><label>Valor (' + esc(cur.symbol) + ')</label><input type="number" step="0.01" data-edit="value" value="' + esc(lead.value) + '"></div>' +
                '</div>' +
                '<div class="crm-cf-row"><label>Nombre</label><input type="text" data-edit="client_name" value="' + esc(lead.client_name) + '"></div>' +
                '<div class="crm-edit-grid">' +
                    '<div class="crm-cf-row"><label>Email</label><input type="email" data-edit="client_email" value="' + esc(lead.client_email) + '"></div>' +
                    '<div class="crm-cf-row"><label>Teléfono</label><input type="text" data-edit="client_phone" value="' + esc(lead.client_phone) + '"></div>' +
                '</div>' +
                '<button type="submit" class="btn btn-primary" style="align-self:flex-end;padding:8px 16px;">Guardar cambios</button>' +
                '</form>';

        // Campos personalizados (editables).
        var cfs = res.custom_fields || [];
        if (cfs.length) {
            html += '<div class="crm-detail__section-title">Campos personalizados</div>';
            html += '<form class="crm-cf-form" id="crmCfForm">';
            cfs.forEach(function (f) { html += cfInput(f); });
            html += '<button type="submit" class="btn btn-primary" style="align-self:flex-end;padding:8px 16px;">Guardar campos</button>';
            html += '</form>';
        }

        // Respuestas del formulario original.
        if (res.submission) {
            html += '<div class="crm-detail__section-title">Formulario original</div>';
            Object.keys(res.submission).forEach(function (k) {
                html += row(k, res.submission[k]);
            });
        }

        // Timeline de notas.
        html += '<div class="crm-detail__section-title">Seguimiento</div>';
        html += '<ul class="crm-timeline" id="crmTimeline">';
        (res.notes || []).forEach(function (n) { html += noteItem(n); });
        html += '</ul>';

        // Form de nueva nota.
        html += '<form class="crm-note-form" id="crmNoteForm">' +
                '<textarea placeholder="Registrar una llamada, correo o comentario…" required></textarea>' +
                '<button type="submit" class="btn btn-primary" style="align-self:flex-end;padding:8px 16px;">Guardar nota</button>' +
                '</form>';

        modalBody.innerHTML = html;
        if (window.lucide) lucide.createIcons();

        var form = document.getElementById('crmNoteForm');
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var ta = form.querySelector('textarea');
            var text = ta.value.trim();
            if (!text) return;
            postJSON(LEAD_URL + '/' + lead.id + '/note', { note: text }).then(function (r) {
                if (r && r.status === 'ok') {
                    var tl = document.getElementById('crmTimeline');
                    tl.insertAdjacentHTML('afterbegin', noteItem(r.note));
                    ta.value = '';
                    if (window.lucide) lucide.createIcons();
                } else {
                    alert('No se pudo guardar la nota.');
                }
            });
        });

        // Guardado de datos básicos (Fase 5).
        var editForm = document.getElementById('crmEditForm');
        if (editForm) {
            editForm.addEventListener('submit', function (e) {
                e.preventDefault();
                var payload = {};
                editForm.querySelectorAll('[data-edit]').forEach(function (el) {
                    payload[el.getAttribute('data-edit')] = el.value;
                });
                var btn = editForm.querySelector('button[type="submit"]');
                btn.disabled = true;
                postJSON(LEAD_URL + '/' + lead.id + '/update-value', payload).then(function (r) {
                    if (r && r.status === 'ok') {
                        // Estado/valor/título afectan a las vistas: recargar para reflejarlo.
                        window.location.reload();
                    } else {
                        btn.disabled = false;
                        alert('No se pudieron guardar los cambios.');
                    }
                });
            });
        }

        // Guardado de campos personalizados.
        var cfForm = document.getElementById('crmCfForm');
        if (cfForm) {
            cfForm.addEventListener('submit', function (e) {
                e.preventDefault();
                var map = {};
                cfForm.querySelectorAll('[data-field-id]').forEach(function (el) {
                    var id = el.getAttribute('data-field-id');
                    map[id] = (el.type === 'checkbox') ? (el.checked ? '1' : '') : el.value;
                });
                postJSON(LEAD_URL + '/' + lead.id + '/update-value', { custom: map }).then(function (r) {
                    var btn = cfForm.querySelector('button[type="submit"]');
                    if (r && r.status === 'ok') {
                        btn.textContent = 'Guardado ✓';
                        setTimeout(function () { btn.textContent = 'Guardar campos'; }, 1800);
                    } else {
                        alert('No se pudieron guardar los campos.');
                    }
                });
            });
        }
    }

    /* Construye el input de un campo personalizado según su tipo. */
    function cfInput(f) {
        var id = 'cf_' + f.id;
        var attr = 'data-field-id="' + f.id + '" id="' + id + '"';
        var val = f.value == null ? '' : String(f.value);
        var html = '<div class="crm-cf-row"><label for="' + id + '">' + esc(f.label) + '</label>';
        if (f.type === 'textarea') {
            html += '<textarea ' + attr + '>' + esc(val) + '</textarea>';
        } else if (f.type === 'select') {
            var opts = (f.options || '').split('\n');
            html += '<select ' + attr + '><option value="">—</option>';
            opts.forEach(function (o) {
                o = o.trim();
                if (!o) return;
                html += '<option value="' + esc(o) + '"' + (o === val ? ' selected' : '') + '>' + esc(o) + '</option>';
            });
            html += '</select>';
        } else if (f.type === 'checkbox') {
            html += '<input type="checkbox" ' + attr + ' value="1"' + (val === '1' ? ' checked' : '') + '>';
        } else {
            var t = (f.type === 'number' || f.type === 'date') ? f.type : 'text';
            html += '<input type="' + t + '" ' + attr + ' value="' + esc(val) + '">';
        }
        return html + '</div>';
    }

    function row(label, value) {
        if (value == null || value === '') return '';
        return '<div class="crm-detail__row"><strong>' + esc(label) + '</strong><span>' + esc(value) + '</span></div>';
    }

    function noteItem(n) {
        var noteLower = (n.note || '').toLowerCase();
        var icon = 'file-text';
        if (noteLower.indexOf('llam') !== -1 || noteLower.indexOf('tel') !== -1) {
            icon = 'phone';
        } else if (noteLower.indexOf('corr') !== -1 || noteLower.indexOf('mail') !== -1 || noteLower.indexOf('email') !== -1) {
            icon = 'mail';
        }
        var meta = (n.author_name ? esc(n.author_name) + ' · ' : '') + esc(n.created_at || '');
        return '<li class="crm-timeline__item">' + esc(n.note) +
               '<div class="crm-timeline__meta">' +
                   '<span><i data-lucide="' + icon + '" style="width: 12px; height: 12px; vertical-align: middle; margin-right: 4px; display: inline-block;"></i>' + meta + '</span>' +
               '</div></li>';
    }

    /* ── Formulario de Creación Manual de Lead ──────────────────────────── */
    function openCreateForm() {
        modal.hidden = false;
        modal.offsetHeight; // Force reflow
        modal.classList.add('is-open');

        var curSymbol = '€'; // Default currency symbol
        var html = '<div class="crm-md-head" style="--c:#3b82f6;">' +
                   '<span class="crm-md-avatar"><i data-lucide="plus-circle"></i></span>' +
                   '<div class="crm-md-head__info">' +
                       '<div class="crm-md-title">Crear Nuevo Lead</div>' +
                       '<div class="crm-md-sub">Ingresa los datos manualmente</div>' +
                   '</div>' +
                   '</div>';

        html += '<form class="crm-edit-form" id="crmCreateForm">' +
                '<div class="crm-cf-row"><label>Título del Lead *</label><input type="text" name="title" required placeholder="Ej: Consulta de servicios"></div>' +
                '<div class="crm-edit-grid">' +
                    '<div class="crm-cf-row"><label>Estado</label><select name="status">' +
                        '<option value="new">Nuevo</option>' +
                        '<option value="contacted">Contactado</option>' +
                        '<option value="in_progress">En proceso</option>' +
                        '<option value="won">Ganado</option>' +
                        '<option value="lost">Perdido</option>' +
                    '</select></div>' +
                    '<div class="crm-cf-row"><label>Valor (' + curSymbol + ')</label><input type="number" step="0.01" name="value" value="0.00"></div>' +
                '</div>' +
                '<div class="crm-cf-row"><label>Nombre del Cliente</label><input type="text" name="client_name"></div>' +
                '<div class="crm-edit-grid">' +
                    '<div class="crm-cf-row"><label>Email</label><input type="email" name="client_email"></div>' +
                    '<div class="crm-cf-row"><label>Teléfono</label><input type="text" name="client_phone"></div>' +
                '</div>' +
                '<button type="submit" class="btn btn-primary" style="align-self:flex-end;padding:8px 16px;margin-top:14px;">Crear Prospecto</button>' +
                '</form>';

        modalBody.innerHTML = html;
        if (window.lucide) lucide.createIcons();

        // Handle submission of manual creation form
        var form = document.getElementById('crmCreateForm');
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var payload = {};
            form.querySelectorAll('input, select').forEach(function (el) {
                if (el.name) payload[el.name] = el.value;
            });
            var btn = form.querySelector('button[type="submit"]');
            btn.disabled = true;

            postJSON(LEAD_URL + '/create', payload).then(function (r) {
                if (r && r.status === 'ok') {
                    window.location.reload();
                } else {
                    btn.disabled = false;
                    alert('No se pudo crear el lead: ' + (r.message || 'Error desconocido'));
                }
            });
        });
    }

    var btnCreate = document.getElementById('btnCreateLead');
    if (btnCreate) {
        btnCreate.addEventListener('click', openCreateForm);
    }
})();
