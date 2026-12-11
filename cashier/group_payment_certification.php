<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/bootstrap.php';
$pageRole=['cashier','accounting'];require dirname(__DIR__).'/app/page.php';
if(env('GPC_ACCOUNTING_APPROVAL_REQUIRED','0')!=='1'){http_response_code(404);exit('Certification is unavailable.');}
$user=current_user();
require_once dirname(__DIR__).'/app/group_payment_certification.php';
gpc_require_schema();
$id=filter_var($_GET['certification_id']??'',FILTER_VALIDATE_INT)?:0;
$cert=$id?query("SELECT c.*,g.reference_no,g.subject_id,s.department_id,s.subject_code,s.subject_name,
        CONCAT(e.first_name,' ',e.last_name) AS instructor,CONCAT(ce.first_name,' ',ce.last_name) AS cashier_name
    FROM group_payment_certifications c JOIN petition_groups g ON g.group_id=c.group_id
    JOIN subjects s ON s.subject_id=g.subject_id LEFT JOIN faculty_profiles f ON f.faculty_id=(SELECT faculty_id FROM group_assessments WHERE group_assessment_id=c.group_assessment_id)
    LEFT JOIN employees e ON e.employee_id=f.faculty_id JOIN employees ce ON ce.employee_id=c.certified_by_employee_id
    WHERE c.certification_id=?",[$id])->fetch():false;
if(!$cert||!gpc_actor_can_access_group($user,(int)$cert['group_id'])){http_response_code(404);exit('Certification not found.');}
try{$path=gpc_verified_document_path($cert);}catch(DomainException $error){http_response_code(409);exit('Certification document integrity verification failed.');}
$download=($_GET['download']??'')==='1';
header('Content-Type: application/pdf');
header('Content-Length: '.(string)filesize($path));
header('Content-Disposition: '.($download?'attachment':'inline').'; filename="group-payment-certification-'.preg_replace('/[^A-Za-z0-9._-]/','',(string)$cert['certification_reference']).'.pdf"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
readfile($path);
exit;
