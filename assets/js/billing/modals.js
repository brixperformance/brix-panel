(function () {
    function openModal(modal) {
        if (modal) modal.classList.add('visible');
    }

    function closeModal(modal) {
        if (modal) modal.classList.remove('visible');
    }

    document.querySelectorAll('.modal').forEach((modal) => {
        modal.addEventListener('click', (event) => {
            if (event.target === modal) closeModal(modal);
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            document.querySelectorAll('.modal.visible').forEach(closeModal);
        }
    });

    const createCustomerModal = document.getElementById('create-billing-customer-modal');
    const createCustomerForm = document.getElementById('create-billing-customer-form');
    document.getElementById('add-billing-customer-btn')?.addEventListener('click', () => {
        createCustomerForm?.reset();
        const id = document.getElementById('create-billing-customer-id');
        if (id) id.value = '0';
        openModal(createCustomerModal);
        document.getElementById('create-billing-customer-name')?.focus();
    });

    const editCustomerModal = document.getElementById('edit-billing-customer-modal');
    document.querySelectorAll('.edit-billing-customer-btn').forEach((button) => {
        const sticker = document.createElement('a');
        sticker.className = 'btn btn-sm btn-outline-info';
        sticker.href = '/billing/customers/sticker?id=' + encodeURIComponent(button.dataset.id || '');
        sticker.target = '_blank';
        sticker.rel = 'noopener';
        sticker.textContent = 'Sticker';
        button.before(sticker);
        button.addEventListener('click', () => {
            const fields = {
                id: button.dataset.id,
                legacy: button.dataset.legacyId,
                name: button.dataset.name,
                phone: button.dataset.phone,
                address: button.dataset.address,
                postal: button.dataset.postalCode,
                tax: button.dataset.taxId,
                discount: button.dataset.discount,
                notes: button.dataset.notes,
            };
            Object.entries(fields).forEach(([key, value]) => {
                const input = document.getElementById('edit-billing-customer-' + key);
                if (input) input.value = value || '';
            });
            openModal(editCustomerModal);
            document.getElementById('edit-billing-customer-name')?.focus();
        });
    });

    document.querySelectorAll('.close-billing-customer-modal').forEach((button) => {
        button.addEventListener('click', () => closeModal(document.getElementById(button.dataset.modal || '')));
    });

    const paymentModal = document.getElementById('billing-payment-modal');
    const paymentInvoice = document.getElementById('payment-invoice');
    const paymentAmount = document.getElementById('payment-amount');
    const syncPaymentAmount = () => {
        const option = paymentInvoice?.options[paymentInvoice.selectedIndex];
        if (paymentAmount && option?.dataset.balance) paymentAmount.value = String(Math.round(Number(option.dataset.balance) || 0));
    };
    document.getElementById('record-billing-payment-btn')?.addEventListener('click', () => {
        openModal(paymentModal);
        paymentInvoice?.focus();
    });
    document.getElementById('cancel-billing-payment-btn')?.addEventListener('click', () => closeModal(paymentModal));
    paymentInvoice?.addEventListener('change', syncPaymentAmount);
    if (paymentModal?.dataset.openOnLoad === '1') {
        syncPaymentAmount();
        openModal(paymentModal);
    }

    const exportModal = document.getElementById('billing-export-modal');
    const exportForm = exportModal?.querySelector('form');
    if (exportForm && !exportForm.querySelector('[name="format"]')) {
        const formatRow = document.createElement('div');
        formatRow.className = 'form-row';
        formatRow.innerHTML = '<label for="billing-export-format">File Format</label><select id="billing-export-format" name="format"><option value="xlsx">Excel Workbook (.xlsx)</option><option value="csv">CSV (.csv)</option></select>';
        exportForm.querySelector('.alert')?.before(formatRow);
        const heading = exportModal.querySelector('h3');
        if (heading) heading.textContent = 'Generate Accounting Export';
    }
    document.getElementById('generate-billing-export-btn')?.addEventListener('click', () => openModal(exportModal));
    document.getElementById('cancel-billing-export-btn')?.addEventListener('click', () => closeModal(exportModal));
    if (exportModal?.dataset.openOnLoad === '1') openModal(exportModal);
})();
