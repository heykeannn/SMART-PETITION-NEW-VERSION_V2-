<?php

declare(strict_types=1);

const MOCK_EXECUTIVE_ACTOR_LABEL = 'TEST MOCK SYSTEM — NOT AN INSTITUTIONAL APPROVAL';

function mock_exec_schema_ready(): bool
{
    static $ready;
    if ($ready !== null) {
        return $ready;
    }
    $db = (string) db()->query('SELECT DATABASE()')->fetchColumn();
    $ready = $db === 'evsu_phase9_3_demo_a73a36f127'
        && (bool) query('SELECT 1 FROM schema_versions WHERE version=45')->fetchColumn()
        && (int) query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='petition_approvals' AND column_name IN ('decision_source','actor_label')")->fetchColumn() === 2
        && query("SELECT IS_NULLABLE FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='paos_document_versions' AND column_name='actor_user_id'")->fetchColumn() === 'YES'
        && (bool) query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='mock_executive_approval_runs'")->fetchColumn();

    return $ready;
}

/** Fail closed before any simulated approval write. Runtime accounts are provisioned DML-only. */
function mock_exec_assert_isolated(): void
{
    if (env('APP_ENV') !== 'test' || env('EVSU_MOCK_EXECUTIVE_APPROVAL_ENABLED', '0') !== '1') {
        throw new DomainException('Mock executive approval is disabled outside explicitly enabled isolated tests.');
    }
    if (! in_array(env('DB_HOST', '127.0.0.1'), ['127.0.0.1', 'localhost'], true)) {
        throw new DomainException('Mock executive approval requires a loopback-only test database.');
    }
    $configuredDatabase = env('DB_DATABASE');
    $configuredUser = env('DB_USERNAME');
    if ($configuredDatabase !== 'evsu_phase9_3_demo_a73a36f127'
        || $configuredUser !== 'maya_demo_a73a36f127'
        || $configuredDatabase === 'evsu_petition_system') {
        throw new DomainException('Mock executive approval rejected an unverified or non-disposable configured database identity.');
    }
    $pdo = db();
    $database = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    $runtimeUser = (string) $pdo->query("SELECT SUBSTRING_INDEX(CURRENT_USER(),'@',1)")->fetchColumn();
    if ($database !== 'evsu_phase9_3_demo_a73a36f127'
        || $runtimeUser !== 'maya_demo_a73a36f127'
        || ! hash_equals($configuredUser, $runtimeUser)
        || $database === 'evsu_petition_system') {
        throw new DomainException('Mock executive approval rejected an unverified or non-disposable database identity.');
    }
    if (! mock_exec_schema_ready()) {
        throw new DomainException('Isolated mock executive approval schema 045 is not ready.');
    }
    try {
        $pdo->query('SELECT 1 FROM evsu_petition_system.users LIMIT 1');
        throw new DomainException('Mock approval runtime can access the institutional database.');
    } catch (PDOException $error) {
        if (! in_array((int) ($error->errorInfo[1] ?? 0), [1044, 1142], true)) {
            throw $error;
        }
    }
}

function mock_exec_enabled(): bool
{
    return env('APP_ENV') === 'test' && env('EVSU_MOCK_EXECUTIVE_APPROVAL_ENABLED', '0') === '1';
}

function mock_exec_after_accounting_approval(int $groupId, int $triggerApprovalId): void
{
    mock_exec_assert_isolated();
    $actor = current_user();
    if (! $actor || ($actor['role'] ?? '') !== 'accounting' || empty($actor['is_active'])) {
        throw new DomainException('Only the authenticated Accounting approval request can trigger isolated automation.');
    }
    $actorProfile = profile($actor);
    $triggerRow = query("SELECT approval_id,approver_id FROM petition_approvals WHERE approval_id=? AND group_id=? AND sequence_no=2 AND approval_role='accounting' AND status='approved' AND decision_source='manual'", [$triggerApprovalId, $groupId])->fetch();
    if (! $triggerRow || (int) $triggerRow['approver_id'] !== (int) $actorProfile['employee_id']) {
        throw new DomainException('The mock trigger must match the authenticated Accounting decision.');
    }
    $completed = (int) query("SELECT COUNT(*) FROM mock_executive_approval_runs WHERE group_id=? AND sequence_no IN (3,4,5) AND state='succeeded'", [$groupId])->fetchColumn();
    if ($completed === 3) {
        return;
    }
    foreach ([3, 4, 5] as $stage) {
        mock_exec_stage($groupId, $stage, $triggerApprovalId);
    }
}

function mock_exec_preconditions(int $groupId, int $sequenceNo, array $group): array
{
    if (! in_array($group['status'], ['under_review'], true)) {
        throw new DomainException('Petition is not eligible for mock executive approval.');
    }
    if (empty($group['assigned_faculty_id']) || ! group_instructor_valid($group, (int) $group['subject_id'])) {
        throw new DomainException('A valid assigned instructor is required.');
    }
    if (! approved_workflow_prefix($groupId, $sequenceNo - 1) || current_workflow_step($groupId) !== $sequenceNo) {
        throw new DomainException('The preceding approval sequence is incomplete or this stage has already been acted on.');
    }
    if (! group_fully_paid($groupId)) {
        throw new DomainException('Every eligible issued assessment must be fully paid.');
    }
    if (env('GPC_ACCOUNTING_APPROVAL_REQUIRED', '0') !== '1') {
        throw new DomainException('A valid Group Payment Certification approval gate is required in isolated testing.');
    }
    $gate = gpc_accounting_gate($groupId);
    if (! $gate['allowed'] || empty($gate['certification'])) {
        throw new DomainException($gate['reason'] ?: 'A current valid Group Payment Certification is required.');
    }
    $cert = $gate['certification'];
    $assessment = query("SELECT group_assessment_id FROM group_assessments WHERE group_id=? AND status='issued' FOR UPDATE", [$groupId])->fetchColumn();
    if (! $assessment || (int) $cert['group_assessment_id'] !== (int) $assessment) {
        throw new DomainException('Certification does not match the currently published assessment.');
    }
    if ($sequenceNo === 3) {
        $accounting = query("SELECT approval_id,decision_source FROM petition_approvals WHERE group_id=? AND sequence_no=2 AND approval_role='accounting' AND status='approved' FOR UPDATE", [$groupId])->fetch();
        if (! $accounting || $accounting['decision_source'] !== 'manual') {
            throw new DomainException('A committed manual Accounting approval is required.');
        }
        $approvedEvent = query("SELECT 1 FROM group_payment_certification_events WHERE certification_id=? AND event_type='accounting_approved'", [(int) $cert['certification_id']])->fetchColumn();
        if (! $approvedEvent) {
            throw new DomainException('Accounting has not approved the current Group Payment Certification.');
        }
    } else {
        $precedingStep = $sequenceNo - 1;
        $precedingRole = workflow_role_for_step($precedingStep);
        $preceding = query("SELECT approval_id,decision_source FROM petition_approvals WHERE group_id=? AND sequence_no=? AND approval_role=? AND status='approved' FOR UPDATE", [$groupId, $precedingStep, $precedingRole])->fetch();
        $precedingRun = query('SELECT state FROM mock_executive_approval_runs WHERE group_id=? AND sequence_no=? FOR UPDATE', [$groupId, $precedingStep])->fetchColumn();
        if (! $preceding || $preceding['decision_source'] !== 'mock_test' || $precedingRun !== 'succeeded') {
            throw new DomainException('The preceding simulated stage must be successfully committed.');
        }
    }
    $snapshot = ['group_id' => $groupId, 'sequence_no' => $sequenceNo, 'group_assessment_id' => (int) $assessment,
        'certification_id' => (int) $cert['certification_id'], 'certification_snapshot_sha256' => (string) $cert['snapshot_sha256'],
        'total_assessment_cents' => (int) $cert['total_assessment_cents'], 'verified_payments_cents' => (int) $cert['verified_payments_cents']];

    return [$snapshot, hash('sha256', json_encode($snapshot, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR))];
}

function mock_exec_stage(int $groupId, int $sequenceNo, int $triggerApprovalId): bool
{
    mock_exec_assert_isolated();
    if (! in_array($sequenceNo, [3, 4, 5], true)) {
        throw new InvalidArgumentException('Only executive mock stages are supported.');
    }
    if (PHP_SAPI !== 'cli') {
        $actor = current_user();
        $profile = $actor ? profile($actor) : null;
        $triggerEmployee = (int) query("SELECT approver_id FROM petition_approvals WHERE approval_id=? AND group_id=? AND sequence_no=2 AND approval_role='accounting' AND status='approved' AND decision_source='manual'", [$triggerApprovalId, $groupId])->fetchColumn();
        if (! $actor || ($actor['role'] ?? '') !== 'accounting' || ! $profile || (int) $profile['employee_id'] !== $triggerEmployee) {
            throw new DomainException('Executive automation requires the matching authenticated Accounting request.');
        }
    }
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $group = query('SELECT g.*,s.department_id FROM petition_groups g JOIN subjects s USING(subject_id) WHERE g.group_id=? FOR UPDATE', [$groupId])->fetch();
        if (! $group) {
            throw new DomainException('Petition group not found.');
        }
        $trigger = query("SELECT approval_id FROM petition_approvals WHERE approval_id=? AND group_id=? AND sequence_no=2 AND approval_role='accounting' AND status='approved' AND decision_source='manual'", [$triggerApprovalId, $groupId])->fetchColumn();
        if (! $trigger) {
            throw new DomainException('The trigger is not a committed manual Accounting approval.');
        }
        query("INSERT IGNORE INTO mock_executive_approval_runs (group_id,sequence_no,trigger_approval_id,state,actor_label,attempt_count,started_at,updated_at) VALUES (?,?,?,'running',?,0,UTC_TIMESTAMP(),UTC_TIMESTAMP())", [$groupId, $sequenceNo, $triggerApprovalId, MOCK_EXECUTIVE_ACTOR_LABEL]);
        $run = query('SELECT * FROM mock_executive_approval_runs WHERE group_id=? AND sequence_no=? FOR UPDATE', [$groupId, $sequenceNo])->fetch();
        if ((int) $run['trigger_approval_id'] !== $triggerApprovalId) {
            throw new DomainException('Mock approval retry trigger does not match its original audit record.');
        }
        if ($run['state'] === 'succeeded') {
            $pdo->commit();

            return false;
        }
        [$snapshot,$snapshotHash] = mock_exec_preconditions($groupId, $sequenceNo, $group);
        $attempt = (int) $run['attempt_count'] + 1;
        query("UPDATE mock_executive_approval_runs SET state='running',attempt_count=?,failure_code=NULL,updated_at=UTC_TIMESTAMP() WHERE run_id=?", [$attempt, (int) $run['run_id']]);
        if ($sequenceNo === 5 && $attempt === 1 && env('EVSU_MOCK_EXEC_TEST_FAIL_PRESIDENT_ONCE', '0') === '1') {
            throw new RuntimeException('isolated_test_fault');
        }
        $role = workflow_role_for_step($sequenceNo);
        query("INSERT INTO petition_approvals (group_id,sequence_no,approval_role,approver_id,status,remarks,acted_at,decision_source,actor_label)
            VALUES (?,?,?,NULL,'approved',?,UTC_TIMESTAMP(),'mock_test',?)", [$groupId, $sequenceNo, $role, MOCK_EXECUTIVE_ACTOR_LABEL, MOCK_EXECUTIVE_ACTOR_LABEL]);
        $approvalId = (int) $pdo->lastInsertId();
        $newStatus = $sequenceNo === 5 ? 'approved' : 'under_review';
        query('UPDATE petition_groups SET status=? WHERE group_id=?', [$newStatus, $groupId]);
        query("UPDATE petitions SET status=? WHERE group_id=? AND status<>'rejected'", [$newStatus, $groupId]);
        query("UPDATE mock_executive_approval_runs SET state='succeeded',evidence_snapshot=?,evidence_sha256=?,completed_at=UTC_TIMESTAMP(),updated_at=UTC_TIMESTAMP() WHERE run_id=?", [json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), $snapshotHash, (int) $run['run_id']]);
        $stageName = match ($sequenceNo) {
            3 => 'Campus Director',4 => 'VPAA',5 => 'University President'
        };
        $recipients = query("SELECT DISTINCT p.petition_id,st.user_id FROM petition_group_members gm
            JOIN petitions p ON p.petition_id=gm.petition_id AND p.group_id=gm.group_id AND p.student_id=gm.student_id
            JOIN students st ON st.student_id=p.student_id JOIN users u ON u.user_id=st.user_id
            JOIN student_term_enrollments en ON en.student_id=p.student_id AND en.semester_id=p.semester_id
            WHERE gm.group_id=? AND p.status IN ('under_review','approved') AND en.status='enrolled'
              AND u.is_active=1 AND u.role='student' AND st.is_deleted=0 ORDER BY p.petition_id", [$groupId])->fetchAll();
        foreach ($recipients as $recipient) {
            query("INSERT INTO notifications (user_id,notification_type,title,message,group_id,petition_id,event_key)
                VALUES (?,'mock_executive_approval','TEST ONLY — Simulated Petition Stage',?,?,?,?)
                ON DUPLICATE KEY UPDATE notification_id=notification_id",
                [(int) $recipient['user_id'], "TEST ONLY: The simulated {$stageName} approval stage was recorded for isolated system testing. This is NOT an institutional approval, does not represent an executive decision, and includes no signature.", $groupId, (int) $recipient['petition_id'], 'mock-exec:'.$approvalId.':'.(int) $recipient['user_id']]);
        }
        audit('mock_executive_approval_succeeded', null, $groupId, json_encode(['approval_id' => $approvalId, 'stage' => $sequenceNo, 'group_reference' => $group['reference_no'], 'actor' => MOCK_EXECUTIVE_ACTOR_LABEL, 'trigger_approval_id' => $triggerApprovalId, 'snapshot_sha256' => $snapshotHash], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        mock_exec_record_failure($groupId, $sequenceNo, $triggerApprovalId, get_class($error) === 'RuntimeException' && $error->getMessage() === 'isolated_test_fault' ? 'isolated_test_fault' : 'precondition_or_transition');
        throw $error;
    }
    require_once __DIR__.'/paos.php';
    paos_after_decision($groupId, $sequenceNo, 'approved');
    $document = paos_document($groupId);
    $expectedVersion = $sequenceNo + 1;
    if (! $document || (int) $document['current_version'] < $expectedVersion || (int) $document['current_stage'] < $sequenceNo) {
        throw new RuntimeException('Mock approval committed once, but the corresponding PAOS revision requires authorized recovery.');
    }

    return true;
}

function mock_exec_record_failure(int $groupId, int $sequenceNo, int $triggerApprovalId, string $failureCode): void
{
    try {
        $pdo = db();
        $pdo->beginTransaction();
        $row = query('SELECT run_id,state FROM mock_executive_approval_runs WHERE group_id=? AND sequence_no=? FOR UPDATE', [$groupId, $sequenceNo])->fetch();
        if ($row && $row['state'] !== 'succeeded') {
            query("UPDATE mock_executive_approval_runs SET state='failed',failure_code=?,updated_at=UTC_TIMESTAMP() WHERE run_id=?", [$failureCode, (int) $row['run_id']]);
        } elseif (! $row) {
            query("INSERT IGNORE INTO mock_executive_approval_runs (group_id,sequence_no,trigger_approval_id,state,actor_label,attempt_count,failure_code,started_at,updated_at) VALUES (?,?,?,'failed',?,1,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())", [$groupId, $sequenceNo, $triggerApprovalId, MOCK_EXECUTIVE_ACTOR_LABEL, $failureCode]);
        }
        audit('mock_executive_approval_failed', null, $groupId, json_encode(['stage' => $sequenceNo, 'actor' => MOCK_EXECUTIVE_ACTOR_LABEL, 'failure_code' => $failureCode], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $pdo->commit();
    } catch (Throwable) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}

/** Recovery is deliberately CLI-only; there is no public route to force an executive decision. */
function mock_exec_resume_cli(int $groupId): void
{
    if (PHP_SAPI !== 'cli') {
        throw new DomainException('Mock executive recovery is available only through the isolated CLI test harness.');
    }
    mock_exec_assert_isolated();
    $trigger = (int) query("SELECT approval_id FROM petition_approvals WHERE group_id=? AND sequence_no=2 AND approval_role='accounting' AND status='approved' AND decision_source='manual'", [$groupId])->fetchColumn();
    if (! $trigger) {
        throw new DomainException('No committed manual Accounting trigger is available.');
    }
    foreach ([3, 4, 5] as $step) {
        $run = query('SELECT state FROM mock_executive_approval_runs WHERE group_id=? AND sequence_no=?', [$groupId, $step])->fetchColumn();
        if ($run === 'succeeded') {
            $document = paos_document($groupId);
            if (! $document || (int) $document['current_version'] < $step + 1) {
                if ($document && $document['status'] === 'generation_failed') {
                    paos_retry($groupId);
                } else {
                    paos_after_stage($groupId, $step);
                }
                $document = paos_document($groupId);
                if (! $document || (int) $document['current_version'] < $step + 1) {
                    throw new RuntimeException('Committed mock stage PAOS revision requires recovery.');
                }
            }

            continue;
        }
        mock_exec_stage($groupId,$step,$trigger);
    }
}
