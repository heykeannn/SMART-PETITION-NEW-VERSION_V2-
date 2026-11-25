<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_role('superadmin');
require_once dirname(__DIR__) . '/app/superadmin_reports.php';
$period = is_string($_GET['period'] ?? null) ? $_GET['period'] : '';
$format = is_string($_GET['format'] ?? null) ? $_GET['format'] : '';
try { $report = superadmin_report_data($period); }
catch (InvalidArgumentException $error) { http_response_code(400); exit(e($error->getMessage())); }
if (!in_array($format, ['html','pdf','xlsx'], true)) { http_response_code(400); exit('Invalid report format.'); }
$lines = superadmin_report_lines($report);
if ($format === 'html') {
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><title>EVSU Reports &amp; Analytics</title>';
    echo '<style>body{font:16px Arial,sans-serif;color:#333;max-width:800px;margin:40px auto;padding:0 20px}h1{color:#8b1210}p{margin:8px 0}.print{margin-bottom:20px;padding:10px;background:#8b1210;color:white;border:0;cursor:pointer}@media print{.print{display:none}}</style>';
    echo '<button class="print" onclick="window.print()">Print Report</button>';
    foreach ($lines as $i=>$line) echo $i === 1 ? '<h1>'.e($line).'</h1>' : '<p>'.($line === '' ? '&nbsp;' : e($line)).'</p>';
    exit('</html>');
}
header('Content-Disposition: attachment; filename="evsu-report-' . $period . '.' . $format . '"');
if ($format === 'pdf') {
    header('Content-Type: application/pdf');
    $escape = static fn(string $s): string => str_replace(['\\','(',')'], ['\\\\','\\(','\\)'], iconv('UTF-8','Windows-1252//TRANSLIT',$s) ?: $s);
    $stream = "BT /F1 12 Tf 48 790 Td 16 TL\n";
    foreach ($lines as $line) $stream .= '(' . $escape($line) . ") Tj T*\n";
    $stream .= "ET\n";
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . 'endstream',
    ];
    $pdf = "%PDF-1.4\n"; $offsets = [0];
    foreach ($objects as $i=>$object) { $offsets[] = strlen($pdf); $pdf .= ($i+1) . " 0 obj\n" . $object . "\nendobj\n"; }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 6\n0000000000 65535 f \n";
    for ($i=1;$i<=5;$i++) $pdf .= sprintf('%010d 00000 n ', $offsets[$i]) . "\n";
    echo $pdf . "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
    exit;
}
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
$xmlEscape = static fn(string $s): string => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
$sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
foreach ($lines as $i=>$line) {
    $row = $i + 1;
    $sheet .= '<row r="'.$row.'"><c r="A'.$row.'" t="inlineStr"><is><t>'.$xmlEscape($line).'</t></is></c></row>';
}
$sheet .= '</sheetData></worksheet>';
$files = [
    '[Content_Types].xml'=>'<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
    '_rels/.rels'=>'<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
    'xl/workbook.xml'=>'<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="EVSU Report" sheetId="1" r:id="rId1"/></sheets></workbook>',
    'xl/_rels/workbook.xml.rels'=>'<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
    'xl/worksheets/sheet1.xml'=>$sheet,
];
// ZIP store method produces a real OOXML workbook without requiring the optional ZIP extension.
$zip = ''; $directory = '';
foreach ($files as $name=>$data) {
    $offset = strlen($zip); $size = strlen($data); $crc = crc32($data); $nameLength = strlen($name);
    $zip .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, 0, 0, $crc, $size, $size, $nameLength, 0) . $name . $data;
    $directory .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, 0, 0, $crc, $size, $size, $nameLength, 0, 0, 0, 0, 0, $offset) . $name;
}
$directoryOffset = strlen($zip);
echo $zip . $directory . pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), strlen($directory), $directoryOffset, 0);
