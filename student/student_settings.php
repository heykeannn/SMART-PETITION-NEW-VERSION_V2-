<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'student';
require dirname(__DIR__) . '/app/page.php';
require_once dirname(__DIR__) . '/app/student_settings.php';
require_once dirname(__DIR__) . '/app/curriculum_management.php';
$editing = true;
$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        update_student_settings($_POST);
        flash('Your profile changes have been saved.');
        redirect('/student/student_settings.php');
    } catch (DomainException $exception) { $error = $exception->getMessage(); }
    catch (Throwable $exception) {
        error_log('Student settings update failed: ' . get_class($exception));
        $error = 'Your changes could not be saved. Please try again.';
    }
}
$hasMiddle = student_middle_name_supported();
$values = $accountProfile;
$academicProfile = student_academic_profile_get((int)$accountProfile['student_id']);
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    foreach (['first_name', 'middle_name', 'last_name', 'year_level'] as $key) $values[$key] = post($key);
}
$curriculums = curriculums_for_program((int)$accountProfile['program_id']);
$curriculumNotice = !$curriculums
    ? 'No applicable curriculum has been configured for your program. Contact the System Administrator before selecting academic preferences.'
    : '';
$selectedCurriculumId = $academicProfile['curriculum_id'] ?? null;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && post('curriculum_id') !== '') $selectedCurriculumId = (int)post('curriculum_id');
$preview = null;
if ($selectedCurriculumId && isset($_POST['target_year_level'], $_POST['target_semester']) && $_POST['target_year_level'] !== '' && $_POST['target_semester'] !== '') {
    $preview = curriculum_subjects_for_target((int)$selectedCurriculumId, (int)post('target_year_level'), post('target_semester'));
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $values['curriculum_id'] = post('curriculum_id');
    $values['target_year_level'] = post('target_year_level');
    $values['target_semester'] = post('target_semester');
} else {
    $values['curriculum_id'] = $academicProfile['curriculum_id'] ?? '';
    $values['target_year_level'] = $academicProfile['target_petition_year_level'] ?? '';
    $values['target_semester'] = $academicProfile['target_petition_semester'] ?? '';
}
require dirname(__DIR__) . '/app/student_account_view.php';
