<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/group_accounting.php';
require_once dirname(__DIR__) . '/app/paos.php';

function expectSame(mixed $expected, mixed $actual, string $label): void {
    if ($expected !== $actual) throw new RuntimeException($label . ': expected ' . var_export($expected,true) . ', got ' . var_export($actual,true));
}
function expectDomainException(callable $action, string $label): void {
    try { $action(); } catch (DomainException) { return; }
    throw new RuntimeException($label . ': expected DomainException.');
}

$lecture = assessment_total('200.44','3.0','6','LEC');
expectSame('4149.10800',$lecture['unrounded_total'],'LEC raw total');
expectSame('4149.11',$lecture['total_amount'],'LEC rounded total');
$lectureShares = assessment_allocate_shares($lecture['total_cents'],8);
expectSame(7,count(array_filter($lectureShares,static fn(int $share): bool => $share === 51864)),'LEC high shares');
expectSame(1,count(array_filter($lectureShares,static fn(int $share): bool => $share === 51863)),'LEC low shares');
expectSame($lecture['total_cents'],array_sum($lectureShares),'LEC allocation sum');

$laboratory = assessment_total('200.44','3.0','6','LAB');
expectSame('4329.50400',$laboratory['unrounded_total'],'LAB raw total');
expectSame('4329.50',$laboratory['total_amount'],'LAB rounded total');
$laboratoryShares = assessment_allocate_shares($laboratory['total_cents'],8);
expectSame(6,count(array_filter($laboratoryShares,static fn(int $share): bool => $share === 54119)),'LAB high shares');
expectSame(2,count(array_filter($laboratoryShares,static fn(int $share): bool => $share === 54118)),'LAB low shares');
expectSame($laboratory['total_cents'],array_sum($laboratoryShares),'LAB allocation sum');

$variable = assessment_total('150.25','2.5','4','LEC');
expectSame('1727.87500',$variable['unrounded_total'],'variable-input raw total');
expectSame('1727.88',$variable['total_amount'],'variable-input rounded total');
expectSame([43197,43197,43197,43197],assessment_allocate_shares($variable['total_cents'],4),'variable-input even allocation');
expectDomainException(static fn() => assessment_total('0.00','3','6','LEC'),'zero instructor rate');
expectDomainException(static fn() => assessment_total('200.44','0','6','LEC'),'zero subject units');
expectDomainException(static fn() => assessment_total('200.44','3','0','LEC'),'zero weeks');
expectDomainException(static fn() => assessment_total('200.44','3','6','MIXED'),'unsupported classification');
expectDomainException(static fn() => assessment_allocate_shares(7,8),'less than one centavo per student');

$baseGroup = ['program_subject_identity_id'=>31,'identity_review_status'=>'VERIFIED','subject_units'=>'3.0','subject_lecture_hours'=>'3.0','subject_laboratory_hours'=>'0.0'];
expectSame('LEC',assessment_subject_classification($baseGroup),'standalone lecture classification');
$baseGroup['subject_lecture_hours']='0.0';
$baseGroup['subject_laboratory_hours']='3.0';
expectSame('LAB',assessment_subject_classification($baseGroup),'standalone laboratory classification');
$baseGroup['subject_lecture_hours']='1.0';
expectSame(null,assessment_subject_source_type($baseGroup),'mixed lecture/laboratory subject is unresolved, not auto-classified');
expectDomainException(static fn() => assessment_subject_classification($baseGroup),'mixed subject requires an explicit Accounting choice');
expectSame('LEC',assessment_subject_classification($baseGroup,'LEC'),'Accounting resolves a mixed subject as Lecture');
expectSame('LAB',assessment_subject_classification($baseGroup,'LAB'),'Accounting resolves a mixed subject as Laboratory');
$baseGroup['subject_lecture_hours']='0.0';
$baseGroup['subject_laboratory_hours']='0.0';
expectDomainException(static fn() => assessment_subject_classification($baseGroup),'unknown subject classification');
$baseGroup['program_subject_identity_id']=null;
expectDomainException(static fn() => assessment_subject_classification($baseGroup),'missing standalone identity');
$baseGroup['program_subject_identity_id']=31;
$baseGroup['identity_review_status']='UNVERIFIED';
expectSame('LEC',assessment_subject_classification($baseGroup,'LEC'),'Accounting resolves unverified but structurally valid subject');
$baseGroup['subject_lecture_hours']='3.0';
expectSame('LEC',assessment_subject_classification($baseGroup),'component classification does not require manual identity verification');
expectDomainException(static fn() => assessment_subject_classification($baseGroup,'LAB'),'conflicting source classification');
$baseGroup['subject_lecture_hours']='0.0';
expectDomainException(static fn() => assessment_subject_classification($baseGroup),'unresolved subject requires explicit choice');
expectSame('LAB',assessment_subject_classification($baseGroup,'LAB'),'Accounting laboratory confirmation');
$baseGroup['financial_identity_valid']=0;
expectDomainException(static fn() => assessment_subject_classification($baseGroup,'LAB'),'invalid program/catalog association');
expectSame('12834.00',assessment_total('620.00','3','6','LEC')['total_amount'],'requested lecture example');
expectSame('13392.00',assessment_total('620.00','3','6','LAB')['total_amount'],'requested laboratory example');

$source = [
    'rate_basis'=>'hourly','rate_amount'=>'200.44','teaching_hours'=>null,'total_amount'=>'4329.50',
    'student_count'=>8,'subject_type'=>'LAB','subject_units'=>'3.0','number_of_weeks'=>6,
    'subject_multiplier'=>'1.20','unrounded_total'=>'4329.50400','published_at'=>'2026-11-30 00:00:00','approval_at'=>null,
];
$shares = array_map(static fn(int $cents): array => ['student_number'=>'TEST','amount'=>cents_decimal($cents)],$laboratoryShares);
$finance = paos_financial_snapshot($source,$shares);
expectSame('LAB. PHP 200.44 × 3 × 6 × 1.20',$finance['formula'],'PAOS stored formula');
expectSame('Individual payable amounts: PHP 541.19 × 6; PHP 541.18 × 2.',$finance['per_student'],'PAOS allocation detail');
$financialText = paos_financial_text(['finance'=>$finance]);
if (!str_contains($financialText,'LAB. PHP 200.44 × 3 × 6 × 1.20 = ₱4,329.50')
    || !str_contains($financialText,'PHP 541.19 × 6; PHP 541.18 × 2')) {
    throw new RuntimeException('PAOS financial text omitted the confirmed formula or actual allocation.');
}
$pdfData = [
    'control_no'=>'EVSU-PAOS-TEST-000001','form_id'=>'EVSU-ACA-F-012','form_revision'=>'0','version_no'=>2,
    'subject_code'=>'TEST-101','subject_name'=>'Synthetic Test Subject','units'=>'3.0','semester'=>'1st Semester',
    'academic_year'=>'2026-2027','time'=>'','days'=>'','room'=>'','document_date'=>'2026-11-30',
    'petitioners'=>array_map(static fn(int $index): array => ['student_number'=>'TEST-'.$index,'name'=>'Synthetic Student','assessment_amount'=>cents_decimal($laboratoryShares[$index])],range(0,7)),
    'finance'=>$finance,'signatories'=>[],'remarks'=>[],
];
$pdf = paos_render_pdf($pdfData);
if (!str_starts_with($pdf,'%PDF-')) throw new RuntimeException('Synthetic PAOS PDF generation did not return a PDF.');

echo "PASS: lecture and laboratory totals, integer-cent allocations, invalid inputs, standalone identity classification, PAOS financial snapshot/text, and synthetic PDF generation.\n";
