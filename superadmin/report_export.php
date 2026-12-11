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
    $counts = $report['counts'];
    $months = $report['monthly'];
    $total = (int)$counts['total'];
    $chartMaximum = max(4, (int)ceil((max(array_column($months, 'count')) ?: 0) / 4) * 4);
    $plot = ['x'=>44, 'y'=>20, 'width'=>660, 'height'=>190];
    $barStep = $plot['width'] / max(1, count($months));
    $barWidth = min(34, $barStep * .56);
    $donutColors = ['approved'=>'#8b1210', 'pending'=>'#d6a321', 'rejected'=>'#dc3545'];
    $donutCircumference = 2 * M_PI * 64;
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/action_buttons.css')) ?>">
    <title>EVSU Reports &amp; Analytics</title>
    <style>
        :root { color-scheme: light; --maroon:#800020; --maroon-dark:#660019; --ink:#1e293b; --muted:#64748b; --line:#e2e8f0; --page:#f1f5f9; --green:#16834a; --amber:#d6a321; --red:#dc3545; }
        * { box-sizing:border-box; }
        body { margin:0; background:var(--page); color:var(--ink); font:14px/1.5 Arial,Helvetica,sans-serif; }
        .report-toolbar { width:min(100% - 32px, 1000px); margin:22px auto 12px; display:flex; justify-content:flex-end; }
        .report-sheet { width:min(100% - 32px, 1000px); margin:0 auto 36px; padding:38px 42px; background:#fff; border:1px solid #e8edf3; border-radius:10px; box-shadow:0 10px 35px rgba(15,23,42,.08); }
        .report-header { display:flex; align-items:center; gap:18px; padding-bottom:22px; border-bottom:3px solid var(--maroon); }
        .report-logo { width:68px; height:68px; flex:0 0 68px; object-fit:contain; }
        .university-name { margin:0; color:var(--maroon); font-size:19px; line-height:1.2; font-weight:700; letter-spacing:.035em; }
        .system-name { margin:5px 0 0; color:var(--muted); font-size:12px; }
        .report-heading { padding:23px 0 18px; }
        .report-heading h1 { margin:0 0 10px; color:var(--maroon); font-size:27px; line-height:1.2; }
        .report-meta { display:flex; flex-wrap:wrap; gap:8px 24px; color:#475569; }
        .report-meta p { margin:0; }
        .section-title { margin:0 0 13px; font-size:16px; font-weight:700; color:#263548; }
        .summary-grid { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:12px; margin:3px 0 24px; }
        .summary-card { min-height:88px; padding:15px 16px; border:1px solid var(--line); border-top:3px solid var(--maroon); border-radius:7px; background:#fff; }
        .summary-card.approved { border-top-color:var(--green); }
        .summary-card.pending { border-top-color:var(--amber); }
        .summary-card.rejected { border-top-color:var(--red); }
        .summary-card span { display:block; color:var(--muted); font-size:12px; font-weight:600; }
        .summary-card strong { display:block; margin-top:5px; color:var(--ink); font-size:25px; line-height:1.1; }
        .chart-grid { display:grid; grid-template-columns:minmax(0,1.55fr) minmax(250px,.85fr); gap:16px; }
        .report-panel { min-width:0; padding:17px 18px; border:1px solid var(--line); border-radius:8px; background:#fff; }
        .panel-subtitle { margin:-8px 0 12px; color:var(--muted); font-size:12px; }
        .activity-chart { display:block; width:100%; height:auto; overflow:visible; }
        .activity-chart text { font-family:Arial,Helvetica,sans-serif; fill:#64748b; font-size:11px; }
        .activity-chart .gridline { stroke:#e8edf3; stroke-width:1; }
        .activity-chart .bar { fill:var(--maroon); }
        .activity-chart .bar-label { fill:#334155; font-size:10px; font-weight:700; }
        .activity-chart .month-label { font-size:10px; }
        .status-layout { display:flex; align-items:center; justify-content:center; gap:19px; min-height:220px; }
        .status-chart { width:160px; height:160px; flex:0 0 160px; overflow:visible; }
        .status-chart circle { fill:none; stroke-width:19; }
        .status-chart .track { stroke:#eef2f6; }
        .status-chart text { fill:var(--ink); text-anchor:middle; font-family:Arial,Helvetica,sans-serif; }
        .status-chart .total-number { font-size:25px; font-weight:700; }
        .status-chart .total-label { fill:var(--muted); font-size:11px; }
        .status-legend { display:grid; gap:11px; min-width:116px; }
        .legend-item { display:grid; grid-template-columns:10px 1fr; gap:0 8px; align-items:center; }
        .legend-dot { width:9px; height:9px; border-radius:50%; grid-row:span 2; }
        .legend-label { color:#475569; font-size:12px; }
        .legend-value { color:var(--ink); font-size:12px; font-weight:700; }
        .report-note { margin:12px 0 0; color:#64748b; font-size:11px; }
        .subjects-section { margin-top:21px; }
        .subject-list { display:grid; gap:10px; }
        .subject-item { padding:11px 13px; border:1px solid var(--line); border-radius:6px; break-inside:avoid; }
        .subject-item-top { display:flex; justify-content:space-between; gap:12px; }
        .subject-item strong { overflow-wrap:anywhere; }
        .subject-count { flex:0 0 auto; color:var(--muted); font-size:12px; }
        .subject-track { height:5px; margin-top:8px; overflow:hidden; border-radius:99px; background:#eef2f6; }
        .subject-track span { display:block; height:100%; background:var(--maroon); border-radius:inherit; }
        .empty-state { color:var(--muted); }
        @media (max-width:760px) {
            .report-sheet { padding:26px 22px; }
            .summary-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
            .chart-grid { grid-template-columns:1fr; }
            .status-layout { justify-content:flex-start; }
        }
        @media (max-width:460px) {
            .report-toolbar,.report-sheet { width:100%; }
            .report-toolbar { margin:14px auto 10px; padding:0 14px; }
            .report-sheet { margin-bottom:0; padding:22px 16px; border-right:0; border-left:0; border-radius:0; }
            .report-header { gap:12px; }
            .report-logo { width:54px; height:54px; flex-basis:54px; }
            .university-name { font-size:15px; }
            .system-name { font-size:11px; }
            .report-heading h1 { font-size:23px; }
            .summary-grid { gap:9px; }
            .summary-card { padding:12px; }
            .status-layout { flex-wrap:wrap; gap:12px; }
            .status-chart { width:140px; height:140px; flex-basis:140px; }
        }
        @page { size:A4 portrait; margin:12mm; }
        @media print {
            :root { print-color-adjust:exact; -webkit-print-color-adjust:exact; }
            body { background:#fff; font-size:10pt; }
            .report-toolbar,.print-button { display:none !important; }
            .report-sheet { width:auto; max-width:none; margin:0; padding:0; border:0; border-radius:0; box-shadow:none; }
            .report-header { padding-bottom:13px; }
            .report-heading { padding:16px 0 13px; }
            .report-heading h1 { font-size:22pt; }
            .summary-grid { gap:8px; margin-bottom:16px; }
            .summary-card { min-height:68px; padding:10px 12px; }
            .summary-card strong { font-size:20px; }
            .chart-grid { grid-template-columns:minmax(0,1.45fr) minmax(220px,.9fr); gap:10px; }
            .report-panel { padding:12px; break-inside:avoid; page-break-inside:avoid; }
            .activity-chart { max-height:215px; }
            .status-layout { min-height:190px; gap:8px; }
            .status-chart { width:135px; height:135px; flex-basis:135px; }
            .subjects-section { margin-top:15px; }
            .subject-item { padding:8px 10px; }
            h1,h2,h3,.section-title { break-after:avoid; page-break-after:avoid; }
            svg { overflow:visible; }
            a { color:inherit; text-decoration:none; }
        }
    </style>
</head>
<body>
    <div class="report-toolbar">
        <button type="button" class="ui-button ui-button--primary print-button" onclick="window.print()">Print Report</button>
    </div>
    <main class="report-sheet">
        <header class="report-header">
            <img class="report-logo" src="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>" alt="Eastern Visayas State University logo">
            <div>
                <p class="university-name">EASTERN VISAYAS STATE UNIVERSITY</p>
                <p class="system-name">Smart Petitioned Subject Management System</p>
            </div>
        </header>
        <section class="report-heading" aria-labelledby="report-title">
            <h1 id="report-title">Reports &amp; Analytics</h1>
            <div class="report-meta">
                <p><strong>Reporting period:</strong> <?= e($report['label']) ?> · <?= e($report['start']) ?> to <?= e($report['end']) ?></p>
                <p><strong>Generated:</strong> <?= e($report['generated_at']) ?></p>
            </div>
        </section>
        <section aria-labelledby="summary-title">
            <h2 class="section-title" id="summary-title">Petition Group Summary</h2>
            <div class="summary-grid">
                <article class="summary-card"><span>Total Petitions</span><strong><?= $total ?></strong></article>
                <article class="summary-card approved"><span>Approved</span><strong><?= (int)$counts['approved'] ?></strong></article>
                <article class="summary-card pending"><span>Pending</span><strong><?= (int)$counts['pending'] ?></strong></article>
                <article class="summary-card rejected"><span>Rejected</span><strong><?= (int)$counts['rejected'] ?></strong></article>
            </div>
        </section>
        <div class="chart-grid">
            <section class="report-panel" aria-labelledby="activity-title">
                <h2 class="section-title" id="activity-title">Monthly Petition Activity</h2>
                <p class="panel-subtitle">Petition groups created during the selected period.</p>
                <svg class="activity-chart" viewBox="0 0 720 250" role="img" aria-label="Monthly petition activity bar chart">
                    <?php foreach ([0, .25, .5, .75, 1] as $fraction): $y = $plot['y'] + $plot['height'] * $fraction; ?>
                        <line class="gridline" x1="<?= $plot['x'] ?>" y1="<?= number_format($y, 2, '.', '') ?>" x2="704" y2="<?= number_format($y, 2, '.', '') ?>" />
                        <text x="36" y="<?= number_format($y + 4, 2, '.', '') ?>" text-anchor="end"><?= (int)round($chartMaximum * (1 - $fraction)) ?></text>
                    <?php endforeach; ?>
                    <?php foreach ($months as $index=>$month):
                        $value = (int)$month['count'];
                        $barHeight = $plot['height'] * $value / $chartMaximum;
                        $x = $plot['x'] + ($index + .5) * $barStep - $barWidth / 2;
                        $y = $plot['y'] + $plot['height'] - $barHeight;
                        $center = $x + $barWidth / 2;
                    ?>
                        <rect class="bar" x="<?= number_format($x, 2, '.', '') ?>" y="<?= number_format($y, 2, '.', '') ?>" width="<?= number_format($barWidth, 2, '.', '') ?>" height="<?= number_format($barHeight, 2, '.', '') ?>" rx="3" />
                        <text class="bar-label" x="<?= number_format($center, 2, '.', '') ?>" y="<?= number_format(max($plot['y'] + 11, $y - 5), 2, '.', '') ?>" text-anchor="middle"><?= $value ?></text>
                        <text class="month-label" x="<?= number_format($center, 2, '.', '') ?>" y="232" text-anchor="middle"><?= e($month['label']) ?></text>
                    <?php endforeach; ?>
                </svg>
            </section>
            <section class="report-panel" aria-labelledby="status-title">
                <h2 class="section-title" id="status-title">Petition Status Distribution</h2>
                <p class="panel-subtitle">Counts and share of petitions in this period.</p>
                <div class="status-layout">
                    <svg class="status-chart" viewBox="0 0 180 180" role="img" aria-label="Petition status distribution donut chart">
                        <circle class="track" cx="90" cy="90" r="64" />
                        <?php $offset = 0; foreach (['approved','pending','rejected'] as $status):
                            $share = $total ? (int)$counts[$status] / $total : 0;
                            $segment = $donutCircumference * $share;
                        ?>
                            <circle cx="90" cy="90" r="64" stroke="<?= e($donutColors[$status]) ?>" stroke-dasharray="<?= number_format($segment, 3, '.', '') ?> <?= number_format($donutCircumference - $segment, 3, '.', '') ?>" stroke-dashoffset="<?= number_format(-$offset, 3, '.', '') ?>" transform="rotate(-90 90 90)" />
                        <?php $offset += $segment; endforeach; ?>
                        <text class="total-number" x="90" y="88"><?= $total ?></text>
                        <text class="total-label" x="90" y="108">Total</text>
                    </svg>
                    <div class="status-legend">
                        <?php foreach (['approved'=>'Approved','pending'=>'Pending','rejected'=>'Rejected'] as $status=>$label):
                            $percent = $total ? 100 * (int)$counts[$status] / $total : 0;
                        ?>
                            <div class="legend-item">
                                <span class="legend-dot" style="background:<?= e($donutColors[$status]) ?>"></span>
                                <span class="legend-label"><?= e($label) ?></span>
                                <strong class="legend-value"><?= (int)$counts[$status] ?> (<?= number_format($percent, 1) ?>%)</strong>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <p class="report-note">Rejected petitions include cancellations.</p>
            </section>
        </div>
        <section class="subjects-section" aria-labelledby="subjects-title">
            <h2 class="section-title" id="subjects-title">Most Petitioned Subjects</h2>
            <div class="subject-list">
                <?php if (!$report['subjects']): ?><p class="empty-state">No petitions in this period.</p><?php endif; ?>
                <?php foreach ($report['subjects'] as $subject):
                    $subjectCount = (int)$subject['petition_count'];
                    $subjectShare = $total ? min(100, 100 * $subjectCount / $total) : 0;
                ?>
                    <article class="subject-item">
                        <div class="subject-item-top">
                            <strong><?= e($subject['subject_code'] . ' — ' . $subject['subject_name']) ?></strong>
                            <span class="subject-count"><?= $subjectCount ?> <?= $subjectCount === 1 ? 'petition' : 'petitions' ?></span>
                        </div>
                        <div class="subject-track"><span style="width:<?= number_format($subjectShare, 2, '.', '') ?>%"></span></div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    </main>
</body>
</html>
    <?php
    exit;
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
