<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/app/paos_pdf.php';

$testData = [
    'control_no' => 'EVSU-PAOS-2026-000001',
    'form_id' => 'EVSU-ACA-F-012',
    'form_revision' => '0',
    'version_no' => 1,
    'document_date' => '2026-11-27 10:00:00',
    'subject_code' => 'CCNA 101',
    'subject_name' => 'Cisco Networking Basics',
    'units' => 3,
    'semester' => '1st Semester',
    'academic_year' => '2026-2027',
    'time' => '1:00 PM - 4:00 PM',
    'days' => 'MWF',
    'room' => 'COMP-LAB-3',
    'petitioners' => [
        ['student_number' => '2026-00123', 'name' => 'Juan Dela Cruz'],
        ['student_number' => '2026-00124', 'name' => 'Maria Santos'],
    ],
    'petitioner_count' => 2,
    'finance' => null,
    'signatories' => [
        'instructor' => 'Prof. Juan Dela Cruz',
        'department_head' => '',
        'accounting' => '',
        'campus_director' => '',
        'vpaa' => '',
        'university_president' => '',
    ],
    'remarks' => [],
];

$pdfBytes = paos_render_pdf($testData);
$output = sys_get_temp_dir() . '/test_paos_v1.pdf';
file_put_contents($output, $pdfBytes);
echo 'Test PDF generated: ' . strlen($pdfBytes) . ' bytes';
