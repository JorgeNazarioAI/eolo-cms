(function () {
    'use strict';

    let pending = false;

    function ask(options) {
        const dialog = document.getElementById('adminActionDialog');
        if (!dialog || pending || dialog.open || typeof dialog.showModal !== 'function') return Promise.resolve(null);

        const input = dialog.querySelector('input');
        const cancel = dialog.querySelector('[value="cancel"]');
        const nameField = input.closest('label');
        const title = dialog.querySelector('h2');
        dialog.querySelector('p').textContent = options.message || '';
        title.textContent = options.title || title.dataset.defaultTitle;
        nameField.querySelector('span').textContent = options.label || nameField.dataset.defaultLabel;
        input.value = options.value || '';
        input.required = Boolean(options.required);
        input.maxLength = options.maxLength || 120;
        input.disabled = !options.withInput;
        nameField.hidden = !options.withInput;
        input.setCustomValidity('');
        dialog.returnValue = '';
        const opener = document.activeElement;
        pending = true;
        dialog.showModal();
        (options.withInput ? input : cancel).focus({preventScroll: true});

        return new Promise(resolve => {
            const events = new AbortController();
            input.addEventListener('input', () => input.setCustomValidity(''), {signal: events.signal});
            input.form.addEventListener('submit', event => {
                if (event.submitter?.value === 'cancel' || !options.validate) return;
                const error = options.validate(input.value.trim());
                if (error) {
                    event.preventDefault();
                    input.setCustomValidity(error);
                    input.reportValidity();
                }
            }, {signal: events.signal});
            dialog.addEventListener('close', () => {
                events.abort();
                pending = false;
                if (opener?.isConnected) opener.focus({preventScroll: true});
                resolve(dialog.returnValue === 'confirm' ? input.value.trim() : null);
            }, {once: true});
        });
    }

    window.EoloAdminDialog = {
        confirm: async message => (await ask({message})) !== null,
        name: message => ask({message, withInput: true}),
        input: options => ask({required: true, maxLength: 2048, ...options, withInput: true}),
    };
})();
