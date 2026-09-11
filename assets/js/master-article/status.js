(() => {
    'use strict';

    const setBadge = (badgeContainer, active) => {
        if (!badgeContainer) return;

        badgeContainer.innerHTML = active
            ? '<span class="badge bg-success-lt text-success">Active</span>'
            : '<span class="badge bg-secondary-lt text-secondary">Inactive</span>';
    };

    document.addEventListener('change', async (event) => {
        const toggle = event.target.closest('[data-article-status-toggle]');
        if (!toggle) return;

        const control = toggle.closest('[data-article-status-control]');
        const badge = control?.querySelector('[data-article-status-badge]');
        const nextActive = toggle.checked;
        const confirmationMessage = nextActive
            ? 'Are you sure you want to activate this article?'
            : 'Are you sure you want to deactivate this article?';

        if (!window.confirm(confirmationMessage)) {
            toggle.checked = !nextActive;
            return;
        }

        toggle.disabled = true;

        try {
            const body = new URLSearchParams({
                code: toggle.dataset.articleCode || '',
                status: nextActive ? 'Y' : 'N',
                csrf_token: toggle.dataset.csrfToken || '',
            });
            const response = await fetch('/master-article/status', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                },
                body: body.toString(),
            });
            const result = await response.json().catch(() => ({}));

            if (!response.ok || !result.ok) {
                throw new Error(result.message || 'Failed to update article status.');
            }

            setBadge(badge, result.status === 'Y');
        } catch (error) {
            toggle.checked = !nextActive;
            window.alert(error instanceof Error ? error.message : 'Failed to update article status.');
        } finally {
            toggle.disabled = false;
        }
    });
})();
