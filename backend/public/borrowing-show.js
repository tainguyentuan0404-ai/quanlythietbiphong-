(() => {
    const toggleButton = document.querySelector('[data-reject-toggle]');
    const panel = document.querySelector('[data-reject-panel]');
    const form = document.querySelector('[data-reject-form]');
    const closeButton = document.querySelector('[data-reject-close]');
    const errorEl = document.querySelector('[data-reject-error]');
    const textarea = document.getElementById('rejection_reason');

    if (!toggleButton || !panel || !form || !textarea || !errorEl) {
        return;
    }

    const clearError = () => {
        textarea.removeAttribute('aria-invalid');
        textarea.removeAttribute('aria-describedby');
        errorEl.hidden = true;
        errorEl.textContent = '';
    };

    const showError = (message) => {
        panel.hidden = false;
        toggleButton.setAttribute('aria-expanded', 'true');
        textarea.setAttribute('aria-invalid', 'true');
        if (errorEl.id) {
            textarea.setAttribute('aria-describedby', errorEl.id);
        }
        errorEl.textContent = message;
        errorEl.hidden = false;
        textarea.focus();
    };

    const openPanel = (focusInput) => {
        panel.hidden = false;
        toggleButton.setAttribute('aria-expanded', 'true');
        if (focusInput) {
            textarea.focus();
        }
    };

    const closePanel = (restoreFocus) => {
        panel.hidden = true;
        toggleButton.setAttribute('aria-expanded', 'false');
        clearError();
        if (restoreFocus) {
            toggleButton.focus();
        }
    };

    toggleButton.addEventListener('click', () => {
        if (panel.hidden) {
            openPanel(true);
            return;
        }
        closePanel(false);
    });

    if (closeButton) {
        closeButton.addEventListener('click', () => closePanel(true));
    }

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !panel.hidden && (panel.contains(document.activeElement) || document.activeElement === toggleButton)) {
            event.preventDefault();
            closePanel(true);
        }
    });

    form.addEventListener('submit', (event) => {
        if (textarea.value.trim() === '') {
            event.preventDefault();
            showError('Vui lòng nhập lý do từ chối phiếu.');
        }
    });

    textarea.addEventListener('input', () => {
        if (textarea.value.trim() !== '') {
            clearError();
        }
    });

    if (!panel.hidden && panel.getAttribute('data-autofocus-error') === 'true') {
        textarea.focus();
    }
})();

(() => {
    const toggleButton = document.querySelector('[data-damage-toggle]');
    const panel = document.querySelector('[data-damage-panel]');
    const closeButton = document.querySelector('[data-damage-close]');

    if (!toggleButton || !panel) {
        return;
    }

    const openPanel = () => {
        panel.hidden = false;
        toggleButton.setAttribute('aria-expanded', 'true');
    };

    const closePanel = (restoreFocus) => {
        panel.hidden = true;
        toggleButton.setAttribute('aria-expanded', 'false');
        if (restoreFocus) {
            toggleButton.focus();
        }
    };

    toggleButton.addEventListener('click', () => {
        if (panel.hidden) {
            openPanel();
            return;
        }
        closePanel(false);
    });

    if (closeButton) {
        closeButton.addEventListener('click', () => closePanel(true));
    }

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !panel.hidden && (panel.contains(document.activeElement) || document.activeElement === toggleButton)) {
            event.preventDefault();
            closePanel(true);
        }
    });
})();
