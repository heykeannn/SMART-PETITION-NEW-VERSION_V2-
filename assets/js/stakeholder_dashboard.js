document.addEventListener('DOMContentLoaded', () => {
    const table = document.querySelector('table.reports_table');
    const container = table?.closest('.table_card_container');
    if (!container) return;
    const rows = Array.from(table.tBodies[0]?.rows || []).filter(row => row.querySelector('.ref_code'));
    const search = container.querySelector('.search_box input');
    const status = container.querySelector('#statusFilter');
    const info = container.querySelector('.footer_info');
    const pageLabel = container.querySelector('.page_num');
    const buttons = container.querySelectorAll('.pagination .page_btn');
    const size = 10;
    let current = 1;
    if (search) search.setAttribute('aria-label', 'Search reference or subject');
    if (status) status.setAttribute('aria-label', 'Filter petition status');
    buttons[0]?.setAttribute('aria-label', 'Previous page');
    buttons[1]?.setAttribute('aria-label', 'Next page');
    function render() {
        const term = (search?.value || '').trim().toLocaleLowerCase();
        const selected = status?.value || '';
        const matching = rows.filter(row => {
            const reference = row.querySelector('.ref_code')?.textContent || '';
            const subject = row.querySelector('.subject_cell')?.textContent || '';
            const state = row.querySelector('.status_badge')?.textContent.trim() || '';
            return (reference + ' ' + subject).toLocaleLowerCase().includes(term) && (!selected || state === selected);
        });
        const pages = Math.max(1, Math.ceil(matching.length / size));
        current = Math.min(current, pages);
        const visible = new Set(matching.slice((current - 1) * size, current * size));
        rows.forEach(row => { row.hidden = !visible.has(row); row.style.display = row.hidden ? 'none' : ''; });
        if (info) info.textContent = `Showing ${visible.size} of ${matching.length} petition group(s)`;
        if (pageLabel) pageLabel.textContent = `${current} / ${pages}`;
        if (buttons[0]) buttons[0].disabled = current <= 1;
        if (buttons[1]) buttons[1].disabled = current >= pages;
    }
    search?.addEventListener('input', () => { current = 1; render(); });
    status?.addEventListener('change', () => { current = 1; render(); });
    buttons[0]?.addEventListener('click', () => { current--; render(); });
    buttons[1]?.addEventListener('click', () => { current++; render(); });
    render();
});
