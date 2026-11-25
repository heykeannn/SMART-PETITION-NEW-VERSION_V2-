<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'student';
require dirname(__DIR__) . '/app/page.php';
$editing = false;
$error = '';
$hasMiddle = array_key_exists('middle_name', $accountProfile);
$values = $accountProfile;
require dirname(__DIR__) . '/app/student_account_view.php';
