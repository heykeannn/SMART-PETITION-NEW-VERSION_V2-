(() => {
    const icons = {
        'dashboard': ['student', 'dashboard.svg'],
        'apply for petition': ['student', 'apply-petition.svg'],
        'my petition': ['student', 'my-petition.svg'],
        'payment assessment': ['student', 'payment-assessment.svg'],
    };

    const base = (document.querySelector('meta[name="app-base"]')?.content || '').replace(/\/$/, '');
    const pathFor = ([directory, filename]) => `${base}/assets/icons/${directory}/${filename}`;

    document.querySelectorAll('.sidebar_nav').forEach((nav) => {
        nav.querySelectorAll(':scope > button, :scope > a, :scope > form > button').forEach((item) => {
            if (item.querySelector('.student_nav_icon')) return;
            const label = item.textContent.replace(/\s+/g, ' ').trim().replace(/[⌄▼]+$/u, '').trim();
            const icon = icons[label.toLocaleLowerCase()];
            if (!icon) return;

            const iconSlot = document.createElement('span');
            iconSlot.className = 'student_nav_icon';
            iconSlot.setAttribute('aria-hidden', 'true');
            const image = document.createElement('img');
            image.src = pathFor(icon);
            image.alt = '';
            iconSlot.append(image);

            const labelSlot = document.createElement('span');
            labelSlot.className = 'student_nav_label';
            while (item.firstChild) labelSlot.append(item.firstChild);
            item.append(iconSlot, labelSlot);
        });
    });
})();
