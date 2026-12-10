(function () {
    'use strict';

    let pending = false;

    function ask(message, withName) {
        const dialog = document.getElementById('adminActionDialog');
        if (!dialog || pending || dialog.open || typeof dialog.showModal !== 'function') return Promise.resolve(null);

        const input = dialog.querySelector('input');
        const cancel = dialog.querySelector('[value="cancel"]');
        const nameField = input.closest('label');
        dialog.querySelector('p').textContent = message;
        input.value = '';
        input.disabled = !withName;
        nameField.hidden = !withName;
        dialog.returnValue = '';
        dialog.showModal();
        pending = true;
        (withName ? input : cancel).focus();

        return new Promise(resolve => {
            dialog.addEventListener('close', () => {
                pending = false;
                resolve(dialog.returnValue === 'confirm' ? input.value : null);
            }, {once: true});
        });
    }

    window.EoloAdminDialog = {
        confirm: async message => (await ask(message, false)) !== null,
        name: message => ask(message, true),
    };
})();
