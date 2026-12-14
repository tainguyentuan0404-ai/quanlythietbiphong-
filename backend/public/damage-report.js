(() => {
    const form = document.querySelector('[data-damage-report-form]');
    const sourceSelect = document.querySelector('[data-damage-source]');
    const quantityInput = document.querySelector('[data-damage-quantity]');
    const maxHint = document.querySelector('[data-damage-max-hint]');
    const errorEl = document.querySelector('[data-damage-quantity-error]');
    const reminderEl = document.querySelector('[data-damage-return-reminder]');

    if (!form || !sourceSelect || !quantityInput || !maxHint || !errorEl || !reminderEl) {
        return;
    }

    const clearQuantityError = () => {
        quantityInput.removeAttribute('aria-invalid');
        quantityInput.removeAttribute('aria-describedby');
        errorEl.hidden = true;
        errorEl.textContent = '';
    };

    const showQuantityError = (message) => {
        quantityInput.setAttribute('aria-invalid', 'true');
        if (errorEl.id) {
            quantityInput.setAttribute('aria-describedby', errorEl.id);
        }
        errorEl.textContent = message;
        errorEl.hidden = false;
    };

    const syncSourceInfo = (clearInlineError) => {
        const option = sourceSelect.selectedOptions[0];
        const maxVal = Number(option ? option.dataset.max : '');
        const sourceType = option ? (option.dataset.sourceType || '') : '';
        const requestId = option ? (option.dataset.requestId || '') : '';

        if (Number.isInteger(maxVal) && maxVal > 0) {
            maxHint.textContent = `Tối đa ${maxVal} chiếc`;
            maxHint.hidden = false;
            quantityInput.max = String(maxVal);
        } else {
            maxHint.textContent = '';
            maxHint.hidden = true;
            quantityInput.removeAttribute('max');
        }

        if (sourceType === 'handover' && requestId !== '') {
            reminderEl.textContent = `Sau khi báo hỏng, bạn vẫn cần trả thiết bị theo phiếu #${requestId}`;
            reminderEl.hidden = false;
        } else {
            reminderEl.textContent = '';
            reminderEl.hidden = true;
        }

        if (clearInlineError) {
            clearQuantityError();
        }
    };

    sourceSelect.addEventListener('change', () => syncSourceInfo(true));

    quantityInput.addEventListener('input', () => {
        const raw = quantityInput.value.trim();
        const qty = Number(raw);
        const maxVal = Number(sourceSelect.selectedOptions[0]?.dataset.max || '');
        if (raw === '' || !Number.isFinite(qty) || (Number.isInteger(maxVal) && maxVal > 0 && qty <= maxVal)) {
            clearQuantityError();
        }
    });

    form.addEventListener('submit', (event) => {
        const maxVal = Number(sourceSelect.selectedOptions[0]?.dataset.max || '');
        const qty = Number(quantityInput.value);
        if (Number.isInteger(maxVal) && maxVal > 0 && Number.isFinite(qty) && qty > maxVal) {
            event.preventDefault();
            showQuantityError(`Số lượng hỏng không được vượt quá ${maxVal} chiếc.`);
            quantityInput.focus();
        }
    });

    syncSourceInfo(false);
})();
