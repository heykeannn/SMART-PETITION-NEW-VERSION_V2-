/**
 * Shared dashboard skeleton loader.
 *
 * The script is intentionally loaded synchronously in <head> so the
 * `evsu-skeleton-loading` class exists before the dashboard body is painted.
 * It never replaces the server-rendered dashboard; it only hides the main
 * content for the short time needed to parse and initialise the page.
 */
(function () {
    'use strict';

    var root = document.documentElement;
    if (!root || root.getAttribute('data-evsu-skeleton-bootstrapped') === '1') {
        return;
    }
    root.setAttribute('data-evsu-skeleton-bootstrapped', '1');
    root.classList.add('evsu-skeleton-loading');

    var REVEAL_FALLBACK_MS = 7000;
    var FONT_WAIT_MS = 600;
    var FADE_OUT_MS = 320;
    var countUpStarted = false;
    var revealed = false;
    var revealTimer = 0;
    var fontTimer = 0;

    function scopes() {
        return Array.prototype.slice.call(document.querySelectorAll('[data-skeleton]'));
    }

    function overlayFor(scope) {
        return scope ? scope.querySelector('.skeleton_overlay') : null;
    }

    function markScopeReady(scope) {
        if (!scope || scope.getAttribute('data-skeleton-ready') === '1') {
            return;
        }
        scope.setAttribute('data-skeleton-ready', '1');
        scope.classList.add('skeleton_ready');
        scope.setAttribute('aria-busy', 'false');

        var overlay = overlayFor(scope);
        if (overlay) {
            overlay.setAttribute('aria-hidden', 'true');
            window.setTimeout(function () {
                if (overlay.parentNode) {
                    overlay.hidden = true;
                }
            }, FADE_OUT_MS + 180);
        }

        scope.dispatchEvent(new CustomEvent('evsu:dashboard-scope-ready', {
            bubbles: true,
            detail: {
                scope: scope,
                name: scope.getAttribute('data-skeleton') || ''
            }
        }));
    }

    // Copy the rendered size of the real dashboard blocks onto the matching
    // placeholders. The real content is only hidden with `visibility`, so it is
    // fully laid out and can be measured before the cross-fade. This keeps the
    // placeholders exact even when card labels wrap to two lines.
    function mirrorSizes(scope) {
        var content = scope.querySelector('.skeleton_content');
        var overlay = scope.querySelector('.skeleton_overlay');
        if (!content || !overlay) {
            return;
        }

        function copyHeights(selector) {
            var targets = overlay.querySelectorAll(selector);
            var sources = content.querySelectorAll(selector);
            var total = Math.min(targets.length, sources.length);
            for (var i = 0; i < total; i++) {
                var height = sources[i].getBoundingClientRect().height;
                if (height > 0) {
                    targets[i].style.minHeight = Math.round(height) + 'px';
                }
            }
        }

        function trimTable(target, height) {
            var top = target.getBoundingClientRect().top;
            var rows = target.querySelectorAll('.skeleton_table_row');
            var hideRest = false;
            for (var r = 0; r < rows.length; r++) {
                if (hideRest) {
                    rows[r].style.display = 'none';
                    continue;
                }
                if (rows[r].getBoundingClientRect().bottom - top > height + 0.5) {
                    rows[r].style.display = 'none';
                    hideRest = true;
                }
            }
            var footer = target.querySelector('.table_footer');
            if (footer && footer.getBoundingClientRect().bottom - top > height + 0.5) {
                footer.style.display = 'none';
            }
        }

        function fitTable(target, source) {
            if (!target) {
                return;
            }
            var height = source ? source.getBoundingClientRect().height : 0;
            if (!(height > 0)) {
                target.style.display = 'none';
                return;
            }
            target.style.height = Math.round(height) + 'px';
            target.style.overflow = 'hidden';
            trimTable(target, height);
        }

        copyHeights('.dashboard_cards > *');
        copyHeights('.enrollment_status');
        copyHeights('.instructor_loading');
        copyHeights('.report_section');

        var tables = overlay.querySelectorAll('.table_card_container');
        var tableSources = content.querySelectorAll('.table_card_container');
        for (var t = 0; t < tables.length; t++) {
            fitTable(tables[t], tableSources[t] || null);
        }

        var mapped = overlay.querySelectorAll('[data-skeleton-mirror]');
        for (var m = 0; m < mapped.length; m++) {
            fitTable(mapped[m], content.querySelector(mapped[m].getAttribute('data-skeleton-mirror')));
        }

        // Match the welcome heading and subtitle heights at every breakpoint.
        // Grid/flex cards can also shrink to different widths once real labels
        // wrap, so copy those widths as well.
        var welcome = overlay.querySelector('.skeleton_welcome');
        var welcomeSource = content.firstElementChild;
        if (welcome && welcomeSource && welcomeSource.children.length) {
            var lines = welcome.querySelectorAll('.skel_line');
            var sourceChildren = Array.prototype.slice.call(welcomeSource.children);
            welcome.style.gap = '0px';
            var lineCount = Math.min(lines.length, sourceChildren.length);
            for (var l = 0; l < lineCount; l++) {
                var sourceStyle = window.getComputedStyle(sourceChildren[l]);
                var sourceHeight = sourceChildren[l].getBoundingClientRect().height;
                if (sourceHeight > 0) {
                    lines[l].style.height = Math.round(sourceHeight) + 'px';
                }
                lines[l].style.marginTop = l === 0 ? '0px' : sourceStyle.marginTop;
            }
        }

        var cardTargets = overlay.querySelectorAll('.dashboard_cards > *');
        var cardSources = content.querySelectorAll('.dashboard_cards > *');
        var cardCount = Math.min(cardTargets.length, cardSources.length);
        for (var c = 0; c < cardCount; c++) {
            var cardWidth = cardSources[c].getBoundingClientRect().width;
            if (cardWidth > 0) {
                cardTargets[c].style.width = Math.round(cardWidth) + 'px';
                cardTargets[c].style.flex = '0 0 auto';
            }
        }

        var contentHeight = content.getBoundingClientRect().height;
        var overlayHeight = overlay.getBoundingClientRect().height;
        var last = overlay.lastElementChild;
        if (last && contentHeight > overlayHeight + 1) {
            last.style.minHeight = Math.round(last.getBoundingClientRect().height + (contentHeight - overlayHeight)) + 'px';
        }
    }

    function prefersReducedMotion() {
        return window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    }

    function parseStatistic(text) {
        var value = String(text == null ? '' : text).trim();
        var match = value.match(/^(₱|PHP\s*)?([0-9][0-9,]*(?:\.[0-9]+)?)$/);
        if (!match) {
            return null;
        }
        var numeric = parseFloat(match[2].replace(/,/g, ''));
        if (!isFinite(numeric) || numeric <= 0) {
            return null;
        }
        return {
            prefix: match[1] || '',
            target: numeric,
            decimals: (match[2].split('.')[1] || '').length,
            grouped: match[2].indexOf(',') !== -1,
            original: value
        };
    }

    function formatStatistic(stat, value) {
        var fixed = value.toFixed(stat.decimals);
        if (stat.grouped) {
            var parts = fixed.split('.');
            parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
            fixed = parts.join('.');
        }
        return stat.prefix + fixed;
    }

    function animateStatistics(scope) {
        if (prefersReducedMotion() || document.visibilityState === 'hidden') {
            return;
        }
        var content = scope.querySelector('.skeleton_content');
        if (!content) {
            return;
        }
        var elements = content.querySelectorAll(
            '.card1 h3, .card2 h3, .card3 h3, .card4 h3, .card5 h3, .report_card h2'
        );
        Array.prototype.forEach.call(elements, function (element) {
            var stat = parseStatistic(element.textContent);
            if (!stat) {
                return;
            }
            var original = element.textContent;
            element.setAttribute('aria-label', original);
            var start = null;
            var duration = 900;

            function tick(time) {
                if (start === null) {
                    start = time;
                }
                var progress = Math.min((time - start) / duration, 1);
                var eased = 1 - Math.pow(1 - progress, 3);
                element.textContent = progress === 1
                    ? original
                    : formatStatistic(stat, stat.target * eased);
                if (progress < 1) {
                    window.requestAnimationFrame(tick);
                } else {
                    element.textContent = original;
                    element.removeAttribute('aria-label');
                }
            }

            window.requestAnimationFrame(tick);
        });
    }

    function startDashboardAnimations(list) {
        if (countUpStarted) {
            return;
        }
        countUpStarted = true;
        list.forEach(animateStatistics);
        document.dispatchEvent(new CustomEvent('evsu:dashboard-ready', {
            detail: {
                scopes: list.map(function (scope) {
                    return scope.getAttribute('data-skeleton') || '';
                })
            }
        }));
    }

    function reveal() {
        if (revealed) {
            return;
        }
        revealed = true;
        window.clearTimeout(revealTimer);
        window.clearTimeout(fontTimer);

        var list = scopes();
        if (!list.length) {
            root.classList.remove('evsu-skeleton-loading');
            return;
        }

        list.forEach(function (scope) {
            scope.setAttribute('aria-busy', 'true');
        });

        // Two frames guarantee the skeleton has been painted at least once
        // before the cross-fade to the real dashboard begins.
        window.requestAnimationFrame(function () {
            window.requestAnimationFrame(function () {
                list.forEach(mirrorSizes);
                list.forEach(markScopeReady);
                root.classList.remove('evsu-skeleton-loading');
                root.classList.add('evsu-skeleton-ready');

                // Give the skeleton its short fade-out before starting
                // count-up/entrance animations on the revealed content.
                window.setTimeout(function () {
                    startDashboardAnimations(list);
                }, FADE_OUT_MS);
            });
        });
    }

    function scheduleReveal() {
        var finished = false;

        function finish() {
            if (finished) {
                return;
            }
            finished = true;
            window.clearTimeout(fontTimer);
            reveal();
        }

        // Web fonts must not be allowed to hold the dashboard hostage. Wait
        // briefly for them, then reveal on the next painted frame.
        if (document.fonts && document.fonts.ready && typeof document.fonts.ready.then === 'function') {
            fontTimer = window.setTimeout(finish, FONT_WAIT_MS);
            document.fonts.ready.then(finish, finish);
        } else {
            finish();
        }
    }

    function init() {
        scopes().forEach(function (scope) {
            scope.setAttribute('aria-busy', 'true');
        });

        // Hard fallback in case a browser extension or another script
        // interrupts the normal reveal path.
        revealTimer = window.setTimeout(reveal, REVEAL_FALLBACK_MS);

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', scheduleReveal, { once: true });
        } else {
            scheduleReveal();
        }
    }

    // A broken third-party asset must not leave the dashboard hidden.
    window.addEventListener('error', function () {
        window.setTimeout(reveal, 0);
    });
    window.addEventListener('unhandledrejection', function () {
        window.setTimeout(reveal, 0);
    });

    // Restored back/forward pages already contain the real dashboard.
    window.addEventListener('pageshow', function (event) {
        if (!event.persisted) {
            return;
        }
        revealed = true;
        countUpStarted = true;
        root.classList.remove('evsu-skeleton-loading');
        root.classList.add('evsu-skeleton-ready');
        scopes().forEach(function (scope) {
            scope.setAttribute('data-skeleton-ready', '1');
            scope.classList.add('skeleton_ready');
            scope.setAttribute('aria-busy', 'false');
            var overlay = overlayFor(scope);
            if (overlay) {
                overlay.hidden = true;
            }
        });
    });

    window.EVSUSkeleton = {
        reveal: reveal,
        isReady: function () {
            return revealed;
        }
    };

    init();
})();
