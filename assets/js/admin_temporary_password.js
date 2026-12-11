document.addEventListener('DOMContentLoaded', function () {
    let blockedPasswords = [];
    try {
        blockedPasswords = JSON.parse(document.querySelector('meta[name="temporary-password-blocklist"]')?.content || '[]');
    } catch (_) {}

    const sequences = ['01234567','12345678','23456789','98765432','87654321','76543210',
        'abcdefgh','bcdefghi','cdefghij','ijklmnop','mnopqrst','qrstuvwx',
        'zyxwvuts','ponmlkji','hgfedcba'];
    const temporaryHelp = 'Temporary password must contain at least 8 characters. The employee will be required to change it upon login.';
    const permanentHelp = 'Super Admin passwords must contain 12–72 characters with uppercase, lowercase, a number, and a special character.';

    function isPredictable(value) {
        const normalized = value.toLowerCase().replace(/[^a-z0-9]/g, '');
        return blockedPasswords.includes(normalized) || /(.)\1{7,}/.test(normalized)
            || /(?:password|welcome|letmein|qwerty|admin|changeme|temporary|evsu)/.test(normalized)
            || sequences.some(sequence => normalized.includes(sequence));
    }

    document.querySelectorAll('.js_management_password_form').forEach(function (form) {
        const password = form.querySelector('[name="password"]');
        const confirmation = form.querySelector('[name="confirm_password"]');
        const role = form.querySelector('[name="role"]');
        const help = form.querySelector('.temporary_password_help');
        const editing = Boolean(form.querySelector('[name="user_id"]')?.value);
        if (!password || !confirmation) return;

        function validate() {
            const value = password.value;
            const strict = role?.value === 'superadmin';
            const chars = Array.from(value).length;
            const bytes = new TextEncoder().encode(value).length;
            let error = '';
            if (!value && !editing) error = 'Enter a password.';
            else if (!value && editing) error = '';
            else if (strict && (chars < 12 || bytes > 72 || !/[A-Z]/.test(value) || !/[a-z]/.test(value)
                || !/[0-9]/.test(value) || !/[^A-Za-z0-9]/.test(value))) error = permanentHelp;
            else if (!strict && chars < 8) error = 'Temporary password must contain at least 8 characters.';
            else if (bytes > 72) error = 'Password must be no more than 72 bytes.';
            else if (!strict && isPredictable(value)) error = 'Choose a less common, predictable, or compromised password.';

            password.setCustomValidity(error);
            confirmation.setCustomValidity(password.value === confirmation.value ? '' : 'Temporary passwords do not match.');
            if (help) help.textContent = editing && !value ? 'Leave both password fields blank to preserve the existing password.' : (strict ? permanentHelp : temporaryHelp);
            password.minLength = strict ? 12 : 8;
            confirmation.minLength = strict ? 12 : 8;
        }

        password.addEventListener('input', validate);
        confirmation.addEventListener('input', validate);
        role?.addEventListener('change', validate);
        form.addEventListener('submit', function (event) {
            validate();
            if (!form.checkValidity()) {
                event.preventDefault();
                form.reportValidity();
            }
        });
        validate();
    });
});
