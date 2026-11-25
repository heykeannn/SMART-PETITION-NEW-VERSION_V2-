<?php
declare(strict_types=1);
function user_notifications(int $userId, int $limit = 20): array {
    $limit = max(1, min(50, $limit));
    return query("SELECT notification_id,title,message,is_read,created_at FROM notifications
        WHERE user_id=? ORDER BY created_at DESC,notification_id DESC LIMIT {$limit}", [$userId])->fetchAll();
}
function unread_notification_count(int $userId): int {
    return (int)query('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0', [$userId])->fetchColumn();
}
function render_notification_items(array $notifications): string {
    if (!$notifications) return '<div class="notification_list"><div class="notification_item"><p>No notifications yet.</p></div></div>';
    $html = '<div class="notification_list">';
    foreach ($notifications as $item) {
        $html .= '<div class="notification_item'.($item['is_read'] ? '' : ' unread').'">'
            .'<strong>'.e($item['title']).'</strong><p>'.nl2br(e($item['message'])).'</p>'
            .'<span>'.e(gmdate('M j, Y g:i A', strtotime($item['created_at']))).' UTC</span></div>';
    }
    return $html.'</div>';
}
