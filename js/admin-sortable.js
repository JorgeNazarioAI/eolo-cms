/** Shared list reordering for admin mouse, touch and keyboard controls. */
(function () {
    'use strict';

    const lists = new Map();
    let active = null;

    function contextFor(node) {
        for (let current = node; current; current = current.parentElement) {
            if (lists.has(current)) return lists.get(current);
        }
        return null;
    }

    function items(context) {
        return [...context.element.children].filter(node => node.matches(context.selector));
    }

    function ownedItem(context, node) {
        const item = node?.closest(context.selector);
        return item?.parentElement === context.element ? item : null;
    }

    function grip(context, item) {
        return context.handle ? item.querySelector(context.handle) : item;
    }

    function move(item, destination, before) {
        if (item === before || (item.parentElement === destination && item.nextElementSibling === before)) return;
        if (typeof destination.moveBefore === 'function' && destination.isConnected && item.isConnected) {
            destination.moveBefore(item, before);
        } else {
            destination.insertBefore(item, before);
        }
    }

    function compatible(current, candidate) {
        return Boolean(candidate && (current === candidate || (current.group && current.group === candidate.group)));
    }

    function start(context, item, pointer = null) {
        if (active || !context.canStart()) return false;
        active = {context, item, pointer, before: item.nextElementSibling, highlighted: null};
        item.classList.add('is-dragging');
        return true;
    }

    function place(destination, y) {
        if (!compatible(active.context, destination)) return false;
        const before = items(destination).find(item => {
            if (item === active.item) return false;
            const box = item.getBoundingClientRect();
            return y < box.top + box.height / 2;
        }) || null;
        active.highlighted?.classList.remove('is-drag-over');
        active.highlighted = before || destination.element;
        active.highlighted.classList.add('is-drag-over');
        move(active.item, destination.element, before);
        return true;
    }

    function announce(destination, item) {
        let live = document.getElementById('eolo-sortable-live');
        if (!live) {
            live = document.createElement('div');
            live.id = 'eolo-sortable-live';
            live.setAttribute('role', 'status');
            live.className = 'sr-only';
            document.body.append(live);
        }
        const ordered = items(destination);
        live.textContent = (destination.message || 'Posición {position} de {total}.')
            .replace('{position}', String(ordered.indexOf(item) + 1))
            .replace('{total}', String(ordered.length));
    }

    function settle(commit) {
        if (!active) return;
        const {context, item, before, highlighted} = active;
        active = null;
        highlighted?.classList.remove('is-drag-over');
        item.classList.remove('is-dragging');
        const originalNext = before?.parentElement === context.element ? before : null;
        if (!commit) {
            move(item, context.element, originalNext);
            return;
        }

        const destination = lists.get(item.parentElement);
        if (!destination || (destination === context && item.nextElementSibling === originalNext)) return;
        announce(destination, item);
        const restore = () => move(item, context.element, before?.parentElement === context.element ? before : null);
        destination.onSort(items(destination).map(row => row.dataset.sortId || row.dataset.id).filter(Boolean), {
            item, from: context.element, to: destination.element, restore,
        });
    }

    function create(element, options = {}) {
        if (!element || options.disabled || lists.has(element)) return;
        const context = {
            element,
            selector: options.itemSelector || '[data-sort-id]',
            handle: options.handleSelector,
            group: options.group,
            message: options.positionMessage,
            canStart: options.canStart || (() => true),
            onSort: options.onSort || (() => {}),
        };
        lists.set(element, context);
        const events = new AbortController();

        function prepareItems() {
            for (const item of items(context)) {
                const handle = grip(context, item);
                if (!handle) continue;
                handle.draggable = true;
                handle.classList.add('eolo-sort-handle');
                if (!handle.matches('button, a[href], input, select, textarea')) {
                    handle.tabIndex = 0;
                    if (handle.hasAttribute('aria-hidden')) handle.removeAttribute('aria-hidden');
                    if (context.handle) handle.setAttribute('role', 'button');
                    if (!handle.hasAttribute('aria-label')) {
                        handle.setAttribute('aria-label', handle.title || 'Reordenar');
                    }
                }
            }
        }
        function listen(type, listener) {
            element.addEventListener(type, listener, {signal: events.signal});
        }
        function itemFromHandle(target) {
            const item = ownedItem(context, target);
            if (!item || (context.handle && !target.closest(context.handle))) return null;
            return item;
        }

        listen('dragstart', event => {
            const item = itemFromHandle(event.target);
            if (!item) return;
            if (!start(context, item)) {
                event.preventDefault();
                return;
            }
            event.stopPropagation();
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', item.dataset.sortId || item.dataset.id || 'row');
        });
        listen('dragover', event => {
            if (!active || active.pointer !== null || contextFor(event.target) !== context) return;
            if (place(context, event.clientY)) {
                event.preventDefault();
                event.dataTransfer.dropEffect = 'move';
            }
        });
        listen('drop', event => {
            if (!active || active.pointer !== null || contextFor(event.target) !== context
                || !compatible(active.context, context) || active.item.parentElement !== element) return;
            event.preventDefault();
            settle(true);
        });
        listen('dragend', () => { if (active?.pointer === null) settle(false); });
        listen('pointerdown', event => {
            if (event.pointerType !== 'touch' && event.pointerType !== 'pen') return;
            const item = itemFromHandle(event.target);
            if (!item || !start(context, item, event.pointerId)) return;
            element.setPointerCapture(event.pointerId);
            event.preventDefault();
        });
        listen('pointermove', event => {
            if (active?.pointer !== event.pointerId) return;
            place(contextFor(document.elementFromPoint(event.clientX, event.clientY)), event.clientY);
        });
        listen('pointerup', event => {
            if (active?.pointer !== event.pointerId) return;
            const destination = contextFor(document.elementFromPoint(event.clientX, event.clientY));
            settle(compatible(active.context, destination) && active.item.parentElement === destination.element);
        });
        listen('pointercancel', event => { if (active?.pointer === event.pointerId) settle(false); });
        listen('keydown', event => {
            if (event.key === 'Escape' && active) {
                settle(false);
                return;
            }
            if (!event.altKey || !['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'].includes(event.key)) return;
            const item = itemFromHandle(event.target);
            if (!item) return;
            const neighbors = items(context);
            const index = neighbors.indexOf(item);
            let destination = context;
            let before = null;
            if (event.key === 'ArrowUp' || event.key === 'ArrowDown') {
                const direction = event.key === 'ArrowUp' ? -1 : 1;
                if (!neighbors[index + direction]) return;
                before = neighbors[index + (direction < 0 ? -1 : 2)] || null;
            } else {
                if (!context.group) return;
                const group = [...lists.values()].filter(candidate => candidate.group === context.group);
                destination = group[group.indexOf(context) + (event.key === 'ArrowLeft' ? -1 : 1)];
                if (!destination) return;
            }
            event.preventDefault();
            if (start(context, item)) {
                move(item, destination.element, before);
                settle(true);
                grip(destination, item)?.focus({preventScroll: true});
            }
        });

        prepareItems();
        const observer = new MutationObserver(prepareItems);
        observer.observe(element, {childList: true});
        return {
            destroy() {
                if (active?.context === context) settle(false);
                events.abort();
                observer.disconnect();
                lists.delete(element);
            },
        };
    }

    window.EoloSortable = {create, move};
})();
