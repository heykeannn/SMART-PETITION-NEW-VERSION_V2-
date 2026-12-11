(() => {
    const input = document.getElementById('paosControlSearch');
    const clear = document.getElementById('clearPaosControlSearch');
    const noMatch = document.getElementById('noPaosSearchMatch');
    const cards = [...document.querySelectorAll('.review_card[data-paos-control]')];
    if (!input || !clear || !noMatch) return;

    const filter = () => {
        const term = input.value.trim().toLowerCase();
        let visibleCount = 0;
        cards.forEach(card => {
            const matches = !term || (card.dataset.paosControl || '').toLowerCase().includes(term);
            card.hidden = !matches;
            if (matches) visibleCount++;
        });
        clear.hidden = term.length === 0;
        noMatch.hidden = term.length === 0 || visibleCount > 0;
    };

    input.addEventListener('input', filter);
    clear.addEventListener('click', () => {
        input.value = '';
        filter();
        input.focus();
    });
    filter();
})();
