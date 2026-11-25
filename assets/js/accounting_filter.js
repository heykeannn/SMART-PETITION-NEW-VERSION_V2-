(() => {
    const search = document.getElementById('searchInput');
    const status = document.getElementById('statusFilter');
    if (!search || !status) return;
    const filter = () => document.querySelectorAll('[data-assessment-status]').forEach(row => {
        row.hidden = !row.textContent.toLowerCase().includes(search.value.toLowerCase())
            || (status.value !== '' && row.dataset.assessmentStatus !== status.value);
    });
    search.addEventListener('input', filter);
    status.addEventListener('change', filter);
})();
