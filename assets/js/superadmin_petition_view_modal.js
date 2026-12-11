document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('petitionViewModal');
    const content = document.getElementById('petitionViewContent');
    if (!modal || !content) return;

    const closeButtons = modal.querySelectorAll('[data-close-petition-view]');
    const closeIcon = modal.querySelector('.petition_view_close');
    let returnFocus = null;
    let previousOverflow = '';
    let requestController = null;

    const close = () => {
        if (modal.hidden) return;
        modal.hidden = true;
        if (requestController) requestController.abort();
        requestController = null;
        document.body.style.overflow = previousOverflow;
        if (returnFocus && returnFocus.isConnected) returnFocus.focus();
    };

    const open = async (button) => {
        returnFocus = button;
        previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        modal.hidden = false;
        const loading = document.createElement('p');
        loading.className = 'petition_view_loading';
        loading.textContent = 'Loading petition details…';
        content.replaceChildren(loading);
        closeIcon?.focus();

        if (requestController) requestController.abort();
        requestController = new AbortController();
        const thisRequest = requestController;
        try {
            const response = await fetch(button.dataset.viewUrl, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {'X-Requested-With': 'XMLHttpRequest'},
                signal: thisRequest.signal
            });
            if (!response.ok || response.redirected) throw new Error('Petition details could not be loaded.');
            const html = await response.text();
            const parsed = new DOMParser().parseFromString(html, 'text/html');
            const details = parsed.querySelector('.petition_view_sections');
            if (!details) throw new Error('Petition details could not be loaded.');
            if (modal.hidden || requestController !== thisRequest) return;
            content.replaceChildren(details.cloneNode(true));
        } catch (error) {
            if (error.name === 'AbortError' || modal.hidden || requestController !== thisRequest) return;
            const message = document.createElement('p');
            message.className = 'petition_view_loading';
            message.textContent = 'Petition details could not be loaded. Please close this window and try again.';
            content.replaceChildren(message);
        }
    };

    document.querySelectorAll('.js_view_petition').forEach(button => {
        button.addEventListener('click', () => open(button));
    });
    closeButtons.forEach(button => button.addEventListener('click', close));
    modal.addEventListener('click', event => { if (event.target === modal) close(); });
    document.addEventListener('keydown', event => {
        if (modal.hidden) return;
        if (event.key === 'Escape') { event.preventDefault(); close(); return; }
        if (event.key !== 'Tab') return;
        const focusable = Array.from(modal.querySelectorAll('button:not([disabled]),a[href],input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])'));
        if (!focusable.length) return;
        const first = focusable[0], last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    });
});
