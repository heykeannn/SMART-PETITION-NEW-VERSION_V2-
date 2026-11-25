<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_role('department_head');
require_once dirname(__DIR__) . '/app/department_instructors.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405); header('Allow: POST'); exit('POST required. Open Instructor Management to add an instructor.');
}
try {
    save_department_instructor($_POST);
    unset($_SESSION['instructor_form']);
    flash('Instructor saved successfully.');
} catch (Throwable $error) {
    // Preserve only non-secret form fields, never the initial password.
    $_SESSION['instructor_form'] = [];
    foreach (['employee_id','employee_number','first_name','last_name','email','username','academic_rank','current_load'] as $key) {
        $_SESSION['instructor_form'][$key] = mb_substr(post($key), 0, 254);
    }
    if ($error instanceof DomainException) flash($error->getMessage());
    elseif ($error instanceof PDOException && ($error->errorInfo[1] ?? null) === 1062) flash('Employee number, email or username already exists. Please use unique values.');
    else { error_log('Department instructor save failed: ' . get_class($error)); flash('Unable to save the instructor. Please try again.'); }
}
redirect('/department_head/departHead_instructors.php');
