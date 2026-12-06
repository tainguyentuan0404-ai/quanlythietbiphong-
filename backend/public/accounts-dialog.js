(() => {
    const dialog = document.getElementById('account-dialog');
    if (!dialog || typeof dialog.showModal !== 'function') {
        return;
    }
    const body = dialog.querySelector('[data-account-dialog-body]');
    let trigger = null;
    let requestId = 0;
    let active = false;

    const finish = () => {
        if (!active) {
            return;
        }
        active = false;
        requestId++;
        if (dialog.open) {
            dialog.close();
        }
        body.replaceChildren();
        if (trigger) {
            trigger.focus();
        }
    };

    const message = (title, text) => {
        body.replaceChildren();
        const head = document.createElement('div');
        head.className = 'equipment-modal-head';
        const heading = document.createElement('h2');
        heading.id = 'account-dialog-title';
        heading.textContent = title;
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'equipment-modal-close';
        close.dataset.accountDialogClose = '';
        close.setAttribute('aria-label', 'Đóng hộp thoại');
        close.textContent = '×';
        head.append(heading, close);
        body.append(head);
        if (text) {
            const p = document.createElement('p');
            p.className = 'hint';
            p.setAttribute('role', 'alert');
            p.textContent = text;
            body.append(p);
        }
        close.focus();
    };

    const showStep = (name, initial = false) => {
        body.querySelectorAll('[data-account-step]').forEach((step) => {
            step.hidden = step.dataset.accountStep !== name;
        });
        const target = name === 'confirm'
            ? body.querySelector('[data-account-revoke-back]')
            : (!initial && body.querySelector('[data-account-revoke-start]')) || body.querySelector('[data-account-dialog-close]');
        if (target) {
            target.focus();
        }
    };

    const open = async (link) => {
        trigger = link;
        active = true;
        const current = ++requestId;
        if (!dialog.open) {
            dialog.showModal();
        }
        message('Đang tải…', '');
        try {
            const response = await fetch(link.href, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' }, credentials: 'same-origin' });
            if (!response.ok) {
                throw new Error(String(response.status));
            }
            const html = await response.text();
            if (current !== requestId || !dialog.open) {
                return;
            }
            body.innerHTML = html;
            const params = new URLSearchParams(window.location.search);
            ['q', 'status'].forEach((key) => {
                const input = body.querySelector(`input[name="return_${key}"]`);
                if (input) {
                    input.value = params.get(key) || '';
                }
            });
            showStep('detail', true);
        } catch (error) {
            if (current === requestId && dialog.open) {
                message('Không tải được chi tiết', 'Không tải được thông tin tài khoản. Đóng hộp rồi thử lại, hoặc mở trang chi tiết.');
                console.error('Tải chi tiết tài khoản thất bại', link.href, error);
            }
        }
    };

    document.addEventListener('click', (event) => {
        const link = event.target.closest('[data-account-link]');
        if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }
        event.preventDefault();
        open(link);
    });

    body.addEventListener('click', (event) => {
        if (event.target.closest('[data-account-dialog-close]')) {
            finish();
        } else if (event.target.closest('[data-account-revoke-start]')) {
            showStep('confirm');
        } else if (event.target.closest('[data-account-revoke-back]')) {
            showStep('detail');
        }
    });

    body.addEventListener('submit', (event) => {
        const form = event.target.closest('[data-account-revoke-form]');
        if (!form) {
            return;
        }
        if (form.dataset.submitted === 'true') {
            event.preventDefault();
            return;
        }
        form.dataset.submitted = 'true';
        form.querySelectorAll('button').forEach((button) => {
            button.disabled = true;
        });
    });

    dialog.addEventListener('cancel', (event) => {
        event.preventDefault();
        finish();
    });
    dialog.addEventListener('close', finish);
})();
