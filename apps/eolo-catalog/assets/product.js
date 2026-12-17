(() => {
    const host=document.querySelector('[data-product]');
    if (!host) return;
    const main=host.querySelector('[data-main-image]');
    const thumbs=[...host.querySelectorAll('[data-image]')];
    function image(button) {
        if (!main || !button) return;
        main.removeAttribute('srcset');
        main.src=button.dataset.src;
        main.alt=button.dataset.alt;
        thumbs.forEach(item=>item.setAttribute('aria-pressed', String(item===button)));
    }
    thumbs.forEach(button=>button.addEventListener('click',()=>image(button)));
    const choice=host.querySelector('[data-variant]');
    const contact=host.querySelector('[data-contact]');
    const price=host.querySelector('[data-price]');
    const availability=host.querySelector('[data-availability]');
    const basePrice=price.textContent;
    const baseAvailability=availability.textContent;
    function update() {
        const option=choice?.selectedOptions[0];
        const selected=choice?.value !== '' && Boolean(choice);
        price.textContent=selected ? option.dataset.price : basePrice;
        availability.textContent=selected ? option.dataset.availability : baseAvailability;
        if (choice) {
            image(thumbs.find(button=>button.dataset.image===option.dataset.image) || thumbs[0]);
            const swatch=host.querySelector('.ec-swatch[data-swatch]');
            swatch.hidden=!selected || !option.dataset.swatch;
            swatch.style.backgroundColor=selected ? option.dataset.swatch : '';
            host.querySelector('[data-combination-status]').textContent=selected ? option.textContent : 'Selecciona una de las combinaciones disponibles.';
        }
        if (!contact) return;
        const message=contact.dataset.name+(selected ? ' · '+option.textContent : '');
        const url=new URL(contact.dataset.destination,location.origin);
        if (url.protocol==='mailto:') url.searchParams.set('body',message);
        else if (url.protocol!=='tel:') {
            if (url.hostname==='wa.me' || url.hostname.endsWith('.whatsapp.com')) url.searchParams.set('text',message);
            else { url.searchParams.set('producto',contact.dataset.name); if (selected) url.searchParams.set('variante',option.textContent); }
        }
        contact.href=url.href;
        host.querySelector('[data-contact-context]').textContent='Consulta sobre '+message;
    }
    choice?.addEventListener('change',update);
    update();
})();
