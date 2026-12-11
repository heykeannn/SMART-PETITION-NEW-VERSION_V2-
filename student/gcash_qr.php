<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/gcash_settings.php';
$viewer = require_role(['student', 'cashier', 'superadmin']);
if ($viewer['role'] === 'cashier' && !gcash_settings_cashier_authorized((int)$viewer['user_id'])) {
    http_response_code(403);
    exit('GCash settings are unavailable while the Cashier settings permission is ambiguous.');
}
$row = query('SELECT qr_png FROM gcash_payment_settings WHERE id=1')->fetch();
if (!$row) { http_response_code(404); exit('GCash QR image is not configured.'); }
header('Content-Type: image/png');
$download = ($_GET['download'] ?? '') === '1';
header('Content-Disposition: '.($download ? 'attachment' : 'inline').'; filename="gcash-qr.png"');
header('Content-Security-Policy: default-src \'none\'; sandbox');
echo $row['qr_png'];
