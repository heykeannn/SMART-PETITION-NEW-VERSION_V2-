<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

/** Activate only a newly registered, verified personal-email student awaiting approval. */
function approve_new_personal_student(int $studentId, int $actorUserId): void {
    $student = query("SELECT s.student_id,s.user_id,u.email,u.role,u.is_active,u.email_verified_at
        FROM students s JOIN users u ON u.user_id=s.user_id
        WHERE s.student_id=? AND s.is_deleted=0 FOR UPDATE", [$studentId])->fetch();
    if (!$student || $student['role'] !== 'student' || (int)$student['is_active'] !== 0
        || !$student['email_verified_at']
        || strtolower(substr((string)$student['email'], strrpos((string)$student['email'], '@') + 1)) === 'evsu.edu.ph'
        || !query("SELECT 1 FROM audit_logs WHERE action='student_registration_pending_approval' AND entity_id=? LIMIT 1", [(int)$student['user_id']])->fetchColumn()
        || query("SELECT 1 FROM audit_logs WHERE action='student_registration_approved' AND entity_id=? LIMIT 1", [(int)$student['user_id']])->fetchColumn()) {
        throw new DomainException('No newly registered, verified personal-email student is awaiting approval.');
    }

    $activated = query('UPDATE users SET is_active=1,auth_version=auth_version+1 WHERE user_id=? AND role=\'student\' AND is_active=0', [(int)$student['user_id']]);
    if ($activated->rowCount() !== 1) throw new DomainException('Student account approval could not be completed.');
    audit('student_registration_approved', $actorUserId, (int)$student['user_id']);
}

/**
 * Return the active/administrative impact of soft-deleting a student.
 * The counts are informational only; deletion never cascades into financial,
 * petition, assessment, PAOS, or academic history records.
 */
function student_deletion_impact(int $studentId): ?array {
    if ($studentId <= 0) return null;
    $student = query("SELECT s.student_id,s.user_id,s.student_number,s.first_name,s.last_name,
            s.program_id,s.year_level,s.is_deleted,s.deleted_at,s.deletion_reason,
            u.is_active,p.program_code,p.program_name
        FROM students s
        JOIN users u ON u.user_id=s.user_id
        JOIN programs p ON p.program_id=s.program_id
        WHERE s.student_id=?", [$studentId])->fetch();
    if (!$student) return null;

    $counts = [
        'petitions' => (int)query('SELECT COUNT(*) FROM petition_group_members WHERE student_id=?', [$studentId])->fetchColumn(),
        'active_petitions' => (int)query("SELECT COUNT(*) FROM petitions WHERE student_id=? AND status IN ('pending','under_review','approved')", [$studentId])->fetchColumn(),
        'shared_groups' => (int)query("SELECT COUNT(*) FROM petition_group_members pgm
            JOIN (SELECT group_id FROM petition_group_members GROUP BY group_id HAVING COUNT(*) > 1) shared
              ON shared.group_id=pgm.group_id
            WHERE pgm.student_id=?", [$studentId])->fetchColumn(),
        'payments' => (int)query("SELECT COUNT(*) FROM payments pay
            JOIN fee_assessments fa ON fa.assessment_id=pay.assessment_id
            JOIN petitions p ON p.petition_id=fa.petition_id
            WHERE p.student_id=?", [$studentId])->fetchColumn(),
        'paos_documents' => (int)query("SELECT COUNT(DISTINCT pd.paos_id) FROM paos_documents pd
            JOIN petition_group_members pgm ON pgm.group_id=pd.group_id
            WHERE pgm.student_id=?", [$studentId])->fetchColumn(),
        'academic_proofs' => (int)query('SELECT COUNT(*) FROM academic_proofs WHERE student_id=?', [$studentId])->fetchColumn(),
        'petition_documents' => (int)query("SELECT COUNT(*) FROM petition_documents pd
            JOIN petitions p ON p.petition_id=pd.petition_id
            WHERE p.student_id=?", [$studentId])->fetchColumn(),
        'enrollments' => (int)query('SELECT COUNT(*) FROM student_term_enrollments WHERE student_id=?', [$studentId])->fetchColumn(),
        'subject_records' => (int)query('SELECT COUNT(*) FROM student_subject_records WHERE student_id=?', [$studentId])->fetchColumn(),
        'notifications' => (int)query('SELECT COUNT(*) FROM notifications WHERE user_id=?', [(int)$student['user_id']])->fetchColumn(),
        'otp_records' => (int)query('SELECT COUNT(*) FROM student_otps WHERE student_id=?', [$studentId])->fetchColumn(),
    ];

    return array_merge($student, $counts);
}

/**
 * Soft-delete a student account and deactivate its login. The caller must own
 * the surrounding database transaction so a failure rolls back every write.
 * Historical financial, petition, PAOS, and academic records are retained.
 */
function student_account_soft_delete(int $studentId, int $actorUserId, string $reason, string $adminPassword): array {
    if ($studentId <= 0) throw new DomainException('Invalid student ID.');
    $reason = trim($reason);
    if ($reason === '' || mb_strlen($reason) > 255) {
        throw new DomainException('Enter a deletion reason of at most 255 characters.');
    }
    if ($adminPassword === '') throw new DomainException('Administrator password is required.');

    $actor = query("SELECT user_id,password_hash FROM users
        WHERE user_id=? AND role='superadmin' AND is_active=1 FOR UPDATE", [$actorUserId])->fetch();
    if (!$actor || !password_verify($adminPassword, (string)$actor['password_hash'])) {
        throw new DomainException('Administrator password is incorrect.');
    }

    $student = query("SELECT s.student_id,s.user_id,s.student_number,s.first_name,s.last_name,s.is_deleted,
            u.role,u.is_active
        FROM students s JOIN users u ON u.user_id=s.user_id
        WHERE s.student_id=? FOR UPDATE", [$studentId])->fetch();
    if (!$student || $student['role'] !== 'student') throw new DomainException('Student record not found.');
    if ((int)$student['is_deleted'] === 1) throw new DomainException('Student record is already deleted.');

    $impact = student_deletion_impact($studentId);
    if (!$impact) throw new DomainException('Student record not found.');

    // Deactivate the login and invalidate existing sessions. The account is
    // retained for referential integrity and audit history.
    query('UPDATE users SET is_active=0, auth_version=auth_version+1 WHERE user_id=?', [(int)$student['user_id']]);

    // Mark the student record deleted. Guard the update so a concurrent or
    // repeated request cannot silently delete the same record twice.
    $updated = query('UPDATE students SET is_deleted=1, deleted_at=UTC_TIMESTAMP(), deleted_by=?, deletion_reason=?
        WHERE student_id=? AND is_deleted=0', [$actorUserId, $reason, $studentId]);
    if ($updated->rowCount() !== 1) throw new DomainException('Student record is already deleted.');

    audit('superadmin_student_deleted', $actorUserId, $studentId, json_encode([
        'student_number' => $student['student_number'],
        'name' => $student['first_name'] . ' ' . $student['last_name'],
        'program_code' => $impact['program_code'],
        'year_level' => (int)$impact['year_level'],
        'reason' => $reason,
        'affected_petitions' => $impact['petitions'],
        'active_petitions' => $impact['active_petitions'],
        'shared_groups' => $impact['shared_groups'],
        'payments' => $impact['payments'],
        'paos_documents' => $impact['paos_documents'],
        'academic_proofs' => $impact['academic_proofs'],
        'petition_documents' => $impact['petition_documents'],
        'enrollments' => $impact['enrollments'],
        'subject_records' => $impact['subject_records'],
        'notifications' => $impact['notifications'],
        'otp_records' => $impact['otp_records'],
    ], JSON_THROW_ON_ERROR));

    return $impact;
}
