<?php
// Included by login_database.php: uses only its disposable database and SMTP sink.
require_once dirname(__DIR__) . '/app/student_auth.php';
require_once dirname(__DIR__) . '/app/student_records.php';
function rejects_student(callable $action, string $description): void {
    try { $action(); } catch (DomainException $error) { expect_login(true, $description); return; }
    throw new RuntimeException($description);
}
function delivered_student_code(string $messageFile): string {
    $message = file_get_contents($messageFile);
    if (!preg_match('/(?:Your (?:login|registration|password reset) code is:|Verification code:).*?(\d{6})/s', $message, $matches)) throw new RuntimeException('Registration mail missing');
    return $matches[1];
}
// Recreate the previous OTP layout in this disposable database to exercise migration.
$beforeUsers = query('SELECT * FROM users ORDER BY user_id')->fetchAll();
$beforeStudents = query('SELECT * FROM students ORDER BY student_id')->fetchAll();
$beforeOtpCount = (int)query('SELECT COUNT(*) FROM student_otps')->fetchColumn();
query('ALTER TABLE student_otps DROP INDEX idx_otp_registration_email, DROP COLUMN email, DROP COLUMN purpose, MODIFY student_id INT NOT NULL');
$migration = preg_replace('/^--.*$/m', '', file_get_contents(dirname(__DIR__) . '/assets/database/migrations/005_student_account_registration.sql'));
db()->exec($migration);
expect_login($beforeUsers === query('SELECT * FROM users ORDER BY user_id')->fetchAll() && $beforeStudents === query('SELECT * FROM students ORDER BY student_id')->fetchAll() && $beforeOtpCount === (int)query('SELECT COUNT(*) FROM student_otps')->fetchColumn(), 'Migration preserves existing accounts, profiles and OTP records');
$_SESSION = [];
query('DELETE FROM auth_rate_limits');
$newPassword = 'SecureStudent123!';
query("UPDATE system_settings SET setting_value='1' WHERE setting_key='require_evsu_email'");
expect_login(valid_registration_email('student@evsu.edu.ph'), 'Enabled setting accepts the exact EVSU domain');
expect_login(!valid_registration_email('student@gmail.com'), 'Enabled setting rejects personal email domains');
expect_login(!valid_registration_email('student@evsu.edu.ph.fake.com'), 'Enabled setting rejects deceptive EVSU-like domains');
query("UPDATE system_settings SET setting_value='0' WHERE setting_key='require_evsu_email'");
expect_login(valid_registration_email('student@gmail.com') && valid_registration_email('student@yahoo.com') && valid_registration_email('student@outlook.com'), 'Disabled setting accepts valid personal email domains');
expect_login(!valid_registration_email('not-an-email'), 'Disabled setting still rejects invalid email formats');
rejects_student(fn()=>student_login('', ''), 'Login requires Student ID and password');
rejects_student(fn()=>begin_student_registration('new@example.test', 'NEW-001', 'weak'), 'Weak registration password rejected');
query("UPDATE system_settings SET setting_value='1' WHERE setting_key='require_evsu_email'");
rejects_student(fn()=>begin_student_registration('new@outside.test', 'NEW-001', $newPassword), 'Registration rejects non-EVSU email while restriction is enabled');
query("UPDATE system_settings SET setting_value='0' WHERE setting_key='require_evsu_email'");
rejects_student(fn()=>begin_student_registration('new@example.test', '', $newPassword), 'Registration requires Student ID');
rejects_student(fn()=>begin_student_registration('student@example.test', 'NEW-001', $newPassword), 'Duplicate registered email rejected');
rejects_student(fn()=>begin_student_registration('new@example.test', 'TEST-STUDENT', $newPassword), 'Duplicate Student ID rejected');
begin_student_registration('new@example.test', 'NEW-001', $newPassword);
$newChallenge = $_SESSION['otp_challenge'];
$newCode = delivered_student_code($messageFile);
expect_login(password_verify($newPassword, $_SESSION['student_pending']['password_hash']), 'Pending password is securely hashed');
expect_login(!query("SELECT 1 FROM users WHERE email='new@example.test'")->fetchColumn(), 'No account created before verification and profile completion');
rejects_student(fn()=>complete_student_registration('New', 'Student', $programId, 1), 'Profile completion cannot bypass OTP');
expect_login(verify_otp($newChallenge, $newCode) === null, 'Registration OTP cannot authenticate through legacy login');
expect_login(!verify_registration_otp($newChallenge, '000000'), 'Incorrect registration OTP rejected');
expect_login(verify_registration_otp($newChallenge, $newCode), 'Registration OTP delivered and verified through local SMTP');
expect_login(!verify_registration_otp($newChallenge, $newCode), 'Registration OTP cannot be reused');
rejects_student(fn()=>complete_student_registration('', 'Student', $programId, 1), 'Required profile details enforced');
rejects_student(fn()=>complete_student_registration('New', 'Student', 0, 1), 'Invalid profile program rejected');
query('UPDATE programs SET is_active=0 WHERE program_id=?', [$programId]);
rejects_student(fn()=>complete_student_registration('New', 'Student', $programId, 1), 'Inactive profile program rejected');
query('UPDATE programs SET is_active=1 WHERE program_id=?', [$programId]);
$newUser = complete_student_registration('New', 'Student', $programId, 1);
expect_login((int)profile($newUser)['program_id'] === (int)$programId, 'Registration saves the selected program ID');
expect_login(!$newUser['is_active'] && $newUser['email_verified_at'] && password_verify($newPassword, $newUser['password_hash']), 'Verified personal-email registration remains inactive with a secure password');
expect_login(profile($newUser)['student_number'] === 'NEW-001', 'Registered student profile is dashboard compatible');
rejects_student(fn()=>complete_student_registration('New', 'Student', $programId, 1), 'Registration completion cannot be replayed');
expect_login(student_login('NEW-001', $newPassword) === null, 'Verified personal-email account cannot log in before approval');
$adminUserId = (int)query("SELECT user_id FROM users WHERE role='superadmin' LIMIT 1")->fetchColumn();
approve_new_personal_student((int)profile($newUser)['student_id'], $adminUserId);
expect_login((bool)query('SELECT is_active FROM users WHERE user_id=?', [$newUser['user_id']])->fetchColumn(), 'Super Admin approval activates the verified personal-email account');
expect_login((int)query('SELECT COUNT(*) FROM student_term_enrollments WHERE student_id=?', [profile($newUser)['student_id']])->fetchColumn() === 0, 'Account activation does not certify enrollment');
expect_login(student_login('NEW-001', $newPassword)['user_id'] === $newUser['user_id'], 'Student ID and password login succeeds');
expect_login(student_login('NEW-001', 'incorrect') === null, 'Incorrect student password rejected');
expect_login(student_login("' OR 1=1 --", $newPassword) === null, 'SQL injection identity rejected');
expect_login(student_login('MISSING', $newPassword) === null, 'Missing account rejected');
query('UPDATE users SET is_active=0 WHERE user_id=?', [$newUser['user_id']]);
expect_login(student_login('NEW-001', $newPassword) === null, 'Inactive student password login rejected');
query('UPDATE users SET is_active=1, email_verified_at=NULL WHERE user_id=?', [$newUser['user_id']]);
expect_login(student_login('NEW-001', $newPassword) === null, 'Unverified student password login rejected');
query('UPDATE users SET email_verified_at=UTC_TIMESTAMP() WHERE user_id=?', [$newUser['user_id']]);
$oldSession = session_id();
login_user(student_login('NEW-001', $newPassword));
expect_login(session_id() !== $oldSession && current_user()['user_id'] === $newUser['user_id'], 'Password login regenerates session and authenticates student');
query('DELETE FROM auth_rate_limits');
for ($i=0; $i<10; $i++) student_login('NEW-001', 'incorrect');
rejects_student(fn()=>student_login('NEW-001', $newPassword), 'Student account login rate limit enforced');
query('DELETE FROM auth_rate_limits');
$_SESSION = [];
query('UPDATE users SET is_active=1 WHERE user_id=?', [$studentUserId]);
begin_student_registration('student@example.test', 'TEST-STUDENT', $newPassword, true);
expect_login(query('SELECT password_hash FROM users WHERE user_id=?', [$studentUserId])->fetchColumn() === null, 'Existing passwordless account unchanged before OTP');
$setupAccount = verify_otp($_SESSION['otp_challenge'], delivered_student_code($messageFile));
expect_login($setupAccount !== null, 'Existing account password setup verifies OTP');
complete_student_password_setup($setupAccount);
expect_login(student_login('TEST-STUDENT', $newPassword)['user_id'] === $studentUserId, 'Existing student logs in with newly verified password');
rejects_student(fn()=>begin_student_registration('student@example.test', 'TEST-STUDENT', 'DifferentPassword123!', true), 'Password setup cannot overwrite an existing password');

// Registration-specific expiration, attempt limits, resend and final duplicate race.
query('DELETE FROM auth_rate_limits');
begin_student_registration('limits@example.test', 'LIMITS-001', $newPassword);
$oldChallenge = $_SESSION['otp_challenge'];
$oldCode = delivered_student_code($messageFile);
query('UPDATE student_otps SET expires_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 SECOND) WHERE challenge_id=?', [$oldChallenge]);
expect_login(!verify_registration_otp($oldChallenge, $oldCode), 'Expired registration OTP rejected');
query('DELETE FROM auth_rate_limits');
begin_student_registration('limits@example.test', 'LIMITS-001', $newPassword);
$limitedChallenge = $_SESSION['otp_challenge'];
$limitedCode = delivered_student_code($messageFile);
expect_login(query('SELECT revoked_at FROM student_otps WHERE challenge_id=?', [$oldChallenge])->fetchColumn() !== null, 'New registration OTP revokes previous challenge');
for ($i=0; $i<5; $i++) expect_login(!verify_registration_otp($limitedChallenge, '000000'), 'Registration OTP incorrect attempt ' . ($i+1));
expect_login(!verify_registration_otp($limitedChallenge, $limitedCode), 'Registration OTP blocked after five failures');
query('DELETE FROM auth_rate_limits');
begin_student_registration('race@example.test', 'RACE-001', $newPassword);
expect_login(verify_registration_otp($_SESSION['otp_challenge'], delivered_student_code($messageFile)), 'Duplicate-race fixture email verified');
query("INSERT INTO students (user_id,student_number,first_name,last_name,program_id,year_level) VALUES (?, 'RACE-001', 'Race', 'Student', ?, 1)", [$employeeUserId,$programId]);
rejects_student(fn()=>complete_student_registration('Race', 'Student', $programId, 1), 'Concurrent duplicate Student ID rejected at final insert');
expect_login(!query("SELECT 1 FROM users WHERE email='race@example.test'")->fetchColumn(), 'Duplicate registration transaction leaves no orphan account');

// Optional official roster: empty preserves current behavior; populated requires an active exact pair.
query("INSERT INTO official_student_roster (student_number,email) VALUES ('ROSTER-001','roster@example.test')");
query('DELETE FROM auth_rate_limits'); $_SESSION=[];
rejects_student(fn()=>begin_student_registration('wrong@example.test','ROSTER-001',$newPassword),'Populated roster rejects mismatching student number and email');
rejects_student(fn()=>begin_student_registration('roster@example.test','WRONG-ROSTER',$newPassword),'Populated roster rejects an unlisted student number');
begin_student_registration('roster@example.test','ROSTER-001',$newPassword);
expect_login(isset($_SESSION['student_pending']['challenge']),'Populated roster accepts the exact active student number and email pair');
query('DELETE FROM official_student_roster');

// EVSU registrations activate automatically only after the verified OTP flow.
query('DELETE FROM auth_rate_limits'); $_SESSION=[];
begin_student_registration('new@evsu.edu.ph', 'NEW-EVSU-001', $newPassword);
$evsuChallenge = $_SESSION['otp_challenge'];
expect_login(verify_registration_otp($evsuChallenge, delivered_student_code($messageFile)), 'EVSU registration ownership verified by delivered OTP');
$evsuUser = complete_student_registration('Evsu', 'Student', $programId, 1);
expect_login((bool)$evsuUser['is_active'] && !empty($evsuUser['email_verified_at']), 'Verified EVSU account activates automatically');
expect_login((int)query('SELECT COUNT(*) FROM student_term_enrollments WHERE student_id=?', [profile($evsuUser)['student_id']])->fetchColumn() === 0, 'EVSU account activation leaves enrollment unverified');
rejects_student(fn()=>approve_new_personal_student((int)profile($evsuUser)['student_id'], $adminUserId), 'Manual personal-email approval cannot act on an already active EVSU account');
query("UPDATE system_settings SET setting_value='1' WHERE setting_key='require_evsu_email'");
rejects_student(fn()=>begin_student_registration('blocked@example.test', 'BLOCKED-001', $newPassword), 'Non-EVSU registration rejected while personal email is disabled');
