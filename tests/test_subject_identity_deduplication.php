<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require_once dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/curriculum_management.php';
function subject_dedup_assert(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
$pdo=db();
subject_dedup_assert((int)query('SELECT COUNT(*) FROM schema_versions WHERE version=40')->fetchColumn()===1,'Migration 040 is recorded.');
subject_dedup_assert((int)query('SELECT COUNT(*) FROM subject_master_aliases')->fetchColumn()>=7,'All verified master aliases are recorded.');
subject_dedup_assert((int)query("SELECT COUNT(*) FROM subjects WHERE subject_id IN (40,23,45,41,37,36,30) AND is_active=1")->fetchColumn()===0,'Redundant master records are archived.');
subject_dedup_assert((int)query("SELECT COUNT(*) FROM subject_programs WHERE subject_id IN (40,23,45,41,37,36,30)")->fetchColumn()===0,'Program associations resolve to canonical subjects.');
subject_dedup_assert((int)query("SELECT COUNT(*) FROM curriculum_subjects WHERE subject_id IN (64,76,61,71,67,68,69)")->fetchColumn()===7,'Canonical curriculum mappings and placements remain intact.');
subject_dedup_assert((int)query("SELECT COUNT(*) FROM program_subject_identity_offerings WHERE program_subject_identity_id=22 AND semester_id IN (7,10)")->fetchColumn()===2,'Both CCNA historical offerings remain stored.');
subject_dedup_assert((int)query("SELECT COUNT(*) FROM program_subject_identities WHERE subject_id=67 AND subject_code='IT 213' AND lecture_hours=2 AND laboratory_hours=3")->fetchColumn()===1,'Curriculum-specific class hours remain unchanged.');
subject_dedup_assert(subject_identity_normalize_code('ccna-223')===subject_identity_normalize_code('CCNA 223'),'Equivalent subject code formatting normalizes consistently.');

$pdo->beginTransaction();
try{
    $identity=query('SELECT program_subject_identity_id FROM program_subject_identities WHERE subject_id=22 LIMIT 1')->fetchColumn();
    $review=query('SELECT review_id FROM program_subject_identity_prerequisite_reviews WHERE program_subject_identity_id=?',[(int)$identity])->fetchColumn();
    if($review){query('DELETE FROM program_subject_identity_prerequisite_edges WHERE review_id=?',[(int)$review]);query("UPDATE program_subject_identity_prerequisite_reviews SET review_status='VERIFIED_NO_PREREQUISITES' WHERE review_id=?",[(int)$review]);}
    $configuration=query('SELECT configuration_id FROM program_subject_prerequisite_configurations WHERE program_subject_identity_id=? ORDER BY configuration_id DESC LIMIT 1',[(int)$identity])->fetchColumn();
    if($configuration){query('DELETE FROM program_subject_prerequisite_configuration_edges WHERE configuration_id=?',[(int)$configuration]);query("UPDATE program_subject_prerequisite_configurations SET has_prerequisites=0,source_reference='Synthetic acceptance fixture' WHERE configuration_id=?",[(int)$configuration]);}
    query("INSERT INTO users(email,username,password_hash,role,is_active,email_verified_at) VALUES('dedup-student@example.test','dedup-student','synthetic','student',1,UTC_TIMESTAMP())");
    $userId=(int)$pdo->lastInsertId();
    query("INSERT INTO students(user_id,student_number,first_name,last_name,program_id,year_level,is_deleted) VALUES(?, 'DEDUP-TEST-1','Synthetic','Subject',1,2,0)",[$userId]);
    $studentId=(int)$pdo->lastInsertId();
    query("INSERT INTO student_term_enrollments(student_id,semester_id,verified_at,status) VALUES(?,7,UTC_TIMESTAMP(),'enrolled')",[$studentId]);
    $subjects=student_standalone_petition_subjects($studentId);
    $ccna=array_values(array_filter($subjects,static fn(array $s):bool=>subject_identity_normalize_code((string)$s['subject_code'])==='CCNA223'));
    subject_dedup_assert(count($ccna)===1,'CCNA 223 is listed once across its historical terms.');
    subject_dedup_assert((int)$ccna[0]['semester_id']===7,'The newest available term is selected for the one CCNA subject row.');
    subject_dedup_assert($ccna[0]['curriculum_year_level']===null&&$ccna[0]['curriculum_semester']===null,'Unverified CCNA academic placement is shown as pending rather than inferred from historical offerings.');
    $seen=[];foreach($subjects as $row){$key=subject_identity_normalize_code((string)$row['subject_code']).'|'.subject_identity_normalize_title((string)$row['subject_name']).'|'.number_format((float)$row['units'],1,'.','');subject_dedup_assert(!isset($seen[$key]),'No equivalent subject identity is listed more than once: '.$key);$seen[$key]=true;}
    $pdo->rollBack();
}catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
echo "PASS: canonical inventory, historical offering retention, code normalization, and one-card subject retrieval.\n";
