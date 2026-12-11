<?php
declare(strict_types=1);

require_once __DIR__ . '/group_accounting.php';

/** Integer-centavo helper for derived payment read models. */
function group_payment_sum_cents(array $rows, string $field): int {
    $sum = 0;
    foreach ($rows as $row) $sum += money_cents((string)($row[$field] ?? '0.00'));
    return $sum;
}

/** Published fee-assessment rows are the immutable eligible-membership snapshot. */
function group_payment_members(int $groupId, int $groupAssessmentId): array {
    return query("SELECT fa.assessment_id,fa.petition_id,fa.amount,fa.currency,st.student_id,st.student_number,
            CONCAT(st.first_name,' ',st.last_name) AS student_name,
            COALESCE(SUM(CASE WHEN pay.status='paid' AND pay.verified_at IS NOT NULL AND pay.currency='PHP' THEN pay.amount ELSE 0 END),0) AS verified_paid,
            MAX(CASE WHEN pay.status='paid' AND pay.verified_at IS NOT NULL THEN pay.verified_at END) AS last_verified_at
        FROM fee_assessments fa JOIN petitions p ON p.petition_id=fa.petition_id
        JOIN students st ON st.student_id=p.student_id
        LEFT JOIN payments pay ON pay.assessment_id=fa.assessment_id
        WHERE p.group_id=? AND fa.group_assessment_id=? AND fa.status='issued' AND fa.currency='PHP'
        GROUP BY fa.assessment_id,fa.petition_id,fa.amount,fa.currency,st.student_id,st.student_number,st.first_name,st.last_name
        ORDER BY st.student_number,fa.assessment_id",[$groupId,$groupAssessmentId])->fetchAll();
}

function group_payment_summary(int $groupId, int $groupAssessmentId): ?array {
    $assessment = query("SELECT ga.group_assessment_id,ga.group_id,ga.total_amount,ga.student_count,ga.status,
            g.reference_no,s.subject_code,s.subject_name,CONCAT(e.first_name,' ',e.last_name) AS instructor
        FROM group_assessments ga JOIN petition_groups g ON g.group_id=ga.group_id
        JOIN subjects s ON s.subject_id=g.subject_id LEFT JOIN faculty_profiles f ON f.faculty_id=ga.faculty_id
        LEFT JOIN employees e ON e.employee_id=f.faculty_id
        WHERE ga.group_id=? AND ga.group_assessment_id=? AND ga.status='issued'",[$groupId,$groupAssessmentId])->fetch();
    if (!$assessment) return null;
    $assessment['assessment_status']=$assessment['status'];
    unset($assessment['status']);
    $members = group_payment_members($groupId,$groupAssessmentId);
    if (!$members || count($members)!==(int)$assessment['student_count']) return null;
    $totalCents = money_cents((string)$assessment['total_amount']);
    $verifiedCents = 0; $outstandingCents = 0; $paidCount = 0; $memberRows = [];
    foreach ($members as $member) {
        $due = money_cents((string)$member['amount']);
        $paid = money_cents((string)$member['verified_paid']);
        $remaining = max(0,$due-$paid); $verifiedCents += $paid;
        $outstandingCents += $remaining;
        if ($remaining===0) $paidCount++;
        $member['verified_paid_cents']=$paid; $member['outstanding_cents']=$remaining;
        $member['payment_status']=$remaining===0?'Fully Paid':($paid>0?'Partially Paid':'Unpaid');
        $memberRows[]=$member;
    }
    return $assessment + [
        'members'=>$memberRows,'eligible_count'=>count($memberRows),'paid_count'=>$paidCount,
        'unpaid_count'=>count($memberRows)-$paidCount,'total_cents'=>$totalCents,
        'verified_cents'=>$verifiedCents,'outstanding_cents'=>$outstandingCents,
        'completion_percent'=>count($memberRows)>0?round($paidCount*100/count($memberRows),1):0,
        'status'=>$paidCount===count($memberRows)?'Fully Paid':($verifiedCents>0?'Partially Paid':'Unpaid'),
    ];
}

function student_group_payment_tracker(int $studentId, int $assessmentId): ?array {
    $identity=query("SELECT fa.assessment_id,fa.amount,p.group_id,p.student_id,fa.group_assessment_id
        FROM fee_assessments fa JOIN petitions p ON p.petition_id=fa.petition_id
        WHERE fa.assessment_id=? AND p.student_id=? AND fa.status='issued' AND fa.group_assessment_id IS NOT NULL",
        [$assessmentId,$studentId])->fetch();
    if (!$identity) return null;
    $summary=group_payment_summary((int)$identity['group_id'],(int)$identity['group_assessment_id']);
    if (!$summary) return null;
    foreach ($summary['members'] as $member) if ((int)$member['student_id']===$studentId) {
        $summary['my_assessed_cents']=money_cents((string)$member['amount']);
        $summary['my_paid_cents']=(int)$member['verified_paid_cents'];
        $summary['my_outstanding_cents']=(int)$member['outstanding_cents'];
        return $summary;
    }
    return null;
}

/** History is restricted to the authenticated student's issued assessment rows. */
function student_payment_history(int $studentId): array {
    $rows=query("SELECT pay.payment_id,pay.amount,pay.currency,pay.provider,pay.provider_transaction_id,pay.status,
            pay.created_at,pay.verified_at,pay.receipt_reference,pc.confirmation_id,pc.confirmation_reference,
            g.reference_no,s.subject_code,s.subject_name,mps.state AS mock_state,pcs.state AS paymongo_state
        FROM payments pay JOIN fee_assessments fa ON fa.assessment_id=pay.assessment_id
        JOIN petitions p ON p.petition_id=fa.petition_id JOIN petition_groups g ON g.group_id=p.group_id
        JOIN subjects s ON s.subject_id=p.subject_id
        LEFT JOIN payment_confirmations pc ON pc.payment_id=pay.payment_id AND pc.student_id=?
        LEFT JOIN mock_payment_sessions mps ON mps.payment_id=pay.payment_id
        LEFT JOIN paymongo_checkout_sessions pcs ON pcs.payment_id=pay.payment_id
        WHERE p.student_id=? AND fa.status='issued' ORDER BY pay.created_at DESC,pay.payment_id DESC",
        [$studentId,$studentId])->fetchAll();
    foreach($rows as &$row)if($row['status']!=='paid')$row['status']=payment_history_display_status($row);
    unset($row);return $rows;
}

function student_payment_confirmation(int $paymentId,int $studentId): ?array {
    return query("SELECT pay.payment_id,pay.amount,pay.currency,pay.provider,pay.provider_transaction_id,pay.status,
            pay.paid_at,pay.verified_at,pay.receipt_reference,pc.confirmation_reference,pc.payment_method,
            st.student_id,st.student_number,st.first_name,st.last_name,g.reference_no,s.subject_code,s.subject_name,
            fa.amount AS assessed_amount
        FROM payments pay JOIN fee_assessments fa ON fa.assessment_id=pay.assessment_id
        JOIN petitions p ON p.petition_id=fa.petition_id JOIN students st ON st.student_id=p.student_id
        JOIN petition_groups g ON g.group_id=p.group_id JOIN subjects s ON s.subject_id=p.subject_id
        LEFT JOIN payment_confirmations pc ON pc.payment_id=pay.payment_id AND pc.student_id=st.student_id
        WHERE pay.payment_id=? AND p.student_id=? AND fa.status='issued' AND pay.status='paid'
          AND pay.verified_at IS NOT NULL AND pay.currency='PHP'",[$paymentId,$studentId])->fetch() ?: null;
}

/** Authorized Cashier read model; shares the existing cashier assessment scope. */
function cashier_group_payment_summaries(string $search='',string $status=''): array {
    require_once __DIR__ . '/cashier_preview.php';
    $rows=[];
    foreach (cashier_preview_groups() as $group) {
        $assessment=cashier_preview_assessment((int)$group['group_id']);
        if (!$assessment || $assessment['status']!=='issued') continue;
        $summary=group_payment_summary((int)$group['group_id'],(int)$assessment['group_assessment_id']);
        if (!$summary) continue;
        $label=(string)$summary['reference_no'].' '.$summary['subject_code'].' '.$summary['subject_name'];
        if ($search!=='' && mb_stripos($label,$search)===false) continue;
        if ($status!=='' && strtolower($summary['status'])!==strtolower($status)) continue;
        $rows[]=$summary;
    }
    return $rows;
}

function cashier_payment_transaction_history(int $groupId,int $groupAssessmentId): array {
    $scope=group_payment_summary($groupId,$groupAssessmentId);
    if (!$scope) return [];
    $rows=query("SELECT pay.payment_id,pay.amount,pay.currency,pay.provider,pay.provider_transaction_id,pay.status,
            pay.created_at,pay.verified_at,pay.receipt_reference,pc.confirmation_id,pc.confirmation_reference,
            st.student_id,st.student_number,CONCAT(st.first_name,' ',st.last_name) AS student_name,
            mps.state AS mock_state,pcs.state AS paymongo_state
        FROM fee_assessments fa JOIN petitions p ON p.petition_id=fa.petition_id JOIN students st ON st.student_id=p.student_id
        JOIN payments pay ON pay.assessment_id=fa.assessment_id
        LEFT JOIN payment_confirmations pc ON pc.payment_id=pay.payment_id AND pc.student_id=st.student_id
        LEFT JOIN mock_payment_sessions mps ON mps.payment_id=pay.payment_id
        LEFT JOIN paymongo_checkout_sessions pcs ON pcs.payment_id=pay.payment_id
        WHERE p.group_id=? AND fa.group_assessment_id=? AND fa.status='issued'
        ORDER BY pay.created_at DESC,pay.payment_id DESC",[$groupId,$groupAssessmentId])->fetchAll();
    foreach($rows as &$row)if($row['status']!=='paid')$row['status']=payment_history_display_status($row);
    unset($row);return $rows;
}

function payment_history_display_status(array $payment): string {
    if (($payment['status']??'')==='paid' && !empty($payment['verified_at'])) return 'paid';
    if (($payment['status']??'')==='refunded') return 'refunded';
    if (($payment['mock_state']??'')==='expired'||($payment['paymongo_state']??'')==='expired') return 'expired';
    if (in_array(($payment['mock_state']??''),['creating','unknown'],true)||in_array(($payment['paymongo_state']??''),['creating','unknown'],true)) return 'unresolved';
    if (($payment['status']??'')==='cancelled') return 'cancelled';
    if (($payment['status']??'')==='processing') return 'unresolved';
    return (string)($payment['status']??'unknown');
}

function payment_internal_reference(int $paymentId): string {
    return 'EVSU-PAY-'.str_pad((string)$paymentId,10,'0',STR_PAD_LEFT);
}
