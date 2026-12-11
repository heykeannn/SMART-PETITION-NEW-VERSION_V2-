<?php
declare(strict_types=1);

require_once __DIR__ . '/curriculum_docx_parser.php';
require_once __DIR__ . '/curriculum_pdf_parser.php';

final class CurriculumDocumentParserException extends RuntimeException
{
}

/** Shared validation for DOCX and PDF normalized extraction results. */
final class CurriculumExtractionValidator
{
    /** @return array{type:string,candidates:list<string>,special_requirements:list<string>,review_flags:list<string>} */
    public function classifyRequirement(string $text): array
    {
        $text = trim($text);
        if ($text === '') return ['type' => 'blank_review', 'candidates' => [], 'special_requirements' => [], 'review_flags' => ['Blank requisite cell requires human review.']];

        $special = [];
        foreach (['CACR', 'FOURTH YEAR STANDING', 'FOURTH-YEAR STANDING', '4TH YEAR STANDING', '4TH-YEAR STANDING'] as $marker) {
            if (stripos($text, $marker) !== false) $special[] = $marker === 'CACR' ? 'CACR' : 'Fourth Year Standing';
        }
        $candidates = [];
        $segments = preg_split('/\s*(?:[,;]|\b(?:and\/or|and|or|either|co-requisite|corequisite)\b|\/)\s*/i', $text) ?: [];
        foreach ($segments as $segment) {
            if (preg_match('/^([A-Z][A-Z0-9]*(?:\s+[A-Z0-9]+)*\s+\d{2,3}[A-Z]?)$/i', trim($segment), $match)) $candidates[] = strtoupper(trim($match[1]));
        }
        $candidates = array_values(array_unique($candidates));
        $review = [];
        if ($special && $candidates) $review[] = 'Special academic requirement and subject-code requisite appear together; verify the relationship.';
        if (!$special && !$candidates) $review[] = 'Requirement text could not be resolved to a subject code or supported special requirement.';
        $ambiguousLogic = preg_match('/\b(or|and|and\/or|either|choice|co-requisite|corequisite)\b/i', $text) === 1;
        if ($ambiguousLogic) $review[] = 'Requirement contains an ambiguous logical or co-requisite condition.';
        return [
            'type' => $special && $candidates ? 'ambiguous' : ($special ? 'special' : ($candidates && !$ambiguousLogic ? 'subject_code' : 'ambiguous')),
            'candidates' => $candidates,
            'special_requirements' => array_values(array_unique($special)),
            'review_flags' => $review,
        ];
    }

    /** @param array<string,mixed> $result @return array<string,mixed> */
    public function validate(array $result): array
    {
        $records = is_array($result['records'] ?? null) ? $result['records'] : [];
        $sourceValidation = is_array($result['validation'] ?? null) ? $result['validation'] : [];
        $errors = array_values(array_filter((array)($sourceValidation['errors'] ?? []), 'is_string'));
        $warnings = array_values(array_filter((array)($sourceValidation['warnings'] ?? []), static fn($value): bool => is_array($value) || is_string($value)));
        $reviewRequired = [];
        $codes = [];
        $terms = [];
        $unitTotal = 0.0;

        foreach ($records as $index => $record) {
            $label = (string)($record['subject_code'] ?? ('row ' . ($index + 1)));
            foreach (['subject_code', 'subject_title', 'semester'] as $field) {
                if (!isset($record[$field]) || trim((string)$record[$field]) === '') $errors[] = $label . ': missing ' . $field . '.';
            }
            if (mb_strlen(trim((string)($record['subject_code'] ?? ''))) > 30) $errors[] = $label . ': subject code exceeds the database limit of 30 characters.';
            if (mb_strlen(trim((string)($record['subject_title'] ?? ''))) > 150) $errors[] = $label . ': subject title exceeds the database limit of 150 characters.';
            $yearLevel = filter_var($record['year_level'] ?? null, FILTER_VALIDATE_INT);
            if ($yearLevel === false || $yearLevel < 1 || $yearLevel > 8) $errors[] = $label . ': invalid year level.';
            if (!in_array((string)($record['semester'] ?? ''), ['1st Semester','2nd Semester','Summer','Midyear'], true)) $errors[] = $label . ': invalid semester.';
            foreach (['lecture_hours', 'laboratory_hours', 'units'] as $field) {
                $value = $record[$field] ?? null;
                if (!is_numeric($value) || !is_finite((float)$value) || (float)$value < 0 || (float)$value > 99.9) $errors[] = $label . ': invalid ' . $field . '.';
            }
            $code = strtoupper(trim((string)($record['subject_code'] ?? '')));
            if ($code !== '') {
                if (isset($codes[$code])) $errors[] = 'Duplicate subject code: ' . $code . '.';
                $codes[$code] = $index;
            }
            $termKey = (string)($record['year_level'] ?? '') . '|' . (string)($record['semester'] ?? '');
            if ($termKey !== '|') $terms[$termKey] = true;
            $unitTotal += is_numeric($record['units'] ?? null) ? (float)$record['units'] : 0.0;
            foreach ((array)($record['review_flags'] ?? []) as $flag) {
                $reviewRequired[] = ['subject_code' => $label, 'message' => (string)$flag];
            }
        }

        if ($records === []) $errors[] = 'No curriculum subject rows were extracted.';
        $metadata = is_array($result['metadata'] ?? null) ? $result['metadata'] : [];
        if (isset($metadata['document_total_units'])) {
            if (!is_numeric($metadata['document_total_units']) || !is_finite((float)$metadata['document_total_units']) || (float)$metadata['document_total_units'] < 0) {
                $errors[] = 'The official document total must be a nonnegative number.';
            } elseif (abs((float)$metadata['document_total_units'] - $unitTotal) > 0.01) {
                $errors[] = 'Extracted unit total does not match the document total.';
            }
        }
        if (!isset($metadata['document_total_units'])) $warnings[] = ['type' => 'missing_document_total', 'text' => 'The source did not expose a document unit total.'];

        $adjacency = [];
        foreach ($records as $record) {
            $source = (string)($record['subject_code'] ?? '');
            foreach ((array)($record['prerequisite_candidates'] ?? $record['codes'] ?? []) as $candidate) {
                $candidate = trim((string)$candidate);
                if ($candidate === '') continue;
                if (!isset($codes[$candidate])) $reviewRequired[] = ['subject_code'=>$source,'message'=>'Unresolved requisite reference ' . $candidate . ' requires review.'];
                if (!empty($record['confirm_prerequisites'])) $adjacency[$source][] = $candidate;
            }
        }
        foreach ($this->cycles($adjacency) as $cycle) $errors[] = 'Reviewed prerequisites contain a circular relationship: ' . implode(' -> ', $cycle) . '.';

        return [
            'errors' => array_values(array_unique($errors)),
            'warnings' => $this->uniqueWarnings($warnings),
            'review_required' => $reviewRequired,
            'subject_count' => count($records),
            'unit_total' => $unitTotal,
            'term_groupings' => array_keys($terms),
            'term_grouping_count' => count($terms),
            'blocking' => $errors !== [],
            'source_validation' => $sourceValidation,
        ];
    }

    /** @param array<string,list<string>> $graph @return list<list<string>> */
    private function cycles(array $graph): array
    {
        $found = [];
        $visiting = [];
        $visited = [];
        $walk = function (string $node, array $path) use (&$walk, &$found, &$visiting, &$visited, $graph): void {
            if (isset($visiting[$node])) {
                $start = array_search($node, $path, true);
                $found[] = array_slice($path, $start === false ? 0 : $start);
                return;
            }
            if (isset($visited[$node])) return;
            $visiting[$node] = true;
            $path[] = $node;
            foreach ($graph[$node] ?? [] as $next) $walk($next, $path);
            unset($visiting[$node]);
            $visited[$node] = true;
        };
        foreach (array_keys($graph) as $node) $walk($node, []);
        return $found;
    }

    /** @param list<array<string,mixed>|string> $warnings @return list<array<string,mixed>|string> */
    private function uniqueWarnings(array $warnings): array
    {
        $unique = [];
        foreach ($warnings as $warning) {
            $key = is_array($warning) ? json_encode($warning, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string)$warning;
            if ($key !== false) $unique[$key] = $warning;
        }
        return array_values($unique);
    }
}

/** Format-dispatching facade for future preview code. */
final class CurriculumDocumentParser
{
    private CurriculumDocxParser $docx;
    private CurriculumPdfParser $pdf;
    private CurriculumExtractionValidator $validator;

    public function __construct(?CurriculumDocxParser $docx = null, ?CurriculumPdfParser $pdf = null, ?CurriculumExtractionValidator $validator = null)
    {
        $this->docx = $docx ?? new CurriculumDocxParser();
        $this->pdf = $pdf ?? new CurriculumPdfParser();
        $this->validator = $validator ?? new CurriculumExtractionValidator();
    }

    /** @return array<string,mixed> */
    public function parse(string $path): array
    {
        $format = $this->detectFormat($path);
        $result = $format === 'docx' ? $this->docx->parse($path) : $this->pdf->parse($path);
        $result['source_format'] = $format;
        foreach ($result['records'] as &$record) {
            $requirement = $this->validator->classifyRequirement((string)($record['raw_requirement'] ?? ''));
            $record['requirement_type'] = $requirement['type'];
            $record['prerequisite_candidates'] = $requirement['candidates'];
            $record['special_requirements'] = $requirement['special_requirements'];
            $record['review_flags'] = $requirement['review_flags'];
        }
        unset($record);
        $result['validation'] = $this->validator->validate($result);
        return $result;
    }

    public function detectFormat(string $path): string
    {
        if (!is_file($path) || !is_readable($path)) throw new CurriculumDocumentParserException('Document is missing or unreadable.');
        $size = filesize($path);
        if ($size === false || $size <= 0 || $size > 20 * 1024 * 1024) throw new CurriculumDocumentParserException('Document exceeds the permitted size.');
        $handle = fopen($path, 'rb');
        $signature = $handle ? fread($handle, 8) : false;
        if (is_resource($handle)) fclose($handle);
        if (is_string($signature) && str_starts_with($signature, '%PDF-')) return $this->extensionMatches($path, 'pdf') ? 'pdf' : throw new CurriculumDocumentParserException('PDF content does not match the file extension.');
        if (is_string($signature) && str_starts_with($signature, 'PK')) return $this->extensionMatches($path, 'docx') ? 'docx' : throw new CurriculumDocumentParserException('DOCX content does not match the file extension.');
        throw new CurriculumDocumentParserException('Unsupported curriculum document format. Use DOCX or PDF.');
    }

    private function extensionMatches(string $path, string $expected): bool
    {
        return strtolower((string)pathinfo($path, PATHINFO_EXTENSION)) === $expected;
    }
}
