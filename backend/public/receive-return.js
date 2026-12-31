const form = document.querySelector('[data-receive-form]');
const debtFields = form.querySelector('[data-debt-fields]');

function refresh() {
    let owed = 0;
    form.querySelectorAll('[data-return-total]').forEach((line) => {
        const row = line.closest('.borrowing-item-row');
        const read = (name) => Number(row.querySelector(`[name$="[${name}]"]`).value) || 0;
        const handed = Number(line.dataset.returnTotal);
        const damaged = read('damaged_quantity');
        const typed = read('good_quantity') + damaged + read('missing_quantity');
        const gap = typed - handed;
        line.textContent = `Đã nhập ${typed}/${handed}` + (gap > 0 ? `, dư ${gap}` : gap < 0 ? `, còn thiếu ${-gap}` : '');
        line.classList.toggle('field-error', gap !== 0);
        row.querySelector('[data-damage-note]').hidden = damaged === 0;
        owed += damaged + read('missing_quantity');
    });
    debtFields.hidden = owed === 0;
    debtFields.disabled = owed === 0;
}

form.addEventListener('input', refresh);
refresh();
