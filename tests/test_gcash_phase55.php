<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/gcash_cashier.php';
require_once dirname(__DIR__) . '/app/petitions.php';
require_once dirname(__DIR__) . '/app/gcash_receipt.php';
set_exception_handler(static function (Throwable $error): never {
    $message = $error instanceof RuntimeException && str_starts_with($error->getMessage(), 'FAIL: ')
        ? $error->getMessage() : get_class($error);
    fwrite(STDERR, 'Phase 5.5 test aborted: ' . $message . PHP_EOL);
    exit(1);
});

function gcash55_check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    echo 'PASS: ' . $label . PHP_EOL;
}
function gcash55_payment_row(string $html,string $needle): string {
    if(!preg_match_all('~<tr\b[^>]*>.*?</tr>~is',$html,$matches))return '';
    foreach($matches[0] as $row)if(str_contains($row,$needle))return $row;
    return '';
}
function gcash55_session(string $directory,string $id,int $userId,int $version,string $csrf): void {
    $data='user_id|i:'.$userId.';auth_version|i:'.$version.';last_seen|i:'.time().';csrf|s:64:"'.$csrf.'";';
    if(file_put_contents($directory.'/sess_'.$id,$data)===false)throw new RuntimeException('Could not create a test session.');
}
function gcash55_request(string $url,array $fields=[],string $session='',bool $post=false): array {
    $curl=curl_init($url);
    $options=[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>60,CURLOPT_HEADER=>true];
    if($session!=='')$options[CURLOPT_COOKIE]='EVSUPETITION='.$session;
    if($post){$options[CURLOPT_POST]=true;$options[CURLOPT_POSTFIELDS]=$fields;}
    curl_setopt_array($curl,$options);
    $body=(string)curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);
    $headerSize=(int)curl_getinfo($curl,CURLINFO_HEADER_SIZE);$type=(string)curl_getinfo($curl,CURLINFO_CONTENT_TYPE);
    curl_close($curl);return [$status,substr($body,$headerSize),$type];
}
function gcash55_multi(string $url,array $requests): array {
    $multi=curl_multi_init();$handles=[];
    foreach($requests as $index=>$request){
        $curl=curl_init($url);curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_TIMEOUT=>60,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$request['fields'],
            CURLOPT_COOKIE=>'EVSUPETITION='.$request['session']]);
        curl_multi_add_handle($multi,$curl);$handles[$index]=$curl;
    }
    do{$state=curl_multi_exec($multi,$running);if($running)curl_multi_select($multi,1.0);}while($running&&$state===CURLM_OK);
    $results=[];foreach($handles as $index=>$curl){$results[$index]=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);curl_multi_remove_handle($multi,$curl);curl_close($curl);}
    curl_multi_close($multi);return $results;
}
function gcash55_mysql(string $sql): void {
    $database=(string)env('DB_DATABASE','evsu_petition_system');
    exec('mysql -uroot '.escapeshellarg($database).' -e '.escapeshellarg($sql).' 2>/dev/null',$output,$code);
    if($code!==0)throw new RuntimeException('Temporary rollback trigger operation failed.');
}
function gcash55_reference(): string { return '55'.str_pad((string)random_int(0,99999999999),11,'0',STR_PAD_LEFT); }

$pdo=db();$uploadDir=upload_directory();$temp=sys_get_temp_dir().'/gcash-phase55-'.bin2hex(random_bytes(6));
$sessions=$temp.'/sessions';if(!mkdir($sessions,0700,true))throw new RuntimeException('Could not create test directory.');
$server=null;$serverPid=0;$paths=[];$paymentIds=[];$syntheticUsers=[];$syntheticEmployees=[];$syntheticStudents=[];$syntheticEnrollments=[];$syntheticGroups=[];$syntheticPetitions=[];$syntheticGroupAssessments=[];$syntheticAssessments=[];$receiptDir='';$receiptRoot='';$receiptDirCreated=false;$receiptRootCreated=false;$trigger='phase55_fail_'.bin2hex(random_bytes(6));
$sessionA='p55a'.bin2hex(random_bytes(5));$sessionB='p55b'.bin2hex(random_bytes(5));$sessionStudent='p55s'.bin2hex(random_bytes(5));$sessionStudentB='p55t'.bin2hex(random_bytes(5));$sessionOther='p55o'.bin2hex(random_bytes(5));
$csrfA=bin2hex(random_bytes(32));$csrfB=bin2hex(random_bytes(32));$csrfStudent=bin2hex(random_bytes(32));$csrfStudentB=bin2hex(random_bytes(32));$csrfOther=bin2hex(random_bytes(32));
try {
    $suffix=bin2hex(random_bytes(6));
    $fixture=query("SELECT so.subject_id,so.semester_id,s.department_id,pr.program_id,fp.faculty_id
        FROM subject_offerings so JOIN subjects s ON s.subject_id=so.subject_id
        JOIN programs pr ON pr.department_id=s.department_id CROSS JOIN faculty_profiles fp
        ORDER BY so.subject_id,so.semester_id,pr.program_id,fp.faculty_id LIMIT 1")->fetch();
    gcash55_check((bool)$fixture,'database has catalog data for an isolated synthetic payment fixture');
    $studentEmail='phase55-student-'.$suffix.'@example.invalid';$studentUsername='p55s_'.$suffix;
    query("INSERT INTO users(email,username,password_hash,role,is_active,auth_version,must_change_password)
        VALUES(?,?,?,'student',1,1,0)",[$studentEmail,$studentUsername,password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT)]);
    $studentUserId=(int)$pdo->lastInsertId();$syntheticUsers[]=$studentUserId;
    $studentNumber='P55-'.$suffix;
    query('INSERT INTO students(user_id,student_number,first_name,last_name,program_id,year_level) VALUES(?,?,?,?,?,1)',
        [$studentUserId,$studentNumber,'Synthetic','Student',(int)$fixture['program_id']]);
    $syntheticStudentId=(int)$pdo->lastInsertId();$syntheticStudents[]=$syntheticStudentId;
    query("INSERT INTO student_term_enrollments(student_id,semester_id,verified_at,status) VALUES(?,?,UTC_TIMESTAMP(),'enrolled')",
        [$syntheticStudentId,(int)$fixture['semester_id']]);
    $syntheticEnrollments[]=[$syntheticStudentId,(int)$fixture['semester_id']];
    $groupReference='P55-'.$suffix;$petitionReference='P55P-'.$suffix;
    query("INSERT INTO petition_groups(reference_no,subject_id,semester_id,min_petitioners,status)
        VALUES(?,?,?,1,'awaiting_payment')",[$groupReference,(int)$fixture['subject_id'],(int)$fixture['semester_id']]);
    $syntheticGroupId=(int)$pdo->lastInsertId();$syntheticGroups[]=$syntheticGroupId;
    query("INSERT INTO petitions(reference_no,group_id,student_id,subject_id,semester_id,status)
        VALUES(?,?,?,?,?,'approved')",[$petitionReference,$syntheticGroupId,$syntheticStudentId,(int)$fixture['subject_id'],(int)$fixture['semester_id']]);
    $syntheticPetitionId=(int)$pdo->lastInsertId();$syntheticPetitions[]=$syntheticPetitionId;
    $fixtureEmployee=(int)$fixture['faculty_id'];$fixtureAmount='100.00';
    query("INSERT INTO group_assessments(group_id,faculty_id,rate_basis,rate_amount,teaching_hours,total_amount,student_count,status,prepared_by,prepared_at,published_by,published_at)
        VALUES(?,?,'fixed',?,1.00,?,1,'issued',?,UTC_TIMESTAMP(),?,UTC_TIMESTAMP())",
        [$syntheticGroupId,(int)$fixture['faculty_id'],$fixtureAmount,$fixtureAmount,$fixtureEmployee,$fixtureEmployee]);
    $syntheticGroupAssessmentId=(int)$pdo->lastInsertId();$syntheticGroupAssessments[]=$syntheticGroupAssessmentId;
    query("INSERT INTO fee_assessments(petition_id,revision_no,amount,currency,status,issued_by,issued_at,group_assessment_id)
        VALUES(?,1,?,'PHP','issued',?,UTC_TIMESTAMP(),?)",
        [$syntheticPetitionId,$fixtureAmount,$fixtureEmployee,$syntheticGroupAssessmentId]);
    $syntheticAssessmentId=(int)$pdo->lastInsertId();$syntheticAssessments[]=$syntheticAssessmentId;
    $first=query("SELECT fa.assessment_id,fa.amount,fa.group_assessment_id,p.group_id,p.student_id,u.user_id,u.auth_version,
            CONCAT(st.first_name,' ',st.last_name) AS student_name,st.student_number,st.program_id,
            fa.amount AS outstanding,g.reference_no,s.subject_code,s.subject_name,s.department_id
        FROM fee_assessments fa JOIN petitions p ON p.petition_id=fa.petition_id
        JOIN petition_groups g ON g.group_id=p.group_id JOIN subjects s ON s.subject_id=p.subject_id
        JOIN students st ON st.student_id=p.student_id JOIN users u ON u.user_id=st.user_id
        WHERE fa.assessment_id=?",[$syntheticAssessmentId])->fetch();
    gcash55_check((bool)$first,'isolated synthetic assessment is ready for Cashier integration checks');
    $groupBefore=group_payment_summary((int)$first['group_id'],(int)$first['group_assessment_id']);
    gcash55_check($groupBefore!==null&&$groupBefore['status']!=='Fully Paid','group payment summary starts with an outstanding individual share');
    if(empty($first['department_id']))throw new RuntimeException('A department-scoped test subject is unavailable.');
    $otherDepartment=query('SELECT department_id FROM departments WHERE department_id<>? ORDER BY department_id LIMIT 1',[(int)$first['department_id']])->fetchColumn();
    $cashierDepartment=$otherDepartment===false?null:(int)$otherDepartment;
    $email='phase55-'.$suffix.'@example.invalid';$username='p55_'.$suffix;
    query("INSERT INTO users(email,username,password_hash,role,is_active,auth_version,must_change_password)
        VALUES(?,?,?,'cashier',1,1,0)",[$email,$username,password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT)]);
    $cashierId=(int)$pdo->lastInsertId();$syntheticUsers[]=$cashierId;
    query('INSERT INTO employees(user_id,employee_number,first_name,last_name,department_id) VALUES(?,?,?,?,?)',
        [$cashierId,'P55-'.$suffix,'Phase55','Cashier',$cashierDepartment]);
    $syntheticEmployees[]=(int)$pdo->lastInsertId();
    $cashier=['user_id'=>$cashierId,'auth_version'=>1,'role'=>'cashier'];
    query("INSERT INTO users(email,username,password_hash,role,is_active,auth_version,must_change_password)
        VALUES(?,?,?,'cashier',1,1,0)",['phase55-other-'.$suffix.'@example.invalid','p55o_'.$suffix,password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT)]);
    $otherId=(int)$pdo->lastInsertId();$syntheticUsers[]=$otherId;
    query('INSERT INTO employees(user_id,employee_number,first_name,last_name,department_id) VALUES(?,?,?,?,NULL)',
        [$otherId,'P55O-'.$suffix,'Phase55','OutOfScope']);
    $syntheticEmployees[]=(int)$pdo->lastInsertId();
    $otherCashier=['user_id'=>$otherId,'auth_version'=>1,'role'=>'cashier'];

    foreach([[$sessionA,$cashier,$csrfA],[$sessionB,$cashier,$csrfB],[$sessionStudent,['user_id'=>$first['user_id'],'auth_version'=>$first['auth_version']],$csrfStudent],[$sessionStudentB,['user_id'=>$first['user_id'],'auth_version'=>$first['auth_version']],$csrfStudentB]] as [$id,$user,$csrf])
        gcash55_session($sessions,$id,(int)$user['user_id'],(int)$user['auth_version'],$csrf);
    gcash55_session($sessions,$sessionOther,(int)$otherCashier['user_id'],(int)$otherCashier['auth_version'],$csrfOther);

    $receiptRoot=$uploadDir.'/gcash-receipts';$receiptRootCreated=!is_dir($receiptRoot);
    $receiptDir=$receiptRoot.'/phase55-test';$receiptDirCreated=!is_dir($receiptDir);
    if(!is_dir($receiptDir)&&!mkdir($receiptDir,0700,true)&&!is_dir($receiptDir))throw new RuntimeException('Could not create private test receipt directory.');
    $image=imagecreatetruecolor(400,400);imagefill($image,0,0,imagecolorallocate($image,255,255,255));
    imagestring($image,5,40,190,'SYNTHETIC GCash',imagecolorallocate($image,30,30,30));
    ob_start();imagepng($image);$receiptBytes=(string)ob_get_clean();imagedestroy($image);
    $refs=[gcash55_reference(),gcash55_reference()];$amounts=[(string)$first['outstanding'],(string)$first['outstanding']];
    foreach([0,1] as $i){
        $relative='gcash-receipts/phase55-test/'.bin2hex(random_bytes(16)).'.png';$absolute=$uploadDir.'/'.$relative;
        if(file_put_contents($absolute,$receiptBytes)===false)throw new RuntimeException('Could not write synthetic receipt.');
        chmod($absolute,0600);$paths[]=$relative;
        query("INSERT INTO payments(assessment_id,amount,currency,provider,provider_transaction_id,receipt_reference,receipt_path,receipt_sha256,idempotency_key,status)
            VALUES(?,?,'PHP','gcash',?,?,?,?,?,'pending')",
            [(int)$first['assessment_id'],$amounts[$i],$refs[$i],$refs[$i],$relative,hash('sha256',$receiptBytes),'phase55-test-'.bin2hex(random_bytes(16))]);
        $paymentIds[]=(int)$pdo->lastInsertId();
    }
    $historicalReference=gcash55_reference();$historicalReason='Synthetic historical rejection reason.';
    query("INSERT INTO payments(assessment_id,amount,currency,provider,provider_transaction_id,receipt_reference,idempotency_key,status,rejection_reason)
        VALUES(?,?,'PHP','gcash',?,?,?,'failed',?)",
        [(int)$first['assessment_id'],$fixtureAmount,$historicalReference,$historicalReference,'phase55-history-'.bin2hex(random_bytes(16)),$historicalReason]);
    $historicalPaymentId=(int)$pdo->lastInsertId();$paymentIds[]=$historicalPaymentId;

    $courseOptions=cashier_gcash_course_options();
    $courseIds=array_map(static fn(array $course):int=>(int)$course['program_id'],$courseOptions);
    gcash55_check(in_array((int)$first['program_id'],$courseIds,true),'course filter options load dynamically from programs');
    $allCoursePayments=cashier_pending_gcash_payments($otherCashier);
    $selectedCoursePayments=cashier_pending_gcash_payments($otherCashier,(int)$first['program_id']);
    $allCourseIds=array_map(static fn(array $payment):int=>(int)$payment['payment_id'],$allCoursePayments);
    $selectedCourseIds=array_map(static fn(array $payment):int=>(int)$payment['payment_id'],$selectedCoursePayments);
    gcash55_check(count(array_intersect(array_slice($paymentIds,0,2),$allCourseIds))===2,'All Courses returns pending payments across department assignments');
    gcash55_check(count(array_intersect(array_slice($paymentIds,0,2),$selectedCourseIds))===2,'individual course query returns its students’ pending payments');
    $studentActor=['user_id'=>(int)$first['user_id'],'auth_version'=>(int)$first['auth_version'],'role'=>'student'];
    gcash55_check(cashier_pending_gcash_payments($studentActor)===[],'non-Cashier role cannot retrieve pending GCash records');
    $otherCourse=query('SELECT program_id FROM programs WHERE program_id<>? ORDER BY program_id LIMIT 1',[(int)$first['program_id']])->fetchColumn();
    if($otherCourse!==false){
        $otherCoursePayments=cashier_pending_gcash_payments($otherCashier,(int)$otherCourse);
        $otherCourseIds=array_map(static fn(array $payment):int=>(int)$payment['payment_id'],$otherCoursePayments);
        gcash55_check(count(array_intersect(array_slice($paymentIds,0,2),$otherCourseIds))===0,'individual course query returns only matching students’ pending payments');
    }

    $probe=stream_socket_server('tcp://127.0.0.1:0',$probeError,$probeMessage);if(!$probe)throw new RuntimeException('Could not reserve local test port.');
    $port=(int)substr((string)stream_socket_get_name($probe,false),strrpos((string)stream_socket_get_name($probe,false),':')+1);fclose($probe);
    $env=getenv();$env['APP_URL']='http://127.0.0.1:'.$port;$env['SESSION_SECURE']='0';$env['PHP_CLI_SERVER_WORKERS']='4';
    $server=proc_open(['/usr/bin/setsid',PHP_BINARY,'-d','session.save_path='.$sessions,'-S','127.0.0.1:'.$port,'tools/dev_router.php'],
        [0=>['file','/dev/null','r'],1=>['file',$temp.'/server.log','w'],2=>['file',$temp.'/server.log','w']],$pipes,dirname(__DIR__),$env);
    if(!is_resource($server))throw new RuntimeException('Could not start local test server.');
    $serverPid=(int)(proc_get_status($server)['pid']??0);$ready=false;
    for($i=0;$i<100;$i++){$socket=@fsockopen('127.0.0.1',$port,$errno,$errstr,.1);if($socket){fclose($socket);$ready=true;break;}usleep(50000);}
    gcash55_check($ready,'Cashier test server started');
    $base='http://127.0.0.1:'.$port;$verificationPage=$base.'/cashier/GCash_verification.php';
    $dashboard=$base.'/cashier/cashier_dashboard.php';
    [$status,$dashboardHtml]=gcash55_request($dashboard,[],$sessionA);
    gcash55_check($status===200&&str_contains($dashboardHtml,'Assessment Overview')&&str_contains($dashboardHtml,'Cashier Assessment Queue')&&!str_contains($dashboardHtml,'Pending GCash Payments'),'Cashier dashboard retains its overview and assessment queue without duplicating GCash verification');
    [$status,$html]=gcash55_request($verificationPage,[],$sessionA);
    gcash55_check($status===200&&str_contains($html,(string)$first['reference_no'])&&str_contains($html,$refs[0]),'dedicated Cashier GCash Verification page displays the synthetic pending payment');
    gcash55_check(str_contains($html,'href="/cashier/GCash_verification.php"')&&str_contains($html,'aria-current="page"'),'Cashier sidebar routes to and marks the dedicated verification page active');
    [$status]=gcash55_request($verificationPage,[],$sessionStudent);
    gcash55_check($status===403,'student cannot access the dedicated Cashier verification page');
    gcash55_check(str_contains($html,'GCash Payment Records')&&!str_contains($html,'Filter by Course')&&!str_contains($html,'>Filter</button>'),'verification page lists all courses without a course filter');
    gcash55_check(str_contains($html,$historicalReference)&&str_contains($html,$historicalReason),'historical rejected payments and reasons remain visible');
    [$status,$allRowsHtml]=gcash55_request($verificationPage.'?course_id=999999',[],$sessionA);
    gcash55_check($status===200&&str_contains($allRowsHtml,$refs[0])&&str_contains($allRowsHtml,$historicalReference),'course query parameters do not restrict the school-wide record list');
    [$status,$otherHtml]=gcash55_request($verificationPage,[],$sessionOther);
    gcash55_check($status===200&&str_contains($otherHtml,$refs[0]),'Cashier with no department can see pending payments school-wide');
    $displayAmount='₱'.number_format((float)$amounts[0],2,'.',',');
    gcash55_check(str_contains($html,(string)$first['student_number'])&&str_contains($html,(string)$first['student_name'])&&substr_count($html,$displayAmount)>=2,'Cashier sees the student and both required and submitted amounts');
    gcash55_check(str_contains($html,'Verify Payment')&&str_contains($html,'Reject Payment')&&str_contains($html,'I confirmed receipt in GCash.')&&!str_contains($html,'Reason <input'),'pending rows have confirm-gated actions without a rejection reason field');
    $historicalRow=gcash55_payment_row($html,$historicalReference);
    gcash55_check($historicalRow!==''&&!str_contains($historicalRow,'Verify Payment')&&!str_contains($historicalRow,'Reject Payment'),'non-pending rows have no payment actions');
    [$status,$bytes,$type]=gcash55_request($base.'/cashier/gcash_receipt_view.php?payment_id='.$paymentIds[0],[],$sessionA);
    gcash55_check($status===200&&str_contains($type,'image/png')&&$bytes===$receiptBytes,'authorized Cashier can view the original private receipt');
    [$status]=gcash55_request($base.'/cashier/gcash_receipt_view.php?payment_id='.$paymentIds[0],[],$sessionStudent);
    gcash55_check($status===403,'student cannot use the Cashier receipt route');
    if($otherCashier){
        [$status,$bytes,$type]=gcash55_request($base.'/cashier/gcash_receipt_view.php?payment_id='.$paymentIds[0],[],$sessionOther);
        gcash55_check($status===200&&str_contains($type,'image/png')&&$bytes===$receiptBytes,'unassigned Cashier can view a private receipt school-wide');
    }
    [$status]=gcash55_request($base.'/cashier/gcash_receipt_view.php?payment_id='.$paymentIds[0]);
    gcash55_check(in_array($status,[302,303],true),'anonymous receipt access redirects to employee login');

    [$status]=gcash55_request($verificationPage,['action'=>'verify_gcash','payment_id'=>(string)$paymentIds[0]],$sessionA,true);
    gcash55_check($status===419,'Cashier decision requires CSRF');
    [$status,$body]=gcash55_request($verificationPage,['action'=>'verify_gcash','payment_id'=>(string)$paymentIds[0],'csrf'=>$csrfA],$sessionA,true);
    gcash55_check($status===200&&str_contains($body,'Confirm that the GCash transaction was received'),'approval requires Cashier confirmation of actual receipt');
    gcash55_check((string)query('SELECT status FROM payments WHERE payment_id=?',[$paymentIds[0]])->fetchColumn()==='pending','missing receipt confirmation leaves payment pending');
    [$status]=gcash55_request($verificationPage,['action'=>'verify_gcash','payment_id'=>(string)$paymentIds[0],'confirm_received'=>'yes','csrf'=>$csrfStudent],$sessionStudent,true);
    gcash55_check($status===403,'non-Cashier cannot approve a payment');
    gcash55_check((string)query('SELECT status FROM payments WHERE payment_id=?',[$paymentIds[0]])->fetchColumn()==='pending','unauthorized approval leaves payment pending');
    $paidBefore=money_cents((string)query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE assessment_id=? AND status='paid' AND verified_at IS NOT NULL",[(int)$first['assessment_id']])->fetchColumn());
    $fields=['action'=>'verify_gcash','payment_id'=>(string)$paymentIds[0],'confirm_received'=>'yes','csrf'=>$csrfA];
    $fieldsB=$fields;$fieldsB['csrf']=$csrfOther;
    $codes=gcash55_multi($verificationPage,[['session'=>$sessionA,'fields'=>$fields],['session'=>$sessionOther,'fields'=>$fieldsB]]);
    gcash55_check(count(array_filter($codes,static fn(int $code):bool=>$code===303))===1,'concurrent approval has one successful decision');
    gcash55_check(count(array_filter($codes,static fn(int $code):bool=>$code===200))===1,'concurrent duplicate approval is rejected');
    gcash55_check(in_array((int)query("SELECT actor_user_id FROM audit_logs WHERE action='gcash_payment_verified' AND entity_id=?",[$paymentIds[0]])->fetchColumn(),[$cashierId,$otherId],true),'Cashier with no matching department can verify a cross-department payment');
    gcash55_check((string)query('SELECT status FROM payments WHERE payment_id=?',[$paymentIds[0]])->fetchColumn()==='paid','approved GCash record uses the existing paid status');
    [$status,$paidHtml]=gcash55_request($verificationPage,[],$sessionA);
    $paidRow=gcash55_payment_row($paidHtml,$refs[0]);
    gcash55_check($status===200&&str_contains($paidRow,'>Paid<')&&!str_contains($paidRow,'Verify Payment')&&!str_contains($paidRow,'Reject Payment'),'verified payment remains listed without pending actions');
    gcash55_check(str_contains($paidRow,'View receipt'),'paid history retains its receipt link');
    [$status,$paidReceipt,$paidReceiptType]=gcash55_request($base.'/cashier/gcash_receipt_view.php?payment_id='.$paymentIds[0],[],$sessionA);
    gcash55_check($status===200&&str_contains($paidReceiptType,'image/png')&&$paidReceipt===$receiptBytes,'authorized Cashier can still view the receipt after approval');
    $paidAfter=money_cents((string)query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE assessment_id=? AND status='paid' AND verified_at IS NOT NULL",[(int)$first['assessment_id']])->fetchColumn());
    gcash55_check($paidAfter===$paidBefore+money_cents($amounts[0]),'approval deducts the submitted amount from outstanding exactly once');
    gcash55_check((int)query("SELECT COUNT(*) FROM payments WHERE assessment_id=? AND provider='gcash' AND provider_transaction_id IN (?,?)",[(int)$first['assessment_id'],$refs[0],$refs[1]])->fetchColumn()===2,'payments remain separate individual ledger records');
    gcash55_check((int)query("SELECT COUNT(*) FROM audit_logs WHERE action='gcash_payment_verified' AND entity_id=?",[$paymentIds[0]])->fetchColumn()===1,'approval writes one audit event');
    $duplicateBlocked=false;try{cashier_decide_gcash_payment($cashier,(int)$paymentIds[0],'verify','',true);}catch(DomainException){$duplicateBlocked=true;}
    gcash55_check($duplicateBlocked,'repeat approval is blocked');
    $group=group_payment_summary((int)$first['group_id'],(int)query('SELECT group_assessment_id FROM fee_assessments WHERE assessment_id=?',[(int)$first['assessment_id']])->fetchColumn());
    $allSharesPaid=$group!==null&&count(array_filter($group['members'],static fn(array $member):bool=>(int)$member['outstanding_cents']>0))===0;
    gcash55_check($group!==null&&(($group['status']==='Fully Paid')===$allSharesPaid),'group is fully paid only when every individual share is paid');

    gcash55_mysql("CREATE TRIGGER {$trigger} BEFORE UPDATE ON payments FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Phase 5.5 forced failure'");
    $rollback=false;try{cashier_decide_gcash_payment($cashier,(int)$paymentIds[1],'verify','',true);}catch(Throwable){$rollback=true;}
    gcash55_mysql('DROP TRIGGER IF EXISTS '.$trigger);$trigger='';
    gcash55_check($rollback,'database failure aborts the decision transaction');
    gcash55_check((string)query('SELECT status FROM payments WHERE payment_id=?',[$paymentIds[1]])->fetchColumn()==='pending','failed approval rolls back payment status');
    gcash55_check((int)query("SELECT COUNT(*) FROM audit_logs WHERE action='gcash_payment_verified' AND entity_id=?",[$paymentIds[1]])->fetchColumn()===0,'failed approval rolls back audit event');

    [$status,$body]=gcash55_request($verificationPage,['action'=>'reject_gcash','payment_id'=>(string)$paymentIds[1],
        'csrf'=>$csrfA],$sessionA,true);
    gcash55_check($status===303,'Cashier rejection succeeds');
    $rejected=query('SELECT status,rejection_reason FROM payments WHERE payment_id=?',[$paymentIds[1]])->fetch();
    gcash55_check($rejected&&$rejected['status']==='failed'&&$rejected['rejection_reason']===null,'Cashier may reject without entering a reason');
    [$status,$rejectedHtml]=gcash55_request($verificationPage,[],$sessionA);
    $rejectedRow=gcash55_payment_row($rejectedHtml,$refs[1]);
    gcash55_check($status===200&&str_contains($rejectedRow,'>Rejected<')&&!str_contains($rejectedRow,'Verify Payment')&&!str_contains($rejectedRow,'Reject Payment'),'rejected payment remains listed without pending actions');
    gcash55_check(str_contains($rejectedHtml,$historicalReason),'rejection does not overwrite historical rejection reasons');
    gcash55_check((int)query("SELECT COUNT(*) FROM audit_logs WHERE action='gcash_payment_rejected' AND entity_id=?",[$paymentIds[1]])->fetchColumn()===1,'rejection writes one audit event');
    gcash55_check(money_cents((string)query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE assessment_id=? AND status='paid' AND verified_at IS NOT NULL",[(int)$first['assessment_id']])->fetchColumn())===$paidAfter,'rejected payment does not change the paid balance');
    [$status]=gcash55_request($base.'/student/gcash_payment_status.php?payment_id='.$paymentIds[1],[],$sessionStudentB);
    gcash55_check($status===200,'student can view rejection status when no optional reason was entered');
    $group=group_payment_summary((int)$first['group_id'],(int)query('SELECT group_assessment_id FROM fee_assessments WHERE assessment_id=?',[(int)$first['assessment_id']])->fetchColumn());
    $allSharesPaid=$group!==null&&count(array_filter($group['members'],static fn(array $member):bool=>(int)$member['outstanding_cents']>0))===0;
    gcash55_check($group!==null&&(($group['status']==='Fully Paid')===$allSharesPaid),'rejection does not falsely mark the group fully paid');
} finally {
    // Remaining assertions are performed before cleanup below; finally never leaves synthetic records behind.
    if($server){proc_terminate($server);if($serverPid>0&&function_exists('posix_kill'))@posix_kill(-$serverPid,15);usleep(150000);proc_close($server);}
    if($trigger!=='')try{gcash55_mysql('DROP TRIGGER IF EXISTS '.$trigger);}catch(Throwable){}
    if($paymentIds){$marks=implode(',',array_fill(0,count($paymentIds),'?'));query("DELETE FROM audit_logs WHERE action IN ('gcash_payment_verified','gcash_payment_rejected') AND entity_id IN ({$marks})",$paymentIds);query("DELETE FROM payments WHERE payment_id IN ({$marks})",$paymentIds);}
    foreach($syntheticAssessments as $id)query('DELETE FROM fee_assessments WHERE assessment_id=?',[$id]);
    foreach($syntheticGroupAssessments as $id){query('DELETE FROM group_assessment_workflow_events WHERE group_assessment_id=?',[$id]);query('DELETE FROM group_assessments WHERE group_assessment_id=?',[$id]);}
    foreach($syntheticPetitions as $id)query('DELETE FROM petitions WHERE petition_id=?',[$id]);
    foreach($syntheticGroups as $id)query('DELETE FROM petition_groups WHERE group_id=?',[$id]);
    foreach($syntheticEnrollments as [$studentId,$semesterId])query('DELETE FROM student_term_enrollments WHERE student_id=? AND semester_id=?',[$studentId,$semesterId]);
    foreach($syntheticStudents as $id)query('DELETE FROM students WHERE student_id=?',[$id]);
    foreach($syntheticEmployees as $id)query('DELETE FROM employees WHERE employee_id=?',[$id]);
    foreach($syntheticUsers as $id){query('DELETE FROM audit_logs WHERE actor_user_id=?',[$id]);query('DELETE FROM users WHERE user_id=?',[$id]);}
    foreach($paths as $relative){$path=$uploadDir.'/'.$relative;if(is_file($path))@unlink($path);}
    if($receiptDirCreated&&is_dir($receiptDir)&&count(glob($receiptDir.'/*')?:[])===0)@rmdir($receiptDir);
    if($receiptRootCreated&&is_dir($receiptRoot)&&count(glob($receiptRoot.'/*')?:[])===0)@rmdir($receiptRoot);
    foreach(glob($sessions.'/*')?:[] as $file)if(is_file($file))@unlink($file);
    if(is_dir($sessions))@rmdir($sessions);foreach(glob($temp.'/*')?:[] as $file)if(is_file($file))@unlink($file);if(is_dir($temp))@rmdir($temp);
}
if($paymentIds){$marks=implode(',',array_fill(0,count($paymentIds),'?'));gcash55_check((int)query("SELECT COUNT(*) FROM payments WHERE payment_id IN ({$marks})",$paymentIds)->fetchColumn()===0,'synthetic payment rows removed');gcash55_check((int)query("SELECT COUNT(*) FROM audit_logs WHERE action IN ('gcash_payment_verified','gcash_payment_rejected') AND entity_id IN ({$marks})",$paymentIds)->fetchColumn()===0,'synthetic audit entries removed');}
if($syntheticEmployees){$marks=implode(',',array_fill(0,count($syntheticEmployees),'?'));gcash55_check((int)query("SELECT COUNT(*) FROM employees WHERE employee_id IN ({$marks})",$syntheticEmployees)->fetchColumn()===0,'synthetic Cashier profiles removed');}
if($syntheticUsers){$marks=implode(',',array_fill(0,count($syntheticUsers),'?'));gcash55_check((int)query("SELECT COUNT(*) FROM users WHERE user_id IN ({$marks})",$syntheticUsers)->fetchColumn()===0,'synthetic Cashier accounts removed');}
if($syntheticStudents){$marks=implode(',',array_fill(0,count($syntheticStudents),'?'));gcash55_check((int)query("SELECT COUNT(*) FROM students WHERE student_id IN ({$marks})",$syntheticStudents)->fetchColumn()===0,'synthetic student fixture removed');}
if($syntheticAssessments){$marks=implode(',',array_fill(0,count($syntheticAssessments),'?'));gcash55_check((int)query("SELECT COUNT(*) FROM fee_assessments WHERE assessment_id IN ({$marks})",$syntheticAssessments)->fetchColumn()===0,'synthetic assessment fixture removed');}
if($syntheticPetitions){$marks=implode(',',array_fill(0,count($syntheticPetitions),'?'));gcash55_check((int)query("SELECT COUNT(*) FROM petitions WHERE petition_id IN ({$marks})",$syntheticPetitions)->fetchColumn()===0,'synthetic petitions removed');}
if($syntheticGroups){$marks=implode(',',array_fill(0,count($syntheticGroups),'?'));gcash55_check((int)query("SELECT COUNT(*) FROM petition_groups WHERE group_id IN ({$marks})",$syntheticGroups)->fetchColumn()===0,'synthetic petition groups removed');}
gcash55_check(count(array_filter($paths,static fn(string $relative):bool=>is_file($uploadDir.'/'.$relative)))===0,'synthetic private receipt files removed');
gcash55_check(!is_dir($temp),'temporary test files and sessions removed');
gcash55_check((int)query("SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema=DATABASE() AND trigger_name LIKE 'phase55_fail_%'")->fetchColumn()===0,'rollback trigger removed');
