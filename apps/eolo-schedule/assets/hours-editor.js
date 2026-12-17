(() => {
  document.addEventListener('eolo:section-mounted', ({target}) => target.querySelectorAll('[data-eolo-hours-editor]').forEach((root) => {
    if (root.dataset.hoursBound === 'true') return;
    root.dataset.hoursBound = 'true';
    const list = root.querySelector('[data-hours-rows]');
    const template = root.querySelector('template[data-hours-row-template]');
    const renumber = () => list.querySelectorAll('.eolo-hours-row').forEach((row, index) => {
      row.draggable = true;
      row.querySelectorAll('[data-name]').forEach((field) => { field.name = `content[days][${index}][${field.dataset.name}]`; });
      row.querySelectorAll('input[name]').forEach((field) => {
        const match = field.name.match(/\[([^\]]+)\]$/);
        if (match) field.name = `content[days][${index}][${match[1]}]`;
      });
    });
    const changed = (focus) => {
      renumber();
      focus?.focus();
      root.dispatchEvent(new Event('input', {bubbles: true}));
    };
    root.addEventListener('click', (event) => {
      if (event.target.closest('[data-hours-add]')) {
        if (list.children.length >= 7) return;
        list.append(template.content.cloneNode(true));
        changed(list.lastElementChild.querySelector('input'));
      }
      if (event.target.closest('[data-hours-remove]')) {
        const row = event.target.closest('.eolo-hours-row');
        const next = row.nextElementSibling || row.previousElementSibling;
        row.remove();
        changed(next?.querySelector('input') || root.querySelector('[data-hours-add]'));
      }
      if (event.target.closest('[data-hours-up]')) {
        const row = event.target.closest('.eolo-hours-row'); if (row?.previousElementSibling) {
          row.parentNode.insertBefore(row, row.previousElementSibling);
          changed(event.target.closest('button'));
        }
      }
      if (event.target.closest('[data-hours-down]')) {
        const row = event.target.closest('.eolo-hours-row'); if (row?.nextElementSibling) {
          row.parentNode.insertBefore(row.nextElementSibling, row);
          changed(event.target.closest('button'));
        }
      }
    });
    let dragged = null;
    list.addEventListener('dragstart', (event) => { dragged = event.target.closest('.eolo-hours-row'); });
    list.addEventListener('dragover', (event) => {
      event.preventDefault(); const target = event.target.closest('.eolo-hours-row');
      if (dragged && target && target !== dragged) target.before(dragged);
    });
    list.addEventListener('dragend', () => {
      if (dragged) changed();
      dragged = null;
    });
    renumber();
  }));
})();
