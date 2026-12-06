(() => {
    const panel = document.querySelector('[data-password-panel]');
    if (!panel) {
        return;
    }
    const firstInput = panel.querySelector('input:not([type="hidden"])');

    const reveal = (focusTarget) => {
        if ('open' in panel) {
            panel.open = true;
        }
        panel.scrollIntoView({ block: 'start' });
        if (focusTarget) {
            focusTarget.focus({ preventScroll: true });
        }
    };

    const invalid = panel.querySelector('[aria-invalid="true"]');
    if (invalid) {
        reveal(invalid);
    } else if (window.location.hash === '#doi-mat-khau' && !document.querySelector('[role="status"]')) {
        reveal(firstInput);
    }

    window.addEventListener('hashchange', () => {
        if (window.location.hash === '#doi-mat-khau') {
            reveal(firstInput);
        }
    });
})();
