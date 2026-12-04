document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    button.addEventListener('click', () => {
        const inputId = button.getAttribute('aria-controls');
        const input = inputId ? document.getElementById(inputId) : null;
        if (!input) {
            return;
        }
        const willShow = input.type === 'password';
        input.type = willShow ? 'text' : 'password';
        const eyeOpen = button.querySelector('.eye-open');
        const eyeClosed = button.querySelector('.eye-closed');
        if (eyeOpen && eyeClosed) {
            eyeOpen.toggleAttribute('hidden', willShow);
            eyeClosed.toggleAttribute('hidden', !willShow);
        }
        button.setAttribute('aria-pressed', willShow ? 'true' : 'false');
        button.setAttribute('aria-label', willShow ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
    });
});
document.querySelectorAll('form[data-single-submit]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        const submitter = event.submitter || form.querySelector('button[type="submit"]');
        if (!submitter) {
            return;
        }
        if (submitter.dataset.submitted === 'true') {
            event.preventDefault();
            return;
        }
        submitter.dataset.submitted = 'true';
        submitter.disabled = true;
    });
});
