const profileButton = document.getElementById("profileButton");
const profileDropdown = document.getElementById("profileDropdown");
const notificationButton = document.getElementById("notificationButton");
const notificationDropdown = document.getElementById("notificationDropdown");
const markAllRead = document.getElementById("markAllRead");
const notificationBadge = document.getElementById("notificationBadge");
const isStudentNotificationPage = /(^|\/)student\//.test(window.location.pathname + "/");

const dismissButton = document.querySelector('.enrollment_dismiss');
if (dismissButton) {
    const notice = dismissButton.closest('.enrollment_status');
    const key = dismissButton.dataset.dismissKey;
    try { notice.hidden = sessionStorage.getItem(key) === '1'; } catch { /* Storage unavailable. */ }
    dismissButton.addEventListener('click', () => {
        notice.hidden = true;
        try { sessionStorage.setItem(key, '1'); } catch { /* Still dismissed on this page. */ }
    });
}

const accountMenu = document.querySelector('.account_menu');
if (accountMenu) {
    const toggle = accountMenu.querySelector('.account_toggle');
    const panel = document.getElementById(toggle.getAttribute('aria-controls'));
    const setOpen = open => {
        panel.hidden = !open;
        panel.classList.toggle('show', open);
        toggle.setAttribute('aria-expanded', String(open));
    };
    toggle.addEventListener('click', () => setOpen(panel.hidden));
    document.addEventListener('click', event => {
        if (!accountMenu.contains(event.target)) setOpen(false);
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !panel.hidden) {
            setOpen(false);
            toggle.focus();
        }
    });
}

if (profileButton) {
    profileButton.addEventListener("click", function(event) {
        if (event.target.closest("#notificationButton")) {
            return;
        }
        event.stopPropagation();
        if (profileDropdown) profileDropdown.classList.toggle("show");
        if (notificationDropdown) notificationDropdown.classList.remove("show");
    });
}

if (notificationButton) {
    notificationButton.addEventListener("click", function(event) {
        event.stopPropagation();
        if (notificationDropdown) notificationDropdown.classList.toggle("show");
        if (profileDropdown) profileDropdown.classList.remove("show");
    });
}

if (markAllRead) {
    markAllRead.addEventListener("click", async function(event) {
        event.stopPropagation();
        if (!isStudentNotificationPage) return;
        const csrf = document.querySelector('.logout_form input[name="csrf"]');
        const base = document.querySelector('meta[name="app-base"]')?.content || "";
        if (!csrf) return;
        const data = new FormData(); data.append("csrf", csrf.value); data.append("action", "mark_all_read");
        const response = await fetch(base + "/student/notification_action.php", {method: "POST", body: data, credentials: "same-origin"});
        if (!response.ok) return;
        document.querySelectorAll(".notification_item.unread").forEach(function(notification) {
            notification.classList.remove("unread");
        });
        if (notificationBadge) notificationBadge.hidden = true;
    });
}

document.addEventListener("click", function() {
    if (profileDropdown) profileDropdown.classList.remove("show");
    if (notificationDropdown) notificationDropdown.classList.remove("show");
});
