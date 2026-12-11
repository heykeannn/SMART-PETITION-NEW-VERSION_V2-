document.addEventListener('DOMContentLoaded', () => {
    const dialog = document.getElementById('paymongoConfirm');
    const form = document.getElementById('paymongoForm');
    if (!dialog || !form) return;

    const setText = (id, value) => {
        const element = document.getElementById(id);
        if (element) element.textContent = value;
    };
    const pesos = value => `₱${Number(value || 0).toLocaleString('en-PH', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })}`;

    document.querySelectorAll('[data-paymongo-assessment]').forEach(button => {
        button.addEventListener('click', () => {
            document.getElementById('paymongoAssessment').value = button.dataset.paymongoAssessment;
            setText('paymongoReference', button.dataset.reference || '');
            setText('paymongoSubject', `${button.dataset.code || ''} — ${button.dataset.title || ''}`);
            setText('paymongoAssessed', pesos(button.dataset.assessed));
            setText('paymongoPaid', pesos(button.dataset.paid));
            setText('paymongoBalance', pesos(button.dataset.balance));
            setText('paymongoAmount', pesos(button.dataset.balance));
            dialog.showModal();
        });
    });

    document.getElementById('paymongoCancel')?.addEventListener('click', () => dialog.close());
    form.addEventListener('submit', () => {
        const submit = document.getElementById('paymongoProceed');
        if (submit) {
            submit.disabled = true;
            submit.textContent = 'Starting secure checkout…';
        }
    });
});
