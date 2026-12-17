(function () {
    'use strict';

    const host = document.getElementById('blogEditor');
    const form = document.getElementById('blogForm');
    if (!host || !form) return;

    const media = window.EoloMediaPicker?.create({urlRoot: host.dataset.urlRoot, mediaUrl: host.dataset.mediaUrl});
    const source = document.getElementById('eoloSource');
    const preview = document.getElementById('eoloEditor');
    const toolbar = document.getElementById('toolbar');
    const styles = document.getElementById('blogEditorStyles');
    const featureId = document.getElementById('featuredImageId');
    const feature = document.getElementById('featuredPreview');
    const featurePicker = document.getElementById('featuredPick');

    function setFeatured(item, announce = true) {
        featureId.value = item?.id || '';
        const image = feature.querySelector('img');
        const clear = feature.querySelector('button');
        image.hidden = clear.hidden = !item;
        if (item) {
            image.src = media.assetUrl(item.preview_url || item.url);
        } else {
            image.removeAttribute('src');
        }
        feature.querySelector('span').hidden = Boolean(item);
        if (announce) featureId.dispatchEvent(new Event('change', {bubbles: true}));
    }

    featurePicker?.addEventListener('click', () => media?.openMediaModal({
        selectedId: featureId.value,
        apply: ([item]) => setFeatured(item),
    }));
    feature?.querySelector('button')?.addEventListener('click', () => {
        setFeatured(null);
        featurePicker.focus({preventScroll: true});
    });
    form.addEventListener('eolo:blog-draft-restored', event => {
        if (media && feature) setFeatured(event.detail.featured || null, false);
    });

    const library = window.EoloBlogEditor;
    if (!library || !window.DOMPurify) return;

    let sourceMode = false;
    const toggleMarks = {
        toggleBold: 'bold', toggleItalic: 'italic', toggleUnderline: 'underline',
        toggleStrike: 'strike', toggleSubscript: 'subscript', toggleSuperscript: 'superscript',
        toggleBulletList: 'bulletList', toggleOrderedList: 'orderedList', toggleBlockquote: 'blockquote',
        setParagraph: 'paragraph',
    };
    const alignment = ['left', 'center', 'right', 'justify'];
    const buttons = [...toolbar.querySelectorAll('button[data-editor-command]')];
    const sourceButton = buttons.find(button => button.dataset.editorCommand === 'source');
    const articleLabel = document.getElementById('blogContentLabel');

    function pressed(editor, command) {
        if (command === 'source') return sourceMode;
        if (toggleMarks[command]) return editor.isActive(toggleMarks[command]);
        if (alignment.includes(command)) return editor.isActive({textAlign: command});
        if (/^h[1-3]$/.test(command)) return editor.isActive('heading', {level: Number(command[1])});
        return null;
    }

    function updateToolbar(editor) {
        let selected = buttons.find(button => button.tabIndex === 0 && !button.disabled);
        for (const button of buttons) {
            const command = button.dataset.editorCommand;
            const state = pressed(editor, command);
            if (state !== null) button.setAttribute('aria-pressed', String(state));
            if (command === 'source') continue;
            button.disabled = sourceMode || ((command === 'addRowAfter' || command === 'addColumnAfter') && !editor.isActive('table'));
        }
        if (!selected || selected.disabled) selected = buttons.find(button => !button.disabled);
        buttons.forEach(button => { button.tabIndex = button === selected ? 0 : -1; });
    }

    function syncHtml(editor) {
        source.value = library.cleanHtml(editor.isEmpty ? '' : editor.getHTML());
        source.dispatchEvent(new Event('input', {bubbles: true}));
    }

    source.value = library.cleanHtml(source.value);
    const editor = library.create({
        element: preview,
        content: source.value,
        editorProps: {attributes: {'aria-labelledby': 'blogContentLabel', 'role': 'textbox', 'aria-multiline': 'true'}},
        onUpdate: ({editor: active}) => syncHtml(active),
        onSelectionUpdate: ({editor: active}) => updateToolbar(active),
        onCreate: ({editor: active}) => updateToolbar(active),
    });
    preview.hidden = toolbar.hidden = styles.hidden = false;
    source.hidden = true;
    articleLabel.addEventListener('click', event => {
        if (!sourceMode) {
            event.preventDefault();
            editor.commands.focus();
        }
    });

    toolbar.addEventListener('mousedown', event => {
        if (event.target.closest('button')) event.preventDefault();
    });
    toolbar.addEventListener('focusin', event => {
        const button = event.target.closest('button');
        if (button) buttons.forEach(item => { item.tabIndex = item === button ? 0 : -1; });
    });
    toolbar.addEventListener('keydown', event => {
        if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
        const available = buttons.filter(button => !button.disabled);
        const index = available.indexOf(event.target);
        if (index < 0) return;
        event.preventDefault();
        const delta = event.key === 'ArrowLeft' ? -1 : 1;
        const next = event.key === 'Home' ? 0 : event.key === 'End' ? available.length - 1
            : (index + delta + available.length) % available.length;
        available[next].focus();
    });

    function toggleSource() {
        sourceMode = !sourceMode;
        preview.hidden = sourceMode;
        source.hidden = !sourceMode;
        styles.hidden = sourceMode;
        sourceButton.tabIndex = 0;
        if (sourceMode) source.focus();
        else {
            source.value = library.cleanHtml(source.value);
            editor.commands.setContent(source.value, {emitUpdate: false});
            editor.commands.focus();
        }
        updateToolbar(editor);
    }

    async function insertLink() {
        const href = await window.EoloAdminDialog?.input({
            message: host.dataset.link,
            label: host.dataset.link,
            value: editor.getAttributes('link').href,
            validate: value => library.webUrl(value, ['http:', 'https:', 'mailto:', 'tel:']) ? '' : host.dataset.invalid,
        });
        if (!href) return;
        const chain = editor.chain().focus().extendMarkRange('link');
        if (editor.state.selection.empty && !editor.isActive('link')) {
            chain.insertContent({type: 'text', text: href, marks: [{type: 'link', attrs: {href}}]}).run();
        } else chain.setLink({href}).run();
    }

    async function insertVideo() {
        const url = await window.EoloAdminDialog?.input({
            message: host.dataset.video,
            label: host.dataset.video,
            validate: value => library.embeddedVideo(value) ? '' : host.dataset.invalid,
        });
        if (!url) return;
        const src = library.embeddedVideo(url);
        if (src) editor.chain().focus().insertContent({type: 'videoEmbed', attrs: {src, title: host.dataset.videoTitle}}).run();
    }

    function insertImage() {
        media?.openMediaModal({apply: ([item]) => {
            const dialog = document.getElementById('blogImageAltDialog');
            const alt = document.getElementById('blogImageAlt');
            const decorative = document.getElementById('blogImageDecorative');
            const src = media.assetUrl(item.url);
            if (!library.webUrl(src) || dialog.open) return;
            decorative.checked = false;
            alt.value = item.alt || '';
            alt.required = true;
            alt.disabled = false;
            alt.setCustomValidity('');
            dialog.returnValue = '';
            const events = new AbortController();
            decorative.addEventListener('change', () => {
                alt.disabled = decorative.checked;
                alt.required = !decorative.checked;
            }, {signal: events.signal});
            alt.addEventListener('input', () => alt.setCustomValidity(''), {signal: events.signal});
            alt.form.addEventListener('submit', event => {
                if (event.submitter?.value === 'confirm' && !decorative.checked && !alt.value.trim()) {
                    event.preventDefault();
                    alt.setCustomValidity(host.dataset.altRequired);
                    alt.reportValidity();
                }
            }, {signal: events.signal});
            dialog.addEventListener('close', () => {
                events.abort();
                if (dialog.returnValue === 'confirm') {
                    editor.chain().focus().setImage({src, alt: decorative.checked ? '' : alt.value.trim()}).run();
                } else buttons.find(button => button.dataset.editorCommand === 'image').focus();
            }, {once: true});
            dialog.showModal();
        }});
    }

    toolbar.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-editor-command]');
        if (!button) return;
        const command = button.dataset.editorCommand;
        if (command === 'source') { toggleSource(); return; }
        if (sourceMode) return;
        if (command === 'image') { button.focus({preventScroll: true}); insertImage(); return; }
        if (command === 'link') { button.focus({preventScroll: true}); void insertLink(); return; }
        if (command === 'video') { button.focus({preventScroll: true}); void insertVideo(); return; }

        const chain = editor.chain().focus();
        if (alignment.includes(command)) chain.setTextAlign(command).run();
        else if (/^h[1-3]$/.test(command)) chain.toggleHeading({level: Number(command[1])}).run();
        else if (command === 'clear') chain.unsetAllMarks().clearNodes().run();
        else if (command === 'table') chain.insertTable({rows: 3, cols: 3, withHeaderRow: true}).run();
        else chain[command]?.().run();
        updateToolbar(editor);
    });
    styles.addEventListener('change', ({target}) => {
        const command = target.dataset.editorStyle;
        if (command && target.value) editor.chain().focus()[command](target.value).run();
    });
    source.addEventListener('eolo:blog-restore', () => {
        source.value = library.cleanHtml(source.value);
        if (!sourceMode) editor.commands.setContent(source.value, {emitUpdate: false});
    });
    form.addEventListener('submit', () => { source.value = library.cleanHtml(source.value); });
})();
