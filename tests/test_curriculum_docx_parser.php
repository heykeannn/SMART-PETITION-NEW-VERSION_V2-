<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/curriculum_document_parser.php';

$fixture = $argv[1] ?? dirname(__DIR__) . '/tests/fixtures/curriculum/BSIT-Curriculum-Revision-SY-2025-2026-Updated.docx';
if (!is_file($fixture)) {
    fwrite(STDERR, "Fixture not found: {$fixture}\n");
    exit(2);
}

try {
    $result = (new CurriculumDocxParser())->parse($fixture);
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$assert($result['validation']['subject_count'] === 52, 'Expected 52 subject rows.');
$assert(abs($result['validation']['unit_total'] - 155.0) < 0.01, 'Expected 155 total units.');
$assert($result['metadata']['program_code'] === 'BSIT', 'Expected BSIT program code.');
$assert($result['metadata']['effective_academic_year'] === '2025-2026', 'Expected effective academic year.');
$assert($result['metadata']['curriculum_version'] === 'Board Resolution No. 64, s. 2018; CMO No. 25, s. 2015', 'Expected the primary references from the curriculum introduction, excluding elective references.');
$assert(in_array('Board Resolution No. 76, s. 2020', $result['metadata']['document_references'], true), 'Expected the elective resolution to remain in document provenance.');
$assert(in_array('CMO No. 25, s. 2015', $result['metadata']['document_references'], true), 'Expected the CMO reference to remain in document provenance.');
$assert(count(array_filter($result['records'], static fn(array $r): bool => in_array('CACR', $r['special_requirements'], true))) === 1, 'Expected one CACR requirement.');
$assert(count(array_filter($result['records'], static fn(array $r): bool => in_array('Fourth Year Standing', $r['special_requirements'], true))) === 1, 'Expected one Fourth Year Standing requirement.');
$assert(array_sum(array_map(static fn(array $r): int => count((array)$r['prerequisite_candidates']), $result['records'])) === 29, 'Expected 29 listed subject-code requisite references.');
$ambiguous = (new CurriculumExtractionValidator())->classifyRequirement('IT 113 or IT 133');
$assert($ambiguous['type'] === 'ambiguous' && count($ambiguous['candidates']) === 2, 'Ambiguous alternatives must remain unresolved for human review.');
$blank = (new CurriculumExtractionValidator())->classifyRequirement('');
$assert($blank['type'] === 'blank_review' && $blank['candidates'] === [], 'A blank requisite cell is pending absence review, not ambiguous text.');
$direct = (new CurriculumExtractionValidator())->classifyRequirement('IT 113, IT 133');
$assert($direct['type'] === 'subject_code' && count($direct['candidates']) === 2, 'A direct subject-code list is a candidate relationship pending human confirmation.');
$coRequisite = (new CurriculumExtractionValidator())->classifyRequirement('IT 113 co-requisite');
$assert($coRequisite['type'] === 'ambiguous', 'Co-requisite wording must remain unresolved without source-aware academic review.');
$special = (new CurriculumExtractionValidator())->classifyRequirement('CACR');
$assert($special['type'] === 'special' && $special['special_requirements'] === ['CACR'], 'CACR must remain a separate special requirement.');
$assert(count(array_filter($result['records'], static fn(array $r): bool => $r['semester'] === 'Summer')) === 2, 'Expected two Summer subjects.');
$assert($result['validation']['blocking'] === false, 'Fixture should pass structural validation.');

echo "Curriculum DOCX parser checks passed: {$result['validation']['subject_count']} subjects, {$result['validation']['unit_total']} units.\n";
