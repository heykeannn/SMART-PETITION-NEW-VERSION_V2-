<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';

// Integer hundredths throughout calculations; floats are used only by existing display code.
function money_cents(string $value): int {
    if (!preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D', $value, $m)) throw new DomainException('Enter a valid non-negative amount with at most two decimal places.');
    return (int)$m[1] * 100 + (int)str_pad($m[2] ?? '', 2, '0');
}
function cents_decimal(int $cents): string { return intdiv($cents, 100) . '.' . str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT); }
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
    $g = query("SELECT g.*,{$identity['code']} AS subject_code,{$identity['title']} AS subject_name,{$identity['units']} AS units,s.department_id,t.academic_year,t.semester,
        CONCAT(e.first_name,' ',e.last_name) AS instructor,f.hourly_rate
        FROM petition_groups g JOIN subjects s ON s.subject_id=g.subject_id {$identity['join']} JOIN semesters t ON t.semester_id=g.semester_id
        LEFT JOIN employees e ON e.employee_id=g.assigned_faculty_id LEFT JOIN faculty_profiles f ON f.faculty_id=g.assigned_faculty_id
        WHERE g.group_id=?" . ($lock ? ' FOR UPDATE' : ''), [$groupId])->fetch();
    if (!$g || in_array($g['status'], ['rejected','cancelled'], true)
        || !query("SELECT 1 FROM petition_approvals WHERE group_id=? AND sequence_no=1 AND approval_role='department_head' AND status='approved'", [$groupId])->fetchColumn()) throw new DomainException('This petition is not approved by the Department Head.');
    return $g;
}
function eligible_group_members(int $groupId): array {
    return query("SELECT p.petition_id,p.student_id,st.student_number,CONCAT(st.first_name,' ',st.last_name) AS name
        FROM petition_group_members gm JOIN petitions p ON p.petition_id=gm.petition_id
        JOIN students st ON st.student_id=p.student_id JOIN users u ON u.user_id=st.user_id
        JOIN student_term_enrollments en ON en.student_id=p.student_id AND en.semester_id=p.semester_id
        WHERE gm.group_id=? AND p.status IN ('pending','under_review','approved') AND en.status='enrolled' AND u.is_active=1 AND u.role='student'
        ORDER BY p.petition_id", [$groupId])->fetchAll();
}
function assessment_total(string $basis, string $rate, string $hours): array {
    if (!in_array($basis, ['hourly','fixed'], true)) throw new DomainException('Choose hourly or fixed compensation.');
    $r = money_cents($rate); $h = $basis === 'fixed' ? 100 : money_cents($hours);
    if ($r < 1 || $h < 1 || $h > 9999999 || $r > intdiv(99999999999900, $h)) throw new DomainException('Enter positive compensation and hours within the supported amount range.');
    return [$r, $h, intdiv($r * $h + 50, 100)];
}
function save_group_assessment(int $groupId, string $basis, string $rate, string $hours): void {
    [$actor, $employee] = workflow_actor('accounting');
    $pdo = db(); $pdo->beginTransaction();
    try {
        $g = accounting_group($groupId, true);
        if (!group_instructor_valid($g)) throw new DomainException('An eligible assigned instructor is required.');
        if ($g['hourly_rate'] === null) throw new DomainException('Accounting must set the instructor hourly rate before calculating an assessment.');
        // Hourly compensation always uses the authoritative profile, never a posted override.
        [$r,$h,$total] = assessment_total($basis, $basis === 'hourly' ? (string)$g['hourly_rate'] : $rate, $hours);
        $existing = query('SELECT * FROM group_assessments WHERE group_id=? FOR UPDATE', [$groupId])->fetch();
        if ($existing && $existing['status'] === 'issued') throw new DomainException('Published assessments cannot be changed.');
        $count = count(eligible_group_members($groupId));
        if ($count < 1 || $total < $count) throw new DomainException('The group needs eligible petitioners and at least one centavo per student.');
        query("INSERT INTO group_assessments (group_id,faculty_id,rate_basis,rate_amount,teaching_hours,total_amount,student_count,prepared_by,prepared_at)
            VALUES (?,?,?,?,?,?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE faculty_id=VALUES(faculty_id),rate_basis=VALUES(rate_basis),rate_amount=VALUES(rate_amount),teaching_hours=VALUES(teaching_hours),total_amount=VALUES(total_amount),student_count=VALUES(student_count),prepared_by=VALUES(prepared_by),prepared_at=UTC_TIMESTAMP()",
            [$groupId,$g['assigned_faculty_id'],$basis,cents_decimal($r),cents_decimal($h),cents_decimal($total),$count,$employee['employee_id']]);
        audit('group_assessment_saved', (int)$actor['user_id'], $groupId); $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
function publish_group_assessment(int $groupId): void {
    [$actor,$employee] = workflow_actor('accounting');
    $pdo = db(); $pdo->beginTransaction();
    try {
        $g = accounting_group($groupId, true);
        $a = query('SELECT * FROM group_assessments WHERE group_id=? FOR UPDATE', [$groupId])->fetch();
        if (!$a || $a['status'] !== 'draft') throw new DomainException('Save a draft assessment first; published assessments cannot be published again.');
        if (!group_instructor_valid($g) || (int)$a['faculty_id'] !== (int)$g['assigned_faculty_id']) throw new DomainException('Instructor eligibility has changed. Review the assessment.');
        if ($g['hourly_rate'] === null) throw new DomainException('Accounting must set the instructor hourly rate before publishing.');
        if ($a['rate_basis'] === 'hourly' && money_cents((string)$a['rate_amount']) !== money_cents((string)$g['hourly_rate'])) throw new DomainException('The instructor rate changed. Recalculate and review the draft before publishing.');
        $members = eligible_group_members($groupId); $count = count($members);
        if (!$count || $count !== (int)$a['student_count']) throw new DomainException('Eligible petitioners changed. Save and review the draft again.');
        $total = money_cents($a['total_amount']); $base = intdiv($total,$count); $extra = $total % $count;
        foreach ($members as $index=>$member) {
            if (query("SELECT 1 FROM fee_assessments WHERE petition_id=? AND status='issued'", [$member['petition_id']])->fetchColumn()) throw new DomainException('A student already has an issued assessment. Existing obligations were not changed.');
            $revision = (int)query('SELECT COALESCE(MAX(revision_no),0)+1 FROM fee_assessments WHERE petition_id=?', [$member['petition_id']])->fetchColumn();
            query("INSERT INTO fee_assessments (petition_id,revision_no,amount,status,issued_by,issued_at,group_assessment_id) VALUES (?,?,?,'issued',?,UTC_TIMESTAMP(),?)",
                [$member['petition_id'],$revision,cents_decimal($base+($index<$extra?1:0)),$employee['employee_id'],$a['group_assessment_id']]);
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
function accounting_groups(): array {
    $identity = academic_identity_sql('s', 'd', 'g');
    return query("SELECT g.group_id,g.reference_no AS reference,{$identity['code']} AS subject_code,{$identity['title']} AS subject_title,
        CONCAT(e.first_name,' ',e.last_name) AS instructor,f.hourly_rate,a.rate_basis,a.rate_amount,a.total_amount,
        COALESCE(a.student_count,(SELECT COUNT(*) FROM petition_group_members gm JOIN petitions p ON p.petition_id=gm.petition_id WHERE gm.group_id=g.group_id AND p.status IN ('pending','under_review','approved'))) AS petitioners,
        CASE WHEN a.status='issued' THEN 'PUBLISHED' WHEN a.status='draft' THEN 'DRAFT' ELSE 'FOR ASSESSMENT' END AS status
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
        $paid = query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE assessment_id=? AND status='paid' AND verified_at IS NOT NULL", [$assessmentId])->fetchColumn();
        if ($cents > money_cents($a['amount'])-money_cents((string)$paid)) throw new DomainException('Payment exceeds the outstanding balance or this assessment is already paid.');
        if (query("SELECT 1 FROM payments WHERE provider='manual_or' AND provider_transaction_id=?",[$receipt])->fetchColumn()) throw new DomainException('This official receipt has already been recorded.');
        query("INSERT INTO payments (assessment_id,amount,currency,provider,provider_transaction_id,idempotency_key,status,paid_at,receipt_reference,verified_at)
            VALUES (?,?,'PHP','manual_or',?,?,'paid',UTC_TIMESTAMP(),?,UTC_TIMESTAMP())",
            [$assessmentId,cents_decimal($cents),$receipt,'manual-or-'.hash('sha256',$receipt),$receipt]);
    $groupId = (int)query("SELECT p.group_id FROM fee_assessments a JOIN petitions p ON p.petition_id = a.petition_id WHERE a.assessment_id = ?", [$assessmentId])->fetchColumn();

    if (group_fully_paid($groupId)) {
        // All paid, advance workflow
        $empId = (int)$employee['employee_id'];

        $existing = query('SELECT approval_id FROM petition_approvals WHERE group_id = ? AND sequence_no = 2', [$groupId])->fetch();
        if (!$existing) {
            query('INSERT INTO petition_approvals (group_id, sequence_no, approval_role, approver_id, status, remarks, acted_at)
                   VALUES (?, 2, "accounting", ?, "approved", "Full payment received and verified.", UTC_TIMESTAMP())',
                   [$groupId, $empId]);

            query("UPDATE petition_groups SET status = 'under_review' WHERE group_id = ?", [$groupId]);
            query("UPDATE petitions SET status = 'under_review' WHERE group_id = ? AND status != 'rejected'", [$groupId]);
        }
    }

    audit('payment_verified',(int)$actor['user_id'],$assessmentId); $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e instanceof PDOException && $e->getCode()==='23000') throw new DomainException('This official receipt has already been recorded.');
        throw $e;
    }
}
