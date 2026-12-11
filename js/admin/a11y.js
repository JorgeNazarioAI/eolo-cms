/**
 * Accessible names for icon-only controls.
 *
 * Many admin buttons/links only contain an icon plus a `title` or
 * `data-tooltip`/`data-title` attribute. Those attributes are not an
 * accessible name, so we mirror them into `aria-label` and hide the
 * decorative icon from assistive tech. A MutationObserver covers the
 * controls inserted later by modals and AJAX.
 */
(function () {
    'use strict';

    function label(el) {
        if (!el.matches || !el.matches('button, a')) return;
        if (el.hasAttribute('aria-label') || el.hasAttribute('aria-labelledby')) return;
        if ((el.textContent || '').trim() !== '') return;
        var name = el.dataset.title || el.dataset.tooltip || el.getAttribute('title');
        if (name) el.setAttribute('aria-label', name);
    }

    function scan(root) {
        if (!root || root.nodeType !== 1) return;
        label(root);
        root.querySelectorAll('button, a').forEach(label);
        root.querySelectorAll('i[data-lucide]').forEach(function (icon) {
            icon.setAttribute('aria-hidden', 'true');
        });
    }

    function start() {
        scan(document.body);
        new MutationObserver(function (mutations) {
            mutations.forEach(function (m) {
                m.addedNodes.forEach(function (node) {
                    if (node.nodeType === 1) scan(node);
                });
            });
        }).observe(document.body, { childList: true, subtree: true });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
