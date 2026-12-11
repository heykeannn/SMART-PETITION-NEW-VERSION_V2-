<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/gcash_settings.php';
require_once dirname(__DIR__) . '/app/paymongo.php';
require_once dirname(__DIR__) . '/app/maya.php';

function gcash_check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    echo 'PASS: '.$label.PHP_EOL;
}
function gcash_rejected(callable $operation, string $label): void {
    try { $operation(); } catch (DomainException) { gcash_check(true, $label); return; }
    throw new RuntimeException('FAIL: '.$label);
}

$pdo = db();
gcash_check((bool)query('SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?', ['gcash_payment_settings'])->fetchColumn(), 'GCash settings table exists');
$cashierId = (int)query("SELECT user_id FROM users WHERE role='cashier' AND is_active=1 LIMIT 1")->fetchColumn();
$cashierCount = (int)query("SELECT COUNT(*) FROM users WHERE role='cashier' AND is_active=1")->fetchColumn();
$adminId = (int)query("SELECT user_id FROM users WHERE role='superadmin' AND is_active=1 LIMIT 1")->fetchColumn();
$studentId = (int)query("SELECT u.user_id FROM users u WHERE u.role='student' AND u.is_active=1 LIMIT 1")->fetchColumn();
gcash_check($cashierId > 0 && $adminId > 0 && $studentId > 0 && $cashierCount === 1, 'single authorized Cashier and unauthorized roles available');
$originalSettings = gcash_payment_settings();

$image = imagecreatetruecolor(160, 160);
imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
imagestring($image, 4, 15, 65, 'DEMO QR ONLY', imagecolorallocate($image, 0, 0, 0));
ob_start(); imagepng($image); $demoPng = ob_get_clean(); imagedestroy($image);
gcash_check(is_string($demoPng) && str_starts_with($demoPng, "\x89PNG"), 'demo QR image generated');
gcash_rejected(fn() => gcash_normalize_qr('<svg onload="alert(1)"></svg>'), 'SVG/script rejected');
gcash_rejected(fn() => gcash_normalize_qr('not an image'), 'invalid image rejected');
gcash_rejected(fn() => gcash_normalize_qr(str_repeat('x', 2 * 1024 * 1024 + 1)), 'oversized image rejected');
$cleanPng = gcash_normalize_qr($demoPng.'<script>alert(1)</script>');
gcash_check(!str_contains($cleanPng, '<script>'), 'trailing uploaded content stripped');
gcash_rejected(fn() => gcash_save_settings('09123456789', ['error'=>UPLOAD_ERR_OK,'tmp_name'=>__FILE__,'size'=>100], $cashierId), 'non-uploaded file rejected');
gcash_check(!paymongo_test_enabled() && !paymongo_config()['configured'], 'PayMongo checkout disabled');
gcash_check(!maya_is_sandbox_enabled(), 'Maya sandbox disabled');
gcash_rejected(fn() => paymongo_start_checkout(1, 1), 'direct PayMongo checkout rejected');

$pdo->beginTransaction();
try {
    gcash_rejected(fn() => gcash_store_settings('123', $demoPng, $cashierId), 'invalid account number rejected');
    gcash_rejected(fn() => gcash_store_settings('09123456789', $demoPng, $adminId), 'Super Admin cannot update GCash settings');
    gcash_rejected(fn() => gcash_store_settings('09123456789', $demoPng, $studentId), 'Student cannot update GCash settings');
    gcash_store_settings('09123456789', $demoPng, $cashierId);
    $settings = gcash_payment_settings();
    gcash_check(($settings['account_number'] ?? '') === '09123456789', 'sample account number persisted and retrieved');
    $qr = query('SELECT qr_png FROM gcash_payment_settings WHERE id=1')->fetchColumn();
    gcash_check(is_string($qr) && str_starts_with($qr, "\x89PNG") && (new finfo(FILEINFO_MIME_TYPE))->buffer($qr) === 'image/png', 'normalized QR image persisted and retrieved');
    gcash_check(gcash_qr_url() === url('/student/gcash_qr.php'), 'student QR retrieval URL available');
} finally {
    $pdo->rollBack();
}
gcash_check(gcash_payment_settings() === $originalSettings, 'demo settings rolled back');
