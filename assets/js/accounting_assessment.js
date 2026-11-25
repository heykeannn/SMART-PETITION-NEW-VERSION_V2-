(function () {
    const basis = document.getElementById('basisSelect');
    if (!basis) return;
    const fixed = document.getElementById('fixedField');
    const hourly = document.getElementById('hourlyField');
    const rate = document.getElementById('rateInput');
    const hours = document.getElementById('hoursInput');
    function sync() {
        const isFixed = basis.value === 'fixed';
        fixed.hidden = !isFixed;
        hourly.hidden = isFixed;
        rate.required = isFixed;
        hours.required = !isFixed;
    }
    basis.addEventListener('change', sync);
    sync();
})();
