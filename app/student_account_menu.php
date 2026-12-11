<?php
$avatarUrl = e(url('/assets/icons/student.png'));
$icon = static function (string $path): string {
    return '<svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="' . $path . '"/></svg>';
};
?>
<div class="student_profile account_menu">
    <div class="student_container">
        <img class="account_avatar" src="<?= $avatarUrl ?>" alt=""><strong><?= e($displayName) ?></strong>
        <button type="button" class="account_toggle" aria-label="Student account menu" aria-expanded="false" aria-controls="studentAccountDropdown">
            <img src="<?= e(url('/assets/icons/student/chevron-down.svg')) ?>" width="18" height="18" alt="">
        </button>
    </div>
    <div class="profile_dropdown" id="studentAccountDropdown" hidden>
        <div class="profile_info"><img class="account_avatar" src="<?= $avatarUrl ?>" alt=""><p><?= e($user['email']) ?></p><span><?= e($profileLabel) ?></span></div>
        <div class="profile_divider"></div>
        <a href="<?= e(url('/student/student_profile.php')) ?>"><?= $icon('M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0M4 21v-2a8 6 0 0 1 16 0v2Z') ?>My Profile</a>
        <details class="account_notifications">
            <summary><?= $icon('M4 17h16l-2-3V9a6 6 0 0 0-12 0v5ZM10 20q2 3 4 0') ?>Notifications <span id="notificationBadge" <?= $unreadNotificationCount ? '' : 'hidden' ?>><?= (int)$unreadNotificationCount ?></span></summary>
            <div class="notification_header"><button type="button" id="markAllRead">Mark all as read</button></div>
            <?= render_notification_items($notifications) ?>
        </details>
        <a href="<?= e(url('/student/student_settings.php')) ?>"><?= $icon('M4 7h6m4 0h6M4 17h10m4 0h2M14 7a2 2 0 1 1-4 0 2 2 0 0 1 4 0m4 10a2 2 0 1 1-4 0 2 2 0 0 1 4 0') ?>Settings</a>
        <form class="logout_form" method="post" action="<?= e(url('/logout.php')) ?>"><?= csrf_field() ?><button type="submit" class="logout_button"><?= $icon('M11 4H4v16h7m-2-8h12m-5-5 5 5-5 5') ?>Logout</button></form>
    </div>
</div>
