<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$user = require_role('superadmin');
require_once dirname(__DIR__) . '/app/petitions.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); header('Allow: POST'); exit('POST required.'); }
try {
    if (post('action') !== 'administrative_cancel') throw new DomainException('Invalid petition action.');
    $petitionId = filter_var($_POST['petition_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$petitionId || $petitionId < 1) throw new DomainException('Invalid petition.');
    $result = administratively_cancel_petition_group((int)$petitionId, post('reason'));
    flash('Petition group cancelled. ' . $result['affected_students'] . ' student notification(s) created.');
} catch (DomainException $error) { flash($error->getMessage()); }
catch (Throwable $error) { error_log('Administrative petition cancellation failed: '.get_class($error)); flash('Unable to cancel the petition group.'); }
redirect('/superadmin/admin_petition_management.php');
