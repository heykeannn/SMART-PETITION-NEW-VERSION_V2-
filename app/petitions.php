<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/campus_scope.php';
require_once __DIR__ . '/petition_grade_record.php';
require_once __DIR__ . '/group_accounting.php';
require_once __DIR__ . '/curriculum_management.php';
require_once __DIR__ . '/petition_batches.php';
function available_offerings(array $student, bool $includePreparation = false): array {
    return student_curriculum_petition_subjects((int)($student['student_id'] ?? 0), $includePreparation);
}
function petition_submission_schema_ready(): bool {
    return query("SELECT IS_NULLABLE FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='petitions' AND column_name='declared_grade'")->fetchColumn() === 'YES'
        && (bool)query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='petition_prerequisite_evidence'")->fetchColumn()
        && (bool)query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='petition_document_ocr_claims'")->fetchColumn()
        && (bool)query('SELECT 1 FROM schema_versions WHERE version=32')->fetchColumn()
        && superadmin_prerequisite_schema_ready()
        && (bool)query('SELECT 1 FROM schema_versions WHERE version=33')->fetchColumn();
}
function upload_directory(bool $requireWritable = true): string {
    $directory = env('UPLOAD_DIR');
    if ($directory === '' || !is_dir($directory) || ($requireWritable && !is_writable($directory))) throw new RuntimeException('Configure private UPLOAD_DIR.');
    $directory = str_replace('\\', '/', (string)realpath($directory));
    // Fail closed even with Apache AllowOverride disabled. Documents must be outside the web root.
    $roots = [dirname(__DIR__), $_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__)];
    foreach ($roots as $root) {
        $root = rtrim(str_replace('\\', '/', (string)realpath($root)), '/');
        if ($root !== '' && (strcasecmp($directory, $root) === 0 || str_starts_with(strtolower($directory . '/'), strtolower($root . '/')))) throw new RuntimeException('UPLOAD_DIR must be outside the document root.');
    }
    return $directory;
}
/** Mirror existing duplicate/closed-group guards before collecting more evidence. Transactional guards still recheck. */
function petition_submission_blocker(array $student,array $offering): string {
    $subject=(int)$offering['subject_id'];$term=(int)$offering['semester_id'];
    $identity=(int)($offering['program_subject_identity_id']??$offering['curriculum_subject_id']??0);
    $identityColumn=standalone_program_subject_identity_schema_ready()?'program_subject_identity_id':'curriculum_subject_id';
    if(query("SELECT 1 FROM petitions WHERE student_id=? AND subject_id=? AND semester_id=? AND {$identityColumn}=? AND status IN ('pending','under_review','approved') LIMIT 1",[(int)$student['student_id'],$subject,$term,$identity])->fetchColumn())return 'You already have an active petition for this subject and term. Open My Petitions to review it.';
    if(active_petition_subject_schema_ready() && !active_petition_subject_is_open((int)($student['program_id']??0),(int)($subject)))return 'This subject is not open for petitions. Ask Super Admin to open it in Active Petition Subjects.';
    try { petition_open_batch($offering); }
    catch(DomainException $error) { return $error->getMessage(); }
    return '';
}
function save_petition(array $user, array $student, array $fields, array $file, array $prerequisiteFiles = []): int {
    $subject = filter_var($fields['subject'] ?? '', FILTER_VALIDATE_INT);
    if (!$subject) throw new DomainException('Select a subject.');
    $resolvedOffering=petition_application_offering($student,$fields);
    $submissionBlocker=petition_submission_blocker($student,$resolvedOffering);
    if($submissionBlocker!=='')throw new DomainException($submissionBlocker);
    $term=(int)$resolvedOffering['semester_id'];
    $academicYear=(string)$resolvedOffering['academic_year'];
    if (!empty($fields['semester']) && (int)$fields['semester']!==$term) throw new DomainException('The selected subject no longer matches its active petition period.');
    if (!empty($fields['academic_year']) && (string)$fields['academic_year']!==$academicYear) throw new DomainException('The selected subject no longer matches its active petition period.');
    [$size,$mime,$extension] = petition_grade_file($file);
    $manualReview = (string)($fields['manual_review'] ?? '') === '1';
    if($manualReview)throw new DomainException('Check a readable target grade record before submitting.');
    $receipt = $_SESSION['petition_grade_check'] ?? [];
    $uploadHash = hash_file('sha256',$file['tmp_name']);
    if (!$manualReview && (($receipt['student'] ?? null) !== (int)$student['student_id'] || ($receipt['hash'] ?? '') !== $uploadHash
        || ($receipt['preliminary']['state'] ?? '') !== 'failed_target')) {
        throw new DomainException('Check your grade record before submitting.');
    }
    $storageKey = bin2hex(random_bytes(24)) . '.' . $extension;
    $target = upload_directory() . '/' . $storageKey;
    $pdo = db(); $pdo->beginTransaction(); $movedFiles = [];
    try {
        // Share the configuration editor's program lock before reading the current graph.
        query('SELECT program_id FROM programs WHERE program_id=? FOR UPDATE',[(int)$student['program_id']])->fetchColumn();
        if (!query("SELECT 1 FROM student_term_enrollments WHERE student_id=? AND status='enrolled' LIMIT 1 FOR UPDATE",[(int)$student['student_id']])->fetchColumn())
            throw new DomainException('Your academic enrollment must be verified before submitting a petition.');
        // The offering row serializes group formation and simultaneous submissions.
        $standalone = standalone_program_subject_identity_schema_ready();
        $offering = $standalone
            ? query('SELECT o.* FROM program_subject_identity_offerings o WHERE o.program_subject_identity_id=? AND o.semester_id=? FOR UPDATE', [(int)($fields['program_subject_identity_id'] ?? $fields['curriculum_subject_id'] ?? 0),$term])->fetch()
            : query('SELECT * FROM subject_offerings WHERE subject_id=? AND semester_id=? FOR UPDATE', [$subject, $term])->fetch();
        $eligibleRow = null;
        $requestedCurriculumSubjectId = filter_var($fields['program_subject_identity_id'] ?? $fields['curriculum_subject_id'] ?? '', FILTER_VALIDATE_INT) ?: 0;
        $matchingSubjectRows = array_values(array_filter(student_curriculum_petition_subjects((int)$student['student_id'],true), static fn(array $candidate): bool => (int)$candidate['subject_id'] === $subject && (int)$candidate['semester_id'] === $term));
        if ($requestedCurriculumSubjectId > 0) {
            foreach ($matchingSubjectRows as $candidate) {
                $candidateIdentity = (int)($candidate['program_subject_identity_id'] ?? $candidate['curriculum_subject_id'] ?? 0);
                if ($candidateIdentity === $requestedCurriculumSubjectId) { $eligibleRow = $candidate; break; }
            }
        } elseif (count($matchingSubjectRows) === 1) {
            // Retain compatibility for a single, unambiguous legacy identity.
            $eligibleRow = $matchingSubjectRows[0];
        }
        if (!$offering || !$eligibleRow) throw new DomainException('This subject/term is unavailable for your verified enrollment and program.');
        if (!hash_equals((string)$eligibleRow['academic_year'], $academicYear)) throw new DomainException('The selected academic year does not match this petition term.');
        if (!petition_submission_schema_ready()) {
            throw new DomainException('Petition submission is temporarily unavailable. Please contact the academic office.');
        }
        $curriculumSubjectId = (int)($eligibleRow['curriculum_subject_id'] ?? 0);
        $standaloneIdentityId = (int)($eligibleRow['program_subject_identity_id'] ?? ($standalone ? $curriculumSubjectId : 0));
        $preliminaryEligibility = petition_preliminary_application_eligibility($eligibleRow,(int)$student['student_id']);
        if (!$preliminaryEligibility['eligible']) throw new DomainException($preliminaryEligibility['message'] ?: 'This subject is not ready for petition submission.');
        if ($manualReview) {
            $manualCode = trim((string)($fields['manual_subject_code'] ?? ''));
            $manualTitle = trim((string)($fields['manual_subject_title'] ?? ''));
            $manualGrade = strtoupper(str_replace(',', '.', trim((string)($fields['manual_grade'] ?? ''))));
            if (petition_grade_normalize_code($manualCode) !== petition_grade_normalize_code((string)$eligibleRow['subject_code'])
                || petition_grade_normalize_text($manualTitle) !== petition_grade_normalize_text((string)$eligibleRow['subject_name'])
                || !preg_match('/^(?:\d{1,2}(?:\.\d{1,2})?|INC|DRP|PASS(?:ED)?|FAIL(?:ED)?)$/D', $manualGrade)) {
                throw new DomainException('Correct the visible row to match the exact selected subject and enter its readable grade.');
            }
            $manualYear = trim((string)($fields['manual_record_year'] ?? ''));
            $manualSemester = trim((string)($fields['manual_record_semester'] ?? ''));
            $manualCompletion = strtoupper(str_replace(',', '.', trim((string)($fields['manual_completion_grade'] ?? ''))));
            if ($manualCompletion !== '' && !preg_match('/^(?:\d{1,2}(?:\.\d{1,2})?|INC|DRP|PASS(?:ED)?|FAIL(?:ED)?)$/D', $manualCompletion)) {
                throw new DomainException('Check the optional completion grade shown in the screenshot.');
            }
            if (($manualYear !== '' && !preg_match('/^20\d{2}-20\d{2}$/D',$manualYear)) || mb_strlen($manualSemester)>30) {
                throw new DomainException('Check the optional academic year and semester shown in the screenshot.');
            }
            $receipt = ['student'=>(int)$student['student_id'],'subject'=>$subject,'identity'=>$standalone?$standaloneIdentityId:$curriculumSubjectId,
                'term'=>$term,'code'=>$eligibleRow['subject_code'],'title'=>$eligibleRow['subject_name'],'hash'=>$uploadHash,
                'manual'=>true,'record'=>['grade'=>$manualGrade,'year'=>$manualYear,'semester'=>$manualSemester,
                    'completion_grade'=>$manualCompletion,
                    'review'=>'Pending authorized academic verification','source'=>'student_manual_transcription']];
        }
        $receiptIdentity = (int)($receipt['identity'] ?? $receipt['curriculum'] ?? 0);
        if ($receipt['subject'] !== $subject || $receiptIdentity !== ($standalone ? $standaloneIdentityId : $curriculumSubjectId) || $receipt['term'] !== $term || $receipt['code'] !== $eligibleRow['subject_code'] || $receipt['title'] !== $eligibleRow['subject_name']) throw new DomainException('Check your grade record for this subject and term.');
        $requiredPrerequisites=[];$verifiedPrerequisiteProofIds=[];
        foreach($eligibleRow['direct_prerequisite_items'] ?? [] as $item) {
            $prerequisiteId=(int)$item['curriculum_subject_id'];
            if (($item['completion_state'] ?? '') === 'passed') {
                $verifiedPrerequisiteProofIds[$prerequisiteId]=academic_evidence_verified_subject_proof_id((int)$student['student_id'],$prerequisiteId);
                if(!$verifiedPrerequisiteProofIds[$prerequisiteId])throw new DomainException('A previously verified prerequisite is missing its linked original evidence. Contact the academic office.');
                continue;
            }
            $requiredPrerequisites[$prerequisiteId]=$item;
        }
        $providedIds=array_map('intval',array_keys($prerequisiteFiles)); sort($providedIds);
        $requiredIds=array_map('intval',array_keys($requiredPrerequisites)); sort($requiredIds);
        if($providedIds!==$requiredIds) throw new DomainException('Upload preliminary passing evidence for each prerequisite that is not already verified as passed.');
        $prerequisiteChecks=$_SESSION['petition_prerequisite_checks'] ?? [];
        foreach($requiredPrerequisites as $prerequisiteId=>$item) {
            if(!petition_prerequisite_identity_is_resolved_for_evidence($eligibleRow,$item,(int)$student['student_id'])) throw new DomainException('A prerequisite subject identity is ambiguous or conflicting. Contact the academic office.');
            $proofFile=$prerequisiteFiles[$prerequisiteId];
            [$proofSize]=$proofMeta=petition_grade_file($proofFile);
            $proofHash=hash_file('sha256',$proofFile['tmp_name']);
            $check=$prerequisiteChecks[$prerequisiteId] ?? [];
            $expectedBinding=['student'=>(int)$student['student_id'],'subject'=>$subject,'term'=>$term,'identity'=>$standalone?$standaloneIdentityId:$curriculumSubjectId,
                'academic_year'=>$eligibleRow['academic_year'],'prerequisite'=>$prerequisiteId,'hash'=>$proofHash,'target_hash'=>$receipt['hash']];
            if(($check['binding'] ?? null)!==$expectedBinding || ($check['preliminary']['state'] ?? '')!=='passed'
                || !hash_equals((string)($check['token'] ?? ''),(string)($fields['prerequisite_receipts'][$prerequisiteId] ?? ''))) {
                throw new DomainException('Recheck the same prerequisite file before submitting the petition.');
            }
            $prerequisiteFiles[$prerequisiteId]['validated_size']=$proofSize;
            $prerequisiteFiles[$prerequisiteId]['validated_mime']=$proofMeta[1];
            $prerequisiteFiles[$prerequisiteId]['validated_extension']=$proofMeta[2];
            $prerequisiteFiles[$prerequisiteId]['validated_hash']=$proofHash;
            $prerequisiteFiles[$prerequisiteId]['claim']=$check['record'];
        }
        $curriculumSubjectDb = (!$standalone && $curriculumSubjectId > 0) ? $curriculumSubjectId : null;
        // Batch selection is authorized by Super Admin, never created by student submission.
        // Recheck after taking the program/offering locks to prevent stale or duplicate applications.
        $submissionBlocker=petition_submission_blocker($student,$eligibleRow);
        if($submissionBlocker!=='')throw new DomainException($submissionBlocker);
        $group=petition_open_batch($eligibleRow,true);
        if (!in_array($group['status'], ['pending','under_review'], true)) throw new DomainException('This petition group is no longer accepting submissions.');
        if (query("SELECT 1 FROM petition_approvals WHERE group_id=? AND sequence_no=1 AND status='approved' FOR UPDATE", [$group['group_id']])->fetchColumn()) throw new DomainException('This petition group is no longer accepting submissions after Department Head approval.');
        query('INSERT INTO petitions (reference_no, group_id, student_id, subject_id, curriculum_subject_id, program_subject_identity_id, semester_id, declared_grade, reason) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', ['EVSU-P-' . strtoupper(bin2hex(random_bytes(6))), $group['group_id'], $student['student_id'], $subject, $curriculumSubjectDb, $standalone?$standaloneIdentityId:null, $term, null, null]);
        $id = (int)$pdo->lastInsertId();
        if($standalone){
            $configurationId=(int)($eligibleRow['prerequisite_configuration_id']??0);
            if(!$configurationId)throw new DomainException('Prerequisites have not been configured for this subject.');
            query('UPDATE petitions SET prerequisite_configuration_id=? WHERE petition_id=?',[$configurationId,$id]);
        }
        query('INSERT INTO petition_group_members (group_id, student_id, petition_id) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE petition_id=VALUES(petition_id), joined_at=UTC_TIMESTAMP()', [$group['group_id'], $student['student_id'], $id]);
        $original = mb_substr(basename(str_replace('\\', '/', (string)$file['name'])), 0, 255);
        query('INSERT INTO petition_documents (petition_id, storage_key, original_filename, mime_type, file_size, sha256) VALUES (?, ?, ?, ?, ?, ?)', [$id, $storageKey, $original, $mime, $size, $receipt['hash']]);
        $documentId = (int)$pdo->lastInsertId();
        if (is_array($receipt['record'] ?? null)) {
            // This records extraction lifecycle only; document.status remains pending for authorized review.
            if (!empty($receipt['manual'])) {
                query("UPDATE petition_documents SET ocr_status='failed' WHERE document_id=?",[$documentId]);
                $reviewAudit = ['document_id'=>$documentId,'sha256'=>$receipt['hash'],'extraction'=>'manual_transcription',
                    'review_status'=>'pending_authorized_academic_review','transcription'=>[
                        'code'=>$receipt['code'],'title'=>$receipt['title'],'grade'=>$receipt['record']['grade'],
                        'completion_grade'=>$receipt['record']['completion_grade'] ?? '',
                        'academic_year'=>$receipt['record']['year'],'semester'=>$receipt['record']['semester'],
                        'verification_state'=>'unverified_student_entry']];
                audit('petition_grade_manual_review_received',(int)$user['user_id'],$id,json_encode($reviewAudit,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
            } else {
                query("UPDATE petition_documents SET ocr_status='processed' WHERE document_id=?",[$documentId]);
                $targetClaim=array_intersect_key($receipt['record'],array_flip(['code','title','grade','year','semester','section','program','confidence','ambiguous','attempts']));
                query('INSERT INTO petition_document_ocr_claims(document_id,extracted_json) VALUES(?,?)',[$documentId,json_encode($targetClaim,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE)]);
                $ocrAudit = ['document_id'=>$documentId,'extraction'=>'preliminary',
                    'review_status'=>'pending_authorized_academic_review'];
                audit('petition_grade_ocr_extracted',(int)$user['user_id'],$id,json_encode($ocrAudit,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
            }
        }
        $identityColumn=$standalone?'program_subject_identity_id':'curriculum_subject_id';
        foreach($verifiedPrerequisiteProofIds as $prerequisiteId=>$verifiedProofId){
            $verified=query("SELECT p.proof_id FROM academic_proofs p JOIN academic_proof_records pr ON pr.proof_id=p.proof_id
                JOIN student_subject_records r ON r.record_id=pr.record_id AND r.student_id=p.student_id
                WHERE p.proof_id=? AND p.student_id=? AND p.evidence_purpose='subject_record' AND p.verification_status='verified'
                  AND r.{$identityColumn}=? AND r.verification_status='verified' AND r.completion_status='passed' FOR UPDATE",
                [$verifiedProofId,(int)$student['student_id'],$prerequisiteId])->fetchColumn();
            if(!$verified)throw new DomainException('The verified prerequisite changed before submission. Refresh the application and try again.');
            query('INSERT INTO petition_prerequisite_evidence(petition_id,proof_id,program_subject_identity_id,curriculum_subject_id) VALUES(?,?,?,?)',
                [$id,$verifiedProofId,$standalone?$prerequisiteId:null,$standalone?null:$prerequisiteId]);
        }
        foreach($prerequisiteFiles as $prerequisiteId=>$proofFile) {
            $proofId=(int)$prerequisiteId;
            $proofKey=bin2hex(random_bytes(24)).'.'.$proofFile['validated_extension'];
            $proofTarget=upload_directory().'/'.$proofKey;
            query('INSERT INTO academic_proofs(student_id,storage_key,original_filename,mime_type,file_size,sha256,verification_status,evidence_purpose) VALUES(?,?,?,?,?,?,\'pending\',\'subject_record\')',
                [(int)$student['student_id'],$proofKey,mb_substr(basename(str_replace('\\','/',(string)$proofFile['name'])),0,255),$proofFile['validated_mime'],(int)$proofFile['validated_size'],$proofFile['validated_hash']]);
            $proofRecordId=(int)$pdo->lastInsertId();
            if($standalone) query("INSERT INTO student_subject_records(student_id,program_subject_identity_id,completion_status,verification_status,verification_source) VALUES(?,?,'not_started','pending','manual')",[(int)$student['student_id'],$proofId]);
            else query("INSERT INTO student_subject_records(student_id,curriculum_subject_id,completion_status,verification_status,verification_source) VALUES(?,?, 'not_started','pending','manual')",[(int)$student['student_id'],$proofId]);
            $recordId=(int)$pdo->lastInsertId();
            query('INSERT INTO academic_proof_records(proof_id,record_id) VALUES(?,?)',[$proofRecordId,$recordId]);
            query('INSERT INTO petition_prerequisite_evidence(petition_id,proof_id,program_subject_identity_id,curriculum_subject_id) VALUES(?,?,?,?)',
                [$id,$proofRecordId,$standalone?$proofId:null,$standalone?null:$proofId]);
            if(!move_uploaded_file($proofFile['tmp_name'],$proofTarget))throw new RuntimeException('Private prerequisite evidence storage failed.');
            $movedFiles[]=$proofTarget;
            $claimPath=$proofTarget.'.claim.json';
            $claimJson=json_encode($proofFile['claim'],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
            if(strlen($claimJson)>65536||file_put_contents($claimPath,$claimJson,LOCK_EX)!==strlen($claimJson))throw new RuntimeException('Private prerequisite evidence summary storage failed.');
            $movedFiles[]=$claimPath;
            if(!chmod($claimPath,0600))throw new RuntimeException('Private prerequisite evidence summary storage failed.');
            audit('petition_prerequisite_evidence_submitted',(int)$user['user_id'],$id,json_encode(['proof_id'=>$proofRecordId,'prerequisite_identity'=>$proofId,'ocr'=>'preliminary','academic_verification'=>'pending'],JSON_THROW_ON_ERROR));
        }
        if (!move_uploaded_file($file['tmp_name'], $target)) throw new RuntimeException('Private file storage failed.');
        $movedFiles[]=$target;
        audit('petition_submitted', (int)$user['user_id'], $id);
        $pdo->commit(); return $id;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        foreach($movedFiles as $movedFile) if(is_file($movedFile)) unlink($movedFile);
        throw $error;
    }
}
function student_petitions(int $studentId): array {
    $identity = academic_identity_sql('s', 'd', 'p');
    return query("SELECT p.*, p.petition_id AS id, g.reference_no AS group_reference_no, {$identity['code']} AS subject_code, {$identity['title']} AS subject_title,
        (SELECT CONCAT(e.first_name,' ',e.last_name) FROM employees e WHERE e.employee_id=g.assigned_faculty_id) AS instructor, t.academic_year, t.semester,
        (SELECT COUNT(*) FROM petition_group_members gm JOIN petitions p2 ON p2.petition_id=gm.petition_id WHERE gm.group_id=p.group_id AND p2.status IN ('pending','under_review','approved')) AS current_petitioners
        FROM petitions p JOIN subjects s ON s.subject_id=p.subject_id {$identity['join']} JOIN petition_groups g ON g.group_id=p.group_id
        JOIN semesters t ON t.semester_id=p.semester_id WHERE p.student_id=? ORDER BY p.created_at DESC", [$studentId])->fetchAll();
}
function department_groups(int $departmentId): array {
    $identity = academic_identity_sql('s', 'd', 'g');
    return query("SELECT g.*, g.group_id AS id, {$identity['code']} AS subject_code, {$identity['title']} AS subject_title,
        (SELECT CONCAT(e.first_name,' ',e.last_name) FROM employees e WHERE e.employee_id=g.assigned_faculty_id) AS instructor,
        (SELECT COUNT(*) FROM petition_group_members gm JOIN petitions p ON p.petition_id=gm.petition_id WHERE gm.group_id=g.group_id AND p.status IN ('pending','under_review','approved')) AS current_petitioners
        FROM petition_groups g JOIN subjects s ON s.subject_id=g.subject_id {$identity['join']} WHERE s.department_id=? ORDER BY g.created_at DESC", [$departmentId])->fetchAll();
}

/**
 * Read-only monitoring list for Super Admin petition management pages.
 * Group status is authoritative for workflow categorization; each petition is
 * returned once so multiple approval records cannot duplicate student rows.
 */
function superadmin_petitions(string $category = 'all'): array {
    $identity = academic_identity_sql('s', 'd', 'p');
    $filters = [
        'all' => '',
        'pending' => " AND g.status IN ('pending','under_review','awaiting_payment')",
        'approved' => " AND g.status IN ('approved','completed')",
        'rejected' => " AND g.status='rejected'",
    ];
    if (!array_key_exists($category, $filters)) throw new InvalidArgumentException('Invalid petition category.');

    $rows = query("SELECT p.petition_id,p.reference_no,p.group_id,p.status AS petition_status,
        g.status AS group_status,{$identity['code']} AS subject_code,{$identity['title']} AS subject_name,
        st.student_number,st.first_name,st.last_name,pr.program_code,
        (SELECT COUNT(*) FROM petition_group_members gm WHERE gm.group_id=g.group_id) AS affected_students,
        COALESCE(ap.completed_step,0) AS completed_step
        FROM petitions p
        JOIN petition_groups g ON g.group_id=p.group_id
        JOIN subjects s ON s.subject_id=p.subject_id {$identity['join']}
        JOIN students st ON st.student_id=p.student_id
        JOIN programs pr ON pr.program_id=st.program_id
        LEFT JOIN (
            SELECT group_id,MAX(CASE WHEN status='approved' THEN sequence_no ELSE 0 END) AS completed_step
            FROM petition_approvals GROUP BY group_id
        ) ap ON ap.group_id=g.group_id
        WHERE 1=1" . $filters[$category] . " ORDER BY p.created_at DESC,p.petition_id DESC")->fetchAll();

    foreach ($rows as &$row) {
        $status = $row['group_status'];
        if ($status === 'rejected') $row['current_stage'] = 'Rejected';
        elseif (in_array($status, ['approved','completed'], true)) $row['current_stage'] = 'Completed';
        elseif ($status === 'awaiting_payment') $row['current_stage'] = 'Awaiting Payment';
        elseif ($status === 'cancelled') $row['current_stage'] = 'Cancelled';
        else {
            $nextStep = (int)$row['completed_step'] + 1;
            $role = workflow_role_for_step($nextStep);
            $row['current_stage'] = $role === 'superadmin'
                ? 'Super Admin'
                : ($role ? ucwords(str_replace('_', ' ', $role)) : 'Completed');
        }
    }
    unset($row);
    return $rows;
}
function student_assessments(int $studentId, bool $includeCancelled = false): array {
    $identity = academic_identity_sql('s', 'd', 'p');
    $assessmentStates = $includeCancelled ? "a.status IN ('issued','cancelled')" : "a.status='issued'";
    return query("SELECT a.assessment_id AS id,p.petition_id, g.reference_no, {$identity['code']} AS subject_code, {$identity['title']} AS subject_title,
        COALESCE(ga.total_amount,a.amount) AS total_fee, a.amount AS my_share,t.academic_year,t.semester,
        ga.student_count,CONCAT(e.first_name,' ',e.last_name) AS instructor,
        COALESCE((SELECT SUM(pay.amount) FROM payments pay WHERE pay.assessment_id=a.assessment_id AND pay.status='paid' AND pay.verified_at IS NOT NULL),0) AS paid_amount,
        (SELECT MAX(pay.payment_id) FROM payments pay WHERE pay.assessment_id=a.assessment_id AND pay.status='paid' AND pay.verified_at IS NOT NULL) AS latest_payment_id,
        (SELECT MAX(pay.payment_id) FROM payments pay WHERE pay.assessment_id=a.assessment_id AND pay.provider='gcash' AND pay.status IN ('pending','processing')) AS pending_payment_id,
        a.status,g.status AS group_status FROM fee_assessments a JOIN petitions p ON p.petition_id=a.petition_id JOIN subjects s ON s.subject_id=p.subject_id
        JOIN petition_groups g ON g.group_id=p.group_id JOIN semesters t ON t.semester_id=p.semester_id
        LEFT JOIN group_assessments ga ON ga.group_assessment_id=a.group_assessment_id
        LEFT JOIN employees e ON e.employee_id=COALESCE(ga.faculty_id,g.assigned_faculty_id)
        {$identity['join']}
        WHERE p.student_id=? AND {$assessmentStates} ORDER BY a.assessment_id DESC", [$studentId])->fetchAll();
}

/**
 * The approval chain is server-owned. Never accept a role or sequence number
 * from the browser as authority; callers may only request approve/reject.
 */
const PETITION_WORKFLOW = [
    1 => 'department_head',
    2 => 'accounting',
    3 => 'campus_director',
    4 => 'vpaa',
    5 => 'university_president',
];

const PETITION_APPROVAL_SUGGESTIONS = [
    'Approved',
    'Reviewed and approved',
    'Verified and approved',
    'Requirements are complete',
    'Recommended for approval',
    'No further concerns',
];

function workflow_step_for_role(string $role): ?int {
    $step = array_search($role, PETITION_WORKFLOW, true);
    return $step === false ? null : (int)$step;
}

function workflow_role_for_step(int $step): ?string {
    return PETITION_WORKFLOW[$step] ?? null;
}

function current_workflow_step(int $groupId): int {
    $row = query(
        "SELECT COALESCE(MAX(sequence_no), 0) AS completed_step
         FROM petition_approvals
         WHERE group_id=? AND status='approved'",
        [$groupId]
    )->fetch();
    return (int)($row['completed_step'] ?? 0) + 1;
}

function approved_workflow_prefix(int $groupId, int $lastStep): bool {
    if ($lastStep < 1) return true;
    $records = query('SELECT sequence_no, approval_role, status FROM petition_approvals WHERE group_id=? AND sequence_no<=? ORDER BY sequence_no', [$groupId, $lastStep])->fetchAll();
    if (count($records) !== $lastStep) return false;
    foreach ($records as $index => $record) {
        $step = $index + 1;
        if ((int)$record['sequence_no'] !== $step || $record['approval_role'] !== workflow_role_for_step($step) || $record['status'] !== 'approved') return false;
    }
    return true;
}

/** One decision predicate for executive dashboards, queues, details, PAOS and writes.
 * Historical actions are role history, independent of the account's creation date.
 */
function executive_group_visibility(array $user, int $groupId, ?array $group = null): array {
    $denied = ['can_view'=>false,'pending'=>false,'decision'=>null,'reason'=>'This petition is not awaiting your approval stage.'];
    $scope = executive_approval_scope($user);
    if (!$scope['ready']) return array_replace($denied, ['reason'=>$scope['error']]);
    $step = workflow_step_for_role($user['role']);
    $group ??= query('SELECT g.status FROM petition_groups g JOIN subjects s USING(subject_id) WHERE g.group_id=?', [$groupId])->fetch() ?: null;
    if (!$group) return $denied;
    $records = query('SELECT sequence_no,approval_role,status FROM petition_approvals WHERE group_id=? ORDER BY sequence_no', [$groupId])->fetchAll();
    $prefix = 0; $lastApproved = 0; $decision = null; $laterRecord = false;
    foreach ($records as $record) {
        $sequence = (int)$record['sequence_no'];
        if ($record['status'] === 'approved') $lastApproved = max($lastApproved, $sequence);
        if ($sequence === $step && $record['approval_role'] === $user['role']) $decision = $record['status'];
        if ($sequence > $step) $laterRecord = true;
        if ($sequence === $prefix + 1 && $record['status'] === 'approved' && $record['approval_role'] === workflow_role_for_step($sequence)) $prefix++;
    }
    if ($decision !== null) return array_replace($denied, ['can_view'=>true,'decision'=>$decision]);
    if (($group['group_status'] ?? $group['status'] ?? '') !== 'under_review'
        || $prefix !== $step - 1 || $lastApproved !== $step - 1 || $laterRecord) return $denied;
    if (!group_fully_paid($groupId)) return array_replace($denied, ['reason'=>'Full payment of every issued student assessment is required before this approval.']);
    return ['can_view'=>true,'pending'=>true,'decision'=>null,'reason'=>''];
}

function executive_approval_dashboard(string $role): array {
    $step = workflow_step_for_role($role);
    if (!in_array($step, [3,4,5], true)) throw new InvalidArgumentException('Invalid executive approval role.');
    $actor = current_user();
    if (!$actor || $actor['role'] !== $role) throw new DomainException('Your account is not authorized for this approval role.');
    $scope = executive_approval_scope($actor);
    $result = ['rows'=>[],'groups'=>[],'awaiting'=>0,'acted'=>0,'affected'=>0,'error'=>$scope['error']];
    if (!$scope['ready']) return $result;
    $identity = academic_identity_sql('s', 'v', 'g');
    $rows = query("SELECT g.group_id,g.reference_no,g.status AS group_status,{$identity['code']} AS subject_code,{$identity['title']} AS subject_title,
        d.department_name,t.academic_year,t.semester,
        CONCAT(e.first_name,' ',e.last_name) AS instructor,
        (SELECT COUNT(*) FROM petition_group_members gm JOIN petitions p ON p.petition_id=gm.petition_id
         WHERE gm.group_id=g.group_id AND p.status IN ('pending','under_review','approved')) AS petitioners
        FROM petition_groups g JOIN subjects s ON s.subject_id=g.subject_id {$identity['join']}
        JOIN departments d ON d.department_id=s.department_id JOIN semesters t ON t.semester_id=g.semester_id
        LEFT JOIN employees e ON e.employee_id=g.assigned_faculty_id
        WHERE EXISTS (SELECT 1 FROM petition_approvals a WHERE a.group_id=g.group_id
            AND ((a.sequence_no=? AND a.approval_role=? AND a.status='approved') OR (a.sequence_no=? AND a.approval_role=?)))
        ORDER BY g.created_at DESC,g.group_id DESC", [$step-1,workflow_role_for_step($step-1),$step,$role])->fetchAll();
    foreach ($rows as $row) {
        $visibility = executive_group_visibility($actor,(int)$row['group_id'],$row);
        if (!$visibility['can_view']) continue;
        $petitionerCount = $visibility['pending'] ? count(eligible_group_members((int)$row['group_id'])) : (int)$row['petitioners'];
        if ($visibility['pending']) { $result['awaiting']++; $result['affected']+=$petitionerCount; }
        else $result['acted']++;
        $status = $visibility['pending'] ? 'AWAITING MY APPROVAL' : ($visibility['decision'] === 'rejected' ? 'REJECTED'
            : (in_array($row['group_status'],['approved','completed'],true) ? 'FULLY APPROVED' : 'ACTED ON'));
        $result['rows'][] = [
            'group_id'=>(int)$row['group_id'],'reference'=>$row['reference_no'],
            'subject_code'=>$row['subject_code'],'subject_title'=>$row['subject_title'],
            'petitioners'=>$petitionerCount,'instructor'=>$row['instructor'] ?: 'Not yet assigned','status'=>$status,
        ];
        $result['groups'][] = array_replace($row,[
            'status'=>$row['group_status'],'subject_name'=>$row['subject_title'],'petition_count'=>$petitionerCount,
            'current_approval_status'=>$visibility['decision'],'pending'=>$visibility['pending'],
        ]);
    }
    return $result;
}

function verify_petition_document(int $documentId, string $status, int $employeeId, ?int $departmentId = null): void {
    if (!in_array($status, ['verified', 'rejected', 'pending'], true)) {
        throw new DomainException('Invalid document verification status.');
    }
    $doc = query('SELECT d.document_id, s.department_id 
                  FROM petition_documents d 
                  JOIN petitions p ON p.petition_id = d.petition_id 
                  JOIN subjects s ON s.subject_id = p.subject_id 
                  WHERE d.document_id = ?', [$documentId])->fetch();
    if (!$doc) {
        throw new DomainException('Document not found.');
    }
    if ($departmentId !== null && (int)$doc['department_id'] !== $departmentId) {
        throw new DomainException('You are not authorized to verify documents for this department.');
    }

    $actor = current_user();
    if (!$actor || $actor['role'] !== 'department_head') {
        throw new DomainException('Only a Department Head may verify petition documents.');
    }
    $actorProfile = profile($actor);
    if((int)$actorProfile['department_id']!==(int)$doc['department_id'])throw new DomainException('You are not authorized to verify documents for this department.');
    if ((int)$actorProfile['employee_id'] !== $employeeId) {
        throw new DomainException('The document verifier does not match the authenticated employee.');
    }

    $verifiedBy = ($status === 'pending') ? null : $employeeId;
    $verifiedAt = ($status === 'pending') ? null : gmdate('Y-m-d H:i:s');

    query('UPDATE petition_documents 
           SET status = ?, verified_by = ?, verified_at = ? 
           WHERE document_id = ?', [$status, $verifiedBy, $verifiedAt, $documentId]);
    audit('document_' . $status, $actor ? (int)$actor['user_id'] : null, $documentId);
}

function process_group_approval(int $groupId, string $role, int $sequenceNo, string $decision, string $remarks, int $employeeId, ?int $departmentId = null): void {
    if ($role === 'superadmin') throw new DomainException('Super Admin may monitor petitions but cannot make approval decisions.');
    if (!in_array($decision, ['approved', 'rejected'], true)) {
        throw new DomainException('Decision must be either approved or rejected.');
    }
    if ($decision === 'rejected') {
        $reason = trim($remarks);
        if ($reason === '' || in_array(mb_strtolower($reason), array_map('mb_strtolower', PETITION_APPROVAL_SUGGESTIONS), true)) {
            throw new DomainException('Please provide a reason for rejecting this petition.');
        }
    }

    $actor = current_user();
    if (!$actor || $actor['role'] === 'student' || $actor['role'] !== $role) {
        throw new DomainException('Your account is not authorized for this approval role.');
    }
    $actorProfile = profile($actor);
    if ((int)$actorProfile['employee_id'] !== $employeeId) {
        throw new DomainException('The approval actor does not match the authenticated employee.');
    }
    $serverStep = workflow_step_for_role($actor['role']);
    if ($serverStep === null || $serverStep !== $sequenceNo || workflow_role_for_step($sequenceNo) !== $role) {
        throw new DomainException('Invalid approval stage for this role.');
    }

    $pdo = db(); $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
    $group = query('SELECT g.*, s.department_id 
                    FROM petition_groups g 
                    JOIN subjects s ON s.subject_id = g.subject_id 
                    WHERE g.group_id = ? FOR UPDATE', [$groupId])->fetch();
    if (!$group) {
        throw new DomainException('Petition group not found.');
    }
    if (($role === 'department_head' && (int)$group['department_id'] !== (int)$actorProfile['department_id'])
        || ($role !== 'campus_director' && $departmentId !== null && (int)$group['department_id'] !== $departmentId)) {
        throw new DomainException('You are not authorized to review petitions for this department.');
    }
    if (in_array($sequenceNo,[3,4,5],true)) {
        $visibility = executive_group_visibility($actor,$groupId,$group);
        if (!$visibility['pending']) throw new DomainException($visibility['reason']);
    }
    if (in_array($group['status'], ['completed', 'cancelled'], true)) {
        throw new DomainException('This petition group is already closed.');
    }
    if ($group['status'] === 'rejected') {
        throw new DomainException('Rejected petition groups cannot be approved again.');
    }

    $expectedStep = current_workflow_step($groupId);
    if ($expectedStep !== $sequenceNo || !approved_workflow_prefix($groupId, $sequenceNo - 1)) {
        throw new DomainException('This petition is not awaiting your approval stage.');
    }
    if ($decision === 'approved' && $sequenceNo >= 2 && !group_fully_paid($groupId)) {
        throw new DomainException('Full payment of every issued student assessment is required before this approval.');
    }
    $gpcCertification = null;
    if ($decision === 'approved' && $role === 'accounting' && env('GPC_ACCOUNTING_APPROVAL_REQUIRED', '0') === '1') {
        require_once __DIR__ . '/group_payment_certification.php';
        $gate = gpc_accounting_gate($groupId);
        if (!$gate['allowed']) {
            if (!empty($gate['stale']) && $ownsTransaction) $pdo->commit();
            throw new DomainException($gate['reason']);
        }
        $gpcCertification = $gate['certification'];
    }

        $eligibleMembers = [];
        if ($role === 'department_head' && $decision === 'approved') {
            if (!$group['assigned_faculty_id']) throw new DomainException('Please assign an instructor before approving this petition.');
            if (!group_instructor_valid($group, (int)$group['subject_id'])) throw new DomainException('The assigned instructor is no longer eligible. Select an active department instructor.');
            $eligibleMembers = eligible_group_members($groupId);
            if (!$eligibleMembers) throw new DomainException('There are no eligible petitioners to approve.');
            $activePetitions = (int)query("SELECT COUNT(*) FROM petitions WHERE group_id=? AND status IN ('pending','under_review')",[$groupId])->fetchColumn();
            if ($activePetitions !== count($eligibleMembers)) throw new DomainException('One or more petitioners no longer meet the verified enrollment or active account requirements. Resolve them before approving the group.');
            if (petition_submission_schema_ready()) {
                $unverifiedTargets=(int)query("SELECT COUNT(*) FROM petitions p WHERE p.group_id=? AND p.status IN ('pending','under_review') AND NOT EXISTS (SELECT 1 FROM petition_documents d WHERE d.petition_id=p.petition_id AND d.status='verified')",[$groupId])->fetchColumn();
                if($unverifiedTargets>0)throw new DomainException('Review and verify each petition’s target-subject evidence before approving this group.');
                $targetFiles=query("SELECT d.storage_key,d.sha256 FROM petitions p JOIN petition_documents d ON d.petition_id=p.petition_id
                    WHERE p.group_id=? AND p.status IN ('pending','under_review')",[$groupId])->fetchAll();
                foreach($targetFiles as $targetFile){$path=upload_directory(false).'/'.$targetFile['storage_key'];if(!is_file($path)||!hash_equals((string)$targetFile['sha256'],(string)hash_file('sha256',$path)))throw new DomainException('A target-subject evidence file is unavailable or has changed; do not approve this petition group.');}
                $missingConfiguredEvidence=(int)query("SELECT COUNT(*) FROM petitions p
                    JOIN program_subject_prerequisite_configuration_edges edge ON edge.configuration_id=p.prerequisite_configuration_id
                    WHERE p.group_id=? AND p.status IN ('pending','under_review') AND NOT EXISTS (
                        SELECT 1 FROM petition_prerequisite_evidence pe WHERE pe.petition_id=p.petition_id AND pe.program_subject_identity_id=edge.prerequisite_identity_id)",[$groupId])->fetchColumn();
                if($missingConfiguredEvidence)throw new DomainException('A required prerequisite evidence link is missing from this petition.');
                $unverifiedPrerequisites=(int)query("SELECT COUNT(*) FROM petition_prerequisite_evidence e
                    JOIN petitions p ON p.petition_id=e.petition_id
                    JOIN academic_proofs proof ON proof.proof_id=e.proof_id
                    LEFT JOIN academic_proof_records pr ON pr.proof_id=proof.proof_id
                    LEFT JOIN student_subject_records r ON r.record_id=pr.record_id AND r.student_id=proof.student_id
                      AND ((e.program_subject_identity_id IS NOT NULL AND r.program_subject_identity_id=e.program_subject_identity_id)
                        OR (e.curriculum_subject_id IS NOT NULL AND r.curriculum_subject_id=e.curriculum_subject_id))
                    WHERE p.group_id=? AND p.status IN ('pending','under_review')
                      AND (proof.verification_status<>'verified' OR r.record_id IS NULL OR r.verification_status<>'verified' OR r.completion_status<>'passed')",[$groupId])->fetchColumn();
                if($unverifiedPrerequisites>0)throw new DomainException('Every submitted prerequisite must be explicitly verified as passed before Department Head approval.');
                $prerequisiteFiles=query("SELECT proof.storage_key,proof.sha256 FROM petition_prerequisite_evidence pe
                    JOIN petitions p ON p.petition_id=pe.petition_id JOIN academic_proofs proof ON proof.proof_id=pe.proof_id
                    WHERE p.group_id=? AND p.status IN ('pending','under_review')",[$groupId])->fetchAll();
                foreach($prerequisiteFiles as $prerequisiteFile){$path=upload_directory(false).'/'.$prerequisiteFile['storage_key'];if(!is_file($path)||!hash_equals((string)$prerequisiteFile['sha256'],(string)hash_file('sha256',$path)))throw new DomainException('A prerequisite evidence file is unavailable or has changed; do not approve this petition group.');}
            }
        }
        $existing = query('SELECT approval_id FROM petition_approvals WHERE group_id = ? AND sequence_no = ?', [$groupId, $sequenceNo])->fetch();
        if ($existing) {
            throw new DomainException('This approval stage has already been acted on. Duplicate decisions are not allowed.');
        }
        query('INSERT INTO petition_approvals (group_id, sequence_no, approval_role, approver_id, status, remarks, acted_at)
               VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())',
               [$groupId, $sequenceNo, $role, $employeeId, $decision, trim($remarks)]);
        if ($gpcCertification) gpc_mark_accounting_approved((int)$gpcCertification['certification_id'], (int)$actor['user_id'], $groupId);

        if ($decision === 'rejected') {
            $newStatus = 'rejected';
            query('UPDATE petition_groups SET status = ? WHERE group_id = ?', [$newStatus, $groupId]);
            query('UPDATE petitions SET status = ? WHERE group_id = ?', [$newStatus, $groupId]);
        } else {
            $newStatus = ($sequenceNo === max(array_keys(PETITION_WORKFLOW))) ? 'approved' : 'under_review';
            query('UPDATE petition_groups SET status = ? WHERE group_id = ?', [$newStatus, $groupId]);
            if ($role === 'department_head') {
                // The explicit group decision approves each verified pending petition;
                // the group itself advances to Accounting for the next workflow stage.
                $updated = query("UPDATE petitions SET status='approved' WHERE group_id=? AND status IN ('pending','under_review')", [$groupId]);
                if ($updated->rowCount() !== count($eligibleMembers)) throw new DomainException('Petition membership changed during approval. Review the group and try again.');
            } else query("UPDATE petitions SET status = ? WHERE group_id = ? AND status != 'rejected'", [$newStatus, $groupId]);
        }

        if ($role === 'department_head' && $decision === 'approved') {
            foreach ($eligibleMembers as $member) {
                query("INSERT INTO notifications (user_id,notification_type,title,message,group_id,petition_id,event_key)
                    VALUES (?,'petition_department_approved','Petition Approved by Department Head',?,?,?,?)",
                    [(int)$member['user_id'],'Your petition group has been approved by the Department Head and forwarded to Accounting for assessment.',
                        $groupId,(int)$member['petition_id'],'department-head-approved-'.$groupId.'-'.$member['petition_id']]);
            }
        }

        audit('petition_group_' . $decision, (int)$actor['user_id'], $groupId);
        if ($ownsTransaction) {
            $pdo->commit();
            require_once __DIR__ . '/paos.php';
            paos_after_decision($groupId,$sequenceNo,$decision,$remarks);
        }
    } catch (Throwable $e) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function administratively_cancel_petition_group(int $petitionId, string $reason): array {
    $actor = current_user();
    if (!$actor || $actor['role'] !== 'superadmin') throw new DomainException('Only Super Admin may administratively cancel petitions.');
    $reason = trim($reason);
    if ($reason === '' || mb_strlen($reason) > 1000) throw new DomainException('Cancellation reason is required and must not exceed 1,000 characters.');

    $pdo = db(); $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        $identity = academic_identity_sql('s', 'v', 'g');
        $group = query("SELECT g.*,{$identity['code']} AS subject_code,{$identity['title']} AS subject_name,p.reference_no AS selected_reference
            FROM petitions p JOIN petition_groups g ON g.group_id=p.group_id
            JOIN subjects s ON s.subject_id=g.subject_id {$identity['join']} WHERE p.petition_id=? FOR UPDATE", [$petitionId])->fetch();
        if (!$group) throw new DomainException('Petition not found.');
        if (!in_array($group['status'], ['pending','under_review'], true)) throw new DomainException('Only pending or under-review petition groups can be administratively cancelled.');
        if (query("SELECT 1 FROM fee_assessments fa JOIN petitions p ON p.petition_id=fa.petition_id
            WHERE p.group_id=? AND fa.status='issued' LIMIT 1", [$group['group_id']])->fetchColumn())
            throw new DomainException('Cancellation is blocked because an assessment has already been issued.');
        if (query("SELECT 1 FROM payments pay JOIN fee_assessments fa ON fa.assessment_id=pay.assessment_id
            JOIN petitions p ON p.petition_id=fa.petition_id WHERE p.group_id=? LIMIT 1", [$group['group_id']])->fetchColumn())
            throw new DomainException('Cancellation is blocked because a payment record exists.');

        query("INSERT INTO petition_administrative_actions
            (group_id,action_type,original_group_status,reason,actor_user_id)
            VALUES (?,'cancelled',?,?,?)", [$group['group_id'],$group['status'],$reason,$actor['user_id']]);
        $actionId = (int)$pdo->lastInsertId();
        $members = query("SELECT gm.student_id,p.petition_id,p.reference_no,st.user_id
            FROM petition_group_members gm JOIN petitions p ON p.petition_id=gm.petition_id
            JOIN students st ON st.student_id=gm.student_id WHERE gm.group_id=? FOR UPDATE", [$group['group_id']])->fetchAll();
        if (!$members) throw new DomainException('The petition group has no student members.');
        $actorProfile = profile($actor);
        $actorName = trim($actorProfile['first_name'] . ' ' . $actorProfile['last_name']) ?: 'Super Admin';
        $cancelledAt = gmdate('Y-m-d H:i:s');
        foreach ($members as $member) {
            $message = "Your petition has been rejected by Super Admin.\n\n"
                . "Petition: {$member['reference_no']}\n"
                . "Subject: {$group['subject_code']} – {$group['subject_name']}\n"
                . "Responsible administrator: {$actorName} (Super Admin)\n"
                . "Date and time: " . app_display_datetime($cancelledAt) . "\n\n"
                . "Reason: {$reason}";
            query("INSERT INTO notifications
                (user_id,notification_type,title,message,group_id,petition_id,event_key)
                VALUES (?,'petition_admin_cancelled','Petition Rejected',?,?,?,?)",
                [$member['user_id'],$message,$group['group_id'],$member['petition_id'],'admin-cancel-'.$actionId.'-'.$member['user_id']]);
        }
        query("UPDATE petitions SET status='cancelled' WHERE group_id=?", [$group['group_id']]);
        query("UPDATE petition_groups SET status='cancelled' WHERE group_id=?", [$group['group_id']]);
        audit('petition_group_administratively_cancelled', (int)$actor['user_id'], (int)$group['group_id'], $reason);
        if ($ownsTransaction) {
            $pdo->commit();
            require_once __DIR__ . '/paos.php';
            try { paos_mark_closed((int)$group['group_id'],'cancelled',$reason); }
            catch (Throwable $error) { error_log('PAOS cancellation update failed: ' . get_class($error)); }
        }
        return ['group_id'=>(int)$group['group_id'],'reference_no'=>$group['selected_reference'],'affected_students'=>count($members)];
    } catch (Throwable $error) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
