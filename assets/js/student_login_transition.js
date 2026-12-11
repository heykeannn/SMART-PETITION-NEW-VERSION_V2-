// Enhance native navigation only when its cancellation can also be observed.
if (window.navigation) {
    const link = document.querySelector('a.student');
    const preview = document.querySelector('.login-preview');
    const reset = () => { preview.hidden = true; };

    navigation.addEventListener('navigate', event => {
        reset();
        if (event.sourceElement !== link || event.destination.url !== link.href) return;
        preview.hidden = false;
        event.signal.addEventListener('abort', reset, { once: true });
    });
    navigation.addEventListener('navigateerror', reset);
    window.addEventListener('pageshow', reset);
}
