document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form.js_management_password_form').forEach(form => {
        const role = form.querySelector('select[name="role"]');
        const field = form.querySelector('[data-employee-department]');
        const department = field?.querySelector('select');
        if (!role || !department) return;
        function updateDepartment() {
            const director = role.value === 'campus_director';
            field.hidden = director;
            department.disabled = director;
            department.required = role.value === 'department_head';
            if (director) department.value = '';
        }
        role.addEventListener('change', updateDepartment);
        updateDepartment();
    });
});
