(() => {
    const host=document.getElementById('catalogEditor');
    if (!host) return;
    const form=document.getElementById('catalogProductForm');
    const media=window.EoloMediaPicker.create({urlRoot:host.dataset.urlRoot,mediaUrl:host.dataset.mediaUrl});
    const images=document.getElementById('catalogImages');
    const variants=document.getElementById('catalogVariants');
    const priceMode=document.getElementById('catalogPriceMode');
    const priceHint=document.getElementById('catalogPriceModeHint');
    function dirty() {
        document.getElementById('catalogDraftStatus').textContent='Cambios sin guardar';
        document.querySelectorAll('[data-publication-button]').forEach(button=>button.disabled=true);
    }
    function updateImages() {
        const rows=[...images.children];
        rows.forEach((row,index)=>{
            row.querySelector('[data-image-id]').name='images['+index+'][media_id]';
            row.querySelector('[data-image-alt]').name='images['+index+'][alt]';
            row.querySelector('[data-up]').disabled=index===0;
            row.querySelector('[data-down]').disabled=index===rows.length-1;
        });
        document.getElementById('catalogImageCount').textContent=rows.length+' / '+host.dataset.imageLimit+' imágenes';
        for (const select of variants.querySelectorAll('[data-variant-field=media_id]')) {
            const selected=select.dataset.selected || select.value;
            select.replaceChildren(new Option('Heredar portada',''));
            rows.forEach((row,index)=>select.add(new Option((index===0?'Portada':'Imagen '+(index+1))+' · '+(row.querySelector('[data-image-alt]').value || row.dataset.id),row.dataset.id)));
            select.value=selected;
            delete select.dataset.selected;
        }
    }
    function addImage(item) {
        const row=document.createElement('div');
        row.className='ec-image-row';row.dataset.imageRow='';row.dataset.id=item.id;
        const img=document.createElement('img');img.src=media.assetUrl(item.thumb_url || item.url);img.alt='';img.width=img.height=80;
        const id=document.createElement('input');id.type='hidden';id.dataset.imageId='';id.value=item.id;
        const label=document.createElement('label');label.textContent='Texto alternativo';
        const alt=document.createElement('input');alt.dataset.imageAlt='';alt.value=item.alt || '';alt.maxLength=255;label.append(alt);
        const actions=document.createElement('div');actions.className='ec-actions';
        for (const [key,title] of Object.entries({up:'Subir',down:'Bajar',replace:'Reemplazar',remove:'Quitar'})) {
            const button=document.createElement('button');button.type='button';button.dataset[key]='';button.textContent=title;actions.append(button);
        }
        row.append(img,id,label,actions);images.append(row);
    }
    document.getElementById('catalogAddImages').onclick=()=>{
        if (images.children.length>=Number(host.dataset.imageLimit)) return;
        media.openMediaModal({
        limit:Math.max(0,Number(host.dataset.imageLimit)-images.children.length),
        exclude:new Set([...images.children].map(row=>row.dataset.id)),
        apply:items=>{items.forEach(addImage);updateImages();dirty();}
        });
    };
    images.onclick=event=>{
        const button=event.target.closest('button'),row=button?.closest('[data-image-row]');
        if (!row) return;
        if (button.hasAttribute('data-up') && row.previousElementSibling) images.insertBefore(row,row.previousElementSibling);
        if (button.hasAttribute('data-down') && row.nextElementSibling) images.insertBefore(row.nextElementSibling,row);
        if (button.hasAttribute('data-remove')) row.remove();
        if (button.hasAttribute('data-replace')) media.openMediaModal({selectedId:row.dataset.id,apply:([item])=>{
            const previous=row.dataset.id;
            variants.querySelectorAll('[data-variant-field=media_id]').forEach(select=>{
                if (select.value===previous) select.dataset.selected=item.id;
            });
            row.dataset.id=item.id;
            row.querySelector('img').src=media.assetUrl(item.thumb_url || item.url);
            row.querySelector('[data-image-id]').value=item.id;updateImages();dirty();
        }});
        updateImages();dirty();
    };
    function updateVariants() {
        [...variants.children].forEach((row,index)=>{
            row.querySelector('[data-variant-number]').textContent=index+1;
            row.querySelectorAll('[data-variant-field]').forEach(input=>input.name='variants['+index+']['+input.dataset.variantField+']');
        });
        updateImages();
    }
    document.getElementById('catalogAddVariant').onclick=()=>{
        if (variants.children.length>=100) return;
        variants.append(document.getElementById('catalogVariantTemplate').content.cloneNode(true));updateVariants();dirty();
    };
    variants.onclick=event=>{
        const button=event.target.closest('[data-remove-variant]');
        if (button) { button.closest('[data-variant-row]').remove();updateVariants();dirty(); }
    };
    const toggle=document.getElementById('catalogHasVariants');
    toggle.onchange=()=>{document.getElementById('catalogVariantPanel').hidden=!toggle.checked;};
    function updatePriceHint() {
        priceHint.textContent=priceMode.value==='show'
            ? 'El importe se mostrará en el catálogo y en la ficha pública.'
            : priceMode.value==='hide'
                ? 'El precio no aparecerá en público. El importe guardado se conserva.'
                : 'En público aparecerá «Consultar precio». El importe se conserva.';
    }
    updatePriceHint();
    priceMode.addEventListener('change',updatePriceHint);
    form.addEventListener('input',event=>{if (!event.target.matches('[data-publication-confirm]')) dirty();});
    form.addEventListener('change',event=>{if (!event.target.matches('[data-publication-confirm]')) dirty();});
    let publishConfirmed=false;
    form.addEventListener('submit',async event=>{
        if (event.submitter?.name==='intent' && event.submitter.value==='publish') {
            const confirmation=form.querySelector('[data-publication-confirm]');
            if (!publishConfirmed) {
                event.preventDefault();
                const message='Se guardarán estos cambios y se actualizarán las páginas vinculadas. ¿Quieres publicar el producto?';
                const accepted=window.EoloAdminDialog?.confirm
                    ? await window.EoloAdminDialog.confirm(message)
                    : window.confirm(message);
                if (!accepted || !form.isConnected) return;
                confirmation.value='1';
                publishConfirmed=true;
                form.requestSubmit(event.submitter);
                return;
            }
            publishConfirmed=false;
            event.submitter.disabled=true;
            event.submitter.textContent='Guardando y publicando…';
        }
    });
    document.getElementById('catalogAddImages').addEventListener('click',event=>{
        if (images.children.length>=Number(host.dataset.imageLimit)) event.preventDefault();
    });
    document.getElementById('catalogCreateCategory').onclick=async()=>{
        const input=document.getElementById('catalogNewCategory');
        const status=document.getElementById('catalogCategoryStatus');
        if (!input.value.trim()) {
            status.textContent='Escribe el nombre de la categoría.';
            input.setAttribute('aria-invalid','true');
            input.focus();
            return;
        }
        const button=document.getElementById('catalogCreateCategory');
        button.disabled=true;
        status.textContent='Guardando categoría…';
        input.removeAttribute('aria-invalid');
        const data=new FormData();
        data.set('csrf_token',form.elements.csrf_token.value);data.set('name',input.value);
        try {
            const response=await fetch(host.dataset.urlRoot+'/admin/apps/eolo-catalog/category',{method:'POST',body:data,headers:{Accept:'application/json'}});
            const result=await response.json();
            if (!response.ok || result.status!=='success') throw Error(result.message || 'No se pudo guardar.');
            const select=form.elements.category_uuid;
            for (const item of Object.values(result.categories)) {
                if (![...select.options].some(option=>option.value===item.uuid)) select.add(new Option(item.name,item.uuid));
                if (item.uuid===result.category.uuid) select.value=item.uuid;
            }
            input.value='';status.textContent='Categoría seleccionada.';dirty();
        } catch(error) { status.textContent=error.message; input.setAttribute('aria-invalid','true'); }
        finally { button.disabled=false; }
    };
    updateVariants();
})();
