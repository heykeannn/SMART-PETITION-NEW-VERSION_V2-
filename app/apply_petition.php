<?php
require_once __DIR__ . '/petitions.php';
require_once __DIR__ . '/academic_setup.php';
$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        $petitionId = save_petition($user, $accountProfile, $_POST, is_array($_FILES['grade_proof'] ?? null) ? $_FILES['grade_proof'] : []);
        flash('Petition submitted successfully. Your document and eligibility are pending staff review.');
        redirect('/student/student_myPetition.php');
    } catch (DomainException $exception) { $error = $exception->getMessage(); }
}
$subjects = available_offerings($accountProfile);
$enrollmentVerified = student_has_verified_enrollment((int)$accountProfile['student_id']);
$subjectAvailabilityMessage = 'Your enrollment is verified, but no eligible petition subjects are currently available for your program during the current petition window. Please contact the System Administrator if you believe this is an error.';
if (!$subjects && !$enrollmentVerified) {
    $subjectAvailabilityMessage = 'Your enrollment is pending verification. Please contact the System Administrator to verify your academic enrollment before submitting a petition.';
}
$terms = [];
foreach ($subjects as $subject) {
    $semesterLabel = $subject['semester'] === 'Summer' ? 'Summer Class (S)' : $subject['semester'];
    $terms[$subject['semester_id']] = $subject['academic_year'] . ' — ' . $semesterLabel;
}
