const profileButton = document.getElementById("profileButton");
const profileDropdown = document.getElementById("profileDropdown");
const notificationButton = document.getElementById("notificationButton");
const notificationDropdown = document.getElementById("notificationDropdown");
const markAllRead = document.getElementById("markAllRead");
const notificationBadge = document.getElementById("notificationBadge");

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
    markAllRead.addEventListener("click", function(event) {
        event.stopPropagation();
        document.querySelectorAll(".notification_item.unread").forEach(function(notification) {
            notification.classList.remove("unread");
        });
        if (notificationBadge) notificationBadge.style.display = "none";
    });
}

document.addEventListener("click", function() {
    if (profileDropdown) profileDropdown.classList.remove("show");
    if (notificationDropdown) notificationDropdown.classList.remove("show");
});

document.addEventListener("DOMContentLoaded", function(){

    const petitionManagementButton = document.getElementById("petitionManagementButton");
    const petitionManagementMenu = document.getElementById("petitionManagementMenu");

    if (!petitionManagementButton || !petitionManagementMenu) return;

    petitionManagementMenu.classList.add("show");
    petitionManagementButton.parentElement.classList.add("open");

    petitionManagementButton.addEventListener("click", function(){
        petitionManagementMenu.classList.toggle("show");
        petitionManagementButton.parentElement.classList.toggle("open");
    });
});