<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/academic_setup.php';
require_once dirname(__DIR__) . '/app/student_records.php';
require_once dirname(__DIR__) . '/app/temporary_employee_password.php';
require_once dirname(__DIR__) . '/app/cashier_schema.php';
require_once dirname(__DIR__) . '/app/subject_identity.php';
$user = require_role('superadmin');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405); header('Allow: POST'); exit('POST required.');
}
function management_password(string $password): void {
    if (strlen($password) < 12 || strlen($password) > 72 || !preg_match('/[A-Z]/', $password)
        || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password) || !preg_match('/[^A-Za-z0-9]/', $password))
        throw new DomainException('Use 12-72 characters with uppercase, lowercase, a number and a special character.');
}

function temporary_management_password(string $password): void {
    $error = temporary_employee_password_error($password);
    if ($error !== null) throw new DomainException($error);
}

function matching_password_confirmation(string $password): void {
    $confirmation = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
    if (!hash_equals($password, $confirmation)) throw new DomainException('Temporary passwords do not match.');
}

function required_text(string $name, int $max = 150): string {
    $value = post($name);
    if ($value === '' || mb_strlen($value) > $max) throw new DomainException("Invalid {$name}.");
    return $value;
}
function positive_id(string $name): int {
    $value = filter_var($_POST[$name] ?? null, FILTER_VALIDATE_INT);
    if (!$value || $value < 1) throw new DomainException("Invalid {$name}.");
    return $value;
}
function optional_id(string $name): ?int {
    $value = post($name);
    if ($value === '') return null;
    $id = filter_var($value, FILTER_VALIDATE_INT);
    if (!$id || $id < 1) throw new DomainException("Invalid {$name}.");
    return $id;
}

$section = preg_replace('/[^a-z_]/', '', strtolower(post('section'))) ?: 'users';
$action = post('action');
$pdo = db();
$pdo->beginTransaction();
$successMessage = 'Management record saved successfully.';
try {
    switch ($action) {
        case 'reset_employee_password':
            $id = positive_id('user_id');
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            temporary_management_password($password);
            matching_password_confirmation($password);
            $target = query("SELECT u.user_id, u.role, u.auth_version
                FROM users u
                JOIN employees e ON e.user_id=u.user_id
                WHERE u.user_id=? AND u.role NOT IN ('student','superadmin')
                FOR UPDATE", [$id])->fetch();
            if (!$target) throw new DomainException('Eligible employee account not found.');
            query('UPDATE users SET password_hash=?, must_change_password=1, auth_version=auth_version+1 WHERE user_id=?',
                [password_hash($password, PASSWORD_DEFAULT), $id]);
            audit('employee_password_reset', (int)$user['user_id'], $id);
            audit('employee_temporary_password_issued', (int)$user['user_id'], $id,
                json_encode(['credential_version'=>(int)$target['auth_version'] + 1], JSON_THROW_ON_ERROR));
            $successMessage = 'Employee password reset. Existing sessions were signed out and a password change is required at next login.';
            break;
        case 'save_department':
            $id = optional_id('department_id');
            $code = required_text('department_code', 30); $name = required_text('department_name');
            if ($id) query('UPDATE departments SET department_code=?, department_name=? WHERE department_id=?', [$code, $name, $id]);
            else { query('INSERT INTO departments (department_code, department_name) VALUES (?, ?)', [$code, $name]); $id = (int)$pdo->lastInsertId(); }
            audit('phase3_department_saved', (int)$user['user_id'], $id); break;
        case 'delete_department':
            $id = positive_id('department_id'); query('DELETE FROM departments WHERE department_id=?', [$id]);
            audit('phase3_department_deleted', (int)$user['user_id'], $id); break;
        case 'save_program':
            $id = optional_id('program_id'); $department = positive_id('department_id');
            $code = required_text('program_code', 30); $name = required_text('program_name');
            if ($id) query('UPDATE programs SET department_id=?, program_code=?, program_name=? WHERE program_id=?', [$department, $code, $name, $id]);
            else { query('INSERT INTO programs (department_id, program_code, program_name) VALUES (?, ?, ?)', [$department, $code, $name]); $id = (int)$pdo->lastInsertId(); }
            audit('phase3_program_saved', (int)$user['user_id'], $id); break;
        case 'delete_program':
            $id = positive_id('program_id'); query('DELETE FROM programs WHERE program_id=?', [$id]);
            audit('phase3_program_deleted', (int)$user['user_id'], $id); break;
        case 'save_subject':
            $id = optional_id('subject_id'); $department = positive_id('department_id');
            $code = required_text('subject_code', 30); $name = required_text('subject_name');
            $units = filter_var($_POST['units'] ?? null, FILTER_VALIDATE_FLOAT);
            if ($units === false || $units <= 0 || $units > 99) throw new DomainException('Units must be greater than zero.');
            $program = optional_id('program_id');
            if (!$program) {
                if (!$id) throw new DomainException('Select a program so duplicate subject identities can be checked within the correct academic scope.');
                $mappedPrograms = query('SELECT program_id FROM subject_programs WHERE subject_id=? ORDER BY program_id',[$id])->fetchAll(PDO::FETCH_COLUMN);
                if (count($mappedPrograms) !== 1) throw new DomainException('Select one program to validate this subject identity.');
                $program = (int)$mappedPrograms[0];
            }
            query('SELECT program_id FROM programs WHERE program_id=? FOR UPDATE',[$program])->fetchColumn();
            try {
                if ($id) query('UPDATE subjects SET subject_code=?, subject_name=?, units=?, department_id=? WHERE subject_id=?', [$code, $name, $units, $department, $id]);
                else { query('INSERT INTO subjects (subject_code, subject_name, units, department_id) VALUES (?, ?, ?, ?)', [$code, $name, $units, $department]); $id = (int)$pdo->lastInsertId(); }
                query('INSERT IGNORE INTO subject_programs (subject_id, program_id) VALUES (?, ?)', [$id, $program]);
                subject_identity_reserve((int)$program,$code,$name,(float)$units,$id);
            } catch(PDOException $error) {
                if(subject_identity_duplicate_error($error))throw new DomainException('This subject already exists.');
                throw $error;
            }
            audit('phase3_subject_saved', (int)$user['user_id'], $id); break;
        case 'delete_subject':
            $id = positive_id('subject_id');
            query('SELECT subject_id FROM subjects WHERE subject_id=? FOR UPDATE', [$id]);
            if (query('SELECT 1 FROM subject_offerings WHERE subject_id=? LIMIT 1', [$id])->fetchColumn())
                throw new DomainException('This subject has term offerings and cannot be deleted. Existing records are preserved.');
            query('DELETE FROM subject_programs WHERE subject_id=?', [$id]);
            query('DELETE FROM subjects WHERE subject_id=?', [$id]);
            audit('phase3_subject_deleted', (int)$user['user_id'], $id); break;
        case 'save_user':
            $id = optional_id('user_id'); $email = strtolower(required_text('email', 254));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new DomainException('Enter a valid email.');
            $username = strtolower(required_text('username', 100)); $role = post('role');
            $roles = ['department_head','superadmin','accounting','cashier','campus_director','vpaa','university_president'];
            if (!in_array($role, $roles, true)) throw new DomainException('Invalid employee role.');
            if ($role === 'cashier' && !cashier_role_schema_ready()) throw new DomainException('Cashier account support requires migration 035. No account was created.');
            $number = required_text('employee_number', 30); $first = required_text('first_name', 100); $last = required_text('last_name', 100);
            $department = $role === 'campus_director' ? null : optional_id('department_id');
            $password = post('password');
            if ($password !== '' || !$id) {
                if ($role === 'superadmin') management_password($password);
                else temporary_management_password($password);
                matching_password_confirmation($password);
            }
            if ($role === 'department_head' && !$department) throw new DomainException('Department Head requires a department.');
            if ($id) {
                $existing = query('SELECT u.role,e.department_id FROM users u JOIN employees e ON e.user_id=u.user_id WHERE u.user_id=? FOR UPDATE', [$id])->fetch();
                if (!$existing || $existing['role'] === 'faculty') throw new DomainException('Use Instructor Management for faculty profiles.');
                if ($existing['role'] !== $role) throw new DomainException('Role conversion requires a separate reviewed workflow.');
                query('UPDATE users SET email=?, username=?, auth_version=auth_version+1 WHERE user_id=?', [$email, $username, $id]);
                query('UPDATE employees SET employee_number=?, first_name=?, last_name=?, department_id=? WHERE user_id=?', [$number, $first, $last, $department, $id]);
                if ($role === 'campus_director' && $existing['department_id'] !== null) {
                    audit('employee_director_department_removed', (int)$user['user_id'], $id,
                        json_encode(['previous_department_id'=>(int)$existing['department_id'],'department_id'=>null], JSON_THROW_ON_ERROR));
                }
                if ($password !== '') {
                    query('UPDATE users SET password_hash=?, must_change_password=1 WHERE user_id=?', [password_hash($password, PASSWORD_DEFAULT), $id]);
                    if ($role !== 'superadmin') {
                        $credentialVersion = (int)query('SELECT auth_version FROM users WHERE user_id=?', [$id])->fetchColumn();
                        audit('employee_temporary_password_issued', (int)$user['user_id'], $id,
                            json_encode(['credential_version'=>$credentialVersion], JSON_THROW_ON_ERROR));
                    }
                }
            } else {
                query('INSERT INTO users (email, username, password_hash, role, must_change_password) VALUES (?, ?, ?, ?, 1)', [$email, $username, password_hash($password, PASSWORD_DEFAULT), $role]);
                $id = (int)$pdo->lastInsertId();
                query('INSERT INTO employees (user_id, employee_number, first_name, last_name, department_id) VALUES (?, ?, ?, ?, ?)', [$id, $number, $first, $last, $department]);
                if ($role !== 'superadmin') audit('employee_temporary_password_issued', (int)$user['user_id'], $id,
                    json_encode(['credential_version'=>1], JSON_THROW_ON_ERROR));
            }
            audit('phase3_user_saved', (int)$user['user_id'], $id); break;
        case 'toggle_user':
            $id = positive_id('user_id'); if ($id === (int)$user['user_id']) throw new DomainException('You cannot deactivate your own account.');
            $target = query('SELECT role FROM users WHERE user_id=? FOR UPDATE', [$id])->fetch();
            if (!$target) throw new DomainException('Account not found.');
            if ($target['role'] === 'superadmin') throw new DomainException('Administrator status changes require a separate reviewed workflow.');
            query('UPDATE users SET is_active=NOT is_active, auth_version=auth_version+1 WHERE user_id=?', [$id]); audit('phase3_user_toggled', (int)$user['user_id'], $id); break;
        case 'save_instructor':
            if (array_key_exists('hourly_rate', $_POST)) throw new DomainException('Only Super Admin can set instructor hourly rates.');
            $id = optional_id('employee_id'); $email = strtolower(required_text('email', 254));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new DomainException('Enter a valid email.');
            $username = strtolower(required_text('username', 100)); $number = required_text('employee_number', 30); $first = required_text('first_name', 100); $last = required_text('last_name', 100); $department = positive_id('department_id'); $rank = required_text('academic_rank', 100);
            $load = filter_var($_POST['external_load_count'] ?? null, FILTER_VALIDATE_INT);
            if ($load === false || $load < 0 || $load > 2147483647) throw new DomainException('Invalid instructor load.');
            $password = post('password');
            if ($password !== '' || !$id) {
                temporary_management_password($password);
                matching_password_confirmation($password);
            }
            if ($id) {
                $employee = query("SELECT e.user_id FROM employees e JOIN users u ON u.user_id=e.user_id JOIN faculty_profiles f ON f.faculty_id=e.employee_id WHERE e.employee_id=? AND u.role='faculty' FOR UPDATE", [$id])->fetch(); if (!$employee) throw new DomainException('Instructor not found.');
                query('UPDATE users SET email=?, username=?, auth_version=auth_version+1 WHERE user_id=?', [$email, $username, $employee['user_id']]); query('UPDATE employees SET employee_number=?, first_name=?, last_name=?, department_id=? WHERE employee_id=?', [$number, $first, $last, $department, $id]);
                query('UPDATE faculty_profiles SET academic_rank=?, external_load_count=? WHERE faculty_id=?', [$rank, $load, $id]);
                if ($password !== '') {
                    query('UPDATE users SET password_hash=?, must_change_password=1 WHERE user_id=?', [password_hash($password, PASSWORD_DEFAULT), $employee['user_id']]);
                    $credentialVersion = (int)query('SELECT auth_version FROM users WHERE user_id=?', [$employee['user_id']])->fetchColumn();
                    audit('employee_temporary_password_issued', (int)$user['user_id'], (int)$employee['user_id'],
                        json_encode(['credential_version'=>$credentialVersion], JSON_THROW_ON_ERROR));
                }
            } else {
                query('INSERT INTO users (email, username, password_hash, role, must_change_password) VALUES (?, ?, ?, "faculty", 1)', [$email, $username, password_hash($password, PASSWORD_DEFAULT)]); $uid = (int)$pdo->lastInsertId();
                query('INSERT INTO employees (user_id, employee_number, first_name, last_name, department_id) VALUES (?, ?, ?, ?, ?)', [$uid, $number, $first, $last, $department]); $id = (int)$pdo->lastInsertId();
                query('INSERT INTO faculty_profiles (faculty_id, academic_rank, hourly_rate, external_load_count) VALUES (?, ?, NULL, ?)', [$id, $rank, $load]);
                audit('employee_temporary_password_issued', (int)$user['user_id'], $uid,
                    json_encode(['credential_version'=>1], JSON_THROW_ON_ERROR));
            }
            audit('phase3_instructor_saved', (int)$user['user_id'], $id); break;
        case 'save_semester':
            $id = optional_id('semester_id');
            $academicYear = required_text('academic_year', 20);
            if (!preg_match('/^(\d{4})-(\d{4})$/D', $academicYear, $years) || (int)$years[2] !== (int)$years[1] + 1)
                throw new DomainException('Academic year must use consecutive years, for example 2026-2027.');
            $semester = post('semester');
            if (!in_array($semester, ['1st Semester','2nd Semester','Summer'], true)) throw new DomainException('Select a valid semester name.');
            $open = academic_datetime(post('petition_open_at'), 'petition opening');
            $close = academic_datetime(post('petition_close_at'), 'petition closing');
            if ($close <= $open) throw new DomainException('Petition closing must be after petition opening.');
            $duplicate = query('SELECT semester_id FROM semesters WHERE academic_year=? AND semester=? AND semester_id<>? LIMIT 1',
                [$academicYear, $semester, $id ?? 0])->fetchColumn();
            if ($duplicate) throw new DomainException('That academic year and semester combination already exists.');
            try {
                if ($id) {
                    // Status is intentionally excluded: activation changes only through toggle_semester.
                    $current = query('SELECT is_active FROM semesters WHERE semester_id=? FOR UPDATE', [$id])->fetch();
                    if (!$current) throw new DomainException('Semester not found.');
                    query('UPDATE semesters SET academic_year=?,semester=?,petition_open_at=?,petition_close_at=? WHERE semester_id=?',
                        [$academicYear,$semester,$open,$close,$id]);
                    $active = (int)$current['is_active'];
                    $operation = 'update';
                } else {
                    // New terms start inactive; activation is explicit and audited.
                    query("INSERT INTO semesters (academic_year,semester,is_active,petition_open_at,petition_close_at) VALUES (?,?,0,?,?)",
                        [$academicYear,$semester,$open,$close]);
                    $id = (int)$pdo->lastInsertId();
                    $active = 0;
                    $operation = 'create';
                }
            } catch (PDOException $error) {
                if ($error->getCode() === '23000') throw new DomainException('That academic year and semester combination already exists.');
                throw $error;
            }
            $overlap = $active && query("SELECT 1 FROM semesters WHERE is_active=1 AND semester_id<>?
                AND petition_open_at<? AND petition_close_at>? LIMIT 1", [$id,$close,$open])->fetchColumn();
            audit('academic_semester_saved', (int)$user['user_id'], $id, json_encode([
                'operation'=>$operation,
                'academic_year'=>$academicYear,
                'semester'=>$semester,
                'petition_open_at'=>$open,
                'petition_close_at'=>$close,
                'is_active'=>$active,
            ], JSON_THROW_ON_ERROR));
            $successMessage = ($operation === 'create'
                    ? 'Semester created. Activate it when the petition window is ready.'
                    : 'Semester updated; activation status was not changed.')
                . ($overlap ? ' Warning: its petition window overlaps another active semester.' : '');
            break;
        case 'toggle_semester':
            $id = positive_id('semester_id');
            $row = query('SELECT is_active,petition_open_at,petition_close_at FROM semesters WHERE semester_id=? FOR UPDATE', [$id])->fetch();
            if (!$row) throw new DomainException('Semester not found.');
            $newStatus = $row['is_active'] ? 0 : 1;
            query('UPDATE semesters SET is_active=? WHERE semester_id=?', [$newStatus,$id]);
            $overlap = $newStatus && query("SELECT 1 FROM semesters WHERE is_active=1 AND semester_id<>?
                AND petition_open_at<? AND petition_close_at>? LIMIT 1", [$id,$row['petition_close_at'],$row['petition_open_at']])->fetchColumn();
            audit('academic_semester_toggled', (int)$user['user_id'], $id, json_encode([
                'is_active'=>$newStatus,
            ], JSON_THROW_ON_ERROR));
            $successMessage = $newStatus
                ? 'Semester activated.' . ($overlap ? ' Warning: its petition window overlaps another active semester.' : '')
                : 'Semester deactivated; historical records were preserved.';
            break;
        case 'save_offerings':
            $semesterId = positive_id('semester_id');
            if (!query('SELECT 1 FROM semesters WHERE semester_id=?', [$semesterId])->fetchColumn()) throw new DomainException('Semester not found.');
            $accepts = is_array($_POST['accepts_petitions'] ?? null) ? $_POST['accepts_petitions'] : [];
            $regular = is_array($_POST['is_regular_offered'] ?? null) ? $_POST['is_regular_offered'] : [];
            $subjectIds = query('SELECT subject_id FROM subjects WHERE is_active=1 ORDER BY subject_id')->fetchAll(PDO::FETCH_COLUMN);
            foreach ($subjectIds as $subjectId) {
                $subjectId = (int)$subjectId;
                query("INSERT INTO subject_offerings (subject_id,semester_id,accepts_petitions,is_regular_offered,min_petitioners)
                    VALUES (?,?,?,?,1) ON DUPLICATE KEY UPDATE accepts_petitions=VALUES(accepts_petitions),is_regular_offered=VALUES(is_regular_offered)",
                    [$subjectId,$semesterId,isset($accepts[$subjectId]) ? 1 : 0,isset($regular[$subjectId]) ? 1 : 0]);
            }
            audit('academic_offerings_saved', (int)$user['user_id'], $semesterId);
            $successMessage = 'Subject offering flags saved for the selected semester.';
            break;
        case 'save_enrollment':
            $studentId = positive_id('student_id'); $semesterId = positive_id('semester_id');
            $programId = positive_id('program_id');
            $yearLevel = filter_var($_POST['year_level'] ?? null, FILTER_VALIDATE_INT);
            if ($yearLevel === false) throw new DomainException('Enter a valid year level.');
            save_verified_enrollment($studentId,$semesterId,$programId,(int)$yearLevel);
            audit('academic_enrollment_saved', (int)$user['user_id'], $studentId, json_encode([
                'semester_id'=>$semesterId,
                'program_id'=>$programId,
                'year_level'=>(int)$yearLevel,
            ], JSON_THROW_ON_ERROR));
            $successMessage = 'Student enrollment verified and saved.';
            break;
        case 'approve_personal_student':
            $studentId = positive_id('student_id');
            approve_new_personal_student($studentId, (int)$user['user_id']);
            notify_pending_enrollment($studentId);
            $successMessage = 'Personal-email student account approved. Enrollment verification is still required.';
            break;
        case 'preview_enrollment_csv':
            unset($_SESSION['enrollment_csv_preview']);
            $file = $_FILES['enrollment_csv'] ?? null;
            if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
                || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name']))
                throw new DomainException('Choose a CSV file to preview.');
            $rows = parse_enrollment_csv($file['tmp_name'], (int)($file['size'] ?? 0));
            $token = bin2hex(random_bytes(24));
            $_SESSION['enrollment_csv_preview'] = ['token'=>$token,'created_at'=>time(),'rows'=>$rows];
            $successMessage = 'CSV preview created. Review every row before confirming valid enrollments.';
            break;
        case 'confirm_enrollment_csv':
            $preview = $_SESSION['enrollment_csv_preview'] ?? [];
            $token = post('preview_token');
            if (!is_string($preview['token'] ?? null) || !hash_equals($preview['token'], $token)
                || (int)($preview['created_at'] ?? 0) + 900 < time() || !is_array($preview['rows'] ?? null))
                throw new DomainException('CSV preview expired. Upload and review the file again.');
            $saved = 0; $semesterIds = [];
            foreach ($preview['rows'] as $row) {
                if (!empty($row['errors'])) continue;
                save_verified_enrollment((int)$row['student_id'],(int)$row['semester_id'],(int)$row['program_id'],(int)$row['validated_year_level']);
                $saved++;
                $semesterIds[(int)$row['semester_id']] = true;
            }
            if (!$saved) throw new DomainException('The preview has no valid rows to save.');
            unset($_SESSION['enrollment_csv_preview']);
            audit('academic_enrollment_csv_saved', (int)$user['user_id'], $saved, json_encode([
                'saved'=>$saved,
                'semester_ids'=>array_keys($semesterIds),
            ], JSON_THROW_ON_ERROR));
            $successMessage = "Saved {$saved} valid CSV enrollment row(s). Invalid rows were not saved.";
            break;
        case 'save_roster_student':
            if (!official_roster_table_exists()) throw new DomainException('Official roster migration 009 must be reviewed and applied first.');
            $studentNumber = required_text('student_number', 30); $email = strtolower(required_text('email', 254));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new DomainException('Enter a valid roster email.');
            query("INSERT INTO official_student_roster (student_number,email,is_active) VALUES (?,?,1)
                ON DUPLICATE KEY UPDATE email=VALUES(email),is_active=1", [$studentNumber,$email]);
            audit('official_roster_saved', (int)$user['user_id']);
            $successMessage = 'Official roster entry saved.';
            break;
        case 'toggle_roster_student':
            if (!official_roster_table_exists()) throw new DomainException('Official roster migration 009 must be reviewed and applied first.');
            $studentNumber = required_text('student_number', 30);
            $row = query('SELECT is_active FROM official_student_roster WHERE student_number=? FOR UPDATE', [$studentNumber])->fetch();
            if (!$row) throw new DomainException('Roster entry not found.');
            query('UPDATE official_student_roster SET is_active=? WHERE student_number=?', [$row['is_active'] ? 0 : 1,$studentNumber]);
            audit('official_roster_toggled', (int)$user['user_id']);
            $successMessage = $row['is_active'] ? 'Roster entry deactivated.' : 'Roster entry activated.';
            break;
        case 'delete_student':
            $studentId = positive_id('student_id');
            $confirmText = post('confirm_text');
            if ($confirmText !== 'DELETE') throw new DomainException('Type DELETE exactly to confirm student deletion.');
            $reason = required_text('deletion_reason', 255);
            $adminPassword = is_string($_POST['admin_password'] ?? null) ? $_POST['admin_password'] : '';
            // The surrounding transaction in this endpoint covers the user
            // deactivation, student soft delete, and audit insert.
            student_account_soft_delete($studentId, (int)$user['user_id'], $reason, $adminPassword);
            $successMessage = 'Student account deleted successfully.';
            break;
        default: throw new DomainException('Unknown management action.');
    }
    $pdo->commit(); flash($successMessage);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($error instanceof DomainException) flash($error->getMessage());
    else {
        error_log('Management action failed: ' . get_class($error));
        flash($action === 'delete_student'
            ? 'Unable to delete the student account. Please try again.'
            : 'Unable to save the record. Check duplicate values or related records.');
    }
}
$redirectTo = post('redirect_to');
if ($redirectTo !== '' && str_starts_with($redirectTo, '/superadmin/')) {
    redirect($redirectTo);
}
redirect('/superadmin/management.php?section=' . urlencode($section));
