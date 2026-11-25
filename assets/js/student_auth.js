document.querySelectorAll('.password_toggle').forEach(button => {
    button.addEventListener('click', () => {
        const input = document.getElementById(button.getAttribute('aria-controls'));
        const visible = input.type === 'password';
        input.type = visible ? 'text' : 'password';
        const icon = button.querySelector('img');
        icon.src = visible ? icon.dataset.hideSrc : icon.dataset.showSrc;
        button.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
        button.setAttribute('aria-pressed', String(visible));
    });
});
