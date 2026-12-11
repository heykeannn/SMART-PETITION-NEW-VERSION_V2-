<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';

// Integer hundredths throughout calculations; floats are used only by existing display code.
function money_cents(string $value): int {
    if (!preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D', $value, $m)) throw new DomainException('Enter a valid non-negative amount with at most two decimal places.');
    return (int)$m[1] * 100 + (int)str_pad($m[2] ?? '', 2, '0');
}
function cents_decimal(int $cents): string { return intdiv($cents, 100) . '.' . str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT); }
function cents_display(int $cents): string {
    if ($cents < 0) throw new DomainException('Currency amounts cannot be negative.');
    return number_format(intdiv($cents,100),0,'.',',') . '.' . str_pad((string)($cents % 100),2,'0',STR_PAD_LEFT);
}
function assessment_units_tenths(string $value, bool $allowZero = false): int {
    $value = trim($value);
    if (!preg_match('/^(0|[1-9][0-9]{0,2})(?:\.([0-9]))?$/D', $value, $m)) {
        throw new DomainException('Subject units and component hours must use at most one decimal place.');
    }
    $tenths = (int)$m[1] * 10 + (int)($m[2] ?? '0');
    if ((!$allowZero && $tenths < 1) || ($allowZero && $tenths < 0) || $tenths > 9999) throw new DomainException('Subject units or component hours are outside the supported range.');
    return $tenths;
}
function assessment_subject_multiplier(string $subjectType): int {
    return match ($subjectType) {
        'LEC' => 115,
        'LAB' => 120,
        default => throw new DomainException('Subject classification requires Accounting clarification.'),
    };
}
/** A manual academic review flag is not a financial classification. */
function assessment_subject_source_type(array $group): ?string {
    if (empty($group['program_subject_identity_id']) || (isset($group['financial_identity_valid']) && !$group['financial_identity_valid'])
        || ($group['subject_units'] ?? null) === null) {
        throw new DomainException('A valid exact subject identity, program association, and academic units are required before calculation.');
    }
    assessment_units_tenths((string)$group['subject_units']);
    if (($group['subject_lecture_hours'] ?? null) === null || ($group['subject_laboratory_hours'] ?? null) === null) return null;
    $lecture = assessment_units_tenths((string)$group['subject_lecture_hours'],true);
    $laboratory = assessment_units_tenths((string)$group['subject_laboratory_hours'],true);
    if ($lecture > 0 && $laboratory === 0) return 'LEC';
    if ($laboratory > 0 && $lecture === 0) return 'LAB';
    // Mixed lecture/laboratory components have no single source classification.
    // Returning null exposes the existing Accounting confirmation selector; the
    // multiplier is never inferred from mixed component hours.
    return null;
}
function assessment_subject_classification(array $group, ?string $accountingType = null): string {
    $sourceType = assessment_subject_source_type($group);
    if ($accountingType !== null && !in_array($accountingType, ['LEC','LAB'], true)) {
        throw new DomainException('Select Lecture or Laboratory as the financial subject type.');
    }
    if ($sourceType !== null && $accountingType !== null && $sourceType !== $accountingType) {
        throw new DomainException('The selected type conflicts with the existing subject classification.');
    }
    $type = $sourceType ?? $accountingType;
    if ($type === null) throw new DomainException('Accounting must select Lecture or Laboratory based on the actual subject classification.');
    return $type;
}
/** Reuse only a complete classification attached to this exact group's identity. */
function assessment_saved_subject_type(array $group, array|false $assessment): ?string {
    if (!$assessment || (int)($assessment['program_subject_identity_id'] ?? 0) !== (int)$group['program_subject_identity_id']) return null;
    $type = $assessment['subject_type'] ?? null;
    if (!in_array($type, ['LEC','LAB'], true)) return null;
    return ($assessment['subject_multiplier'] ?? '') === assessment_scaled_decimal(assessment_subject_multiplier($type),100,2) ? $type : null;
}
function assessment_computation_schema_ready(): bool {
    static $ready = null;
    if ($ready === null) {
        $required = ['program_subject_identity_id','subject_units','number_of_weeks','subject_type','subject_multiplier','unrounded_total'];
        $rows = query("SELECT column_name FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='group_assessments'")->fetchAll(PDO::FETCH_COLUMN);
        $ready = count(array_intersect($required,$rows)) === count($required);
    }
    return $ready;
}
function workflow_actor(string $role): array {
    $actor = current_user();
    if (!$actor || $actor['role'] !== $role) throw new DomainException('You are not authorized for this operation.');
    return [$actor, profile($actor)];
}
function faculty_subject_qualifications_available(): bool {
    static $available = null;
    if ($available === null) {
        $table = query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='faculty_subjects'")->fetchColumn();
        $available = (bool)$table;
    }
    return $available;
}
function department_has_subject_qualifications(int $department): bool {
    if (!faculty_subject_qualifications_available()) return false;
    return (bool)query("SELECT 1 FROM faculty_subjects fs JOIN employees e ON e.employee_id=fs.faculty_id
        WHERE e.department_id=? LIMIT 1", [$department])->fetchColumn();
}
function eligible_group_instructors(int $department, ?int $subjectId = null): array {
    $sql = "SELECT f.*, CONCAT(e.first_name,' ',e.last_name) AS name FROM faculty_profiles f
        JOIN employees e ON e.employee_id=f.faculty_id JOIN users u ON u.user_id=e.user_id
        WHERE e.department_id=? AND u.role='faculty' AND u.is_active=1";
    $params = [$department];
    if ($subjectId !== null && $subjectId > 0 && department_has_subject_qualifications($department)) {
        $sql .= " AND EXISTS (SELECT 1 FROM faculty_subjects fs WHERE fs.faculty_id=f.faculty_id AND fs.subject_id=?)";
        $params[] = $subjectId;
    }
    $sql .= " ORDER BY e.last_name,e.first_name";
    return query($sql, $params)->fetchAll();
}
function group_instructor_valid(array $group, ?int $subjectId = null): bool {
    $subjectId ??= (int)($group['subject_id'] ?? 0);
    $sql = "SELECT 1 FROM faculty_profiles f JOIN employees e ON e.employee_id=f.faculty_id
        JOIN users u ON u.user_id=e.user_id WHERE f.faculty_id=? AND e.department_id=? AND u.role='faculty' AND u.is_active=1";
    $params = [$group['assigned_faculty_id'], $group['department_id']];
    if ($subjectId > 0 && department_has_subject_qualifications((int)$group['department_id'])) {
        $sql .= " AND EXISTS (SELECT 1 FROM faculty_subjects fs WHERE fs.faculty_id=f.faculty_id AND fs.subject_id=?)";
        $params[] = $subjectId;
    }
    return (bool)query($sql, $params)->fetchColumn();
}
function assign_group_instructor(int $groupId, int $facultyId): void {
    [$actor, $employee] = workflow_actor('department_head');
    $pdo = db(); $pdo->beginTransaction();
    try {
        $g = query('SELECT g.*,s.department_id FROM petition_groups g JOIN subjects s ON s.subject_id=g.subject_id WHERE g.group_id=? FOR UPDATE', [$groupId])->fetch();
        if (!$g || (int)$g['department_id'] !== (int)$employee['department_id']) throw new DomainException('Petition group is outside your department.');
        if (!in_array($g['status'], ['pending','under_review'], true)
            || query("SELECT 1 FROM petition_approvals WHERE group_id=? AND status IN ('approved','rejected')", [$groupId])->fetchColumn()) throw new DomainException('Instructor assignment is locked after a decision.');
        $g['assigned_faculty_id'] = $facultyId;
        if (!group_instructor_valid($g, (int)$g['subject_id'])) throw new DomainException('Select an active instructor from this department.');
        query('UPDATE petition_groups SET assigned_faculty_id=?,assigned_by=?,assigned_at=UTC_TIMESTAMP() WHERE group_id=?', [$facultyId,$employee['employee_id'],$groupId]);
        audit('group_instructor_assigned', (int)$actor['user_id'], $groupId);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
function accounting_group(int $groupId, bool $lock = false): array {
    $identity = academic_identity_sql('s', 'd', 'g');
    $g = query("SELECT g.*,{$identity['code']} AS subject_code,{$identity['title']} AS subject_name,{$identity['units']} AS subject_units,
        {$identity['lecture_hours']} AS subject_lecture_hours,{$identity['laboratory_hours']} AS subject_laboratory_hours,
        {$identity['identity_review_status']} AS identity_review_status,{$identity['standalone_identity_id']} AS program_subject_identity_id,
        s.department_id,t.academic_year,t.semester,
        EXISTS (SELECT 1 FROM program_subject_identities fi JOIN programs fp ON fp.program_id=fi.program_id
            JOIN subject_programs fsp ON fsp.subject_id=fi.subject_id AND fsp.program_id=fi.program_id
            WHERE fi.program_subject_identity_id=g.program_subject_identity_id AND fi.subject_id=g.subject_id
              AND TRIM(fi.subject_code)<>'' AND TRIM(fi.subject_title)<>'') AS financial_identity_valid,
        CONCAT(e.first_name,' ',e.last_name) AS instructor,f.hourly_rate
        FROM petition_groups g JOIN subjects s ON s.subject_id=g.subject_id {$identity['join']} JOIN semesters t ON t.semester_id=g.semester_id
        LEFT JOIN employees e ON e.employee_id=g.assigned_faculty_id LEFT JOIN faculty_profiles f ON f.faculty_id=g.assigned_faculty_id
        WHERE g.group_id=?" . ($lock ? ' FOR UPDATE' : ''), [$groupId])->fetch();
    if (!$g || in_array($g['status'], ['rejected','cancelled'], true)
        || !query("SELECT 1 FROM petition_approvals WHERE group_id=? AND sequence_no=1 AND approval_role='department_head' AND status='approved'", [$groupId])->fetchColumn()) throw new DomainException('This petition is not approved by the Department Head.');
    return $g;
}
function eligible_group_members(int $groupId): array {
    return query("SELECT p.petition_id,p.student_id,st.user_id,st.student_number,CONCAT(st.first_name,' ',st.last_name) AS name
        FROM petition_group_members gm JOIN petitions p ON p.petition_id=gm.petition_id AND p.group_id=gm.group_id AND p.student_id=gm.student_id
        JOIN students st ON st.student_id=p.student_id JOIN users u ON u.user_id=st.user_id
        WHERE gm.group_id=? AND p.status IN ('pending','under_review','approved') AND st.is_deleted=0 AND u.is_active=1 AND u.role='student'
          AND EXISTS (SELECT 1 FROM student_term_enrollments en WHERE en.student_id=p.student_id AND en.status='enrolled')
        ORDER BY p.petition_id", [$groupId])->fetchAll();
}
function assessment_checked_multiply(int $left, int $right): int {
    if ($left < 0 || $right < 0 || ($left > 0 && $right > intdiv(PHP_INT_MAX,$left))) {
        throw new DomainException('The assessment exceeds the supported calculation range.');
    }
    return $left * $right;
}
function assessment_allocate_shares(int $totalCents, int $studentCount): array {
    if ($totalCents < 1 || $studentCount < 1 || $totalCents < $studentCount) {
        throw new DomainException('The assessment must provide at least one centavo per eligible petitioner.');
    }
    $base = intdiv($totalCents,$studentCount);
    $remainder = $totalCents % $studentCount;
    $shares = [];
    for ($index=0;$index<$studentCount;$index++) $shares[] = $base + ($index < $remainder ? 1 : 0);
    return $shares;
}
function assessment_scaled_decimal(int $numerator, int $denominator, int $scale): string {
    $whole = intdiv($numerator,$denominator);
    $fraction = $numerator % $denominator;
    if ($scale > 0) {
        $fraction *= 10 ** $scale;
        $fraction = intdiv($fraction,$denominator);
        return $whole . '.' . str_pad((string)$fraction,$scale,'0',STR_PAD_LEFT);
    }
    return (string)$whole;
}
/** Authoritative PAOS/Accounting calculation. All operands are exact integer-scaled values. */
function assessment_total(string $rate, string $units, string $weeks, string $subjectType): array {
    $rateCents = money_cents(trim($rate));
    if ($rateCents < 1) throw new DomainException('The assigned instructor must have a positive Super Admin-managed hourly rate.');
    $unitTenths = assessment_units_tenths($units);
    $weekValue = trim($weeks);
    if (!preg_match('/^[1-9][0-9]{0,4}$/D',$weekValue) || (int)$weekValue > 65535) {
        throw new DomainException('Enter a positive whole number of weeks within the supported range.');
    }
    $weekCount = (int)$weekValue;
    $multiplierHundredths = assessment_subject_multiplier($subjectType);
    $numerator = assessment_checked_multiply($rateCents,$unitTenths);
    $numerator = assessment_checked_multiply($numerator,$weekCount);
    $numerator = assessment_checked_multiply($numerator,$multiplierHundredths);
    // `numerator` is in 1/1000-cent units; rounding is half-up to the nearest cent.
    if ($numerator > PHP_INT_MAX - 500) throw new DomainException('The assessment exceeds the supported calculation range.');
    $totalCents = intdiv($numerator + 500,1000);
    if ($totalCents < 1 || $totalCents > 999999999999) throw new DomainException('The assessment exceeds the supported currency range.');
    return [
        'rate_amount'=>cents_decimal($rateCents),'rate_cents'=>$rateCents,
        'subject_units'=>assessment_scaled_decimal($unitTenths,10,1),'unit_tenths'=>$unitTenths,
        'number_of_weeks'=>$weekCount,'subject_type'=>$subjectType,
        'subject_multiplier'=>assessment_scaled_decimal($multiplierHundredths,100,2),
        'multiplier_hundredths'=>$multiplierHundredths,
        'unrounded_total'=>assessment_scaled_decimal($numerator,100000,5),
        'total_amount'=>cents_decimal($totalCents),'total_cents'=>$totalCents,
    ];
}
function save_group_assessment(int $groupId, string $weeks, ?string $accountingType = null): void {
    [$actor, $employee] = workflow_actor('accounting');
    if (!assessment_computation_schema_ready()) throw new DomainException('The financial computation schema migration is required before saving this assessment.');
    $pdo = db(); $pdo->beginTransaction();
    try {
        $g = accounting_group($groupId, true);
        if (!group_instructor_valid($g)) throw new DomainException('An eligible assigned instructor is required.');
        if ($g['hourly_rate'] === null || money_cents((string)$g['hourly_rate']) < 1) throw new DomainException('Super Admin must set a positive instructor hourly rate before calculating an assessment.');
        $existing = query('SELECT * FROM group_assessments WHERE group_id=? FOR UPDATE', [$groupId])->fetch();
        if ($existing && $existing['status'] === 'issued') throw new DomainException('Published assessments cannot be changed.');
        if ($existing && query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='group_assessment_workflow_events'")->fetchColumn()) {
            require_once __DIR__ . '/cashier_workflow.php';
            if (assessment_workflow_state((int)$existing['group_assessment_id']) === 'forwarded') throw new DomainException('This assessment is with Cashier. It must be returned to Accounting before editing.');
        }
        $sourceType = assessment_subject_source_type($g);
        $subjectType = assessment_subject_classification($g, $accountingType ?? ($sourceType === null ? assessment_saved_subject_type($g,$existing) : null));
        $calculation = assessment_total((string)$g['hourly_rate'],(string)$g['subject_units'],$weeks,$subjectType);
        $count = count(eligible_group_members($groupId));
        if ($count < 1 || $calculation['total_cents'] < $count) throw new DomainException('The group needs eligible petitioners and at least one centavo per student.');
        query("INSERT INTO group_assessments (group_id,faculty_id,program_subject_identity_id,rate_basis,rate_amount,teaching_hours,subject_units,number_of_weeks,subject_type,subject_multiplier,unrounded_total,total_amount,student_count,prepared_by,prepared_at)
            VALUES (?,?,?, 'hourly',?,NULL,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())
            ON DUPLICATE KEY UPDATE faculty_id=VALUES(faculty_id),program_subject_identity_id=VALUES(program_subject_identity_id),curriculum_units=NULL,rate_basis='hourly',rate_amount=VALUES(rate_amount),teaching_hours=NULL,subject_units=VALUES(subject_units),number_of_weeks=VALUES(number_of_weeks),subject_type=VALUES(subject_type),subject_multiplier=VALUES(subject_multiplier),unrounded_total=VALUES(unrounded_total),total_amount=VALUES(total_amount),student_count=VALUES(student_count),prepared_by=VALUES(prepared_by),prepared_at=UTC_TIMESTAMP()",
            [$groupId,$g['assigned_faculty_id'],$g['program_subject_identity_id'],$calculation['rate_amount'],$calculation['subject_units'],$calculation['number_of_weeks'],$calculation['subject_type'],$calculation['subject_multiplier'],$calculation['unrounded_total'],$calculation['total_amount'],$count,$employee['employee_id']]);
        audit('group_assessment_saved', (int)$actor['user_id'], $groupId);
        audit('assessment_subject_type_confirmed', (int)$actor['user_id'], $groupId, json_encode([
            'previous_type'=>$existing['subject_type'] ?? null,'subject_type'=>$subjectType,
            'subject_multiplier'=>$calculation['subject_multiplier'],
            'program_subject_identity_id'=>(int)$g['program_subject_identity_id'],
            'source'=>$sourceType === null ? 'accounting_selection' : 'subject_components',
            'accounting_employee_id'=>(int)$employee['employee_id'],
        ], JSON_THROW_ON_ERROR));
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
function publish_group_assessment_cashier(int $groupId): void {
    require_once __DIR__ . '/cashier_workflow.php';
    [$actor,$employee] = workflow_actor('cashier');
    if (!cashier_schema_ready()) throw new DomainException('Cashier publication requires migration 035.');
    if (!assessment_computation_schema_ready()) throw new DomainException('The financial computation schema migration is required before publishing this assessment.');
    $pdo = db(); $pdo->beginTransaction();
    try {
        $g = accounting_group($groupId, true);
        $a = query('SELECT * FROM group_assessments WHERE group_id=? FOR UPDATE', [$groupId])->fetch();
        if (!$a || $a['status'] !== 'draft' || assessment_workflow_state((int)$a['group_assessment_id']) !== 'forwarded') throw new DomainException('Only an assessment forwarded by Accounting can be published.');
        $members = validate_assessment_snapshot($groupId,$g,$a);
        $shares = assessment_allocate_shares(money_cents($a['total_amount']),count($members));
        foreach ($members as $index=>$member) {
            if (query("SELECT 1 FROM fee_assessments WHERE petition_id=? AND status='issued'", [$member['petition_id']])->fetchColumn()) throw new DomainException('A student already has an issued assessment. Existing obligations were not changed.');
            $revision = (int)query('SELECT COALESCE(MAX(revision_no),0)+1 FROM fee_assessments WHERE petition_id=?', [$member['petition_id']])->fetchColumn();
            query("INSERT INTO fee_assessments (petition_id,revision_no,amount,status,issued_by,issued_at,group_assessment_id) VALUES (?,?,?,'issued',?,UTC_TIMESTAMP(),?)",
                [$member['petition_id'],$revision,cents_decimal($shares[$index]),$employee['employee_id'],$a['group_assessment_id']]);
        }
        query("UPDATE group_assessments SET status='issued',published_by=?,published_at=UTC_TIMESTAMP() WHERE group_assessment_id=?", [$employee['employee_id'],$a['group_assessment_id']]);
        assessment_event((int)$a['group_assessment_id'],'published',(int)$actor['user_id']);
        audit('group_assessment_published_by_cashier', (int)$actor['user_id'], $groupId); $pdo->commit();
        // The current Accounting lifecycle has one committed authorization action:
        // publishing the issued assessment. There is no separate certification
        // record, so this committed publication is the authoritative financial
        // snapshot used for PAOS version 2. Draft saves never reach this point.
        try {
            require_once __DIR__ . '/paos.php';
            paos_after_stage($groupId,2);
        } catch (Throwable $paosError) {
            error_log('PAOS version 2 trigger failed for group ' . $groupId . ': ' . get_class($paosError));
        }
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
function accounting_groups(): array {
    $identity = academic_identity_sql('s', 'd', 'g');
    $handoff = (bool)query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='group_assessment_workflow_events'")->fetchColumn();
    $assessmentStatus = $handoff
        ? "CASE WHEN a.status='issued' THEN 'PUBLISHED' WHEN (SELECT ev.event_type FROM group_assessment_workflow_events ev WHERE ev.group_assessment_id=a.group_assessment_id ORDER BY ev.event_id DESC LIMIT 1)='forwarded' THEN 'FORWARDED' WHEN a.status='draft' THEN 'DRAFT' ELSE 'FOR ASSESSMENT' END"
        : "CASE WHEN a.status='issued' THEN 'PUBLISHED' WHEN a.status='draft' THEN 'DRAFT' ELSE 'FOR ASSESSMENT' END";
    return query("SELECT g.group_id,g.reference_no AS reference,{$identity['code']} AS subject_code,{$identity['title']} AS subject_title,
        CONCAT(e.first_name,' ',e.last_name) AS instructor,f.hourly_rate,a.rate_basis,a.rate_amount,a.total_amount,
        COALESCE(a.student_count,(SELECT COUNT(*) FROM petition_group_members gm JOIN petitions p ON p.petition_id=gm.petition_id WHERE gm.group_id=g.group_id AND p.status IN ('pending','under_review','approved'))) AS petitioners,
        {$assessmentStatus} AS status
        FROM petition_groups g JOIN subjects s ON s.subject_id=g.subject_id {$identity['join']}
        JOIN petition_approvals ap ON ap.group_id=g.group_id AND ap.sequence_no=1 AND ap.approval_role='department_head' AND ap.status='approved'
        LEFT JOIN employees e ON e.employee_id=g.assigned_faculty_id LEFT JOIN faculty_profiles f ON f.faculty_id=g.assigned_faculty_id
        LEFT JOIN group_assessments a ON a.group_id=g.group_id WHERE g.status NOT IN ('rejected','cancelled') ORDER BY ap.acted_at DESC")->fetchAll();
}
function payment_obligations(?int $groupId = null): array {
    $identity = academic_identity_sql('s', 'd', 'p');
    $sql = "SELECT a.*,p.group_id,g.reference_no,{$identity['code']} AS subject_code,st.student_number,CONCAT(st.first_name,' ',st.last_name) AS name,
        COALESCE((SELECT SUM(pay.amount) FROM payments pay WHERE pay.assessment_id=a.assessment_id AND pay.status='paid' AND pay.verified_at IS NOT NULL),0) AS paid_amount
        FROM fee_assessments a JOIN petitions p ON p.petition_id=a.petition_id JOIN petition_groups g ON g.group_id=p.group_id
        JOIN subjects s ON s.subject_id=p.subject_id {$identity['join']} JOIN students st ON st.student_id=p.student_id WHERE a.status='issued'";
    return query($sql . ($groupId ? ' AND p.group_id=?' : '') . ' ORDER BY a.assessment_id', $groupId ? [$groupId] : [])->fetchAll();
}
function group_fully_paid(int $groupId): bool {
    $members = eligible_group_members($groupId);
    if (!$members) return false;
    $obligations = [];
    foreach (payment_obligations($groupId) as $row) {
        $petitionId = (int)$row['petition_id'];
        if (isset($obligations[$petitionId])) return false;
        $obligations[$petitionId] = $row;
    }
    foreach ($members as $member) {
        $obligation = $obligations[(int)$member['petition_id']] ?? null;
        if (!$obligation || money_cents((string)$obligation['amount']) < 1
            || money_cents((string)$obligation['paid_amount']) < money_cents((string)$obligation['amount'])) return false;
    }
    return true;
}
function record_assessment_payment(int $assessmentId, string $amount, string $receipt): void {
    [$actor, $employee] = workflow_actor('accounting');
    $cents = money_cents($amount);
    if ($cents < 1 || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._\/-]{2,99}$/D',$receipt)) throw new DomainException('Enter a positive amount and a valid official receipt number.');
    $pdo = db(); $pdo->beginTransaction();
    try {
        $a = query("SELECT * FROM fee_assessments WHERE assessment_id=? AND status='issued' FOR UPDATE", [$assessmentId])->fetch();
        if (!$a) throw new DomainException('Issued assessment not found.');
        if (query("SELECT payment_id FROM payments WHERE assessment_id=? AND provider='paymongo_test' AND status IN ('pending','processing') LIMIT 1 FOR UPDATE",[$assessmentId])->fetchColumn()) {
            throw new DomainException('A PayMongo checkout is still unresolved. Reconcile it before recording an Accounting manual payment.');
        }
        $paid = query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE assessment_id=? AND status='paid' AND verified_at IS NOT NULL", [$assessmentId])->fetchColumn();
        if ($cents > money_cents($a['amount'])-money_cents((string)$paid)) throw new DomainException('Payment exceeds the outstanding balance or this assessment is already paid.');
        if (query("SELECT 1 FROM payments WHERE provider='manual_or' AND provider_transaction_id=?",[$receipt])->fetchColumn()) throw new DomainException('This official receipt has already been recorded.');
        query("INSERT INTO payments (assessment_id,amount,currency,provider,provider_transaction_id,idempotency_key,status,paid_at,receipt_reference,verified_at)
            VALUES (?,?,'PHP','manual_or',?,?,'paid',UTC_TIMESTAMP(),?,UTC_TIMESTAMP())",
            [$assessmentId,cents_decimal($cents),$receipt,'manual-or-'.hash('sha256',$receipt),$receipt]);
    // Verifying a receipt records payment only. Accounting must make a distinct,
    // authenticated stage-2 approval through process_group_approval().
    audit('payment_verified',(int)$actor['user_id'],$assessmentId); $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e instanceof PDOException && $e->getCode()==='23000') throw new DomainException('This official receipt has already been recorded.');
        throw $e;
    }
}

function publish_group_assessment_legacy(int $groupId): void {
    [$actor,$employee] = workflow_actor('accounting');
    if (!assessment_computation_schema_ready()) throw new DomainException('The financial computation schema migration is required before publishing this assessment.');
    $pdo = db(); $pdo->beginTransaction();
    try {
        $g = accounting_group($groupId, true);
        $a = query('SELECT * FROM group_assessments WHERE group_id=? FOR UPDATE', [$groupId])->fetch();
        if (!$a || $a['status'] !== 'draft') throw new DomainException('Save a draft assessment first; published assessments cannot be published again.');
        if (cashier_schema_ready() && assessment_workflow_state((int)$a['group_assessment_id']) === 'forwarded') throw new DomainException('A forwarded assessment cannot be published through the legacy Accounting path.');
        if (!group_instructor_valid($g) || (int)$a['faculty_id'] !== (int)$g['assigned_faculty_id']) throw new DomainException('Instructor eligibility has changed. Review the assessment.');
        if ($a['rate_basis'] !== 'hourly' || $a['number_of_weeks'] === null || $a['subject_units'] === null || $a['subject_type'] === null
            || (int)$a['program_subject_identity_id'] !== (int)$g['program_subject_identity_id']) {
            throw new DomainException('This legacy fixed or incomplete draft cannot be published under the confirmed formula. Save a new formula-based draft first.');
        }
        if ($g['hourly_rate'] === null || money_cents((string)$a['rate_amount']) !== money_cents((string)$g['hourly_rate'])) throw new DomainException('The instructor rate changed. Recalculate and review the draft before publishing.');
        $currentType = assessment_subject_classification($g, assessment_saved_subject_type($g,$a));
        if ($currentType !== $a['subject_type'] || assessment_units_tenths((string)$g['subject_units']) !== assessment_units_tenths((string)$a['subject_units'])) {
            throw new DomainException('The subject classification or units changed. Recalculate and review the draft before publishing.');
        }
        $recalculated = assessment_total((string)$g['hourly_rate'],(string)$g['subject_units'],(string)$a['number_of_weeks'],$currentType);
        if ($recalculated['total_amount'] !== $a['total_amount'] || $recalculated['unrounded_total'] !== $a['unrounded_total']
            || $recalculated['subject_multiplier'] !== $a['subject_multiplier']) {
            throw new DomainException('The saved financial calculation no longer matches the authoritative formula. Save the draft again.');
        }
        $members = eligible_group_members($groupId); $count = count($members);
        if (!$count || $count !== (int)$a['student_count']) throw new DomainException('Eligible petitioners changed. Save and review the draft again.');
        $shares = assessment_allocate_shares(money_cents($a['total_amount']),$count);
        foreach ($members as $index=>$member) {
            if (query("SELECT 1 FROM fee_assessments WHERE petition_id=? AND status='issued'", [$member['petition_id']])->fetchColumn()) throw new DomainException('A student already has an issued assessment. Existing obligations were not changed.');
            $revision = (int)query('SELECT COALESCE(MAX(revision_no),0)+1 FROM fee_assessments WHERE petition_id=?', [$member['petition_id']])->fetchColumn();
            query("INSERT INTO fee_assessments (petition_id,revision_no,amount,status,issued_by,issued_at,group_assessment_id) VALUES (?,?,?,'issued',?,UTC_TIMESTAMP(),?)",
                [$member['petition_id'],$revision,cents_decimal($shares[$index]),$employee['employee_id'],$a['group_assessment_id']]);
        }
        query("UPDATE group_assessments SET status='issued',published_by=?,published_at=UTC_TIMESTAMP() WHERE group_assessment_id=?", [$employee['employee_id'],$a['group_assessment_id']]);
        audit('group_assessment_published', (int)$actor['user_id'], $groupId); $pdo->commit();
        // The current Accounting lifecycle has one committed authorization action:
        // publishing the issued assessment. There is no separate certification
        // record, so this committed publication is the authoritative financial
        // snapshot used for PAOS version 2. Draft saves never reach this point.
        try {
            require_once __DIR__ . '/paos.php';
            paos_after_stage($groupId,2);
        } catch (Throwable $paosError) {
            error_log('PAOS version 2 trigger failed for group ' . $groupId . ': ' . get_class($paosError));
        }
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

function publish_group_assessment(int $groupId): void {
    require_once __DIR__ . '/cashier_workflow.php';
    if (cashier_financial_workflow_enabled()) {
        publish_group_assessment_cashier($groupId);
        return;
    }
    publish_group_assessment_legacy($groupId);
}
