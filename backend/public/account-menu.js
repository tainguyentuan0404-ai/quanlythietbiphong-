(() => {
    const root = document.querySelector('[data-account-menu]');
    if (!root) {
        return;
    }
    const button = root.querySelector('[aria-haspopup="menu"]');
    const menu = root.querySelector('[role="menu"]');
    const items = Array.from(menu.querySelectorAll('[role="menuitem"]'));

    const isOpen = () => button.getAttribute('aria-expanded') === 'true';

    const focusItem = (index) => {
        const target = items[(index + items.length) % items.length];
        items.forEach((item) => item.setAttribute('tabindex', item === target ? '0' : '-1'));
        target.focus();
    };

    const open = (index) => {
        menu.hidden = false;
        button.setAttribute('aria-expanded', 'true');
        focusItem(index);
    };

    const close = (restoreFocus) => {
        if (!isOpen()) {
            return;
        }
        menu.hidden = true;
        button.setAttribute('aria-expanded', 'false');
        items.forEach((item) => item.setAttribute('tabindex', '-1'));
        if (restoreFocus) {
            button.focus();
        }
    };

    button.addEventListener('click', () => {
        if (isOpen()) {
            close(true);
            return;
        }
        open(0);
    });

    button.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            open(event.key === 'ArrowDown' ? 0 : items.length - 1);
        }
    });

    menu.addEventListener('keydown', (event) => {
        const index = items.indexOf(document.activeElement);
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            focusItem(index + 1);
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            focusItem(index - 1);
        } else if (event.key === 'Home') {
            event.preventDefault();
            focusItem(0);
        } else if (event.key === 'End') {
            event.preventDefault();
            focusItem(items.length - 1);
        } else if (event.key === 'Escape') {
            event.preventDefault();
            close(true);
        } else if (event.key === 'Tab') {
            close(false);
        } else if (event.key === ' ' && document.activeElement.tagName === 'A') {
            event.preventDefault();
            document.activeElement.click();
        }
    });

    items.forEach((item) => {
        item.addEventListener('click', () => close(false));
    });

    document.addEventListener('click', (event) => {
        if (!root.contains(event.target)) {
            close(false);
        }
    });
})();
