(() => {
    const opener = document.querySelector('[data-revoke-open]');
    const dialog = document.getElementById('revoke-dialog');
    if (!opener || !dialog || typeof dialog.showModal !== 'function') {
        return;
    }
    const form = dialog.querySelector('[data-revoke-form]');
    const cancel = dialog.querySelector('[data-revoke-cancel]');
    let submitted = false;

    opener.addEventListener('click', () => {
        dialog.showModal();
        cancel.focus();
    });
    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        if (!submitted) {
            opener.focus();
        }
    });
    form.addEventListener('submit', (event) => {
        if (submitted) {
            event.preventDefault();
            return;
        }
        submitted = true;
        form.querySelector('button[type="submit"]').disabled = true;
        cancel.disabled = true;
    });
})();
