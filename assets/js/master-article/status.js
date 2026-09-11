(() => {
    'use strict';

    const setBadge = (badgeContainer, active) => {
        if (!badgeContainer) return;

        badgeContainer.innerHTML = active
            ? '<span class="badge bg-success-lt text-success">Active</span>'
            : '<span class="badge bg-secondary-lt text-secondary">Inactive</span>';
    };

    const confirmStatusChange = (nextActive) => new Promise((resolve) => {
        const modalElement = document.getElementById('article-status-confirm-modal');
        const message = modalElement?.querySelector('[data-article-status-confirm-message]');
        const confirmButton = modalElement?.querySelector('[data-article-status-confirm-action]');
        const ModalConstructor = typeof tabler !== 'undefined' && tabler.Modal
            ? tabler.Modal
            : (typeof bootstrap !== 'undefined' ? bootstrap.Modal : null);

        if (!modalElement || !message || !confirmButton || !ModalConstructor) {
            resolve(false);
            return;
        }

        message.textContent = nextActive
            ? 'Are you sure you want to activate this article?'
            : 'Are you sure you want to deactivate this article?';
        confirmButton.textContent = nextActive ? 'Activate' : 'Deactivate';
        confirmButton.className = `btn ${nextActive ? 'btn-primary' : 'btn-danger'}`;

        const modal = ModalConstructor.getOrCreateInstance(modalElement);
        let confirmed = false;
        const handleConfirm = () => {
            confirmed = true;
            modal.hide();
        };
        const handleHidden = () => {
            confirmButton.removeEventListener('click', handleConfirm);
            resolve(confirmed);
        };

        confirmButton.addEventListener('click', handleConfirm, { once: true });
        modalElement.addEventListener('hidden.bs.modal', handleHidden, { once: true });
        modal.show();
    });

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
        } catch (error) {
            toggle.checked = !nextActive;
            window.alert(error instanceof Error ? error.message : 'Failed to update article status.');
        } finally {
            toggle.disabled = false;
        }
    });
})();
