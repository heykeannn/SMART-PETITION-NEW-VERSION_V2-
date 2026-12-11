<?php
require_once __DIR__ . '/petitions.php';
require_once __DIR__ . '/academic_setup.php';
require_once __DIR__ . '/academic_evidence.php';
$error = '';
$academicResolution = student_petition_profile((int)$accountProfile['student_id']);
$studentId = (int)$accountProfile['student_id'];
$studentIdentity = $accountProfile + ['program_code'=>(string)($academicResolution['student']['program_code'] ?? '')];
$asyncUpload = strcasecmp((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''), 'XMLHttpRequest') === 0;
$sendUploadResult = static function (array $payload, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG);
    exit;
};
$submissionAvailable = petition_submission_schema_ready();

// Expose only the selected row(s), never raw OCR output or identity diagnostics.
$summary = static function (array $record): array {
    $result = array_intersect_key($record, array_flip(['code','title','grade','year','semester','section','program','confidence','ambiguous']));
    $result['attempts'] = array_map(static fn(array $row): array => array_intersect_key($row,
        array_flip(['grade','year','semester','section','completion_grade','confidence'])), $record['attempts'] ?? []);
    return $result;
};
$enrich = static function (array $offering) use ($studentId): array {
    $items = [];
    foreach ($offering['direct_prerequisite_items'] as $item) {
        $resolved = petition_prerequisite_identity_is_resolved_for_evidence($offering, $item, $studentId);
        $state = $item['completion_state'];
        $evidence = $item['evidence_status'];
        $reviewMessage = match (true) {
            !$resolved => 'This prerequisite identity has multiple or conflicting matches. Contact the academic office before uploading evidence.',
            $state === 'passed' => 'Verified as passed',
            $evidence === 'pending' => 'Evidence submitted — awaiting authorized academic review',
            $evidence === 'rejected' => 'Additional evidence required — the previous evidence was not accepted',
            $state === 'failed' => 'Verified failed — does not satisfy this requirement',
            $state === 'incomplete' => 'Verified incomplete — does not satisfy this requirement',
            default => 'Evidence required',
        };
        $id = (int)$item['curriculum_subject_id'];
        $canUpload = $resolved && $state !== 'passed';
        $items[] = ['curriculum_subject_id'=>$id, 'subject_code'=>$item['subject_code'], 'subject_name'=>$item['subject_name'],
            'completion_state'=>$state, 'completion_message'=>$resolved ? $item['completion_message'] : '', 'evidence_status'=>$evidence,
            'identity_status'=>$resolved ? 'resolved' : 'unresolved',
            'can_upload'=>$canUpload, 'requires_evidence'=>$state !== 'passed', 'existing_verified_proof_id'=>$state==='passed'?academic_evidence_verified_subject_proof_id($studentId,$id):0, 'review_message'=>$reviewMessage,
            'instruction'=>$canUpload ? $item['subject_code'].' — '.$item['subject_name'].' is a prerequisite of '
                .$offering['subject_code'].' — '.$offering['subject_name'].'. Please upload your grade record showing successful completion.' : '',
            'record'=>$resolved ? academic_evidence_latest_subject_claim($studentId, $id) : null];
    }
    return $items;
};
$applicationEligibility = static function(array $offering) use($studentId,$accountProfile): array {
    $eligibility=petition_preliminary_application_eligibility($offering,$studentId);
    if(!$eligibility['eligible'])return $eligibility;
    $blocker=petition_submission_blocker($accountProfile,$offering);
    return ['eligible'=>$blocker==='','message'=>$blocker];
};
$statusPayload = static function (array $offering) use ($enrich, $submissionAvailable, $applicationEligibility): array {
    $preliminaryEligibility = $applicationEligibility($offering);
    return ['prerequisite_status'=>$offering['prerequisite_status'], 'prerequisite_items'=>$enrich($offering),
        'eligible'=>$preliminaryEligibility['eligible'], 'submission_available'=>$submissionAvailable,
        'message'=>$preliminaryEligibility['message']];
};
$draftFields = [];
    $contextKeys = ['academic_year','semester','subject','curriculum_subject_id'];
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = post('form_action');
    foreach ($contextKeys as $key) $draftFields[$key] = post($key);
    $readFile = static fn(string $key): array => is_array($_FILES[$key] ?? null) ? $_FILES[$key] : [];
    $boundTarget = static fn(array $offering): array => [
        'student'=>$studentId, 'subject'=>(int)$offering['subject_id'], 'term'=>(int)$offering['semester_id'],
        'identity'=>(int)$offering['curriculum_subject_id'], 'academic_year'=>$offering['academic_year'],
    ];
    try {
        if ($action === 'check_grade_record') {
            unset($_SESSION['petition_grade_check'], $_SESSION['petition_prerequisite_checks']);
            $candidate = petition_application_offering($accountProfile, $draftFields);
            $_SESSION['petition_application_draft'] = $draftFields;
            $file = $readFile('grade_record');
            [, $mime] = petition_grade_file($file);
            try {
                $record = petition_extract_grade_record($file['tmp_name'], $mime, $candidate, $studentIdentity);
            } catch (PetitionGradeIdentityConflict $conflict) {
                throw $conflict;
            } catch (DomainException) {
                $sendUploadResult(['ok'=>true, 'extraction_state'=>'manual_review_required',
                    'message'=>'We could not reliably read this record. Upload a clearer document or contact the academic office.']);
            }
            $record = $summary($record);
            $preliminary = petition_grade_preliminary_result((string)($record['grade'] ?? ''), 'target');
            $ready = $preliminary['state'] === 'failed_target' && empty($record['ambiguous']);
            if (!$ready) $sendUploadResult(['ok'=>true,'record'=>$record,'preliminary'=>$preliminary,'eligible'=>false,
                'submission_available'=>$submissionAvailable,'message'=>$preliminary['message']]);
            $_SESSION['petition_grade_check'] = $boundTarget($candidate) + [
                'ready'=>$ready, 'code'=>$record['code'], 'title'=>$record['title'], 'preliminary'=>$preliminary,
                'hash'=>hash_file('sha256',$file['tmp_name']), 'record'=>$record];
            $sendUploadResult(['ok'=>true, 'record'=>$record,'preliminary'=>$preliminary] + $statusPayload($candidate));
        }
        if (in_array($action, ['check_prerequisite_record','upload_prerequisite_evidence','refresh_prerequisite_status'], true)) {
            $candidate = petition_application_offering($accountProfile, $draftFields);
            if ($action === 'refresh_prerequisite_status') $sendUploadResult(['ok'=>true] + $statusPayload($candidate));
            $target = $boundTarget($candidate);
            $targetReceipt = $_SESSION['petition_grade_check'] ?? [];
            if (empty($targetReceipt['ready']) || array_intersect_key($targetReceipt, $target) !== $target
                || $targetReceipt['code'] !== $candidate['subject_code'] || $targetReceipt['title'] !== $candidate['subject_name']) {
                throw new DomainException('Check the grade record for this petition subject and term first.');
            }
            $prerequisiteId = filter_var(post('prerequisite_curriculum_subject_id'), FILTER_VALIDATE_INT) ?: 0;
            $prerequisite = petition_application_prerequisite($accountProfile, $candidate, $prerequisiteId);
            $file = $readFile('prerequisite_proof');
            [, $mime] = petition_grade_file($file);
            if ($mime === 'application/pdf') petition_pdf_page_count($file['tmp_name']); // Reject invalid or oversized-page PDFs even for review-only submissions.
            $binding = $target + ['prerequisite'=>$prerequisiteId, 'hash'=>hash_file('sha256',$file['tmp_name']), 'target_hash'=>$targetReceipt['hash']];
            if ($action === 'check_prerequisite_record') {
                unset($_SESSION['petition_prerequisite_checks'][$prerequisiteId]);
                try {
                    $record = $summary(petition_extract_grade_record($file['tmp_name'], $mime, $prerequisite, $studentIdentity, true));
                } catch (PetitionGradeIdentityConflict $conflict) {
                    throw $conflict;
                } catch (DomainException) {
                    $record = null;
                }
                $preliminary = !empty($record['grade']) && empty($record['ambiguous'])
                    ? petition_grade_preliminary_result((string)$record['grade'],'prerequisite')
                    : ['state'=>'unresolved','message'=>'The prerequisite grade could not be read reliably. Upload a clearer document.'];
                $token = bin2hex(random_bytes(24));
                $_SESSION['petition_prerequisite_checks'][$prerequisiteId] = ['token'=>$token, 'binding'=>$binding, 'record'=>$record,'preliminary'=>$preliminary];
                $sendUploadResult(['ok'=>true, 'record'=>$record, 'can_submit'=>$preliminary['state']==='passed', 'receipt'=>$token,
                    'preliminary'=>$preliminary,'message'=>$preliminary['message']]);
            }
            $receipt = $_SESSION['petition_prerequisite_checks'][$prerequisiteId] ?? [];
            if (empty($receipt['token']) || !hash_equals($receipt['token'], post('prerequisite_receipt')) || ($receipt['binding'] ?? null) !== $binding) {
                throw new DomainException('Check the same prerequisite document before submitting it for review.');
            }
            $proofId = academic_evidence_submit($user, $accountProfile, $file, 'subject_record', $prerequisiteId, $draftFields, $receipt['record']);
            unset($_SESSION['petition_prerequisite_checks'][$prerequisiteId]);
            $sendUploadResult(['ok'=>true, 'record'=>$receipt['record'], 'proof_id'=>$proofId,
                'message'=>'Prerequisite evidence submitted. It is awaiting authorized academic review.'] + $statusPayload(petition_application_offering($accountProfile, $draftFields)));
        }
        if ($action !== 'submit_petition') throw new DomainException('Select a supported application action.');
        if (empty($_SESSION['petition_grade_check']['ready']) || ($_SESSION['petition_grade_check']['preliminary']['state'] ?? '')!=='failed_target') throw new DomainException('The selected subject must preliminarily read as a failed grade of 5.0 before it can be submitted.');
        $uploaded=$_FILES['prerequisite_proofs'] ?? [];
        $prerequisiteFiles=[];
        if(is_array($uploaded['name'] ?? null)) foreach($uploaded['name'] as $id=>$name) {
            $errorCode=(int)($uploaded['error'][$id] ?? UPLOAD_ERR_NO_FILE);
            if($errorCode!==UPLOAD_ERR_OK) throw new DomainException('A required prerequisite upload did not complete. Select the file again and retry.');
            $prerequisiteFiles[(int)$id]=['name'=>$name,'type'=>$uploaded['type'][$id] ?? '', 'tmp_name'=>$uploaded['tmp_name'][$id] ?? '',
                'error'=>$errorCode,'size'=>$uploaded['size'][$id] ?? 0];
        }
        $draftFields['prerequisite_receipts']=$_POST['prerequisite_receipts'] ?? [];
        $petitionId = save_petition($user, $accountProfile, $draftFields, $readFile('grade_record'), $prerequisiteFiles);
        unset($_SESSION['petition_application_draft'], $_SESSION['petition_grade_check'], $_SESSION['petition_prerequisite_checks']);
        flash('Petition submitted successfully. Your grade record is pending staff review.');
        if ($asyncUpload) $sendUploadResult(['ok'=>true, 'message'=>'Your petition and supporting document were received and are pending staff review.',
            'redirect'=>url('/student/student_myPetition.php'), 'petition_id'=>$petitionId]);
        redirect('/student/student_myPetition.php');
    } catch (DomainException $exception) {
        if ($asyncUpload) $sendUploadResult(['ok'=>false, 'message'=>$exception->getMessage()], 422);
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        $reference=bin2hex(random_bytes(6));
        $storageFailure=$exception instanceof RuntimeException && (str_contains($exception->getMessage(),'UPLOAD_DIR')||str_starts_with($exception->getMessage(),'Private '));
        $sqlState=$exception instanceof PDOException?preg_replace('/[^A-Z0-9]/i','',(string)$exception->getCode()):'none';
        $driverCode=$exception instanceof PDOException?(int)($exception->errorInfo[1]??0):0;
        error_log('EVSU petition request failed reference='.$reference.' type='.get_class($exception).' sqlstate='.$sqlState.' driver='.$driverCode.' category='.($storageFailure?'private_storage':'persistence'));
        $error=$storageFailure
            ? 'Your petition could not be saved because private evidence storage is unavailable. Contact the system administrator with reference '.$reference.'.'
            : 'Your petition could not be saved. Please retry; if it fails again, contact the system administrator with reference '.$reference.'.';
        if($asyncUpload)$sendUploadResult(['ok'=>false,'message'=>$error,'reference'=>$reference],503);
        http_response_code(503);
    }
}
$applicationDraft = $draftFields ?: ($_SESSION['petition_application_draft'] ?? []);
$subjectLoadError = false;
try {
    $subjects = array_values(array_filter(available_offerings($accountProfile, true),
        static fn(array $subject): bool => petition_preliminary_application_eligibility($subject,$studentId)['eligible']));
}
catch (Throwable $exception) {
    error_log('Petition offering list failed: '.get_class($exception));
    $subjects = [];
    $subjectLoadError = true;
}
$targetReceipt = $_SESSION['petition_grade_check'] ?? [];
foreach ($subjects as &$subject) {
    $subject['direct_prerequisite_items'] = $enrich($subject);
    if (empty($targetReceipt['ready']) || ($targetReceipt['student'] ?? null) !== $studentId
        || ($applicationDraft['academic_year'] ?? '') !== $subject['academic_year']
        || ($applicationDraft['semester'] ?? '') !== (string)$subject['semester_id']
        || ($applicationDraft['subject'] ?? '') !== (string)$subject['subject_id']
        || ($applicationDraft['curriculum_subject_id'] ?? '') !== (string)$subject['curriculum_subject_id']
        || $targetReceipt['identity'] !== (int)$subject['curriculum_subject_id'] || $targetReceipt['term'] !== (int)$subject['semester_id']) continue;
    $applicationDraft['target_record'] = $targetReceipt['record'];
    foreach ($subject['direct_prerequisite_items'] as &$item) {
        if ($item['completion_state'] !== 'unknown') $item['record'] = academic_evidence_latest_subject_claim($studentId, $item['curriculum_subject_id']);
    }
    unset($item);
}
unset($subject);
$termOptions = [];
foreach ($subjects as $subject) {
    $termOptions[(int)$subject['semester_id']] = ['academic_year'=>(string)$subject['academic_year'], 'semester'=>(string)$subject['semester']];
}
$academicYears = array_values(array_unique(array_column($termOptions, 'academic_year')));
rsort($academicYears, SORT_NATURAL);
$registeredProgram = (string)($academicResolution['student']['program_code'] ?? 'your academic program');
$subjectAvailabilityMessage = 'No petitionable subject offerings are currently available for ' . $registeredProgram . '. Contact the academic office if a required subject is missing.';
if ($subjectLoadError) $subjectAvailabilityMessage = 'Available subjects could not be loaded. Refresh the page or contact the academic office.';
if ($academicResolution['state'] !== 'ready') {
    $subjectAvailabilityMessage = student_academic_resolution_message((string)($academicResolution['state'] ?? ''));
} elseif (!student_has_verified_enrollment($studentId)) {
    $subjectAvailabilityMessage = 'Your enrollment is pending verification. Please contact the System Administrator to verify your academic enrollment before submitting a petition.';
}
