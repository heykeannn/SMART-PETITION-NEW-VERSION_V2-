<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/academic_setup.php';
require_once __DIR__ . '/system_settings.php';

function student_password(string $password): void {
    if (strlen($password) > 72) throw new DomainException('Password is too long. Please use a shorter password.');
    if (strlen($password) < 12 || !preg_match('/[A-Z]/', $password)
        || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password) || !preg_match('/[^A-Za-z0-9]/', $password)) {
        throw new DomainException('Use at least 12 characters with uppercase, lowercase, a number, and a special character.');
    }
}
function student_number(string $number): void {
    // Existing records have no prescribed numeric pattern; preserve their formats.
    if ($number === '' || strlen($number) > 30 || preg_match('/[\x00-\x1F\x7F]/', $number)) {
        throw new DomainException('Enter a Student ID Number of 1–30 characters without control characters.');
    }
}
function student_login(string $number, string $password): ?array {
    if ($number === '' || $password === '') throw new DomainException('Student ID Number and Password are required.');
    if (!rate_limit('student-login-ip', $_SERVER['REMOTE_ADDR'] ?? '', 50, 900)
        || !rate_limit('student-login-account', strtolower($number), 10, 900)) {
        throw new DomainException('Too many login attempts. Please try again in 15 minutes.');
    }
    $user = query("SELECT u.* FROM users u JOIN students s ON s.user_id=u.user_id WHERE (s.student_number=? OR u.email=?) AND u.role='student' AND s.is_deleted=0", [$number, $number])->fetch();
    $hash = $user['password_hash'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
    $valid = password_verify($password, $hash);
    if (!$valid || !$user || !$user['is_active'] || !$user['email_verified_at']) {
        audit('student_login_failed'); return null;
    }
    if (password_needs_rehash($hash, PASSWORD_DEFAULT)) query('UPDATE users SET password_hash=? WHERE user_id=?', [password_hash($password, PASSWORD_DEFAULT), $user['user_id']]);
    return $user;
}
function begin_student_registration(string $email, string $number, string $password, bool $setup = false): void {
    if (!$setup && !valid_registration_email($email)) {
        throw new DomainException(require_evsu_email()
            ? 'Registration requires an official EVSU email address (@evsu.edu.ph).'
            : 'Enter a valid email address.');
    }
    if ($setup && !valid_student_email($email)) throw new DomainException('Enter an email address from an approved student email domain.');
    student_number($number);
    student_password($password);
    if (!$setup && !official_roster_matches($number, $email)) {
        throw new DomainException('The Student ID Number and email do not match the official student roster. Contact the registrar.');
    }
    $existing = query('SELECT u.*, s.student_number FROM users u LEFT JOIN students s ON s.user_id=u.user_id WHERE u.email=?', [$email])->fetch();
    if ($setup) {
        if (!$existing || $existing['role'] !== 'student' || !$existing['is_active'] || $existing['password_hash'] !== null || $existing['student_number'] !== $number) {
            throw new DomainException('Password setup is unavailable for these details. Use Login or contact the administrator.');
        }
    } else {
        if ($existing) throw new DomainException('This email is already registered. Use Login or set up your existing account password.');
        if (query('SELECT 1 FROM students WHERE student_number=?', [$number])->fetchColumn()) throw new DomainException('This Student ID Number is already registered.');
    }
    $pending = ['email'=>$email, 'number'=>$number, 'password_hash'=>password_hash($password, PASSWORD_DEFAULT), 'purpose'=>$setup ? 'setup' : 'registration'];
    unset($_SESSION['student_pending']);
    request_otp($email, $setup ? 'login' : 'registration');
    $pending['challenge'] = $_SESSION['otp_challenge'];
    $_SESSION['student_pending'] = $pending;
}
function verify_registration_otp(string $challenge, string $otp): bool {
    $pending = $_SESSION['student_pending'] ?? [];
    if (($pending['purpose'] ?? '') !== 'registration' || ($pending['challenge'] ?? '') !== $challenge) return false;
    if (!rate_limit('otp-verify-ip', $_SERVER['REMOTE_ADDR'] ?? '', 30, 900)) return false;
    $pdo = db(); $pdo->beginTransaction();
    try {
        $row = query("SELECT * FROM student_otps WHERE challenge_id=? AND purpose='registration' FOR UPDATE", [$challenge])->fetch();
        if (!$row || $row['email'] !== $pending['email'] || $row['consumed_at'] || $row['revoked_at'] || $row['attempts'] >= 5 || strtotime($row['expires_at']) <= time()) { $pdo->commit(); return false; }
        query('UPDATE student_otps SET attempts=attempts+1 WHERE challenge_id=?', [$challenge]);
        if (!preg_match('/^\d{6}$/D', $otp) || !password_verify(hash_hmac('sha256', $otp, app_key()), $row['otp_hash'])) { $pdo->commit(); return false; }
        query('UPDATE student_otps SET consumed_at=UTC_TIMESTAMP() WHERE challenge_id=?', [$challenge]);
        $pdo->commit();
        session_regenerate_id(true);
        $_SESSION['student_pending']['verified_until'] = time() + 900;
        return true;
    } catch (Throwable $error) { $pdo->rollBack(); throw $error; }
}

/**
 * Suggest registration names only after the registration OTP has been verified.
 * This is a convenience for the form, not an identity assertion.
 */
function student_registration_name_suggestion(): array {
    $pending = $_SESSION['student_pending'] ?? [];
    if (($pending['purpose'] ?? '') !== 'registration'
        || !is_numeric($pending['verified_until'] ?? null)
        || (int)$pending['verified_until'] <= time()) {
        return [];
    }

    $email = is_string($pending['email'] ?? null) ? trim($pending['email']) : '';
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) return [];

    $at = strrpos($email, '@');
    if ($at === false || strtolower(substr($email, $at + 1)) !== 'evsu.edu.ph') return [];

    $localPart = substr($email, 0, $at);
    if (!preg_match('/\A([a-z]+)\.([a-z]+)\z/iD', $localPart, $matches)) return [];

    return [
        'first_name' => ucfirst(strtolower($matches[1])),
        'last_name' => ucfirst(strtolower($matches[2])),
    ];
}

function complete_student_registration(string $first, string $last, int $program, int $year, ?int $curriculumId = null): array {
    $pending = $_SESSION['student_pending'] ?? [];
    if (($pending['purpose'] ?? '') !== 'registration' || ($pending['verified_until'] ?? 0) <= time()) throw new DomainException('Verify your email again before completing registration.');
    if (!valid_registration_email((string)($pending['email'] ?? ''))) {
        throw new DomainException(require_evsu_email()
            ? 'Registration requires an official EVSU email address (@evsu.edu.ph).'
            : 'Enter a valid email address.');
    }
    if ($first === '' || $last === '' || strlen($first) > 100 || strlen($last) > 100
        || preg_match('/[\x00-\x1F\x7F]/u', $first) !== 0 || preg_match('/[\x00-\x1F\x7F]/u', $last) !== 0
        || $year < 1 || $year > 32767
        || !query('SELECT 1 FROM programs WHERE program_id=? AND is_active=1', [$program])->fetchColumn()) throw new DomainException('Enter your name, select a valid active program, and enter a positive year level.');
    $foundationReady = function_exists('academic_foundation_schema_ready') && academic_foundation_schema_ready();
    if ($foundationReady && $curriculumId !== null) {
        throw new DomainException('Curriculum assignment is completed by authorized academic personnel after admission-cohort verification.');
    }
    if (!$foundationReady && $curriculumId !== null) {
        if (!function_exists('curriculum_is_applicable_for_program') || !curriculum_is_applicable_for_program($curriculumId, $program)) throw new DomainException('Select an active, academically reviewed curriculum for the selected program.');
    }
    $pdo = db(); $pdo->beginTransaction();
    try {
        $otp = query("SELECT * FROM student_otps WHERE challenge_id=? AND purpose='registration' FOR UPDATE", [$pending['challenge']])->fetch();
        if (!$otp || !$otp['consumed_at'] || $otp['revoked_at'] || $otp['email'] !== $pending['email'] || strtotime($otp['consumed_at']) + 900 <= time()) throw new DomainException('Email verification expired. Start registration again.');
        $emailDomain = strtolower(substr((string)$pending['email'], strrpos((string)$pending['email'], '@') + 1));
        $isEvsuEmail = $emailDomain === 'evsu.edu.ph';
        query("INSERT INTO users (email,password_hash,role,is_active,email_verified_at) VALUES (?,?,'student',?,UTC_TIMESTAMP())", [$pending['email'], $pending['password_hash'], $isEvsuEmail ? 1 : 0]);
        $id = (int)$pdo->lastInsertId();
        query('INSERT INTO students (user_id,student_number,first_name,last_name,program_id,year_level) VALUES (?,?,?,?,?,?)', [$id,$pending['number'],$first,$last,$program,$year]);
        $studentId = (int)query('SELECT student_id FROM students WHERE user_id=?', [$id])->fetchColumn();
        if ($curriculumId !== null) query('INSERT INTO student_academic_profiles (student_id, curriculum_id) VALUES (?,?)',[$studentId,$curriculumId]);
        query('UPDATE student_otps SET revoked_at=UTC_TIMESTAMP() WHERE challenge_id=?', [$pending['challenge']]);
        audit('student_registered', $id);
        if (!$isEvsuEmail) audit('student_registration_pending_approval', $id);
        $user = query('SELECT * FROM users WHERE user_id=?', [$id])->fetch();
        $studentId = (int)query('SELECT student_id FROM students WHERE user_id=?', [$id])->fetchColumn();
        $pdo->commit();
        unset($_SESSION['student_pending']);
        if ($studentId > 0 && !empty($user['is_active'])) {
            try {
                notify_pending_enrollment($studentId);
            } catch (Throwable $notificationError) {
                // Registration must not be rolled back by a notification failure.
                error_log('Enrollment pending notification failed: ' . get_class($notificationError));
            }
        }
        return $user;
    } catch (Throwable $error) {
        $pdo->rollBack();
        if ($error instanceof PDOException && $error->getCode() === '23000') throw new DomainException('That email or Student ID is already registered. Please use Login.');
        throw $error;
    }
}
function complete_student_password_setup(array $account): void {
    $pending = $_SESSION['student_pending'] ?? [];
    if (($pending['purpose'] ?? '') !== 'setup' || ($pending['challenge'] ?? '') !== ($_SESSION['otp_challenge'] ?? '')) throw new DomainException('Start password setup again.');
    $updated = query("UPDATE users u JOIN students s ON s.user_id=u.user_id SET u.password_hash=? WHERE u.user_id=? AND u.email=? AND s.student_number=? AND u.role='student' AND u.is_active=1 AND u.password_hash IS NULL AND u.email_verified_at IS NOT NULL", [$pending['password_hash'], $account['user_id'], $pending['email'], $pending['number']]);
    if ($updated->rowCount() !== 1) throw new DomainException('Password setup is unavailable. Please use Login.');
    audit('student_password_created', (int)$account['user_id']);
    unset($_SESSION['student_pending']);
}
