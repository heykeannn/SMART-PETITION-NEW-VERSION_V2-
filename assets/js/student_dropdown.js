const profileButton = document.getElementById("profileButton");
const profileDropdown = document.getElementById("profileDropdown");
const notificationButton = document.getElementById("notificationButton");
const notificationDropdown = document.getElementById("notificationDropdown");
const markAllRead = document.getElementById("markAllRead");
const notificationBadge = document.getElementById("notificationBadge");
const isStudentNotificationPage = /(^|\/)student\//.test(window.location.pathname + "/");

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
