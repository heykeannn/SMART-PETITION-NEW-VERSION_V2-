<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/student_auth.php';
require_once __DIR__ . '/curriculum_management.php';
if ($signedIn = current_user()) redirect(DASHBOARDS[$signedIn['role']]);
if (($_SESSION['student_pending']['purpose'] ?? '') !== 'registration' || ($_SESSION['student_pending']['verified_until'] ?? 0) <= time()) {
    flash('Verify your email before completing registration.');
    redirect('/student/student_login.php?mode=signup');
}
$error = '';
$preview = null;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = post('action') ?: 'register';
    try {
        $program = filter_var(post('program_id'), FILTER_VALIDATE_INT);
        $year = filter_var(post('year_level'), FILTER_VALIDATE_INT);
        $curriculumId = filter_var(post('curriculum_id'), FILTER_VALIDATE_INT) ?: null;
        $targetYear = filter_var(post('target_year_level'), FILTER_VALIDATE_INT) ?: null;
        $targetSemester = post('target_semester') ?: null;
        if ($program === false || $year === false) throw new DomainException('Select a valid program and enter a whole-number year level.');
        if ($action === 'preview') {
            if ($curriculumId) {
                $preview = curriculum_subjects_for_target($curriculumId, (int)$targetYear, (string)$targetSemester);
            }
        } else {
            $return = ($_SESSION['student_return'] ?? '') === '/student/student_apply.php' ? '/student/student_apply.php' : DASHBOARDS['student'];
            $account = complete_student_registration(post('first_name'), post('last_name'), (int)$program, (int)$year, $curriculumId ?: null, $targetYear, $targetSemester);
            login_user($account); redirect($return);
        }
    } catch (DomainException $exception) { $error = $exception->getMessage(); }
}
$programs = query('SELECT program_id, program_code, program_name, category
    FROM programs WHERE is_active=1
    ORDER BY sort_order, program_name')->fetchAll();
$curriculums = post('program_id') ? curriculums_for_program((int)post('program_id')) : [];