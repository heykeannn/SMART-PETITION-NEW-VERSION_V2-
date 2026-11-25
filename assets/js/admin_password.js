// Delegation also supports password controls inserted into modal forms later.
document.addEventListener('click', function(event) {
    const toggle = event.target.closest('.employee_password_toggle');
    if (!toggle) return;

    const field = toggle.closest('.employee_password_field')?.querySelector('input');
    if (!field) return;

    const visible = field.type === 'password';
    field.type = visible ? 'text' : 'password';
    const base = document.querySelector('meta[name="app-base"]')?.content || '';
    toggle.querySelector('img').src = base + '/assets/icons/' + (visible ? 'hidepass.png' : 'showpass.png');
    toggle.setAttribute('aria-pressed', String(visible));
    toggle.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
});
