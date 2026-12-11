<?php
declare(strict_types=1);

/** User-safe receipt validation failure with a stable machine-readable reason. */
class GcashReceiptException extends DomainException {
    public function __construct(public readonly string $reason, string $message) {
        parent::__construct($message);
    }
}

const GCASH_REFERENCE_LENGTH = 13;
const GCASH_RECEIPT_MAX_BYTES = 5242880;
const GCASH_RECEIPT_MAX_PIXELS = 24000000;
const GCASH_RECEIPT_MIN_CONFIDENCE = 65.0;
const GCASH_RECEIPT_FALLBACK_CONFIDENCE = 85.0;
const GCASH_VALIDATION_TTL = 900;

function gcash_reference_normalize(string $value): string {
    return preg_replace('/[\s\-]+/u', '', trim($value)) ?? '';
}

/** GCash transaction references are exactly 13 digits; keep them as strings so leading zeros survive. */
function gcash_reference_is_valid(string $reference): bool {
    return preg_match('/^\d{' . GCASH_REFERENCE_LENGTH . '}$/D', $reference) === 1;
}

/** Run a bounded local process. Receipt files are never sent to an external service. */
function gcash_receipt_command(array $command): string {
    $wrapped = array_merge(['/usr/bin/timeout', '-k', '1', '20', '/usr/bin/prlimit', '--as=805306368', '--fsize=33554432', '--'], $command);
    $environment = getenv();
    if (is_array($environment)) unset($environment['LD_LIBRARY_PATH']);
    else $environment = null;
    try {
        $process = @proc_open($wrapped, [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, $environment);
    } catch (Throwable) {
        $process = false;
    }
    if (!is_resource($process)) throw new GcashReceiptException('ocr_unavailable', 'Local receipt OCR is unavailable. Please try again later.');
    $text = stream_get_contents($pipes[1], 524289);
    fclose($pipes[1]);
    $exitCode = proc_close($process);
    if (!is_string($text) || strlen($text) > 524288 || $exitCode !== 0) {
        throw new GcashReceiptException('ocr_unavailable', 'The receipt could not be read by the local OCR service.');
    }
    return $text;
}

function gcash_receipt_temp_directory(): string {
    $directory = rtrim(sys_get_temp_dir(), '/') . '/gcash-receipt-' . bin2hex(random_bytes(12));
    if (!mkdir($directory, 0700)) throw new GcashReceiptException('storage_unavailable', 'The receipt could not be prepared for validation.');
    return $directory;
}

function gcash_receipt_cleanup(string $directory): void {
    if (!is_dir($directory)) return;
    foreach (glob($directory . '/*') ?: [] as $file) if (is_file($file)) @unlink($file);
    @rmdir($directory);
}

/** Build the private relative path used for a submitted receipt. */
function gcash_receipt_storage_relative(string $mime): string {
    $extension = match ($mime) {
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'application/pdf' => 'pdf',
        default => throw new GcashReceiptException('invalid_receipt', 'Upload a PNG, JPEG, or PDF GCash receipt.'),
    };
    return 'gcash-receipts/' . gmdate('Y/m') . '/' . bin2hex(random_bytes(16)) . '.' . $extension;
}

/** Move the validated upload into private storage; returns the relative path. */
function gcash_receipt_store_upload(array $upload, string $relative): string {
    if (!preg_match('#^gcash-receipts/\d{4}/\d{2}/[a-f0-9]{32}\.(?:png|jpg|pdf)$#D', $relative)) {
        throw new GcashReceiptException('storage_unavailable', 'The receipt could not be stored.');
    }
    if (!function_exists('upload_directory')) {
        throw new GcashReceiptException('storage_unavailable', 'Private receipt storage is not configured.');
    }
    try {
        $base = upload_directory();
    } catch (Throwable) {
        throw new GcashReceiptException('storage_unavailable', 'Private receipt storage is not configured.');
    }
    $directory = $base . '/' . dirname($relative);
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new GcashReceiptException('storage_unavailable', 'The receipt could not be stored.');
    }
    $target = $base . '/' . $relative;
    if (!move_uploaded_file((string)($upload['path'] ?? ''), $target)) {
        throw new GcashReceiptException('storage_unavailable', 'The receipt could not be stored.');
    }
    @chmod($target, 0600);
    return $relative;
}

/** Resolve a stored relative path, refusing anything outside UPLOAD_DIR. */
function gcash_receipt_resolve(string $relative): ?string {
    if (!function_exists('upload_directory')) return null;
    try {
        $base = realpath(upload_directory());
    } catch (Throwable) {
        return null;
    }
    if ($base === false) return null;
    $target = realpath($base . '/' . ltrim(str_replace('\\', '/', $relative), '/'));
    if ($target === false || !is_file($target)) return null;
    $base = rtrim(str_replace('\\', '/', $base), '/');
    $target = str_replace('\\', '/', $target);
    if (!str_starts_with($target, $base . '/')) return null;
    return $target;
}

function gcash_receipt_mime_for_path(string $path): string {
    return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
        'png' => 'image/png',
        'jpg', 'jpeg' => 'image/jpeg',
        'pdf' => 'application/pdf',
        default => 'application/octet-stream',
    };
}

/** Validate the uploaded bytes before any OCR process touches them. */
function gcash_receipt_upload(array $file): array {
    $path = $file['tmp_name'] ?? '';
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
        throw new GcashReceiptException('receipt_required', 'Choose a GCash payment receipt to upload.');
    }
    $size = filesize($path);
    if ($size === false || $size < 1) throw new GcashReceiptException('invalid_receipt', 'The uploaded receipt is empty.');
    if ($size > GCASH_RECEIPT_MAX_BYTES) throw new GcashReceiptException('invalid_receipt', 'Choose a receipt up to 5 MB.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    if (!in_array($mime, ['image/png', 'image/jpeg', 'application/pdf'], true)) {
        throw new GcashReceiptException('invalid_receipt', 'Upload a PNG, JPEG, or PDF GCash receipt.');
    }
    if ($mime === 'application/pdf') {
        $head = file_get_contents($path, false, null, 0, 5);
        if ($head !== '%PDF-') throw new GcashReceiptException('invalid_receipt', 'The uploaded PDF receipt is invalid.');
        $info = gcash_receipt_command(['/usr/bin/pdfinfo', $path]);
        if (!preg_match('/^Pages:\s+1\s*$/m', $info)) {
            throw new GcashReceiptException('invalid_receipt', 'Upload a one-page GCash receipt.');
        }
    } else {
        $info = @getimagesize($path);
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)
            || $info[0] < 200 || $info[1] < 200
            || $info[0] > 6000 || $info[1] > 6000
            || $info[0] * $info[1] > GCASH_RECEIPT_MAX_PIXELS) {
            throw new GcashReceiptException('invalid_receipt', 'Upload a clear PNG or JPEG receipt between 200 and 6000 pixels wide and tall.');
        }
    }
    $sha = hash_file('sha256', $path);
    if (!is_string($sha)) throw new GcashReceiptException('invalid_receipt', 'The uploaded receipt could not be checked.');
    return ['path' => $path, 'mime' => $mime, 'size' => (int)$size, 'sha256' => $sha];
}

/** Decode to a private normalized PNG; never let an uploaded file become executable or publicly served. */
function gcash_receipt_prepare_image(string $source, string $mime, string $directory): string {
    if ($mime === 'application/pdf') {
        $prefix = $directory . '/receipt';
        gcash_receipt_command(['/usr/bin/pdftoppm', '-f', '1', '-l', '1', '-r', '200', '-png', '-singlefile', $source, $prefix]);
        $rendered = $prefix . '.png';
        $renderInfo = @getimagesize($rendered);
        if (!$renderInfo || $renderInfo[0] < 1 || $renderInfo[1] < 1
            || $renderInfo[0] * $renderInfo[1] > GCASH_RECEIPT_MAX_PIXELS) {
            throw new GcashReceiptException('invalid_receipt', 'The PDF receipt is too large to validate.');
        }
        $source = $rendered;
        $mime = 'image/png';
    }
    $bytes = is_file($source) ? file_get_contents($source) : false;
    $image = is_string($bytes) ? @imagecreatefromstring($bytes) : false;
    if (!$image) throw new GcashReceiptException('invalid_receipt', 'The receipt image could not be decoded.');
    $width = imagesx($image);
    $height = imagesy($image);
    if ($width < 1 || $height < 1 || $width * $height > GCASH_RECEIPT_MAX_PIXELS) {
        imagedestroy($image);
        throw new GcashReceiptException('invalid_receipt', 'The receipt image is not readable.');
    }
    $scale = 1;
    if ($width * $height * 4 <= 40000000) $scale = 2;
    $prepared = imagecreatetruecolor($width * $scale, $height * $scale);
    if (!$prepared) {
        imagedestroy($image);
        throw new GcashReceiptException('storage_unavailable', 'The receipt could not be prepared for validation.');
    }
    imagefill($prepared, 0, 0, imagecolorallocate($prepared, 255, 255, 255));
    imagecopyresampled($prepared, $image, 0, 0, 0, 0, $width * $scale, $height * $scale, $width, $height);
    imagedestroy($image);
    imagefilter($prepared, IMG_FILTER_GRAYSCALE);
    imagefilter($prepared, IMG_FILTER_CONTRAST, -15);
    $output = $directory . '/prepared.png';
    $saved = imagepng($prepared, $output, 6);
    imagedestroy($prepared);
    if (!$saved || !is_file($output)) throw new GcashReceiptException('storage_unavailable', 'The receipt could not be prepared for validation.');
    @chmod($output, 0600);
    return $output;
}

/** OCR words grouped into visual lines, including Tesseract confidence. */
function gcash_receipt_ocr_lines(string $path): array {
    $binary = (string)env('PETITION_TESSERACT', '/usr/bin/tesseract');
    if (!is_executable($binary)) throw new GcashReceiptException('ocr_unavailable', 'Local receipt OCR is not installed.');
    $tsv = gcash_receipt_command([$binary, $path, 'stdout', '-l', 'eng', '--psm', '6', 'tsv']);
    $groups = [];
    foreach (explode("\n", $tsv) as $raw) {
        $columns = explode("\t", rtrim($raw, "\r"), 12);
        if (count($columns) !== 12 || $columns[0] !== '5' || trim($columns[11]) === '') continue;
        $confidence = (float)$columns[10];
        if ($confidence < 0) continue;
        $key = $columns[1] . ':' . $columns[2] . ':' . $columns[3] . ':' . $columns[4];
        $groups[$key] ??= ['page' => (int)$columns[1], 'top' => (int)$columns[7], 'words' => []];
        $groups[$key]['top'] = min($groups[$key]['top'], (int)$columns[7]);
        $groups[$key]['words'][] = ['text' => $columns[11], 'confidence' => $confidence, 'left' => (int)$columns[6]];
    }
    if (!$groups) throw new GcashReceiptException('ocr_unreadable', 'The receipt could not be read. Upload a clear GCash receipt image.');
    $lines = [];
    foreach ($groups as $group) {
        usort($group['words'], static fn(array $a, array $b): int => $a['left'] <=> $b['left']);
        $confidences = array_column($group['words'], 'confidence');
        $text = trim(preg_replace('/\s+/u', ' ', implode(' ', array_column($group['words'], 'text'))) ?? '');
        if ($text === '') continue;
        $lines[] = ['page' => $group['page'], 'top' => $group['top'], 'words' => $group['words'],
            'text' => $text, 'confidence' => $confidences ? min($confidences) : 0.0];
    }
    usort($lines, static fn(array $a, array $b): int => [$a['page'], $a['top']] <=> [$b['page'], $b['top']]);
    if (!$lines) throw new GcashReceiptException('ocr_unreadable', 'The receipt could not be read. Upload a clear GCash receipt image.');
    return $lines;
}

/** Extract one unambiguous 13-digit reference, preserving leading zeros. */
function gcash_receipt_extract_reference(string $source, string $mime, string $directory): array {
    $prepared = gcash_receipt_prepare_image($source, $mime, $directory);
    $lines = gcash_receipt_ocr_lines($prepared);
    $labels = '/(?:transaction\s*(?:reference|ref(?:erence)?\.?|id|no\.?|number)|reference\s*(?:no\.?|number|id|#)|ref(?:erence)?\.?\s*(?:no\.?|number|id|#)|gcash\s*(?:reference|ref))/iu';
    $candidates = [];
    $labelSeen = false;
    foreach ($lines as $index => $line) {
        if (!preg_match($labels, $line['text'], $match, PREG_OFFSET_CAPTURE)) continue;
        $labelSeen = true;
        $tail = substr($line['text'], $match[0][1] + strlen($match[0][0]));
        $sourceLines = [$line];
        if (!preg_match('/(?<!\d)(?:\d[\s\-]*){13,}(?!\d)/', $tail) && isset($lines[$index + 1])) {
            $tail .= ' ' . $lines[$index + 1]['text'];
            $sourceLines[] = $lines[$index + 1];
        }
        if (!preg_match('/(?<!\d)((?:\d[\s\-]*){13,})(?!\d)/', $tail, $digits)) continue;
        $reference = preg_replace('/[\s\-]+/u', '', $digits[1]) ?? '';
        if (!gcash_reference_is_valid($reference)) continue;
        $confidence = 100.0;
        $digitWords = 0;
        foreach ($sourceLines as $sourceLine) {
            foreach ($sourceLine['words'] as $word) {
                if (!preg_match('/\d/', $word['text'])) continue;
                $confidence = min($confidence, (float)$word['confidence']);
                $digitWords++;
            }
        }
        if ($digitWords === 0) continue;
        $candidates[$reference] = max($candidates[$reference] ?? 0, $confidence);
    }

    if (count($candidates) > 1) {
        throw new GcashReceiptException('ocr_ambiguous', 'More than one possible reference number was found on the receipt. Upload a clearer receipt.');
    }
    if ($candidates) {
        $reference = (string)array_key_first($candidates);
        $confidence = (float)$candidates[$reference];
        if ($confidence < GCASH_RECEIPT_MIN_CONFIDENCE) {
            throw new GcashReceiptException('ocr_low_confidence', 'The receipt reference number could not be read reliably.');
        }
        return ['reference' => $reference, 'confidence' => round($confidence, 2)];
    }
    if ($labelSeen) {
        throw new GcashReceiptException('reference_not_found', 'The receipt does not contain a valid 13-digit GCash reference number.');
    }

    // Some valid receipts use a label the OCR misreads. Accept only a single,
    // high-confidence, exactly 13-digit sequence in that situation.
    $fallback = [];
    foreach ($lines as $line) {
        if (!preg_match('/(?<!\d)((?:\d[\s\-]*){13})(?!\d)/', $line['text'], $digits)) continue;
        $reference = preg_replace('/[\s\-]+/u', '', $digits[1]) ?? '';
        if (!gcash_reference_is_valid($reference)) continue;
        $digitConfidences = [];
        foreach ($line['words'] as $word) if (preg_match('/\d/', $word['text'])) $digitConfidences[] = (float)$word['confidence'];
        $fallback[$reference] = max($fallback[$reference] ?? 0, $digitConfidences ? min($digitConfidences) : 0.0);
    }
    if (count($fallback) > 1) {
        throw new GcashReceiptException('ocr_ambiguous', 'More than one possible reference number was found on the receipt. Upload a clearer receipt.');
    }
    if ($fallback) {
        $reference = (string)array_key_first($fallback);
        $confidence = (float)$fallback[$reference];
        if ($confidence < GCASH_RECEIPT_FALLBACK_CONFIDENCE) {
            throw new GcashReceiptException('ocr_low_confidence', 'The receipt reference number could not be read reliably.');
        }
        return ['reference' => $reference, 'confidence' => round($confidence, 2)];
    }
    throw new GcashReceiptException('reference_not_found', 'The receipt does not contain a readable GCash reference number.');
}

/** A reference already present in any payment ledger or provider attempt is no longer available. */
function gcash_reference_already_used(string $reference): bool {    if (query('SELECT 1 FROM payments WHERE provider_transaction_id=? OR receipt_reference=? LIMIT 1', [$reference, $reference])->fetchColumn()) return true;
    $optional = [
        'hitpay_payment_attempts' => 'provider_transaction_id=? OR receipt_control_number=?',
        'payment_confirmations' => 'confirmation_reference=?',
    ];
    foreach ($optional as $table => $where) {
        if (!query('SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?', [$table])->fetchColumn()) continue;
        $params = str_contains($where, '?') && substr_count($where, '?') === 2 ? [$reference, $reference] : [$reference];
        if (query('SELECT 1 FROM ' . $table . ' WHERE ' . $where . ' LIMIT 1', $params)->fetchColumn()) return true;
    }
    return false;
}

function gcash_validation_token_create(int $studentId, int $assessmentId, string $reference, string $receiptSha256): array {
    $expires = time() + GCASH_VALIDATION_TTL;
    $payload = ['v' => 1, 'sid' => $studentId, 'aid' => $assessmentId, 'ref' => $reference, 'rh' => $receiptSha256, 'exp' => $expires];
    $encoded = rtrim(strtr(base64_encode(json_encode($payload, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    return ['token' => $encoded . '.' . hash_hmac('sha256', $encoded, app_key()), 'expires_at' => $expires];
}

function gcash_validation_token_verify(string $token, int $studentId, int $assessmentId, string $reference): ?array {
    $parts = explode('.', $token, 2);
    if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') return null;
    if (!hash_equals(hash_hmac('sha256', $parts[0], app_key()), $parts[1])) return null;
    $json = base64_decode(strtr($parts[0], '-_', '+/'), true);
    if (!is_string($json)) return null;
    $payload = json_decode($json, true);
    if (!is_array($payload) || ($payload['v'] ?? 0) !== 1) return null;
    if ((int)($payload['sid'] ?? 0) !== $studentId || (int)($payload['aid'] ?? 0) !== $assessmentId) return null;
    if ((int)($payload['exp'] ?? 0) < time() || !is_string($payload['ref'] ?? null) || !hash_equals($payload['ref'], $reference)) return null;
    return $payload;
}
