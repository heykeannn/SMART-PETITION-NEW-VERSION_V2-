<?php
$pageRole = 'student';
require dirname(__DIR__) . '/app/page.php';
$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT);
$identity = academic_identity_sql('s', 'v', 'p');
$records = query("SELECT p.*,{$identity['code']} AS subject_code,{$identity['title']} AS subject_name,t.academic_year,t.semester,
    aa.reason AS administrative_cancellation_reason,aa.created_at AS administrative_cancelled_at
    FROM petitions p JOIN subjects s ON s.subject_id=p.subject_id {$identity['join']} JOIN semesters t ON t.semester_id=p.semester_id
    LEFT JOIN petition_administrative_actions aa ON aa.group_id=p.group_id AND aa.action_type='cancelled'
    WHERE p.petition_id=? AND p.student_id=?", [$id ?: 0, $accountProfile['student_id']])->fetchAll();
if (!$records) { http_response_code(404); exit('Petition not found.'); }
$back = '/student/student_myPetition.php';
require dirname(__DIR__) . '/app/petition_detail.php';
