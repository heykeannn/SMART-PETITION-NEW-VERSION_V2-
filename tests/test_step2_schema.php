<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/config.php';

echo "=== STEP 2: DATABASE SCHEMA VERIFICATION ===" . PHP_EOL . PHP_EOL;

$errors = [];
$warnings = [];
$passed = [];

// ---- 1. List all existing tables ----
$tables = query(
    'SELECT TABLE_NAME, TABLE_COMMENT, TABLE_ROWS, ENGINE, TABLE_COLLATION
     FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE()
     ORDER BY TABLE_NAME'
)->fetchAll();

$tableNames = array_column($tables, 'TABLE_NAME');

echo "--- Existing Tables in Database: " . env('DB_DATABASE', 'evsu_petition_system') . " ---" . PHP_EOL;
foreach ($tables as $t) {
    echo sprintf("  %-40s  ENGINE=%-8s  COLLATION=%s" . PHP_EOL,
        $t['TABLE_NAME'], $t['ENGINE'], $t['TABLE_COLLATION']);
}
echo PHP_EOL;

// ---- 2. Required tables per system requirements ----
$requiredTables = [
    'schema_versions'          => 'Schema version tracking',
    'departments'              => 'Academic departments (FK source for programs, subjects, employees)',
    'programs'                 => 'Academic programs per department (FK for students)',
    'users'                    => 'Unified accounts: students, employees, super admin — all roles',
    'students'                 => 'Student profiles linked to users',
    'employees'                => 'Employee profiles linked to users (all non-student roles)',
    'student_otps'             => 'Hashed, expiring, single-use OTP challenges for student login',
    'auth_rate_limits'         => 'Database-backed rate limit buckets for login and OTP',
    'audit_logs'               => 'Audit trail: actor, action, IP — no sensitive data',
    'semesters'                => 'Academic term windows controlling petition submission periods',
    'subjects'                 => 'Subject catalogue with units and department assignment',
    'subject_programs'         => 'Many-to-many: which programs can petition which subjects',
    'subject_offerings'        => 'Per-semester subject availability and min petitioner count',
    'student_term_enrollments' => 'Enrollment verification per student per semester',
    'petition_groups'          => 'Grouped petitions for the same subject-semester cohort',
    'petitions'                => 'Individual student petition records',
    'petition_group_members'   => 'Membership join table linking petitions to groups',
    'petition_documents'       => 'Uploaded supporting documents with verification status',
    'petition_approvals'       => 'Sequential approval workflow steps per petition group',
    'fee_assessments'          => 'Fee records issued by Accounting per petition',
    'payments'                 => 'Payment records with idempotency and status tracking',
];

echo "--- Required Tables Check ---" . PHP_EOL;
$missingTables = [];
foreach ($requiredTables as $table => $purpose) {
    if (in_array($table, $tableNames, true)) {
        echo "[PRESENT]  {$table}" . PHP_EOL;
        $passed[] = "Table exists: {$table}";
    } else {
        echo "[MISSING]  {$table}  ({$purpose})" . PHP_EOL;
        $missingTables[] = $table;
        $errors[] = "Missing required table: {$table}";
    }
}
echo PHP_EOL;

// ---- 3. Inspect columns for key tables ----
function get_columns(string $table): array {
    return query(
        'SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_KEY, COLUMN_DEFAULT, EXTRA, COLUMN_COMMENT
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
         ORDER BY ORDINAL_POSITION',
        [$table]
    )->fetchAll();
}

function check_column(string $table, string $col, array &$errors): bool {
    $cols = query(
        'SELECT COLUMN_NAME FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
        [$table, $col]
    )->fetchColumn();
    if (!$cols) {
        $errors[] = "Missing column: {$table}.{$col}";
        echo "  [MISSING COL]  {$table}.{$col}" . PHP_EOL;
        return false;
    }
    return true;
}

echo "--- Column Verification for Core Tables ---" . PHP_EOL;

// users table — central identity table
echo PHP_EOL . "[users] Critical columns:" . PHP_EOL;
$userCols = ['user_id','email','username','password_hash','role','is_active','auth_version',
             'email_verified_at','last_login_at','created_at','updated_at'];
foreach ($userCols as $c) check_column('users', $c, $errors);

// students
echo PHP_EOL . "[students] Critical columns:" . PHP_EOL;
$studentCols = ['student_id','user_id','student_number','first_name','last_name','program_id','year_level'];
foreach ($studentCols as $c) check_column('students', $c, $errors);

// employees
echo PHP_EOL . "[employees] Critical columns:" . PHP_EOL;
$empCols = ['employee_id','user_id','employee_number','first_name','last_name','department_id'];
foreach ($empCols as $c) check_column('employees', $c, $errors);

// petition_approvals — critical for approval workflow
echo PHP_EOL . "[petition_approvals] Critical columns:" . PHP_EOL;
$approvalCols = ['approval_id','group_id','sequence_no','approval_role','approver_id','status','remarks','acted_at'];
foreach ($approvalCols as $c) check_column('petition_approvals', $c, $errors);

// fee_assessments
echo PHP_EOL . "[fee_assessments] Critical columns:" . PHP_EOL;
$feeCols = ['assessment_id','petition_id','revision_no','amount','currency','status','issued_by','issued_at'];
foreach ($feeCols as $c) check_column('fee_assessments', $c, $errors);

// payments
echo PHP_EOL . "[payments] Critical columns:" . PHP_EOL;
$paymentCols = ['payment_id','assessment_id','amount','currency','provider','provider_transaction_id',
                'idempotency_key','status','paid_at','receipt_reference','verified_at'];
foreach ($paymentCols as $c) check_column('payments', $c, $errors);

// audit_logs
echo PHP_EOL . "[audit_logs] Critical columns:" . PHP_EOL;
$auditCols = ['audit_id','actor_user_id','action','entity_id','ip_address','created_at'];
foreach ($auditCols as $c) check_column('audit_logs', $c, $errors);
echo PHP_EOL;

// ---- 4. Foreign Key Verification ----
echo "--- Foreign Key Relationships ---" . PHP_EOL;
$fks = query(
    'SELECT TABLE_NAME, COLUMN_NAME, CONSTRAINT_NAME,
            REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
     FROM information_schema.KEY_COLUMN_USAGE
     WHERE TABLE_SCHEMA = DATABASE()
       AND REFERENCED_TABLE_NAME IS NOT NULL
     ORDER BY TABLE_NAME, CONSTRAINT_NAME'
)->fetchAll();

if (count($fks) > 0) {
    foreach ($fks as $fk) {
        echo sprintf("  %-35s %-20s -> %s.%s" . PHP_EOL,
            $fk['TABLE_NAME'] . '.' . $fk['COLUMN_NAME'],
            '(' . $fk['CONSTRAINT_NAME'] . ')',
            $fk['REFERENCED_TABLE_NAME'],
            $fk['REFERENCED_COLUMN_NAME']
        );
    }
    $passed[] = "Foreign keys present: " . count($fks) . " constraint(s) found";
} else {
    $warnings[] = "No foreign keys found — referential integrity not enforced at DB level";
    echo "  [WARNING] No foreign keys detected." . PHP_EOL;
}
echo PHP_EOL;

// ---- 5. Index Verification ----
echo "--- Index Check (Performance & Uniqueness) ---" . PHP_EOL;
$indexes = query(
    'SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS columns
     FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE()
     GROUP BY TABLE_NAME, INDEX_NAME, NON_UNIQUE
     ORDER BY TABLE_NAME, INDEX_NAME'
)->fetchAll();

foreach ($indexes as $idx) {
    $type = $idx['INDEX_NAME'] === 'PRIMARY' ? 'PK' : ($idx['NON_UNIQUE'] == '0' ? 'UNIQUE' : 'INDEX');
    echo sprintf("  %-30s %-10s %s (%s)" . PHP_EOL,
        $idx['TABLE_NAME'], $type, $idx['INDEX_NAME'], $idx['columns']);
}
$passed[] = "Indexes verified: " . count($indexes) . " index entries found";
echo PHP_EOL;

// ---- 6. Schema version check ----
echo "--- Schema Version ---" . PHP_EOL;
if (in_array('schema_versions', $tableNames, true)) {
    $ver = query('SELECT MAX(version) FROM schema_versions')->fetchColumn();
    if ((int)$ver === 1) {
        echo "[PASS] Schema version: {$ver} (expected: 1)" . PHP_EOL;
        $passed[] = "Schema version is v1";
    } else {
        $warnings[] = "Unexpected schema version: {$ver}";
        echo "[WARN] Schema version: {$ver} (expected: 1)" . PHP_EOL;
    }
}
echo PHP_EOL;

// ---- 7. Role enumeration check ----
echo "--- User Role Enumeration Verification ---" . PHP_EOL;
$roleCol = query(
    "SELECT COLUMN_TYPE FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role'"
)->fetchColumn();
echo "  users.role ENUM definition: {$roleCol}" . PHP_EOL;
$requiredRoles = ['student','department_head','superadmin','accounting','campus_director','vpaa','university_president'];
foreach ($requiredRoles as $role) {
    if (str_contains($roleCol, $role)) {
        echo "  [OK] Role '{$role}' defined in ENUM" . PHP_EOL;
    } else {
        $errors[] = "Role '{$role}' missing from users.role ENUM";
        echo "  [MISSING] Role '{$role}' NOT found in ENUM" . PHP_EOL;
    }
}
echo PHP_EOL;

// ---- 8. Approval workflow role enumeration ----
echo "--- Petition Approval Role Enumeration ---" . PHP_EOL;
if (in_array('petition_approvals', $tableNames, true)) {
    $approvalRoleCol = query(
        "SELECT COLUMN_TYPE FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'petition_approvals' AND COLUMN_NAME = 'approval_role'"
    )->fetchColumn();
    echo "  petition_approvals.approval_role ENUM: {$approvalRoleCol}" . PHP_EOL;
    $approvalRoles = ['department_head','superadmin','accounting','campus_director','vpaa','university_president'];
    foreach ($approvalRoles as $role) {
        if (str_contains($approvalRoleCol, $role)) {
            echo "  [OK] Approval role '{$role}' defined" . PHP_EOL;
        } else {
            $errors[] = "Approval role '{$role}' missing from petition_approvals.approval_role ENUM";
            echo "  [MISSING] Approval role '{$role}' NOT found" . PHP_EOL;
        }
    }
}
echo PHP_EOL;

// ---- 9. Duplicate/conflicting structures ----
echo "--- Checking for Unexpected Extra Tables ---" . PHP_EOL;
$unexpectedTables = array_diff($tableNames, array_keys($requiredTables));
if (empty($unexpectedTables)) {
    echo "  [OK] No unexpected tables found." . PHP_EOL;
} else {
    foreach ($unexpectedTables as $t) {
        echo "  [NOTICE] Extra table not in required list: {$t}" . PHP_EOL;
        $warnings[] = "Extra table detected: {$t}";
    }
}
echo PHP_EOL;

// ---- 10. Live record counts (non-destructive) ----
echo "--- Record Counts (Non-Destructive) ---" . PHP_EOL;
$countTables = ['users','students','employees','departments','programs','semesters',
                'subjects','petitions','petition_groups','audit_logs','payments'];
foreach ($countTables as $t) {
    if (in_array($t, $tableNames, true)) {
        $count = query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn();
        echo sprintf("  %-35s %d row(s)" . PHP_EOL, $t, (int)$count);
    }
}
echo PHP_EOL;

// ---- SUMMARY ----
echo "=== STEP 2 SUMMARY ===" . PHP_EOL;
echo "Tables found:   " . count($tableNames) . PHP_EOL;
echo "Tables missing: " . count($missingTables) . PHP_EOL;
echo "Passed checks:  " . count($passed) . PHP_EOL;
echo "Warnings:       " . count($warnings) . PHP_EOL;
echo "Errors:         " . count($errors) . PHP_EOL . PHP_EOL;

if (!empty($warnings)) {
    echo "WARNINGS:" . PHP_EOL;
    foreach ($warnings as $w) echo "  [WARN] {$w}" . PHP_EOL;
    echo PHP_EOL;
}

if (empty($errors)) {
    echo "ALL SCHEMA VERIFICATION CHECKS PASSED." . PHP_EOL;
    exit(0);
} else {
    echo "ERRORS:" . PHP_EOL;
    foreach ($errors as $e) echo "  [ERROR] {$e}" . PHP_EOL;
    exit(1);
}

