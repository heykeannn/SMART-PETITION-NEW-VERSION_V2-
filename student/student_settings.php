<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'student';
require dirname(__DIR__) . '/app/page.php';
require_once dirname(__DIR__) . '/app/student_settings.php';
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
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    foreach (['first_name', 'middle_name', 'last_name', 'year_level'] as $key) $values[$key] = post($key);
}
require dirname(__DIR__) . '/app/student_account_view.php';
