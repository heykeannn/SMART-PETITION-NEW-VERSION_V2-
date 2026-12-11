<?php
declare(strict_types=1);
require_once __DIR__ . '/petitions.php';

/**
 * Curriculum rows remain internal exact identity anchors. Without a saved
 * curriculum assignment, a code must resolve to one definition in the
 * student's program; reused codes fail closed until an administrator resolves
 * the applicable identity.
 */
function academic_evidence_subject_identity_resolves(int $studentId, int $curriculumSubjectId): bool {
    if (standalone_program_subject_identity_schema_ready()) {
        return academic_evidence_subject_identity_is_uniquely_resolved($studentId,$curriculumSubjectId);
    }
    $student = query('SELECT program_id FROM students WHERE student_id=? AND is_deleted=0',[$studentId])->fetch();
    if (!$student) return false;
    $owner = query('SELECT c.program_id,cs.curriculum_id FROM curriculum_subjects cs JOIN curriculums c ON c.curriculum_id=cs.curriculum_id WHERE cs.curriculum_subject_id=?',[$curriculumSubjectId])->fetch();
    return $owner && (int)$owner['program_id'] === (int)$student['program_id']
        && curriculum_subject_identity_is_unambiguous_for_program((int)$student['program_id'],$curriculumSubjectId);
}

/**
 * Bind evidence to an exact identity and its authoritative program association.
 * Catalog variants do not collapse to a shared code. This does not verify an
 * identity or replace the separate eligibility checks.
 */
function academic_evidence_subject_identity_is_uniquely_resolved(int $studentId, int $curriculumSubjectId): bool {
    if ($studentId < 1 || $curriculumSubjectId < 1) return false;
    if (standalone_program_subject_identity_schema_ready()) {
        // The posted ID is exact; reused codes never select a variant implicitly.
        $program=query('SELECT program_id FROM students WHERE student_id=? AND is_deleted=0',[$studentId])->fetchColumn();
        return $program && program_subject_identity_is_structurally_valid($curriculumSubjectId,(int)$program);
    }

    $student = query('SELECT program_id FROM students WHERE student_id=? AND is_deleted=0', [$studentId])->fetch();
    if (!$student || !curriculum_subject_identity_is_unambiguous_for_program((int)$student['program_id'],$curriculumSubjectId)) return false;
    return (bool)query('SELECT 1 FROM curriculum_subjects cs JOIN curriculums c ON c.curriculum_id=cs.curriculum_id
        WHERE cs.curriculum_subject_id=? AND c.program_id=?',[$curriculumSubjectId,(int)$student['program_id']])->fetchColumn();
}

function academic_evidence_subject_is_requested(int $studentId, int $curriculumSubjectId): bool {
    if (standalone_program_subject_identity_schema_ready()) {
        if(!academic_evidence_subject_identity_resolves($studentId,$curriculumSubjectId))return false;
        $program=(int)query('SELECT program_id FROM students WHERE student_id=? AND is_deleted=0',[$studentId])->fetchColumn();
        foreach(query('SELECT program_subject_identity_id FROM program_subject_identities WHERE program_id=?',[$program])->fetchAll(PDO::FETCH_COLUMN) as $targetId){
            if(!program_subject_identity_is_structurally_valid((int)$targetId,$program))continue;
            $config=program_subject_identity_prerequisite_configuration_for_student((int)$targetId);
            if($config['review_status']!=='VERIFIED_WITH_PREREQUISITES'||!empty($config['mapping_error']))continue;
            foreach($config['prerequisites'] as $prerequisite)if((int)$prerequisite['program_subject_identity_id']===$curriculumSubjectId)return true;
        }
        return false;
    }
    if (!academic_evidence_subject_identity_resolves($studentId,$curriculumSubjectId)) return false;
    return (bool)query("SELECT 1 FROM curriculum_subjects prereq
        WHERE prereq.curriculum_subject_id=? AND (
            EXISTS (SELECT 1 FROM subject_prerequisites edge JOIN curriculum_subjects target
                ON target.curriculum_subject_id=edge.target_curriculum_subject_id AND target.curriculum_id=edge.curriculum_id
                AND target.prerequisite_verification_status='VERIFIED_WITH_PREREQUISITES'
                WHERE edge.curriculum_id=prereq.curriculum_id AND edge.prerequisite_curriculum_subject_id=prereq.curriculum_subject_id)
            OR (prereq.subject_classification='required' AND prereq.curriculum_year_level BETWEEN 1 AND 3
                AND prereq.curriculum_semester IN ('1st Semester','2nd Semester')
                AND EXISTS (SELECT 1 FROM curriculum_subject_requirements req
                    WHERE req.curriculum_id=prereq.curriculum_id AND req.requirement_kind='special'
                    AND req.review_status='VERIFIED' AND req.requirement_text LIKE '%CACR%'))
        )",[$curriculumSubjectId])->fetchColumn();
}

function academic_evidence_subject_options(int $studentId): array {
    if (!academic_foundation_schema_ready()) return [];
    if(standalone_program_subject_identity_schema_ready()){
        $program=(int)query('SELECT program_id FROM students WHERE student_id=? AND is_deleted=0',[$studentId])->fetchColumn();if(!$program)return [];
        $subjects=[];
        foreach(query('SELECT program_subject_identity_id FROM program_subject_identities WHERE program_id=?',[$program])->fetchAll(PDO::FETCH_COLUMN) as $targetId){
            if(!program_subject_identity_is_structurally_valid((int)$targetId,$program))continue;
            $config=program_subject_identity_prerequisite_configuration_for_student((int)$targetId);
            if($config['review_status']!=='VERIFIED_WITH_PREREQUISITES'||!empty($config['mapping_error']))continue;
            foreach($config['prerequisites'] as $pre){
                $identityId=(int)$pre['program_subject_identity_id'];
                if(!program_subject_identity_is_structurally_valid($identityId,$program))continue;
                if(query("SELECT 1 FROM student_subject_records WHERE student_id=? AND program_subject_identity_id=? AND completion_status='passed' AND verification_status='verified' LIMIT 1",[$studentId,$identityId])->fetchColumn())continue;
                $subjects[$identityId]=['curriculum_subject_id'=>$identityId,'subject_code'=>$pre['subject_code'],'subject_name'=>$pre['subject_name']];
            }
        }
        foreach($subjects as &$subject){$identityId=(int)$subject['curriculum_subject_id'];$completion=student_standalone_completion_state($studentId,$identityId);$subject['completion_state']=$completion['state'];$subject['completion_message']=$completion['reason'];$subject['latest_evidence_status']=standalone_student_latest_evidence_status($studentId,$identityId);}unset($subject);
        return array_values($subjects);
    }
    $student = query('SELECT program_id FROM students WHERE student_id=? AND is_deleted=0', [$studentId])->fetch();
    if (!$student) return [];
    $identity = academic_identity_sql('s', 'd', 'prereq');
    $params = [(int)$student['program_id'],$studentId];
    $rows = query("SELECT DISTINCT prereq.curriculum_subject_id, {$identity['code']} AS subject_code, {$identity['title']} AS subject_name
        FROM curriculum_subjects prereq
        JOIN curriculums c ON c.curriculum_id=prereq.curriculum_id AND c.program_id=?
        JOIN subjects s ON s.subject_id=prereq.subject_id {$identity['join']}
        WHERE (
            EXISTS (SELECT 1 FROM subject_prerequisites edge
                JOIN curriculum_subjects target ON target.curriculum_subject_id=edge.target_curriculum_subject_id
                    AND target.curriculum_id=edge.curriculum_id AND target.prerequisite_verification_status='VERIFIED_WITH_PREREQUISITES'
                WHERE edge.curriculum_id=prereq.curriculum_id AND edge.prerequisite_curriculum_subject_id=prereq.curriculum_subject_id)
            OR (prereq.subject_classification='required' AND prereq.curriculum_year_level BETWEEN 1 AND 3
                AND prereq.curriculum_semester IN ('1st Semester','2nd Semester')
                AND EXISTS (SELECT 1 FROM curriculum_subject_requirements req
                    WHERE req.curriculum_id=prereq.curriculum_id AND req.requirement_kind='special'
                        AND req.review_status='VERIFIED' AND req.requirement_text LIKE '%CACR%'))
        ) AND NOT EXISTS (
            SELECT 1 FROM student_subject_records r WHERE r.student_id=? AND r.curriculum_subject_id=prereq.curriculum_subject_id
                AND r.completion_status='passed' AND r.verification_status='verified'
        ) ORDER BY {$identity['code']}", $params)->fetchAll();
    $rows = array_values(array_filter($rows,static function(array $subject) use($studentId): bool {
        $identityId = (int)$subject['curriculum_subject_id'];
        $identity = curriculum_subject_get($identityId);
        if (!$identity) return false;
        $ownerId = (int)query('SELECT curriculum_id FROM curriculum_subjects WHERE curriculum_subject_id=?',[$identityId])->fetchColumn();
        return curriculum_subject_identity_is_reviewed($ownerId,$identityId)
            && academic_evidence_subject_is_requested($studentId,$identityId);
    }));
    foreach ($rows as &$subject) {
        $completion = student_curriculum_completion_state($studentId,(int)$subject['curriculum_subject_id']);
        $subject['completion_state'] = (string)$completion['state'];
        $subject['completion_message'] = (string)$completion['reason'];
        $subject['latest_evidence_status'] = query("SELECT p.verification_status FROM academic_proof_records pr
            JOIN academic_proofs p ON p.proof_id=pr.proof_id JOIN student_subject_records r ON r.record_id=pr.record_id
            WHERE r.student_id=? AND r.curriculum_subject_id=? ORDER BY p.uploaded_at DESC,p.proof_id DESC LIMIT 1",
            [$studentId,(int)$subject['curriculum_subject_id']])->fetchColumn() ?: 'none';
    }
    unset($subject);
    return $rows;
}

/** Resolve the complete petition context using the same current offerings as final submission. */
function petition_application_offering(array $student, array $context): array {
    $subject = filter_var($context['subject'] ?? '', FILTER_VALIDATE_INT);
    $term = filter_var($context['semester'] ?? '', FILTER_VALIDATE_INT);
    $identity = filter_var($context['curriculum_subject_id'] ?? '', FILTER_VALIDATE_INT);
    if (!$subject || !$term || !$identity) throw new DomainException('Select an exact available subject offering.');
    $matches = array_values(array_filter(available_offerings($student, true), static fn(array $candidate): bool =>
        (int)$candidate['subject_id'] === $subject
        && (int)$candidate['curriculum_subject_id'] === $identity
        && (int)$candidate['semester_id'] === $term));
    if (count($matches) !== 1) {
        if (count($matches) > 1) throw new DomainException('More than one petition offering is open for this subject. Contact the academic office so the correct term can be identified.');
        throw new DomainException('Choose an available subject for your program and active petition period.');
    }
    if (!empty($context['academic_year']) && $matches[0]['academic_year'] !== $context['academic_year']) {
        throw new DomainException('The selected subject no longer matches its active petition offering. Refresh the page and try again.');
    }
    $preliminary = petition_preliminary_application_eligibility($matches[0],(int)$student['student_id']);
    if (!$preliminary['eligible']) throw new DomainException('This offering is not currently eligible for petition. Refresh the available subjects.');
    return $matches[0];
}

/** Submission eligibility before staff verification differs from completed academic eligibility only for collected prerequisite claims. */
function petition_preliminary_application_eligibility(array $offering, int $studentId): array {
    $reasons = $offering['eligibility_reasons'] ?? [];
    $status = (string)($offering['prerequisite_verification_status'] ?? '');
    if ($status === 'VERIFIED_WITH_PREREQUISITES') {
        foreach ($offering['direct_prerequisite_items'] ?? [] as $item) {
            if (!petition_prerequisite_identity_is_resolved_for_evidence($offering,$item,$studentId)) {
                return ['eligible'=>false,'message'=>'A prerequisite subject identity is ambiguous or conflicting. Contact the academic office.'];
            }
        }
        $reasons = array_values(array_filter($reasons, static fn(string $reason): bool => $reason !== 'One or more prerequisites are not verified as passed.'));
    }
    return ['eligible'=>$reasons === [],'message'=>implode(' ',array_unique($reasons))];
}

function petition_prerequisite_identity_is_reviewed(array $offering, array $item, int $studentId): bool {
    if (($offering['prerequisite_verification_status'] ?? '') !== 'VERIFIED_WITH_PREREQUISITES') return false;
    $identity = (int)$item['curriculum_subject_id'];
    if (standalone_program_subject_identity_schema_ready()) {
        // Compatibility helper: runtime eligibility depends on structural resolution, not review status.
        return petition_prerequisite_identity_is_resolved_for_evidence($offering,$item,$studentId);
    }
    $curriculum = (int)$offering['curriculum_id'];
    return curriculum_subject_identity_is_reviewed($curriculum, (int)$offering['curriculum_subject_id'])
        && curriculum_subject_identity_is_reviewed($curriculum, $identity)
        && academic_evidence_subject_identity_resolves($studentId, $identity);
}

/** Confirmed prerequisite graph plus exact, unique identities permits evidence collection only. */
function petition_prerequisite_identity_is_resolved_for_evidence(array $offering, array $item, int $studentId): bool {
    if (($offering['prerequisite_verification_status'] ?? '') !== 'VERIFIED_WITH_PREREQUISITES') return false;
    $targetId = (int)($offering['curriculum_subject_id'] ?? 0);
    $prerequisiteId = (int)($item['curriculum_subject_id'] ?? 0);
    if ($targetId < 1 || $prerequisiteId < 1 || $targetId === $prerequisiteId
        || !academic_evidence_subject_identity_is_uniquely_resolved($studentId,$targetId)
        || !academic_evidence_subject_identity_is_uniquely_resolved($studentId,$prerequisiteId)) return false;

    if (standalone_program_subject_identity_schema_ready()) {
        $configuration = program_subject_identity_prerequisite_configuration_for_student($targetId);
        if (($configuration['review_status'] ?? '') !== 'VERIFIED_WITH_PREREQUISITES' || !empty($configuration['mapping_error'])) return false;
        foreach ($configuration['prerequisites'] ?? [] as $configured) {
            if ((int)($configured['program_subject_identity_id'] ?? 0) === $prerequisiteId
                && (string)($configured['subject_code'] ?? '') === (string)($item['subject_code'] ?? '')
                && (string)($configured['subject_name'] ?? '') === (string)($item['subject_name'] ?? '')) return true;
        }
        return false;
    }

    $target = query('SELECT cs.curriculum_id FROM curriculum_subjects cs JOIN curriculums c ON c.curriculum_id=cs.curriculum_id
        WHERE cs.curriculum_subject_id=? AND c.program_id=?',[$targetId,(int)query('SELECT program_id FROM students WHERE student_id=? AND is_deleted=0',[$studentId])->fetchColumn()])->fetchColumn();
    $prerequisite = query('SELECT curriculum_id FROM curriculum_subjects WHERE curriculum_subject_id=?',[$prerequisiteId])->fetchColumn();
    return $target && $prerequisite && (int)$target === (int)$prerequisite;
}

function petition_application_prerequisite(array $student, array $offering, int $identity): array {
    $studentId = (int)$student['student_id'];
    foreach ($offering['direct_prerequisite_items'] as $item) {
        if ((int)$item['curriculum_subject_id'] !== $identity) continue;
        if (!petition_prerequisite_identity_is_resolved_for_evidence($offering, $item, $studentId)) break;
        if (petition_prerequisite_identity_is_reviewed($offering,$item,$studentId) && $item['completion_state'] === 'passed') throw new DomainException('A verified passing record already satisfies this prerequisite.');
        if ($item['evidence_status'] === 'pending') throw new DomainException('Subject evidence for this prerequisite is already awaiting review.');
        return $item;
    }
    throw new DomainException('The selected prerequisite is not a confirmed, exact requirement of this petition subject.');
}

/** A preliminary claim is stored alongside its existing private proof, not in an outcome field or audit log. */
function academic_evidence_claim(string $storageKey): ?array {
    if (!preg_match('/^[a-f0-9]{48}\.(?:pdf|jpg|png)$/D', $storageKey)) return null;
    $file = upload_directory(false) . '/' . $storageKey . '.claim.json';
    if (!is_file($file)) return null;
    $json = @file_get_contents($file, false, null, 0, 65536);
    $claim = is_string($json) ? json_decode($json, true) : null;
    return is_array($claim) ? $claim : null;
}

/** Fetch only an owned proof linked to the requested exact identity and evidence purpose. */
function academic_evidence_latest_subject_claim(int $studentId, int $identity): ?array {
    $column = standalone_program_subject_identity_schema_ready() ? 'program_subject_identity_id' : 'curriculum_subject_id';
    $key = query("SELECT p.storage_key FROM student_subject_records r
        JOIN academic_proof_records pr ON pr.record_id=r.record_id
        JOIN academic_proofs p ON p.proof_id=pr.proof_id AND p.student_id=r.student_id AND p.evidence_purpose='subject_record'
        WHERE r.student_id=? AND r.{$column}=? ORDER BY p.uploaded_at DESC,p.proof_id DESC LIMIT 1", [$studentId,$identity])->fetchColumn();
    return is_string($key) ? academic_evidence_claim($key) : null;
}

function academic_evidence_verified_subject_proof_id(int $studentId,int $identity): int {
    $column=standalone_program_subject_identity_schema_ready()?'program_subject_identity_id':'curriculum_subject_id';
    return (int)query("SELECT p.proof_id FROM student_subject_records r
        JOIN academic_proof_records pr ON pr.record_id=r.record_id
        JOIN academic_proofs p ON p.proof_id=pr.proof_id AND p.student_id=r.student_id AND p.evidence_purpose='subject_record'
        WHERE r.student_id=? AND r.{$column}=? AND r.verification_status='verified' AND r.completion_status='passed'
          AND p.verification_status='verified' ORDER BY p.uploaded_at DESC,p.proof_id DESC LIMIT 1",[$studentId,$identity])->fetchColumn();
}

function academic_evidence_submit(array $user, array $student, array $file, string $purpose, int $curriculumSubjectId = 0, array $petitionContext = [], ?array $claim = null): int {
    if (($user['role'] ?? '') !== 'student' || (int)($student['student_id'] ?? 0) < 1) throw new DomainException('Student authentication is required.');
    if (!query('SELECT 1 FROM students WHERE student_id=? AND user_id=? AND is_deleted=0', [(int)$student['student_id'],(int)($user['user_id'] ?? 0)])->fetchColumn()) {
        throw new DomainException('Academic evidence can only be submitted for your own student account.');
    }
    $purposes = ['admission_cohort','curriculum_assignment','fourth_year_standing','subject_record','other'];
    if (!in_array($purpose, $purposes, true)) throw new DomainException('Select a supported academic evidence type.');
    if ($purpose === 'subject_record' && $curriculumSubjectId < 1) throw new DomainException('Select the exact curriculum subject this evidence supports.');
    if ($purpose !== 'subject_record' && $curriculumSubjectId !== 0) throw new DomainException('A curriculum subject is only valid for subject-record evidence.');
    if (($petitionContext || $claim !== null) && $purpose !== 'subject_record') throw new DomainException('The evidence purpose is invalid.');
    [$size, $mime, $extension] = petition_grade_file($file);
    $storageKey = bin2hex(random_bytes(24)) . '.' . $extension;
    $target = upload_directory() . '/' . $storageKey;
    $pdo = db(); $pdo->beginTransaction(); $moved = false; $claimFile = null;
    try {
        $recordId = null;
        if ($purpose === 'subject_record') {
            $studentId = (int)$student['student_id'];
            $studentRow = query('SELECT student_id,program_id FROM students WHERE student_id=? AND is_deleted=0 FOR UPDATE', [$studentId])->fetch();
            if (!$studentRow) throw new DomainException('Your student account is unavailable.');
            if ($petitionContext) {
                petition_application_prerequisite($student, petition_application_offering($student, $petitionContext), $curriculumSubjectId);
            } elseif (!academic_evidence_subject_is_requested($studentId,$curriculumSubjectId)) {
                throw new DomainException('The selected exact subject identity is not an unresolved prerequisite for your program, or its identity requires administrator resolution.');
            }
            $identityCurriculumId = standalone_program_subject_identity_schema_ready()?0:(int)query('SELECT curriculum_id FROM curriculum_subjects WHERE curriculum_subject_id=? FOR UPDATE',[$curriculumSubjectId])->fetchColumn();
            if ($petitionContext) {
                if(!academic_evidence_subject_identity_is_uniquely_resolved($studentId,$curriculumSubjectId))throw new DomainException('The exact prerequisite identity is ambiguous or unresolved. Contact the academic office before uploading evidence.');
            } elseif (standalone_program_subject_identity_schema_ready()) {
                if(!academic_evidence_subject_identity_resolves($studentId,$curriculumSubjectId))throw new DomainException('The exact prerequisite record is missing required identity data or a valid program association.');
            } elseif (!$identityCurriculumId || !curriculum_subject_identity_is_reviewed($identityCurriculumId,$curriculumSubjectId)) throw new DomainException('The curriculum-specific prerequisite identity requires academic review before evidence can be linked.');
            $idColumn=standalone_program_subject_identity_schema_ready()?'program_subject_identity_id':'curriculum_subject_id';
            if (query("SELECT 1 FROM student_subject_records WHERE student_id=? AND {$idColumn}=? AND completion_status='passed' AND verification_status='verified' LIMIT 1 FOR UPDATE", [$studentId,$curriculumSubjectId])->fetchColumn()) {
                throw new DomainException('A verified passing record already satisfies this prerequisite.');
            }
            if (query("SELECT 1 FROM student_subject_records WHERE student_id=? AND {$idColumn}=? AND verification_status='pending' LIMIT 1 FOR UPDATE", [$studentId,$curriculumSubjectId])->fetchColumn()) {
                throw new DomainException('Subject evidence for this prerequisite is already awaiting review.');
            }
        }
        query('INSERT INTO academic_proofs(student_id,storage_key,original_filename,mime_type,file_size,sha256,verification_status,evidence_purpose) VALUES(?,?,?,?,?,?,\'pending\',?)',
            [(int)$student['student_id'],$storageKey,mb_substr(basename(str_replace('\\','/',(string)$file['name'])),0,255),$mime,(int)$size,hash_file('sha256',$file['tmp_name']),$purpose]);
        $proofId = (int)$pdo->lastInsertId();
        if ($purpose === 'subject_record') {
            if(standalone_program_subject_identity_schema_ready())query("INSERT INTO student_subject_records (student_id,program_subject_identity_id,completion_status,verification_status,verification_source) VALUES(?,?,'not_started','pending','manual')",[(int)$student['student_id'],$curriculumSubjectId]);
            else query("INSERT INTO student_subject_records (student_id,curriculum_subject_id,completion_status,verification_status,verification_source) VALUES(?,?, 'not_started','pending','manual')", [(int)$student['student_id'],$curriculumSubjectId]);
            $recordId = (int)$pdo->lastInsertId();
            query('INSERT INTO academic_proof_records(proof_id,record_id) VALUES(?,?)', [$proofId,$recordId]);
        }
        if (!move_uploaded_file($file['tmp_name'], $target)) throw new RuntimeException('Private evidence storage failed.');
        $moved = true;
        if ($claim !== null) {
            $json = json_encode($claim, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            if (strlen($json) > 65536) throw new DomainException('Too many matching rows. Upload a shorter official record.');
            $claimFile = $target . '.claim.json';
            if (file_put_contents($claimFile, $json, LOCK_EX) !== strlen($json) || !chmod($claimFile, 0600)) {
                throw new RuntimeException('Private evidence summary storage failed.');
            }
        }
        audit('academic_evidence_submitted',(int)$user['user_id'],$proofId,json_encode(['student_id'=>(int)$student['student_id'],'purpose'=>$purpose,'curriculum_subject_id'=>$purpose==='subject_record'?$curriculumSubjectId:null,'record_id'=>$recordId],JSON_THROW_ON_ERROR));
        $pdo->commit();
        return $proofId;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($moved && is_file($target)) unlink($target);
        if ($claimFile !== null && is_file($claimFile)) unlink($claimFile);
        throw $error;
    }
}

function academic_evidence_for_student(int $studentId): array {
    return query("SELECT p.proof_id,p.original_filename,p.evidence_purpose,p.verification_status,p.uploaded_at,
            COALESCE(i.subject_code,d.subject_code,s.subject_code) AS subject_code,COALESCE(i.subject_title,d.subject_title,s.subject_name) AS subject_title
        FROM academic_proofs p LEFT JOIN academic_proof_records pr ON pr.proof_id=p.proof_id
        LEFT JOIN student_subject_records r ON r.record_id=pr.record_id AND r.student_id=p.student_id
        LEFT JOIN program_subject_identities i ON i.program_subject_identity_id=r.program_subject_identity_id
        LEFT JOIN curriculum_subjects cs ON cs.curriculum_subject_id=r.curriculum_subject_id
        LEFT JOIN subjects s ON s.subject_id=cs.subject_id
        LEFT JOIN curriculum_subject_definitions d ON d.curriculum_subject_id=cs.curriculum_subject_id AND d.curriculum_id=cs.curriculum_id
        WHERE p.student_id=? ORDER BY p.uploaded_at DESC,p.proof_id DESC",[$studentId])->fetchAll();
}

function academic_evidence_review(int $proofId, string $decision, string $remarks, string $completionStatus = ''): void {
    if (!academic_foundation_schema_ready()) throw new DomainException('Migration 024 is required for academic evidence review.');
    $actor=current_user();
    if(($actor['role']??'')==='department_head'){
        $employee=profile($actor);
        $scope=query("SELECT 1 FROM academic_proofs proof JOIN students st ON st.student_id=proof.student_id JOIN programs prog ON prog.program_id=st.program_id WHERE proof.proof_id=? AND proof.evidence_purpose='subject_record' AND prog.department_id=?",[$proofId,(int)$employee['department_id']])->fetchColumn();
        if(!$scope)throw new DomainException('This evidence is outside your department.');
        $reviewer=['user'=>$actor,'employee_id'=>(int)$employee['employee_id']];
    }else{$reviewer = academic_foundation_verifier();}
    if ($proofId < 1 || !in_array($decision,['verified','rejected'],true) || trim($remarks)==='' || mb_strlen($remarks)>2000) throw new DomainException('Choose a decision and provide review remarks.');
    if (!in_array($completionStatus, ['', 'passed', 'failed', 'incomplete'], true)) throw new DomainException('Choose a supported verified academic outcome.');
    academic_foundation_transaction(static function() use($proofId,$decision,$remarks,$reviewer,$completionStatus):void {
        $proof=query('SELECT proof_id,student_id,verification_status,evidence_purpose FROM academic_proofs WHERE proof_id=? FOR UPDATE',[$proofId])->fetch();
        if (!$proof || $proof['verification_status']!=='pending') throw new DomainException('Only pending evidence can be reviewed.');
        $record = null;
        if ($proof['evidence_purpose'] === 'subject_record') {
            $linkedRecords = query('SELECT r.record_id,r.student_id,r.curriculum_subject_id,r.program_subject_identity_id,r.verification_status,cs.curriculum_id
                FROM academic_proof_records pr JOIN student_subject_records r ON r.record_id=pr.record_id
                LEFT JOIN curriculum_subjects cs ON cs.curriculum_subject_id=r.curriculum_subject_id
                WHERE pr.proof_id=? FOR UPDATE', [$proofId])->fetchAll();
            if ($decision === 'verified' && count($linkedRecords) !== 1) throw new DomainException('Subject evidence must link to exactly one record before an academic outcome can be verified.');
            if (count($linkedRecords) > 1 || ($linkedRecords && (int)$linkedRecords[0]['student_id'] !== (int)$proof['student_id'])) throw new DomainException('Subject evidence contains an inconsistent or cross-student record link.');
            $record = $linkedRecords[0] ?? null;
            $recordIdentityId=(int)($record['program_subject_identity_id']?:$record['curriculum_subject_id']?:0);
            if ($record && ($record['verification_status'] !== 'pending' || !$recordIdentityId)) throw new DomainException('Subject evidence is not linked to a pending record for the owning student.');
            if ($decision === 'verified' && !$record) throw new DomainException('Subject evidence is not linked to a pending record for the owning student.');
            if ($decision === 'rejected' && $completionStatus !== '') throw new DomainException('A rejected proof cannot set an academic outcome.');
            if ($decision === 'verified' && $record) {
                if (!in_array($completionStatus, ['passed','failed','incomplete'], true)) throw new DomainException('A verified subject record requires an explicit passed, failed, or incomplete outcome.');
                $studentProgram = query('SELECT program_id FROM students WHERE student_id=? AND is_deleted=0', [(int)$proof['student_id']])->fetchColumn();
                if(standalone_program_subject_identity_schema_ready()){
                    if(!$record['program_subject_identity_id']||!academic_evidence_subject_identity_resolves((int)$proof['student_id'],$recordIdentityId))throw new DomainException('The linked exact subject record is incomplete or does not belong to the student’s academic program.');
                    if(!academic_evidence_subject_is_requested((int)$proof['student_id'],$recordIdentityId) && !query('SELECT 1 FROM petition_prerequisite_evidence pe JOIN petitions p ON p.petition_id=pe.petition_id AND p.student_id=? JOIN program_subject_prerequisite_configuration_edges e ON e.configuration_id=p.prerequisite_configuration_id AND e.prerequisite_identity_id=pe.program_subject_identity_id WHERE pe.proof_id=? AND pe.program_subject_identity_id=?',[(int)$proof['student_id'],$proofId,$recordIdentityId])->fetchColumn())throw new DomainException('The linked standalone identity is no longer an exact prerequisite of a reviewed program subject.');
                }else{
                    if (!$studentProgram || !query('SELECT 1 FROM curriculums WHERE curriculum_id=? AND program_id=?', [(int)$record['curriculum_id'],(int)$studentProgram])->fetchColumn()) throw new DomainException('The linked curriculum subject does not belong to the student’s academic program.');
                    if (!curriculum_subject_identity_is_reviewed((int)$record['curriculum_id'],(int)$record['curriculum_subject_id'])) throw new DomainException('The curriculum-specific subject identity requires academic review before an outcome can be recorded.');
                    if (!academic_evidence_subject_identity_resolves((int)$proof['student_id'],(int)$record['curriculum_subject_id'])) throw new DomainException('The linked subject identity is ambiguous or no longer matches the student’s academic program.');
                }
            }
        } elseif ($completionStatus !== '') {
            throw new DomainException('Academic outcomes can only be recorded for subject-record evidence.');
        }
        if ($proof['evidence_purpose'] === 'subject_record' && $decision === 'verified' && $completionStatus === '') throw new DomainException('Select the verified academic outcome shown by the reviewed evidence.');
        query('INSERT INTO academic_proof_verifications(proof_id,method,result,verified_by,remarks,verified_at) VALUES(?,\'manual\',?,?,?,UTC_TIMESTAMP())',
            [$proofId,$decision,(int)$reviewer['employee_id'],trim($remarks)]);
        $proofUpdate=query('UPDATE academic_proofs SET verification_status=? WHERE proof_id=? AND verification_status=\'pending\'',[$decision,$proofId]);
        if ($proofUpdate->rowCount() !== 1) throw new DomainException('The evidence status changed before review; no decision was saved.');
        if ($record) {
            if ($decision === 'verified') {
                $recordColumn=$record['program_subject_identity_id']?'program_subject_identity_id':'curriculum_subject_id';
                $updated=query("UPDATE student_subject_records SET completion_status=?,verification_status='verified',verification_source='manual',verified_by=?,verified_at=UTC_TIMESTAMP()
                    WHERE record_id=? AND student_id=? AND {$recordColumn}=? AND verification_status='pending'",
                    [$completionStatus,(int)$reviewer['employee_id'],(int)$record['record_id'],(int)$proof['student_id'],$recordIdentityId]);
            } else {
                $recordColumn=$record['program_subject_identity_id']?'program_subject_identity_id':'curriculum_subject_id';
                $updated=query("UPDATE student_subject_records SET verification_status='rejected',verified_by=?,verified_at=UTC_TIMESTAMP()
                    WHERE record_id=? AND student_id=? AND {$recordColumn}=? AND verification_status='pending'",
                    [(int)$reviewer['employee_id'],(int)$record['record_id'],(int)$proof['student_id'],$recordIdentityId]);
            }
            if ($updated->rowCount() !== 1) throw new DomainException('The linked academic record changed before review; no decision was saved.');
        }
        audit('academic_evidence_'.$decision,(int)$reviewer['user']['user_id'],$proofId,json_encode(['student_id'=>(int)$proof['student_id'],'purpose'=>$proof['evidence_purpose'],'curriculum_subject_id'=>$record?(int)$record['curriculum_subject_id']:null,'record_id'=>$record?(int)$record['record_id']:null,'completion_status'=>$decision==='verified'?$completionStatus:null,'remarks'=>trim($remarks)],JSON_THROW_ON_ERROR));
    });
}

function academic_evidence_pending_review(): array {
    $rows = query("SELECT p.proof_id,p.student_id,p.storage_key,p.original_filename,p.evidence_purpose,p.file_size,p.uploaded_at,s.first_name,s.last_name,s.student_number,
            r.record_id,COALESCE(r.program_subject_identity_id,r.curriculum_subject_id) AS curriculum_subject_id,COALESCE(i.subject_code,d.subject_code,sub.subject_code) AS subject_code,COALESCE(i.subject_title,d.subject_title,sub.subject_name) AS subject_title
        FROM academic_proofs p JOIN students s ON s.student_id=p.student_id
        LEFT JOIN academic_proof_records pr ON pr.proof_id=p.proof_id
        LEFT JOIN student_subject_records r ON r.record_id=pr.record_id AND r.student_id=p.student_id
        LEFT JOIN program_subject_identities i ON i.program_subject_identity_id=r.program_subject_identity_id
        LEFT JOIN curriculum_subjects cs ON cs.curriculum_subject_id=r.curriculum_subject_id
        LEFT JOIN subjects sub ON sub.subject_id=cs.subject_id
        LEFT JOIN curriculum_subject_definitions d ON d.curriculum_subject_id=cs.curriculum_subject_id AND d.curriculum_id=cs.curriculum_id
        WHERE p.verification_status='pending' ORDER BY p.uploaded_at,p.proof_id")->fetchAll();
    foreach ($rows as &$row) {
        if ($row['evidence_purpose'] === 'subject_record') $row['claim'] = academic_evidence_claim($row['storage_key']);
        unset($row['storage_key']);
    }
    unset($row);
    return $rows;
}
