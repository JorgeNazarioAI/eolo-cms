(function () {
    'use strict';

    const instances = new WeakMap();
    const headingCommands = {h1: 1, h2: 2, h3: 3, h4: 4, h5: 5, h6: 6};
    const toggleCommands = {
        toggleBold: 'bold', toggleItalic: 'italic', toggleUnderline: 'underline',
        toggleBulletList: 'bulletList', toggleOrderedList: 'orderedList',
    };
    const alignments = ['left', 'center', 'right', 'justify'];
    let mediaPicker = null;

    function init(scope = document) {
        const library = window.EoloBlogEditor;
        if (!library || !window.DOMPurify) return;
        const roots = scope.matches?.('[data-section-rich-editor]')
            ? [scope] : [...scope.querySelectorAll?.('[data-section-rich-editor]') || []];
        roots.forEach(root => {
            if (instances.has(root)) return;
            const source = root.querySelector('[data-rich-source]');
            const format = root.querySelector('[data-rich-format]');
            const canvas = root.querySelector('[data-rich-canvas]');
            const toolbar = root.querySelector('[data-rich-toolbar]');
            const styles = root.querySelector('[data-rich-styles]');
            if (!source || !format || !canvas || !toolbar || !styles) return;

            let sourceMode = false;
            const buttons = [...toolbar.querySelectorAll('[data-rich-command]')];
            const levels = JSON.parse(root.dataset.headingLevels || '[2,3]')
                .map(Number).filter(level => Number.isInteger(level) && level >= 1 && level <= 6);
            const clean = value => library.cleanHtml(value || '');
            const plainDocument = value => {
                const lines = String(value || '').split(/\r\n|\r|\n/);
                const content = [];
                lines.forEach((line, index) => {
                    if (index) content.push({type: 'hardBreak'});
                    if (line) content.push({type: 'text', text: line});
                });
                return {type: 'doc', content: [{type: 'paragraph', content}]};
            };

            function sync(active) {
                source.value = clean(active.isEmpty ? '' : active.getHTML());
                format.value = 'html';
                const instance = instances.get(root);
                if (instance) instance.dirty = true;
                source.dispatchEvent(new Event('input', {bubbles: true}));
            }

            function activeState(active, command) {
                if (command in toggleCommands) return active.isActive(toggleCommands[command]);
                if (command in headingCommands) return active.isActive('heading', {level: headingCommands[command]});
                if (alignments.includes(command)) return active.isActive({textAlign: command});
                if (command === 'link') return active.isActive('link');
                if (command === 'source') return sourceMode;
                return null;
            }

            function updateToolbar(active) {
                for (const button of buttons) {
                    const state = activeState(active, button.dataset.richCommand);
                    if (state !== null) button.setAttribute('aria-pressed', String(state));
                    const command = button.dataset.richCommand;
                    button.disabled = (sourceMode && command !== 'source')
                        || ((command === 'addRowAfter' || command === 'addColumnAfter') && !active.isActive('table'));
                }
                const current = buttons.find(button => button.tabIndex === 0 && !button.disabled)
                    || buttons.find(button => !button.disabled);
                buttons.forEach(button => { button.tabIndex = button === current ? 0 : -1; });
            }

            let editor;
            try {
                editor = library.create({
                    element: canvas,
                    content: format.value === 'html' ? source.value : plainDocument(source.value),
                    headingLevels: levels.length ? levels : [2, 3],
                    editorProps: {attributes: {role: 'textbox', 'aria-multiline': 'true', 'aria-labelledby': root.querySelector('label')?.id || ''}},
                    onUpdate: ({editor: active}) => sync(active),
                    onSelectionUpdate: ({editor: active}) => updateToolbar(active),
                    onCreate: ({editor: active}) => updateToolbar(active),
                });
            } catch (error) {
                console.error('[EoloSectionRichText] No se pudo iniciar el editor visual.', error);
                return;
            }
            instances.set(root, {editor, source, canvas, toolbar, styles, format, buttons});
            canvas.hidden = false;
            toolbar.hidden = false;
            styles.hidden = false;
            source.hidden = true;

            toolbar.addEventListener('mousedown', event => {
                if (event.target.closest('button')) event.preventDefault();
            });
            toolbar.addEventListener('focusin', event => {
                const focused = event.target.closest('[data-rich-command]');
                if (focused) buttons.forEach(button => { button.tabIndex = button === focused ? 0 : -1; });
            });
            toolbar.addEventListener('keydown', event => {
                if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
                const available = buttons.filter(button => !button.disabled);
                const index = available.indexOf(event.target);
                if (index < 0) return;
                event.preventDefault();
                const next = event.key === 'Home' ? 0 : event.key === 'End' ? available.length - 1
                    : (index + (event.key === 'ArrowLeft' ? -1 : 1) + available.length) % available.length;
                available[next].focus();
            });

            function toggleSource() {
                sourceMode = !sourceMode;
                canvas.hidden = sourceMode;
                source.hidden = !sourceMode;
                styles.hidden = sourceMode;
                if (sourceMode) source.focus();
                else {
                    source.value = clean(source.value);
                    format.value = 'html';
                    editor.commands.setContent(source.value, {emitUpdate: false});
                    editor.commands.focus();
                }
                updateToolbar(editor);
            }

            async function editLink() {
                const current = editor.getAttributes('link').href || '';
                const href = await window.EoloAdminDialog?.input({
                    message: 'Escribe la dirección del enlace',
                    label: 'URL',
                    value: current,
                    validate: value => library.webUrl(value, ['http:', 'https:', 'mailto:', 'tel:']) ? '' : 'Introduce una URL válida.',
                });
                if (!href) return;
                const chain = editor.chain().focus().extendMarkRange('link');
                if (editor.state.selection.empty && !editor.isActive('link')) {
                    chain.insertContent({type: 'text', text: href, marks: [{type: 'link', attrs: {href}}]}).run();
                } else chain.setLink({href}).run();
            }

            function insertImage() {
                mediaPicker?.openMediaModal({apply: async ([item]) => {
                    const src = mediaPicker.assetUrl(item.url);
                    if (!library.webUrl(src)) return;
                    const alt = await window.EoloAdminDialog?.input({
                        message: 'Escribe una descripción breve de la imagen',
                        label: 'Texto alternativo',
                        value: item.alt || '',
                        validate: value => value.trim() ? '' : 'El texto alternativo es obligatorio.',
                    });
                    if (alt) editor.chain().focus().setImage({src, alt: alt.trim()}).run();
                }});
            }

            async function insertVideo() {
                const value = await window.EoloAdminDialog?.input({
                    message: 'Pega una URL de YouTube o Vimeo',
                    label: 'URL del video',
                    validate: url => library.embeddedVideo(url) ? '' : 'Introduce una URL de YouTube o Vimeo válida.',
                });
                const src = library.embeddedVideo(value || '');
                if (src) editor.chain().focus().insertContent({type: 'videoEmbed', attrs: {src, title: 'Video'}}).run();
            }

            toolbar.addEventListener('click', event => {
                const button = event.target.closest('[data-rich-command]');
                if (!button) return;
                const command = button.dataset.richCommand;
                if (command === 'source') { toggleSource(); return; }
                if (sourceMode) return;
                if (command === 'link') { void editLink(); return; }
                if (command === 'image') { insertImage(); return; }
                if (command === 'video') { void insertVideo(); return; }
                const chain = editor.chain().focus();
                if (command in headingCommands) chain.toggleHeading({level: headingCommands[command]}).run();
                else if (command === 'setParagraph') chain.setParagraph().run();
                else if (command === 'clear') chain.unsetAllMarks().clearNodes().run();
                else if (command === 'unsetLink') chain.unsetLink().run();
                else if (command === 'table') chain.insertTable({rows: 3, cols: 3, withHeaderRow: true}).run();
                else chain[command]?.().run();
                updateToolbar(editor);
            });

            styles.addEventListener('change', event => {
                const control = event.target.closest('[data-rich-style]');
                if (!control) return;
                editor.chain().focus()[control.dataset.richStyle](control.value).run();
            });
            source.addEventListener('input', () => {
                if (!sourceMode) return;
                format.value = 'html';
                const instance = instances.get(root);
                if (instance) instance.dirty = true;
            });
            const instance = instances.get(root);
            if (instance) instance.dirty = false;
        });
    }

    const observer = new MutationObserver(records => {
        records.forEach(record => record.addedNodes.forEach(node => {
            if (node.nodeType !== Node.ELEMENT_NODE) return;
            if (!node.isConnected) return;
            if (node.matches('[data-section-rich-editor]') || node.querySelector('[data-section-rich-editor]')) init(node);
        }));
    });
    if (document.body) observer.observe(document.body, {childList: true, subtree: true});

    function sync(scope) {
        if (!scope) return;
        const roots = scope.matches?.('[data-section-rich-editor]')
            ? [scope] : [...scope.querySelectorAll?.('[data-section-rich-editor]') || []];
        roots.forEach(root => {
            const instance = instances.get(root);
            if (instance?.dirty && !instance.source.hidden) {
                instance.source.value = window.EoloBlogEditor.cleanHtml(instance.source.value);
                instance.format.value = 'html';
            } else if (instance?.dirty) {
                instance.source.value = window.EoloBlogEditor.cleanHtml(instance.editor.isEmpty ? '' : instance.editor.getHTML());
                instance.format.value = 'html';
            }
        });
    }

    function destroy(scope) {
        if (!scope) return;
        const roots = scope.matches?.('[data-section-rich-editor]')
            ? [scope] : [...scope.querySelectorAll?.('[data-section-rich-editor]') || []];
        roots.forEach(root => {
            const instance = instances.get(root);
            if (!instance) return;
            instance.editor.destroy();
            instances.delete(root);
        });
    }

    window.EoloSectionRichText = {
        init,
        sync,
        destroy,
        setMedia(picker) { mediaPicker = picker; },
    };
})();
