<?php
declare(strict_types=1);
const DASHBOARDS = [
    'department_head' => '/department_head/departHead_dashboard.php',
    'faculty' => '/faculty/faculty_dashboard.php',
    'superadmin' => '/superadmin/admin.php',
    'accounting' => '/accounting/accounting_dashboard.php',
    'cashier' => '/cashier/cashier_dashboard.php',
    'campus_director' => '/campusdirector/campusdirector_dashboard.php',
    'vpaa' => '/vicepresident/vicepresident_dashboard.php',
    'university_president' => '/president/president_dashboard.php',
    'student' => '/student/student_dashboard.php',
];
function audit(string $action, ?int $actor = null, ?int $entity = null, ?string $details = null): void {
    query('INSERT INTO audit_logs (actor_user_id, action, entity_id, details, ip_address) VALUES (?, ?, ?, ?, ?)', [$actor, $action, $entity, $details, substr($_SERVER['REMOTE_ADDR'] ?? 'cli', 0, 45)]);
}
function current_user(): ?array {
    if (empty($_SESSION['user_id'])) return null;
    if (time() - ($_SESSION['last_seen'] ?? 0) > (int) env('SESSION_IDLE_SECONDS', '1800')) {
        unset($_SESSION['user_id'], $_SESSION['temporary_password_change']); return null;
    }
    $user = query('SELECT user_id, email, username, role, is_active, auth_version, must_change_password FROM users WHERE user_id = ?', [$_SESSION['user_id']])->fetch();
    if (!$user || !$user['is_active'] || (int)$user['auth_version'] !== (int)($_SESSION['auth_version'] ?? 0)) {
        unset($_SESSION['user_id'], $_SESSION['temporary_password_change']); return null;
    }
    $_SESSION['last_seen'] = time();
    return $user;
}
function superadmin_temporary_password_issuance_matches(int $userId, int $authVersion): bool {
    $row = query("SELECT a.details, actor.role AS actor_role
        FROM audit_logs a
        JOIN users actor ON actor.user_id=a.actor_user_id
        WHERE a.action='employee_temporary_password_issued' AND a.entity_id=?
        ORDER BY a.audit_id DESC LIMIT 1", [$userId])->fetch();
    if (!$row || $row['actor_role'] !== 'superadmin') return false;
    $details = json_decode((string)$row['details'], true);
    return is_array($details) && (int)($details['credential_version'] ?? 0) === $authVersion;
}
function temporary_password_change_session_valid(array $user): bool {
    $grant = $_SESSION['temporary_password_change'] ?? null;
    return is_array($grant)
        && (int)($user['must_change_password'] ?? 0) === 1
        && !in_array($user['role'] ?? '', ['student','superadmin'], true)
        && (int)($grant['user_id'] ?? 0) === (int)$user['user_id']
        && (int)($grant['auth_version'] ?? 0) === (int)$user['auth_version']
        && (int)($grant['expires_at'] ?? 0) > time()
        && superadmin_temporary_password_issuance_matches((int)$user['user_id'], (int)$user['auth_version']);
}
function require_role(string|array $roles): array {
    $roles = (array)$roles;
    $user = current_user();
    if (!$user) {
        if (in_array('student', $roles, true)) {
            if (basename($_SERVER['SCRIPT_NAME'] ?? '') === 'student_apply.php') $_SESSION['student_return'] = '/student/student_apply.php';
            redirect('/student/student_login.php');
        }
        redirect('/employee/employee_login.php');
    }
    if (!in_array($user['role'], $roles, true)) { http_response_code(403); exit('You do not have access to this page.'); }
    if (isset($_SESSION['temporary_password_change']) && !temporary_password_change_session_valid($user)) {
        unset($_SESSION['user_id'], $_SESSION['auth_version'], $_SESSION['temporary_password_change']);
        session_regenerate_id(true);
        flash('Your restricted password-change session expired. Sign in again.');
        redirect('/employee/employee_login.php');
    }
    // Enforce mandatory password change before allowing access to any protected page.
    // Skip enforcement on the change-password page itself to avoid redirect loops.
    if ((int)($user['must_change_password'] ?? 0) === 1
        && $user['role'] !== 'student'
        && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'employee_changepass.php'
        && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'logout.php') {
        redirect('/employee/employee_changepass.php');
    }
    return $user;
}
function profile(array $user): array {
    if ($user['role'] === 'student') {
        $row = query('SELECT s.*, p.program_name, p.department_id FROM students s JOIN programs p ON p.program_id=s.program_id WHERE s.user_id=?', [$user['user_id']])->fetch();
    } else {
        $row = query('SELECT * FROM employees WHERE user_id=?', [$user['user_id']])->fetch();
    }
    if (!$row) throw new RuntimeException('Account profile is missing.');
    return $row;
}
function login_user(array $user): void {
    session_regenerate_id(true);
    $_SESSION = ['user_id' => (int)$user['user_id'], 'auth_version' => (int)$user['auth_version'], 'last_seen' => time(), 'csrf' => bin2hex(random_bytes(32))];
    if ((int)($user['must_change_password'] ?? 0) === 1
        && !in_array($user['role'] ?? '', ['student','superadmin'], true)
        && superadmin_temporary_password_issuance_matches((int)$user['user_id'], (int)$user['auth_version'])) {
        $_SESSION['temporary_password_change'] = [
            'user_id' => (int)$user['user_id'],
            'auth_version' => (int)$user['auth_version'],
            'issued_at' => time(),
            'expires_at' => time() + 600,
        ];
    }
    query('UPDATE users SET last_login_at=UTC_TIMESTAMP() WHERE user_id=?', [$user['user_id']]);
    audit('login_success', (int)$user['user_id']);
}
// Atomic, database-backed limits survive new sessions and work across PHP workers.
function rate_limit(string $scope, string $identity, int $limit, int $seconds): bool {
    $key = hash_hmac('sha256', $scope . ':' . $identity, app_key());
    $pdo = db(); $pdo->beginTransaction();
    try {
        query('INSERT IGNORE INTO auth_rate_limits (bucket_key, hits, expires_at) VALUES (?, 0, ?)', [$key, gmdate('Y-m-d H:i:s', time() + $seconds)]);
        $row = query('SELECT hits, expires_at FROM auth_rate_limits WHERE bucket_key=? FOR UPDATE', [$key])->fetch();
        if (strtotime($row['expires_at']) <= time()) {
            query('UPDATE auth_rate_limits SET hits=0, expires_at=? WHERE bucket_key=?', [gmdate('Y-m-d H:i:s', time()+$seconds), $key]);
            $row['hits'] = 0;
        }
        $allowed = (int)$row['hits'] < $limit;
        if ($allowed) query('UPDATE auth_rate_limits SET hits=hits+1 WHERE bucket_key=?', [$key]);
        $pdo->commit(); return $allowed;
    } catch (Throwable $error) { $pdo->rollBack(); throw $error; }
}
function employee_login(string $identity, string $password): ?array {
    $identity = strtolower($identity);
    if (!rate_limit('employee-ip', $_SERVER['REMOTE_ADDR'] ?? '', 50, 900) || !rate_limit('employee-account', $identity, 10, 900)) return null;
    $user = query('SELECT u.* FROM users u JOIN employees e ON e.user_id=u.user_id WHERE u.email=? OR u.username=? LIMIT 1', [$identity, $identity])->fetch();
    // Valid dummy hash keeps a missing account on the password verification path.
    $hash = $user['password_hash'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
    $valid = password_verify($password, $hash);
    if (!$valid || !$user || !$user['is_active'] || $user['role'] === 'student' || !isset(DASHBOARDS[$user['role']])) {
        audit('employee_login_failed'); return null;
    }
    if (password_needs_rehash($hash, PASSWORD_DEFAULT)) query('UPDATE users SET password_hash=? WHERE user_id=?', [password_hash($password, PASSWORD_DEFAULT), $user['user_id']]);
    return $user;
}
function valid_student_email(string $email): bool {
    $domains = array_filter(array_map('trim', explode(',', strtolower(env('STUDENT_EMAIL_DOMAINS')))));
    return strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) && in_array(strtolower(substr(strrchr($email, '@'), 1)), $domains, true);
}
function request_otp(string $email, string $purpose = 'login'): void {
    if (!in_array($purpose, ['login', 'registration', 'password_reset'], true)) throw new DomainException('Invalid verification request.');
    if ($purpose === 'registration') {
        require_once __DIR__ . '/system_settings.php';
        if (!valid_registration_email($email)) throw new DomainException(require_evsu_email()
            ? 'Registration requires an official EVSU email address (@evsu.edu.ph).'
            : 'Enter a valid email address.');
    } elseif (!valid_student_email($email)) {
        throw new DomainException('Enter an email address from an approved student email domain.');
    }
    if (!rate_limit('otp-ip', $_SERVER['REMOTE_ADDR'] ?? '', 20, 3600) || !rate_limit('otp-email-hour', $email, 5, 3600) || !rate_limit('otp-cooldown', $email, 1, 60)) {
        throw new DomainException('Please wait at least 60 seconds before requesting another code. Request limits also apply per hour.');
    }
    $challenge = bin2hex(random_bytes(32));
    $_SESSION['otp_challenge'] = $challenge;
    $_SESSION['otp_email'] = $email;
    $_SESSION['otp_sent_at'] = time();
    $user = query("SELECT u.*, s.student_id FROM users u JOIN students s ON s.user_id=u.user_id WHERE u.email=? AND u.role='student' AND u.is_active=1 AND s.is_deleted=0", [$email])->fetch();
    if (!$user && $purpose !== 'registration') { audit('otp_requested'); return; } // Identical browser flow for unregistered/inactive addresses.
    $otp = (string)random_int(100000, 999999);
    $pdo = db(); $pdo->beginTransaction();
    try {
        if ($purpose !== 'registration') {
            query('SELECT user_id FROM users WHERE user_id=? FOR UPDATE', [$user['user_id']]);
            query("UPDATE student_otps SET revoked_at=UTC_TIMESTAMP() WHERE student_id=? AND (consumed_at IS NULL OR purpose='password_reset') AND revoked_at IS NULL", [$user['student_id']]);
        } else {
            query("UPDATE student_otps SET revoked_at=UTC_TIMESTAMP() WHERE email=? AND purpose='registration' AND revoked_at IS NULL", [$email]);
        }
        query('INSERT INTO student_otps (challenge_id, student_id, email, purpose, otp_hash, expires_at) VALUES (?, ?, ?, ?, ?, ?)', [$challenge, $purpose !== 'registration' ? $user['student_id'] : null, $email, $purpose, password_hash(hash_hmac('sha256', $otp, app_key()), PASSWORD_DEFAULT), gmdate('Y-m-d H:i:s', time()+300)]);
        audit('otp_requested', $user ? (int)$user['user_id'] : null);
        $pdo->commit();
    } catch (Throwable $error) { $pdo->rollBack(); throw $error; }
    try {
        require_once __DIR__ . '/mail.php';
        send_otp($email, $otp, $purpose);
    } catch (Throwable $error) {
        query('UPDATE student_otps SET revoked_at=UTC_TIMESTAMP() WHERE challenge_id=?', [$challenge]);
        audit('otp_delivery_failed', $user ? (int)$user['user_id'] : null);
        error_log('EVSU OTP delivery failed. Check SMTP configuration; details withheld.');
        // Do not disclose whether an address is registered or leak SMTP diagnostics.
    }
}
function verify_otp(string $challenge, string $otp, string $purpose = 'login'): ?array {
    if (!in_array($purpose, ['login', 'password_reset'], true)) return null;
    if (!rate_limit('otp-verify-ip', $_SERVER['REMOTE_ADDR'] ?? '', 30, 900)) return null;
    $pdo = db(); $pdo->beginTransaction();
    try {
        $row = query('SELECT o.*, u.user_id, u.is_active, u.role, u.auth_version FROM student_otps o JOIN students s ON s.student_id=o.student_id JOIN users u ON u.user_id=s.user_id WHERE o.challenge_id=? AND o.purpose=? AND s.is_deleted=0 FOR UPDATE', [$challenge, $purpose])->fetch();
        if (!$row || !$row['is_active'] || $row['role'] !== 'student' || $row['consumed_at'] || $row['revoked_at'] || $row['attempts'] >= 5 || strtotime($row['expires_at']) <= time()) { $pdo->commit(); return null; }
        query('UPDATE student_otps SET attempts=attempts+1 WHERE challenge_id=?', [$challenge]);
        if (!preg_match('/^\d{6}$/D', $otp) || !password_verify(hash_hmac('sha256', $otp, app_key()), $row['otp_hash'])) {
            audit('otp_verification_failed', (int)$row['user_id']); $pdo->commit(); return null;
        }
        query('UPDATE student_otps SET consumed_at=UTC_TIMESTAMP() WHERE challenge_id=?', [$challenge]);
        query('UPDATE users SET email_verified_at=COALESCE(email_verified_at, UTC_TIMESTAMP()) WHERE user_id=?', [$row['user_id']]);
        audit('student_email_verified', (int)$row['user_id']);
        $pdo->commit(); return $row;
    } catch (Throwable $error) { $pdo->rollBack(); throw $error; }
}
