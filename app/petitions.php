<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/group_accounting.php';
require_once __DIR__ . '/curriculum_management.php';
function available_offerings(array $student): array {
    return student_curriculum_petition_subjects((int)($student['student_id'] ?? 0));
}
function upload_directory(): string {
    $directory = env('UPLOAD_DIR');
    if ($directory === '' || !is_dir($directory) || !is_writable($directory)) throw new RuntimeException('Configure private UPLOAD_DIR.');
    $directory = str_replace('\\', '/', (string)realpath($directory));
    // Fail closed even with Apache AllowOverride disabled. Documents must be outside the web root.
    $roots = [dirname(__DIR__), $_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__)];
    foreach ($roots as $root) {
        $root = rtrim(str_replace('\\', '/', (string)realpath($root)), '/');
        if ($root !== '' && (strcasecmp($directory, $root) === 0 || str_starts_with(strtolower($directory . '/'), strtolower($root . '/')))) throw new RuntimeException('UPLOAD_DIR must be outside the document root.');
    }
    return $directory;
}
function save_petition(array $user, array $student, array $fields, array $file): int {
    $subject = filter_var($fields['subject'] ?? '', FILTER_VALIDATE_INT);
    $term = filter_var($fields['semester'] ?? '', FILTER_VALIDATE_INT);
    $grade = $fields['grade'] ?? '';
    if (!$subject || !$term || !is_string($grade) || !in_array($grade, ['5.00','4.00','INC','DRP'], true)) throw new DomainException('Select a term, subject and declared grade.');
    $reason = $fields['reason'] ?? '';
    if (!is_string($reason) || mb_strlen($reason) > 2000) throw new DomainException('Reason must be at most 2,000 characters.');
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) throw new DomainException('Upload a PDF, JPG or PNG grade document (up to 5 MB).');
    $size = filesize($file['tmp_name']);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extensions = ['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'];
    if (!$size || $size > 5242880 || !isset($extensions[$mime])) throw new DomainException('Only PDF, JPG and PNG files up to 5 MB are allowed.');
    if ($mime !== 'application/pdf' && @getimagesize($file['tmp_name']) === false) throw new DomainException('Invalid image file.');
    $storageKey = bin2hex(random_bytes(24)) . '.' . $extensions[$mime];
    $target = upload_directory() . '/' . $storageKey;
    $pdo = db(); $pdo->beginTransaction(); $moved = false;
    try {
        // The offering row serializes group formation and simultaneous submissions.
        $offering = query('SELECT * FROM subject_offerings WHERE subject_id=? AND semester_id=? FOR UPDATE', [$subject, $term])->fetch();
        $eligibleRow = null;
        foreach (student_curriculum_petition_subjects((int)$student['student_id']) as $candidate) {
            if ((int)$candidate['subject_id'] === $subject && (int)$candidate['semester_id'] === $term) { $eligibleRow = $candidate; break; }
        }
        if (!$offering || !$eligibleRow) throw new DomainException('This subject/term is unavailable for your verified enrollment and program.');
        $curriculumSubjectId = (int)($eligibleRow['curriculum_subject_id'] ?? 0);
        $curriculumSubjectDb = $curriculumSubjectId > 0 ? $curriculumSubjectId : null;
        if ($curriculumSubjectId > 0) {
            $duplicate = query("SELECT petition_id FROM petitions WHERE student_id=? AND curriculum_subject_id=? AND semester_id=? AND status IN ('pending','under_review','approved')", [$student['student_id'], $curriculumSubjectId, $term])->fetch();
            $group = query('SELECT * FROM petition_groups WHERE curriculum_subject_id=? AND semester_id=? FOR UPDATE', [$curriculumSubjectId, $term])->fetch();
        } else {
            // Legacy rows have NULL curriculum_subject_id. The offering lock above
            // serializes this lookup and prevents duplicate legacy groups despite
            // MariaDB allowing multiple NULLs in a unique index.
            $duplicate = query("SELECT petition_id FROM petitions WHERE student_id=? AND subject_id=? AND curriculum_subject_id IS NULL AND semester_id=? AND status IN ('pending','under_review','approved')", [$student['student_id'], $subject, $term])->fetch();
            $group = query('SELECT * FROM petition_groups WHERE subject_id=? AND curriculum_subject_id IS NULL AND semester_id=? FOR UPDATE', [$subject, $term])->fetch();
        }
        if ($duplicate) throw new DomainException('You already have an active petition for this subject and term.');
        if (!$group) {
            // Legacy column retained for compatibility. Participation count is not an approval condition.
            if ($curriculumSubjectId > 0) {
                query('INSERT INTO petition_groups (reference_no, subject_id, curriculum_subject_id, semester_id, min_petitioners) VALUES (?, ?, ?, ?, 1)', ['EVSU-G-' . strtoupper(bin2hex(random_bytes(6))), $subject, $curriculumSubjectId, $term]);
            } else {
                query('INSERT INTO petition_groups (reference_no, subject_id, semester_id, min_petitioners) VALUES (?, ?, ?, 1)', ['EVSU-G-' . strtoupper(bin2hex(random_bytes(6))), $subject, $term]);
            }
            $group = ['group_id'=>(int)$pdo->lastInsertId(), 'status'=>'pending', 'curriculum_subject_id'=>$curriculumSubjectDb];
        }
        if (!in_array($group['status'], ['pending','under_review'], true)) throw new DomainException('This petition group is no longer accepting submissions.');
        if (query("SELECT 1 FROM petition_approvals WHERE group_id=? AND sequence_no=1 AND status='approved'", [$group['group_id']])->fetchColumn()) throw new DomainException('This petition group is no longer accepting submissions after Department Head approval.');
        query('INSERT INTO petitions (reference_no, group_id, student_id, subject_id, curriculum_subject_id, semester_id, declared_grade, reason) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', ['EVSU-P-' . strtoupper(bin2hex(random_bytes(6))), $group['group_id'], $student['student_id'], $subject, $curriculumSubjectDb, $term, $grade, trim($reason)]);
        $id = (int)$pdo->lastInsertId();
        query('INSERT INTO petition_group_members (group_id, student_id, petition_id) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE petition_id=VALUES(petition_id), joined_at=UTC_TIMESTAMP()', [$group['group_id'], $student['student_id'], $id]);
        $original = mb_substr(basename(str_replace('\\', '/', (string)$file['name'])), 0, 255);
        query('INSERT INTO petition_documents (petition_id, storage_key, original_filename, mime_type, file_size, sha256) VALUES (?, ?, ?, ?, ?, ?)', [$id, $storageKey, $original, $mime, $size, hash_file('sha256', $file['tmp_name'])]);
        if (!move_uploaded_file($file['tmp_name'], $target)) throw new RuntimeException('Private file storage failed.');
        $moved = true;
        audit('petition_submitted', (int)$user['user_id'], $id);
        $pdo->commit(); return $id;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($moved && is_file($target)) unlink($target);
        throw $error;
    }
}
function student_petitions(int $studentId): array {
    $identity = academic_identity_sql('s', 'd', 'p');
    return query("SELECT p.*, p.petition_id AS id, {$identity['code']} AS subject_code, {$identity['title']} AS subject_title,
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
function student_assessments(int $studentId): array {
    $identity = academic_identity_sql('s', 'd', 'p');
    return query("SELECT a.assessment_id AS id,p.petition_id, g.reference_no, {$identity['code']} AS subject_code, {$identity['title']} AS subject_title,
        COALESCE(ga.total_amount,a.amount) AS total_fee, a.amount AS my_share,t.academic_year,t.semester,
        ga.student_count,CONCAT(e.first_name,' ',e.last_name) AS instructor,
        COALESCE((SELECT SUM(pay.amount) FROM payments pay WHERE pay.assessment_id=a.assessment_id AND pay.status='paid' AND pay.verified_at IS NOT NULL),0) AS paid_amount,
        a.status FROM fee_assessments a JOIN petitions p ON p.petition_id=a.petition_id JOIN subjects s ON s.subject_id=p.subject_id
        JOIN petition_groups g ON g.group_id=p.group_id JOIN semesters t ON t.semester_id=p.semester_id
        LEFT JOIN group_assessments ga ON ga.group_assessment_id=a.group_assessment_id
        LEFT JOIN employees e ON e.employee_id=COALESCE(ga.faculty_id,g.assigned_faculty_id)
        {$identity['join']}
        WHERE p.student_id=? AND a.status='issued' ORDER BY a.assessment_id DESC", [$studentId])->fetchAll();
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

function executive_approval_dashboard(string $role): array {
    $step = workflow_step_for_role($role);
    if (!in_array($step, [4, 5], true)) throw new InvalidArgumentException('Invalid executive approval role.');
    $identity = academic_identity_sql('s', 'v', 'g');
    $rows = query("SELECT g.group_id,g.reference_no,g.status AS group_status,{$identity['code']} AS subject_code,{$identity['title']} AS subject_title,
        CONCAT(e.first_name,' ',e.last_name) AS instructor,
        (SELECT COUNT(*) FROM petition_group_members gm JOIN petitions p ON p.petition_id=gm.petition_id
         WHERE gm.group_id=g.group_id AND p.status IN ('pending','under_review','approved')) AS petitioners,
        current_approval.status AS decision
         FROM petition_groups g JOIN subjects s ON s.subject_id=g.subject_id {$identity['join']}
        LEFT JOIN employees e ON e.employee_id=g.assigned_faculty_id
        LEFT JOIN petition_approvals prior_approval ON prior_approval.group_id=g.group_id
            AND prior_approval.sequence_no=? AND prior_approval.approval_role=? AND prior_approval.status='approved'
        LEFT JOIN petition_approvals current_approval ON current_approval.group_id=g.group_id
            AND current_approval.sequence_no=? AND current_approval.approval_role=?
        WHERE prior_approval.approval_id IS NOT NULL OR current_approval.approval_id IS NOT NULL
        ORDER BY g.created_at DESC,g.group_id DESC", [$step-1, workflow_role_for_step($step-1), $step, $role])->fetchAll();
    $summary = []; $awaiting = 0; $acted = 0; $affected = 0;
    foreach ($rows as $row) {
        $pending = $row['decision'] === null && $row['group_status'] === 'under_review'
            && approved_workflow_prefix((int)$row['group_id'], $step-1)
            && group_fully_paid((int)$row['group_id']);
        if (!$pending && $row['decision'] === null) continue;
        if ($pending) { $awaiting++; $affected += (int)$row['petitioners']; }
        else $acted++;
        $status = $pending ? 'AWAITING MY APPROVAL' : ($row['decision'] === 'rejected' ? 'REJECTED'
            : ($row['group_status'] === 'approved' || $row['group_status'] === 'completed' ? 'FULLY APPROVED' : 'ACTED ON'));
        $summary[] = [
            'group_id'=>(int)$row['group_id'], 'reference'=>$row['reference_no'],
            'subject_code'=>$row['subject_code'], 'subject_title'=>$row['subject_title'],
            'petitioners'=>(int)$row['petitioners'], 'instructor'=>$row['instructor'] ?: 'Not yet assigned',
            'status'=>$status,
        ];
    }
    return ['rows'=>$summary, 'awaiting'=>$awaiting, 'acted'=>$acted, 'affected'=>$affected];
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
        || ($departmentId !== null && (int)$group['department_id'] !== $departmentId)) {
        throw new DomainException('You are not authorized to review petitions for this department.');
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

        if ($role === 'department_head' && $decision === 'approved') {
            if (!$group['assigned_faculty_id']) throw new DomainException('Please assign an instructor before approving this petition.');
            if (!group_instructor_valid($group, (int)$group['subject_id'])) throw new DomainException('The assigned instructor is no longer eligible. Select an active department instructor.');
            if (!eligible_group_members($groupId)) throw new DomainException('There are no eligible petitioners to approve.');
        }
        $existing = query('SELECT approval_id FROM petition_approvals WHERE group_id = ? AND sequence_no = ?', [$groupId, $sequenceNo])->fetch();
        if ($existing) {
            query('UPDATE petition_approvals 
                   SET approver_id = ?, status = ?, remarks = ?, acted_at = UTC_TIMESTAMP() 
                   WHERE approval_id = ?', [$employeeId, $decision, trim($remarks), $existing['approval_id']]);
        } else {
            query('INSERT INTO petition_approvals (group_id, sequence_no, approval_role, approver_id, status, remarks, acted_at) 
                   VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())', 
                   [$groupId, $sequenceNo, $role, $employeeId, $decision, trim($remarks)]);
        }

        if ($decision === 'rejected') {
            $newStatus = 'rejected';
            query('UPDATE petition_groups SET status = ? WHERE group_id = ?', [$newStatus, $groupId]);
            query('UPDATE petitions SET status = ? WHERE group_id = ?', [$newStatus, $groupId]);
        } else {
            $newStatus = ($sequenceNo === max(array_keys(PETITION_WORKFLOW))) ? 'approved' : 'under_review';
            query('UPDATE petition_groups SET status = ? WHERE group_id = ?', [$newStatus, $groupId]);
            query("UPDATE petitions SET status = ? WHERE group_id = ? AND status != 'rejected'", [$newStatus, $groupId]);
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
                . "Date and time: {$cancelledAt} UTC\n\n"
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
