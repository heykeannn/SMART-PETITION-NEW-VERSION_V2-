(function () {
    'use strict';

    const modal = document.getElementById('petitionDetailsModal');
    const dialog = modal?.querySelector('.petition_modal_dialog');
    const content = document.getElementById('petitionDetailsModalContent');
    const pageRoot = document.querySelector('.main');
    if (!modal || !dialog || !content || !pageRoot) return;

    let opener = null;
    let activeUrl = '';
    let previousBodyOverflow = '';
    let previousInert = false;
    let previousAriaHidden = null;
    let requestSerial = 0;

    const focusableElements = () => Array.from(dialog.querySelectorAll(
        'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
    )).filter((element) => !element.hidden && element.getAttribute('aria-hidden') !== 'true' && element.getClientRects().length > 0);

    function showLoading() {
        content.setAttribute('aria-busy', 'true');
        content.replaceChildren();
        const loading = document.createElement('div');
        loading.className = 'petition_modal_loading';
        loading.setAttribute('role', 'status');
        const spinner = document.createElement('span');
        spinner.className = 'petition_modal_spinner';
        spinner.setAttribute('aria-hidden', 'true');
        const label = document.createElement('span');
        label.textContent = 'Loading petition details…';
        loading.append(spinner, label);
        content.append(loading);
    }

    function showError() {
        content.setAttribute('aria-busy', 'false');
        content.replaceChildren();
        const box = document.createElement('div');
        box.className = 'petition_modal_error';
        box.setAttribute('role', 'alert');
        const message = document.createElement('p');
        message.textContent = 'Petition details could not be loaded. Check your connection and try again.';
        const retry = document.createElement('button');
        retry.type = 'button';
        retry.className = 'petition_modal_footer_close';
        retry.textContent = 'Try again';
        retry.addEventListener('click', loadDetails);
        box.append(message, retry);
        content.append(box);
        retry.focus();
    }

    async function loadDetails() {
        if (!activeUrl) return;
        const request = ++requestSerial;
        const requestUrl = activeUrl;
        showLoading();
        try {
            const response = await fetch(requestUrl, {
                credentials: 'same-origin',
                headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                cache: 'no-store'
            });
            if (!response.ok || response.redirected || new URL(response.url).origin !== window.location.origin) throw new Error('Petition details request failed.');
            const markup = await response.text();
            if (request !== requestSerial || modal.hidden) return;
            const parsed = new DOMParser().parseFromString(markup, 'text/html');
            const fragment = parsed.getElementById('petition-details-fragment');
            if (!fragment) throw new Error('Petition details response was not a fragment.');
            content.replaceChildren(document.importNode(fragment, true));
            content.setAttribute('aria-busy', 'false');
        } catch (_) {
            if (request !== requestSerial || modal.hidden) return;
            showError();
        }
    }

    function openModal(link) {
        opener = link;
        activeUrl = link.dataset.detailsUrl || link.href;
        previousBodyOverflow = document.body.style.overflow;
        previousInert = pageRoot.inert;
        previousAriaHidden = pageRoot.getAttribute('aria-hidden');
        pageRoot.inert = true;
        pageRoot.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = 'hidden';
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        showLoading();
        const closeButton = dialog.querySelector('[data-modal-close]');
        (closeButton || dialog).focus();
        loadDetails();
    }

    function closeModal() {
        if (modal.hidden) return;
        modal.hidden = true;
        requestSerial++;
        modal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = previousBodyOverflow;
        pageRoot.inert = previousInert;
        if (previousAriaHidden === null) pageRoot.removeAttribute('aria-hidden');
        else pageRoot.setAttribute('aria-hidden', previousAriaHidden);
        if (opener && opener.isConnected) opener.focus();
        opener = null;
        activeUrl = '';
    }

    document.querySelectorAll('.petition_details_open').forEach((link) => {
        link.addEventListener('click', (event) => {
            if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            openModal(link);
        });
    });

    modal.addEventListener('click', (event) => {
        if (event.target.closest('[data-modal-close]') || event.target.matches('[data-modal-dismiss="true"]')) closeModal();
    });

    document.addEventListener('keydown', (event) => {
        if (modal.hidden) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            closeModal();
            return;
        }
        if (event.key !== 'Tab') return;
        const focusables = focusableElements();
        if (!focusables.length) {
            event.preventDefault();
            dialog.focus();
            return;
        }
        const first = focusables[0];
        const last = focusables[focusables.length - 1];
        if (event.shiftKey && (document.activeElement === first || !dialog.contains(document.activeElement))) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && (document.activeElement === last || !dialog.contains(document.activeElement))) {
            event.preventDefault();
            first.focus();
        }
    });
}());
