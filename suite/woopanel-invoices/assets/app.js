'use strict';

const workbook = document.querySelector('[data-workbook]');
if (workbook) {
    const dialog = workbook.closest('dialog');
    document.querySelector('[data-workbook-open]').addEventListener('click', () => dialog.showModal());
    dialog.querySelector('[data-workbook-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
    const field = workbook.querySelector('[data-workbook-file]');
    const file = workbook.elements.workbook;
    const options = workbook.querySelector('[data-workbook-options]');
    const status = workbook.querySelector('[data-workbook-status]');
    const button = workbook.querySelector('button[type="submit"]');
    const excel = workbook.elements.excel;
    const print = workbook.elements.print_invoices;
    const saved = dialog.querySelector('[data-workbook-saved]');
    const printNote = workbook.querySelector('[data-print-note]');
    const printFilter = workbook.querySelector('[data-print-filter]');
    const dates = workbook.querySelector('[data-print-dates]');
    const start = workbook.elements.order_from;
    const excelUrl = workbook.action;
    let busy = false;
    const updateSource = () => {
        const upload = excel.checked && workbook.elements.source.value === 'upload';
        options.hidden = !excel.checked || saved.hidden;
        printNote.hidden = !print.checked;
        const printOnly = !excel.checked && print.checked;
        const byDate = printOnly && workbook.elements.print_filter.value === 'date';
        printFilter.hidden = !printOnly;
        dates.hidden = !byDate;
        workbook.querySelector('[data-order-start]').hidden = start.disabled = byDate;
        start.required = printOnly && !byDate;
        for (const input of [workbook.elements.print_from, workbook.elements.print_to]) {
            input.disabled = !byDate;
            input.required = byDate;
        }
        workbook.querySelector('[data-excel-note]').hidden = !excel.checked;
        workbook.querySelector('[data-print-only-note]').hidden = !printOnly;
        workbook.querySelector('[data-combined-note]').hidden = !(excel.checked && print.checked);
        workbook.action = excel.checked ? excelUrl : workbook.dataset.printUrl;
        button.disabled = busy || (!excel.checked && !print.checked);
        field.hidden = file.disabled = !upload;
        file.required = upload;
    };
    workbook.addEventListener('change', updateSource);
    updateSource();
    workbook.addEventListener('submit', async event => {
        if (!busy && !excel.checked && print.checked) return;
        event.preventDefault();
        if (button.disabled) return;
        const body = new FormData(workbook);
        const printRequested = print.checked;
        const printWindow = printRequested ? window.open('', '_blank') : null;
        let printing = false;
        busy = true;
        button.disabled = true;
        status.textContent = 'در حال به‌روزرسانی اکسل…';
        try {
            const response = await fetch(excelUrl, { method: 'POST', body });
            if (!response.ok || !response.headers.get('Content-Type')?.includes('spreadsheetml.sheet')) {
                const error = new DOMParser().parseFromString(await response.text(), 'text/html');
                status.textContent = error.querySelector('.wp-die-message')?.textContent.trim()
                    || 'دریافت اکسل ممکن نشد. صفحه را دوباره باز کنید.';
                return;
            }
            const link = document.createElement('a');
            link.href = URL.createObjectURL(await response.blob());
            const disposition = response.headers.get('Content-Disposition') || '';
            link.download = disposition.match(/filename="([a-z0-9-]+\.xlsx)"/i)?.[1] || 'orders-' + Date.now() + '.xlsx';
            link.click();
            setTimeout(() => URL.revokeObjectURL(link.href), 30000);
            dialog.querySelector('[data-workbook-empty]').hidden = true;
            saved.hidden = false;
            dialog.querySelector('[data-workbook-time]').textContent = response.headers.get('X-WooPanel-Saved-At') || '—';
            const latest = options.querySelector('[value="latest"]');
            latest.disabled = false;
            latest.checked = true;
            file.value = '';
            updateSource();
            status.textContent = 'آخرین اکسل ذخیره شد.';
            if (printRequested) {
                const batch = response.headers.get('X-WooPanel-Print-Batch');
                if (!batch) {
                    status.textContent = 'اکسل دریافت شد. سفارش جدیدی برای چاپ به فایل اضافه نشد.';
                    return;
                }
                const form = document.createElement('form');
                form.method = 'post';
                form.action = workbook.dataset.printUrl;
                for (const [name, value] of Object.entries({ csrf: body.get('csrf'), print_range: '1', batch })) {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = name;
                    input.value = value;
                    form.append(input);
                }
                const target = printWindow && !printWindow.closed ? printWindow.document.body : document.body;
                target.append(form);
                form.submit();
                printing = true;
            }
        } catch {
            status.textContent = 'ارتباط با سرور برقرار نشد. دوباره تلاش کنید.';
        } finally {
            if (printWindow && !printing) printWindow.close();
            busy = false;
            updateSource();
        }
    });
}

const selection = document.querySelector('[data-selection]');
if (selection) {
    const master = selection.querySelector('[data-all]');
    const rows = [...selection.querySelectorAll('input[name="ids[]"]')];
    const count = selection.querySelector('[data-count]');
    const buttons = selection.querySelectorAll('[data-selected]');
    const otherPages = selection.querySelector('[data-other-pages]');
    const limitMessage = selection.querySelector('[data-selection-limit]');
    const csrf = selection.querySelector('input[name="csrf"]').value;
    const storageKey = 'woopanel:selected-orders';
    const maxSelected = 100;
    const pageIds = new Set(rows.map(row => row.value));
    const selected = new Set();
    try {
        const saved = JSON.parse(sessionStorage.getItem(storageKey));
        if (saved?.csrf === csrf && Array.isArray(saved.ids)) {
            for (const id of saved.ids.slice(0, maxSelected)) {
                if (typeof id === 'string' && /^[1-9]\d*$/.test(id)) {
                    selected.add(id);
                }
            }
        }
    } catch {
        // Selection remains available for the current page if browser storage is disabled.
    }
    const update = () => {
        count.textContent = selected.size;
        let visibleCount = 0;
        for (const row of rows) {
            row.checked = selected.has(row.value);
            visibleCount += Number(row.checked);
        }
        master.checked = rows.length > 0 && visibleCount === rows.length;
        master.indeterminate = visibleCount > 0 && visibleCount < rows.length;
        for (const button of buttons) {
            button.disabled = selected.size === 0;
        }
        otherPages.replaceChildren();
        for (const id of selected) {
            if (!pageIds.has(id)) {
                const field = document.createElement('input');
                field.type = 'hidden';
                field.name = 'ids[]';
                field.value = id;
                otherPages.append(field);
            }
        }
        try {
            sessionStorage.setItem(storageKey, JSON.stringify({ csrf, ids: [...selected] }));
        } catch {
            // Browser storage is optional.
        }
    };
    const setChecked = (row, checked) => {
        if (!checked) {
            selected.delete(row.value);
        } else if (selected.has(row.value) || selected.size < maxSelected) {
            selected.add(row.value);
        } else {
            limitMessage.hidden = false;
        }
    };
    selection.addEventListener('change', event => {
        limitMessage.hidden = true;
        if (event.target === master) {
            for (const row of rows) {
                setChecked(row, master.checked);
            }
        } else if (rows.includes(event.target)) {
            setChecked(event.target, event.target.checked);
        }
        update();
    });
    selection.querySelector('[data-clear]').addEventListener('click', () => {
        selected.clear();
        limitMessage.hidden = true;
        update();
    });
    update();
}

const picker = document.querySelector('[data-choice-picker]');
if (picker) {
    const summary = picker.querySelector('summary');
    const search = picker.querySelector('[data-filter-options]');
    const items = [...picker.querySelectorAll('.choice-item')];
    const choices = items.map(item => item.querySelector('input'));
    const close = () => {
        picker.open = false;
        summary.focus();
    };
    const update = () => {
        const count = choices.filter(choice => choice.checked).length;
        picker.querySelector('[data-choice-value]').textContent = count ? count + ' انتخاب‌شده' : 'همهٔ گزینه‌ها';
    };
    search.addEventListener('input', () => {
        const query = search.value.trim().toLocaleLowerCase();
        for (const item of items) {
            item.hidden = !item.textContent.toLocaleLowerCase().includes(query);
        }
        picker.querySelector('[data-choice-empty]').hidden = items.some(item => !item.hidden);
    });
    picker.addEventListener('change', update);
    picker.querySelector('[data-choice-close]').addEventListener('click', close);
    picker.querySelector('[data-choice-clear]').addEventListener('click', () => {
        choices.forEach(choice => { choice.checked = false; });
        update();
    });
    picker.addEventListener('keydown', event => {
        if (event.key === 'Escape' && picker.open) {
            event.preventDefault();
            close();
        }
    });
    search.addEventListener('keydown', event => {
        if (event.key === 'Enter') {
            event.preventDefault();
        }
    });
    document.addEventListener('pointerdown', event => {
        if (picker.open && !picker.contains(event.target)) {
            picker.open = false;
        }
    });
}

document.querySelector('[data-print-again]')?.addEventListener('click', () => window.print());
if (document.querySelector('[data-auto-print]')) {
    window.addEventListener('load', () => window.print(), { once: true });
}
