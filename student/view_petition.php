<?php
$pageRole = 'student';
require dirname(__DIR__) . '/app/page.php';
$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT);
$identity = academic_identity_sql('s', 'v', 'p');
$records = query("SELECT p.*,{$identity['code']} AS subject_code,{$identity['title']} AS subject_name,t.academic_year,t.semester,
    g.reference_no AS group_reference_no,
    (SELECT CONCAT(e.first_name,' ',e.last_name) FROM employees e WHERE e.employee_id=g.assigned_faculty_id) AS instructor,
    (SELECT COUNT(*) FROM petition_group_members gm JOIN petitions p2 ON p2.petition_id=gm.petition_id
        WHERE gm.group_id=p.group_id AND p2.status IN ('pending','under_review','approved')) AS current_petitioners,
    aa.reason AS administrative_cancellation_reason,aa.created_at AS administrative_cancelled_at
    FROM petitions p JOIN subjects s ON s.subject_id=p.subject_id {$identity['join']} JOIN semesters t ON t.semester_id=p.semester_id
    JOIN petition_groups g ON g.group_id=p.group_id
    LEFT JOIN petition_administrative_actions aa ON aa.group_id=p.group_id AND aa.action_type='cancelled'
    WHERE p.petition_id=? AND p.student_id=?", [$id ?: 0, $accountProfile['student_id']])->fetchAll();
if (!$records) { http_response_code(404); exit('Petition not found.'); }
$back = '/student/student_myPetition.php';
if (($_GET['fragment'] ?? '') === '1') {
    require dirname(__DIR__) . '/app/petition_detail_fragment.php';
    exit;
}
require dirname(__DIR__) . '/app/petition_detail.php';
