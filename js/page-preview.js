(function () {
    'use strict';

    if (window.parent === window) return;
    const origin = window.location.origin;
    const root = document.documentElement;
    const validId = id => Number.isSafeInteger(id) && id !== 0;
    let selected = null;
    let scrollFrame;

    function tellParent(message) {
        window.parent.postMessage(message, origin);
    }

    window.addEventListener('click', event => {
        if (root.dataset.previewMode !== 'edit' || !(event.target instanceof Element)) return;
        const section = event.target.closest('[data-preview-section]');
        const id = Number(section?.dataset.previewSection);
        if (!validId(id)) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        tellParent({type: 'eolo:preview-select', id});
    }, true);

    window.addEventListener('submit', event => {
        if (root.dataset.previewMode === 'edit' && event.target.closest('[data-preview-section]')) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }, true);

    window.addEventListener('message', event => {
        if (event.origin !== origin || event.source !== window.parent) return;
        const state = event.data;
        if (!state || state.type !== 'eolo:preview-state' || !['site', 'light', 'dark'].includes(state.theme)
            || !['edit', 'visitor'].includes(state.mode) || !(state.id === null || validId(state.id))
            || typeof state.reveal !== 'boolean') return;

        if (state.theme === 'site') delete root.dataset.previewTheme;
        else root.dataset.previewTheme = state.theme;
        root.dataset.previewMode = state.mode;

        const next = state.id === null ? null : document.querySelector('[data-preview-section="' + state.id + '"]');
        if (selected !== next) {
            selected?.removeAttribute('data-selected');
            selected?.querySelector('[data-preview-select]').removeAttribute('aria-current');
            selected = next;
            selected?.setAttribute('data-selected', '');
            selected?.querySelector('[data-preview-select]').setAttribute('aria-current', 'true');
        }
        if (state.reveal && selected) {
            cancelAnimationFrame(scrollFrame);
            scrollFrame = requestAnimationFrame(() => selected?.scrollIntoView({block: 'center', behavior: 'instant'}));
        } else if (Number.isFinite(state.scrollY) && state.scrollY >= 0 && state.scrollY < 10000000) {
            cancelAnimationFrame(scrollFrame);
            scrollFrame = requestAnimationFrame(() => {
                const offset = Number.isFinite(state.offset) && selected ? selected.getBoundingClientRect().top - state.offset : 0;
                window.scrollTo({top: Number.isFinite(state.offset) && selected ? window.scrollY + offset : state.scrollY, behavior: 'instant'});
            });
        }
    });
    tellParent({type: 'eolo:preview-ready'});
})();
