<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (!preg_match('/^evsu_.*(?:test|regression)/',getenv('DB_DATABASE')?:'') || getenv('DB_DATABASE')==='evsu_petition_system' || getenv('UPLOAD_DIR') === '') throw new RuntimeException('A disposable migrated database and isolated UPLOAD_DIR are required.');

require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/petitions.php';
require_once dirname(__DIR__) . '/app/instructor_rates.php';
set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR,get_class($error) . ': ' . $error->getMessage() . "\n" . $error->getTraceAsString() . "\n");
    exit(1);
});

function workflow_check(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); echo "PASS: {$message}\n"; }
function workflow_denied(callable $fn,string $needle): void {
    try { $fn(); } catch (DomainException $e) { workflow_check(str_contains($e->getMessage(),$needle),'Blocked as expected: ' . $needle); return; }
    throw new RuntimeException('Expected blocked action: ' . $needle);
}
function set_actor(array $actor): array {
    $_SESSION=['user_id'=>(int)$actor['user_id'],'auth_version'=>(int)$actor['auth_version'],'last_seen'=>time()];
    $authenticated = current_user();
    if (!$authenticated) throw new RuntimeException('Synthetic actor is not active/authenticated.');
    return $authenticated;
}
function remove_tree(string $path): void {
    if (!is_dir($path)) return;
    foreach (new FilesystemIterator($path) as $item) { $item->isDir() && !$item->isLink() ? remove_tree($item->getPathname()) : unlink($item->getPathname()); }
    rmdir($path);
}

$dbName=(string)env('DB_DATABASE'); $storage=rtrim(env('UPLOAD_DIR'),'/'); $rootSocket=getenv('PAOS_TEST_SOCKET') ?: '/opt/lampp/var/mysql/mysql.sock';
$rootUser=getenv('PAOS_TEST_DB_USER') ?: 'root'; $rootPass=getenv('PAOS_TEST_DB_PASS') ?: '';
$rootPdo=new PDO('mysql:unix_socket='.$rootSocket.';charset=utf8mb4',$rootUser,$rootPass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$testToken=bin2hex(random_bytes(5)); $checks=0;
try {
    workflow_check((string)db()->query('SELECT DATABASE()')->fetchColumn() === $dbName && $dbName !== 'evsu_petition_system', 'Connected database matches the explicit disposable identity');
    if (!is_dir($storage) && !mkdir($storage,0700,true)) throw new RuntimeException('Could not create isolated document storage.');
    chmod($storage,0700);
    $actors=[];
    foreach (query("SELECT u.role,u.user_id,u.auth_version,e.employee_id,e.department_id FROM users u JOIN employees e ON e.user_id=u.user_id WHERE u.role IN ('department_head','accounting','campus_director','vpaa','university_president') AND u.is_active=1 ORDER BY e.employee_id")->fetchAll() as $a) if (!isset($actors[$a['role']])) $actors[$a['role']]=$a;
    foreach (PETITION_WORKFLOW as $role) workflow_check(isset($actors[$role]),"Isolated {$role} approver available");
    $department=(int)$actors['department_head']['department_id'];
    $program=query('SELECT program_id FROM programs WHERE department_id=? ORDER BY program_id LIMIT 1',[$department])->fetchColumn();
    if (!$program) throw new RuntimeException('No test program is available in the Department Head department.');
    $faculty=query("SELECT f.faculty_id FROM faculty_profiles f JOIN employees e ON e.employee_id=f.faculty_id JOIN users u ON u.user_id=e.user_id WHERE e.department_id=? AND u.role='faculty' AND u.is_active=1 ORDER BY f.faculty_id LIMIT 1",[$department])->fetchColumn();
    if (!$faculty) throw new RuntimeException('No eligible test instructor is available.');
    $semesterRow=query("SELECT semester_id,semester FROM semesters WHERE semester IN ('1st Semester','2nd Semester') AND is_active=1 AND UTC_TIMESTAMP() BETWEEN petition_open_at AND petition_close_at ORDER BY semester_id DESC LIMIT 1")->fetch();
    if (!$semesterRow) throw new RuntimeException('No first/second semester is available for the test fixture.');
    $semester=(int)$semesterRow['semester_id']; $semesterName=(string)$semesterRow['semester'];

    $code='TEST-PAOS-'.$testToken;
    query('INSERT INTO subjects (subject_code,subject_name,units,department_id,is_active) VALUES (?,?,3,?,1)',[$code,'PAOS regression subject',$department]);
    $subjectId=(int)db()->lastInsertId();
    query('INSERT INTO subject_programs (subject_id,program_id) VALUES (?,?)',[$subjectId,(int)$program]);
    query("INSERT INTO subject_offerings (subject_id,semester_id,accepts_petitions,is_regular_offered,min_petitioners) VALUES (?,?,1,0,1)",[$subjectId,(int)$semester]);
    if (!standalone_program_subject_identity_schema_ready()) throw new RuntimeException('Migration 030 is required for standalone Accounting and PAOS workflow testing.');
    $superadmin=query("SELECT u.user_id,u.auth_version,e.employee_id FROM users u JOIN employees e ON e.user_id=u.user_id WHERE u.role='superadmin' AND u.is_active=1 ORDER BY e.employee_id LIMIT 1")->fetch();
    if(!$superadmin)throw new RuntimeException('No isolated Super Admin is available to exercise source review.');
    set_actor($superadmin);
    $identityId=create_program_subject_identity((int)$program,$subjectId,$code,'PAOS regression subject','3.0','3.0','0.0');
    workflow_check((string)query('SELECT identity_review_status FROM program_subject_identities WHERE program_subject_identity_id=?',[$identityId])->fetchColumn()==='UNVERIFIED','New standalone subject identity defaults to unverified');
    save_program_subject_identity_review($identityId,'Synthetic isolated regression fixture '.$testToken,true);
    save_program_subject_identity_prerequisites((int)$program,$identityId,[],'no','Synthetic isolated regression fixture '.$testToken,'verified',true);
    save_program_subject_identity_offering((int)$program,$identityId,$semester,true,false,1);
    workflow_check(program_subject_identity_prerequisite_configuration_for_student($identityId)['review_status']==='VERIFIED_NO_PREREQUISITES'
        && (int)query('SELECT COUNT(*) FROM program_subject_identity_offerings WHERE program_subject_identity_id=? AND semester_id=? AND accepts_petitions=1',[$identityId,$semester])->fetchColumn()===1,
        'Authorized exact prerequisite review and term offering persist for the standalone identity');
    if (department_has_subject_qualifications($department)) query('INSERT IGNORE INTO faculty_subjects (faculty_id,subject_id) VALUES (?,?)',[(int)$faculty,$subjectId]);

    $accountingUser=query("SELECT user_id,auth_version,employee_id FROM users JOIN employees USING(user_id) WHERE role='accounting' AND is_active=1 ORDER BY employee_id LIMIT 1")->fetch();
    set_actor($superadmin);
    save_instructor_rate((int)$faculty,'200.44');
    set_actor($accountingUser);
    $studentIds=[];
    for ($i=1;$i<=8;$i++) {
        $username='paos_'.$testToken.'_'.$i;
        query("INSERT INTO users (email,username,password_hash,role,is_active) VALUES (?,?,?,'student',1)",[$username.'@example.test',$username,password_hash('TemporaryTest!123',PASSWORD_DEFAULT)]);
        $userId=(int)db()->lastInsertId();
        query('INSERT INTO students (user_id,student_number,first_name,last_name,program_id,year_level) VALUES (?,?,?,?,?,1)',[$userId,'PAOS-'.$testToken.'-'.$i,'Test','Petitioner',(int)$program]);
        $studentId=(int)db()->lastInsertId(); $studentIds[]=$studentId;
        query('INSERT INTO student_term_enrollments (student_id,semester_id,verified_at,status) VALUES (?,?,UTC_TIMESTAMP(),\'enrolled\')',[$studentId,$semester]);
        query('INSERT INTO student_academic_profiles (student_id) VALUES (?)',[$studentId]);
    }

    // This test fixture has no curriculum row or mapping. Its only academic
    // identity is the exact standalone program subject identity.
    query('INSERT INTO petition_groups (reference_no,subject_id,program_subject_identity_id,semester_id,min_petitioners,status) VALUES (?,?,?,?,1,\'pending\')',['EVSU-TEST-G-'.$testToken,$subjectId,$identityId,$semester]);
    $groupId=(int)db()->lastInsertId();
    $petitionIds=[];
    foreach ($studentIds as $i=>$studentId) {
        query('INSERT INTO petitions (reference_no,group_id,student_id,subject_id,program_subject_identity_id,semester_id,declared_grade,reason,status) VALUES (?,?,?,?,?,?,\'5.00\',\'Isolated regression fixture\',\'pending\')',['EVSU-TEST-P-'.$testToken.'-'.$i,$groupId,$studentId,$subjectId,$identityId,$semester]);
        $petitionId=(int)db()->lastInsertId(); $petitionIds[]=$petitionId;
        query('INSERT INTO petition_group_members (group_id,student_id,petition_id) VALUES (?,?,?)',[$groupId,$studentId,$petitionId]);
        if(petition_submission_schema_ready()){
            $configuration=program_subject_identity_prerequisite_configuration_for_student($identityId);
            query('UPDATE petitions SET prerequisite_configuration_id=? WHERE petition_id=?',[$configuration['configuration_id'],$petitionId]);
            // Explicit verified fixture evidence for the downstream service regression.
            // Browser/OCR verification is exercised by the separate HTTP/Playwright tests.
            $key=bin2hex(random_bytes(24)).'.png';
            $bytes=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lV8AAAAASUVORK5CYII=');
            file_put_contents($storage.'/'.$key,$bytes);
            query("INSERT INTO petition_documents(petition_id,storage_key,original_filename,mime_type,file_size,sha256,status,verified_by,verified_at) VALUES(?,?,?,'image/png',?,?,'verified',?,UTC_TIMESTAMP())",[$petitionId,$key,'synthetic-service-fixture.png',strlen($bytes),hash('sha256',$bytes),(int)$actors['department_head']['employee_id']]);
        }

    }
    $available=student_curriculum_petition_subjects($studentIds[0]);
    workflow_check(count(array_filter($available,static fn(array $row):bool=>(int)$row['program_subject_identity_id']===$identityId&&$row['eligible_to_submit']))===1,
        'Student eligibility resolves the verified standalone identity with active enrollment and no curriculum placement');
    workflow_check((int)query('SELECT COUNT(*) FROM petitions WHERE group_id=? AND program_subject_identity_id=?',[$groupId,$identityId])->fetchColumn()===8
        && (int)query('SELECT program_subject_identity_id FROM petition_groups WHERE group_id=?',[$groupId])->fetchColumn()===$identityId
        && !(bool)query('SELECT 1 FROM program_subject_identity_legacy_map WHERE program_subject_identity_id=? LIMIT 1',[$identityId])->fetchColumn(),
        'Student petition fixture uses one exact standalone identity without curriculum mapping');

    $dh=$actors['department_head']; set_actor($dh); assign_group_instructor($groupId,(int)$faculty);
    process_group_approval($groupId,'department_head',1,'approved','',(int)$dh['employee_id']);
    $document=paos_document($groupId); workflow_check($document && (int)$document['current_version']===1,'Department Head approval generates PAOS V1');
    $control=(string)$document['control_no'];
    workflow_check(paos_can_view(['role'=>'department_head','user_id'=>$dh['user_id']],$groupId),'Department Head can view generated PAOS');
    workflow_check(paos_can_view(['role'=>'accounting','user_id'=>$accountingUser['user_id']],$groupId),'Accounting can view PAOS before Accounting approval');
    workflow_denied(fn()=>process_group_approval($groupId,'university_president',5,'approved','',(int)$actors['university_president']['employee_id']),'not authorized for this approval role');

    set_actor($accountingUser); save_group_assessment($groupId,'6');
    publish_group_assessment($groupId);
    $document=paos_document($groupId);
    workflow_check((int)$document['current_version']===2,'Assessment publication generates PAOS V2');
    $assessment=query('SELECT * FROM group_assessments WHERE group_id=?',[$groupId])->fetch();
    workflow_check($assessment['total_amount']==='4149.11' && $assessment['subject_units']==='3.0' && (int)$assessment['program_subject_identity_id']===$identityId,'Standalone subject assessment matches PHP 200.44 × 3 × 6 × 1.15 with exact identity snapshot');
    $version2=query('SELECT * FROM paos_document_versions WHERE paos_id=? AND version_no=2',[$document['paos_id']])->fetch();
    $snapshot=json_decode($version2['data_snapshot'],true,512,JSON_THROW_ON_ERROR);
    workflow_check(str_contains($snapshot['finance']['formula'],'LEC. PHP 200.44 × 3 × 6 × 1.15')
        && str_contains($snapshot['finance']['per_student'],'PHP 518.64 × 7; PHP 518.63 × 1'),'V2 PAOS uses published formula and deterministic student allocations');
    $obligations=query("SELECT assessment_id,amount FROM fee_assessments WHERE petition_id IN (SELECT petition_id FROM petitions WHERE group_id=?) AND status='issued' ORDER BY assessment_id",[$groupId])->fetchAll();
    workflow_check(count($obligations)===8,'Eight published payment obligations exist');

    set_actor($accountingUser);
    workflow_denied(fn()=>process_group_approval($groupId,'accounting',2,'approved','',(int)$accountingUser['employee_id']),'Full payment');
    record_assessment_payment((int)$obligations[0]['assessment_id'],'500.00','TST-'.$testToken.'-P1');
    workflow_denied(fn()=>process_group_approval($groupId,'accounting',2,'approved','',(int)$accountingUser['employee_id']),'Full payment');
    record_assessment_payment((int)$obligations[0]['assessment_id'],'18.64','TST-'.$testToken.'-P1B');
    for ($i=1;$i<count($obligations);$i++) record_assessment_payment((int)$obligations[$i]['assessment_id'],(string)$obligations[$i]['amount'],'TST-'.$testToken.'-P'.($i+1));
    workflow_check(group_fully_paid($groupId),'All eight published amounts are fully paid and verified');
    workflow_check(!(bool)query('SELECT 1 FROM petition_approvals WHERE group_id=? AND sequence_no=2',[$groupId])->fetchColumn(),'Payment verification alone does not create Accounting approval');
    workflow_denied(fn()=>process_group_approval($groupId,'accounting',2,'approved','',(int)$actors['campus_director']['employee_id']),'does not match the authenticated employee');
    process_group_approval($groupId,'accounting',2,'approved','',(int)$accountingUser['employee_id']);
    $document=paos_document($groupId); workflow_check((int)$document['current_version']===3,'Explicit Accounting approval creates PAOS V3');
    workflow_denied(fn()=>process_group_approval($groupId,'accounting',2,'approved','again',(int)$accountingUser['employee_id']),'not awaiting your approval stage');

    foreach ([['campus_director',3],['vpaa',4],['university_president',5]] as [$role,$step]) {
        $actor=$actors[$role]; $authenticated=set_actor($actor);
        process_group_approval($groupId,$role,$step,'approved','',(int)$actor['employee_id']);
        $document=paos_document($groupId);
        workflow_check((int)$document['current_version']===$step+1,'Approval by '.$role.' creates PAOS V'.($step+1));
        workflow_check(paos_can_view($authenticated,$groupId),$role.' can view eligible PAOS revision');
        $incomplete=$authenticated; unset($incomplete['is_active']);
        workflow_check(!paos_can_view($incomplete,$groupId),$role.' incomplete actor is denied');
        query('UPDATE users SET is_active=0 WHERE user_id=?',[$actor['user_id']]);
        try {
            $inactive=query('SELECT user_id,role,is_active,auth_version FROM users WHERE user_id=?',[$actor['user_id']])->fetch();
            workflow_check(current_user() === null && !paos_can_view($inactive,$groupId),$role.' database-inactive actor is denied');
        } finally {
            query('UPDATE users SET is_active=? WHERE user_id=?',[$authenticated['is_active'],$actor['user_id']]);
            set_actor($actor);
        }
        workflow_denied(fn()=>process_group_approval($groupId,$role,$step,'approved','duplicate',(int)$actor['employee_id']),'not awaiting your approval stage');
    }

    $versions=query('SELECT * FROM paos_document_versions WHERE paos_id=? ORDER BY version_no',[$document['paos_id']])->fetchAll();
    workflow_check(count($versions)===6 && array_map('intval',array_column($versions,'version_no'))===[1,2,3,4,5,6],'Exactly six logical PAOS revisions were created');
    workflow_check(count(array_unique(array_column($versions,'workflow_stage')))<6 && (int)$document['current_version']===6
        && $document['status']==='finalized' && (string)$document['control_no']===$control,'Same control number retained through finalized PAOS V6');
    foreach ($versions as $version) {
        $path=paos_version_file($version);
        workflow_check(is_file($path) && hash_file('sha256',$path)===$version['sha256'],'V'.(int)$version['version_no'].' PDF exists and passes SHA-256 integrity');
    }
    $final=json_decode($versions[5]['data_snapshot'],true,512,JSON_THROW_ON_ERROR);
    workflow_check(str_contains($final['finance']['formula'],'LEC. PHP 200.44 × 3 × 6 × 1.15')
        && count($final['petitioners'])===8 && count($final['signatories'])>=5,'Final PAOS contains financial snapshot, eight petitioners, and approval signatories');

    $assessmentBefore=query('SELECT * FROM group_assessments WHERE group_id=?',[$groupId])->fetch();
    $snapshotsBefore=query('SELECT data_snapshot FROM paos_document_versions WHERE paos_id=? ORDER BY version_no',[$document['paos_id']])->fetchAll(PDO::FETCH_COLUMN);
    set_actor($superadmin);
    save_instructor_rate((int)$faculty,'201.00');
    workflow_check(query('SELECT * FROM group_assessments WHERE group_id=?',[$groupId])->fetch()===$assessmentBefore,
        'Super Admin rate change leaves the published assessment snapshot unchanged');
    workflow_check(query('SELECT data_snapshot FROM paos_document_versions WHERE paos_id=? ORDER BY version_no',[$document['paos_id']])->fetchAll(PDO::FETCH_COLUMN)===$snapshotsBefore,
        'Super Admin rate change leaves all six PAOS snapshots unchanged');
    $filesIntact=true;
    foreach($versions as $version){$path=paos_version_file($version);if(!is_file($path)||hash_file('sha256',$path)!==$version['sha256']){$filesIntact=false;break;}}
    workflow_check($filesIntact,'Super Admin rate change leaves every stored PAOS PDF and SHA-256 unchanged');
    workflow_check(!paos_can_view(['role'=>'student','user_id'=>999999],$groupId)
        && !paos_can_view(['role'=>'faculty','user_id'=>999999],$groupId),'Student and Faculty roles cannot view protected PAOS');
    workflow_check((int)query("SELECT COUNT(*) FROM petition_approvals WHERE group_id=? AND status='approved'",[$groupId])->fetchColumn()===5,'All five authorized approval records exist');
    echo "PASS: isolated six-revision workflow complete for test group {$groupId}; control {$control}; no notifications or email delivery was invoked.\n";
} finally {
    if (getenv('PAOS_KEEP_TEST_DB') !== '1') {
        remove_tree($storage);
        if ($dbName !== '') $rootPdo->exec('DROP DATABASE IF EXISTS `' . str_replace('`','``',$dbName) . '`');
    }
}
