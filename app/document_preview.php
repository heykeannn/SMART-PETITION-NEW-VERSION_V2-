<?php
declare(strict_types=1);

/** Return an inline-safe MIME type only for intact, supported petition evidence. */
function petition_document_preview_mime(array $document, string $path): ?string {
    if (!is_file($path) || !is_readable($path)) return null;
    $extension = strtolower((string)pathinfo((string)($document['storage_key'] ?? ''), PATHINFO_EXTENSION));
    $allowed = ['pdf'=>'application/pdf', 'jpg'=>'image/jpeg', 'png'=>'image/png'];
    if (!isset($allowed[$extension])) return null;

    $expected = $allowed[$extension];
    if (strtolower((string)($document['mime_type'] ?? '')) !== $expected) return null;
    $size = filesize($path);
    if ($size === false || $size < 1 || $size > 5242880 || (int)($document['file_size'] ?? 0) !== $size) return null;
    $expectedHash = strtolower((string)($document['sha256'] ?? ''));
    $actualHash = hash_file('sha256', $path);
    if (!preg_match('/^[a-f0-9]{64}$/D', $expectedHash) || !is_string($actualHash) || !hash_equals($expectedHash, $actualHash)) return null;

    $detected = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    if ($detected !== $expected) return null;
    if ($extension === 'pdf') {
        $handle = fopen($path, 'rb');
        if (!$handle) return null;
        $header = fread($handle, 1024);
        fseek($handle, max(0, $size - 4096));
        $tail = stream_get_contents($handle, 4096);
        fclose($handle);
        if (!is_string($header) || strpos($header, '%PDF-') === false || !is_string($tail) || strpos($tail, '%%EOF') === false) return null;
        return $expected;
    }

    $image = @getimagesize($path);
    if (!$image || ($image['mime'] ?? null) !== $expected || (int)$image[0] < 1 || (int)$image[1] < 1 || (int)$image[0] * (int)$image[1] > 24000000) return null;
    return $expected;
}

function petition_stream_document_preview(array $document, string $path): bool {
    $mime = petition_document_preview_mime($document, $path);
    if ($mime === null) return false;
    $extension = pathinfo((string)$document['storage_key'], PATHINFO_EXTENSION);
    header('Content-Type: ' . $mime);
    header('Content-Disposition: inline; filename="petition-document.' . $extension . '"');
    header("Content-Security-Policy: sandbox; default-src 'none'; frame-ancestors 'none'");
    header('X-Content-Type-Options: nosniff');
    header('Cross-Origin-Resource-Policy: same-origin');
    header('Referrer-Policy: no-referrer');
    header('Cache-Control: private, no-store, max-age=0');
    header('Pragma: no-cache');
    header('Content-Length: ' . filesize($path));
    return readfile($path) !== false;
}
