<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/config.php';
require_once dirname(__DIR__) . '/app/petitions.php';

// Only the isolated CLI server started below may exercise actual HTTP uploads.
if (PHP_SAPI === 'cli-server') {
    if (!preg_match('/^evsu_individual_test_[a-f0-9]{12}$/D', env('DB_DATABASE'))
        || env('INDIVIDUAL_TEST_TOKEN') === ''
        || !hash_equals(env('INDIVIDUAL_TEST_TOKEN'), $_SERVER['HTTP_X_TEST_TOKEN'] ?? '')) {
        http_response_code(403); exit;
    }
    header('Content-Type: application/json');
    try {
        $student = query('SELECT * FROM students WHERE student_id=?', [$_POST['student_id'] ?? 0])->fetch();
        if (!$student) throw new DomainException('Missing test student.');
        $user = query('SELECT * FROM users WHERE user_id=?', [$student['user_id']])->fetch();
        $id = save_petition($user, $student, $_POST, $_FILES['reason_proof'] ?? []);
        echo json_encode(['id' => $id]);
    } catch (DomainException $error) {
        http_response_code(422); echo json_encode(['error' => $error->getMessage()]);
    }
    exit;
}
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$testDatabase = 'evsu_individual_test_' . bin2hex(random_bytes(6));
$testRoot = rtrim(env('INDIVIDUAL_TEST_TEMP', sys_get_temp_dir()), '/\\') . '/evsu-individual-' . bin2hex(random_bytes(6));
$server = null; $process = null; $created = false; $checks = 0; $failed = false;
function individual_check(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    $checks++; echo "PASS: $label\n";
}
function expect_denied(callable $action, string $message): void {
    try { $action(); } catch (DomainException $error) {
        individual_check(str_contains($error->getMessage(), $message), $message); return;
    }
    throw new RuntimeException('Expected rejection: ' . $message);
}
function remove_test_tree(string $root): void {
    if (!is_dir($root)) return;
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $entry) {
        if ($entry->isDir() && !$entry->isLink()) rmdir($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($root);
}
function submit_fixture(int $student, int $subject, ?string $grade = '5.00', string $reason = 'failed_subject', bool $includeProof = true): array {
    global $port;
    $boundary = 'evsu' . bin2hex(random_bytes(12));
    $body = '';
    $fields = ['student_id'=>$student, 'subject'=>$subject, 'semester'=>1, 'academic_year'=>'2090-2091',
        'student_classification'=>'evsu_student', 'petition_reason'=>$reason,
        'reason_explanation'=>'Synthetic isolated petition test explanation.'];
    if ($grade !== null) $fields['grade'] = $grade;
    foreach ($fields as $name=>$value) {
        $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";
    }
    if ($includeProof) $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"reason_proof\"; filename=\"grade.pdf\"\r\nContent-Type: application/pdf\r\n\r\n%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF\n\r\n";
    $body .= "--$boundary--\r\n";
    $context = stream_context_create(['http'=>['method'=>'POST', 'ignore_errors'=>true, 'timeout'=>10,
        'header'=>"Content-Type: multipart/form-data; boundary=$boundary\r\nX-Test-Token: " . env('INDIVIDUAL_TEST_TOKEN') . "\r\nConnection: close\r\n",
        'content'=>$body]]);
    $response = file_get_contents("http://127.0.0.1:$port/", false, $context);
    try { return json_decode((string)$response, true, 512, JSON_THROW_ON_ERROR); }
    catch (JsonException $error) { throw new RuntimeException('Upload response was not JSON: ' . substr((string)$response, 0, 1800), 0, $error); }
}
try {
    $user = env('LOGIN_TEST_DB_USERNAME', env('DB_USERNAME'));
    $password = env('LOGIN_TEST_DB_PASSWORD', env('LOGIN_TEST_DB_USERNAME') !== '' ? '' : env('DB_PASSWORD'));
    $server = new PDO('mysql:host='.env('DB_HOST','127.0.0.1').';port='.env('DB_PORT','3306').';charset=utf8mb4', $user, $password, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $server->exec('CREATE DATABASE ' . $testDatabase); $created = true;
    putenv('DB_DATABASE=' . $testDatabase); putenv('DB_USERNAME=' . $user); putenv('DB_PASSWORD=' . $password);
    $schema = str_replace('evsu_petition_system', $testDatabase, file_get_contents(dirname(__DIR__) . '/assets/database/schema/current_schema.sql'));
    foreach (explode(';', preg_replace('/^\s*--.*$/m', '', $schema)) as $statement) {
        if (trim($statement) !== '') $server->exec($statement);
    }
    mkdir($testRoot, 0700, true); mkdir($testRoot . '/public'); mkdir($testRoot . '/uploads');
    putenv('UPLOAD_DIR=' . $testRoot . '/uploads');
    putenv('INDIVIDUAL_TEST_TOKEN=' . bin2hex(random_bytes(32)));
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if (!$socket) throw new RuntimeException($errstr);
    $port = (int)substr(strrchr(stream_socket_get_name($socket, false), ':'), 1); fclose($socket);
    $process = proc_open([PHP_BINARY, '-d', 'upload_tmp_dir=' . $testRoot, '-S', '127.0.0.1:' . $port, '-t', $testRoot . '/public', __FILE__],
        [0=>['pipe','r'], 1=>['file',$testRoot . '/server.log','a'], 2=>['file',$testRoot . '/server.log','a']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Unable to start test server.');
    fclose($pipes[0]);
    $ready = false;
    for ($attempt=0; $attempt<50; $attempt++) {
        $connection = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
        if ($connection) { fclose($connection); $ready = true; break; }
        usleep(100000);
    }
    individual_check($ready, 'Isolated upload server ready');
    query("INSERT INTO departments (department_id,department_code,department_name) VALUES (1,'TEST','Test Department')");
    query("INSERT INTO programs (program_id,department_id,program_code,program_name) VALUES (1,1,'TEST','Test Program')");
    query("INSERT INTO semesters (semester_id,academic_year,semester,is_active,petition_open_at,petition_close_at) VALUES (1,'2090-2091','1st Semester',1,DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY),DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 DAY))");
    query("INSERT INTO curriculums (curriculum_id,program_id,curriculum_name,is_active) VALUES (1,1,'Synthetic individual-petition test identity',1)");
    $actors = [];
    foreach (PETITION_WORKFLOW as $step=>$role) {
        query('INSERT INTO users (email,username,password_hash,role) VALUES (?,?,?,?)', [$role.'@example.test',$role,'unused-test-hash',$role]);
        $uid = (int)db()->lastInsertId();
        query("INSERT INTO employees (user_id,employee_number,first_name,last_name,department_id) VALUES (?,?,'Test','Reviewer',1)", [$uid,'EMP'.$uid]);
        $actors[$step] = ['user'=>$uid, 'employee'=>(int)db()->lastInsertId(), 'role'=>$role];
    }
    query("INSERT INTO users (email,username,password_hash,role) VALUES ('faculty@example.test','test-faculty','unused-test-hash','faculty')");
    $facultyUserId=(int)db()->lastInsertId();
    query("INSERT INTO employees (user_id,employee_number,first_name,last_name,department_id) VALUES (?,'EMPFACULTY','Test','Faculty',1)",[$facultyUserId]);
    $facultyId=(int)db()->lastInsertId();
    query("INSERT INTO faculty_profiles (faculty_id,academic_rank) VALUES (?,'Synthetic Test Faculty')",[$facultyId]);
    for ($i=1; $i<=9; $i++) {
        query("INSERT INTO users (email,role) VALUES (?,'student')", ['student'.$i.'@example.test']);
        query("INSERT INTO students (student_id,user_id,student_number,first_name,last_name,program_id,year_level) VALUES (?,?,?,'Test','Student',1,1)", [$i,(int)db()->lastInsertId(),'STU'.$i]);
        query('INSERT INTO student_term_enrollments (student_id,semester_id,verified_at) VALUES (?,1,UTC_TIMESTAMP())', [$i]);
        query("INSERT INTO student_academic_profiles (student_id,curriculum_id,target_petition_year_level,target_petition_semester) VALUES (?,1,1,'1st Semester')", [$i]);
    }
    for ($size=1; $size<=9; $size++) {
        query("INSERT INTO subjects (subject_id,subject_code,subject_name,units,department_id) VALUES (?,?,'Test Subject',3,1)", [$size,'SUB'.$size]);
        query('INSERT INTO subject_programs (subject_id,program_id) VALUES (?,1)', [$size]);
        query("INSERT INTO curriculum_subjects (curriculum_id,subject_id,curriculum_year_level,curriculum_semester,prerequisite_verification_status) VALUES (1,?,1,'1st Semester','VERIFIED_NO_PREREQUISITES')", [$size]);
        // Historical offering setting must not propagate to a new group or gate submission.
        query('INSERT INTO subject_offerings VALUES (?,1,1,0,8)', [$size]);
        for ($student=1; $student<=$size; $student++) {
            $submission = submit_fixture($student, $size);
            individual_check(isset($submission['id']), "Submit student $student in cohort of $size" . (isset($submission['id']) ? '' : ': ' . ($submission['error'] ?? 'no response ID')));
        }
        $group = query('SELECT * FROM petition_groups WHERE subject_id=?', [$size])->fetch();
        individual_check($group['status']==='pending' && (int)$group['min_petitioners']===1, "$size petitioners: pending, no automatic approval, legacy offering ignored");
        individual_check(str_contains(submit_fixture(1,$size)['error'] ?? '', 'already have an active petition'), 'Duplicate submission blocked');
        query('UPDATE petition_groups SET assigned_faculty_id=? WHERE group_id=?', [$facultyId,$group['group_id']]);
        query('UPDATE petition_groups SET min_petitioners=8 WHERE group_id=?', [$group['group_id']]);
        $actor = $actors[2];
        $finalApprovalStep = max(array_keys(PETITION_WORKFLOW));
        $_SESSION = ['user_id'=>$actor['user'], 'auth_version'=>1, 'last_seen'=>time()];
        expect_denied(fn()=>process_group_approval((int)$group['group_id'], $actor['role'], 2, 'approved', '', $actor['employee']), 'not awaiting your approval stage');
        foreach ($actors as $step=>$actor) {
            $_SESSION = ['user_id'=>$actor['user'], 'auth_version'=>1, 'last_seen'=>time()];
            if ($step===2) {
                // Give every synthetic petitioner a valid issued obligation and
                // a fully verified payment. This satisfies the unchanged
                // Accounting gate instead of bypassing it in the test.
                query("INSERT INTO group_assessments (group_id,faculty_id,rate_basis,rate_amount,teaching_hours,total_amount,student_count,status,prepared_by,prepared_at,published_by,published_at) VALUES (?,?, 'hourly',10.00,?,?,?,'issued',?,UTC_TIMESTAMP(),?,UTC_TIMESTAMP())",[(int)$group['group_id'],$facultyId,10*$size,100*$size,$size,(int)$actors[2]['employee'],(int)$actors[2]['employee']]);
                $groupAssessmentId=(int)db()->lastInsertId();
                foreach (query('SELECT petition_id FROM petitions WHERE group_id=? ORDER BY petition_id',[$group['group_id']])->fetchAll() as $memberIndex=>$petitionRow) {
                    query("INSERT INTO fee_assessments (petition_id,revision_no,amount,status,issued_by,issued_at,group_assessment_id) VALUES (?,1,100.00,'issued',?,UTC_TIMESTAMP(),?)",[(int)$petitionRow['petition_id'],(int)$actors[2]['employee'],$groupAssessmentId]);
                    $assessmentId=(int)db()->lastInsertId();
                    $receipt='SYN-OR-'.$size.'-'.$memberIndex;
                    query("INSERT INTO payments (assessment_id,amount,currency,provider,provider_transaction_id,idempotency_key,status,paid_at,receipt_reference,verified_at) VALUES (?,100.00,'PHP','manual_or',?,?,'paid',UTC_TIMESTAMP(),?,UTC_TIMESTAMP())",[$assessmentId,$receipt,'synthetic-'.$receipt,$receipt]);
                }
            }
            if ($step===1) {
                expect_denied(fn()=>process_group_approval((int)$group['group_id'], $actor['role'], 1, 'rejected', '', $actor['employee'],1), 'Please provide a reason for rejecting this petition.');
                foreach (query('SELECT d.document_id FROM petition_documents d JOIN petitions p ON p.petition_id=d.petition_id WHERE p.group_id=?',[$group['group_id']])->fetchAll() as $doc) {
                    verify_petition_document((int)$doc['document_id'],'verified',$actor['employee'],1);
                }
            }
            process_group_approval((int)$group['group_id'], $actor['role'], $step, 'approved', 'Reviewed test application', $actor['employee'], $step===1 ? 1 : null);
            $expected = $step===$finalApprovalStep ? 'approved' : 'under_review';
            individual_check(query('SELECT status FROM petition_groups WHERE group_id=?',[$group['group_id']])->fetchColumn()===$expected, "$size petitioners: approval stage $step");
        }
        individual_check((int)query("SELECT COUNT(*) FROM petitions WHERE group_id=? AND status='approved'",[$group['group_id']])->fetchColumn()===$size, "$size petitioners: all approved through normal workflow");
    }
    query("INSERT INTO subjects (subject_id,subject_code,subject_name,units,department_id) VALUES (11,'MISSED','Missed target subject',3,1)");
    query('INSERT INTO subject_programs (subject_id,program_id) VALUES (11,1)');
    query("INSERT INTO curriculum_subjects (curriculum_id,subject_id,curriculum_year_level,curriculum_semester,prerequisite_verification_status) VALUES (1,11,1,'1st Semester','VERIFIED_NO_PREREQUISITES')");
    query('INSERT INTO subject_offerings VALUES (11,1,1,0,8)');
    individual_check(str_contains(submit_fixture(1,11,null,'failed_subject',false)['error'] ?? '', 'grade shown'), 'Failed-subject reason requires the grade shown on the academic record');
    individual_check(str_contains(submit_fixture(1,11,'5.00','failed_subject',false)['error'] ?? '', 'Upload the academic record'), 'Failed-subject reason requires its supporting academic record');
    individual_check((int)query('SELECT COUNT(*) FROM petitions WHERE subject_id=11')->fetchColumn()===0, 'Failed-subject validation failures create no petition rows');
    $noGradeApplication=submit_fixture(1,11,null,'missed_subject',false);
    individual_check(isset($noGradeApplication['id']), 'Missed-subject petition accepted without fabricated target grade or required failure evidence');
    individual_check(query('SELECT declared_grade FROM petitions WHERE petition_id=?',[(int)$noGradeApplication['id']])->fetchColumn()===null, 'Non-failure petition stores SQL NULL grade');
    individual_check((int)query('SELECT COUNT(*) FROM petition_documents WHERE petition_id=?',[(int)$noGradeApplication['id']])->fetchColumn()===0, 'Reason evidence remains optional when not mandated by the selected reason');
    $reasonText=(string)query('SELECT reason FROM petitions WHERE petition_id=?',[(int)$noGradeApplication['id']])->fetchColumn();
    individual_check(str_contains($reasonText,'Existing EVSU Student') && str_contains($reasonText,'Subject Not Currently Offered')===false && str_contains($reasonText,'Missed Subject'), 'Classification and petition reason persist separately from prerequisite records');
    // An unused offering permits negative eligibility tests to reach their own validations.
    query("INSERT INTO subjects (subject_id,subject_code,subject_name,units,department_id) VALUES (10,'NEG','Negative checks',3,1)");
    query('INSERT INTO subject_programs (subject_id,program_id) VALUES (10,1)'); query('INSERT INTO subject_offerings VALUES (10,1,1,0,8)');
    individual_check(str_contains(submit_fixture(1,10,'1.00')['error'] ?? '', 'grade shown'), 'Ineligible declared grade rejected');
    $conditions = [
        ['UPDATE student_term_enrollments SET status=\'withdrawn\' WHERE student_id=1', 'UPDATE student_term_enrollments SET status=\'enrolled\' WHERE student_id=1', 'Enrollment'],
        ['DELETE FROM subject_programs WHERE subject_id=10', 'INSERT INTO subject_programs (subject_id,program_id) VALUES (10,1)', 'Program mapping'],
        ['UPDATE subject_offerings SET is_regular_offered=1 WHERE subject_id=10', 'UPDATE subject_offerings SET is_regular_offered=0 WHERE subject_id=10', 'Regular offering'],
        ['UPDATE subject_offerings SET accepts_petitions=0 WHERE subject_id=10', 'UPDATE subject_offerings SET accepts_petitions=1 WHERE subject_id=10', 'Offering permission'],
        ['UPDATE subjects SET is_active=0 WHERE subject_id=10', 'UPDATE subjects SET is_active=1 WHERE subject_id=10', 'Active subject'],
        ['UPDATE semesters SET is_active=0', 'UPDATE semesters SET is_active=1', 'Active term'],
        ['UPDATE semesters SET petition_open_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 2 DAY),petition_close_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY)', 'UPDATE semesters SET petition_close_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 DAY)', 'Petition window'],
    ];
    foreach ($conditions as [$deny,$restore,$label]) {
        query($deny); $response=submit_fixture(1,10); query($restore);
        individual_check(str_contains($response['error'] ?? '', 'unavailable'), "$label still enforced");
    }
    individual_check((int)query('SELECT COUNT(*) FROM petitions WHERE subject_id=10')->fetchColumn()===0, 'Ineligible requests create no petitions');
    $_SESSION=['user_id'=>(int)query('SELECT user_id FROM students WHERE student_id=1')->fetchColumn(),'auth_version'=>1,'last_seen'=>time()];
    expect_denied(fn()=>process_group_approval(1,'department_head',1,'approved','', $actors[1]['employee'],1), 'not authorized');
    // Migration must preserve all rows, including historical minimum metadata.
    $tables=['users','students','subject_offerings','petition_groups','petitions','petition_group_members','petition_documents','petition_approvals','audit_logs'];
    $before=[];
    foreach ($tables as $table) $before[$table]=query('SELECT * FROM '.$table)->fetchAll();
    db()->exec('ALTER TABLE subject_offerings ALTER COLUMN min_petitioners SET DEFAULT 8');
    db()->exec('ALTER TABLE petition_groups ALTER COLUMN min_petitioners DROP DEFAULT');
    $migration=file_get_contents(dirname(__DIR__).'/assets/database/migrations/004_individual_petition_management.sql');
    for ($repeat=0; $repeat<2; $repeat++) db()->exec($migration);
    foreach ($tables as $table) individual_check($before[$table]===query('SELECT * FROM '.$table)->fetchAll(), 'Migration preserves '.$table);
    foreach (['subject_offerings','petition_groups'] as $table) {
        individual_check((string)query("SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME='min_petitioners'",[$table])->fetchColumn()==='1', 'Migration default: '.$table);
    }
} catch (Throwable $error) { $failed=true; fwrite(STDERR, 'FAIL: '.$error->getMessage()."\n"); }
finally {
    if (is_resource($process)) { proc_terminate($process); proc_close($process); }
    if ($created) { db(true); $server->exec('DROP DATABASE '.$testDatabase); }
    // Delete only the uniquely named synthetic test directory, including
    // private PAOS subdirectories created by the normal approval workflow.
    remove_test_tree($testRoot);
}
echo "$checks checks passed; isolated test resources removed.\n";
exit($failed ? 1 : 0);
