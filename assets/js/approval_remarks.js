(() => {
    const rejectionMessage = 'Please provide a reason for rejecting this petition.';

    document.querySelectorAll('[data-approval-form]').forEach((form) => {
        const remarks = form.querySelector('[data-approval-remarks]');
        if (!remarks) return;
        const chips = Array.from(form.querySelectorAll('[data-approval-suggestion]'));
        const suggestions = chips.map((chip) => chip.dataset.approvalSuggestion.trim().toLocaleLowerCase());
        let clickedSubmitter = null;

        const syncChips = () => {
            chips.forEach((chip) => {
                chip.setAttribute('aria-pressed', String(chip.dataset.approvalSuggestion === remarks.value));
            });
        };

        chips.forEach((chip) => chip.addEventListener('click', () => {
            remarks.value = chip.dataset.approvalSuggestion;
            remarks.setCustomValidity('');
            syncChips();
            remarks.focus();
        }));
        remarks.addEventListener('input', () => {
            remarks.setCustomValidity('');
            syncChips();
        });
        form.querySelectorAll('button[type="submit"][name="decision"]').forEach((button) => {
            button.addEventListener('click', () => {
                clickedSubmitter = button;
                remarks.setCustomValidity('');
            });
        });
        form.addEventListener('submit', (event) => {
            const submitter = event.submitter || clickedSubmitter;
            clickedSubmitter = null;
            remarks.setCustomValidity('');
            if (!submitter || submitter.value !== 'rejected') return;
            const reason = remarks.value.trim().toLocaleLowerCase();
            if (!reason || suggestions.includes(reason)) {
                event.preventDefault();
                remarks.setCustomValidity(rejectionMessage);
                remarks.reportValidity();
                remarks.focus();
                return;
            }
            if (submitter.dataset.confirmReject && !window.confirm(submitter.dataset.confirmReject)) {
                event.preventDefault();
            }
        });
    });
})();
