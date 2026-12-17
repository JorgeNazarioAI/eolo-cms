(function () {
    const template = document.querySelector('.js-gallery-dialog');
    if (!template) return;
    const box = template.content.firstElementChild.cloneNode(true);
    document.body.appendChild(box);
    const img = box.querySelector('.glb__img');
    const caption = box.querySelector('.glb__cap');
    const previous = box.querySelector('.glb__prev');
    const next = box.querySelector('.glb__next');
    let opener;
    let items = [];
    let index = 0;
    let originalOverflow = '';

    function render() {
        const item = items[index];
        img.src = item.dataset.src;
        img.alt = item.dataset.caption || item.getAttribute('aria-label');
        caption.textContent = item.dataset.caption || item.getAttribute('aria-label');
    }
    function step(direction) {
        index = (index + direction + items.length) % items.length;
        render();
    }

    document.addEventListener('click', (event) => {
        const button = event.target.closest('.js-gallery-open');
        if (!button || box.open) return;
        opener = button;
        items = [...button.closest('.img-gallery').querySelectorAll('.js-gallery-open')];
        index = items.indexOf(button);
        previous.hidden = next.hidden = items.length < 2;
        render();
        originalOverflow = document.body.style.overflow;
        box.showModal();
        document.body.style.overflow = 'hidden';
    });
    box.querySelector('.glb__close').addEventListener('click', () => box.close());
    previous.addEventListener('click', () => step(-1));
    next.addEventListener('click', () => step(1));
    box.addEventListener('click', (event) => { if (event.target === box) box.close(); });
    box.addEventListener('close', () => {
        document.body.style.overflow = originalOverflow;
        img.removeAttribute('src');
        opener?.focus();
    });
    box.addEventListener('keydown', (event) => {
        if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
        event.preventDefault();
        step(event.key === 'ArrowLeft' ? -1 : 1);
    });
})();
