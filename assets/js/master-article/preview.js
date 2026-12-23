document.addEventListener('DOMContentLoaded', () => {
    const dialog = document.getElementById('article-preview');
    const preview = window.IntegroUI?.get(dialog);
    if (!preview) return;

    const form = document.querySelector('[data-master-article-form]');
    const blocks = form?.querySelector('#detail-blocks');
    let code, timer, legacyRendererReady = false;

    async function render({locale, signal}) {
        const body = new URLSearchParams({preview_language: locale});
        if (form) {
            // FormData includes the editor's bilingual blocks and BRIX-specific CTA fields.
            for (const [name, value] of new FormData(form)) {
                if (typeof value === 'string') body.append(name, value);
            }
        } else {
            body.set('preview_code', code);
        }
        const response = await fetch('/master-article/preview', {
            method: 'POST', body, signal, redirect: 'error'
        });
        if (!response.ok) throw new Error('Preview request failed');
        return response.text();
    }

    // Keep the inline v0.5 renderer usable while older CDN responses are cached.
    if (!preview.open) {
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'iu-btn iu-small';
        close.textContent = 'Close preview';
        close.onclick = () => dialog.close();
        dialog.querySelector('.iu-split > .iu-stack').hidden = true;
        dialog.querySelector('.iu-between > button').replaceWith(close);
        const frame = dialog.querySelector('iframe');
        frame.setAttribute('sandbox', 'allow-same-origin');
        frame.addEventListener('load', () => {
            const doc = frame.contentDocument;
            doc?.addEventListener('click', event => {
                const link = event.target.closest('a');
                if (!link) return;
                event.preventDefault();
                if (link.hash) doc.getElementById(link.hash.slice(1))?.scrollIntoView();
            });
            doc?.addEventListener('keydown', event => {
                if (event.key === 'Escape') dialog.close();
            });
        });
        dialog.style.width = 'min(96vw, 1440px)';
        dialog.querySelector('.iu-device').style.height = '70dvh';
    }

    document.addEventListener('click', event => {
        const trigger = event.target.closest('[data-article-preview]');
        if (!trigger) return;
        code = trigger.dataset.articlePreview;
        const locale = blocks?.querySelector('.iu-block-rows')?.lang || 'en';
        if (preview.open) {
            preview.open({locale, render});
        } else {
            dialog.showModal();
            preview.device(window.innerWidth < 600 ? 390 : 1440);
            preview.select(locale);
            if (!legacyRendererReady) {
                preview.setRenderer(render);
                legacyRendererReady = true;
            }
        }
    });

    function scheduleRefresh() {
        if (!dialog.open) return;
        clearTimeout(timer);
        timer = setTimeout(() => {
            if (dialog.open) preview.refresh();
        }, 350);
    }
    dialog.addEventListener('close', () => {
        // Switching between full and split views reopens the dialog immediately.
        if (!dialog.open) clearTimeout(timer);
    });
    for (const type of ['input', 'change', 'iu:change']) form?.addEventListener(type, scheduleRefresh);
    blocks?.addEventListener('iu:locale', event => {
        clearTimeout(timer);
        if (dialog.open) preview.select(event.detail.code);
    });
});
