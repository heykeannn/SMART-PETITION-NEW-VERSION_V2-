<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/paos.php';
if(env('DB_DATABASE')!=='evsu_dynamic_approval_20261203')throw new RuntimeException('Isolated dynamic approval database required.');
set_exception_handler(static function(Throwable $e):void{fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);});
$work=trim(file_get_contents('/tmp/evsu-dynamic-approval-path'));
if(($argv[1]??'')==='seed'){
    query("INSERT INTO programs(program_id,department_id,program_code,program_name) VALUES(9,9,'DYN-OTHER','Synthetic Other Program')");
    query("INSERT INTO semesters(semester_id,academic_year,semester,is_active,petition_open_at,petition_close_at) VALUES(2,'2027-2028','1st Semester',1,'2026-01-01','2028-12-31')");
    foreach([[40,'faculty'],[41,'department_head']] as [$id,$role]){
        query('INSERT INTO users(user_id,email,username,password_hash,role,is_active) VALUES(?,?,?,?,?,1)',[$id,'dynamic'.$id.'@example.test','dynamic_'.$role,password_hash('DynamicSynthetic!20261203',PASSWORD_DEFAULT),$role]);
        query("INSERT INTO employees(employee_id,user_id,employee_number,first_name,last_name,department_id) VALUES(?,?,?,'Dynamic',?,9)",[$id,$id,'DYN-'.$id,$role]);
    }
    query("INSERT INTO faculty_profiles(faculty_id,academic_rank,hourly_rate,external_load_count) VALUES(40,'Instructor I',620,0)");
    query("INSERT INTO subjects(subject_id,subject_code,subject_name,units,department_id) VALUES(110,'DYN-110','Synthetic Dynamic Subject',3,9)");
    query('INSERT INTO subject_programs(subject_id,program_id) VALUES(110,9)');
    query("INSERT INTO program_subject_identities(program_subject_identity_id,program_id,subject_id,subject_code,subject_title,academic_units,lecture_hours,laboratory_hours) VALUES(110,9,110,'DYN-110','Synthetic Dynamic Subject',3,3,0)");
    query('INSERT INTO program_subject_identity_offerings(program_subject_identity_id,semester_id,accepts_petitions,is_regular_offered,min_petitioners) VALUES(110,2,1,0,1)');
    foreach([[200,1,1],[202,9,2]] as [$id,$program,$term]){
        query("INSERT INTO users(user_id,email,username,role,is_active) VALUES(?,?,?,'student',1)",[$id,'dynamic'.$id.'@example.test','dynamic_student'.$id]);
        query("INSERT INTO students(student_id,user_id,student_number,first_name,last_name,program_id,year_level) VALUES(?,?,?,'Dynamic','Petitioner',?,1)",[$id,$id,'DYN-'.$id,$program]);
        query("INSERT INTO student_term_enrollments(student_id,semester_id,verified_at,status) VALUES(?,?,UTC_TIMESTAMP(),'enrolled')",[$id,$term]);
    }
    echo 'Synthetic programs, subjects, term, instructors and enrolled students prepared. No approval/payment records fabricated.'.PHP_EOL;
}elseif(($argv[1]??'')==='attach'){
    $prepared=json_decode(file_get_contents($work.'/prepare-results.json'),true,512,JSON_THROW_ON_ERROR);
    foreach([[$prepared['groups'][0],200],[$prepared['groups'][1],202]] as [$groupId,$studentId]){
        $g=query('SELECT g.*,s.subject_code,s.subject_name FROM petition_groups g JOIN subjects s USING(subject_id) WHERE group_id=?',[$groupId])->fetch();
        if(!$g || $g['status']!=='pending' || !query("SELECT 1 FROM audit_logs WHERE action='petition_batch_created' AND entity_id=?",[$groupId])->fetchColumn())throw new RuntimeException('Authenticated Super Admin-created empty batch required.');
        $pdf=new TCPDF();$pdf->setPrintHeader(false);$pdf->setPrintFooter(false);$pdf->AddPage();$pdf->SetFont('helvetica','',14);
        $pdf->MultiCell(0,12,"SYNTHETIC GRADE RECORD — TEST ONLY\nStudent DYN-{$studentId}\n{$g['subject_code']} — {$g['subject_name']}\nFinal grade: 5.0\nOriginal evidence awaits Department Head review.");
        $key=bin2hex(random_bytes(24)).'.pdf';$file=upload_directory().'/'.$key;$pdf->Output($file,'F');
        query("INSERT INTO petitions(reference_no,group_id,student_id,subject_id,program_subject_identity_id,semester_id,declared_grade,reason,status) VALUES(?,?,?,?,?,?,5,'Synthetic routing fixture','pending')",['DYN-P-'.bin2hex(random_bytes(6)),$groupId,$studentId,$g['subject_id'],$g['program_subject_identity_id'],$g['semester_id']]);
        $petition=(int)db()->lastInsertId();query('INSERT INTO petition_group_members(group_id,student_id,petition_id) VALUES(?,?,?)',[$groupId,$studentId,$petition]);
        query("INSERT INTO petition_documents(petition_id,storage_key,original_filename,mime_type,file_size,sha256) VALUES(?,?,'synthetic-grade.pdf','application/pdf',?,?)",[$petition,$key,filesize($file),hash_file('sha256',$file)]);
        audit('synthetic_pending_petition_fixture',null,$groupId);
    }
    echo 'Two pending petition fixtures attached after stakeholder creation; target documents remain pending real verification services.'.PHP_EOL;
}elseif(($argv[1]??'')==='verify'){
    $r=json_decode(file_get_contents($work.'/prepare-results.json'),true);[$complete,$other]=$r['groups'];$checks=[];
    $check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException($label);$checks[]=$label;echo 'PASS: '.$label.PHP_EOL;};
    db()->exec('START TRANSACTION READ ONLY');
    $check(approved_workflow_prefix($complete,5) && current_workflow_step($complete)===6,'New batch completes five sequential committed approvals');
    $doc=paos_document($complete);$versions=paos_versions((int)$doc['paos_id']);
    $check((int)$doc['current_version']===6 && $doc['status']==='finalized' && count($versions)===6,'New batch retains one control number and PAOS V1–V6');
    foreach($versions as $v){
        $check(hash_equals($v['sha256'],hash_file('sha256',paos_version_file($v))),'New PAOS V'.$v['version_no'].' PDF hash valid');
        if($v['approval_id']){
            $a=query('SELECT a.*,u.user_id,CONCAT(e.first_name,\' \',e.last_name) AS name FROM petition_approvals a JOIN employees e ON e.employee_id=a.approver_id JOIN users u USING(user_id) WHERE approval_id=?',[$v['approval_id']])->fetch();
            $snapshot=json_decode($v['data_snapshot'],true);
            $check((int)$v['actor_user_id']===(int)$a['user_id'] && $snapshot['signatories'][$a['approval_role']]===$a['name'],'PAOS V'.$v['version_no'].' records actual approving employee');
        }
    }
    $check((int)$doc['paos_id']!==(int)paos_document(101)['paos_id'] && $doc['control_no']!==paos_document(101)['control_no'],'Same-subject batches have independent PAOS documents/control numbers');
    $check(query("SELECT CONCAT_WS(':',subject_id,semester_id,program_subject_identity_id) FROM petition_groups WHERE group_id=?",[$complete])->fetchColumn()===query("SELECT CONCAT_WS(':',subject_id,semester_id,program_subject_identity_id) FROM petition_groups WHERE group_id=101")->fetchColumn(),'New batch shares exact subject and term with independent existing batch');
    $check(current_workflow_step(101)===3 && group_fully_paid(101),'Simultaneous existing pending batch remains independent');
    $check(query('SELECT status FROM petition_groups WHERE group_id=?',[$other])->fetchColumn()==='rejected','Authorized rejection affects only its separate batch');
    foreach(query('SELECT * FROM evsu_director_profile_20261203.paos_document_versions')->fetchAll() as $v)if(query('SELECT * FROM paos_document_versions WHERE paos_version_id=?',[$v['paos_version_id']])->fetch()!==$v || !hash_equals($v['sha256'],hash_file('sha256',paos_version_file($v))))throw new RuntimeException('Historical PAOS changed');
    $check(true,'All pre-existing PAOS rows, snapshots, signatories and PDFs unchanged');
    foreach(['group_assessments'=>'group_assessment_id','fee_assessments'=>'assessment_id','payments'=>'payment_id','petition_approvals'=>'approval_id'] as $table=>$key){
        foreach(query("SELECT * FROM evsu_director_profile_20261203.{$table}")->fetchAll() as $old)if(query("SELECT * FROM {$table} WHERE {$key}=?",[$old[$key]])->fetch()!==$old)throw new RuntimeException('Historical '.$table.' changed');
        $check(true,'Historical '.$table.' unchanged');
    }
    $created=(int)query("SELECT MIN(audit_id) FROM audit_logs WHERE action='phase3_user_saved' AND entity_id=(SELECT user_id FROM users WHERE username='dynamic_director')")->fetchColumn();
    $batch=(int)query("SELECT MIN(audit_id) FROM audit_logs WHERE action='petition_batch_created' AND entity_id=?",[$complete])->fetchColumn();
    $check($created>0 && $batch>$created,'New petition batch created after stakeholder account through authenticated services');
    $check((int)query("SELECT COUNT(*) FROM petition_approvals WHERE group_id=?",[$complete])->fetchColumn()===5,'Duplicate and premature attempts add no extra stages');
    $director=query("SELECT * FROM users WHERE username='dynamic_director'")->fetch();
    $check(query('SELECT department_id FROM employees WHERE user_id=?',[$director['user_id']])->fetchColumn()===null,'New Director has persisted NULL department');
    $check(!executive_group_visibility(array_replace($director,['is_active'=>0]),101)['can_view'],'Inactive stakeholder cannot obtain executive access');
    $check(!executive_group_visibility(array_replace($director,['role'=>'department_head']),101)['can_view'],'Department Head cannot use executive scope');
    $check(!query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='synthetic_scope_probe'")->fetchColumn(),'Synthetic scope probe schema fully removed');
    db()->rollBack();file_put_contents($work.'/database-results.json',json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_PRETTY_PRINT));
}else throw new RuntimeException('Choose seed, attach or verify.');
