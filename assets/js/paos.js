(() => {
    document.querySelectorAll('[data-paos-dismiss]').forEach((button) => {
        button.addEventListener('click', () => {
            const notice = button.closest('[data-paos-notice]');
            if (notice) notice.hidden = true;
        });
    });

    const control = document.getElementById('control_no');
    if (control) {
        control.addEventListener('input', () => {
            const start = control.selectionStart;
            control.value = control.value.toUpperCase();
            if (start !== null) control.setSelectionRange(start, start);
        });
    }
})();
