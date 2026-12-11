const confirmedSubmissions = new WeakSet();

document.addEventListener('submit', async event => {
    const form = event.target;
    const message = form.dataset.confirmSubmit;
    if (!message || confirmedSubmissions.has(form) || event.defaultPrevented) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    const submitter = event.submitter;
    if (!await window.EoloAdminDialog.confirm(message) || !form.isConnected) return;
    if (submitter && (submitter.form !== form || submitter.disabled)) return;

    confirmedSubmissions.add(form);
    try {
        form.requestSubmit(submitter || undefined);
    } finally {
        confirmedSubmissions.delete(form);
    }
}, true);

document.addEventListener('change', event => {
    const field = event.target;
    if (field.matches('[data-submit-on-change]')) field.form?.requestSubmit();
});

document.addEventListener('input', event => {
    const field = event.target;
    const target = field.dataset.valueTarget;
    if (target) {
        const output = document.getElementById(target);
        if (output) output.textContent = field.value + (field.dataset.valueSuffix || '');
    }
    if (field.matches('[data-vertical-offset]')) {
        const output = field.closest('.form-group')?.querySelector('.js-voffset-val');
        if (output) output.textContent = field.value + 'vh';
    }
});

document.querySelectorAll('[data-stop-click]').forEach(element => {
    element.addEventListener('click', event => event.stopPropagation());
});

document.addEventListener('click', async event => {
    const action = event.target.closest('[data-csrf-post], [data-reload-page]');
    if (!action || event.defaultPrevented) return;
    const {csrfPost, confirmAction} = action.dataset;
    event.preventDefault();
    if (confirmAction && !await window.EoloAdminDialog.confirm(confirmAction)) return;
    if (csrfPost) window.postWithCsrf(csrfPost);
    else window.location.reload();
});
