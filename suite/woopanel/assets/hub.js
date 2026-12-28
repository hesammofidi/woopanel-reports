'use strict';

(() => {
    const loading = document.querySelector('[data-woopanel-loading]');
    if (loading) {
        let timer;
        const start = () => {
            clearTimeout(timer);
            timer = setTimeout(() => { loading.hidden = false; }, 140);
        };
        window.addEventListener('pageshow', () => {
            clearTimeout(timer);
            loading.hidden = true;
        });
        document.addEventListener('submit', event => {
            if (event.defaultPrevented) return;
            const form = event.target;
            if (form.method === 'dialog' || form.hasAttribute('data-download')) return;
            const target = new URL(event.submitter?.getAttribute('formaction') || form.action, location.href);
            if (target.origin === location.origin && !['pdf', 'xlsx'].includes(target.searchParams.get('view'))) start();
        });
        document.addEventListener('click', event => {
            const link = event.target.closest('.dashboard-nav a, .brand, .table-pagination a, .order-actions a, .hub-analytics-heading a, .hub-more');
            if (link && !event.defaultPrevented && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) start();
        });
    }

    const form = document.querySelector('[data-order-form]');
    if (!form) return;
    const container = form.querySelector('[data-order-items]');
    const template = form.querySelector('[data-order-template]');
    let next = container.children.length;
    const refresh = () => {
        form.querySelector('[data-add-item]').disabled = container.children.length >= 40;
        container.querySelectorAll('[data-remove-item]').forEach(button => { button.disabled = container.children.length === 1; });
    };
    const attach = row => {
        const input = row.querySelector('[data-product-search]');
        const id = row.querySelector('[data-product-id]');
        const results = row.querySelector('[data-product-results]');
        let timer;
        let pending;
        input.addEventListener('input', () => {
            id.value = '';
            input.setCustomValidity(input.value ? 'کالا را از نتایج جست‌وجو انتخاب کنید.' : '');
            clearTimeout(timer);
            pending?.abort();
            results.hidden = true;
            const term = input.value.trim();
            if (term.length < 2) return;
            timer = setTimeout(async () => {
                pending = new AbortController();
                results.hidden = false;
                results.textContent = 'در حال جست‌وجو…';
                try {
                    const url = new URL(form.dataset.lookup);
                    url.searchParams.set('q', term);
                    const response = await fetch(url, { signal: pending.signal });
                    if (!response.ok) throw new Error('Lookup failed');
                    const items = await response.json();
                    if (input.value.trim() !== term || !row.isConnected) return;
                    results.replaceChildren();
                    if (!items.length) results.textContent = 'کالایی پیدا نشد.';
                    for (const product of items) {
                        const button = document.createElement('button');
                        button.type = 'button';
                        button.textContent = product.name + ' · ' + product.price;
                        button.addEventListener('click', () => {
                            input.value = product.name;
                            id.value = product.id;
                            input.setCustomValidity('');
                            results.hidden = true;
                        });
                        results.append(button);
                    }
                } catch (error) {
                    if (error.name !== 'AbortError') results.textContent = 'جست‌وجو انجام نشد.';
                }
            }, 200);
        });
        input.addEventListener('keydown', event => {
            if (event.key === 'Escape') results.hidden = true;
        });
        row.querySelector('[data-remove-item]').addEventListener('click', () => {
            clearTimeout(timer);
            pending?.abort();
            row.remove();
            refresh();
        });
    };
    container.querySelectorAll('[data-order-line]').forEach(attach);
    form.querySelector('[data-add-item]').addEventListener('click', () => {
        const row = template.content.firstElementChild.cloneNode(true);
        for (const field of row.querySelectorAll('[name]')) field.name = field.name.replace('INDEX', String(next));
        next++;
        container.append(row);
        attach(row);
        refresh();
        row.querySelector('[data-product-search]').focus();
    });
    refresh();
})();
