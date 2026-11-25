<?php
require_once __DIR__ . '/bootstrap.php';
$user = require_role($pageRole);
$accountProfile = profile($user);
$displayName = trim($accountProfile['first_name'] . ' ' . $accountProfile['last_name']);
$profileLabel = $user['role'] === 'student' ? $accountProfile['student_number'] : ucwords(str_replace('_', ' ', $user['role']));
require_once __DIR__ . '/notifications.php';
$notifications = user_notifications((int)$user['user_id']);
$unreadNotificationCount = unread_notification_count((int)$user['user_id']);
