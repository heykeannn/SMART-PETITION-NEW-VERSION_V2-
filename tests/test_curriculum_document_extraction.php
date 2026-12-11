<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/curriculum_document_parser.php';

$fixtureDir = dirname(__DIR__) . '/tests/fixtures/curriculum';
$docx = $argv[1] ?? (glob($fixtureDir . '/*.docx')[0] ?? '');
$pdf = $argv[2] ?? '';

if (!is_file($docx)) {
    fwrite(STDERR, "DOCX fixture not found.\n");
    exit(2);
}
if ($pdf === '' || !is_file($pdf)) {
    fwrite(STDERR, "PDF fixture not supplied. Run with: php tests/test_curriculum_document_extraction.php <docx> <pdf>\n");
    exit(2);
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};
$parser = new CurriculumDocumentParser();
$docxResult = $parser->parse($docx);
$pdfResult = $parser->parse($pdf);

$assert($docxResult['source_format'] === 'docx', 'DOCX format dispatch failed.');
$assert($pdfResult['source_format'] === 'pdf', 'PDF format dispatch failed.');
$assert($docxResult['validation']['blocking'] === false, 'DOCX validation reported blocking errors.');
$assert($pdfResult['validation']['blocking'] === false, 'PDF validation reported blocking errors.');
$assert($docxResult['validation']['subject_count'] === 52, 'DOCX expected 52 subjects.');
$assert(abs($docxResult['validation']['unit_total'] - 155.0) < 0.01, 'DOCX expected 155 units.');
$assert($docxResult['validation']['term_grouping_count'] === 9, 'DOCX expected nine term groupings.');
$assert($pdfResult['validation']['subject_count'] === 52, 'PDF expected 52 subjects.');
$assert(abs($pdfResult['validation']['unit_total'] - 155.0) < 0.01, 'PDF expected 155 units.');
$assert($pdfResult['validation']['term_grouping_count'] === 9, 'PDF expected nine term groupings.');
$expectedVersion = 'Board Resolution No. 64, s. 2018; CMO No. 25, s. 2015';
$assert($docxResult['metadata']['curriculum_version'] === $expectedVersion, 'DOCX primary curriculum references were misidentified.');
$assert($pdfResult['metadata']['curriculum_version'] === $expectedVersion, 'PDF primary curriculum references were misidentified.');
$assert(in_array('Board Resolution No. 76, s. 2020', $pdfResult['metadata']['document_references'], true), 'PDF elective resolution reference should remain in provenance without becoming the curriculum version.');
$assert(in_array('CMO No. 25, s. 2015', $pdfResult['metadata']['document_references'], true), 'PDF CMO reference should remain in document provenance.');

$normalize = static function (array $result): array {
    $rows = [];
    foreach ($result['records'] as $record) {
        $rows[$record['subject_code']] = [
            $record['subject_title'],
            (float)$record['lecture_hours'],
            (float)$record['laboratory_hours'],
            (float)$record['units'],
            (int)$record['year_level'],
            $record['semester'],
            $record['raw_requirement'],
        ];
    }
    ksort($rows);
    return $rows;
};
$assert($normalize($docxResult) === $normalize($pdfResult), 'DOCX and PDF normalized records differ.');

$malformed = tempnam(sys_get_temp_dir(), 'curriculum-invalid-');
file_put_contents($malformed, '%PDF-not-a-valid-document');
try {
    try {
        $parser->parse($malformed . '.pdf');
        throw new RuntimeException('Malformed PDF was accepted.');
    } catch (CurriculumDocumentParserException|CurriculumPdfParserException $expected) {
        // Expected rejection. The temporary file has no PDF extension until renamed below.
    }
    rename($malformed, $malformed . '.pdf');
    try {
        $parser->parse($malformed . '.pdf');
        throw new RuntimeException('Malformed PDF was accepted.');
    } catch (CurriculumPdfParserException $expected) {
        // Expected rejection by Poppler.
    }
} finally {
    @unlink($malformed);
    @unlink($malformed . '.pdf');
}

echo "Unified extraction checks passed: {$docxResult['validation']['subject_count']} subjects, {$docxResult['validation']['unit_total']} units, {$docxResult['validation']['term_grouping_count']} term groupings.\n";
