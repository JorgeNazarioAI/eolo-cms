(() => {
  'use strict';
  const root = document.querySelector('[data-url-root]')?.dataset.urlRoot || document.querySelector('[data-assistant-root]')?.dataset.assistantRoot || '';
  const endpoints = {
    generate: `${root}/admin/apps/editorial-assistant/generate`,
    apply: `${root}/admin/apps/editorial-assistant/apply`,
    restore: `${root}/admin/apps/editorial-assistant/restore`
  };
  const pageFields = {
    hero: ['h1', 'subtitle', 'cta_text'], hero_animated: ['h1', 'subtitle'], cinematic_hero: ['h1', 'subtitle'],
    two_column: ['left_title'], people_two_column: ['left_title'], cards_grid: ['title', 'subtitle'],
    news_grid: ['title', 'subtitle'], logo_carousel: ['title', 'subtitle'], image_gallery: ['title', 'subtitle'],
    product_catalog: ['title', 'subtitle'], product_gallery: ['title', 'subtitle'], pricing_table: ['title', 'subtitle'],
    contact_form: ['title', 'subtitle'], accordion: ['title', 'subtitle']
  };
  let dialog;
  let aborter = null;
  let active = null;

  const csrf = () => document.querySelector('input[name="csrf_token"]')?.value || '';
  async function readJsonResponse(response) {
    const body = await response.text();
    try {
      return JSON.parse(body);
    } catch (_) {
      const loginRedirect = response.redirected && /\/admin\/login(?:\/|\?|$)/i.test(response.url);
      if (loginRedirect) throw new Error('La sesión del panel expiró. Recarga la página e inicia sesión de nuevo.');
      if (/^\s*<!doctype\s+html|^\s*<html\b/i.test(body)) {
        throw new Error(`El CMS respondió con una página HTML (HTTP ${response.status}). Recarga el editor. Si vuelve a ocurrir, revisa la sesión y los permisos.`);
      }
      throw new Error(`El CMS devolvió una respuesta no válida (HTTP ${response.status}). Recarga el editor e inténtalo otra vez.`);
    }
  }
  const button = (text, className = 'btn btn-outline') => {
    const node = document.createElement('button');
    node.type = 'button'; node.className = className; node.textContent = text;
    return node;
  };
  const inputValue = (form, name) => form?.querySelector(`[name="${CSS.escape(name)}"]`)?.value || '';
  const integer = value => /^\d+$/.test(String(value || '')) ? Number(value) : 0;
  const pageVersion = () => integer(inputValue(document.querySelector('#pageSettingsForm'), 'edit_version')) || integer(document.querySelector('#pageBuilderLayout')?.dataset.pageVersion);

  function contextFor(field) {
    const pageEditor = document.querySelector('#pageBuilderLayout');
    const sectionForm = field.closest('form[data-section-type]');
    if (sectionForm) {
      const match = sectionForm.action.match(/\/sections\/update\/(\d+)/);
      const contentField = field.name.match(/^content\[([a-z_]+)\]$/);
      if (!contentField || !pageFields[sectionForm.dataset.sectionType]?.includes(contentField[1])) return null;
      return {
        task: 'proofread', target: 'page', field: contentField[1], target_id: integer(sectionForm.querySelector('[name="page_id"]')?.value),
        section_id: integer(match?.[1]), section_type: sectionForm.dataset.sectionType,
        version: pageVersion(), draft_version: 0
      };
    }
    if (pageEditor && field.closest('#pageSettingsForm')) {
      const fieldName = field.name;
      if (!['seo_meta_title', 'seo_meta_description'].includes(fieldName)) return null;
      return { task: 'seo', target: 'page_seo', field: fieldName, target_id: integer(pageEditor.dataset.pageId), version: pageVersion() };
    }
    const blog = field.closest('#blogForm');
    if (blog) {
      if (!['title', 'content', 'excerpt', 'seo_meta_title', 'seo_meta_description'].includes(field.name)) return null;
      const id = integer(inputValue(blog, 'id'));
      return { task: field.name.startsWith('seo_meta_') ? 'seo' : 'proofread', target: id ? 'blog' : 'blog_new', field: field.name,
        target_id: id, version: integer(inputValue(blog, 'edit_version')), draft_version: integer(inputValue(blog, 'draft_version')) };
    }
    const product = field.closest('#catalogProductForm');
    if (product) {
      const match = product.action.match(/\/save\/([^/?]+)$/);
      const id = match?.[1] && match[1] !== 'new' ? match[1] : '';
      const image = field.name.match(/^images\[(\d+)\]\[alt\]$/);
      if (image) return { task: 'alt', target: 'product_alt', field: 'alt', product_id: id, image_index: Number(image[1]), version: integer(inputValue(product, 'version')) };
      if (!['title', 'summary', 'description', 'features'].includes(field.name)) return null;
      return { task: 'proofread', target: id ? 'product' : 'product_new', field: field.name, product_id: id, version: integer(inputValue(product, 'version')) };
    }
    return null;
  }

  function sourceFor(context, field) {
    const selected = selectedText(field);
    if (selected) return selected;
    if (context.task === 'seo' && ['blog', 'blog_new'].includes(context.target)) {
      const form = field.closest('#blogForm');
      const values = ['title', 'excerpt', 'content'].map(name => {
        const value = form?.querySelector(`[name="${name}"]`)?.value || '';
        if (name !== 'content') return value.trim();
        const plain = document.createElement('div'); plain.innerHTML = value;
        return (plain.textContent || '').trim();
      }).filter(Boolean);
      return values.join('\n\n') || field.value || '';
    }
    if (context.task === 'seo' && context.target === 'page_seo') {
      const values = [];
      document.querySelectorAll('#pageBuilderLayout form[data-section-type]').forEach(form => {
        const type = form.dataset.sectionType;
        for (const name of pageFields[type] || []) {
          const value = form.querySelector(`[name="content[${name}]"]`)?.value;
          if (value?.trim()) values.push(value.trim());
        }
      });
      return values.join('\n\n') || field.value || '';
    }
    return field?.value || '';
  }

  function createDialog() {
    if (dialog) return dialog;
    dialog = document.createElement('dialog');
    dialog.className = 'eolo-ai-dialog';
    dialog.setAttribute('aria-labelledby', 'eolo-ai-title');
    document.body.append(dialog);
    dialog.addEventListener('close', () => { if (aborter) aborter.abort(); aborter = null; });
    return dialog;
  }

  function openDialog(context, field, mode = 'field') {
    const previous = active;
    active = { context, field, mode, requestId: 0, result: null, before: previous?.before || (field && context.field ? { [context.field]: field.value || '' } : {}) };
    const box = createDialog();
    box.replaceChildren();
    const form = document.createElement('form');
    form.method = 'dialog';
    const heading = document.createElement('h2'); heading.id = 'eolo-ai-title'; heading.textContent = mode === 'article' ? 'Proponer artículo' : mode === 'product' ? 'Proponer ficha de producto' : 'Proponer texto';
    const local = document.createElement('p'); local.className = 'eolo-ai-status'; local.textContent = 'Proveedor simulado local. No se enviará ningún dato a Internet.';
    const sourceLabel = document.createElement('label');
    sourceLabel.textContent = mode === 'article' || mode === 'product' || context.task === 'alt' ? 'Encargo o descripción autorizada'
      : context.task === 'seo' ? 'Contenido que se usará para proponer los metadatos SEO' : 'Texto que se compartirá';
    const source = document.createElement('textarea'); source.name = 'source'; source.maxLength = 20000;
    source.value = sourceFor(context, field);
    if (mode !== 'field' || context.task === 'alt') source.value = '';
    source.required = true; sourceLabel.append(source);
    const settings = document.createElement('div'); settings.className = 'eolo-ai-grid';
    const select = (name, label, items, selected) => {
      const wrap = document.createElement('label'); wrap.textContent = label;
      const node = document.createElement('select'); node.name = name;
      for (const [value, text] of items) { const option = document.createElement('option'); option.value = value; option.textContent = text; node.append(option); }
      node.value = selected; wrap.append(node); return wrap;
    };
    settings.append(select('action', 'Acción', mode === 'article' ? [['article','Redactar borrador']] : mode === 'product' ? [['product','Redactar ficha']] : context.task === 'seo' ? [['seo','Sugerir título y descripción SEO']] : context.task === 'alt' ? [['alt','Sugerir texto alternativo']] : [['proofread','Corregir claridad'],['summarize','Resumir'],['translate','Traducir']], context.task));
    settings.append(select('language', 'Idioma de salida', [['es','Español'],['en','Inglés'],['pt','Portugués']], 'es'));
    settings.append(select('tone', 'Tono', [['neutral','Neutro'],['formal','Formal'],['warm','Cercano'],['direct','Directo']], 'neutral'));
    settings.append(select('length', 'Extensión', [['short','Breve'],['medium','Media'],['long','Amplia']], 'medium'));
    const goalLabel = document.createElement('label'); goalLabel.textContent = 'Objetivo (opcional)';
    const goal = document.createElement('input'); goal.name = 'goal'; goal.maxLength = 500; goalLabel.append(goal);
    const explanation = document.createElement('p'); explanation.className = 'eolo-ai-warning';
    explanation.textContent = context.task === 'alt' ? 'El simulador no analiza imágenes. Escribe una descripción visual. No se transmitirá el archivo.'
      : context.task === 'seo' ? 'El texto se toma del contenido actual del blog o de la página y puedes revisarlo antes de confirmar. Solo se procesará el texto visible arriba.'
      : 'Solo se usará el texto de este campo o el encargo que escribas aquí.';
    const consentLabel = document.createElement('label'); consentLabel.className = 'eolo-ai-consent';
    const consent = document.createElement('input'); consent.type = 'checkbox'; consent.name = 'confirm_send'; consent.value = '1'; consent.required = true;
    const consentText = document.createElement('span'); consentText.textContent = 'Confirmo que este es el único contenido que quiero procesar.'; consentLabel.append(consent, consentText);
    const status = document.createElement('p'); status.className = 'eolo-ai-status'; status.setAttribute('role','status'); status.hidden = true;
    const proposalBox = document.createElement('section'); proposalBox.hidden = true; proposalBox.setAttribute('aria-label','Comparación y propuesta');
    const originalTitle = document.createElement('h3'); originalTitle.textContent = 'Original';
    const original = document.createElement('pre'); original.className = 'eolo-ai-original'; original.textContent = source.value;
    const proposedTitle = document.createElement('h3'); proposedTitle.textContent = 'Propuesta editable. Marca los campos que aceptarás.';
    const proposedFields = document.createElement('div');
    const verify = document.createElement('ul'); verify.className = 'eolo-ai-warning';
    proposalBox.append(originalTitle, original, proposedTitle, proposedFields, verify);
    const actions = document.createElement('div'); actions.className = 'eolo-ai-actions';
    const cancel = button('Cancelar'); cancel.addEventListener('click', () => box.close());
    const generate = button('Generar propuesta', 'btn btn-primary');
    const abort = button('Cancelar generación'); abort.hidden = true;
    const accept = button('Guardar en borrador', 'btn btn-primary'); accept.hidden = true;
    const restore = button('Restaurar versión anterior'); restore.hidden = true;
    actions.append(cancel, abort, generate, accept, restore);
    form.append(heading, local, sourceLabel, settings, goalLabel, explanation, consentLabel, status, proposalBox, actions);
    box.append(form);

    generate.addEventListener('click', async event => {
      event.preventDefault();
      if (!form.reportValidity()) return;
      status.hidden = false; status.textContent = 'Preparando propuesta…';
      generate.disabled = true; abort.hidden = false; aborter = new AbortController();
      const task = { ...context, task: form.elements.action.value, source: source.value, language: form.elements.language.value,
        tone: form.elements.tone.value, length: form.elements.length.value, goal: goal.value, confirm_send: '1', csrf_token: csrf() };
      try {
        const response = await fetch(endpoints.generate, { method: 'POST', body: new URLSearchParams(task), credentials: 'same-origin', signal: aborter.signal, headers: { 'X-Requested-With':'XMLHttpRequest', 'Accept':'application/json' } });
        const data = await readJsonResponse(response);
        if (!response.ok || !data.ok) throw new Error(data.message || 'No se pudo generar la propuesta.');
        active.requestId = data.request_id; active.result = data.proposal;
        original.textContent = source.value;
        proposedFields.replaceChildren(); verify.replaceChildren();
        Object.entries(data.proposal.fields || {}).forEach(([name, value]) => {
          const wrap = document.createElement('label'); wrap.className = 'eolo-ai-proposal-field';
          const check = document.createElement('input'); check.type = 'checkbox'; check.checked = true; check.dataset.fieldAccepted = name;
          const title = document.createElement('span'); title.textContent = `Aceptar ${name}`;
          const editor = document.createElement('textarea'); editor.value = value; editor.maxLength = 20000; editor.dataset.proposalField = name;
          wrap.append(check, title, editor); proposedFields.append(wrap);
        });
        for (const note of data.proposal.needs_verification || []) { const item = document.createElement('li'); item.textContent = note; verify.append(item); }
        proposalBox.hidden = false; status.textContent = `Propuesta simulada. Coste estimado ${Number(data.proposal.estimated_cost || 0).toFixed(2)} USD. Revisa cada campo.`;
        generate.hidden = true; accept.hidden = false;
      } catch (error) {
        if (error.name === 'AbortError') status.textContent = 'Generación cancelada. Puedes volver a intentarlo o seguir editando manualmente.';
        else {
          status.textContent = error.message;
          generate.hidden = false; accept.hidden = true; restore.hidden = true; proposalBox.hidden = true;
        }
      } finally { generate.disabled = false; abort.hidden = true; aborter = null; }
    });
    abort.addEventListener('click', () => aborter?.abort());
    accept.addEventListener('click', async event => {
      event.preventDefault();
      const fields = {};
      proposedFields.querySelectorAll('[data-proposal-field]').forEach(editor => {
        const accepted = proposedFields.querySelector(`[data-field-accepted="${CSS.escape(editor.dataset.proposalField)}"]`)?.checked;
        if (accepted) fields[editor.dataset.proposalField] = editor.value;
      });
      if (!Object.keys(fields).length) { status.textContent = 'Marca al menos un campo para guardar.'; return; }
      accept.disabled = true; status.textContent = 'Guardando en el borrador…';
      const payload = { ...context, task: form.elements.action.value, request_id: String(active.requestId), proposal_json: JSON.stringify(fields), csrf_token: csrf() };
      try {
        const response = await fetch(endpoints.apply, { method: 'POST', body: new URLSearchParams(payload), credentials: 'same-origin', headers: { 'X-Requested-With':'XMLHttpRequest', 'Accept':'application/json' } });
        const data = await readJsonResponse(response);
        if (!response.ok || !data.ok) throw new Error(data.message || 'No se pudo guardar.');
        active.applied = data.result; status.textContent = 'Guardado como borrador. No se publicó.';
        restore.hidden = !data.result.history_id; accept.hidden = true;
        updateEditor(fields, data.result);
        if (data.result.draft_url) { window.location.assign(data.result.draft_url); return; }
      } catch (error) { status.textContent = error.message; }
      finally { accept.disabled = false; }
    });
    restore.addEventListener('click', async event => {
      event.preventDefault();
      const result = active.applied || {};
      const form = active.field?.closest('form');
      const version = context.target === 'page' || context.target === 'page_seo' ? pageVersion()
        : integer(inputValue(form, 'version')) || integer(inputValue(form, 'edit_version')) || result.version || context.version || 0;
      const draftVersion = integer(inputValue(form, 'draft_version')) || result.draft_version || context.draft_version || 0;
      restore.disabled = true; status.textContent = 'Restaurando la versión anterior…';
      try {
        const response = await fetch(endpoints.restore, { method: 'POST', body: new URLSearchParams({ history_id: String(result.history_id), version: String(version), draft_version: String(draftVersion), csrf_token: csrf() }), credentials: 'same-origin', headers: { 'X-Requested-With':'XMLHttpRequest', 'Accept':'application/json' } });
        const data = await readJsonResponse(response);
        if (!response.ok || !data.ok) throw new Error(data.message || 'No se pudo restaurar.');
        status.textContent = 'Versión anterior restaurada como borrador.';
        updateEditor(active.before || {}, data.result || {});
      } catch (error) { status.textContent = error.message; }
      finally { restore.disabled = false; }
    });
    box.showModal();
  }

  function updateEditor(fields, result) {
    if (!active) return;
    if (active.mode === 'product') return;
    const field = active.field;
    const form = field?.closest('form') || (active.mode === 'article' ? document.querySelector('#blogForm') : null);
    for (const [name, value] of Object.entries(fields)) {
      const node = form?.querySelector(`[name="${CSS.escape(name)}"]`);
      if (node && 'value' in node) node.value = value;
    }
    if (result.version !== undefined) {
      document.querySelector('#pageBuilderLayout')?.setAttribute('data-page-version', String(result.version));
      const versionInput = document.querySelector('#pageSettingsForm [name="edit_version"]');
      if (versionInput) versionInput.value = String(result.version);
      const productVersion = form?.querySelector('[name="version"]'); if (productVersion) productVersion.value = String(result.version);
    }
    if (result.draft_version !== undefined) {
      const draftVersion = form?.querySelector('[name="draft_version"]'); if (draftVersion) draftVersion.value = String(result.draft_version);
    }
  }

  function selectedText(field) {
    if (!field) return '';
    if (typeof field.selectionStart === 'number' && field.selectionEnd > field.selectionStart) {
      return field.value.slice(field.selectionStart, field.selectionEnd).trim();
    }
    const selection = window.getSelection();
    return selection && selection.toString().trim() && field.contains?.(selection.anchorNode) ? selection.toString().trim() : '';
  }

  function addFieldButton(field) {
    if (field.dataset.eoloAiBound || field.disabled || field.readOnly) return;
    const context = contextFor(field);
    if (!context) return;
    field.dataset.eoloAiBound = '1';
    const trigger = button('Proponer texto', 'btn btn-outline eolo-ai-trigger');
    trigger.addEventListener('click', () => {
      const selected = window.getSelection()?.toString()?.trim();
      const value = selected && field.contains?.(window.getSelection()?.anchorNode) ? selected : field.value;
      const task = { ...context, task: context.task };
      active = { context: task, field, mode: 'field', before: { [context.field]: field.value } };
      openDialog(task, field);
    });
    field.insertAdjacentElement('afterend', trigger);
  }

  function attach() {
    document.querySelectorAll('#blogForm input:not([type=hidden]), #blogForm textarea, #catalogProductForm input:not([type=hidden]), #catalogProductForm textarea, form[data-section-type] input:not([type=hidden]), form[data-section-type] textarea, #pageSettingsForm input:not([type=hidden]), #pageSettingsForm textarea').forEach(addFieldButton);
    addCreateButton(document.querySelector('#blogForm'), 'article');
    const productForm = document.querySelector('#catalogProductForm');
    if (productForm?.action.endsWith('/new')) addCreateButton(productForm, 'product');
  }

  function addCreateButton(form, kind) {
    if (!form || form.dataset.eoloAiCreateBound) return;
    form.dataset.eoloAiCreateBound = '1';
    const trigger = button(kind === 'article' ? 'Proponer artículo desde un encargo' : 'Proponer ficha desde un encargo', 'btn btn-outline eolo-ai-trigger');
    const context = kind === 'article' ? { task:'article', target:'blog_new', target_id:0, field:'title', version:0, draft_version:integer(inputValue(form,'draft_version')) }
      : { task:'product', target:'product_new', field:'title', product_id:'', version:0 };
    trigger.addEventListener('click', () => { active = { context, field:null, mode:kind }; openDialog(context, null, kind); });
    form.prepend(trigger);
  }

  document.addEventListener('DOMContentLoaded', attach);
  const observer = new MutationObserver(attach);
  observer.observe(document.documentElement, { childList:true, subtree:true });
})();
