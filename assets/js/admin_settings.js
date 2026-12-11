document.addEventListener('DOMContentLoaded', () => {
    const toggle = document.getElementById('requireEvsuEmail');
    const status = document.getElementById('settingStatus');
    const message = document.getElementById('saveMessage');
    if (!toggle || !status || !message) return;

    const render = enabled => {
        status.className = 'setting_status ' + (enabled ? 'enabled' : 'disabled');
        status.textContent = enabled
            ? 'Enabled: Only official EVSU email addresses are accepted.'
            : 'Disabled: Official EVSU and personal email addresses are accepted; personal-email accounts require Super Admin approval.';
    };

    toggle.addEventListener('change', async () => {
        const previous = !toggle.checked;
        toggle.disabled = true;
        message.className = 'save_message';
        message.textContent = 'Saving…';
        const data = new FormData();
        data.append('csrf', document.querySelector('meta[name="csrf-token"]').content);
        data.append('require_evsu_email', toggle.checked ? '1' : '0');
        try {
            const response = await fetch(appPath('/superadmin/update_settings.php'), {
                method: 'POST', body: data, credentials: 'same-origin', headers: {'Accept': 'application/json'}
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok || result.ok !== true) throw new Error(result.message || 'The setting could not be saved.');
            toggle.checked = result.enabled;
            render(result.enabled);
            message.className = 'save_message success';
            message.textContent = 'Setting saved successfully.';
        } catch (error) {
            toggle.checked = previous;
            render(previous);
            message.className = 'save_message error';
            message.textContent = error.message || 'The setting could not be saved. Please try again.';
        } finally {
            toggle.disabled = false;
        }
    });
});
