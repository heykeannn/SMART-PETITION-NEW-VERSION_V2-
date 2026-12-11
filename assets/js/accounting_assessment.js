(function () {
    const form = document.getElementById('assessmentForm');
    if (!form) return;
    const weeksInput = document.getElementById('weeksInput');
    const formula = document.getElementById('formulaPreview');
    const rawTotal = document.getElementById('rawTotalPreview');
    const roundedTotal = document.getElementById('totalPreview');
    const allocation = document.getElementById('allocationPreview');
    const typeInput = document.getElementById('subjectTypeInput');
    const submit = form.querySelector('button[type="submit"]');
    const help = document.getElementById('calculationHelp');
    if (!weeksInput || !formula || !rawTotal || !roundedTotal || !allocation) return;

    const rateCents = BigInt(form.dataset.rateCents || '0');
    const unitsTenths = BigInt(form.dataset.unitsTenths || '0');
    const count = Number.parseInt(form.dataset.petitionerCount || '0', 10);
    let serverError = form.dataset.serverError || '';

    function grouped(value) {
        return value.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    }

    function scaledMoney(value, denominator, decimals) {
        const whole = value / denominator;
        const fraction = (value % denominator).toString().padStart(decimals, '0');
        return '₱' + grouped(whole.toString()) + '.' + fraction;
    }

    function moneyFromCents(cents) {
        return scaledMoney(cents,100n,2);
    }

    function updatePreview() {
        const type = typeInput ? typeInput.value : form.dataset.subjectType || '';
        const multiplier = type === 'LEC' ? 115n : (type === 'LAB' ? 120n : 0n);
        const weekText = weeksInput.value.trim();
        let error = form.dataset.blocker || '';
        if (!error && !multiplier) error = 'Select Lecture or Laboratory based on the actual subject classification.';
        if (!error && (!/^[1-9][0-9]{0,4}$/.test(weekText) || Number(weekText) > 65535)) error = 'Enter a positive whole number of weeks (1–65535).';
        if (!error && (rateCents < 1n || unitsTenths < 1n || count < 1)) error = 'A positive instructor rate, valid units, and eligible petitioners are required.';
        const numerator = !error ? rateCents * unitsTenths * BigInt(weekText) * multiplier : 0n;
        const cents = (numerator + 500n) / 1000n;
        if (!error && (cents < BigInt(count) || cents > 999999999999n || numerator > 9223372036854775807n)) error = 'The assessment must be within the supported range and allocate at least one centavo per petitioner.';
        document.getElementById('confirmedSubjectType').textContent = type || 'Awaiting Accounting selection';
        document.getElementById('petitionSubjectType').textContent = type || 'Needs Accounting clarification';
        document.getElementById('subjectMultiplier').textContent = multiplier ? (Number(multiplier) / 100).toFixed(2) : 'Select subject type';
        submit.disabled = Boolean(error);
        help.textContent = serverError || error || 'Financial inputs are valid. Calculate & Save Draft to persist the server-validated assessment.';
        help.classList.toggle('assessment_warning', Boolean(serverError || error));
        if (error) {
            formula.textContent = '—';
            rawTotal.textContent = '—';
            roundedTotal.textContent = '—';
            allocation.textContent = '—';
            return;
        }
        const units = (unitsTenths / 10n).toString() + (unitsTenths % 10n === 0n ? '' : '.' + (unitsTenths % 10n).toString());
        const rate = moneyFromCents(rateCents);
        formula.textContent = `${type}. ${rate} × ${units} units × ${weekText} weeks × ${(Number(multiplier) / 100).toFixed(2)} = ${moneyFromCents(cents)}`;
        rawTotal.textContent = scaledMoney(numerator,100000n,5);
        roundedTotal.textContent = moneyFromCents(cents);

        const base = cents / BigInt(count);
        const remainder = Number(cents % BigInt(count));
        const parts = [];
        if (remainder > 0) parts.push(`${moneyFromCents(base + 1n)} × ${remainder}`);
        if (count - remainder > 0) parts.push(`${moneyFromCents(base)} × ${count - remainder}`);
        allocation.textContent = parts.join('; ');
    }

    function inputChanged() { serverError = ''; updatePreview(); }
    weeksInput.addEventListener('input',inputChanged);
    typeInput?.addEventListener('change',inputChanged);
    updatePreview();
})();
