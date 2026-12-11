<?php
declare(strict_types=1);
require_once __DIR__ . '/cashier_schema.php';
require_once __DIR__ . '/group_accounting.php';

function assessment_workflow_state(int $assessmentId): string {
    $assessment = query('SELECT status FROM group_assessments WHERE group_assessment_id=?', [$assessmentId])->fetch();
    if (!$assessment) return 'missing';
    if ($assessment['status'] === 'issued') return 'issued';
    if (!cashier_schema_ready()) return 'draft';
    $latest = query('SELECT event_type FROM group_assessment_workflow_events WHERE group_assessment_id=? ORDER BY event_id DESC LIMIT 1', [$assessmentId])->fetchColumn();
    return $latest === 'forwarded' ? 'forwarded' : 'draft';
}

function assessment_event(int $assessmentId, string $event, int $actorUserId, ?string $reason = null): void {
    if (!cashier_schema_ready()) throw new DomainException('Assessment forwarding requires migration 035.');
    if (!in_array($event, ['forwarded','returned','published'], true)) throw new LogicException('Unsupported assessment workflow event.');
    query('INSERT INTO group_assessment_workflow_events (group_assessment_id,event_type,actor_user_id,reason) VALUES (?,?,?,?)', [$assessmentId,$event,$actorUserId,$reason]);
}

/** Lock and revalidate the unchanged Accounting snapshot before any handoff or publication. */
function validate_assessment_snapshot(int $groupId, array $group, array $assessment): array {
    if (!group_instructor_valid($group) || (int)$assessment['faculty_id'] !== (int)$group['assigned_faculty_id']) throw new DomainException('Instructor eligibility has changed. Review the assessment.');
    if ($assessment['rate_basis'] !== 'hourly' || $assessment['number_of_weeks'] === null || $assessment['subject_units'] === null || $assessment['subject_type'] === null
        || (int)$assessment['program_subject_identity_id'] !== (int)$group['program_subject_identity_id']) {
        throw new DomainException('This legacy fixed or incomplete draft cannot be forwarded. Save a new formula-based draft first.');
    }
    if ($group['hourly_rate'] === null || money_cents((string)$assessment['rate_amount']) !== money_cents((string)$group['hourly_rate'])) throw new DomainException('The instructor rate changed. Recalculate and review the draft before forwarding.');
    $currentType = assessment_subject_classification($group, assessment_saved_subject_type($group,$assessment));
    if ($currentType !== $assessment['subject_type'] || assessment_units_tenths((string)$group['subject_units']) !== assessment_units_tenths((string)$assessment['subject_units'])) {
        throw new DomainException('The subject classification or units changed. Recalculate and review the draft before forwarding.');
    }
    $recalculated = assessment_total((string)$group['hourly_rate'],(string)$group['subject_units'],(string)$assessment['number_of_weeks'],$currentType);
    if ($recalculated['total_amount'] !== $assessment['total_amount'] || $recalculated['unrounded_total'] !== $assessment['unrounded_total']
        || $recalculated['subject_multiplier'] !== $assessment['subject_multiplier']) throw new DomainException('The saved financial calculation no longer matches the authorized formula. Save the draft again.');
    $members = eligible_group_members($groupId);
    if (!$members || count($members) !== (int)$assessment['student_count']) throw new DomainException('Eligible petitioners changed. Save and review the draft again.');
    return $members;
}

function forward_group_assessment(int $groupId): void {
    if (!cashier_financial_workflow_enabled()) throw new DomainException('Cashier financial workflow is disabled.');
    [$actor] = workflow_actor('accounting');
    if (!cashier_schema_ready()) throw new DomainException('Assessment forwarding requires migration 035.');
    $pdo=db(); $pdo->beginTransaction();
    try {
        $group=accounting_group($groupId,true);
        $assessment=query('SELECT * FROM group_assessments WHERE group_id=? FOR UPDATE',[$groupId])->fetch();
        if (!$assessment || $assessment['status'] !== 'draft' || assessment_workflow_state((int)$assessment['group_assessment_id']) !== 'draft') throw new DomainException('Only a saved draft can be forwarded; this assessment is already in the Cashier queue or issued.');
        validate_assessment_snapshot($groupId,$group,$assessment);
        assessment_event((int)$assessment['group_assessment_id'],'forwarded',(int)$actor['user_id']);
        audit('group_assessment_forwarded',(int)$actor['user_id'],$groupId);
        $pdo->commit();
    } catch(Throwable $error) { if($pdo->inTransaction())$pdo->rollBack(); throw $error; }
}

function return_group_assessment_to_accounting(int $groupId, string $reason): void {
    if (!cashier_financial_workflow_enabled()) throw new DomainException('Cashier financial workflow is disabled.');
    [$actor] = workflow_actor('cashier');
    if (!cashier_schema_ready()) throw new DomainException('Assessment forwarding requires migration 035.');
    $reason=trim($reason);
    if (mb_strlen($reason)<10 || mb_strlen($reason)>500) throw new DomainException('Provide a return reason between 10 and 500 characters.');
    $pdo=db(); $pdo->beginTransaction();
    try {
        accounting_group($groupId,true);
        $assessment=query('SELECT * FROM group_assessments WHERE group_id=? FOR UPDATE',[$groupId])->fetch();
        if (!$assessment || $assessment['status']!=='draft' || assessment_workflow_state((int)$assessment['group_assessment_id'])!=='forwarded') throw new DomainException('Only a forwarded assessment can be returned to Accounting.');
        assessment_event((int)$assessment['group_assessment_id'],'returned',(int)$actor['user_id'],$reason);
        audit('group_assessment_returned_to_accounting',(int)$actor['user_id'],$groupId,json_encode(['reason'=>$reason],JSON_THROW_ON_ERROR));
        $pdo->commit();
    } catch(Throwable $error) { if($pdo->inTransaction())$pdo->rollBack(); throw $error; }
}

function cashier_publish_group_assessment(int $groupId): void {
    if (!cashier_financial_workflow_enabled()) throw new DomainException('Cashier financial workflow is disabled.');
    publish_group_assessment($groupId);
}

function cashier_assessment_groups(): array {
    $groups=accounting_groups();
    return array_values(array_filter($groups,static fn(array $group): bool=>in_array($group['status'],['FORWARDED','PUBLISHED'],true)));
}
