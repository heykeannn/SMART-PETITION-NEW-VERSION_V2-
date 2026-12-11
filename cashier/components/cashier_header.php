<?php
declare(strict_types=1);
?>
<header>
    <div class="brand">
        <img src="<?= e(url('/assets/icons/evsu_logo.png')) ?>" alt="EVSU">
        <p>Smart Petitioned Subject Management System</p>
    </div>
    <div class="student_profile" id="profileButton">
        <div class="notification" id="notificationButton" aria-label="Notifications" title="Notifications">
            <i class="fa-solid fa-bell" aria-hidden="true"></i>
            <?php if (($unreadNotificationCount ?? 0) > 0): ?>
                <span class="notification_badge" id="notificationBadge"><?= (int)$unreadNotificationCount ?></span>
            <?php else: ?>
                <span class="notification_badge" id="notificationBadge" hidden>0</span>
            <?php endif; ?>
            <div class="notification_dropdown" id="notificationDropdown">
                <div class="notification_header"><strong>Notifications</strong></div>
                <div class="cashier_notification_empty">No new notifications.</div>
            </div>
        </div>
        <div class="student_container">
            <p><?= e($displayName) ?></p>
            <span class="dropdown_arrow" aria-hidden="true">⌄</span>
        </div>
        <div class="profile_dropdown" id="profileDropdown">
            <div class="profile_info">
                <p><?= e($user['email']) ?></p>
                <span><?= e($profileLabel) ?></span>
            </div>
            <div class="profile_divider"></div>
            <a href="<?= e(url('/employee/employee_changepass.php')) ?>"><i class="fa-solid fa-gear" aria-hidden="true"></i><span>Account Settings</span></a>
            <form class="logout_form" method="post" action="<?= e(url('/logout.php')) ?>">
                <?= csrf_field() ?>
                <button type="submit" class="logout_button"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i><span>Logout</span></button>
            </form>
        </div>
    </div>
</header>
