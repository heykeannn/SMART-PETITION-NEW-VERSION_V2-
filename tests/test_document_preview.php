<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/document_preview.php';
require_once dirname(__DIR__) . '/vendor/tcpdf/tcpdf.php';

function preview_expect(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$directory = sys_get_temp_dir() . '/evsu-document-preview-' . bin2hex(random_bytes(6));
if (!mkdir($directory, 0700)) throw new RuntimeException('Could not create private preview test directory.');
$files = [];
register_shutdown_function(static function () use ($directory, &$files): void {
    foreach ($files as $path) if (is_file($path)) unlink($path);
    if (is_dir($directory)) rmdir($directory);
});

$pdfPath = $directory . '/' . str_repeat('a', 48) . '.pdf';
$pdf = new TCPDF();
$pdf->SetPrintHeader(false);
$pdf->SetPrintFooter(false);
$pdf->AddPage();
$pdf->Write(12, 'Synthetic document preview test fixture');
$pdf->Output($pdfPath, 'F');
$files[] = $pdfPath;
$pdfDocument = [
    'storage_key' => basename($pdfPath),
    'mime_type' => 'application/pdf',
    'file_size' => filesize($pdfPath),
    'sha256' => hash_file('sha256', $pdfPath),
];
preview_expect(petition_document_preview_mime($pdfDocument, $pdfPath) === 'application/pdf', 'Valid PDF was not accepted.');

foreach (['png', 'jpg'] as $extension) {
    $image = imagecreatetruecolor(2, 2);
    $color = imagecolorallocate($image, 128, 0, 32);
    imagefill($image, 0, 0, $color);
    $imagePath = $directory . '/' . str_repeat($extension === 'png' ? 'b' : 'c', 48) . '.' . $extension;
    if ($extension === 'png') imagepng($image, $imagePath);
    else imagejpeg($image, $imagePath, 80);
    imagedestroy($image);
    $files[] = $imagePath;
    $document = [
        'storage_key' => basename($imagePath),
        'mime_type' => $extension === 'png' ? 'image/png' : 'image/jpeg',
        'file_size' => filesize($imagePath),
        'sha256' => hash_file('sha256', $imagePath),
    ];
    preview_expect(petition_document_preview_mime($document, $imagePath) === $document['mime_type'], "Valid {$extension} image was not accepted.");
}

$textPath = $directory . '/' . str_repeat('d', 48) . '.pdf';
file_put_contents($textPath, '<script>alert(1)</script>');
$files[] = $textPath;
$invalidDocument = [
    'storage_key' => basename($textPath), 'mime_type' => 'application/pdf',
    'file_size' => filesize($textPath), 'sha256' => hash_file('sha256', $textPath),
];
preview_expect(petition_document_preview_mime($invalidDocument, $textPath) === null, 'Active text content disguised as a PDF was accepted.');
$tampered = $pdfDocument;
$tampered['sha256'] = str_repeat('0', 64);
preview_expect(petition_document_preview_mime($tampered, $pdfPath) === null, 'A file with a mismatched stored hash was accepted.');
$unsupported = $pdfDocument;
$unsupported['storage_key'] = str_repeat('e', 48) . '.svg';
preview_expect(petition_document_preview_mime($unsupported, $pdfPath) === null, 'An unsupported extension was accepted.');

echo "PASS: PDF, PNG, and JPG previews validate; tampered PDF, mismatched hash, and unsupported type are rejected.\n";
