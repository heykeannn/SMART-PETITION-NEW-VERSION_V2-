(() => {
    const modal = document.getElementById('accountingPaymentModal');
    const summary = document.getElementById('accountingPaymentSummary');
    const records = document.getElementById('accountingPaymentRecords');
    const certification = document.getElementById('accountingPetitionCertification');
    if (!modal || !summary || !records || !certification) return;

    const addPair = (list, label, value, prominent = false) => {
        const term = document.createElement('dt');
        const detail = document.createElement('dd');
        term.textContent = label;
        detail.textContent = value || '—';
        if (prominent) {
            term.className = 'accounting_payment_confirmed_label';
            detail.className = 'accounting_payment_confirmed_amount';
        }
        list.append(term, detail);
    };

    document.querySelectorAll('.accounting_view_details').forEach(button => {
        button.addEventListener('click', () => {
            let data;
            try { data = JSON.parse(button.dataset.paymentDetails || '{}'); } catch (_) { return; }

            summary.replaceChildren();
            [
                ['Student', data.student], ['Student ID', data.student_id],
                ['Petition reference', data.petition], ['Subject', data.subject],
                ['Required amount', `₱${data.required || '0.00'}`],
                ['Confirmed amount', `₱${data.confirmed || '0.00'}`],
                ['Remaining balance', `₱${data.balance || '0.00'}`],
                ['Payment method', data.method], ['Accounting payment status', data.status],
            ].forEach(([label, value]) => addPair(summary, label, value, label === 'Confirmed amount'));
            certification.textContent = data.petition_certification || '—';

            records.replaceChildren();
            (Array.isArray(data.payments) ? data.payments : []).forEach(payment => {
                const card = document.createElement('article');
                card.className = 'accounting_payment_record_card';
                const heading = document.createElement('div');
                heading.className = 'accounting_payment_record_heading';
                const method = document.createElement('strong');
                method.textContent = payment.method || 'Payment';
                const amount = document.createElement('strong');
                amount.textContent = `₱${payment.amount || '0.00'}`;
                const badge = document.createElement('span');
                badge.className = `accounting_payment_status_badge is_${payment.status_type || 'pending'}`;
                badge.textContent = payment.status || 'Status unavailable';
                heading.append(method, amount, badge);
                card.append(heading);

                const details = document.createElement('dl');
                details.className = 'accounting_payment_record_details';
                if (payment.method === 'GCash') addPair(details, 'Transaction reference', payment.reference);
                if (payment.method === 'Cash') addPair(details, 'OR number', payment.or_number);
                if (payment.rejection_reason) addPair(details, 'Rejection reason', payment.rejection_reason);
                if (details.childElementCount) card.append(details);

                if (payment.method === 'GCash' && payment.receipt_url) {
                    const receiptSection = document.createElement('div');
                    receiptSection.className = 'accounting_payment_receipt_section';
                    const receiptLabel = document.createElement('strong');
                    receiptLabel.textContent = 'Receipt';
                    const receipt = document.createElement('a');
                    receipt.className = 'accounting_payment_receipt_button';
                    receipt.href = payment.receipt_url;
                    receipt.target = '_blank';
                    receipt.rel = 'noopener';
                    receipt.textContent = 'View uploaded receipt';
                    receiptSection.append(receiptLabel, receipt);
                    card.append(receiptSection);
                }
                records.append(card);
            });
            modal.showModal();
        });
    });

    modal.querySelectorAll('[data-close-payment-modal]').forEach(button => button.addEventListener('click', () => modal.close()));
    modal.addEventListener('click', event => { if (event.target === modal) modal.close(); });
})();
