<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/bootstrap.php';

$checks = 0;
function role_expect(bool $condition, string $message): void {
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
    echo "PASS: {$message}\n";
}

$admin = query("SELECT user_id, role, auth_version, password_hash FROM users WHERE role='superadmin' AND is_active=1 ORDER BY user_id LIMIT 1")->fetch();
role_expect($admin !== false, 'Existing active Super Admin account retained');
role_expect(isset(DASHBOARDS['superadmin']) && DASHBOARDS['superadmin'] === '/superadmin/admin.php', 'Super Admin dashboard redirect is registered');
role_expect(!isset(DASHBOARDS['system_admin']), 'Legacy role has no active dashboard mapping');
role_expect((int)query("SELECT COUNT(*) FROM users WHERE role='superadmin'")->fetchColumn() >= 1, 'Database account uses official role');
role_expect((int)query("SELECT COUNT(*) FROM role_migration_011_backup WHERE source_table='users' AND new_role='superadmin'")->fetchColumn() >= 1, 'Migration backup retained');
role_expect(query('SELECT 1 FROM employees WHERE user_id=?', [$admin['user_id']])->fetchColumn() !== false, 'Employee profile relationship retained');
role_expect(is_string($admin['password_hash']) && $admin['password_hash'] !== '', 'Password hash retained');

$_SESSION = [
    'user_id' => (int)$admin['user_id'],
    'auth_version' => (int)$admin['auth_version'],
    'last_seen' => time(),
];
$authenticated = current_user();
role_expect($authenticated !== null && $authenticated['role'] === 'superadmin', 'Session reload resolves official role');
role_expect(require_role('superadmin')['user_id'] === $admin['user_id'], 'Super Admin authorization guard succeeds');

echo "{$checks} Super Admin role checks passed.\n";
