<?php
declare(strict_types=1);
require_once __DIR__ . '/petitions.php';
require_once __DIR__ . '/paos_pdf.php';

/**
 * PAOS registry and progressive document generation.
 *
 * The registry is intentionally separate from the academic approval chain: a
 * PAOS version is only written after the corresponding workflow action has
 * been committed. Nothing in this file changes workflow eligibility.
 */

function paos_available(): bool {
    return (int)query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('paos_documents','paos_document_versions')")->fetchColumn() === 2;
}

function paos_storage_directory(bool $forWriting = true): string {
    $directory = upload_directory(false) . '/paos';
    if ($forWriting && !is_dir($directory) && !mkdir($directory,0700,true) && !is_dir($directory)) {
        throw new RuntimeException('Private PAOS storage could not be created.');
    }
    $real = realpath($directory);
    if ($real === false || $real !== $directory || !is_dir($real) || ($forWriting && !is_writable($real))) throw new RuntimeException('Private PAOS storage is unavailable.');
    return $real;
}

function paos_money(mixed $value): string {
    return cents_display(money_cents((string)$value));
}

function paos_document(int $groupId): ?array {
    return query('SELECT * FROM paos_documents WHERE group_id=?',[$groupId])->fetch() ?: null;
}

/** Display only facts recorded in the selected revision. Live department data is for authorization. */
function paos_snapshot_display(array $row): array {
    $snapshot = json_decode($row['data_snapshot'] ?? '', true);
    unset($row['data_snapshot']);
    foreach (['reference_no'=>'petition_reference','subject_code'=>'subject_code','subject_name'=>'subject_name',
              'academic_year'=>'academic_year','semester'=>'semester'] as $field=>$key) {
        $row[$field] = is_string($snapshot[$key] ?? null) ? $snapshot[$key] : '—';
    }
    $instructor = $snapshot['signatories']['instructor'] ?? null;
    $row['instructor'] = is_string($instructor) && $instructor !== '' ? $instructor : '—';
    $row['petitioner_count'] = is_array($snapshot['petitioners'] ?? null) ? count($snapshot['petitioners']) : null;
    return $row;
}

function paos_document_detail(int $groupId): ?array {
    $row = query("SELECT d.*,v.data_snapshot,
        (SELECT MIN(first.generated_at) FROM paos_document_versions first WHERE first.paos_id=d.paos_id) AS first_generated_at
        FROM paos_documents d LEFT JOIN paos_document_versions v ON v.paos_id=d.paos_id AND v.version_no=d.current_version
        WHERE d.group_id=?",[$groupId])->fetch();
    return $row ? paos_snapshot_display($row) : null;
}

function paos_document_by_control(string $controlNo): ?array {
    if (!preg_match('/^EVSU-PAOS-[0-9]{4}-[0-9]{6}$/D',$controlNo)) return null;
    return query('SELECT * FROM paos_documents WHERE control_no=?',[$controlNo])->fetch() ?: null;
}

function paos_versions(int $paosId): array {
    return query('SELECT * FROM paos_document_versions WHERE paos_id=? ORDER BY version_no DESC',[$paosId])->fetchAll();
}

function paos_version(int $paosId, int $versionNo): ?array {
    return query('SELECT * FROM paos_document_versions WHERE paos_id=? AND version_no=?',[$paosId,$versionNo])->fetch() ?: null;
}

function paos_stage_label(int $stage): string {
    return [0=>'Not generated',1=>'Department Head',2=>'Accounting',3=>'Campus Director',4=>'VPAA',5=>'University President'][$stage] ?? 'Unknown stage';
}

function paos_status_label(string $status): string {
    return [
        'in_progress'=>'Registered - Incomplete',
        'finalized'=>'Registered - Fully Approved',
        'rejected'=>'Rejected',
        'cancelled'=>'Cancelled',
        'generation_failed'=>'Generation Failed',
    ][$status] ?? ucwords(str_replace('_',' ',$status));
}

function paos_status_class(string $status): string {
    return match ($status) {
        'finalized' => 'green',
        'rejected','cancelled','generation_failed' => 'red',
        default => 'yellow',
    };
}

function paos_source(int $groupId, int $step): ?array {
    if ($step === 2) {
        $computationFields = assessment_computation_schema_ready()
            ? 'ga.subject_units,ga.number_of_weeks,ga.subject_type,ga.subject_multiplier,ga.unrounded_total'
            : 'NULL AS subject_units,NULL AS number_of_weeks,NULL AS subject_type,NULL AS subject_multiplier,NULL AS unrounded_total';
        return query("SELECT ga.group_assessment_id,ga.published_at,
            ga.prepared_at,ga.faculty_id,ga.rate_basis,ga.rate_amount,ga.teaching_hours,ga.total_amount,ga.student_count,
            {$computationFields},
            pa.remarks AS approval_remarks,
            pa.acted_at AS approval_at,pa.approver_id AS approver_employee_id,
            publisher.user_id AS publisher_user_id,CONCAT(publisher.first_name,' ',publisher.last_name) AS publisher_name,
            approver.user_id AS approver_user_id,CONCAT(approver.first_name,' ',approver.last_name) AS approver_name,
            CASE WHEN pa.approval_id IS NOT NULL THEN pa.acted_at ELSE ga.published_at END AS action_at,
            CASE WHEN pa.approval_id IS NOT NULL THEN pa.approver_id ELSE ga.published_by END AS employee_id,
            CASE WHEN pa.approval_id IS NOT NULL THEN approver.user_id ELSE publisher.user_id END AS user_id,
            CASE WHEN pa.approval_id IS NOT NULL THEN CONCAT(approver.first_name,' ',approver.last_name)
                 ELSE CONCAT(publisher.first_name,' ',publisher.last_name) END AS actor_name,
            pa.approval_id AS approval_id
            FROM group_assessments ga
            JOIN employees publisher ON publisher.employee_id=ga.published_by
            LEFT JOIN petition_approvals pa ON pa.group_id=ga.group_id AND pa.sequence_no=2
                AND pa.approval_role='accounting' AND pa.status='approved'
            LEFT JOIN employees approver ON approver.employee_id=pa.approver_id
            WHERE ga.group_id=? AND ga.status='issued' AND ga.published_at IS NOT NULL",[$groupId])->fetch() ?: null;
    }
    $role = workflow_role_for_step($step);
    if ($role === null) return null;
    return query("SELECT pa.approval_id,pa.acted_at AS action_at,pa.approver_id AS employee_id,pa.remarks,
        e.user_id,CONCAT(e.first_name,' ',e.last_name) AS actor_name
        FROM petition_approvals pa JOIN employees e ON e.employee_id=pa.approver_id
        WHERE pa.group_id=? AND pa.sequence_no=? AND pa.approval_role=? AND pa.status='approved' AND pa.acted_at IS NOT NULL",
        [$groupId,$step,$role])->fetch() ?: null;
}

function paos_initial_snapshot(int $groupId, string $controlNo): array {
    $identity = academic_identity_sql('s', 'i', 'g');
    $group = query("SELECT g.group_id,g.reference_no,g.assigned_faculty_id,{$identity['standalone_identity_id']} AS program_subject_identity_id,
        (SELECT pi.program_id FROM program_subject_identities pi WHERE pi.program_subject_identity_id=g.program_subject_identity_id AND pi.subject_id=g.subject_id) AS program_id,
        {$identity['identity_review_status']} AS identity_review_status,{$identity['code']} AS subject_code,{$identity['title']} AS subject_name,{$identity['units']} AS units,
        t.academic_year,t.semester,CONCAT(e.first_name,' ',e.last_name) AS instructor
        FROM petition_groups g JOIN subjects s ON s.subject_id=g.subject_id {$identity['join']}
        JOIN semesters t ON t.semester_id=g.semester_id
        JOIN employees e ON e.employee_id=g.assigned_faculty_id WHERE g.group_id=?",[$groupId])->fetch();
    if (!$group) throw new DomainException('An assigned instructor is required for initial PAOS generation.');
    if (!program_subject_identity_is_structurally_valid((int)($group['program_subject_identity_id'] ?? 0),(int)($group['program_id'] ?? 0))) {
        throw new DomainException('A valid exact program subject identity and academic units are required before PAOS generation.');
    }
    $students = eligible_group_members($groupId);
    if (!$students) throw new DomainException('No eligible petitioners are available for PAOS generation.');
    $petitioners = [];
    $seen = [];
    foreach ($students as $student) {
        $id = (int)$student['student_id'];
        if (isset($seen[$id])) continue;
        $seen[$id] = true;
        $petitioners[] = ['student_number'=>$student['student_number'],'name'=>$student['name']];
    }
    return [
        'control_no'=>$controlNo,'form_id'=>'EVSU-ACA-F-012','form_revision'=>'0',
        'group_id'=>$groupId,'petition_reference'=>$group['reference_no'],
        'subject_code'=>$group['subject_code'],'subject_name'=>$group['subject_name'],
        'units'=>$group['units'],'academic_year'=>$group['academic_year'],'semester'=>$group['semester'],
        'time'=>'','days'=>'','room'=>'','petitioners'=>$petitioners,'petitioner_count'=>count($petitioners),
        'finance'=>null,
        'signatories'=>['instructor'=>$group['instructor'],'department_head'=>'','accounting'=>'',
            'campus_director'=>'','vpaa'=>'','university_president'=>''],
        'remarks'=>[],
    ];
}

function paos_financial_snapshot(array $source, array $shares): array {
    if (count($shares) !== (int)$source['student_count']) throw new DomainException('Published PAOS assessment shares do not match the certified petitioner count.');
    $shareTotal = 0;
    foreach ($shares as $share) $shareTotal += money_cents((string)$share['amount']);
    if ($shareTotal !== money_cents((string)$source['total_amount'])) throw new DomainException('Published PAOS student shares do not match the group assessment total.');
    $subjectUnits = $source['subject_units'] ?? $source['curriculum_units'] ?? null;
    $formulaSnapshot = $source['subject_type'] !== null && $subjectUnits !== null
        && $source['number_of_weeks'] !== null && $source['subject_multiplier'] !== null
        && $source['unrounded_total'] !== null;
    if ($formulaSnapshot) {
        $unitsText = rtrim(rtrim((string)$subjectUnits,'0'),'.');
        $formula = $source['subject_type'] . '. PHP ' . paos_money($source['rate_amount'])
            . ' × ' . $unitsText . ' × ' . (int)$source['number_of_weeks']
            . ' × ' . number_format((float)$source['subject_multiplier'],2,'.','');
        $shareCounts = [];
        foreach ($shares as $share) {
            $cents = money_cents((string)$share['amount']);
            $shareCounts[$cents] = ($shareCounts[$cents] ?? 0) + 1;
        }
        $allocation = [];
        foreach ($shareCounts as $cents=>$number) $allocation[] = 'PHP ' . paos_money(cents_decimal((int)$cents)) . ' × ' . $number;
        $perStudent = 'Individual payable amounts: ' . implode('; ',$allocation) . '.';
    } else {
        // Historical assessments remain readable from their stored legacy fields.
        $formula = $source['rate_basis'] === 'hourly'
            ? 'Hourly rate PHP ' . paos_money($source['rate_amount']) . ' × ' . paos_money($source['teaching_hours']) . ' applicable instructional hours'
            : 'Fixed instructor compensation PHP ' . paos_money($source['rate_amount']);
        $perStudent = 'Individual student assessments are listed beside each petitioner below.';
    }
    return [
        'rate_basis'=>$source['rate_basis'],'rate_amount'=>$source['rate_amount'],
        'teaching_hours'=>$source['teaching_hours'] ?? null,'total_amount'=>$source['total_amount'],
        'subject_type'=>$formulaSnapshot ? $source['subject_type'] : null,
        'subject_units'=>$formulaSnapshot ? $subjectUnits : null,
        'number_of_weeks'=>$formulaSnapshot ? (int)$source['number_of_weeks'] : null,
        'subject_multiplier'=>$formulaSnapshot ? $source['subject_multiplier'] : null,
        'unrounded_total'=>$formulaSnapshot ? $source['unrounded_total'] : null,
        'student_count'=>(int)$source['student_count'],'formula'=>$formula,
        'per_student'=>$perStudent,'shares'=>array_column($shares,'amount'),
        'published_at'=>$source['published_at'] ?? null,'approved_at'=>$source['approval_at'] ?? null,
    ];
}

function paos_snapshot_for_stage(int $groupId, int $step, string $controlNo, array $source, ?array $prior): array {
    $data = $prior ?? paos_initial_snapshot($groupId,$controlNo);
    $data['version_no'] = (int)($source['version_no'] ?? $step);
    $data['workflow_stage'] = $step;
    $data['document_date'] = $source['action_at'];
    $data['stage_actor'] = $source['actor_name'];
    $data['stage_acted_at'] = $source['action_at'];
    $data['remarks'][$step] = $source['remarks'] ?? $source['approval_remarks'] ?? '';
    $names = [1=>'department_head',2=>'accounting',3=>'campus_director',4=>'vpaa',5=>'university_president'];
    if ($step !== 2 || !empty($source['approval_id'])) {
        $data['signatories'][$names[$step]] = $source['actor_name'];
        $data['signatory_dates'][$names[$step]] = $source['action_at'];
    }
    if ($step === 2) {
        $shares = query("SELECT st.student_number,fa.amount FROM fee_assessments fa
            JOIN petitions p ON p.petition_id=fa.petition_id JOIN students st ON st.student_id=p.student_id
            WHERE p.group_id=? AND fa.group_assessment_id=? AND fa.status='issued' ORDER BY p.petition_id",
            [$groupId,$source['group_assessment_id']])->fetchAll();
        if (count($shares) !== count($data['petitioners'])) throw new DomainException('Published PAOS shares do not match the petitioner list.');
        $data['petitioners'] = array_map(static function (array $petitioner, array $share): array {
            if ((string)$petitioner['student_number'] !== (string)$share['student_number']) {
                throw new DomainException('Published PAOS assessment order does not match the approved petitioner list.');
            }
            $petitioner['assessment_amount'] = $share['amount'];
            return $petitioner;
        }, $data['petitioners'], $shares);
        $data['finance'] = paos_financial_snapshot($source,$shares);
    }
    return $data;
}

function paos_create_registry(int $groupId): ?array {
    $pdo = db(); $pdo->beginTransaction();
    try {
        $group = query('SELECT group_id,status FROM petition_groups WHERE group_id=? FOR UPDATE',[$groupId])->fetch();
        if (!$group) throw new DomainException('Petition group not found.');
        if (in_array($group['status'],['rejected','cancelled'],true)) { $pdo->commit(); return null; }
        $existing = paos_document($groupId);
        if ($existing) { $pdo->commit(); return $existing; }
        if (!paos_source($groupId,1)) { $pdo->commit(); return null; }
        query('INSERT INTO paos_documents (group_id) VALUES (?)',[$groupId]);
        $id = (int)$pdo->lastInsertId();
        $control = sprintf('EVSU-PAOS-%s-%06d',gmdate('Y'),$id);
        query('UPDATE paos_documents SET control_no=? WHERE paos_id=?',[$control,$id]);
        $actor = current_user();
        audit('paos_registered',$actor ? (int)$actor['user_id'] : null,$groupId,$control);
        $pdo->commit();
        return paos_document($groupId);
    } catch (PDOException $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ((string)$error->getCode() === '23000' && ($existing = paos_document($groupId))) return $existing;
        throw $error;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function paos_generate_stage(int $groupId, int $step, bool $accountingApprovalRevision = false): ?array {
    if ($step < 1 || $step > 5) throw new InvalidArgumentException('Invalid PAOS stage.');
    $document = paos_document($groupId);
    if (!$document && $step !== 1) return null; // Existing historical groups need controlled review.
    if (!$document) $document = paos_create_registry($groupId);
    if (!$document) return null;
    $paosId = (int)$document['paos_id'];
    $pdo = db(); $pdo->beginTransaction();
    $path = null;
    try {
        $document = query('SELECT * FROM paos_documents WHERE paos_id=? FOR UPDATE',[$document['paos_id']])->fetch();
        if (!$document) throw new DomainException('PAOS registry record not found.');
        $existing = query('SELECT version_no FROM paos_document_versions WHERE paos_id=? AND workflow_stage=? ORDER BY version_no DESC LIMIT 1',
            [$document['paos_id'],$step])->fetch();
        if ($existing && !$accountingApprovalRevision) { $pdo->commit(); return paos_document($groupId); }
        if (in_array($document['status'],['rejected','cancelled','finalized'],true)) throw new DomainException('PAOS document is closed.');
        if ($accountingApprovalRevision) {
            if ($step !== 2 || !$existing || (int)$document['current_stage'] !== 2) throw new DomainException('Accounting PAOS revision is not available at this stage.');
        } elseif ((int)$document['current_stage'] !== $step-1) {
            throw new DomainException('The preceding PAOS version must be generated first.');
        }
        if ($document['status'] === 'generation_failed' && (int)($document['pending_stage'] ?? 0) !== $step) {
            throw new DomainException('Retry the pending PAOS generation before requesting another stage.');
        }
        $source = paos_source($groupId,$step);
        if (!$source) throw new DomainException('The committed approval or certified assessment is missing.');
        if ($step === 1 && empty($source['approval_id'])) throw new DomainException('Department Head approval is required.');
        if ($accountingApprovalRevision && empty($source['approval_id'])) throw new DomainException('The committed Accounting approval is missing.');
        if ($step === 2 && !empty($source['approval_id']) && !group_fully_paid($groupId)) throw new DomainException('Full payment is required before recording Accounting approval in PAOS.');
        if ($accountingApprovalRevision && query('SELECT 1 FROM paos_document_versions WHERE approval_id=?',[$source['approval_id']])->fetchColumn()) {
            $pdo->commit();
            return paos_document($groupId);
        }
        if ($step >= 3 && !approved_workflow_prefix($groupId,$step-1)) throw new DomainException('Required previous approvals are incomplete.');
        if ($step >= 3 && !group_fully_paid($groupId)) throw new DomainException('Full payment is required before this PAOS stage.');
        $prior = null;
        if ($step > 1) {
            $row = query('SELECT data_snapshot FROM paos_document_versions WHERE paos_id=? ORDER BY version_no DESC LIMIT 1',
                [$document['paos_id']])->fetch();
            if (!$row) throw new DomainException('Previous PAOS snapshot is unavailable.');
            $prior = json_decode($row['data_snapshot'],true,512,JSON_THROW_ON_ERROR);
        }
        $nextVersion = (int)$document['current_version'] + 1;
        $source['version_no'] = $nextVersion;
        $snapshot = paos_snapshot_for_stage($groupId,$step,$document['control_no'],$source,$prior);
        $bytes = paos_render_pdf($snapshot);
        if (!str_starts_with($bytes,'%PDF-')) throw new RuntimeException('PAOS generator returned an invalid PDF.');
        $directory = paos_storage_directory();
        $key = bin2hex(random_bytes(24)) . '.pdf';
        $temporary = $directory . '/' . $key . '.tmp';
        $path = $directory . '/' . $key;
        if (file_put_contents($temporary,$bytes,LOCK_EX) !== strlen($bytes) || !rename($temporary,$path)) {
            @unlink($temporary);
            throw new RuntimeException('PAOS PDF could not be stored.');
        }
        @chmod($path,0600);
        query('INSERT INTO paos_document_versions (paos_id,version_no,workflow_stage,approval_id,group_assessment_id,actor_user_id,actor_name,approved_at,data_snapshot,file_key,mime_type,file_size,sha256)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',[
            $document['paos_id'],$nextVersion,$step,$source['approval_id'] ?? null,$source['group_assessment_id'] ?? null,
            $source['user_id'],$source['actor_name'],$source['action_at'],
            json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$key,'application/pdf',strlen($bytes),hash('sha256',$bytes),
        ]);
        query('UPDATE paos_documents SET current_version=?,current_stage=?,pending_stage=NULL,last_error=NULL,status=?,finalized_at=IF(?=5,UTC_TIMESTAMP(),NULL) WHERE paos_id=?',
            [$nextVersion,$step,$step===5?'finalized':'in_progress',$step,$document['paos_id']]);
        audit('paos_version_generated',(int)$source['user_id'],$groupId,'version '.$nextVersion.' stage '.$step);
        $pdo->commit();
        return paos_document($groupId);
    } catch (DomainException|InvalidArgumentException $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($path && is_file($path)) @unlink($path);
        throw $error;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($path && is_file($path)) @unlink($path);
        try {
            query("UPDATE paos_documents SET status='generation_failed',pending_stage=?,last_error='PDF generation failed. An authorized retry is available.',updated_at=UTC_TIMESTAMP() WHERE paos_id=?",
                [$step,$paosId]);
            $actor = current_user();
            audit('paos_generation_failed',$actor ? (int)$actor['user_id'] : null,$groupId,'stage '.$step);
        } catch (Throwable $recordError) {
            error_log('PAOS failure state could not be recorded: ' . get_class($recordError));
        }
        throw $error;
    }
}

function paos_after_stage(int $groupId, int $step): ?array {
    if (!paos_available()) return null;
    try {
        $document = paos_document($groupId);
        if (!$document && $step !== 1) return null;
        for ($next=(int)($document['current_stage'] ?? 0)+1;$next<=$step;$next++) {
            $document = paos_generate_stage($groupId,$next);
            if (!$document) return null;
        }
        if ((int)$step === 5 && $document && paos_final_v6_verified($document)) {
            // Notification delivery is deliberately gated by institutional privacy authorization.
            if (paos_student_distribution_enabled()) paos_notify_finalized_students($groupId);
        }
        return $document;
    } catch (Throwable $error) {
        error_log('PAOS generation failed for group ' . $groupId . ', stage ' . $step . ': ' . get_class($error));
        return paos_document($groupId);
    }
}

/** Full group PAOS distribution needs explicit institutional privacy approval. */
function paos_student_distribution_enabled(): bool {
    return function_exists('env') && env('PAOS_STUDENT_FULL_DOCUMENT_DISTRIBUTION','0') === '1';
}

function paos_final_v6_verified(array $document): bool {
    if (($document['status'] ?? '') !== 'finalized' || (int)($document['current_version'] ?? 0) !== 6
        || (int)($document['current_stage'] ?? 0) !== 5) return false;
    $groupId = (int)$document['group_id'];
    if (!approved_workflow_prefix($groupId,5) || !group_fully_paid($groupId)) return false;
    $version = paos_version((int)$document['paos_id'],6);
    if (!$version || (int)$version['workflow_stage'] !== 5 || $version['mime_type'] !== 'application/pdf') return false;
    try { paos_version_file($version); } catch (Throwable) { return false; }
    return true;
}

/** Retry-safe per-student notification delivery. A later finalization retry or My Petitions visit can recover gaps. */
function paos_notify_finalized_students(int $groupId): int {
    if (!paos_student_distribution_enabled()) return 0;
    $document = paos_document($groupId);
    if (!$document || !paos_final_v6_verified($document)) return 0;
    $identity = academic_identity_sql('s','d','g');
    $group = query("SELECT g.group_id,g.status,g.reference_no,{$identity['code']} AS subject_code,{$identity['title']} AS subject_title,
            pd.control_no,pd.finalized_at
        FROM petition_groups g JOIN subjects s ON s.subject_id=g.subject_id {$identity['join']}
        JOIN paos_documents pd ON pd.group_id=g.group_id WHERE g.group_id=?",[$groupId])->fetch();
    if (!$group || $group['status'] !== 'approved') return 0;
    $recipients = query("SELECT p.petition_id,p.student_id,st.user_id
        FROM petition_group_members gm JOIN petitions p ON p.petition_id=gm.petition_id AND p.group_id=gm.group_id AND p.student_id=gm.student_id
        JOIN students st ON st.student_id=p.student_id JOIN users u ON u.user_id=st.user_id
        WHERE gm.group_id=? AND p.status='approved' AND u.is_active=1 AND u.role='student' AND st.is_deleted=0
          AND EXISTS (SELECT 1 FROM student_term_enrollments en WHERE en.student_id=p.student_id AND en.status='enrolled')
        ORDER BY p.petition_id",[$groupId])->fetchAll();
    $created = 0;
    foreach ($recipients as $recipient) {
        $message = 'Your petition for ' . $group['subject_code'] . ' — ' . $group['subject_title']
            . " has received final approval from the University President.\n\n"
            . "Your official finalized PAOS Form is available in My Petitions.\n\n"
            . 'Subject Code: ' . $group['subject_code'] . "\nSubject Title: " . $group['subject_title']
            . "\nPAOS Control Number: " . $group['control_no']
            . "\nFinal Approval Date: " . app_display_datetime((string)$group['finalized_at']) . "\nPetition Status: Fully Approved";
        $eventKey = 'paos-v6-' . (int)$document['paos_id'] . '-' . (int)$recipient['user_id'];
        $insert = query("INSERT INTO notifications
            (user_id,notification_type,title,message,group_id,petition_id,event_key)
            VALUES (?,'paos_final_approval','Your Petition Has Been Fully Approved!',?,?,?,?)
            ON DUPLICATE KEY UPDATE notification_id=notification_id",
            [(int)$recipient['user_id'],$message,$groupId,(int)$recipient['petition_id'],$eventKey]);
        $created += $insert->rowCount() === 1 ? 1 : 0;
    }
    return $created;
}

function paos_student_final_document(array $user, int $groupId, bool $requireDistribution = true): ?array {
    if (($user['role'] ?? '') !== 'student' || empty($user['is_active'])
        || ($requireDistribution && !paos_student_distribution_enabled())) return null;
    $document = paos_document($groupId);
    if (!$document || !paos_final_v6_verified($document)) return null;
    $member = query("SELECT 1 FROM petition_group_members gm
        JOIN petitions p ON p.petition_id=gm.petition_id AND p.group_id=gm.group_id AND p.student_id=gm.student_id
        JOIN students st ON st.student_id=p.student_id JOIN users u ON u.user_id=st.user_id
        JOIN petition_groups g ON g.group_id=gm.group_id
        WHERE gm.group_id=? AND u.user_id=? AND u.is_active=1 AND u.role='student' AND st.is_deleted=0
          AND p.status='approved' AND g.status='approved'
          AND EXISTS (SELECT 1 FROM student_term_enrollments en WHERE en.student_id=p.student_id AND en.status='enrolled') LIMIT 1",[$groupId,(int)$user['user_id']])->fetchColumn();
    if (!$member) return null;
    $version = paos_version((int)$document['paos_id'],6);
    return $version ? ['document'=>$document,'version'=>$version] : null;
}

function paos_mark_closed(int $groupId, string $status, string $reason = ''): void {
    if (!paos_available()) return;
    if (!in_array($status,['rejected','cancelled'],true)) throw new InvalidArgumentException('Invalid PAOS closure status.');
    $document = paos_document($groupId);
    if (!$document) return;
    $actor = current_user();
    $reason = mb_substr(trim($reason),0,500);
    query('UPDATE paos_documents SET status=?,pending_stage=NULL,last_error=NULL,closed_at=UTC_TIMESTAMP(),closed_by_user_id=?,closure_reason=? WHERE paos_id=?',
        [$status,$actor ? (int)$actor['user_id'] : null,$reason !== '' ? $reason : null,$document['paos_id']]);
    audit('paos_'.$status,$actor ? (int)$actor['user_id'] : null,$groupId,$reason !== '' ? $reason : null);
}

function paos_after_decision(int $groupId, int $step, string $decision, string $reason = ''): void {
    try {
        if ($decision === 'approved' && $step === 2) paos_refresh_accounting_approval($groupId);
        elseif ($decision === 'approved') paos_after_stage($groupId,$step);
        elseif ($decision === 'rejected') paos_mark_closed($groupId,'rejected',$reason);
    } catch (Throwable $error) {
        error_log('PAOS post-approval processing failed for group ' . $groupId . ': ' . get_class($error));
    }
}

function paos_refresh_accounting_approval(int $groupId): ?array {
    $document = paos_document($groupId);
    if (!$document || (int)$document['current_stage'] < 2) return paos_after_stage($groupId,2);
    return paos_generate_stage($groupId,2,true);
}

function paos_retry(int $groupId): array {
    $document = paos_document($groupId);
    if (!$document) throw new DomainException('No PAOS document is registered for this petition group.');
    if ($document['status'] !== 'generation_failed') throw new DomainException('This PAOS document is not awaiting generation retry.');
    $step = (int)($document['pending_stage'] ?? 0);
    if ($step < 1 || $step > 5) throw new DomainException('The pending PAOS stage is invalid.');
    $accountingRevision = $step === 2 && (int)$document['current_stage'] === 2
        && (bool)query("SELECT 1 FROM petition_approvals WHERE group_id=? AND sequence_no=2 AND approval_role='accounting' AND status='approved'",[$groupId])->fetchColumn();
    $result = paos_generate_stage($groupId,$step,$accountingRevision);
    if ($step === 1 && $result && query("SELECT 1 FROM petition_approvals WHERE group_id=? AND sequence_no=2 AND approval_role='accounting' AND status='approved'",[$groupId])->fetchColumn()) {
        $result = paos_after_stage($groupId,2) ?? $result;
    }
    if (!$result || $result['status'] === 'generation_failed') throw new RuntimeException('PAOS generation failed again. The committed approval was not repeated.');
    return $result;
}

function paos_can_view(array $user, int $groupId): bool {
    $role = $user['role'];
    if ($role === 'student') return paos_student_final_document($user,$groupId) !== null;
    if ($role === 'faculty') return false;
    $group = query('SELECT g.group_id,s.department_id FROM petition_groups g JOIN subjects s ON s.subject_id=g.subject_id WHERE g.group_id=?',[$groupId])->fetch();
    if (!$group) return false;
    if ($role === 'superadmin') return true;
    if ($role === 'accounting') {
        // Accounting reviews the generated PAOS before preparing or publishing an assessment.
        return (bool)query('SELECT 1 FROM paos_documents WHERE group_id=? AND current_version>0',[$groupId])->fetchColumn();
    }
    if ($role === 'department_head') return (int)profile($user)['department_id'] === (int)$group['department_id'];
    if (in_array(workflow_step_for_role($role),[3,4,5],true)) {
        return executive_group_visibility($user,$groupId)['can_view'];
    }
    return false;
}

function paos_can_manage(array $user): bool {
    return in_array($user['role'],['department_head','accounting','superadmin'],true);
}

function paos_can_retry(array $user, array $document): bool {
    if (!paos_can_manage($user)) return false;
    return paos_can_view($user,(int)$document['group_id']);
}

function paos_registry(array $user, string $search = '', int $page = 1, int $perPage = 15): array {
    $where = [];
    $params = [];
    if ($user['role'] === 'department_head') {
        $where[] = 's.department_id=?';
        $params[] = (int)profile($user)['department_id'];
    } elseif (in_array(workflow_step_for_role($user['role']),[3,4,5],true)) {
        $allowed = array_column(executive_approval_dashboard($user['role'])['groups'],'group_id');
        $where[] = $allowed ? 'g.group_id IN ('.implode(',',array_fill(0,count($allowed),'?')).')' : '1=0';
        $params = array_map('intval',$allowed);
    } elseif (!in_array($user['role'],['accounting','superadmin'],true)) {
        throw new DomainException('You are not authorized to view the PAOS registry.');
    }
    if ($search !== '') {
        $where[] = 'd.control_no=?';
        $params[] = $search;
    }
    $whereSql = $where ? ' WHERE ' . implode(' AND ',$where) : '';
    $total = (int)query("SELECT COUNT(*) FROM paos_documents d
        JOIN petition_groups g ON g.group_id=d.group_id
        JOIN subjects s ON s.subject_id=g.subject_id
        " . $whereSql,$params)->fetchColumn();
    $page = max(1,$page);
    $perPage = max(1,min(50,$perPage));
    $offset = ($page-1)*$perPage;
    $rows = query("SELECT d.*,rev.data_snapshot,
        (SELECT MIN(v.generated_at) FROM paos_document_versions v WHERE v.paos_id=d.paos_id) AS first_generated_at
        FROM paos_documents d
        JOIN petition_groups g ON g.group_id=d.group_id
        JOIN subjects s ON s.subject_id=g.subject_id
        LEFT JOIN paos_document_versions rev ON rev.paos_id=d.paos_id AND rev.version_no=d.current_version" . $whereSql . "
        ORDER BY d.updated_at DESC,d.paos_id DESC LIMIT {$perPage} OFFSET {$offset}",$params)->fetchAll();
    return ['rows'=>array_map('paos_snapshot_display',$rows),'total'=>$total,'page'=>$page,'per_page'=>$perPage,'pages'=>max(1,(int)ceil($total/$perPage))];
}

function paos_verify_control(string $controlNo): array {
    $controlNo = strtoupper(trim($controlNo));
    if ($controlNo === '' || !preg_match('/^EVSU-PAOS-[0-9]{4}-[0-9]{6}$/D',$controlNo)) {
        return ['result'=>'not_found','label'=>'Not found','document'=>null];
    }
    $document = paos_document_by_control($controlNo);
    if (!$document) return ['result'=>'not_found','label'=>'Not found','document'=>null];
    $result = match ($document['status']) {
        'finalized'=>'fully_approved',
        'rejected'=>'rejected',
        'cancelled'=>'cancelled',
        default=>'incomplete',
    };
    $labels = ['fully_approved'=>'Registered and fully approved','incomplete'=>'Registered but incomplete','rejected'=>'Rejected','cancelled'=>'Cancelled'];
    return ['result'=>$result,'label'=>$labels[$result],'document'=>$document];
}

function paos_version_file(array $version): string {
    $key = (string)($version['file_key'] ?? '');
    if (!preg_match('/^[a-f0-9]{48}\.pdf$/D',$key)) throw new RuntimeException('Stored PAOS file reference is invalid.');
    $directory = paos_storage_directory(false);
    $path = $directory . '/' . $key;
    $real = realpath($path);
    if ($real === false || !is_file($real) || !str_starts_with(str_replace('\\','/',$real),str_replace('\\','/',$directory) . '/')) {
        throw new RuntimeException('Stored PAOS file is unavailable.');
    }
    if (!hash_equals((string)$version['sha256'],hash_file('sha256',$real))) {
        throw new RuntimeException('Stored PAOS file failed its integrity check.');
    }
    return $real;
}
