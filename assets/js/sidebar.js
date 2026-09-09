(() => {
    'use strict';
    const button = document.querySelector('[data-sidebar-compact-toggle]');
    if (!button) return;

    const compactWidth = 72;
    const expandedWidth = 240;
    let dragStartX = 0;
    let dragStartWidth = 0;
    let dragged = false;

    document.querySelectorAll('[data-sidebar] .nav-link[title]').forEach((link) => {
        link.removeAttribute('title');
    });

    const sync = () => {
        const compact = document.body.classList.contains('sidebar-compact');
        button.setAttribute('aria-expanded', compact ? 'false' : 'true');
        button.setAttribute('aria-label', compact ? 'Expand sidebar' : 'Collapse sidebar');
        button.removeAttribute('title');
    };

    button.addEventListener('click', () => {
        if (dragged) {
            dragged = false;
            return;
        }
        document.body.classList.toggle('sidebar-compact');
        document.body.style.removeProperty('--brix-sidebar-width');
        try {
            localStorage.setItem('brix-sidebar-compact', document.body.classList.contains('sidebar-compact') ? '1' : '0');
        } catch (_) {}
        sync();
        window.dispatchEvent(new Event('resize'));
    });

    button.addEventListener('pointerdown', (event) => {
        if (event.button !== 0) return;
        dragStartX = event.clientX;
        dragStartWidth = document.querySelector('[data-sidebar]').getBoundingClientRect().width;
        dragged = false;
        button.setPointerCapture(event.pointerId);
        document.body.classList.add('sidebar-dragging');
    });

    button.addEventListener('pointermove', (event) => {
        if (!button.hasPointerCapture(event.pointerId)) return;
        const delta = event.clientX - dragStartX;
        if (Math.abs(delta) > 3) dragged = true;
        if (!dragged) return;
        const width = Math.min(expandedWidth, Math.max(compactWidth, dragStartWidth + delta));
        document.body.style.setProperty('--brix-sidebar-width', `${width}px`);
        window.dispatchEvent(new Event('resize'));
    });

    const finishDrag = (event) => {
        if (!button.hasPointerCapture(event.pointerId)) return;
        button.releasePointerCapture(event.pointerId);
        document.body.classList.remove('sidebar-dragging');
        if (!dragged) return;

        const width = document.querySelector('[data-sidebar]').getBoundingClientRect().width;
        const compact = width < (compactWidth + expandedWidth) / 2;
        document.body.classList.toggle('sidebar-compact', compact);
        document.body.style.removeProperty('--brix-sidebar-width');
        try { localStorage.setItem('brix-sidebar-compact', compact ? '1' : '0'); } catch (_) {}
        sync();
        window.dispatchEvent(new Event('resize'));
    };

    button.addEventListener('pointerup', finishDrag);
    button.addEventListener('pointercancel', finishDrag);

    document.querySelector('[data-sidebar]')?.addEventListener('click', (event) => {
        if (!document.body.classList.contains('sidebar-compact')) return;
        const navLink = event.target.closest('.nav-link');
        if (!navLink) return;

        document.body.classList.remove('sidebar-compact');
        try { localStorage.setItem('brix-sidebar-compact', '0'); } catch (_) {}
        sync();
        window.dispatchEvent(new Event('resize'));
    });

    sync();
})();
