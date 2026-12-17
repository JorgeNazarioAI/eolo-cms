(() => {
  'use strict';

  const root = document.querySelector('[data-guided-root]');
  if (!root) return;

  const previewHolder = root.querySelector('.eolo-guided__previews');
  const currentWidth = () => Number(root.querySelector('[data-guided-width][aria-pressed="true"]')?.dataset.guidedWidth || 390);

  const setPreviewWidth = (button) => {
    const width = Number(button.dataset.guidedWidth);
    root.querySelectorAll('[data-guided-width]').forEach((item) => item.setAttribute('aria-pressed', item === button ? 'true' : 'false'));
    root.querySelectorAll('[data-guided-preview]').forEach((preview) => preview.style.setProperty('--guided-preview-width', `${width}px`));
  };
  root.querySelectorAll('[data-guided-width]').forEach((button) => button.addEventListener('click', () => setPreviewWidth(button)));

  const pages = root.querySelector('[data-guided-pages]');
  const planForm = root.querySelector('[data-guided-plan]');
  const template = root.querySelector('#guided-page-template');
  const addButton = root.querySelector('[data-page-add]');

  const keyOf = (page) => page.dataset.guidedKey || page.querySelector('[name$="[page_key]"]')?.value || '';
  const text = (node, value) => { if (node) node.textContent = value || ''; };
  const focusPage = (page) => (page?.querySelector('[data-guided-page-title]') || page?.querySelector('input:not([type="hidden"]):not([disabled]), textarea:not([disabled]), select:not([disabled]), button:not([disabled]), a[href]'))?.focus();

  function ensurePagePreview(page) {
    if (!previewHolder) return null;
    const key = keyOf(page);
    let preview = [...previewHolder.querySelectorAll('[data-guided-preview]')].find((item) => item.dataset.guidedKey === key);
    if (preview) return preview;

    preview = document.createElement('article');
    preview.className = 'eolo-guided__preview';
    preview.dataset.guidedPreview = '';
    preview.dataset.guidedKey = key;
    preview.style.setProperty('--guided-preview-width', `${currentWidth()}px`);
    const label = document.createElement('p');
    label.className = 'eolo-guided__preview-label';
    const title = document.createElement('strong');
    title.dataset.previewTitle = '';
    const slug = document.createElement('span');
    slug.dataset.previewSlug = '';
    label.append(title, document.createTextNode(' · '), slug);
    preview.append(label);
    return preview;
  }

  function ensureSectionPreview(pagePreview, key) {
    let section = [...pagePreview.querySelectorAll('[data-guided-preview-section]')].find((item) => item.dataset.guidedPreviewSection === key);
    if (section) return section;
    section = document.createElement('section');
    section.dataset.guidedPreviewSection = key;
    const heading = document.createElement('h4');
    heading.dataset.previewHeading = '';
    const description = document.createElement('p');
    description.dataset.previewText = '';
    section.append(heading, description);
    pagePreview.append(section);
    return section;
  }

  function refreshPreview() {
    if (!pages || !previewHolder) return;
    const pageNodes = [...pages.querySelectorAll('[data-guided-page]')];
    const knownKeys = new Set();
    pageNodes.forEach((page) => {
      const key = keyOf(page);
      knownKeys.add(key);
      const preview = ensurePagePreview(page);
      preview.dataset.guidedKey = key;
      text(preview.querySelector('[data-preview-title]'), page.querySelector('[data-guided-page-title]')?.value || '');
      text(preview.querySelector('[data-preview-slug]'), `/${page.querySelector('[data-page-slug]')?.value || ''}`);
      previewHolder.append(preview);

      const sectionNodes = [...page.querySelectorAll('[data-guided-section]')];
      sectionNodes.forEach((sectionNode) => {
        const sectionKeyInput = sectionNode.querySelector('[name$="[section_key]"]');
        const sectionKey = sectionNode.dataset.guidedSection || sectionKeyInput?.value || '';
        if (!sectionKey) return;
        let sectionPreview = ensureSectionPreview(preview, sectionKey);
        const content = [...sectionNode.querySelectorAll('[data-guided-content-field]')];
        const valueOf = (field) => content.find((control) => control.dataset.guidedContentField === field)?.value || '';
        const heading = valueOf('h1') || valueOf('title') || valueOf('left_title') || valueOf('description') || valueOf('heading') || sectionNode.querySelector('legend')?.textContent || '';
        const description = valueOf('subtitle') || valueOf('description') || valueOf('left_text') || valueOf('right_text') || '';
        text(sectionPreview.querySelector('[data-preview-heading]'), heading);
        const descriptionNode = sectionPreview.querySelector('[data-preview-text]');
        text(descriptionNode, description);
        if (descriptionNode) descriptionNode.hidden = description === '';

        const items = new Map();
        sectionNode.querySelectorAll('[data-guided-item-field]').forEach((control) => {
          const match = /^([a-z]+)\.(\d+)\.(title|text|description)$/.exec(control.dataset.guidedItemField || '');
          if (!match) return;
          const index = Number(match[2]);
          const value = items.get(index) || {};
          value[match[3]] = control.value;
          items.set(index, value);
        });
        const itemList = [...items.entries()].sort(([a], [b]) => a - b);
        let previewItems = [...sectionPreview.querySelectorAll('[data-preview-item]')];
        while (previewItems.length > itemList.length) previewItems.pop().remove();
        while (previewItems.length < itemList.length) {
          const item = document.createElement('div');
          item.className = 'eolo-guided__preview-item';
          item.dataset.previewItem = '';
          const title = document.createElement('strong');
          title.dataset.previewItemTitle = '';
          const body = document.createElement('p');
          body.dataset.previewItemText = '';
          item.append(title, body);
          sectionPreview.append(item);
          previewItems.push(item);
        }
        itemList.forEach(([, item], index) => {
          text(previewItems[index].querySelector('[data-preview-item-title]'), item.title || '');
          text(previewItems[index].querySelector('[data-preview-item-text]'), item.text || item.description || '');
        });
      });
    });
    [...previewHolder.querySelectorAll('[data-guided-preview]')].forEach((preview) => {
      if (!knownKeys.has(preview.dataset.guidedKey || '')) preview.remove();
    });
    if (addButton) addButton.disabled = pageNodes.length >= 10;
  }

  if (pages && template && addButton) {
    const reindex = () => {
      [...pages.querySelectorAll('[data-guided-page]')].forEach((page, index) => {
        page.querySelectorAll('[name]').forEach((field) => {
          field.name = field.name.replace(/plan\[pages\]\[\d+\]/, `plan[pages][${index}]`);
        });
      });
    };
    const safeKey = () => {
      if (window.crypto && typeof window.crypto.randomUUID === 'function') return `custom-${window.crypto.randomUUID().replaceAll('-', '').slice(0, 16)}`;
      const bytes = new Uint8Array(8);
      window.crypto.getRandomValues(bytes);
      return `custom-${[...bytes].map((value) => value.toString(16).padStart(2, '0')).join('')}`;
    };
    addButton.addEventListener('click', () => {
      const count = pages.querySelectorAll('[data-guided-page]').length;
      if (count >= 10) return;
      const key = safeKey();
      const html = template.innerHTML.replaceAll('__INDEX__', String(count)).replaceAll('__KEY__', key);
      pages.insertAdjacentHTML('beforeend', html);
      const added = pages.lastElementChild;
      reindex();
      refreshPreview();
      added.querySelector('input[name$="[title]"]')?.focus();
    });

    pages.addEventListener('click', (event) => {
      const page = event.target.closest('[data-guided-page]');
      if (!page) return;
      if (event.target.closest('[data-page-remove]')) {
        if (pages.querySelectorAll('[data-guided-page]').length <= 1) return;
        const nextFocus = page.nextElementSibling || page.previousElementSibling;
        page.remove();
        reindex();
        refreshPreview();
        focusPage(nextFocus);
      } else if (event.target.closest('[data-page-up]')) {
        const previous = page.previousElementSibling;
        if (previous) pages.insertBefore(page, previous);
        reindex();
        refreshPreview();
        focusPage(page);
      } else if (event.target.closest('[data-page-down]')) {
        const next = page.nextElementSibling;
        if (next) pages.insertBefore(next, page);
        reindex();
        refreshPreview();
        focusPage(page);
      } else {
        const slugButton = event.target.closest('[data-use-slug]');
        if (slugButton) {
          const input = page.querySelector('[data-page-slug]');
          if (input) { input.value = slugButton.dataset.useSlug; input.focus(); input.dispatchEvent(new Event('input', { bubbles: true })); }
        }
      }
    });
    planForm?.addEventListener('input', refreshPreview);
    planForm?.addEventListener('change', refreshPreview);
    refreshPreview();
  }

  const contactToggle = root.querySelector('[name="include_contact_details"]');
  const contactValues = root.querySelector('[data-guided-contact-values]');
  const updateContactPreview = () => { if (contactValues && contactToggle) contactValues.hidden = !contactToggle.checked; };
  contactToggle?.addEventListener('change', updateContactPreview);
  updateContactPreview();

  root.querySelector('[data-guided-rollback]')?.addEventListener('submit', (event) => {
    if (!window.confirm(root.dataset.rollbackConfirm || '¿Revertir el lote completo?')) event.preventDefault();
  });
})();
