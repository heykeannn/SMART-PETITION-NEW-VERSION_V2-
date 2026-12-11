<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/gcash_settings.php';
$user = require_role('cashier');
if (!gcash_settings_cashier_authorized((int)$user['user_id'])) {
    http_response_code(403);
    exit('GCash settings are unavailable while the Cashier settings permission is ambiguous.');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}
try {
    gcash_save_settings(post('gcash_account_number'), $_FILES['gcash_qr'] ?? [], (int)$user['user_id']);
    flash('GCash payment settings saved.');
} catch (DomainException $error) {
    flash($error->getMessage());
} catch (Throwable $error) {
    error_log('GCash settings update failed: ' . get_class($error));
    flash('GCash settings could not be saved. Please try again.');
}
redirect('/cashier/gcash_settings.php');
