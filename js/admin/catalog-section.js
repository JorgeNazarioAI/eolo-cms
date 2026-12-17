(() => {
    function refresh(host) {
        const form=host.closest('form') || host;
        const inherit=form.querySelector('[data-catalog-inherit]');
        if (inherit) {
            for (const key of ['columns_mobile','columns_tablet','columns_desktop','density','gap','ratio','fit']) {
                const control=form.querySelector('[name="settings['+key+']"]');
                if (control) control.disabled=inherit.checked;
            }
        }
        const source=host.querySelector('[data-catalog-source]').value;
        host.querySelector('[data-catalog-manual]').hidden=source!=='manual';
        host.querySelector('[data-catalog-category]').hidden=source!=='category';
        const selected=host.querySelector('[data-catalog-selected]');
        host.querySelector('[data-catalog-empty]').hidden=Boolean(selected.children.length);
        selected.querySelectorAll('li').forEach((row,index)=>{
            row.querySelector('[data-catalog-up]').disabled=index===0;
            row.querySelector('[data-catalog-down]').disabled=index===selected.children.length-1;
        });
    }
    function changed(host) {
        refresh(host);
        host.querySelector('[name="content[title]"]').dispatchEvent(new Event('input',{bubbles:true}));
    }
    document.addEventListener('click',event=>{
        const host=event.target.closest('[data-catalog-section]');
        if (!host) return;
        const button=event.target.closest('button');
        if (!button) return;
        const list=host.querySelector('[data-catalog-selected]');
        if (button.dataset.catalogAdd) {
            if ([...list.children].some(row=>row.dataset.ref===button.dataset.catalogAdd)) return;
            const row=document.createElement('li');row.dataset.ref=button.dataset.catalogAdd;
            const id=document.createElement('input');id.type='hidden';id.name='content[product_refs][]';id.value=button.dataset.catalogAdd;
            const title=document.createElement('span');title.textContent=button.dataset.title;
            row.append(id,title);
            for (const [key,label] of Object.entries({catalogUp:'Subir',catalogDown:'Bajar',catalogRemove:'Quitar'})) {
                const control=document.createElement('button');control.type='button';control.dataset[key]='';control.textContent=label;row.append(control);
            }
            list.append(row);
        } else {
            const row=button.closest('li');
            if (!row) return;
            if (button.hasAttribute('data-catalog-up') && row.previousElementSibling) list.insertBefore(row,row.previousElementSibling);
            if (button.hasAttribute('data-catalog-down') && row.nextElementSibling) list.insertBefore(row.nextElementSibling,row);
            if (button.hasAttribute('data-catalog-remove')) row.remove();
        }
        changed(host);
    });
    const requests=new WeakMap();
    document.addEventListener('input',event=>{
        if (!event.target.hasAttribute('data-catalog-search')) return;
        const input=event.target,host=input.closest('[data-catalog-section]');
        requests.get(input)?.abort();const request=new AbortController();requests.set(input,request);
        const url=new URL(host.dataset.searchUrl);url.searchParams.set('q',input.value);
        fetch(url,{signal:request.signal,headers:{Accept:'application/json'}}).then(r=>r.json()).then(data=>{
            if (requests.get(input)!==request) return;
            const results=host.querySelector('[data-catalog-results]');results.replaceChildren();
            for (const item of data.products || []) {
                const button=document.createElement('button');button.type='button';button.className='btn btn-outline';
                button.dataset.catalogAdd=item.uuid;button.dataset.title=item.title;button.textContent=item.title;results.append(button);
            }
        }).catch(()=>{});
    });
    document.addEventListener('change',event=>{
        if (event.target.hasAttribute('data-catalog-source') || event.target.hasAttribute('data-catalog-inherit')) {
            const host=event.target.closest('[data-catalog-section]') || event.target.closest('form')?.querySelector('[data-catalog-section]');
            if (host) refresh(host);
        }
    });
    new MutationObserver(()=>{
        document.querySelectorAll('[data-catalog-section]:not([data-catalog-bound])').forEach(host=>{
            host.dataset.catalogBound='1';refresh(host);
        });
    }).observe(document.body,{childList:true,subtree:true});
})();
