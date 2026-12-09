(() => {
    const dialog = document.querySelector('[data-otp-dialog]');
    if (!(dialog instanceof HTMLDialogElement)) {
        return;
    }

    if (dialog.hasAttribute('data-initial-open')) {
        if (dialog.open && !dialog.matches(':modal')) {
            dialog.close();
        }
        if (!dialog.open && typeof dialog.showModal === 'function') {
            dialog.showModal();
        }
    }

    const firstInput = dialog.querySelector('[data-otp-autofocus]');
    if (firstInput instanceof HTMLElement) {
        firstInput.focus();
    }

    const cancelFormId = dialog.getAttribute('data-cancel-form');
    const cancelForm = cancelFormId ? document.getElementById(cancelFormId) : null;
    dialog.addEventListener('cancel', (event) => {
        if (cancelForm instanceof HTMLFormElement) {
            event.preventDefault();
            if (typeof cancelForm.requestSubmit === 'function') {
                cancelForm.requestSubmit();
            } else {
                cancelForm.submit();
            }
        }
    });

    dialog.querySelectorAll('[data-otp-input]').forEach((input) => {
        if (!(input instanceof HTMLInputElement)) {
            return;
        }
        const sanitize = () => {
            const cleaned = input.value.replace(/\D+/g, '').slice(0, 6);
            if (input.value !== cleaned) {
                input.value = cleaned;
            }
        };
        input.addEventListener('input', sanitize);
        sanitize();
    });

    const resendBtn = dialog.querySelector('[data-otp-resend]');
    if (resendBtn instanceof HTMLButtonElement) {
        const rawTarget = resendBtn.dataset.resendAt || '';
        const targetMs = rawTarget ? Date.parse(rawTarget) : NaN;
        if (Number.isFinite(targetMs)) {
            const updateCountdown = () => {
                const remaining = Math.ceil((targetMs - Date.now()) / 1000);
                if (remaining > 0) {
                    resendBtn.disabled = true;
                    resendBtn.textContent = 'Gửi lại ' + remaining + 's';
                    return true;
                }
                resendBtn.disabled = false;
                resendBtn.textContent = 'Gửi lại';
                return false;
            };
            if (updateCountdown()) {
                const timer = window.setInterval(() => {
                    if (!updateCountdown()) {
                        window.clearInterval(timer);
                    }
                }, 500);
            }
        }
    }

    dialog.querySelectorAll('form[data-single-submit]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const submitter = event.submitter || form.querySelector('button[type="submit"]');
            if (!submitter) {
                return;
            }
            if (submitter.dataset.otpSubmitted === 'true') {
                event.preventDefault();
                return;
            }
            submitter.dataset.otpSubmitted = 'true';
            submitter.disabled = true;
        });
    });
})();
