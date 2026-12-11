<?php
declare(strict_types=1);

/** Read-only settings shared with students and the authorized Cashier settings page. */
function gcash_payment_settings(): ?array {
    $row = query('SELECT account_number, updated_at FROM gcash_payment_settings WHERE id=1')->fetch();
    return $row ?: null;
}

function gcash_qr_url(): string {
    return url('/student/gcash_qr.php');
}

/** Decode and normalize image data so uploaded metadata or scripts cannot be served. */
function gcash_normalize_qr(string $bytes): string {
    if ($bytes === '' || strlen($bytes) > 2 * 1024 * 1024) {
        throw new DomainException('Upload a QR image smaller than 2 MB.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    if (!in_array($mime, ['image/png', 'image/jpeg'], true)) {
        throw new DomainException('Upload a PNG or JPEG QR image.');
    }
    $info = @getimagesizefromstring($bytes);
    if (!$info || $info[0] < 100 || $info[1] < 100 || $info[0] > 3000 || $info[1] > 3000
        || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
        throw new DomainException('Upload a valid QR image between 100 and 3000 pixels wide and tall.');
    }
    $image = @imagecreatefromstring($bytes);
    if (!$image) throw new DomainException('The QR image could not be decoded.');
    try {
        ob_start();
        if (!imagepng($image, null, 9)) {
            ob_end_clean();
            throw new DomainException('The QR image could not be processed.');
        }
        $png = ob_get_clean();
        if (!is_string($png) || strlen($png) > 2 * 1024 * 1024) {
            throw new DomainException('The processed QR image is too large.');
        }
        return $png;
    } finally {
        imagedestroy($image);
    }
}

/** Only the sole active Cashier may manage this institution-wide shared setting. */
function gcash_settings_cashier_authorized(int $cashierUserId): bool {
    $activeCashiers = (int)query("SELECT COUNT(*) FROM users WHERE role='cashier' AND is_active=1")->fetchColumn();
    if ($activeCashiers !== 1) return false;
    return $cashierUserId > 0 && (bool)query(
        "SELECT 1 FROM users WHERE user_id=? AND role='cashier' AND is_active=1",
        [$cashierUserId]
    )->fetchColumn();
}

function gcash_store_settings(string $number, string $png, int $cashierUserId): void {
    if (!preg_match('/^09[0-9]{9}$/D', $number)) {
        throw new DomainException('Enter an 11-digit GCash account number starting with 09.');
    }
    if (!gcash_settings_cashier_authorized($cashierUserId)) {
        throw new DomainException('Only the authorized Cashier may update GCash settings.');
    }
    $png = gcash_normalize_qr($png);
    $pdo = db();
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('INSERT INTO gcash_payment_settings (id,account_number,qr_png,updated_by) VALUES (1,?,?,?) ON DUPLICATE KEY UPDATE account_number=VALUES(account_number),qr_png=VALUES(qr_png),updated_by=VALUES(updated_by)');
        $stmt->bindValue(1, $number);
        $stmt->bindValue(2, $png, PDO::PARAM_LOB);
        $stmt->bindValue(3, $cashierUserId, PDO::PARAM_INT);
        $stmt->execute();
        audit('gcash_payment_settings.updated', $cashierUserId);
        if ($ownsTransaction) $pdo->commit();
    } catch (Throwable $error) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function gcash_save_settings(string $number, array $upload, int $cashierUserId): void {
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($upload['tmp_name'] ?? null)
        || !is_uploaded_file($upload['tmp_name']) || ($upload['size'] ?? 0) > 2 * 1024 * 1024) {
        throw new DomainException('Upload a PNG or JPEG QR image smaller than 2 MB.');
    }
    $bytes = file_get_contents($upload['tmp_name'], false, null, 0, 2 * 1024 * 1024 + 1);
    gcash_store_settings($number, is_string($bytes) ? $bytes : '', $cashierUserId);
}
