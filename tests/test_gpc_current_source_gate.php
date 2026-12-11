<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/petitions.php';
require_once dirname(__DIR__).'/app/group_payment_certification.php';
set_exception_handler(static function(Throwable $error): void { fwrite(STDERR,get_class($error).': '.$error->getMessage()."\n"); exit(1); });

$database=(string)db()->query('SELECT DATABASE()')->fetchColumn();
if(!preg_match('/^evsu_phase9_3_demo_[a-f0-9]{10}$/D',$database))throw new RuntimeException('A named isolated synthetic database is required.');
if(env('GPC_ACCOUNTING_APPROVAL_REQUIRED','0')!=='1'||!gpc_schema_ready())throw new RuntimeException('The isolated GPC runtime is unavailable.');

$accounting=query("SELECT u.user_id,u.auth_version,e.employee_id FROM users u JOIN employees e USING(user_id) WHERE u.role='accounting' AND u.is_active=1 ORDER BY u.user_id LIMIT 1")->fetch();
if(!$accounting)throw new RuntimeException('An isolated Accounting actor is required.');
$_SESSION=['user_id'=>(int)$accounting['user_id'],'auth_version'=>(int)$accounting['auth_version'],'last_seen'=>time()];

$certified=query("SELECT c.group_id,c.certification_id FROM group_payment_certifications c JOIN group_assessments ga ON ga.group_assessment_id=c.group_assessment_id WHERE c.validity_status='valid' AND ga.status='issued' AND EXISTS(SELECT 1 FROM petition_approvals pa WHERE pa.group_id=c.group_id AND pa.sequence_no=2 AND pa.status='approved') ORDER BY c.certification_id DESC LIMIT 1")->fetch();
$uncertified=query("SELECT ga.group_id FROM group_assessments ga WHERE ga.status='issued' AND NOT EXISTS(SELECT 1 FROM group_payment_certifications c WHERE c.group_id=ga.group_id AND c.validity_status='valid') AND EXISTS(SELECT 1 FROM petition_approvals pa WHERE pa.group_id=ga.group_id AND pa.sequence_no=2 AND pa.status='approved') ORDER BY ga.group_assessment_id DESC LIMIT 1")->fetch();
if(!$certified||!$uncertified)throw new RuntimeException('Synthetic certified and uncertified approval fixtures are required.');

$certifiedAssessmentId=(int)query("SELECT group_assessment_id FROM group_payment_certifications WHERE certification_id=?",[(int)$certified['certification_id']])->fetchColumn();
$memberPaymentId=(int)query("SELECT p.payment_id FROM payments p JOIN fee_assessments fa ON fa.assessment_id=p.assessment_id WHERE fa.group_assessment_id=? AND p.status='paid' ORDER BY p.payment_id LIMIT 1",[$certifiedAssessmentId])->fetchColumn();
if($memberPaymentId<1)throw new RuntimeException('A verified synthetic member payment is required.');
db()->beginTransaction();
try{
    query("UPDATE payments SET status='failed',paid_at=NULL,verified_at=NULL WHERE payment_id=?",[$memberPaymentId]);
    if(gpc_current_evidence($certifiedAssessmentId)['eligible'])throw new RuntimeException('An unpaid eligible member remained certifiable.');
    db()->rollBack();
    echo "PASS missing verified member payment blocks certification\n";
}catch(Throwable $error){
    if(db()->inTransaction())db()->rollBack();
    throw $error;
}

$approvalCount=(int)query('SELECT COUNT(*) FROM petition_approvals')->fetchColumn();
$eventCount=(int)query('SELECT COUNT(*) FROM group_payment_certification_events')->fetchColumn();

foreach([['group_id'=>(int)$uncertified['group_id'],'allowed'=>false],['group_id'=>(int)$certified['group_id'],'allowed'=>true]] as $case){
    $groupId=$case['group_id'];
    db()->beginTransaction();
    try{
        query("UPDATE petition_approvals SET sequence_no=sequence_no+100,status='pending',approver_id=NULL,acted_at=NULL WHERE group_id=? AND sequence_no>=2",[$groupId]);
        query("UPDATE petition_groups SET status='under_review' WHERE group_id=?",[$groupId]);
        if(current_workflow_step($groupId)!==2)throw new RuntimeException('Synthetic group did not return to Accounting stage.');
        $rejected=false;
        try{
            process_group_approval($groupId,'accounting',2,'approved','Rollback-only GPC acceptance',(int)$accounting['employee_id']);
        }catch(DomainException $exception){
            $rejected=str_contains($exception->getMessage(),'Cashier Group Payment Certification');
            if(!$rejected)throw $exception;
        }
        if($case['allowed']){
            if($rejected||!(bool)query("SELECT 1 FROM petition_approvals WHERE group_id=? AND sequence_no=2 AND status='approved'",[$groupId])->fetchColumn())throw new RuntimeException('Valid certification did not allow manual Accounting approval.');
            if(!(bool)query("SELECT 1 FROM group_payment_certification_events WHERE certification_id=? AND event_type='accounting_approved'",[(int)$certified['certification_id']])->fetchColumn())throw new RuntimeException('Accounting approval event is missing.');
        }elseif(!$rejected){
            throw new RuntimeException('Accounting approval was allowed without Cashier certification.');
        }
        db()->rollBack();
        echo ($case['allowed']?'PASS valid certification allows manual Accounting approval':'PASS missing certification blocks Accounting approval')."\n";
    }catch(Throwable $error){
        if(db()->inTransaction())db()->rollBack();
        throw $error;
    }
}
if((int)query('SELECT COUNT(*) FROM petition_approvals')->fetchColumn()!==$approvalCount||(int)query('SELECT COUNT(*) FROM group_payment_certification_events')->fetchColumn()!==$eventCount)throw new RuntimeException('Rollback-only checks changed approval or certification history.');
echo "PASS approval and certification history unchanged\n";
