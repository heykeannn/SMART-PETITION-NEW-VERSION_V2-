(function () {
    'use strict';

    var root = document.querySelector('[data-program-autocomplete]');
    if (!root) return;

    var input = root.querySelector('.program-autocomplete-input');
    var hidden = root.querySelector('#createProgramId');
    var menu = root.querySelector('.program-autocomplete-menu');
    var toggle = root.querySelector('.program-autocomplete-toggle');
    var empty = root.querySelector('.program-autocomplete-empty');
    var error = root.querySelector('.program-autocomplete-error');
    var options = Array.prototype.slice.call(root.querySelectorAll('.program-autocomplete-option'));
    var activeIndex = -1;
    var selectedLabel = input.getAttribute('data-selected-label') || '';
    var selectedId = hidden.value || '';

    options.forEach(function (option, index) {
        option.id = option.id || 'createProgramOption-' + index;
    });

    function matchingOptions(query) {
        var normalized = query.trim().toLowerCase();
        var exactCodeMatches = options.filter(function (option) {
            return option.getAttribute('data-program-code') === normalized;
        });
        if (normalized && exactCodeMatches.length) return exactCodeMatches;
        return options.filter(function (option) {
            return !normalized || option.getAttribute('data-program-search').indexOf(normalized) !== -1;
        });
    }

    function setActive(matches, index) {
        options.forEach(function (option) {
            option.classList.remove('is-active');
            option.removeAttribute('aria-selected');
        });
        activeIndex = matches.length ? Math.max(0, Math.min(index, matches.length - 1)) : -1;
        if (activeIndex >= 0) {
            matches[activeIndex].classList.add('is-active');
            matches[activeIndex].setAttribute('aria-selected', 'true');
            matches[activeIndex].scrollIntoView({ block: 'nearest' });
            input.setAttribute('aria-activedescendant', matches[activeIndex].id || '');
        } else {
            input.removeAttribute('aria-activedescendant');
        }
    }

    function render(query) {
        var matches = matchingOptions(query);
        options.forEach(function (option) {
            option.hidden = matches.indexOf(option) === -1;
        });
        empty.hidden = matches.length !== 0;
        setActive(matches, -1);
        return matches;
    }

    function openMenu(query) {
        menu.hidden = false;
        input.setAttribute('aria-expanded', 'true');
        render(query || '');
    }

    function closeMenu() {
        menu.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        setActive([], -1);
    }

    function clearSelection() {
        hidden.value = '';
        input.removeAttribute('data-selected-label');
        input.setAttribute('aria-invalid', 'true');
        if (error) error.hidden = false;
    }

    function choose(option) {
        var id = option.getAttribute('data-program-id');
        var label = option.textContent.trim();
        hidden.value = id || '';
        selectedId = id || '';
        input.value = label;
        selectedLabel = label;
        input.setAttribute('data-selected-label', label);
        input.removeAttribute('aria-invalid');
        if (error) error.hidden = true;
        closeMenu();
    }

    input.addEventListener('focus', function () {
        openMenu(input.value === selectedLabel ? '' : input.value);
    });

    input.addEventListener('click', function () {
        openMenu(input.value === selectedLabel ? '' : input.value);
    });

    input.addEventListener('input', function () {
        if (input.value !== selectedLabel) clearSelection();
        openMenu(input.value);
    });

    toggle.addEventListener('click', function () {
        if (menu.hidden) {
            input.focus();
            openMenu('');
        } else {
            closeMenu();
        }
    });

    options.forEach(function (option) {
        option.addEventListener('mousedown', function (event) {
            event.preventDefault();
        });
        option.addEventListener('click', function () {
            choose(option);
            input.focus();
        });
    });

    input.addEventListener('keydown', function (event) {
        var matches;
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (menu.hidden) openMenu(input.value === selectedLabel ? '' : input.value);
            matches = matchingOptions(input.value === selectedLabel ? '' : input.value);
            setActive(matches, activeIndex + (event.key === 'ArrowDown' ? 1 : -1));
        } else if (event.key === 'Enter' && !menu.hidden) {
            event.preventDefault();
            matches = matchingOptions(input.value === selectedLabel ? '' : input.value);
            if (activeIndex >= 0 && matches[activeIndex]) choose(matches[activeIndex]);
        } else if (event.key === 'Escape') {
            closeMenu();
            if (selectedLabel) {
                input.value = selectedLabel;
                hidden.value = options.some(function (option) { return option.getAttribute('data-program-id') === selectedId; }) ? selectedId : '';
                input.removeAttribute('aria-invalid');
                if (error) error.hidden = true;
            }
        }
    });

    var form = root.closest('form');
    if (form) {
        form.addEventListener('submit', function (event) {
            var valid = options.some(function (option) {
                return option.getAttribute('data-program-id') === hidden.value && input.value === option.textContent.trim();
            });
            if (!valid) {
                event.preventDefault();
                clearSelection();
                input.focus();
                openMenu(input.value);
            }
        });
    }

    document.addEventListener('click', function (event) {
        if (!root.contains(event.target)) closeMenu();
    });
}());
