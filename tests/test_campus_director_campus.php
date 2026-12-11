<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require_once dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/paos.php';
if (env('DB_DATABASE') !== 'evsu_director_campus_20261203') throw new RuntimeException('Isolated campus test database required.');
set_exception_handler(static function(Throwable $e): void {fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);});
$checks=[];
function campus_check(bool $ok,string $label): void {global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;echo 'PASS: '.$label.PHP_EOL;}
db()->exec('START TRANSACTION READ ONLY');
foreach(['campus_new','campus_forged','outside_director'] as $username){
    $account=query('SELECT u.role,u.is_active,e.department_id FROM users u JOIN employees e USING(user_id) WHERE username=?',[$username])->fetch();
    campus_check($account && $account['role']==='campus_director' && (int)$account['is_active']===1 && $account['department_id']===null,'NULL department persisted for '.$username);
}
$old=query("SELECT u.*,e.employee_number,e.first_name,e.last_name FROM evsu_director_profile_20261203.users u JOIN evsu_director_profile_20261203.employees e USING(user_id) WHERE username='outside_director'")->fetch();
$edited=query("SELECT u.*,e.employee_number,e.first_name,e.last_name FROM users u JOIN employees e USING(user_id) WHERE username='outside_director'")->fetch();
foreach(['password_hash','role','is_active','must_change_password','email','username','employee_number','first_name','last_name'] as $field)campus_check($edited[$field]===$old[$field],'Account edit preserves '.$field);
campus_check((int)$edited['auth_version']===(int)$old['auth_version']+1,'Account edit increments auth_version for reauthentication');
campus_check(!query("SELECT 1 FROM users WHERE username='dh_denied'")->fetchColumn(),'Rejected Department Head creation leaves no partial user');
campus_check(query('SELECT department_id FROM employees WHERE employee_id=11')->fetchColumn()===1,'Department Head retains original department');
campus_check(query('SELECT * FROM group_assessments ORDER BY group_assessment_id')->fetchAll()===query('SELECT * FROM evsu_director_profile_20261203.group_assessments ORDER BY group_assessment_id')->fetchAll(),'All existing financial assessment snapshots unchanged');
campus_check(query('SELECT * FROM fee_assessments ORDER BY assessment_id')->fetchAll()===query('SELECT * FROM evsu_director_profile_20261203.fee_assessments ORDER BY assessment_id')->fetchAll(),'Existing individual assessment allocations unchanged');
foreach(query('SELECT * FROM evsu_director_profile_20261203.paos_document_versions ORDER BY paos_version_id')->fetchAll() as $oldVersion){
    $version=query('SELECT * FROM paos_document_versions WHERE paos_version_id=?',[$oldVersion['paos_version_id']])->fetch();
    if($version!==$oldVersion || !hash_equals($version['sha256'],hash_file('sha256',paos_version_file($version))))throw new RuntimeException('Existing PAOS revision or PDF changed');
}
campus_check(true,'Every pre-existing PAOS revision, signatory and PDF hash preserved');
$approval=query("SELECT * FROM petition_approvals WHERE group_id=101 AND sequence_no=3")->fetch();
$actor=query("SELECT u.user_id,e.employee_id FROM users u JOIN employees e USING(user_id) WHERE username='campus_new'")->fetch();
$version=query('SELECT v.* FROM paos_document_versions v JOIN paos_documents d USING(paos_id) WHERE d.group_id=101 AND v.version_no=4')->fetch();
campus_check($approval['status']==='approved' && (int)$approval['approver_id']===(int)$actor['employee_id'],'Actual authenticated Director recorded as approver');
campus_check((int)$version['actor_user_id']===(int)$actor['user_id'] && (int)$version['approval_id']===(int)$approval['approval_id'] && (int)$version['workflow_stage']===3,'New PAOS V4 references actual Director decision and actor');
campus_check(current_workflow_step(101)===4 && approved_workflow_prefix(101,3) && group_fully_paid(101),'Director decision advances paid sequential workflow to VPAA');
campus_check((int)query('SELECT COUNT(*) FROM petition_approvals WHERE group_id=101 AND sequence_no=3')->fetchColumn()===1,'Duplicate Director decisions create no extra approval');
campus_check(current_workflow_step(102)===3 && approved_workflow_prefix(102,2) && group_fully_paid(102),'Other-department Accounting approval is ready at Director stage');
campus_check(!query('SELECT 1 FROM petition_approvals WHERE group_id=103 AND sequence_no=3')->fetchColumn(),'Premature Director submission creates no approval');
$scopeAudit=query("SELECT * FROM audit_logs WHERE action='employee_director_department_removed' AND entity_id=108 ORDER BY audit_id DESC LIMIT 1")->fetch();
campus_check($scopeAudit && (int)$scopeAudit['actor_user_id']===12 && json_decode($scopeAudit['details'],true)===['previous_department_id'=>1,'department_id'=>null],'Scope correction records actual Super Admin and previous/new assignments');
foreach(query('SELECT * FROM evsu_director_profile_20261203.petition_approvals')->fetchAll() as $prior){
    if(query('SELECT * FROM petition_approvals WHERE approval_id=?',[$prior['approval_id']])->fetch()!==$prior)throw new RuntimeException('Historical approval changed');
}
campus_check(true,'All pre-existing approval actors and decisions unchanged');
foreach(query('SELECT * FROM evsu_director_profile_20261203.payments')->fetchAll() as $prior){
    if(query('SELECT * FROM payments WHERE payment_id=?',[$prior['payment_id']])->fetch()!==$prior)throw new RuntimeException('Historical payment changed');
}
campus_check(true,'All pre-existing payment records unchanged');
db()->rollBack();
$work=trim(file_get_contents('/tmp/evsu-director-campus-path'));
file_put_contents($work.'/database-results.json',json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo count($checks).' focused database checks passed.'.PHP_EOL;
