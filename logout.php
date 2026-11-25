<?php
require_once __DIR__ . '/app/bootstrap.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); header('Allow: POST'); exit('Use the Logout button.'); }
$user = current_user();
$destination = ($user['role'] ?? '') === 'student' ? '/student/student_login.php' : '/employee/employee_login.php';
if ($user) audit('logout', (int)$user['user_id']);
$_SESSION = [];
$params = session_get_cookie_params();
setcookie(session_name(), '', ['expires'=>time()-3600, 'path'=>$params['path'], 'secure'=>$params['secure'], 'httponly'=>true, 'samesite'=>'Lax']);
session_destroy();
redirect($destination);
