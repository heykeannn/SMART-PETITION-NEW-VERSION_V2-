<?php
declare(strict_types=1);

require_once __DIR__ . '/group_payment_certification.php';

/** Available student courses for the Cashier's display filter. */
function cashier_gcash_course_options(): array {
    return query('SELECT program_id,program_code,program_name FROM programs ORDER BY program_code,program_name')->fetchAll();
}

/** GCash payment history visible to authenticated Cashiers across the school. */
function cashier_pending_gcash_payments(array $actor, ?int $programId = null): array {
    if (($actor['role'] ?? '') !== 'cashier') return [];
    $programFilter = $programId === null ? '' : ' AND st.program_id=?';
    $params = $programId === null ? [] : [$programId];
    return query("SELECT pay.payment_id,pay.assessment_id,pay.amount,pay.provider_transaction_id,
            pay.receipt_reference,pay.receipt_path,pay.receipt_sha256,pay.rejection_reason,pay.status,pay.created_at,
            fa.amount AS required_amount,
            fa.currency AS assessment_currency,
            p.group_id,p.student_id,g.reference_no,s.subject_code,s.subject_name,
            st.student_number,CONCAT(st.first_name,' ',st.last_name) AS student_name,
            st.program_id,pr.program_code,pr.program_name
        FROM payments pay JOIN fee_assessments fa ON fa.assessment_id=pay.assessment_id
        JOIN petitions p ON p.petition_id=fa.petition_id
        JOIN petition_groups g ON g.group_id=p.group_id
        JOIN subjects s ON s.subject_id=p.subject_id
        JOIN students st ON st.student_id=p.student_id
        JOIN programs pr ON pr.program_id=st.program_id
        WHERE pay.provider='gcash' AND pay.status IN ('pending','paid','failed') AND fa.status='issued'
          AND g.status NOT IN ('cancelled','rejected') AND pay.currency='PHP'{$programFilter}
        ORDER BY CASE pay.status WHEN 'pending' THEN 0 WHEN 'paid' THEN 1 ELSE 2 END,
            g.reference_no,s.subject_code,st.student_number,pay.created_at,pay.payment_id", $params)->fetchAll();
}

/** Verify actual receipt or reject a student's pending GCash submission atomically. */
function cashier_decide_gcash_payment(array $actor, int $paymentId, string $decision,
        string $rejectionReason = '', bool $confirmReceived = false): array {
    if (($actor['role'] ?? '') !== 'cashier') throw new DomainException('Cashier access is required.');
    if (!in_array($decision, ['verify', 'reject'], true)) throw new DomainException('Select a valid payment decision.');
    $reason = trim($rejectionReason);
    if ($decision === 'verify' && !$confirmReceived) {
        throw new DomainException('Confirm that the GCash transaction was received before verifying.');
    }
    if ($decision === 'reject' && mb_strlen($reason) > 500) {
        throw new DomainException('Rejection reason must be no longer than 500 characters.');
    }

    $identity = query("SELECT assessment_id FROM payments WHERE payment_id=? AND provider='gcash'", [$paymentId])->fetchColumn();
    if (!$identity) throw new DomainException('Pending GCash payment not found.');

    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Match the student submission lock order so competing operations serialize safely.
        $assessment = query("SELECT fa.assessment_id,fa.amount,fa.status,p.group_id,g.status AS group_status
            FROM fee_assessments fa JOIN petitions p ON p.petition_id=fa.petition_id
            JOIN petition_groups g ON g.group_id=p.group_id
            WHERE fa.assessment_id=? FOR UPDATE", [(int)$identity])->fetch();
        $payment = query("SELECT payment_id,assessment_id,amount,currency,provider_transaction_id,
                receipt_reference,status
            FROM payments WHERE payment_id=? AND provider='gcash' FOR UPDATE", [$paymentId])->fetch();
        if (!$assessment || !$payment || (int)$payment['assessment_id'] !== (int)$identity
            || $assessment['status'] !== 'issued'
            || in_array($assessment['group_status'], ['cancelled','rejected'], true)) {
            throw new DomainException('Pending GCash payment not found.');
        }
        if (!gpc_actor_can_access_group($actor, (int)$assessment['group_id'])) {
            throw new DomainException('This payment is outside your authorized department scope.');
        }
        if ($payment['status'] !== 'pending' || $payment['currency'] !== 'PHP') {
            throw new DomainException('This payment has already been decided or is unavailable.');
        }

        if ($decision === 'verify') {
            $paidCents = money_cents((string)query("SELECT COALESCE(SUM(amount),0) FROM payments
                WHERE assessment_id=? AND status='paid' AND verified_at IS NOT NULL AND currency='PHP'",
                [(int)$identity])->fetchColumn());
            $outstandingCents = max(0, money_cents((string)$assessment['amount']) - $paidCents);
            if ($outstandingCents < 1 || money_cents((string)$payment['amount']) !== $outstandingCents) {
                throw new DomainException('The submitted amount no longer matches this assessment’s outstanding balance. Reconcile it before verifying.');
            }
            $changed = query("UPDATE payments SET status='paid',paid_at=UTC_TIMESTAMP(),verified_at=UTC_TIMESTAMP(),rejection_reason=NULL
                WHERE payment_id=? AND provider='gcash' AND status='pending'", [$paymentId])->rowCount();
            if ($changed !== 1) throw new DomainException('This payment has already been decided.');
            audit('gcash_payment_verified', (int)$actor['user_id'], $paymentId, json_encode([
                'assessment_id'=>(int)$identity,'amount_cents'=>$outstandingCents,
                'reference'=>(string)$payment['provider_transaction_id'],
            ], JSON_THROW_ON_ERROR));
        } else {
            $storedReason = $reason === '' ? null : $reason;
            $changed = query("UPDATE payments SET status='failed',rejection_reason=?
                WHERE payment_id=? AND provider='gcash' AND status='pending'", [$storedReason,$paymentId])->rowCount();
            if ($changed !== 1) throw new DomainException('This payment has already been decided.');
            audit('gcash_payment_rejected', (int)$actor['user_id'], $paymentId, json_encode([
                'assessment_id'=>(int)$identity,'reason'=>$storedReason,
                'reference'=>(string)$payment['provider_transaction_id'],
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        }
        $pdo->commit();
        return ['decision'=>$decision,'payment_id'=>$paymentId,'amount'=>(string)$payment['amount']];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
