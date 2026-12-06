(() => {
    const dialog = document.getElementById('borrower-equipment-dialog');
    if (!dialog || typeof dialog.showModal !== 'function') {
        return;
    }
    const body = dialog.querySelector('[data-equipment-preview-body]');
    let trigger = null;
    let requestId = 0;

    const finish = () => {
        requestId++;
        if (dialog.open) {
            dialog.close();
        }
        body.replaceChildren();
        if (trigger) {
            trigger.focus();
            trigger = null;
        }
    };

    const message = (text, link) => {
        body.replaceChildren();
        const head = document.createElement('div');
        head.className = 'equipment-modal-head';
        const heading = document.createElement('h2');
        heading.id = 'borrower-equipment-title';
        heading.textContent = text ? 'Không tải được thông số' : 'Đang tải…';
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'equipment-modal-close';
        close.dataset.equipmentPreviewClose = '';
        close.setAttribute('aria-label', 'Đóng hộp thoại');
        close.textContent = '×';
        head.append(heading, close);
        body.append(head);
        if (text) {
            const p = document.createElement('p');
            p.className = 'hint';
            p.setAttribute('role', 'alert');
            p.textContent = text;
            const a = document.createElement('a');
            a.href = link;
            a.textContent = 'Mở trang thông số';
            body.append(p, a);
        }
        close.focus();
    };

    const open = async (link) => {
        trigger = link;
        const current = ++requestId;
        if (!dialog.open) {
            dialog.showModal();
        }
        message('', link.href);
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
            const close = body.querySelector('[data-equipment-preview-close]');
            if (close) {
                close.focus();
            }
        } catch (error) {
            if (current === requestId && dialog.open) {
                message('Thông số thiết bị chưa tải được. Đóng hộp rồi thử lại, hoặc mở trang thông số.', link.href);
                console.error('Tải thông số thiết bị thất bại', link.href, error);
            }
        }
    };

    document.addEventListener('click', (event) => {
        const link = event.target.closest('[data-equipment-preview-link]');
        if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }
        event.preventDefault();
        open(link);
    });

    body.addEventListener('click', (event) => {
        if (event.target.closest('[data-equipment-preview-close]')) {
            finish();
        }
    });

    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            finish();
        }
    });

    dialog.addEventListener('cancel', (event) => {
        event.preventDefault();
        finish();
    });
})();
