<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'accounting';
require dirname(__DIR__) . '/app/page.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405); header('Allow: POST'); exit('POST required.');
}
check_csrf();
require_once dirname(__DIR__) . '/app/group_accounting.php';
$groupId = filter_var(post('group_id'), FILTER_VALIDATE_INT) ?: 0;
try {
    record_assessment_payment((int) post('assessment_id'), post('amount'), post('or_number'));
    flash('Manual payment recorded. Cashier Group Payment Certification remains a separate verification step.');
} catch (DomainException $exception) {
    flash($exception->getMessage());
} catch (Throwable $exception) {
    error_log('Payment recording failed: ' . get_class($exception) . ' code=' . $exception->getCode());
    flash('Payment could not be recorded. Please contact the system administrator.');
}
redirect('/accounting/accounting_payment.php' . ($groupId > 0 ? '?group_id=' . $groupId : ''));
