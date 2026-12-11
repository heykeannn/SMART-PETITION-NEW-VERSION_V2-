(() => {
    const icons = {
        'dashboard': ['superadmin', 'dashboard.svg'],
        'petition management': ['superadmin', 'petition-management.svg'],
        'petition groups': ['superadmin', 'petition-management.svg'],
        'back to petitions': ['superadmin', 'petition-management.svg'],
        'user management': ['superadmin', 'user-management.svg'],
        'curriculum & prerequisites': ['superadmin', 'curriculum-prerequisites.svg'],
        'workflow monitoring': ['superadmin', 'workflow-monitoring.svg'],
        'approval queue': ['employee', 'approval-requests.svg'],
        'reports & analytics': ['superadmin', 'reports-analytics.svg'],
        'reports': ['superadmin', 'reports-analytics.svg'],
        'system logs': ['superadmin', 'system-logs.svg'],
        'settings': ['superadmin', 'settings.svg'],
        'paos documents': ['superadmin', 'paos-documents.svg'],
        'subjects': ['employee', 'subject-management.svg'],
        'subject management': ['employee', 'subject-management.svg'],
        'instructors': ['employee', 'instructor-management.svg'],
        'instructor management': ['employee', 'instructor-management.svg'],
        'students': ['superadmin', 'user-management.svg'],
        'instructor rates': ['employee', 'payment-management.svg'],
        'assessments': ['employee', 'assessments.svg'],
        'payment verification': ['employee', 'payment-management.svg'],
        'logout': ['employee', 'logout.svg'],
    };

    const base = (document.querySelector('meta[name="app-base"]')?.content || '').replace(/\/$/, '');
    const pathFor = ([directory, filename]) => `${base}/assets/icons/${directory}/${filename}`;

    document.querySelectorAll('.sidebar_nav').forEach((nav) => {
        nav.querySelectorAll(':scope > button, :scope > a, :scope > form > button').forEach((item) => {
            if (item.querySelector('.employee_nav_icon, .superadmin_nav_icon')) return;
            const label = item.textContent.replace(/\s+/g, ' ').trim().replace(/[⌄▼]+$/u, '').trim();
            const icon = icons[label.toLocaleLowerCase()];
            if (!icon) return;

            const iconSlot = document.createElement('span');
            iconSlot.className = 'employee_nav_icon';
            iconSlot.setAttribute('aria-hidden', 'true');
            const image = document.createElement('img');
            image.src = pathFor(icon);
            image.alt = '';
            iconSlot.append(image);

            const labelSlot = document.createElement('span');
            labelSlot.className = 'employee_nav_label';
            while (item.firstChild) labelSlot.append(item.firstChild);
            item.append(iconSlot, labelSlot);
        });
    });
})();
