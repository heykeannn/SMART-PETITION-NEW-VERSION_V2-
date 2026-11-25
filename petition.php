<?php
require_once __DIR__ . '/app/bootstrap.php';
$_SESSION['student_return'] = '/student/student_apply.php';
$user = current_user();
if (!$user) redirect('/student/student_login.php');
if ($user['role'] !== 'student') { http_response_code(403); exit('Use a student account to submit a petition.'); }
redirect('/student/student_apply.php');
