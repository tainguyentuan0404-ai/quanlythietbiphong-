document.addEventListener('submit', (event) => {
    const message = event.target.dataset.confirm;
    if (message && !window.confirm(message)) {
        event.preventDefault();
        event.stopImmediatePropagation();
    }
}, true);

(() => {
    const sidebar = document.getElementById('app-sidebar');
    const toggleButton = document.querySelector('[data-menu-toggle]');
    const closeButton = document.querySelector('[data-menu-close]');
    const backdrop = document.querySelector('[data-menu-backdrop]');
    const workspace = document.querySelector('.workspace');
    if (!sidebar || !toggleButton || !backdrop) {
        return;
    }

    const openMenu = () => {
        sidebar.classList.add('is-open');
        backdrop.hidden = false;
        toggleButton.setAttribute('aria-expanded', 'true');
        if (workspace) {
            workspace.inert = true;
            workspace.setAttribute('aria-hidden', 'true');
        }
        const target = sidebar.querySelector('nav a.active') || closeButton;
        if (target) {
            target.focus();
        }
    };

    const closeMenu = (restoreFocus) => {
        sidebar.classList.remove('is-open');
        backdrop.hidden = true;
        toggleButton.setAttribute('aria-expanded', 'false');
        if (workspace) {
            workspace.inert = false;
            workspace.removeAttribute('aria-hidden');
        }
        if (restoreFocus) {
            toggleButton.focus();
        }
    };

    toggleButton.addEventListener('click', () => {
        if (sidebar.classList.contains('is-open')) {
            closeMenu(true);
            return;
        }
        openMenu();
    });

    if (closeButton) {
        closeButton.addEventListener('click', () => closeMenu(true));
    }

    backdrop.addEventListener('click', () => closeMenu(true));

    sidebar.querySelectorAll('a').forEach((link) => {
        link.addEventListener('click', () => closeMenu(false));
    });

    document.addEventListener('keydown', (event) => {
        if (!sidebar.classList.contains('is-open')) {
            return;
        }
        if (event.key === 'Escape') {
            closeMenu(true);
            return;
        }
        if (event.key !== 'Tab') {
            return;
        }
        const focusable = [...sidebar.querySelectorAll('a[href], button:not([disabled]), summary')]
            .filter((element) => element.offsetParent !== null);
        if (focusable.length === 0) {
            return;
        }
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && (document.activeElement === first || !sidebar.contains(document.activeElement))) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && (document.activeElement === last || !sidebar.contains(document.activeElement))) {
            event.preventDefault();
            first.focus();
        }
    });

    window.matchMedia('(min-width: 841px)').addEventListener('change', (event) => {
        if (event.matches && sidebar.classList.contains('is-open')) {
            closeMenu(false);
        }
    });
})();
