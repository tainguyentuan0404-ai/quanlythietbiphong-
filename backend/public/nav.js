(() => {
    const sidebar = document.getElementById('app-sidebar');
    const toggleButton = document.querySelector('[data-menu-toggle]');
    const closeButton = document.querySelector('[data-menu-close]');
    const backdrop = document.querySelector('[data-menu-backdrop]');
    if (!sidebar || !toggleButton || !backdrop) {
        return;
    }

    const openMenu = () => {
        sidebar.classList.add('is-open');
        backdrop.hidden = false;
        toggleButton.setAttribute('aria-expanded', 'true');
        const target = sidebar.querySelector('nav a.active') || closeButton;
        if (target) {
            target.focus();
        }
    };

    const closeMenu = (restoreFocus) => {
        sidebar.classList.remove('is-open');
        backdrop.hidden = true;
        toggleButton.setAttribute('aria-expanded', 'false');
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
        if (event.key === 'Escape' && sidebar.classList.contains('is-open')) {
            closeMenu(true);
        }
    });
})();
