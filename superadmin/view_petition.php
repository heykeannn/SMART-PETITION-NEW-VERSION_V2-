<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'superadmin';
require dirname(__DIR__) . '/app/page.php';
require_once dirname(__DIR__) . '/app/petitions.php';

$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT) ?: 0;
$identity = academic_identity_sql('s', 'v', 'p');
$records = query("SELECT p.*,{$identity['code']} AS subject_code,{$identity['title']} AS subject_name,t.academic_year,t.semester,
    st.student_number,st.first_name,st.last_name,pr.program_code,
    g.status AS group_status,
    aa.reason AS administrative_cancellation_reason,
    aa.created_at AS administrative_cancelled_at,
    COALESCE(NULLIF(TRIM(CONCAT(ae.first_name, ' ', ae.last_name)), ''), au.username) AS administrative_cancelled_by
    FROM petitions p
    JOIN petition_groups g ON g.group_id=p.group_id
    JOIN subjects s ON s.subject_id=p.subject_id
    {$identity['join']}
    JOIN semesters t ON t.semester_id=p.semester_id
    JOIN students st ON st.student_id=p.student_id
    JOIN programs pr ON pr.program_id=st.program_id
    LEFT JOIN petition_administrative_actions aa ON aa.group_id=p.group_id AND aa.action_type='cancelled'
    LEFT JOIN users au ON au.user_id=aa.actor_user_id
    LEFT JOIN employees ae ON ae.user_id=au.user_id
    WHERE p.petition_id=?", [$id])->fetchAll();
if (!$records) { http_response_code(404); exit('Petition not found.'); }
$back = '/superadmin/admin_petition_management.php';
require dirname(__DIR__) . '/app/petition_detail.php';
