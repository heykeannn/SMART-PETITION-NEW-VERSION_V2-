<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/academic_evidence.php';
if(env('DB_DATABASE')!=='evsu_prereq_browser_20261203')throw new RuntimeException('Synthetic database only.');
$task=trim(file_get_contents('/tmp/evsu-offering-fix-path'));
$fixture=json_decode(file_get_contents($task.'/fixture.json'),true,512,JSON_THROW_ON_ERROR);
$student=query('SELECT * FROM students WHERE student_id=?',[$fixture['student_id']])->fetch();
$user=query('SELECT * FROM users WHERE user_id=?',[$fixture['user_id']])->fetch();
$context=['subject'=>$fixture['subject'],'curriculum_subject_id'=>$fixture['identity'],'semester'=>$fixture['term_a'],'academic_year'=>'2024-2025'];
$checks=[];
function offering_check(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);$checks[]=$message;echo 'PASS: '.$message.PHP_EOL;}
$offering=petition_application_offering($student,$context);
offering_check((int)$offering['min_petitioners']===3,'Student offering resolver reads latest committed minimum 3');
offering_check(str_contains(petition_submission_blocker($student,$offering),'already have an active petition'),'Duplicate readiness remains blocked');
try{save_petition($user,$student,$context,[]);throw new RuntimeException('Duplicate accepted');}
catch(DomainException $e){offering_check(str_contains($e->getMessage(),'already have an active petition'),'Final save rejects duplicate before storage');}
$petition=query('SELECT p.status,p.prerequisite_configuration_id,g.min_petitioners,d.status AS evidence_status FROM petitions p JOIN petition_groups g USING(group_id) JOIN petition_documents d USING(petition_id) WHERE p.student_id=? AND p.subject_id=?',[$fixture['student_id'],$fixture['subject']])->fetchAll();
offering_check(count($petition)===1&&$petition[0]['status']==='pending'&&$petition[0]['evidence_status']==='pending'&&(int)$petition[0]['prerequisite_configuration_id']>0,'Single browser petition retains canonical configuration and pending evidence');
offering_check((int)$petition[0]['min_petitioners']===3,'Minimum 3 permits first individual petition; it is not a capacity limit');
$historicalBefore=query('SELECT * FROM petition_groups WHERE group_id=?',[$fixture['historical_group']])->fetch();
db()->beginTransaction();
try{
    query("UPDATE student_term_enrollments SET status='withdrawn' WHERE student_id=? AND semester_id=?",[$fixture['student_id'],$fixture['term_a']]);
    query("INSERT INTO student_term_enrollments(student_id,semester_id,status,verified_at) VALUES(?,?,'enrolled',UTC_TIMESTAMP())",[$fixture['student_id'],$fixture['term_b']]);
    $closedContext=$context;$closedContext['semester']=$fixture['term_b'];$closedContext['academic_year']='2022-2023';
    $closed=petition_application_offering($student,$closedContext);
    offering_check(str_contains(petition_submission_blocker($student,$closed),'no longer accepting submissions'),'Enabled offering does not reopen approved historical group');
    try{save_petition($user,$student,$closedContext,[]);throw new RuntimeException('Closed group accepted');}
    catch(DomainException $e){offering_check(str_contains($e->getMessage(),'no longer accepting submissions'),'Final save rejects approved historical group before storage');}
    query("UPDATE student_term_enrollments SET status='enrolled' WHERE student_id=? AND semester_id=?",[$fixture['student_id'],$fixture['term_a']]);
    $ambiguous=$context;unset($ambiguous['semester'],$ambiguous['academic_year']);
    try{petition_application_offering($student,$ambiguous);throw new RuntimeException('Ambiguous offering accepted');}
    catch(DomainException $e){offering_check(str_contains($e->getMessage(),'More than one petition offering'),'Multiple eligible terms cannot be implicitly selected');}
}finally{db()->rollBack();}
offering_check(query('SELECT * FROM petition_groups WHERE group_id=?',[$fixture['historical_group']])->fetch()===$historicalBefore,'Historical group byte-for-byte unchanged after checks');
offering_check((int)query("SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema=DATABASE() AND trigger_name='synthetic_offering_audit_failure'")->fetchColumn()===0,'Isolated failure-injection trigger removed');
file_put_contents($task.'/availability-results.json',json_encode($checks,JSON_PRETTY_PRINT).PHP_EOL);
echo count($checks).' focused availability checks passed.'.PHP_EOL;
