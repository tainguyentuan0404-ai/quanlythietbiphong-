(() => {
    const initEquipmentModal = (dialog) => {
        const triggerSelector = dialog.id
            ? `[data-open-equipment-modal="${dialog.id}"], [data-open-equipment-modal=""]`
            : '[data-open-equipment-modal]';
        const openBtn = document.querySelector(triggerSelector) || document.querySelector('[data-open-equipment-modal]');
        if (!openBtn) {
            return;
        }

        const form = dialog.querySelector('[data-equipment-modal-form]');
        const submitBtn = dialog.querySelector('[data-equipment-modal-submit]');
        const closeBtns = dialog.querySelectorAll('[data-close-equipment-modal]');
        const nameInput = dialog.querySelector('[name="name"]');
        let lastFocused = openBtn;
        let isSubmitting = false;

        const getFocusable = () => Array.from(dialog.querySelectorAll(
            'a[href], button:not([disabled]), input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
        )).filter((el) => el.offsetParent !== null || el === document.activeElement);

        const focusInitialField = () => {
            const invalidField = dialog.querySelector('[aria-invalid="true"]');
            const target = invalidField || nameInput || getFocusable()[0];
            if (target && typeof target.focus === 'function') {
                target.focus();
            }
        };

        const openDialog = (trigger) => {
            lastFocused = trigger || openBtn;
            isSubmitting = false;
            if (submitBtn) {
                submitBtn.removeAttribute('aria-disabled');
                submitBtn.classList.remove('is-submitting');
            }
            if (typeof dialog.showModal === 'function') {
                if (dialog.hasAttribute('open')) {
                    dialog.removeAttribute('open');
                }
                if (!dialog.open) {
                    dialog.showModal();
                }
            } else {
                dialog.setAttribute('open', '');
            }
            focusInitialField();
        };

        const closeDialog = () => {
            if (typeof dialog.close === 'function' && dialog.open) {
                dialog.close();
            } else {
                dialog.removeAttribute('open');
            }
            if (lastFocused && typeof lastFocused.focus === 'function') {
                lastFocused.focus();
            } else {
                openBtn.focus();
            }
        };

        openBtn.addEventListener('click', (event) => {
            event.preventDefault();
            openDialog(openBtn);
        });

        closeBtns.forEach((btn) => {
            btn.addEventListener('click', () => closeDialog());
        });

        dialog.addEventListener('cancel', (event) => {
            event.preventDefault();
            closeDialog();
        });

        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) {
                closeDialog();
            }
        });

        dialog.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                closeDialog();
                return;
            }
            if (event.key !== 'Tab') {
                return;
            }
            const focusable = getFocusable();
            if (focusable.length === 0) {
                return;
            }
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        });

        if (form && submitBtn) {
            form.addEventListener('submit', (event) => {
                if (isSubmitting) {
                    event.preventDefault();
                    return;
                }
                if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
                    return;
                }
                isSubmitting = true;
                submitBtn.setAttribute('aria-disabled', 'true');
                submitBtn.classList.add('is-submitting');
            });
        }

        if (dialog.dataset.initialOpen === '1') {
            openDialog(openBtn);
        }
    };

    document.querySelectorAll('[data-equipment-dialog]').forEach((dialog) => {
        initEquipmentModal(dialog);
    });
})();
