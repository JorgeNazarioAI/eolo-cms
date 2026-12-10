/**
 * Eolo Admin — vanilla sortable helper.
 *
 * No external dependency. Covers the three modalities the admin needs:
 *   - mouse drag (HTML5 drag&drop API)
 *   - touch / pointer drag (manual position tracking)
 *   - keyboard reorder (focused row + Alt+ArrowUp/Down to move)
 *
 * Usage:
 *   EoloSortable.create(containerEl, {
 *     itemSelector: '.section-item',
 *     handleSelector: '.drag-handle',   // optional; whole item is draggable if omitted
 *     onSort: function(orderedIds) { ... }, // fires once after a drop / keyboard move
 *   });
 *
 * Each item must expose its identity via `data-sort-id`.
 *
 * Behaviour notes:
 *   - During drag: `.is-dragging` on the source, `.is-drag-over` on the
 *     hovered target. Tune visuals in CSS — the JS does nothing visual on its
 *     own beyond toggling those classes.
 *   - Keyboard a11y: focus an item, press Alt+ArrowUp or Alt+ArrowDown to
 *     reorder. Announces via aria-live for screen readers.
 *   - Optimistic: order is committed to the DOM immediately. `onSort` is
 *     invoked with the new id order; callers can revert by re-rendering.
 */
(function () {
    'use strict';

    function $$(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

    function getItemId(el) {
        return el ? el.getAttribute('data-sort-id') : null;
    }

    function collectOrder(container, itemSelector) {
        return $$(itemSelector, container).map(getItemId).filter(Boolean);
    }

    function announce(msg) {
        var live = document.getElementById('eolo-sortable-live');
        if (!live) {
            live = document.createElement('div');
            live.id = 'eolo-sortable-live';
            live.setAttribute('aria-live', 'polite');
            live.setAttribute('aria-atomic', 'true');
            live.style.cssText = 'position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden;';
            document.body.appendChild(live);
        }
        live.textContent = msg;
    }

    function create(container, opts) {
        if (!container) return;
        opts = opts || {};
        var itemSel    = opts.itemSelector   || '[data-sort-id]';
        var handleSel  = opts.handleSelector || null;
        var onSort     = typeof opts.onSort === 'function' ? opts.onSort : function(){};
        var disabled   = !!opts.disabled;

        if (disabled) return;

        var draggingEl = null;

        // ── Mouse / HTML5 drag — modern browsers, desktop ─────────────────
        function onDragStart(e) {
            var item = e.target.closest(itemSel);
            if (!item) return;
            if (handleSel && !e.target.closest(handleSel)) {
                e.preventDefault();
                return;
            }
            draggingEl = item;
            item.classList.add('is-dragging');
            try {
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('text/plain', getItemId(item) || '');
            } catch (_) {}
        }

        function onDragOver(e) {
            if (!draggingEl) return;
            var over = e.target.closest(itemSel);
            if (!over || over === draggingEl) return;
            e.preventDefault();
            over.classList.add('is-drag-over');

            // Insert before/after based on midpoint of the hovered item.
            var rect = over.getBoundingClientRect();
            var midpoint = rect.top + rect.height / 2;
            if (e.clientY < midpoint) {
                over.parentNode.insertBefore(draggingEl, over);
            } else {
                over.parentNode.insertBefore(draggingEl, over.nextSibling);
            }
        }

        function onDragLeave(e) {
            var over = e.target.closest(itemSel);
            if (over) over.classList.remove('is-drag-over');
        }

        function onDrop(e) {
            e.preventDefault();
            cleanup();
            onSort(collectOrder(container, itemSel));
        }

        function onDragEnd() { cleanup(); }

        function cleanup() {
            if (draggingEl) draggingEl.classList.remove('is-dragging');
            $$('.is-drag-over', container).forEach(function (n) { n.classList.remove('is-drag-over'); });
            draggingEl = null;
        }

        // ── Keyboard a11y — focused item + Alt+Arrow to swap ──────────────
        function onKeyDown(e) {
            var item = document.activeElement && document.activeElement.closest(itemSel);
            if (!item || !container.contains(item)) return;
            if (!e.altKey) return;
            if (e.key !== 'ArrowUp' && e.key !== 'ArrowDown') return;
            e.preventDefault();
            var sibling = e.key === 'ArrowUp' ? item.previousElementSibling : item.nextElementSibling;
            if (!sibling || !sibling.matches(itemSel)) return;
            if (e.key === 'ArrowUp') {
                item.parentNode.insertBefore(item, sibling);
                announce('Movido arriba');
            } else {
                item.parentNode.insertBefore(item, sibling.nextSibling);
                announce('Movido abajo');
            }
            item.focus();
            onSort(collectOrder(container, itemSel));
        }

        // ── Touch fallback (pointer events) — needed because HTML5 drag is
        //    broken on most mobile browsers ──────────────────────────────────
        var touchSrc = null;
        var touchPlaceholder = null;
        function onPointerDown(e) {
            if (e.pointerType !== 'touch') return;
            var item = e.target.closest(itemSel);
            if (!item) return;
            if (handleSel && !e.target.closest(handleSel)) return;
            touchSrc = item;
            item.classList.add('is-dragging');
            container.setPointerCapture && container.setPointerCapture(e.pointerId);
        }
        function onPointerMove(e) {
            if (!touchSrc || e.pointerType !== 'touch') return;
            var target = document.elementFromPoint(e.clientX, e.clientY);
            var over = target && target.closest(itemSel);
            if (over && over !== touchSrc) {
                var rect = over.getBoundingClientRect();
                if (e.clientY < rect.top + rect.height / 2) {
                    over.parentNode.insertBefore(touchSrc, over);
                } else {
                    over.parentNode.insertBefore(touchSrc, over.nextSibling);
                }
            }
        }
        function onPointerUp() {
            if (!touchSrc) return;
            touchSrc.classList.remove('is-dragging');
            touchSrc = null;
            onSort(collectOrder(container, itemSel));
        }

        // ── Wire it all up ────────────────────────────────────────────────
        $$(itemSel, container).forEach(function (item) {
            // The whole item, or the handle if specified, is draggable.
            var dragSource = handleSel ? item.querySelector(handleSel) : item;
            item.setAttribute('draggable', 'true');
            if (dragSource) dragSource.setAttribute('draggable', 'true');
            item.setAttribute('tabindex', '0');
        });
        container.addEventListener('dragstart',  onDragStart);
        container.addEventListener('dragover',   onDragOver);
        container.addEventListener('dragleave',  onDragLeave);
        container.addEventListener('drop',       onDrop);
        container.addEventListener('dragend',    onDragEnd);
        container.addEventListener('keydown',    onKeyDown);
        container.addEventListener('pointerdown',onPointerDown);
        container.addEventListener('pointermove',onPointerMove);
        container.addEventListener('pointerup',  onPointerUp);
        container.addEventListener('pointercancel', onPointerUp);

        return {
            destroy: function () {
                container.removeEventListener('dragstart',  onDragStart);
                container.removeEventListener('dragover',   onDragOver);
                container.removeEventListener('dragleave',  onDragLeave);
                container.removeEventListener('drop',       onDrop);
                container.removeEventListener('dragend',    onDragEnd);
                container.removeEventListener('keydown',    onKeyDown);
                container.removeEventListener('pointerdown',onPointerDown);
                container.removeEventListener('pointermove',onPointerMove);
                container.removeEventListener('pointerup',  onPointerUp);
                container.removeEventListener('pointercancel', onPointerUp);
            }
        };
    }

    window.EoloSortable = { create: create };
})();
