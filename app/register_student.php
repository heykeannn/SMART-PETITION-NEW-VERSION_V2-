<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/student_auth.php';
require_once __DIR__ . '/curriculum_management.php';
if ($signedIn = current_user()) redirect(DASHBOARDS[$signedIn['role']]);
if (($_SESSION['student_pending']['purpose'] ?? '') !== 'registration' || ($_SESSION['student_pending']['verified_until'] ?? 0) <= time()) {
    flash('Verify your email before completing registration.');
    redirect('/student/student_login.php?mode=signup');
}
$nameSuggestion = student_registration_name_suggestion();
$foundationReady = academic_foundation_schema_ready();
$firstNameValue = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? post('first_name') : ($nameSuggestion['first_name'] ?? '');
$lastNameValue = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? post('last_name') : ($nameSuggestion['last_name'] ?? '');
$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        $program = filter_var(post('program_id'), FILTER_VALIDATE_INT);
        $year = filter_var(post('year_level'), FILTER_VALIDATE_INT);
        if ($program === false || $year === false) throw new DomainException('Select a valid program and enter a whole-number year level.');
        $return = ($_SESSION['student_return'] ?? '') === '/student/student_apply.php' ? '/student/student_apply.php' : DASHBOARDS['student'];
        $account = complete_student_registration(post('first_name'), post('last_name'), (int)$program, (int)$year);
        if (empty($account['is_active'])) {
            flash('Your email is verified. Your account is pending Super Admin approval.');
            redirect('/student/student_login.php');
        }
        login_user($account); redirect($return);
    } catch (DomainException $exception) { $error = $exception->getMessage(); }
}
$programs = query('SELECT program_id, program_code, program_name, category
    FROM programs WHERE is_active=1
    ORDER BY sort_order, program_name')->fetchAll();
$curriculums = [];
