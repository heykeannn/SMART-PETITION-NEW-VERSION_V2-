<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/app/paymongo.php';
require_once dirname(__DIR__).'/app/group_payments.php';
require_once dirname(__DIR__).'/app/group_accounting.php';

function phase21_assert(bool $ok, string $label): void
{
    if (! $ok) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}
function phase21_throws(callable $call, string $label): void
{
    try {
        $call();
    } catch (Throwable) {
        phase21_assert(true, $label);

        return;
    }
    phase21_assert(false, $label);
}
function phase21_event(string $eventId, string $sessionId, string $reference, int $amount, string $currency = 'PHP', string $method = 'gcash', ?string $paymentId = null): array
{
    return ['data' => ['id' => $eventId, 'attributes' => [
        'type' => 'checkout_session.payment.paid', 'livemode' => false,
        'data' => ['id' => $sessionId, 'attributes' => [
            'reference_number' => $reference,
            'payment_intent' => ['id' => 'pi_PM21SyntheticIntent', 'attributes' => ['status' => 'succeeded', 'amount' => $amount, 'currency' => 'PHP']],
            'payments' => [['id' => $paymentId ?? 'pay_PM21SyntheticPayment', 'attributes' => [
                'status' => 'paid', 'amount' => $amount, 'currency' => $currency, 'source' => ['type' => $method], 'livemode' => false,
            ]]],
        ]],
    ]]];
}
function phase21_signed(array $event): array
{
    $raw = json_encode($event, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    $timestamp = (string) time();
    $signature = 't='.$timestamp.',te='.hash_hmac('sha256', $timestamp.'.'.$raw, env('PAYMONGO_WEBHOOK_SECRET'));

    return [$raw, $signature];
}

$db = env('DB_DATABASE');
phase21_assert(preg_match('/^evsu_paymongo_test_[a-f0-9]{10}$/D', $db) === 1
    && ! in_array($db, ['evsu_petition_system', 'evsu_phase9_3_demo_a73a36f127'], true), 'database identity is exact isolated test target');
phase21_assert(paymongo_test_enabled(), 'runtime schema marker, required tables, and DML-only grants pass the adapter guard');
phase21_assert(strtolower(env('PAYMONGO_TEST_API_REQUESTS_ENABLED', 'false')) === 'false', 'actual provider HTTP remains disabled');
$fixture = json_decode((string) file_get_contents(env('PAYMONGO_FIXTURE_FILE')), true);
if (! is_array($fixture) || ! hash_equals($db, (string) ($fixture['database'] ?? ''))) {
    fwrite(STDERR, "FAIL: isolated fixture identity mismatch\n");
    exit(1);
}
$pdo = db();
$studentId = (int) $fixture['students']['S004']['student_id'];
$otherStudentId = (int) $fixture['students']['S001']['student_id'];
$assessmentId = (int) $fixture['webhook_assessment_id'];
$assessmentAmount = '1000.00';
$assessment = query('SELECT fa.assessment_id,fa.amount,fa.currency,fa.status,p.student_id FROM fee_assessments fa JOIN petitions p ON p.petition_id=fa.petition_id WHERE fa.assessment_id=?', [$assessmentId])->fetch();
phase21_assert((int) $assessment['student_id'] === $studentId && $assessment['status'] === 'issued', 'synthetic owned assessment is issued and student-scoped');
phase21_assert(paymongo_validate_assessment_context(['student_id' => $studentId, 'status' => 'issued', 'currency' => 'PHP', 'amount' => $assessmentAmount, 'verified_paid_amount' => '0.00'], $studentId) === 100000, 'unpaid issued assessment returns exact 100000 centavo balance');

// A definitive synthetic checkout rejection records a failed attempt without a provider call.
$failedAssessment = (int) $fixture['assessment_ids']['S001'];
phase21_throws(static fn () => paymongo_start_checkout((int) $fixture['students']['S001']['student_id'], $failedAssessment,
    static fn () => ['status' => 400, 'body' => '{"errors":[{"code":"synthetic_rejected"}]}']), 'definitive mocked checkout failure is handled without provider traffic');
$failed = query("SELECT pay.status,ps.state FROM payments pay JOIN paymongo_checkout_sessions ps ON ps.payment_id=pay.payment_id WHERE pay.assessment_id=? AND pay.provider='paymongo_test' ORDER BY pay.payment_id DESC LIMIT 1", [$failedAssessment])->fetch();
phase21_assert($failed && $failed['status'] === 'failed' && $failed['state'] === 'failed', 'failed checkout attempt is retained as failed');

$providerCalls = 0;
$priorAttempt = paymongo_latest_for_assessment($assessmentId, $studentId);
if ($priorAttempt && in_array($priorAttempt['status'], ['pending', 'processing'], true) && $priorAttempt['checkout_state'] === 'active') {
    $start = ['payment_id' => (int) $priorAttempt['payment_id'], 'checkout_url' => (string) $priorAttempt['checkout_url'], 'state' => 'active', 'reused' => true];
} else {
    $start = paymongo_start_checkout($studentId, $assessmentId, static function (string $method, string $path, ?string $body, array $headers, string $secret) use (&$providerCalls): array {
        $providerCalls++;
        if ($method !== 'POST' || $path !== '/v2/checkout_sessions' || $secret !== env('PAYMONGO_SECRET_KEY')) {
            throw new RuntimeException('unexpected test transport arguments');
        }
        $request = json_decode((string) $body, true, 512, JSON_THROW_ON_ERROR);
        $attributes = $request['data']['attributes'] ?? [];

        return ['status' => 200, 'body' => json_encode(['data' => ['id' => 'cs_PM21RepositorySynthetic04', 'attributes' => [
            'checkout_url' => 'https://checkout.paymongo.com/cs_PM21RepositorySynthetic04', 'livemode' => false,
            'reference_number' => $attributes['reference_number'] ?? null,
        ]]], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)];
    });
}
phase21_assert($start['state'] === 'active' && $providerCalls === ($start['reused'] ? 0 : 1), 'checkout reservation commits one pending ledger row and associates mocked session');
$local = paymongo_owned_checkout((int) $start['payment_id'], $studentId);
phase21_assert($local && $local['status'] === 'pending' && (int) $local['amount'] === 1000, 'owned checkout reads the exact reserved amount');
phase21_assert(paymongo_owned_checkout((int) $start['payment_id'], $otherStudentId) === null, 'cross-student checkout access is denied');
$reuse = paymongo_start_checkout($studentId, $assessmentId, static function () use (&$providerCalls): array {
    $providerCalls++;
    throw new RuntimeException('duplicate request escaped reservation guard');
});
$expectedProviderCalls = $start['reused'] ? 0 : 1;
phase21_assert($reuse['reused'] === true && $reuse['payment_id'] === $start['payment_id'] && $providerCalls === $expectedProviderCalls, 'duplicate checkout reuses active attempt without another request');
$paidResponse = ['data' => ['id' => $local['checkout_session_id'], 'attributes' => ['reference_number' => $local['local_reference'], 'livemode' => false, 'status' => 'paid']]];
phase21_assert(paymongo_browser_return_outcome($paidResponse, $local['checkout_session_id'], $local['local_reference']) === 'pending', 'browser return remains non-authoritative for paid-looking session');
$reconcilePath = '';
$reconciled = paymongo_reconcile_checkout((int) $start['payment_id'], $studentId, static function (string $method, string $path) use (&$reconcilePath, $paidResponse): array {
    $reconcilePath = $path;

    return ['status' => 200, 'body' => json_encode($paidResponse, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)];
});
phase21_assert($reconcilePath === '/v1/checkout_sessions/'.$local['checkout_session_id'] && $reconciled['status'] === 'pending'
    && paymongo_owned_checkout((int) $start['payment_id'], $studentId)['status'] === 'pending', 'documented v1 retrieval path cannot credit the ledger from a paid-looking response');

$otherAssessment = (int) $fixture['assessment_ids']['S003'];
phase21_throws(static fn () => paymongo_start_checkout((int) $fixture['students']['S003']['student_id'], $otherAssessment, static fn () => throw new RuntimeException('paid assessment reached mock transport')), 'fully paid assessment checkout is rejected before transport');
$invalidSig = paymongo_process_webhook('{"data":{}}', 't=1,te='.str_repeat('0', 64));
phase21_assert($invalidSig['status'] === 'invalid_signature', 'invalid webhook signature is rejected');

$attempt = paymongo_owned_checkout((int) $start['payment_id'], $studentId);
$runToken = strtoupper(bin2hex(random_bytes(4)));
$badAmountEvent = 'evt_PM21BadAmount'.$runToken;
$badCurrencyEvent = 'evt_PM21BadCurrency'.$runToken;
$rollbackEvent = 'evt_PM21Rollback'.$runToken;
$concurrentEvent = 'evt_PM21Concurrent'.$runToken;
[$badAmountRaw,$badAmountSig] = phase21_signed(phase21_event($badAmountEvent, $attempt['checkout_session_id'], $attempt['local_reference'], 100001));
phase21_assert(paymongo_process_webhook($badAmountRaw, $badAmountSig)['status'] === 'rejected', 'signed amount mismatch is rejected and recorded');
[$badCurrencyRaw,$badCurrencySig] = phase21_signed(phase21_event($badCurrencyEvent, $attempt['checkout_session_id'], $attempt['local_reference'], 100000, 'USD'));
phase21_assert(paymongo_process_webhook($badCurrencyRaw, $badCurrencySig)['status'] === 'rejected', 'signed currency mismatch is rejected and recorded');
phase21_assert(paymongo_owned_checkout((int) $start['payment_id'], $studentId)['status'] === 'pending', 'rejected amount and currency events leave ledger pending');

// Force a unique provider-transaction conflict after event insertion; transaction rollback must remove the event and keep the payment pending.
$conflictPaymentId = (int) $fixture['assessment_ids']['S003'];
$conflictTxn = 'pay_PM21RollbackConflict';
$pdo->prepare("INSERT INTO payments(assessment_id,amount,currency,provider,provider_transaction_id,idempotency_key,status,paid_at,verified_at) VALUES(?,1.00,'PHP','paymongo_test',?,'pm21-rollback-conflict','paid',UTC_TIMESTAMP(),UTC_TIMESTAMP())")->execute([$conflictPaymentId, $conflictTxn]);
[$rollbackRaw,$rollbackSig] = phase21_signed(phase21_event($rollbackEvent, $attempt['checkout_session_id'], $attempt['local_reference'], 100000, 'PHP', 'gcash', $conflictTxn));
phase21_throws(static fn () => paymongo_process_webhook($rollbackRaw, $rollbackSig), 'database uniqueness failure propagates for rollback test');
phase21_assert((int) query('SELECT COUNT(*) FROM paymongo_webhook_events WHERE webhook_event_id=?', [$rollbackEvent])->fetchColumn() === 0
    && paymongo_owned_checkout((int) $start['payment_id'], $studentId)['status'] === 'pending', 'webhook transaction rollback removes event claim and preserves pending ledger row');
query('DELETE FROM payments WHERE provider=? AND idempotency_key=?', ['paymongo_test', 'pm21-rollback-conflict']);

// Two independent workers process the same signed event concurrently.
$event = phase21_event($concurrentEvent, $attempt['checkout_session_id'], $attempt['local_reference'], 100000);
[$concurrentRaw,$concurrentSig] = phase21_signed($event);
$dir = dirname(env('PAYMONGO_FIXTURE_FILE'));
$eventFile = $dir.'/concurrent-webhook.json';
$barrier = $dir.'/concurrent-webhook.go';
@unlink($barrier);
file_put_contents($eventFile, json_encode(['raw' => $concurrentRaw, 'signature' => $concurrentSig], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), LOCK_EX);
chmod($eventFile, 0600);
$worker = dirname(__DIR__).'/tests/paymongo_phase21_webhook_worker.php';
$command = [PHP_BINARY, '-d', 'pdo_mysql.default_socket='.env('PAYMONGO_SOCKET'), $worker, $eventFile, $barrier];
$pipes = [];
$processes = [];
for ($i = 0; $i < 2; $i++) {
    $proc = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $childPipes, null, null);
    if (! is_resource($proc)) {
        phase21_assert(false, 'concurrent webhook worker starts');
    }
    fclose($childPipes[0]);
    $processes[] = [$proc, $childPipes[1], $childPipes[2]];
}
foreach ($processes as [$proc,$stdout,$stderr]) {
    stream_set_timeout($stdout, 10);
    $ready = trim((string) fgets($stdout));
    if ($ready !== 'ready') {
        $err = stream_get_contents($stderr);
        phase21_assert(false, 'concurrent webhook worker readiness: '.$err);
    }
}
file_put_contents($barrier, 'go', LOCK_EX);
chmod($barrier, 0600);
$workerStatuses = [];
foreach ($processes as [$proc,$stdout,$stderr]) {
    $workerStatuses[] = trim(stream_get_contents($stdout));
    $err = trim(stream_get_contents($stderr));
    fclose($stdout);
    fclose($stderr);
    $exit = proc_close($proc);
    if ($exit !== 0) {
        phase21_assert(false, 'concurrent webhook worker exits cleanly: '.$err);
    }
}
sort($workerStatuses);
phase21_assert($workerStatuses === ['duplicate', 'paid'], 'concurrent duplicate webhook deliveries serialize to one paid and one duplicate result: '.json_encode($workerStatuses));
$paidCount = (int) query("SELECT COUNT(*) FROM payments WHERE payment_id=? AND provider='paymongo_test' AND status='paid' AND verified_at IS NOT NULL", [$start['payment_id']])->fetchColumn();
$eventCount = (int) query('SELECT COUNT(*) FROM paymongo_webhook_events WHERE webhook_event_id=? AND processing_status=\'verified\' ', [$concurrentEvent])->fetchColumn();
$confirmationCount = (int) query('SELECT COUNT(*) FROM payment_confirmations WHERE payment_id=?', [$start['payment_id']])->fetchColumn();
phase21_assert($paidCount === 1 && $eventCount === 1 && $confirmationCount === 1, 'exactly-once webhook creates one verified ledger credit and one confirmation');
phase21_assert(paymongo_process_webhook($concurrentRaw, $concurrentSig)['status'] === 'duplicate', 'replayed verified webhook is idempotent');
$conflictingPayload = phase21_event($concurrentEvent, $attempt['checkout_session_id'], $attempt['local_reference'], 100000, 'PHP', 'gcash', 'pay_PM21DifferentReplay');
[$conflictRaw,$conflictSig] = phase21_signed($conflictingPayload);
phase21_assert(paymongo_process_webhook($conflictRaw, $conflictSig)['status'] === 'event_id_conflict', 'same event id with a different signed payload is detected');
phase21_assert(paymongo_payment_confirmation((int) $start['payment_id'], $studentId) !== null
    && paymongo_payment_confirmation((int) $start['payment_id'], $otherStudentId) === null, 'payment confirmation is visible only to its owning student');
$history = student_payment_history($studentId);
$historyPaid = array_filter($history, static fn (array $row): bool => (int) $row['payment_id'] === (int) $start['payment_id'] && $row['status'] === 'paid');
phase21_assert(count($historyPaid) === 1, 'verified PayMongo transaction appears in student history');

$mainGroup = (int) $fixture['main_group_id'];
$groupAssessment = (int) query('SELECT group_assessment_id FROM fee_assessments WHERE assessment_id=?', [(int) $fixture['assessment_ids']['S001']])->fetchColumn();
$summary = group_payment_summary($mainGroup, $groupAssessment);
phase21_assert($summary && $summary['total_cents'] === 360000 && $summary['verified_cents'] === 170000 && count($summary['members']) === 3, 'Cashier group payment summary consumes exact verified shared-ledger balances');
$cashierHistory = cashier_payment_transaction_history($mainGroup, $groupAssessment);
phase21_assert(count(array_filter($cashierHistory, static fn (array $row): bool => $row['provider'] === 'manual_or')) === 2, 'Cashier transaction history includes both synthetic manual ledger payments');
$pendingHistory = student_payment_history((int) $fixture['students']['S005']['student_id']);
phase21_assert(count($pendingHistory) === 1 && $pendingHistory[0]['status'] === 'pending', 'active PayMongo checkout is visible as pending in student transaction history');

// Hold the assessment lock while the Accounting worker attempts an OR; after commit it must see the unresolved checkout.
$pendingAssessment = (int) $fixture['assessment_ids']['S005'];
$pdo->beginTransaction();
query('SELECT assessment_id FROM fee_assessments WHERE assessment_id=? FOR UPDATE', [$pendingAssessment]);
$accountingWorker = dirname(__DIR__).'/tests/paymongo_phase21_accounting_worker.php';
$command = [PHP_BINARY, '-d', 'pdo_mysql.default_socket='.env('PAYMONGO_SOCKET'), $accountingWorker, (string) $fixture['accounting_user_id'], (string) $pendingAssessment];
$proc = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $childPipes, null, null);
if (! is_resource($proc)) {
    $pdo->rollBack();
    phase21_assert(false, 'Accounting lock worker starts');
}
fclose($childPipes[0]);
stream_set_timeout($childPipes[1], 10);
phase21_assert(trim((string) fgets($childPipes[1])) === 'ready', 'Accounting race worker reaches assessment lock');
usleep(250000);
$pdo->commit();
$accountingResult = trim(stream_get_contents($childPipes[1]));
$accountingError = trim(stream_get_contents($childPipes[2]));
fclose($childPipes[1]);
fclose($childPipes[2]);
$accountingExit = proc_close($proc);
phase21_assert($accountingExit === 0 && $accountingResult === 'blocked', 'Accounting manual OR waits for assessment lock then rejects unresolved PayMongo attempt: exit='.$accountingExit.' result='.$accountingResult.' error='.$accountingError);
phase21_assert((int) query("SELECT COUNT(*) FROM payments WHERE assessment_id=? AND provider='manual_or' AND receipt_reference='PM21-OR-RACE'", [$pendingAssessment])->fetchColumn() === 0, 'Accounting race test records no manual payment');

// A retrieved expiry may cancel an attempt, but a paid-looking return cannot credit it.
$pendingAttempt = paymongo_owned_checkout((int) $fixture['pending_payment_id'], (int) $fixture['students']['S005']['student_id']);
$expiredSession = ['data' => ['id' => $pendingAttempt['checkout_session_id'], 'attributes' => ['reference_number' => $pendingAttempt['local_reference'], 'livemode' => false, 'status' => 'expired']]];
$expired = paymongo_reconcile_checkout((int) $fixture['pending_payment_id'],(int) $fixture['students']['S005']['student_id'],static fn () => ['status' => 200, 'body' => json_encode($expiredSession,JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)]);
$expiredStatus = (string) query('SELECT status FROM payments WHERE payment_id=?',[(int) $fixture['pending_payment_id']])->fetchColumn();
phase21_assert($expired['status'] === 'expired' && $expiredStatus === 'cancelled', 'provider-retrieved expired checkout is cancelled without a paid credit');

echo "PASS: isolated PayMongo repository acceptance complete\n";
