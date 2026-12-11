<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'superadmin';
require dirname(__DIR__) . '/app/page.php';

flash('Curriculum Management has been retired. Manage program subjects and prerequisites in Subject & Prerequisite Management.');
redirect('/superadmin/subject_prerequisite_management.php');
