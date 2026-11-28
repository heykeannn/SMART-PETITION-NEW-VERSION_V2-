(() => {
    'use strict';
    const root = document.querySelector('.content');
    if (!root || window.__evsuReportAnimationsInitialized) return;
    window.__evsuReportAnimationsInitialized = true;

    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const groups = '.admin_welcome, .reports_toolbar, .dashboard_cards, .activity_panel, .status_panel, .subjects_panel, .report_actions';
    const activeFrames = new Set();
    let observer = null;
    let startTimer = 0;
    let scheduleFrame = 0;
    let generation = 0;
    let waitingForVisibility = false;
    let loadListener = null;
    const easeOut = progress => 1 - Math.pow(1 - progress, 3);

    function reveal(circle, progress) {
        const angle = (360 * progress).toFixed(2);
        const mask = `conic-gradient(#000 0deg ${angle}deg, transparent ${angle}deg 360deg)`;
        circle.style.maskImage = mask;
        circle.style.webkitMaskImage = mask;
    }

    function restoreValues() {
        root.querySelectorAll('[data-report-count], [data-report-percent]').forEach(element => {
            element.textContent = element.getAttribute(element.hasAttribute('data-report-percent')
                ? 'data-report-percent' : 'data-report-count');
        });
        root.querySelectorAll('.status_circle').forEach(circle => {
            circle.style.removeProperty('mask-image');
            circle.style.removeProperty('-webkit-mask-image');
        });
    }

    function stop() {
        ++generation;
        observer?.disconnect();
        observer = null;
        clearTimeout(startTimer);
        cancelAnimationFrame(scheduleFrame);
        if (loadListener) window.removeEventListener('load', loadListener);
        loadListener = null;
        activeFrames.forEach(cancelAnimationFrame);
        activeFrames.clear();
        restoreValues();
        root.querySelectorAll('.report-animations').forEach(element => element.classList.remove('report-animations'));
    }

    function setDelays() {
        const stagger = selector => root.querySelectorAll(selector).forEach((element, index) =>
            element.style.setProperty('--report-delay', `${Math.min(index, 8) * 90}ms`));
        stagger('.dashboard_card');
        stagger('.chart_bar');
        stagger('.subject_report_item');
        stagger('.status_legend > div');
        stagger('.subject_progress > div');
    }

    function animateGroup(group) {
        if (group.classList.contains('report-animations')) return;
        const values = [...group.querySelectorAll('[data-report-count], [data-report-percent]')].map(element => {
            const percent = element.hasAttribute('data-report-percent');
            const finalText = element.getAttribute(percent ? 'data-report-percent' : 'data-report-count');
            const target = Number(finalText);
            return Number.isFinite(target) && target >= 0
                ? { element, finalText, target, percent, decimals: (finalText.split('.')[1] || '').length }
                : null;
        }).filter(Boolean);
        const circle = group.querySelector('.status_circle');
        const chartTotal = Number(circle?.querySelector('[data-report-count]')?.getAttribute('data-report-count') || 0);
        values.forEach(({ element, target, percent, decimals }) => {
            if (target > 0) element.textContent = percent ? (0).toFixed(decimals) : '0';
        });
        if (circle && chartTotal > 0) reveal(circle, 0);
        group.classList.add('report-animations');

        if (!values.length && !(circle && chartTotal > 0)) return;
        const currentGeneration = generation;
        let start = null;
        let frame = 0;
        function tick(time) {
            activeFrames.delete(frame);
            if (currentGeneration !== generation) return;
            if (start === null) start = time;
            const progress = Math.min((time - start) / 1500, 1);
            const eased = easeOut(progress);
            values.forEach(({ element, finalText, target, percent, decimals }) => {
                if (target === 0) return;
                element.textContent = progress === 1 ? finalText
                    : percent ? (target * eased).toFixed(decimals)
                        : String(Math.round(target * eased));
            });
            if (circle && chartTotal > 0) reveal(circle, eased);
            if (progress < 1) {
                frame = requestAnimationFrame(tick);
                activeFrames.add(frame);
            } else if (circle) {
                circle.style.removeProperty('mask-image');
                circle.style.removeProperty('-webkit-mask-image');
            }
        }
        frame = requestAnimationFrame(tick);
        activeFrames.add(frame);
    }

    function observeGroups() {
        if (reducedMotion.matches || document.visibilityState !== 'visible') {
            waitingForVisibility = document.visibilityState !== 'visible';
            return;
        }
        waitingForVisibility = false;
        const elements = root.querySelectorAll(groups);
        const currentGeneration = generation;
        if (!('IntersectionObserver' in window)) {
            elements.forEach(animateGroup);
            return;
        }
        observer = new IntersectionObserver(entries => {
            if (currentGeneration !== generation) return;
            entries.forEach(entry => {
                if (!entry.isIntersecting) return;
                observer?.unobserve(entry.target);
                animateGroup(entry.target);
            });
        }, { root, threshold: 0.1 });
        elements.forEach(element => observer.observe(element));
    }

    function schedule() {
        stop();
        if (reducedMotion.matches) return;
        setDelays();
        const afterLoad = () => {
            loadListener = null;
            scheduleFrame = requestAnimationFrame(() => {
                scheduleFrame = requestAnimationFrame(() => {
                    startTimer = setTimeout(observeGroups, 100);
                });
            });
        };
        if (document.readyState === 'complete') afterLoad();
        else {
            loadListener = afterLoad;
            window.addEventListener('load', afterLoad, { once: true });
        }
    }

    schedule();
    document.addEventListener('evsu:reports-updated', schedule);
    window.addEventListener('pageshow', event => { if (event.persisted) schedule(); });
    window.addEventListener('beforeprint', stop);
    document.addEventListener('visibilitychange', () => {
        if (waitingForVisibility && document.visibilityState === 'visible') observeGroups();
    });
    reducedMotion.addEventListener('change', () => {
        if (reducedMotion.matches) stop();
        else schedule();
    });
})();
