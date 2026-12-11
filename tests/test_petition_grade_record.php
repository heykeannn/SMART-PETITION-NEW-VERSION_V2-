<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__).'/app/config.php';
require_once dirname(__DIR__).'/app/petition_grade_record.php';

$subject = ['subject_code'=>'CS 101','subject_name'=>'Data Structures'];
$row = 'CS 101 Data Structures';
putenv('PETITION_GRADE_OUTCOMES={"1.50":"Passed","5.00":"Failed","INC":"Failed"}');
foreach (['1.50'=>'Passed','5.00'=>'Failed','INC'=>'Incomplete','2.25'=>'Awaiting academic interpretation'] as $grade=>$expected) {
    $result = petition_record_match("First Semester 2025-2026\nCS 201 Other Course 5.00\n$row $grade",$subject);
    if ($result['grade'] !== $grade || $result['outcome'] !== $expected || $result['term'] !== 'First Semester 2025-2026') throw new RuntimeException("Unexpected interpretation: $grade");
}
foreach (["$row\nCS 201 Other Course 5.00", "$row 1.50\n$row 5.00", 'CS 1010 Data Structures 5.00', 'CS 101 Other Course 1.50', "$row 1.50 5.00", ''] as $invalid) {
    try { petition_record_match($invalid,$subject); } catch (DomainException $e) { continue; }
    throw new RuntimeException('Ambiguous or unmatched record accepted');
}
echo "PASS: subject row, term, policy, incomplete, unmapped and ambiguous records.\n";
