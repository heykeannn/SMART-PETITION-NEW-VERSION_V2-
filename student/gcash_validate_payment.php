<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/group_accounting.php';
require_once dirname(__DIR__) . '/app/petitions.php';
require_once dirname(__DIR__) . '/app/gcash_settings.php';
require_once dirname(__DIR__) . '/app/gcash_receipt.php';

header('Content-Type: application/json; charset=utf-8');
$user = require_role('student');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'status' => 'method_not_allowed', 'message' => 'Method not allowed.'], JSON_THROW_ON_ERROR);
    exit;
}

function gcash_validation_response(array $payload, int $status = 200): never {
    http_response_code($status);
    echo json_encode($payload, JSON_THROW_ON_ERROR);
    exit;
}

$action = post('action');
if (!in_array($action, ['validate', 'revalidate', 'submit'], true)) {
    gcash_validation_response(['ok' => false, 'status' => 'invalid_action', 'message' => 'Validate the receipt before continuing.'], 422);
}

$student = profile($user);
$studentId = (int)$student['student_id'];
$assessmentId = filter_var(post('assessment_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($assessmentId === false) {
    gcash_validation_response(['ok' => false, 'status' => 'assessment_required', 'message' => 'The payment assessment is missing.'], 422);
}

$assessment = null;
foreach (student_assessments($studentId) as $row) {
    if ((int)$row['id'] === $assessmentId) { $assessment = $row; break; }
}
if (!$assessment || ($assessment['group_status'] ?? '') === 'cancelled') {
    gcash_validation_response(['ok' => false, 'status' => 'assessment_not_found', 'message' => 'Assessment not found.'], 404);
}
$payableCents = max(0, money_cents((string)$assessment['my_share']) - money_cents((string)$assessment['paid_amount']));
if ($payableCents === 0) {
    gcash_validation_response(['ok' => false, 'status' => 'nothing_due', 'message' => 'This assessment has no outstanding balance.'], 409);
}
if (!gcash_payment_settings()) {
    gcash_validation_response(['ok' => false, 'status' => 'gcash_unavailable', 'message' => 'GCash payment is currently unavailable.'], 409);
}

$reference = gcash_reference_normalize(post('reference'));
if ($reference === '') {
    gcash_validation_response(['ok' => false, 'status' => 'reference_required', 'message' => 'Enter the GCash transaction reference number.'], 422);
}
if (!gcash_reference_is_valid($reference)) {
    gcash_validation_response(['ok' => false, 'status' => 'invalid_reference', 'message' => 'Enter the complete 13-digit GCash transaction reference number.'], 422);
}
// Submission checks duplicates inside the transaction so a retry of the student's
// own pending payment can be answered idempotently instead of "reference used".
if ($action !== 'submit' && gcash_reference_already_used($reference)) {
    gcash_validation_response(['ok' => false, 'status' => 'reference_used', 'message' => 'This GCash reference number has already been used.'], 409);
}

try {
    if ($action === 'revalidate') {
        $payload = gcash_validation_token_verify(post('token'), $studentId, (int)$assessmentId, $reference);
        if (!$payload) {
            gcash_validation_response(['ok' => false, 'status' => 'invalid_validation', 'message' => 'The receipt validation expired or could not be verified. Validate the receipt again.'], 422);
        }
        gcash_validation_response([
            'ok' => true,
            'status' => 'validated',
            'message' => 'Receipt details were revalidated on the server. No payment has been recorded.',
            'reference' => $reference,
            'receipt_sha256' => (string)$payload['rh'],
            'expires_at' => (int)$payload['exp'],
            'persisted' => false,
        ]);
    }

    if ($action === 'submit') {
        $payload = gcash_validation_token_verify(post('token'), $studentId, (int)$assessmentId, $reference);
        if (!$payload) {
            gcash_validation_response(['ok' => false, 'status' => 'invalid_validation', 'message' => 'The receipt validation expired or could not be verified. Validate the receipt again.'], 422);
        }
    }

    if (!isset($_FILES['receipt']) || !is_array($_FILES['receipt'])) {
        gcash_validation_response(['ok' => false, 'status' => 'receipt_required', 'message' => 'Upload the GCash payment receipt.'], 422);
    }
    if (!rate_limit('gcash-receipt-ocr', (string)$studentId, 30, 900)) {
        gcash_validation_response(['ok' => false, 'status' => 'rate_limited', 'message' => 'Too many receipt validation attempts. Wait a few minutes and try again.'], 429);
    }
    $upload = gcash_receipt_upload($_FILES['receipt']);
    $directory = gcash_receipt_temp_directory();
    try {
        $ocr = gcash_receipt_extract_reference($upload['path'], $upload['mime'], $directory);
    } finally {
        gcash_receipt_cleanup($directory);
    }
    if (!hash_equals($ocr['reference'], $reference)) {
        gcash_validation_response([
            'ok' => false,
            'status' => 'reference_mismatch',
            'message' => 'The reference number on the receipt does not match the number you entered.',
            'ocr_reference' => $ocr['reference'],
        ], 422);
    }

    if ($action === 'validate') {
        $token = gcash_validation_token_create($studentId, (int)$assessmentId, $reference, $upload['sha256']);
        gcash_validation_response([
            'ok' => true,
            'status' => 'validated',
            'message' => 'Reference matched. Receipt details are validated; this does not confirm that money was received.',
            'reference' => $reference,
            'ocr_reference' => $ocr['reference'],
            'confidence' => $ocr['confidence'],
            'receipt_sha256' => $upload['sha256'],
            'token' => $token['token'],
            'expires_at' => $token['expires_at'],
            'persisted' => false,
        ]);
    }

    // Phase 5.4: persist a Pending Verification payment. The validation token must
    // describe the same receipt bytes that are being uploaded now.
    if (!hash_equals((string)$payload['rh'], $upload['sha256'])) {
        gcash_validation_response(['ok' => false, 'status' => 'invalid_validation', 'message' => 'The receipt changed after validation. Validate the receipt again.'], 422);
    }
    $idempotencyKey = 'gcash-' . hash('sha256', $studentId . ':' . $assessmentId . ':' . $reference . ':' . $upload['sha256']);
    $storedPath = null;
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $locked = query("SELECT a.assessment_id,a.amount,a.status,p.petition_id,p.student_id
            FROM fee_assessments a JOIN petitions p ON p.petition_id=a.petition_id
            WHERE a.assessment_id=? FOR UPDATE", [$assessmentId])->fetch();
        if (!$locked || (int)$locked['student_id'] !== $studentId || $locked['status'] !== 'issued') {
            $pdo->rollBack();
            gcash_validation_response(['ok' => false, 'status' => 'assessment_not_found', 'message' => 'Assessment not found.'], 404);
        }

        $existing = query('SELECT payment_id,amount,status,created_at FROM payments WHERE idempotency_key=?', [$idempotencyKey])->fetch();
        if ($existing) {
            $pdo->commit();
            gcash_validation_response([
                'ok' => true,
                'status' => 'pending_verification',
                'message' => 'This payment was already submitted for verification. No duplicate was recorded.',
                'payment_id' => (int)$existing['payment_id'],
                'reference' => $reference,
                'amount' => (string)$existing['amount'],
                'payment_status' => (string)$existing['status'],
                'submitted_at' => (string)$existing['created_at'],
                'status_url' => url('/student/gcash_payment_status.php?payment_id=' . (int)$existing['payment_id']),
                'receipt_url' => url('/student/gcash_receipt_view.php?payment_id=' . (int)$existing['payment_id']),
                'already_submitted' => true,
                'persisted' => true,
            ]);
        }

        if (query("SELECT payment_id FROM payments WHERE assessment_id=? AND provider='gcash' AND status IN ('pending','processing') LIMIT 1", [$assessmentId])->fetchColumn()) {
            $pdo->rollBack();
            gcash_validation_response(['ok' => false, 'status' => 'payment_pending', 'message' => 'A GCash payment for this assessment is already awaiting verification.'], 409);
        }

        $paidVerified = query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE assessment_id=? AND status='paid' AND verified_at IS NOT NULL", [$assessmentId])->fetchColumn();
        $payable = money_cents((string)$locked['amount']) - money_cents((string)$paidVerified);
        if ($payable < 1) {
            $pdo->rollBack();
            gcash_validation_response(['ok' => false, 'status' => 'nothing_due', 'message' => 'This assessment has no outstanding balance.'], 409);
        }
        if (query('SELECT 1 FROM payments WHERE provider_transaction_id=? OR receipt_reference=? LIMIT 1', [$reference, $reference])->fetchColumn()) {
            $pdo->rollBack();
            gcash_validation_response(['ok' => false, 'status' => 'reference_used', 'message' => 'This GCash reference number has already been used.'], 409);
        }

        $storedPath = gcash_receipt_store_upload($upload, gcash_receipt_storage_relative($upload['mime']));
        query("INSERT INTO payments (assessment_id,amount,currency,provider,provider_transaction_id,receipt_reference,receipt_path,receipt_sha256,idempotency_key,status)
            VALUES (?,?,'PHP','gcash',?,?,?,?,?,'pending')",
            [$assessmentId, cents_decimal($payable), $reference, $reference, $storedPath, $upload['sha256'], $idempotencyKey]);
        $paymentId = (int)$pdo->lastInsertId();
        audit('gcash_payment_submitted', (int)$user['user_id'], $paymentId, 'assessment ' . $assessmentId . ' reference ' . $reference);
        $submittedAt = (string)query('SELECT created_at FROM payments WHERE payment_id=?', [$paymentId])->fetchColumn();
        $pdo->commit();
        $storedPath = null;

        gcash_validation_response([
            'ok' => true,
            'status' => 'pending_verification',
            'message' => 'Payment submitted for verification. Your balance will change only after Cashier approval.',
            'payment_id' => $paymentId,
            'reference' => $reference,
            'amount' => cents_decimal($payable),
            'payment_status' => 'pending',
            'submitted_at' => $submittedAt,
            'status_url' => url('/student/gcash_payment_status.php?payment_id=' . $paymentId),
            'receipt_url' => url('/student/gcash_receipt_view.php?payment_id=' . $paymentId),
            'already_submitted' => false,
            'persisted' => true,
        ]);
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($storedPath !== null) {
            $absolute = gcash_receipt_resolve($storedPath);
            if ($absolute !== null) @unlink($absolute);
        }
        if ($error instanceof PDOException && $error->getCode() === '23000') {
            gcash_validation_response(['ok' => false, 'status' => 'reference_used', 'message' => 'This GCash reference number has already been used.'], 409);
        }
        throw $error;
    }
} catch (GcashReceiptException $error) {
    $serverFailure = in_array($error->reason, ['ocr_unavailable', 'storage_unavailable'], true);
    gcash_validation_response(['ok' => false, 'status' => $error->reason, 'message' => $error->getMessage()], $serverFailure ? 503 : 422);
} catch (Throwable $error) {
    error_log('GCash receipt validation failed: ' . get_class($error));
    gcash_validation_response(['ok' => false, 'status' => 'validation_unavailable', 'message' => 'Receipt validation is temporarily unavailable. Please try again.'], 503);
}
