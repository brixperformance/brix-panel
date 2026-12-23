(() => {
    'use strict';

    const setBadge = (badgeContainer, active) => {
        if (!badgeContainer) return;

        badgeContainer.innerHTML = active
            ? '<span class="iu-badge iu-success">Active</span>'
            : '<span class="iu-badge iu-neutral">Inactive</span>';
    };

    const confirmStatusChange = async active => {
        const action = active ? 'Activate' : 'Deactivate';
        const result = await IntegroUI.showActionDialog({
            title: action + ' article?', icon: 'warning', showCancelButton: true,
            confirmButtonText: action, destructive: !active
        });
        return result.isConfirmed;
    };

    document.addEventListener('change', async (event) => {
        const toggle = event.target.closest('[data-article-status-toggle]');
        if (!toggle) return;

        const control = toggle.closest('[data-article-status-control]');
        const badge = control?.querySelector('[data-article-status-badge]');
        const nextActive = toggle.checked;

        toggle.disabled = true;
        const confirmed = await confirmStatusChange(nextActive);

        if (!confirmed) {
            toggle.checked = !nextActive;
            toggle.disabled = false;
            return;
        }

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
            await IntegroUI.showActionDialog({title: 'Status updated', icon: 'success'});
        } catch (error) {
            toggle.checked = !nextActive;
            await IntegroUI.showActionDialog({title: 'Update failed', text: error.message, icon: 'error'});
        } finally {
            toggle.disabled = false;
        }
    });
})();
