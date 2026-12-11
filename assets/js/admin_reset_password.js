document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('resetPasswordModal');
    const form = document.getElementById('resetPasswordForm');
    if (!modal || !form) return;

    const userId = document.getElementById('resetUserId');
    const employeeName = document.getElementById('resetEmployeeName');
    const employeeEmail = document.getElementById('resetEmployeeEmail');
    const password = document.getElementById('resetTemporaryPassword');
    const confirmation = document.getElementById('resetConfirmPassword');
    const errorMessage = document.getElementById('resetPasswordError');
    const submitButton = document.getElementById('confirmPasswordReset');
    let opener = null;
    let isSubmitting = false;
    const blockedPasswords = (() => {
        try {
            return JSON.parse(document.querySelector('meta[name="temporary-password-blocklist"]')?.content || '[]');
        } catch (_) {
            return [];
        }
    })();

    // Ensure modal starts hidden
    modal.hidden = true;
    modal.classList.remove('show');
    document.body.classList.remove('reset_modal_open');

    function closeModal() {
        if (isSubmitting) return;
        modal.classList.remove('show');
        modal.hidden = true;
        document.body.classList.remove('reset_modal_open');
        form.reset();
        confirmation.setCustomValidity('');
        errorMessage.hidden = true;
        errorMessage.textContent = '';
        if (submitButton) {
            submitButton.disabled = false;
            submitButton.textContent = 'Confirm Reset';
        }
        form.querySelectorAll('.employee_password_field input').forEach(function (field) {
            field.type = 'password';
        });
        form.querySelectorAll('.employee_password_toggle').forEach(function (toggle) {
            const base = document.querySelector('meta[name="app-base"]')?.content || '';
            const img = toggle.querySelector('img');
            if (img) img.src = base + '/assets/icons/showpass.png';
            toggle.setAttribute('aria-pressed', 'false');
            toggle.setAttribute('aria-label', 'Show password');
        });
        if (opener) opener.focus();
    }

    document.querySelectorAll('.js_reset_password').forEach(function (button) {
        button.addEventListener('click', function () {
            opener = button;
            userId.value = button.dataset.userId || '';
            employeeName.textContent = button.dataset.employeeName || '';
            employeeEmail.textContent = button.dataset.employeeEmail || '';
            modal.hidden = false;
            modal.classList.add('show');
            document.body.classList.add('reset_modal_open');
            password.focus();
        });
    });

    document.querySelectorAll('.js_close_reset').forEach(function (button) {
        button.addEventListener('click', closeModal);
    });

    modal.addEventListener('click', function (event) {
        if (event.target === modal) closeModal();
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && (!modal.hidden || modal.classList.contains('show'))) {
            closeModal();
        }
    });

    function validateConfirmation() {
        confirmation.setCustomValidity(password.value === confirmation.value ? '' : 'Temporary passwords do not match.');
    }

    function validatePasswordPolicy() {
        const value = password.value;
        const characters = Array.from(value).length;
        const bytes = new TextEncoder().encode(value).length;
        const normalized = value.toLowerCase().replace(/[^a-z0-9]/g, '');
        const predictableSequences = ['01234567','12345678','23456789','98765432','87654321','76543210',
            'abcdefgh','bcdefghi','cdefghij','ijklmnop','mnopqrst','qrstuvwx',
            'zyxwvuts','ponmlkji','hgfedcba'];
        if (characters === 0) {
            errorMessage.textContent = 'Enter a temporary password.';
            errorMessage.hidden = false;
            return false;
        }
        if (characters < 8) {
            errorMessage.textContent = 'Temporary password must contain at least 8 characters.';
            errorMessage.hidden = false;
            return false;
        }
        if (bytes > 72) {
            errorMessage.textContent = 'Temporary password must be no more than 72 bytes.';
            errorMessage.hidden = false;
            return false;
        }
        if (blockedPasswords.includes(normalized) || /(.)\1{7,}/.test(normalized)
            || /(?:password|welcome|letmein|qwerty|admin|changeme|temporary|evsu)/.test(normalized)
            || predictableSequences.some(sequence => normalized.includes(sequence))) {
            errorMessage.textContent = 'Choose a less common, predictable, or compromised password.';
            errorMessage.hidden = false;
            return false;
        }
        if (value !== confirmation.value) {
            errorMessage.textContent = 'Temporary passwords do not match.';
            errorMessage.hidden = false;
            return false;
        }
        errorMessage.hidden = true;
        errorMessage.textContent = '';
        return true;
    }

    password.addEventListener('input', function () {
        validateConfirmation();
        validatePasswordPolicy();
    });
    confirmation.addEventListener('input', function () {
        validateConfirmation();
        validatePasswordPolicy();
    });
    form.addEventListener('submit', function (event) {
        if (isSubmitting) {
            event.preventDefault();
            return;
        }
        validateConfirmation();
        if (!form.checkValidity() || !validatePasswordPolicy()) {
            event.preventDefault();
            form.reportValidity();
            return;
        }
        isSubmitting = true;
        if (submitButton) {
            submitButton.disabled = true;
            submitButton.textContent = 'Resetting…';
        }
    });
});
