<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/gcash_cashier.php';
require_once dirname(__DIR__) . '/app/group_payments.php';
require_once dirname(__DIR__) . '/app/petitions.php';
require_once dirname(__DIR__) . '/app/gcash_receipt.php';
set_exception_handler(static function (Throwable $error): never {
    $message=$error instanceof RuntimeException&&str_starts_with($error->getMessage(),'FAIL: ')?$error->getMessage():get_class($error);
    fwrite(STDERR,'Phase 5.6 test aborted: '.$message.PHP_EOL);exit(1);
});
function gcash56_check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL: '.$label);echo 'PASS: '.$label.PHP_EOL;}
function gcash56_session(string $directory,string $id,int $userId,int $version,string $csrf):void{
    $data='user_id|i:'.$userId.';auth_version|i:'.$version.';last_seen|i:'.time().';csrf|s:64:"'.$csrf.'";';
    if(file_put_contents($directory.'/sess_'.$id,$data)===false)throw new RuntimeException('Could not create synthetic Accounting session.');
}
function gcash56_get(string $url,string $session=''):array{
    $curl=curl_init($url);$options=[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>45,CURLOPT_HEADER=>true];
    if($session!=='')$options[CURLOPT_COOKIE]='EVSUPETITION='.$session;curl_setopt_array($curl,$options);
    $response=(string)curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);$size=(int)curl_getinfo($curl,CURLINFO_HEADER_SIZE);$type=(string)curl_getinfo($curl,CURLINFO_CONTENT_TYPE);curl_close($curl);
    return [$status,substr($response,$size),$type];
}
function gcash56_row(string $html,string $needle):string{
    $position=strpos($html,$needle);if($position===false)return '';
    $start=strrpos(substr($html,0,$position),'<tr');$end=strpos($html,'</tr>',$position);
    return $start===false||$end===false?'':substr($html,$start,$end+5-$start);
}
function gcash56_reference():string{return '56'.str_pad((string)random_int(0,99999999999),11,'0',STR_PAD_LEFT);}

$pdo=db();$uploadDir=upload_directory();$temp=sys_get_temp_dir().'/gcash-phase56-'.bin2hex(random_bytes(6));
$sessions=$temp.'/sessions';if(!mkdir($sessions,0700,true))throw new RuntimeException('Could not create test directory.');
$server=null;$serverPid=0;$paymentIds=[];$paths=[];$users=[];$employees=[];$receiptDir='';$receiptRoot='';$receiptDirCreated=false;$receiptRootCreated=false;
$sessionAccounting='p56a'.bin2hex(random_bytes(5));$sessionCashier='p56c'.bin2hex(random_bytes(5));$sessionStudent='p56s'.bin2hex(random_bytes(5));
$csrfAccounting=bin2hex(random_bytes(32));$csrfCashier=bin2hex(random_bytes(32));$csrfStudent=bin2hex(random_bytes(32));
try{
    $assessment=query("SELECT fa.assessment_id,fa.amount,fa.group_assessment_id,p.group_id,p.student_id,st.user_id AS student_user_id,
            su.auth_version AS student_auth_version,s.department_id,st.student_number,CONCAT(st.first_name,' ',st.last_name) AS student_name,
            g.reference_no
        FROM fee_assessments fa JOIN petitions p ON p.petition_id=fa.petition_id
        JOIN petition_groups g ON g.group_id=p.group_id JOIN subjects s ON s.subject_id=p.subject_id
        JOIN students st ON st.student_id=p.student_id JOIN users su ON su.user_id=st.user_id
        WHERE fa.status='issued' AND fa.currency='PHP' AND fa.group_assessment_id IS NOT NULL
          AND g.status NOT IN ('cancelled','rejected') AND s.department_id IS NOT NULL
          AND NOT EXISTS(SELECT 1 FROM payments x WHERE x.assessment_id=fa.assessment_id AND x.status='paid' AND x.verified_at IS NOT NULL)
          AND NOT EXISTS(SELECT 1 FROM payments x WHERE x.assessment_id=fa.assessment_id AND x.status IN ('pending','processing'))
          AND NOT EXISTS(SELECT 1 FROM payments x WHERE x.assessment_id=fa.assessment_id AND x.provider='gcash' AND x.status='failed')
        ORDER BY fa.assessment_id LIMIT 1")->fetch();
    gcash56_check((bool)$assessment,'unpaid issued group assessment is available for synthetic test data');
    $groupBefore=group_payment_summary((int)$assessment['group_id'],(int)$assessment['group_assessment_id']);
    gcash56_check($groupBefore!==null&&$groupBefore['status']!=='Fully Paid','group starts with an unpaid student share');

    $suffix=bin2hex(random_bytes(6));
    foreach([['accounting','accounting'],['cashier','cashier']] as [$role,$label]){
        $login='phase56-'.$label.'-'.$suffix;
        query('INSERT INTO users(email,username,password_hash,role,is_active,auth_version,must_change_password) VALUES(?,?,?,?,1,1,0)',
            [$login.'@example.invalid',$login,password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT),$role]);
        $userId=(int)$pdo->lastInsertId();$users[]=$userId;
        query('INSERT INTO employees(user_id,employee_number,first_name,last_name,department_id) VALUES(?,?,?,?,?)',
            [$userId,'P56-'.$label.'-'.$suffix,'Phase56',ucfirst($label),$role==='cashier'?(int)$assessment['department_id']:null]);
        $employees[]=(int)$pdo->lastInsertId();
        if($role==='accounting')$accounting=['user_id'=>$userId,'auth_version'=>1,'role'=>'accounting'];
        else $cashier=['user_id'=>$userId,'auth_version'=>1,'role'=>'cashier'];
    }
    gcash56_session($sessions,$sessionAccounting,(int)$accounting['user_id'],1,$csrfAccounting);
    gcash56_session($sessions,$sessionCashier,(int)$cashier['user_id'],1,$csrfCashier);
    gcash56_session($sessions,$sessionStudent,(int)$assessment['student_user_id'],(int)$assessment['student_auth_version'],$csrfStudent);

    $receiptRoot=$uploadDir.'/gcash-receipts';$receiptRootCreated=!is_dir($receiptRoot);
    $receiptDir=$receiptRoot.'/phase56-test';$receiptDirCreated=!is_dir($receiptDir);
    if(!is_dir($receiptDir)&&!mkdir($receiptDir,0700,true)&&!is_dir($receiptDir))throw new RuntimeException('Could not create private test receipt directory.');
    $image=imagecreatetruecolor(400,400);imagefill($image,0,0,imagecolorallocate($image,255,255,255));
    imagestring($image,5,40,190,'SYNTHETIC GCash',imagecolorallocate($image,30,30,30));ob_start();imagepng($image);$receiptBytes=(string)ob_get_clean();imagedestroy($image);
    $relative='gcash-receipts/phase56-test/'.bin2hex(random_bytes(16)).'.png';$receiptPath=$uploadDir.'/'.$relative;
    if(file_put_contents($receiptPath,$receiptBytes)===false)throw new RuntimeException('Could not write synthetic receipt.');chmod($receiptPath,0600);$paths[]=$relative;
    $pendingReference=gcash56_reference();$rejectedReference=gcash56_reference();$amount=cents_decimal(money_cents((string)$assessment['amount']));
    foreach([['pending',$pendingReference,$relative,hash('sha256',$receiptBytes),null],['failed',$rejectedReference,null,null,'Synthetic rejection fixture'] ] as [$status,$reference,$receipt,$hash,$reason]){
        query("INSERT INTO payments(assessment_id,amount,currency,provider,provider_transaction_id,receipt_reference,receipt_path,receipt_sha256,idempotency_key,status,rejection_reason)
            VALUES(?,?,'PHP','gcash',?,?,?,?,?,?,?)",
            [(int)$assessment['assessment_id'],$amount,$reference,$reference,$receipt,$hash,'phase56-test-'.bin2hex(random_bytes(16)),$status,$reason]);
        $paymentIds[]=(int)$pdo->lastInsertId();
    }

    $probe=stream_socket_server('tcp://127.0.0.1:0',$probeError,$probeMessage);if(!$probe)throw new RuntimeException('Could not reserve local test port.');
    $port=(int)substr((string)stream_socket_get_name($probe,false),strrpos((string)stream_socket_get_name($probe,false),':')+1);fclose($probe);
    $env=getenv();$env['APP_URL']='http://127.0.0.1:'.$port;$env['SESSION_SECURE']='0';$env['PHP_CLI_SERVER_WORKERS']='4';
    $server=proc_open(['/usr/bin/setsid',PHP_BINARY,'-d','session.save_path='.$sessions,'-S','127.0.0.1:'.$port,'tools/dev_router.php'],
        [0=>['file','/dev/null','r'],1=>['file',$temp.'/server.log','w'],2=>['file',$temp.'/server.log','w']],$pipes,dirname(__DIR__),$env);
    if(!is_resource($server))throw new RuntimeException('Could not start Accounting test server.');$serverPid=(int)(proc_get_status($server)['pid']??0);
    $ready=false;for($i=0;$i<100;$i++){$socket=@fsockopen('127.0.0.1',$port,$errno,$errstr,.1);if($socket){fclose($socket);$ready=true;break;}usleep(50000);}
    gcash56_check($ready,'Accounting test server started');$base='http://127.0.0.1:'.$port;
    [$status,$html]=gcash56_get($base.'/accounting/accounting_payment.php',$sessionAccounting);
    $row=gcash56_row($html,$pendingReference);
    gcash56_check($status===200&&$row!==''&&str_contains($row,'Unpaid'),'Accounting shows UNPAID before Cashier approval');
    gcash56_check(str_contains($html,'Required amount')&&str_contains($html,'Confirmed paid'),'existing table labels required and confirmed payment amounts');
    gcash56_check(str_contains($row,'Cashier verification: Pending')&&str_contains($row,'Cashier verification: Rejected')&&!str_contains($row,'<span class="badge_paid">Paid</span>'),'pending and rejected submissions are not shown as paid');
    gcash56_check(str_contains($row,$rejectedReference)&&str_contains($row,'Synthetic rejection fixture'),'Accounting can read rejected GCash status without crediting it');
    gcash56_check(str_contains($row,'View uploaded receipt')&&str_contains($row,$pendingReference),'Accounting sees pending transaction reference and receipt link');
    gcash56_check(!str_contains($row,'Verify Payment')&&!str_contains($row,'Reject Payment'),'Accounting has no GCash verification or rejection action');

    cashier_decide_gcash_payment($cashier,$paymentIds[0],'verify','',true);
    [$status,$html]=gcash56_get($base.'/accounting/accounting_payment.php',$sessionAccounting);$row=gcash56_row($html,$pendingReference);
    gcash56_check($status===200&&$row!==''&&str_contains($row,'badge_paid">Paid'),'Cashier verification automatically changes Accounting row to PAID');
    gcash56_check(str_contains($row,'Confirmed amount')&&str_contains($row,'GCash')&&str_contains($row,$pendingReference),'Accounting shows confirmed amount, GCash method, and transaction reference');
    gcash56_check(str_contains($row,'Cashier verification: Verified')&&str_contains($row,'View uploaded receipt'),'Accounting shows Cashier verification and original receipt');
    gcash56_check((int)query("SELECT COUNT(*) FROM payments WHERE assessment_id=? AND status='paid' AND verified_at IS NOT NULL AND provider='gcash'",[(int)$assessment['assessment_id']])->fetchColumn()===1,'confirmed GCash payment is in the existing payment ledger');
    $groupAfter=group_payment_summary((int)$assessment['group_id'],(int)$assessment['group_assessment_id']);
    $allPaid=$groupAfter!==null&&count(array_filter($groupAfter['members'],static fn(array $member):bool=>(int)$member['outstanding_cents']>0))===0;
    gcash56_check($groupAfter!==null&&(($groupAfter['status']==='Fully Paid')===$allPaid),'group paid status matches all individual verified shares');

    [$status,$bytes,$type]=gcash56_get($base.'/accounting/gcash_receipt_view.php?payment_id='.$paymentIds[0],$sessionAccounting);
    gcash56_check($status===200&&str_contains($type,'image/png')&&$bytes===$receiptBytes,'Accounting can view the original private receipt');
    [$status]=gcash56_get($base.'/accounting/gcash_receipt_view.php?payment_id='.$paymentIds[0],$sessionStudent);
    gcash56_check($status===403,'student cannot access Accounting receipt route');
    [$status]=gcash56_get($base.'/accounting/gcash_receipt_view.php?payment_id='.$paymentIds[0],$sessionCashier);
    gcash56_check($status===403,'Cashier cannot use the Accounting receipt route');
    [$status]=gcash56_get($base.'/accounting/gcash_receipt_view.php?payment_id='.$paymentIds[0]);
    gcash56_check(in_array($status,[302,303],true),'anonymous receipt access redirects to employee login');
}finally{
    if($server){proc_terminate($server);if($serverPid>0&&function_exists('posix_kill'))@posix_kill(-$serverPid,15);usleep(150000);proc_close($server);}
    if($paymentIds){$marks=implode(',',array_fill(0,count($paymentIds),'?'));query("DELETE FROM audit_logs WHERE action IN ('gcash_payment_verified','gcash_payment_rejected') AND entity_id IN ({$marks})",$paymentIds);query("DELETE FROM payments WHERE payment_id IN ({$marks})",$paymentIds);}
    foreach($employees as $id)query('DELETE FROM employees WHERE employee_id=?',[$id]);
    foreach($users as $id){query('DELETE FROM audit_logs WHERE actor_user_id=?',[$id]);query('DELETE FROM users WHERE user_id=?',[$id]);}
    foreach($paths as $relative){$file=$uploadDir.'/'.$relative;if(is_file($file))@unlink($file);}
    if($receiptDirCreated&&is_dir($receiptDir)&&count(glob($receiptDir.'/*')?:[])===0)@rmdir($receiptDir);
    if($receiptRootCreated&&is_dir($receiptRoot)&&count(glob($receiptRoot.'/*')?:[])===0)@rmdir($receiptRoot);
    foreach(glob($sessions.'/*')?:[] as $file)if(is_file($file))@unlink($file);if(is_dir($sessions))@rmdir($sessions);
    foreach(glob($temp.'/*')?:[] as $file)if(is_file($file))@unlink($file);if(is_dir($temp))@rmdir($temp);
}
if($paymentIds){$marks=implode(',',array_fill(0,count($paymentIds),'?'));gcash56_check((int)query("SELECT COUNT(*) FROM payments WHERE payment_id IN ({$marks})",$paymentIds)->fetchColumn()===0,'synthetic payment rows removed');gcash56_check((int)query("SELECT COUNT(*) FROM audit_logs WHERE action IN ('gcash_payment_verified','gcash_payment_rejected') AND entity_id IN ({$marks})",$paymentIds)->fetchColumn()===0,'synthetic audit entries removed');}
if($employees){$marks=implode(',',array_fill(0,count($employees),'?'));gcash56_check((int)query("SELECT COUNT(*) FROM employees WHERE employee_id IN ({$marks})",$employees)->fetchColumn()===0,'synthetic employee profiles removed');}
if($users){$marks=implode(',',array_fill(0,count($users),'?'));gcash56_check((int)query("SELECT COUNT(*) FROM users WHERE user_id IN ({$marks})",$users)->fetchColumn()===0,'synthetic accounts removed');}
gcash56_check(count(array_filter($paths,static fn(string $path):bool=>is_file($uploadDir.'/'.$path)))===0,'synthetic receipt removed');
gcash56_check(!is_dir($temp),'temporary test files and sessions removed');
