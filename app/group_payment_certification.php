<?php
declare(strict_types=1);
require_once __DIR__.'/group_payments.php';

function gpc_schema_ready(): bool {
    static $ready=null;
    if($ready===null){
        $required=['group_payment_certification_sequences','group_payment_certifications','group_payment_certification_members','group_payment_certification_events'];
        $rows=query("SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
        $ready=count(array_intersect($required,$rows))===count($required)
            &&(bool)query('SELECT 1 FROM schema_versions WHERE version=43')->fetchColumn()
            &&(bool)query('SELECT 1 FROM schema_versions WHERE version=44')->fetchColumn()
            &&(bool)query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='group_payment_certifications' AND column_name='document_sha256'")->fetchColumn();
    }
    return $ready;
}
function gpc_require_schema(): void {
    if(env('GPC_ACCOUNTING_APPROVAL_REQUIRED','0')!=='1')throw new DomainException('Group Payment Certification is unavailable in this runtime.');
    if(!gpc_schema_ready())throw new DomainException('Group Payment Certification requires the version 43 and 44 database migrations in this isolated staging environment.');
}

/** Cashiers are school-wide; Accounting retains its existing department scope. */
function gpc_actor_can_access_group(array $user,int $groupId): bool {
    if(!in_array((string)($user['role']??''),['cashier','accounting'],true)||$groupId<1)return false;
    if($user['role']==='cashier')return true;
    $employee=profile($user);$department=$employee['department_id']??null;
    if($department===null)return true;
    $groupDepartment=query('SELECT s.department_id FROM petition_groups g JOIN subjects s ON s.subject_id=g.subject_id WHERE g.group_id=?',[$groupId])->fetchColumn();
    return $groupDepartment!==false&&(int)$groupDepartment===(int)$department;
}

/** Returns locked, exact-centavo evidence or explicit reasons certification is unavailable. */
function gpc_current_evidence(int $groupAssessmentId,bool $lock=false): array {
    $suffix=$lock?' FOR UPDATE':'';
    $assessment=query("SELECT ga.group_assessment_id,ga.group_id,ga.total_amount,ga.student_count,ga.status,
            g.reference_no,g.status AS group_status,g.subject_id,s.department_id,s.subject_code,s.subject_name,
            CONCAT(e.first_name,' ',e.last_name) AS instructor
        FROM group_assessments ga JOIN petition_groups g ON g.group_id=ga.group_id
        JOIN subjects s ON s.subject_id=g.subject_id LEFT JOIN faculty_profiles f ON f.faculty_id=ga.faculty_id
        LEFT JOIN employees e ON e.employee_id=f.faculty_id WHERE ga.group_assessment_id=?{$suffix}",[$groupAssessmentId])->fetch();
    if(!$assessment)return ['eligible'=>false,'reasons'=>['Published assessment was not found.']];
    $reasons=[];
    if($assessment['status']!=='issued')$reasons[]='The group assessment is not published.';
    if(in_array($assessment['group_status'],['cancelled','rejected'],true))$reasons[]='The petition group is cancelled or otherwise ineligible.';
    if(!query("SELECT 1 FROM group_assessment_workflow_events WHERE group_assessment_id=? AND event_type='published' ORDER BY event_id DESC LIMIT 1",[$groupAssessmentId])->fetchColumn())$reasons[]='No Cashier publication event is recorded.';
    $members=query("SELECT fa.assessment_id,fa.petition_id,fa.amount,fa.currency,fa.status AS fee_status,p.student_id
        FROM fee_assessments fa JOIN petitions p ON p.petition_id=fa.petition_id
        WHERE fa.group_assessment_id=? ORDER BY fa.assessment_id".($lock?' FOR UPDATE':''),[$groupAssessmentId])->fetchAll();
    if(!$members||count($members)!==(int)$assessment['student_count'])$reasons[]='The published eligible-member snapshot is incomplete.';
    $total=money_cents((string)$assessment['total_amount']);$obligations=0;$verified=0;$evidence=[];
    foreach($members as $member){
        $due=money_cents((string)$member['amount']);$obligations+=$due;
        if($member['fee_status']!=='issued'||$member['currency']!=='PHP'||$due<1)$reasons[]='An eligible member has no valid issued PHP assessment.';
        $payments=query("SELECT payment_id,amount,currency,provider,provider_transaction_id,status,verified_at,receipt_reference
            FROM payments WHERE assessment_id=? ORDER BY payment_id".($lock?' FOR UPDATE':''),[(int)$member['assessment_id']])->fetchAll();
        $paid=0;$verifiedRows=[];
        foreach($payments as $payment){
            if($payment['status']==='refunded')$reasons[]='A refund discrepancy requires reconciliation.';
            if(in_array($payment['status'],['pending','processing'],true))$reasons[]='An unresolved payment attempt requires reconciliation.';
            if($payment['status']==='paid'){
                if($payment['verified_at']===null||$payment['currency']!=='PHP'){$reasons[]='An unverified or non-PHP payment is present.';continue;}
                $cents=money_cents((string)$payment['amount']);$paid+=$cents;$verified+=$cents;
                $verifiedRows[]=['payment_id'=>(int)$payment['payment_id'],'amount_cents'=>$cents,'currency'=>$payment['currency'],'provider'=>$payment['provider'],'provider_transaction_id'=>$payment['provider_transaction_id'],'verified_at'=>$payment['verified_at']];
            }
        }
        if($paid>$due)$reasons[]='Collected payments exceed this member’s obligation.';
        if($paid!==$due)$reasons[]='Every eligible petitioner must be fully paid with verified payments.';
        $evidence[]=['assessment_id'=>(int)$member['assessment_id'],'petition_id'=>(int)$member['petition_id'],'student_id'=>(int)$member['student_id'],'obligation_cents'=>$due,'verified_paid_cents'=>$paid,'payments'=>$verifiedRows];
    }
    if($obligations!==$total)$reasons[]='Individual issued obligations do not equal the published group total.';
    if($verified!==$total)$reasons[]='Total verified collections do not equal the published assessment.';
    $canonical=json_encode(['group_assessment_id'=>$groupAssessmentId,'group_id'=>(int)$assessment['group_id'],'total_cents'=>$total,'members'=>$evidence],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    return ['eligible'=>!$reasons,'reasons'=>array_values(array_unique($reasons)),'assessment'=>$assessment,'members'=>$evidence,'total_cents'=>$total,'verified_cents'=>$verified,'outstanding_cents'=>max(0,$total-$verified),'snapshot_sha256'=>hash('sha256',$canonical)];
}
function gpc_current_for_assessment(int $groupAssessmentId): ?array {
    gpc_require_schema();
    return query("SELECT c.*,CONCAT(e.first_name,' ',e.last_name) AS cashier_name
        FROM group_payment_certifications c JOIN employees e ON e.employee_id=c.certified_by_employee_id
        WHERE c.group_assessment_id=? AND c.validity_status='valid' ORDER BY c.certification_id DESC LIMIT 1",[$groupAssessmentId])->fetch()?:null;
}

function gpc_document_directory(bool $create=true): string {
    if(!function_exists('upload_directory'))require_once __DIR__.'/petitions.php';
    $base=upload_directory($create);
    $directory=$base.'/gpc';
    if(is_link($directory))throw new RuntimeException('Private certification storage cannot be a symbolic link.');
    if(!is_dir($directory)&&$create&&!mkdir($directory,0700,true))throw new RuntimeException('Private certification storage could not be created.');
    if(!is_dir($directory))throw new RuntimeException('Private certification storage is unavailable.');
    chmod($directory,0700);
    $resolved=realpath($directory);$resolvedBase=realpath($base);
    if(!$resolved||!$resolvedBase||!str_starts_with($resolved.'/',rtrim($resolvedBase,'/').'/'))throw new RuntimeException('Certification storage escaped the configured private root.');
    return $resolved;
}

/** Render a certification document once from the certification/member snapshot, excluding mutable Accounting review state. */
function gpc_render_document_bytes(array $cert,array $members,bool $simulated): string {
    require_once dirname(__DIR__).'/vendor/tcpdf/tcpdf.php';
    $pdf=new TCPDF('P','mm','A4',true,'UTF-8',false);$pdf->SetCreator('EVSU Petition System');$pdf->SetTitle('Group Payment Certification '.$cert['certification_reference']);$pdf->SetPrintHeader(false);$pdf->SetPrintFooter(false);$pdf->SetMargins(17,17,17);$pdf->AddPage();$pdf->SetFont('dejavusans','B',17);$pdf->SetTextColor(128,0,32);$pdf->Cell(0,10,'EVSU GROUP PAYMENT CERTIFICATION',0,1,'C');$pdf->SetTextColor(35,35,35);
    $notice=$simulated?'TEST / SIMULATED — NO FUNDS TRANSFERRED':'SYSTEM-GENERATED FINANCIAL CERTIFICATION — NOT AN OFFICIAL UNIVERSITY RECEIPT';
    $html='<div style="border:1px solid #800020;padding:9px;text-align:center;color:#800020;font-weight:bold">'.e($notice).'</div><br><table cellpadding="6" border="1">';
    $data=['Certification reference'=>$cert['certification_reference'],'Petition group'=>$cert['reference_no'],'Subject'=>$cert['subject_code'].' — '.$cert['subject_name'],'Instructor'=>$cert['instructor']?:'—','Eligible petitioners'=>$cert['eligible_count'],'Certified assessment'=>'PHP '.number_format((int)$cert['total_assessment_cents']/100,2,'.',','),'Verified collections'=>'PHP '.number_format((int)$cert['verified_payments_cents']/100,2,'.',','),'Outstanding balance'=>'PHP 0.00','Certification state at issuance'=>'VALID','Snapshot SHA-256'=>$cert['snapshot_sha256'],'Certifying Cashier'=>$cert['cashier_name'],'Certified at'=>app_display_datetime((string)$cert['certified_at'])];
    foreach($data as $label=>$value)$html.='<tr><td width="38%"><b>'.e($label).'</b></td><td>'.e((string)$value).'</td></tr>';
    $html.='</table><h3>Immutable eligible-member evidence</h3><table cellpadding="5" border="1"><thead><tr><th>Student Reference</th><th>Student</th><th>Obligation</th><th>Verified Paid</th></tr></thead><tbody>';
    foreach($members as $member)$html.='<tr><td>'.e($member['student_number']).'</td><td>'.e($member['student_name']).'</td><td>PHP '.number_format((int)$member['obligation_cents']/100,2,'.',',').'</td><td>PHP '.number_format((int)$member['verified_paid_cents']/100,2,'.',',').'</td></tr>';
    $html.='</tbody></table><p>This certification is not Accounting approval, an official university receipt, or a PAOS document. It has no handwritten or digital signature. Current Accounting review status is shown separately in the authenticated system.</p>';
    $pdf->writeHTML($html,true,false,true,false,'');$bytes=$pdf->Output('','S');
    if(!is_string($bytes)||!str_starts_with($bytes,'%PDF-'))throw new RuntimeException('Certification PDF rendering failed integrity validation.');
    return $bytes;
}

/** Store the immutable PDF using atomic replacement within private UPLOAD_DIR/gpc. */
function gpc_store_document(string $bytes): array {
    $directory=gpc_document_directory();$key=bin2hex(random_bytes(24)).'.pdf';$temp=$directory.'/.'.bin2hex(random_bytes(16)).'.tmp';$target=$directory.'/'.$key;
    if(file_put_contents($temp,$bytes,LOCK_EX)!==strlen($bytes)){if(is_file($temp))unlink($temp);throw new RuntimeException('Certification PDF could not be stored.');}
    chmod($temp,0600);$hash=hash_file('sha256',$temp);
    if(!$hash||!hash_equals(hash('sha256',$bytes),$hash)||!rename($temp,$target)){if(is_file($temp))unlink($temp);throw new RuntimeException('Certification PDF storage integrity check failed.');}
    chmod($target,0600);
    return ['path'=>$target,'key'=>$key,'sha256'=>$hash];
}

/** Resolve a stored immutable PDF and reject missing or modified content. */
function gpc_verified_document_path(array $cert): string {
    $key=(string)($cert['document_storage_key']??'');$expected=(string)($cert['document_sha256']??'');
    if(!preg_match('/^[a-f0-9]{48}\.pdf$/D',$key)||!preg_match('/^[a-f0-9]{64}$/D',$expected))throw new DomainException('Certification document integrity metadata is unavailable.');
    $path=gpc_document_directory(false).'/'.$key;
    if(!is_file($path)||is_link($path))throw new DomainException('Certification document is unavailable or failed integrity verification.');
    $actual=hash_file('sha256',$path);
    if(!$actual||!hash_equals($expected,$actual)||file_get_contents($path,false,null,0,5)!=='%PDF-')throw new DomainException('Certification document failed SHA-256 integrity verification.');
    return $path;
}
function gpc_certification_for_group(int $groupId): ?array {
    gpc_require_schema();
    return query("SELECT c.*,ga.total_amount,g.reference_no,CONCAT(e.first_name,' ',e.last_name) AS cashier_name
        FROM group_payment_certifications c JOIN group_assessments ga ON ga.group_assessment_id=c.group_assessment_id
        JOIN petition_groups g ON g.group_id=c.group_id JOIN employees e ON e.employee_id=c.certified_by_employee_id
        WHERE c.group_id=? ORDER BY c.certification_id DESC LIMIT 1",[$groupId])->fetch()?:null;
}
function gpc_certify(int $groupAssessmentId,bool $confirmed): array {
    gpc_require_schema();
    [$actor,$employee]=workflow_actor('cashier');
    if(!$confirmed)throw new DomainException('Explicit Cashier confirmation is required.');
    $pdo=db();$pdo->beginTransaction();$storedDocument=null;
    try{
        $ev=gpc_current_evidence($groupAssessmentId,true);
        if(!$ev['eligible'])throw new DomainException(implode(' ',$ev['reasons']));
        if(!gpc_actor_can_access_group($actor,(int)$ev['assessment']['group_id']))throw new DomainException('This assessment is outside your authorized department scope.');
        require_once __DIR__.'/cashier_preview.php';
        $visible=false;
        foreach(cashier_preview_groups() as $candidate){
            if((int)$candidate['group_id']!==(int)$ev['assessment']['group_id']||$candidate['status']!=='PUBLISHED')continue;
            $published=cashier_preview_assessment((int)$candidate['group_id']);
            if($published&&(int)$published['group_assessment_id']===$groupAssessmentId&&$published['status']==='issued'){$visible=true;break;}
        }
        if(!$visible)throw new DomainException('This assessment is outside the Cashier published-assessment authorization scope.');
        $existing=query("SELECT certification_id,certification_reference,snapshot_sha256,total_assessment_cents,verified_payments_cents FROM group_payment_certifications WHERE group_assessment_id=? AND validity_status='valid' FOR UPDATE",[$groupAssessmentId])->fetch();
        if($existing){
            if(hash_equals((string)$existing['snapshot_sha256'],(string)$ev['snapshot_sha256'])
                &&(int)$existing['total_assessment_cents']===$ev['total_cents']
                &&(int)$existing['verified_payments_cents']===$ev['verified_cents']){
                $pdo->commit();
                return ['certification_id'=>(int)$existing['certification_id'],'reference'=>(string)$existing['certification_reference'],'evidence'=>$ev,'notification_count'=>0,'reused'=>true];
            }
            throw new DomainException('This assessment has a valid certification with different payment evidence. Reconcile it before retrying.');
        }
        $year=(int)gmdate('Y');
        query('INSERT IGNORE INTO group_payment_certification_sequences(sequence_year,next_number) VALUES(?,1)',[$year]);
        $sequence=query('SELECT next_number FROM group_payment_certification_sequences WHERE sequence_year=? FOR UPDATE',[$year])->fetchColumn();
        $reference='EVSU-GPC-'.$year.'-'.str_pad((string)$sequence,6,'0',STR_PAD_LEFT);
        query('UPDATE group_payment_certification_sequences SET next_number=next_number+1 WHERE sequence_year=?',[$year]);
        query("INSERT INTO group_payment_certifications (certification_reference,group_id,group_assessment_id,snapshot_sha256,eligible_count,total_assessment_cents,verified_payments_cents,certified_by_employee_id,certified_at)
            VALUES (?,?,?,?,?,?,?,?,UTC_TIMESTAMP())",[$reference,(int)$ev['assessment']['group_id'],$groupAssessmentId,$ev['snapshot_sha256'],count($ev['members']),$ev['total_cents'],$ev['verified_cents'],(int)$employee['employee_id']]);
        $id=(int)$pdo->lastInsertId();
        foreach($ev['members'] as $member)query('INSERT INTO group_payment_certification_members (certification_id,assessment_id,petition_id,student_id,obligation_cents,verified_paid_cents,payment_evidence_json) VALUES (?,?,?,?,?,?,?)',[$id,$member['assessment_id'],$member['petition_id'],$member['student_id'],$member['obligation_cents'],$member['verified_paid_cents'],json_encode($member['payments'],JSON_THROW_ON_ERROR)]);
        $documentCert=query("SELECT c.*,g.reference_no,s.subject_code,s.subject_name,CONCAT(e.first_name,' ',e.last_name) AS instructor,CONCAT(ce.first_name,' ',ce.last_name) AS cashier_name FROM group_payment_certifications c JOIN petition_groups g ON g.group_id=c.group_id JOIN subjects s ON s.subject_id=g.subject_id LEFT JOIN faculty_profiles f ON f.faculty_id=(SELECT faculty_id FROM group_assessments WHERE group_assessment_id=c.group_assessment_id) LEFT JOIN employees e ON e.employee_id=f.faculty_id JOIN employees ce ON ce.employee_id=c.certified_by_employee_id WHERE c.certification_id=?",[$id])->fetch();
        $documentMembers=query("SELECT m.*,st.student_number,CONCAT(st.first_name,' ',st.last_name) AS student_name FROM group_payment_certification_members m JOIN students st ON st.student_id=m.student_id WHERE m.certification_id=? ORDER BY m.assessment_id",[$id])->fetchAll();
        $simulated=false;foreach($ev['members'] as $member)foreach($member['payments'] as $payment)if(in_array($payment['provider']??'', ['evsu_mock_test','paymongo_test','maya_sandbox'],true))$simulated=true;
        $storedDocument=gpc_store_document(gpc_render_document_bytes($documentCert,$documentMembers,$simulated));
        query('UPDATE group_payment_certifications SET document_storage_key=?,document_sha256=? WHERE certification_id=?',[$storedDocument['key'],$storedDocument['sha256'],$id]);
        query("INSERT INTO group_payment_certification_events(certification_id,event_type,actor_user_id,event_key,details_json,created_at) VALUES(?,'certified',?,?,?,UTC_TIMESTAMP())",[$id,(int)$actor['user_id'],'gpc:certified:'.$id,json_encode(['snapshot_sha256'=>$ev['snapshot_sha256'],'eligible_count'=>count($ev['members']),'total_cents'=>$ev['total_cents']],JSON_THROW_ON_ERROR)]);
        $recipients=query("SELECT u.user_id FROM users u JOIN employees e ON e.user_id=u.user_id
            WHERE u.role='accounting' AND u.is_active=1 AND (e.department_id IS NULL OR e.department_id=?)",[(int)$ev['assessment']['department_id']])->fetchAll(PDO::FETCH_COLUMN);
        foreach($recipients as $userId){
            query("INSERT INTO notifications(user_id,notification_type,title,message,group_id,event_key) VALUES(?,'group_payment_certification','Group payment certified',?,?,?) ON DUPLICATE KEY UPDATE notification_id=notification_id",[(int)$userId,'Cashier certified '.$ev['assessment']['reference_no'].' as fully paid. Certification '.$reference.'.',(int)$ev['assessment']['group_id'],'gpc:accounting:'.$id]);
            query("INSERT IGNORE INTO group_payment_certification_events(certification_id,event_type,actor_user_id,event_key,details_json,created_at) VALUES(?,'accounting_notification',?,?,?,UTC_TIMESTAMP())",[$id,(int)$actor['user_id'],'gpc:notified:'.$id.':'.(int)$userId,json_encode(['recipient_user_id'=>(int)$userId],JSON_THROW_ON_ERROR)]);
        }
        audit('group_payment_certified',(int)$actor['user_id'],$id,json_encode(['reference'=>$reference,'group_id'=>(int)$ev['assessment']['group_id']],JSON_THROW_ON_ERROR));
        $pdo->commit();
        return ['certification_id'=>$id,'reference'=>$reference,'evidence'=>$ev,'notification_count'=>count($recipients)];
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();if($storedDocument&&is_file($storedDocument['path']))unlink($storedDocument['path']);if($e instanceof PDOException&&$e->getCode()==='23000')throw new DomainException('This assessment snapshot was concurrently certified or its reference conflicted. Refresh before retrying.');throw $e;}
}

/** Called inside the existing manual Accounting approval transaction. */
function gpc_accounting_gate(int $groupId): array {
    gpc_require_schema();
    $cert=gpc_certification_for_group($groupId);
    if(!$cert)return ['allowed'=>false,'stale'=>false,'reason'=>'A valid Cashier Group Payment Certification is required before Accounting approval.'];
    if($cert['validity_status']!=='valid')return ['allowed'=>false,'stale'=>false,'reason'=>'The Group Payment Certification is invalidated; reconciliation and a new valid certification are required.'];
    $ev=gpc_current_evidence((int)$cert['group_assessment_id'],true);
    if(!$ev['eligible']||!hash_equals((string)$cert['snapshot_sha256'],(string)($ev['snapshot_sha256']??''))
        ||(int)$cert['total_assessment_cents']!==($ev['total_cents']??-1)||(int)$cert['verified_payments_cents']!==($ev['verified_cents']??-1)){
        $reason='Certified assessment or payment evidence changed; reconcile and obtain a new certification.';
        query("UPDATE group_payment_certifications SET validity_status='invalidated',invalidation_reason=? WHERE certification_id=? AND validity_status='valid'",[$reason,(int)$cert['certification_id']]);
        query("INSERT IGNORE INTO group_payment_certification_events(certification_id,event_type,event_key,details_json,created_at) VALUES(?,'invalidated',?,?,UTC_TIMESTAMP())",[(int)$cert['certification_id'],'gpc:invalidated:'.(int)$cert['certification_id'],json_encode(['reason'=>$reason],JSON_THROW_ON_ERROR)]);
        return ['allowed'=>false,'stale'=>true,'reason'=>$reason];
    }
    if((int)$cert['group_assessment_id']!==(int)query("SELECT group_assessment_id FROM group_assessments WHERE group_id=? AND status='issued' FOR UPDATE",[$groupId])->fetchColumn())return ['allowed'=>false,'stale'=>false,'reason'=>'Certification does not match the currently published assessment.'];
    return ['allowed'=>true,'stale'=>false,'reason'=>'','certification'=>$cert];
}
function gpc_mark_accounting_approved(int $certificationId,int $userId,int $groupId): void {
    query("INSERT IGNORE INTO group_payment_certification_events(certification_id,event_type,actor_user_id,event_key,details_json,created_at) VALUES(?,'accounting_approved',?,?,?,UTC_TIMESTAMP())",[$certificationId,$userId,'gpc:accounting-approved:'.$certificationId,json_encode(['group_id'=>$groupId],JSON_THROW_ON_ERROR)]);
}
