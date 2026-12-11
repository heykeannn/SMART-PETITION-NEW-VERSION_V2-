<?php
declare(strict_types=1);
require_once __DIR__.'/group_accounting.php';

function maya_is_sandbox_enabled(): bool {
    // Phase 5.1 uses GCash QR only; keep historical sandbox code inactive.
    return false;
    if (!in_array(env('APP_ENV'), ['local', 'test'], true)
        || !in_array(env('MAYA_MODE'), ['sandbox'], true)
        || !in_array(strtolower(env('MAYA_ENABLED')), ['1', 'true'], true)
        || in_array(strtolower(env('MAYA_LIVE_PAYMENTS_ENABLED', 'false')), ['1', 'true'], true)
        || env('MAYA_PUBLIC_KEY') === '' || env('MAYA_SECRET_KEY') === ''
        || env('MAYA_SERVICE_SHARED_SECRET') === '' || !extension_loaded('curl')) {
        return false;
    }

    try {
        $database = (string) db()->query('SELECT DATABASE()')->fetchColumn();
        return preg_match('/^evsu_phase9_3_demo_[a-f0-9]{8,16}$/D', $database) === 1
            && maya_local_service_url_is_valid(env('MAYA_SERVICE_URL'));
    } catch (Throwable) {
        return false;
    }
}

function maya_local_service_url_is_valid(string $baseUrl): bool {
    $parts = parse_url($baseUrl);
    return is_array($parts) && in_array($parts['scheme'] ?? '', ['http', 'https'], true)
        && in_array($parts['host'] ?? '', ['127.0.0.1', 'localhost'], true)
        && isset($parts['port']) && $parts['port'] >= 1024 && $parts['port'] <= 65535
        && !isset($parts['user']) && !isset($parts['pass']);
}

/** @return array{status:int,body:array<string,mixed>} */
function maya_service_request(string $method, string $path, array $payload = []): array {
    if (!maya_is_sandbox_enabled()) {
        throw new DomainException('Maya sandbox checkout is unavailable in this environment.');
    }
    if (!preg_match('#^/api/internal/maya/(?:checkouts|attempts(?:/[A-Za-z0-9-]{1,36})?(?:\?.*)?|attempts/[A-Za-z0-9-]{1,36}/reconcile(?:\?.*)?)$#D', $path)) {
        throw new InvalidArgumentException('Invalid internal Maya service path.');
    }

    $json = $method === 'GET' ? '' : json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    $timestamp = (string) time();
    $nonce = bin2hex(random_bytes(16));
    $message = strtoupper($method)."\n".$path."\n".$timestamp."\n".$nonce."\n".$json;
    $signature = hash_hmac('sha256', $message, env('MAYA_SERVICE_SHARED_SECRET'));
    $url = rtrim(env('MAYA_SERVICE_URL'), '/').$path;
    $curl = curl_init($url);
    $headers = [
        'Accept: application/json',
        'X-EVSU-Timestamp: '.$timestamp,
        'X-EVSU-Nonce: '.$nonce,
        'X-EVSU-Signature: '.$signature,
    ];
    if ($method !== 'GET') {
        $headers[] = 'Content-Type: application/json';
    }
    $responseHeaders = [];
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => $method === 'GET' ? null : $json,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$responseHeaders): int {
            $length = strlen($line);
            $header = explode(':', $line, 2);
            if (count($header) === 2) {
                $responseHeaders[strtolower(trim($header[0]))] = trim($header[1]);
            }
            return $length;
        },
    ]);
    $raw = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    if (!is_string($raw)) {
        curl_close($curl);
        throw new RuntimeException('Maya sandbox service is temporarily unavailable.');
    }
    curl_close($curl);

    $signedTimestamp = (string) ($responseHeaders['x-evsu-timestamp'] ?? '');
    $signedNonce = (string) ($responseHeaders['x-evsu-nonce'] ?? '');
    $responseSignature = (string) ($responseHeaders['x-evsu-response-signature'] ?? '');
    $expectedResponse = hash_hmac('sha256', $timestamp."\n".$nonce."\n".$raw, env('MAYA_SERVICE_SHARED_SECRET'));
    if ($signedTimestamp !== $timestamp || $signedNonce !== $nonce || !hash_equals($expectedResponse, $responseSignature)) {
        throw new RuntimeException('Maya sandbox service response could not be authenticated.');
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Maya sandbox service returned an invalid response.');
    }
    if ($status < 200 || $status >= 300) {
        throw new DomainException((string) ($decoded['message'] ?? 'Maya sandbox request was rejected.'));
    }
    return ['status' => $status, 'body' => $decoded];
}

function maya_attempt_for_student(int $studentId, int $assessmentId): ?array {
    try {
        $response = maya_service_request('GET', '/api/internal/maya/attempts?'.http_build_query([
            'student_id' => $studentId,
            'assessment_id' => $assessmentId,
        ]));
        return $response['body'];
    } catch (DomainException $error) {
        if (str_contains($error->getMessage(), 'No Maya sandbox attempt found')) {
            return null;
        }
        throw $error;
    }
}

function maya_start_assessment_checkout(int $studentId, int $assessmentId): array {
    if (!maya_is_sandbox_enabled()) {
        throw new DomainException('Maya sandbox checkout is unavailable in this environment.');
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $row = query("SELECT a.assessment_id,a.petition_id,a.revision_no,a.amount,a.status,p.student_id,p.group_id,p.reference_no,
                p.program_subject_identity_id,g.status AS group_status,
                (SELECT COALESCE(SUM(pay.amount),0) FROM payments pay WHERE pay.assessment_id=a.assessment_id AND pay.status='paid' AND pay.verified_at IS NOT NULL) AS paid_amount
            FROM fee_assessments a JOIN petitions p ON p.petition_id=a.petition_id
            JOIN petition_groups g ON g.group_id=p.group_id
            WHERE a.assessment_id=? FOR UPDATE", [$assessmentId])->fetch();
        if (!$row || (int) $row['student_id'] !== $studentId) {
            throw new DomainException('Assessment not found.');
        }
        if ($row['status'] !== 'issued' || $row['group_status'] === 'cancelled') {
            throw new DomainException('This assessment is not payable.');
        }
        if (strtoupper((string) query("SELECT currency FROM fee_assessments WHERE assessment_id=?", [$assessmentId])->fetchColumn()) !== 'PHP') {
            throw new DomainException('Maya sandbox payments accept PHP assessments only.');
        }
        $outstanding = money_cents((string) $row['amount']) - money_cents((string) $row['paid_amount']);
        if ($outstanding <= 0) {
            throw new DomainException('This assessment has no outstanding balance.');
        }
        $alreadyPaid = query("SELECT 1 FROM payments WHERE assessment_id=? AND provider='maya_sandbox' AND status='paid' AND verified_at IS NOT NULL LIMIT 1", [$assessmentId])->fetchColumn();
        if ($alreadyPaid) {
            throw new DomainException('This synthetic assessment already has a verified Maya sandbox payment.');
        }
        $payload = [
            'student_id' => $studentId,
            'assessment_id' => $assessmentId,
            'group_id' => (int) $row['group_id'],
            'petition_id' => (int) $row['petition_id'],
            'assessment_revision' => (int) $row['revision_no'],
            'amount_cents' => $outstanding,
            'currency' => 'PHP',
        ];
        $pdo->commit();
        return maya_service_request('POST', '/api/internal/maya/checkouts', $payload)['body'];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

function maya_reconcile_assessment(int $studentId, int $assessmentId, string $reference): array {
    if (!preg_match('/^EVSUM-[A-Z0-9]{24}$/D', $reference)) {
        throw new DomainException('Invalid Maya sandbox payment reference.');
    }
    $response = maya_service_request('POST', '/api/internal/maya/attempts/'.$reference.'/reconcile?student_id='.$studentId, []);
    $attempt = $response['body'];
    if ((int) ($attempt['student_id'] ?? 0) !== $studentId || (int) ($attempt['assessment_id'] ?? 0) !== $assessmentId
        || ($attempt['currency'] ?? '') !== 'PHP') {
        throw new DomainException('Maya payment does not match this assessment.');
    }
    if (($attempt['status'] ?? '') === 'paid') {
        maya_record_verified_payment($attempt);
    }
    return $attempt;
}

function maya_record_verified_payment(array $attempt): void {
    $providerTransactionId = (string) ($attempt['provider_transaction_id'] ?? '');
    if ($providerTransactionId === '' || !preg_match('/^[A-Za-z0-9._:-]{5,191}$/D', $providerTransactionId)) {
        throw new DomainException('Maya did not return a valid payment identifier.');
    }
    $assessmentId = (int) ($attempt['assessment_id'] ?? 0);
    $studentId = (int) ($attempt['student_id'] ?? 0);
    $attemptAmount = (int) ($attempt['amount_cents'] ?? 0);
    if ($assessmentId < 1 || $studentId < 1 || $attemptAmount < 1 || ($attempt['status'] ?? '') !== 'paid') {
        throw new DomainException('Maya payment was not verified.');
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $assessment = query("SELECT a.assessment_id,a.petition_id,a.revision_no,a.amount,a.status,p.student_id,p.group_id
            FROM fee_assessments a JOIN petitions p ON p.petition_id=a.petition_id
            WHERE a.assessment_id=? FOR UPDATE", [$assessmentId])->fetch();
        if (!$assessment || (int) $assessment['student_id'] !== $studentId
            || (int) $assessment['group_id'] !== (int) $attempt['group_id']
            || (int) $assessment['petition_id'] !== (int) $attempt['petition_id']
            || (int) $assessment['revision_no'] !== (int) $attempt['assessment_revision']
            || $assessment['status'] !== 'issued') {
            throw new DomainException('Assessment ownership or revision changed during Maya checkout.');
        }
        $existing = query("SELECT payment_id FROM payments WHERE provider='maya_sandbox' AND provider_transaction_id=? FOR UPDATE", [$providerTransactionId])->fetchColumn();
        if ($existing) {
            $pdo->commit();
            return;
        }
        $paid = money_cents((string) query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE assessment_id=? AND status='paid' AND verified_at IS NOT NULL FOR UPDATE", [$assessmentId])->fetchColumn());
        $currentOutstanding = money_cents((string) $assessment['amount']) - $paid;
        if ($currentOutstanding !== $attemptAmount || $currentOutstanding < 1) {
            throw new DomainException('The assessment balance changed after checkout; payment needs Accounting reconciliation.');
        }
        query("INSERT INTO payments (assessment_id,amount,currency,provider,provider_transaction_id,idempotency_key,status,paid_at,receipt_reference,verified_at)
            VALUES (?,?,'PHP','maya_sandbox',?,?,'paid',UTC_TIMESTAMP(),NULL,UTC_TIMESTAMP())",
            [$assessmentId, cents_decimal($attemptAmount), $providerTransactionId, 'maya-sandbox-'.$providerTransactionId]);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($error instanceof PDOException && $error->getCode() === '23000'
            && query("SELECT 1 FROM payments WHERE provider='maya_sandbox' AND provider_transaction_id=?", [$providerTransactionId])->fetchColumn()) {
            return;
        }
        throw $error;
    }
}
