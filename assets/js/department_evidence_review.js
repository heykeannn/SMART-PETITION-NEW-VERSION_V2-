/* Department Head — evidence review modal and prerequisite form helpers (UI only) */
(function () {
    'use strict';

    var lastFocused = null;

    function focusableElements(modal) {
        return Array.prototype.slice.call(modal.querySelectorAll(
            'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
        )).filter(function (el) {
            return el.offsetWidth > 0 || el.offsetHeight > 0 || el === document.activeElement;
        });
    }

    function openModal(id, trigger) {
        var modal = document.getElementById(id);
        if (!modal) return;
        lastFocused = trigger || document.activeElement;
        modal.hidden = false;
        document.body.classList.add('ev_modal_open');
        var close = modal.querySelector('.ev_modal_close');
        if (close) close.focus();
    }

    function closeModal(modal) {
        if (!modal || modal.hidden) return;
        modal.hidden = true;
        if (!document.querySelector('.ev_modal:not([hidden])')) {
            document.body.classList.remove('ev_modal_open');
        }
        if (lastFocused && document.contains(lastFocused)) {
            lastFocused.focus();
        } else {
            var trigger = document.querySelector('[data-evidence-modal-open="' + modal.id + '"]');
            if (trigger) trigger.focus();
        }
    }

    document.addEventListener('click', function (event) {
        var opener = event.target.closest('[data-evidence-modal-open]');
        if (opener) {
            event.preventDefault();
            openModal(opener.getAttribute('data-evidence-modal-open'), opener);
            return;
        }
        var closer = event.target.closest('[data-evidence-close]');
        if (closer) {
            event.preventDefault();
            closeModal(closer.closest('.ev_modal'));
        }
    });

    document.addEventListener('keydown', function (event) {
        var modal = document.querySelector('.ev_modal:not([hidden])');
        if (!modal) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            closeModal(modal);
            return;
        }
        if (event.key !== 'Tab') return;
        var items = focusableElements(modal);
        if (!items.length) return;
        var first = items[0];
        var last = items[items.length - 1];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    });

    function syncPrerequisiteForm(form) {
        var decision = form.querySelector('[data-prereq-decision]');
        var outcome = form.querySelector('[data-prereq-outcome]');
        if (!decision || !outcome) return;
        var verifying = decision.value === 'verified';
        outcome.disabled = !verifying;
        outcome.required = verifying;
        if (!verifying) outcome.value = '';
    }

    Array.prototype.forEach.call(document.querySelectorAll('[data-prereq-form]'), function (form) {
        var decision = form.querySelector('[data-prereq-decision]');
        if (decision) decision.addEventListener('change', function () { syncPrerequisiteForm(form); });
        syncPrerequisiteForm(form);
    });
})();
