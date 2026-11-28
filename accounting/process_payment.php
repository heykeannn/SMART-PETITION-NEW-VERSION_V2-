<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'accounting';
require dirname(__DIR__) . '/app/page.php';
require_once dirname(__DIR__) . '/app/group_accounting.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405); header('Allow: POST'); exit('POST required.');
}
try {
    record_assessment_payment((int)post('assessment_id'),post('amount'),post('or_number'));
    flash('Payment recorded and verified successfully.');
} catch (DomainException $exception) { flash($exception->getMessage()); }
catch (Throwable $exception) { error_log('Payment processing failed: ' . get_class($exception) . ' code=' . $exception->getCode()); flash('Payment could not be processed. Please contact the system administrator.'); }
redirect('/accounting/accounting_payment.php');