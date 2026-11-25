<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';

// Check columns on users table
$cols = query(
    'SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=\'users\'
     ORDER BY ORDINAL_POSITION'
)->fetchAll();

echo "users table columns:" . PHP_EOL;
foreach ($cols as $c) {
    echo sprintf("  %-25s %-30s nullable=%-4s default=%s" . PHP_EOL,
        $c['COLUMN_NAME'], $c['COLUMN_TYPE'], $c['IS_NULLABLE'], $c['COLUMN_DEFAULT'] ?? 'NULL');
}

// Check if must_change_password column exists
$hasMustChange = in_array('must_change_password',
    array_column($cols, 'COLUMN_NAME'), true);
echo PHP_EOL . "must_change_password column exists: " . ($hasMustChange ? 'YES' : 'NO') . PHP_EOL;

// Check existing superadmin accounts
$admins = query(
    "SELECT user_id, email, username, is_active, auth_version, last_login_at, created_at
     FROM users WHERE role='superadmin'"
)->fetchAll();
echo PHP_EOL . "Existing superadmin accounts: " . count($admins) . PHP_EOL;
foreach ($admins as $a) {
    echo sprintf("  user_id=%-4d email=%-40s active=%s last_login=%s" . PHP_EOL,
        $a['user_id'], $a['email'], $a['is_active'] ? 'yes' : 'no',
        $a['last_login_at'] ?? 'never');
}

