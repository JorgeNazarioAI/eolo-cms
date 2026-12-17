(() => {
    const page = document.querySelector('.footer-admin');
    if (!page) return;

    const status = page.querySelector('[data-footer-order-status]');
    const social = page.querySelector('#social-sortable');
    const socialOrder = page.querySelector('#social_order');

    function updateOrder(list) {
        const rows = [...list.children];
        rows.forEach((row, index) => {
            row.querySelector('[data-move="-1"]').disabled = index === 0;
            row.querySelector('[data-move="1"]').disabled = index === rows.length - 1;
        });
        if (list === social) socialOrder.value = rows.map(row => row.dataset.id).join(',');
    }

    const lists = page.querySelectorAll('[data-order-list]');
    if (window.EoloSortable) page.dataset.sortable = '';
    lists.forEach(list => {
        updateOrder(list);
        window.EoloSortable?.create(list, {
            itemSelector: '[data-order-row]',
            handleSelector: '.footer-drag',
            onSort: () => updateOrder(list),
        });
    });

    page.addEventListener('click', event => {
        const add = event.target.closest('[data-add-row]');
        const row = event.target.closest('[data-order-row]');
        const move = event.target.closest('[data-move]');
        if (add) {
            const key = add.dataset.addRow;
            const list = document.getElementById(`${key}-links-container`);
            const template = document.getElementById(`${key}-link-row`);
            list.append(template.content.cloneNode(true));
            updateOrder(list);
            list.lastElementChild.querySelector('[data-link-text]').focus();
            window.lucide?.createIcons();
        } else if (move && row) {
            const list = row.parentElement;
            if (move.dataset.move === '-1') row.previousElementSibling.before(row);
            else row.nextElementSibling.after(row);
            updateOrder(list);
            const otherDirection = row.querySelector(`[data-move="${-Number(move.dataset.move)}"]`);
            (move.disabled ? otherDirection : move).focus();
            status.textContent = `Posición ${[...list.children].indexOf(row) + 1} de ${list.children.length}.`;
        } else if (row && event.target.closest('[data-remove-row]')) {
            const list = row.parentElement;
            const nearby = row.nextElementSibling || row.previousElementSibling;
            row.remove();
            updateOrder(list);
            if (nearby) nearby.querySelector('[data-link-text]').focus();
            else list.nextElementSibling.focus();
        }
    });
})();
