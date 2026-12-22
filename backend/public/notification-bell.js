(() => {
    const bell = document.querySelector('[data-notice-bell]');
    if (!bell) {
        return;
    }
    document.addEventListener('click', (event) => {
        if (bell.open && !bell.contains(event.target)) {
            bell.open = false;
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && bell.open) {
            bell.open = false;
            bell.querySelector('summary').focus();
        }
    });
})();
