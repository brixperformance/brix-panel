document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.mapping-form').forEach((form) => {
        const panel = form.querySelector('.mapping-manual');
        const search = form.querySelector('.mapping-search');
        const results = form.querySelector('.mapping-results');
        const shopId = form.querySelector('.mapping-shop-id');
        const save = form.querySelector('.mapping-save');
        let timer = null;
        let controller = null;

        form.querySelector('.mapping-manual-toggle')?.addEventListener('click', () => {
            panel.classList.toggle('d-none');
            if (!panel.classList.contains('d-none')) search.focus();
        });

        search?.addEventListener('input', () => {
            window.clearTimeout(timer);
            shopId.value = '';
            save.disabled = true;
            results.replaceChildren();
            const query = search.value.trim();
            if (query.length < 2) return;
            timer = window.setTimeout(async () => {
                controller?.abort();
                controller = new AbortController();
                try {
                    const type = form.dataset.lookup;
                    const response = await fetch(`/billing/migration?lookup=${encodeURIComponent(type)}&q=${encodeURIComponent(query)}`, {
                        headers: { Accept: 'application/json' },
                        signal: controller.signal,
                    });
                    if (!response.ok) throw new Error('Lookup failed');
                    const payload = await response.json();
                    results.replaceChildren();
                    (payload.results || []).forEach((item) => {
                        const button = document.createElement('button');
                        button.type = 'button';
                        button.className = 'list-group-item list-group-item-action py-2';
                        const label = type === 'vehicles'
                            ? `${item.brand_name} · ${item.name}${item.code ? ` (${item.code})` : ''}`
                            : `${item.code} · ${item.name}`;
                        button.textContent = label;
                        button.addEventListener('click', () => {
                            shopId.value = item.id;
                            search.value = label;
                            save.disabled = false;
                            results.replaceChildren();
                        });
                        results.appendChild(button);
                    });
                    if (!results.children.length) {
                        const empty = document.createElement('div');
                        empty.className = 'list-group-item text-secondary py-2';
                        empty.textContent = 'No active Shop candidate found.';
                        results.appendChild(empty);
                    }
                } catch (error) {
                    if (error.name !== 'AbortError') {
                        results.textContent = 'Candidate lookup failed. Try again.';
                    }
                }
            }, 250);
        });
    });
});
