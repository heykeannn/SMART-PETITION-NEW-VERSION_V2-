<?php
declare(strict_types=1);
// Baseline reconciliation version; later additive migrations have separate rows.
const DATABASE_SCHEMA_VERSION = 12;
const DATABASE_TABLES = [
    'users','employees','students','faculty_profiles','student_otps',
    'auth_rate_limits','departments','programs','subjects','subject_programs','semesters',
    'subject_offerings','student_term_enrollments','petition_groups','petitions',
    'petition_group_members','petition_documents','petition_approvals','fee_assessments',
    'payments','audit_logs','system_settings','petition_administrative_actions','notifications','schema_versions',
];
const NOTIFICATION_COLUMNS = [
    'notification_id','user_id','notification_type','title','message','group_id','petition_id',
    'event_key','is_read','read_at','created_at',
];
const ADMINISTRATIVE_ACTION_COLUMNS = [
    'action_id','group_id','action_type','original_group_status','reason','actor_user_id','created_at',
];
const AUDIT_COLUMNS = [
    'audit_id','actor_user_id','action','entity_id','details','ip_address','created_at',
];
const APPROVAL_ROLES = [
    'department_head','accounting','campus_director','vpaa','university_president',
];
function assert_required_columns(PDO $pdo, string $table, array $required): void {
    $actual = $pdo->query('SHOW COLUMNS FROM ' . $table)->fetchAll(PDO::FETCH_COLUMN);
    if (array_diff($required, $actual)) throw new RuntimeException('Incompatible columns in ' . $table);
}
function assert_unique_index(PDO $pdo, string $table, array $columns): void {
    $placeholders = implode(',', array_fill(0, count($columns), '?'));
    $statement = $pdo->prepare("SELECT INDEX_NAME FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?
        GROUP BY INDEX_NAME
        HAVING COUNT(*)=? AND SUM(COLUMN_NAME IN ({$placeholders}))=? AND MAX(NON_UNIQUE)=0");
    $statement->execute(array_merge([$table, count($columns)], $columns, [count($columns)]));
    if ($statement->fetchColumn() === false) throw new RuntimeException('Missing unique constraint on ' . $table . ' (' . implode(', ', $columns) . ')');
}
function validate_database_schema(PDO $pdo, bool $checkVersion = true): void {
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $missing = array_diff(DATABASE_TABLES, $tables);
    if ($missing) throw new RuntimeException('Missing tables: ' . implode(', ', $missing));
    assert_required_columns($pdo, 'users', ['auth_version','must_change_password','password_hash','username']);
    assert_required_columns($pdo, 'audit_logs', AUDIT_COLUMNS);
    assert_required_columns($pdo, 'faculty_profiles', ['faculty_id','academic_rank','hourly_rate','external_load_count']);
    assert_required_columns($pdo, 'notifications', NOTIFICATION_COLUMNS);
    assert_required_columns($pdo, 'petition_administrative_actions', ADMINISTRATIVE_ACTION_COLUMNS);
    assert_unique_index($pdo, 'notifications', ['user_id','event_key']);
    assert_unique_index($pdo, 'petition_administrative_actions', ['group_id','action_type']);
    $role = $pdo->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch(PDO::FETCH_ASSOC);
    if (!str_contains($role['Type'], "'faculty'")) throw new RuntimeException('Faculty role is missing.');
    $approvalRole = $pdo->query("SHOW COLUMNS FROM petition_approvals LIKE 'approval_role'")->fetch(PDO::FETCH_ASSOC);
    preg_match_all("/'([^']+)'/", $approvalRole['Type'], $matches);
    $roles = $matches[1] ?? [];
    $expectedRoles = APPROVAL_ROLES;
    sort($roles);
    sort($expectedRoles);
    if ($roles !== $expectedRoles) throw new RuntimeException('Approval role enum must contain only the five employee workflow roles.');
    if ($checkVersion && (int)$pdo->query('SELECT version FROM schema_versions WHERE version=12')->fetchColumn() !== DATABASE_SCHEMA_VERSION)
        throw new RuntimeException('Unsupported schema version. Run the documented migration.');
}
