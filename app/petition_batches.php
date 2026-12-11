<?php
declare(strict_types=1);
require_once __DIR__.'/standalone_subject_prerequisites.php';

/** Existing group IDs are batch IDs; historical groups are never reused or reopened. */
function petition_batch_groups(array $offering,bool $lock=false): array {
    $term=(int)$offering['semester_id'];
    if(standalone_program_subject_identity_schema_ready()){
        $where='g.program_subject_identity_id=? AND g.semester_id=?';
        $params=[(int)($offering['program_subject_identity_id']??$offering['curriculum_subject_id']??0),$term];
    }elseif(!empty($offering['curriculum_subject_id'])){
        $where='g.curriculum_subject_id=? AND g.semester_id=?';
        $params=[(int)$offering['curriculum_subject_id'],$term];
    }else{
        $where='g.subject_id=? AND g.curriculum_subject_id IS NULL AND g.semester_id=?';
        $params=[(int)$offering['subject_id'],$term];
    }
    $groups=query("SELECT g.*,EXISTS(SELECT 1 FROM petition_approvals a WHERE a.group_id=g.group_id AND a.sequence_no=1 AND a.status='approved') AS department_head_approved
        FROM petition_groups g WHERE {$where} ORDER BY g.group_id".($lock?' FOR UPDATE':''),$params)->fetchAll();
    if($lock)foreach($groups as &$group){
        // A current locking read is required after waiting for a Department Head decision.
        // An earlier repeatable-read snapshot must not hide a newly committed approval.
        $group['department_head_approved']=(int)(bool)query("SELECT 1 FROM petition_approvals WHERE group_id=? AND sequence_no=1 AND status='approved' FOR UPDATE",[(int)$group['group_id']])->fetchColumn();
    }
    unset($group);
    return $groups;
}

function petition_batch_is_open(array $group): bool {
    return in_array($group['status'],['pending','under_review'],true)&&empty($group['department_head_approved']);
}

function petition_open_batch(array $offering,bool $lock=false): array {
    $groups=petition_batch_groups($offering,$lock);
    $open=array_values(array_filter($groups,'petition_batch_is_open'));
    if(count($open)>1)throw new DomainException('More than one open petition batch exists for this subject and term. Contact Super Admin to resolve the conflicting batches before submitting.');
    if(!$open)throw new DomainException($groups
        ? 'Existing petition batches are no longer accepting submissions. Ask Super Admin to create a new open batch for this subject and term.'
        : 'No authorized open petition batch exists for this subject and term. Ask Super Admin to create one.');
    return $open[0];
}

function petition_group_reference_schema_ready(): bool {
    $database = (string) db()->query('SELECT DATABASE()')->fetchColumn();
    $statement = db()->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema=? AND table_name=?');
    $statement->execute([$database, 'petition_group_reference_sequences']);
    return (bool) $statement->fetchColumn();
}

function next_petition_group_reference(?int $year = null): string {
    if (!petition_group_reference_schema_ready()) {
        throw new DomainException('Petition group references are unavailable because migration 034 is required. Contact Super Admin to apply the approved database migration before creating a new petition batch.');
    }
    $year ??= (int)(new DateTimeImmutable('now', new DateTimeZone(APP_DISPLAY_TIMEZONE)))->format('Y');
    if ($year < 2000 || $year > 9999) throw new DomainException('A valid four-digit year is required for a petition group reference.');
    $pdo = db();
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        // The row lock serializes concurrent group creation for the same year.
        // ON DUPLICATE KEY UPDATE is atomic, so no two transactions can read the
        // same sequence value. A rolled-back transaction never issued a reference.
        query('INSERT INTO petition_group_reference_sequences (ref_year,last_value) VALUES (?,1)
            ON DUPLICATE KEY UPDATE last_value=last_value+1', [$year]);
        $sequence = (int) query('SELECT last_value FROM petition_group_reference_sequences WHERE ref_year=?', [$year])->fetchColumn();
        if ($sequence < 1) throw new RuntimeException('Could not allocate a petition group reference.');
        if ($ownsTransaction) $pdo->commit();
    } catch (Throwable $error) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
    return sprintf('PET-%04d-%04d', $year, $sequence);
}

function manage_petition_batch(int $programId,int $identityId,int $semesterId,string $action,int $groupId=0): int {
    $actor=current_user();
    if(!$actor||$actor['role']!=='superadmin')throw new DomainException('Only Super Admin may manage petition batches.');
    if(!in_array($action,['create','cancel_empty'],true))throw new DomainException('Choose a supported petition batch action.');
    if($action==='create'&&!petition_group_reference_schema_ready())throw new DomainException('Petition group references are unavailable because migration 034 is required. No petition batch was created. Contact Super Admin to apply the approved database migration.');
    $pdo=db();$ownsTransaction=!$pdo->inTransaction();
    if($ownsTransaction)$pdo->beginTransaction();
    try{
        // Same lock order as offering saves and final submission, including an empty offering.
        query('SELECT program_id FROM programs WHERE program_id=? FOR UPDATE',[$programId])->fetchColumn();
        if(!program_subject_identity_is_structurally_valid($identityId,$programId))throw new DomainException('Select an exact subject identity linked to this program.');
        $offering=query('SELECT o.*,i.subject_id,t.is_active,t.petition_open_at,t.petition_close_at,
            (UTC_TIMESTAMP() BETWEEN t.petition_open_at AND t.petition_close_at) AS window_open
            FROM program_subject_identity_offerings o JOIN program_subject_identities i USING(program_subject_identity_id)
            JOIN semesters t USING(semester_id) WHERE o.program_subject_identity_id=? AND o.semester_id=? FOR UPDATE',[$identityId,$semesterId])->fetch();
        if(!$offering)throw new DomainException('Save the exact subject offering for the selected term before managing batches.');
        $groups=petition_batch_groups($offering,true);
        $referenceNo=null;
        if($action==='create'){
            if(!$offering['accepts_petitions']||$offering['is_regular_offered']||!$offering['is_active']||!$offering['window_open'])throw new DomainException('The saved offering must accept petitions in an active term with an open petition window before creating a batch.');
            if((int)$offering['min_petitioners']<1)throw new DomainException('Save a valid minimum petitioner count first.');
            foreach($groups as $group)if(petition_batch_is_open($group))throw new DomainException('An open petition batch already exists: '.$group['reference_no'].'. Students will join that batch.');
            $referenceNo=next_petition_group_reference();
            query('INSERT INTO petition_groups(reference_no,subject_id,program_subject_identity_id,semester_id,min_petitioners,status) VALUES(?,?,?,?,?,\'pending\')',
                [$referenceNo,(int)$offering['subject_id'],$identityId,$semesterId,(int)$offering['min_petitioners']]);
            $groupId=(int)$pdo->lastInsertId();
        }else{
            $selected=null;
            foreach($groups as $group)if((int)$group['group_id']===$groupId)$selected=$group;
            if(!$selected||!petition_batch_is_open($selected))throw new DomainException('Only an open batch of this exact subject and term can be cancelled here.');
            foreach(['petitions','petition_group_members','petition_approvals','paos_documents','group_assessments'] as $table){
                if(query("SELECT 1 FROM {$table} WHERE group_id=? LIMIT 1",[$groupId])->fetchColumn())throw new DomainException('This batch has student applications or workflow records. Manage it through the existing petition review and cancellation workflow.');
            }
            query("UPDATE petition_groups SET status='cancelled' WHERE group_id=?",[$groupId]);
        }
        audit($action==='create'?'petition_batch_created':'petition_empty_batch_cancelled',(int)$actor['user_id'],$groupId,
            json_encode(['reference_no'=>$referenceNo,'program_id'=>$programId,'program_subject_identity_id'=>$identityId,'semester_id'=>$semesterId,'min_petitioners'=>(int)$offering['min_petitioners']],JSON_THROW_ON_ERROR));
        if($ownsTransaction)$pdo->commit();
        return $groupId;
    }catch(Throwable $error){
        if($ownsTransaction&&$pdo->inTransaction())$pdo->rollBack();
        throw $error;
    }
}
