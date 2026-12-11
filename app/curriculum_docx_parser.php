<?php
declare(strict_types=1);

/**
 * Local, read-only DOCX curriculum extraction.
 *
 * This class deliberately returns neutral records and validation findings. It
 * has no database dependency and must not be used as a commit operation.
 */
final class CurriculumDocxParser
{
    private const WORD_NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const MAX_COMPRESSED_BYTES = 10 * 1024 * 1024;
    private const MAX_UNCOMPRESSED_BYTES = 30 * 1024 * 1024;
    private const MAX_XML_BYTES = 8 * 1024 * 1024;
    private const MAX_ENTRIES = 128;

    /** @return array{metadata:array<string,mixed>,records:list<array<string,mixed>>,validation:array<string,mixed>} */
    public function parse(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException('DOCX file is missing or unreadable.');
        }
        $size = filesize($path);
        if ($size === false || $size <= 0 || $size > self::MAX_COMPRESSED_BYTES) {
            throw new InvalidArgumentException('DOCX file exceeds the permitted size.');
        }

        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('PHP ZipArchive is required for local DOCX extraction.');
        }
        if (!class_exists('DOMDocument') || !class_exists('DOMXPath')) {
            throw new RuntimeException('PHP DOMDocument and DOMXPath are required for local DOCX extraction.');
        }

        $zip = new ZipArchive();
        $opened = $zip->open($path);
        if ($opened !== true) {
            throw new InvalidArgumentException('The uploaded file is not a readable DOCX package.');
        }

        try {
            $this->validatePackage($zip);
            $xml = $zip->getFromName('word/document.xml');
            if (!is_string($xml) || $xml === '' || strlen($xml) > self::MAX_XML_BYTES) {
                throw new InvalidArgumentException('DOCX main document XML is missing or too large.');
            }
        } finally {
            $zip->close();
        }

        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_NOCDATA);
            if (!$loaded) {
                throw new InvalidArgumentException('DOCX document XML is malformed.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::WORD_NS);
        $metadata = [
            'program_code' => null,
            'program_name' => null,
            'curriculum_version' => null,
            'document_references' => [],
            'academic_notes' => [],
            'effective_academic_year' => null,
            'source_filename' => basename($path),
            'source_sha256' => hash_file('sha256', $path),
        ];
        $records = [];
        $warnings = [];
        $term = null;
        $tableIndex = 0;

        foreach ($xpath->query('/w:document/w:body/*') ?: [] as $node) {
            if ($node->localName === 'p') {
                $text = $this->nodeText($xpath, $node);
                $this->readMetadata($text, $metadata, true);
                $headingTerm = $this->termFromHeading($text);
                if ($headingTerm !== null) {
                    $term = $headingTerm;
                }
                if ($this->isPolicyNote($text)) {
                    $warnings[] = ['type' => 'policy_note', 'text' => $text];
                }
                continue;
            }
            if ($node->localName !== 'tbl') {
                continue;
            }

            $rowIndex = 0;
            foreach ($xpath->query('./w:tr', $node) ?: [] as $row) {
                $cells = [];
                foreach ($xpath->query('./w:tc', $row) ?: [] as $cell) {
                    $cells[] = $this->nodeText($xpath, $cell);
                }
                $rowText = $this->normalizeText(implode(' ', $cells));
                $this->readMetadata($rowText, $metadata, false);
                if ($this->isPolicyNote($rowText) && !preg_match('/\b(?:CACR|TOPCIT|DICT\s+Diagnostic)\b/i', $rowText)) {
                    $warnings[] = ['type' => 'policy_note', 'text' => $rowText];
                }
                $candidate = $this->extractSubjectRow($cells, $term, $tableIndex, $rowIndex);
                if ($candidate !== null) {
                    $records[] = $candidate;
                }
                $rowIndex++;
            }
            $tableIndex++;
        }

        $primaryReferences = (array)($metadata['_primary_curriculum_references'] ?? []);
        $primaryBoardResolution = null;
        $primaryCmo = null;
        foreach ($primaryReferences as $reference) {
            if ($primaryBoardResolution === null && str_starts_with($reference, 'Board Resolution No.')) $primaryBoardResolution = $reference;
            if ($primaryCmo === null && str_starts_with($reference, 'CMO No.')) $primaryCmo = $reference;
        }
        $versionReferences = array_values(array_filter([$primaryBoardResolution, $primaryCmo]));
        $metadata['curriculum_version'] = $versionReferences ? implode('; ', $versionReferences) : null;
        $metadata['curriculum_version_source'] = $versionReferences ? 'Official references in document introduction' : null;
        unset($metadata['_primary_curriculum_references']);
        $metadata['document_references'] = array_values(array_unique((array)$metadata['document_references']));
        $this->readSummaryTotals($xpath, $metadata, $warnings);
        $validation = $this->validateRecords($records, $metadata, $warnings);
        return ['metadata' => $metadata, 'records' => $records, 'validation' => $validation];
    }

    private function validatePackage(ZipArchive $zip): void
    {
        if ($zip->numFiles < 1 || $zip->numFiles > self::MAX_ENTRIES) {
            throw new InvalidArgumentException('DOCX package contains an unsafe number of entries.');
        }
        $uncompressed = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = is_array($stat) ? (string)($stat['name'] ?? '') : '';
            if ($name === '' || str_starts_with($name, '/') || preg_match('~(^|[/\\\\])\.\.(?:[/\\\\]|$)~', $name)) {
                throw new InvalidArgumentException('DOCX package contains an unsafe path.');
            }
            if (($stat['size'] ?? 0) < 0 || ($stat['size'] ?? 0) > self::MAX_UNCOMPRESSED_BYTES) {
                throw new InvalidArgumentException('DOCX package contains an oversized entry.');
            }
            $uncompressed += (int)($stat['size'] ?? 0);
            if ($uncompressed > self::MAX_UNCOMPRESSED_BYTES) {
                throw new InvalidArgumentException('DOCX package expands beyond the permitted size.');
            }
        }
        if ($zip->locateName('word/document.xml', ZipArchive::FL_NOCASE) === false) {
            throw new InvalidArgumentException('DOCX package has no main document part.');
        }
    }

    private function nodeText(DOMXPath $xpath, DOMNode $node): string
    {
        $parts = [];
        foreach ($xpath->query('.//w:t | .//w:tab | .//w:br | .//w:cr', $node) ?: [] as $part) {
            if ($part->localName === 't') {
                $parts[] = $part->textContent;
            } else {
                $parts[] = ' ';
            }
        }
        return $this->normalizeText(implode('', $parts));
    }

    private function normalizeText(string $value): string
    {
        $value = str_replace(["\xc2\xa0", "\xe2\x80\x93", "\xe2\x80\x94"], [' ', '-', '-'], $value);
        return trim((string)preg_replace('/\s+/u', ' ', $value));
    }

    /** @param array<string,mixed> $metadata */
    private function readMetadata(string $text, array &$metadata, bool $primaryContext): void
    {
        if ($text === 'BSIT') {
            $metadata['program_code'] = 'BSIT';
        } elseif (stripos($text, 'Bachelor of Science in Information Technology') !== false) {
            $metadata['program_name'] = 'Bachelor of Science in Information Technology';
        }
        if (preg_match('/Effective\s+First\s+Semester,?\s*S\.?Y\.?\s*(\d{4})\s*[-\x{2013}]\s*(\d{4})/iu', $text, $m)) {
            $metadata['effective_academic_year'] = $m[1] . '-' . $m[2];
        }
        if (preg_match_all('/Board Resolution No\.?\s*(\d+)\s*,?\s*(?:s\.?\s*)?(?:series of\s*)?(\d{4})/iu', $text, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $reference = 'Board Resolution No. ' . $match[1] . ', s. ' . $match[2];
                $metadata['document_references'][] = $reference;
                if ($primaryContext) $metadata['_primary_curriculum_references'][] = $reference;
            }
        }
        if (preg_match_all('/\bCMO\s+No\.?\s*(\d+)\s*,?\s*(?:s\.?\s*)?(?:series of\s*)?(\d{4})/iu', $text, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $reference = 'CMO No. ' . $match[1] . ', s. ' . $match[2];
                $metadata['document_references'][] = $reference;
                if ($primaryContext) $metadata['_primary_curriculum_references'][] = $reference;
            }
        }
        if (preg_match('/\bCHED\b[^.]{0,180}/iu', $text, $m)) $metadata['document_references'][] = $this->normalizeText($m[0]);
        if (preg_match('/\bTOPCIT\b/i', $text)) $metadata['academic_notes'][] = $text;
        if (preg_match('/\bDICT\s+Diagnostic\s+Exam(?:ination)?\b/i', $text)) $metadata['academic_notes'][] = $text;
    }

    /** @return array{year_level:int,semester:string}|null */
    private function termFromHeading(string $text): ?array
    {
        $upper = strtoupper($text);
        $year = null;
        if (preg_match('/\b(FIRST|SECOND|THIRD|FOURTH)\s+YEAR\b/', $upper, $m)) {
            $year = ['FIRST' => 1, 'SECOND' => 2, 'THIRD' => 3, 'FOURTH' => 4][$m[1]];
        }
        if (str_contains($upper, 'SUMMER') || str_contains($upper, 'THIRD TERM')) {
            return $year === null ? ['year_level' => 3, 'semester' => 'Summer'] : ['year_level' => $year, 'semester' => 'Summer'];
        }
        if ($year !== null && str_contains($upper, 'FIRST SEMESTER')) return ['year_level' => $year, 'semester' => '1st Semester'];
        if ($year !== null && str_contains($upper, 'SECOND SEMESTER')) return ['year_level' => $year, 'semester' => '2nd Semester'];
        return null;
    }

    private function isPolicyNote(string $text): bool
    {
        return stripos($text, 'TOPCIT') !== false || stripos($text, 'DICT Diagnostic') !== false || stripos($text, 'CACR') !== false;
    }

    /** @param list<string> $cells @return array<string,mixed>|null */
    private function extractSubjectRow(array $cells, ?array $term, int $tableIndex, int $rowIndex): ?array
    {
        $codeIndex = null;
        foreach ($cells as $i => $cell) {
            if ($this->isSubjectCode($cell)) {
                $codeIndex = $i;
                break;
            }
        }
        if ($codeIndex === null || $term === null) return null;
        $title = $this->normalizeText($cells[$codeIndex + 1] ?? '');
        $numbers = [];
        $numberIndexes = [];
        for ($i = $codeIndex + 2; $i < count($cells) && count($numbers) < 3; $i++) {
            if ($cells[$i] !== '' && is_numeric($cells[$i])) {
                $numbers[] = (float)$cells[$i];
                $numberIndexes[] = $i;
            }
        }
        if ($title === '' || count($numbers) !== 3) return null;
        $prerequisiteText = $this->normalizeText(implode(' ', array_slice($cells, ($numberIndexes[2] ?? $codeIndex + 4) + 1)));
        $requirement = $this->classifyRequirement($prerequisiteText);
        return [
            'program_code' => 'BSIT',
            'year_level' => $term['year_level'],
            'semester' => $term['semester'],
            'subject_code' => $this->normalizeText($cells[$codeIndex]),
            'subject_title' => $title,
            'lecture_hours' => $numbers[0],
            'laboratory_hours' => $numbers[1],
            'units' => $numbers[2],
            'raw_requirement' => $prerequisiteText,
            'requirement_type' => $requirement['type'],
            'prerequisite_candidates' => $requirement['codes'],
            'special_requirements' => $requirement['special'],
            'review_flags' => $requirement['flags'],
            'source' => ['table' => $tableIndex, 'row' => $rowIndex],
        ];
    }

    private function isSubjectCode(string $value): bool
    {
        return (bool)preg_match('/^[A-Z][A-Z0-9]*(?:\s+[A-Z0-9]+)*\s+\d{2,3}[A-Z]?$/i', trim($value));
    }

    /** @return array{type:string,codes:list<string>,special:list<string>,flags:list<string>} */
    private function classifyRequirement(string $text): array
    {
        if ($text === '') return ['type' => 'blank_review', 'codes' => [], 'special' => [], 'flags' => ['Blank requisite cell requires human review.']];
        $upper = strtoupper($text);
        $special = [];
        if (str_contains($upper, 'CACR')) $special[] = 'CACR';
        if (str_contains($upper, '4TH YEAR STANDING') || str_contains($upper, 'FOURTH YEAR STANDING')) $special[] = 'Fourth Year Standing';
        if ($special) return ['type' => 'special_requirement', 'codes' => [], 'special' => $special, 'flags' => ['Special academic requirement; no prerequisite edge inferred.']];

        $codes = [];
        $ambiguous = false;
        foreach (preg_split('/\s*,\s*/', $text) ?: [] as $part) {
            $part = $this->normalizeText($part);
            if ($this->isSubjectCode($part)) $codes[] = $part;
            else $ambiguous = true;
        }
        if ($ambiguous || !$codes) {
            return ['type' => 'ambiguous_review', 'codes' => $codes, 'special' => [], 'flags' => ['Requisite text is not an unambiguous comma-separated subject-code list.']];
        }
        return ['type' => 'subject_code_candidate', 'codes' => array_values(array_unique($codes)), 'special' => [], 'flags' => ['Subject-code prerequisite candidates require human confirmation.']];
    }

    /** @param array<string,mixed> $metadata @param list<array<string,mixed>> $warnings */
    private function readSummaryTotals(DOMXPath $xpath, array &$metadata, array &$warnings): void
    {
        foreach ($xpath->query('/w:document/w:body/w:tbl//w:tr') ?: [] as $row) {
            $cells = [];
            foreach ($xpath->query('./w:tc', $row) ?: [] as $cell) $cells[] = $this->nodeText($xpath, $cell);
            $rowText = $this->normalizeText(implode(' ', $cells));
            if (preg_match('/TOTAL\s+UNITS\s*[:( ]*([0-9]+(?:\.[0-9]+)?)/i', $rowText, $m)) {
                $metadata['document_total_units'] = (float)$m[1];
            }
        }
    }

    /** @param list<array<string,mixed>> $records @param array<string,mixed> $metadata @param list<array<string,mixed>> $warnings */
    private function validateRecords(array $records, array $metadata, array $warnings): array
    {
        $errors = [];
        $seen = [];
        $units = 0.0;
        foreach ($records as $record) {
            $key = $record['year_level'] . '|' . $record['semester'] . '|' . $record['subject_code'];
            if (isset($seen[$key])) $errors[] = 'Duplicate subject placement: ' . $record['subject_code'];
            $seen[$key] = true;
            $units += (float)$record['units'];
            if ($record['units'] < 0 || $record['lecture_hours'] < 0 || $record['laboratory_hours'] < 0) {
                $errors[] = 'Negative numeric value: ' . $record['subject_code'];
            }
        }
        if ($records === []) $errors[] = 'No curriculum subject rows were extracted.';
        if (isset($metadata['document_total_units']) && abs((float)$metadata['document_total_units'] - $units) > 0.01) {
            $errors[] = 'Extracted units do not match the document summary total.';
        }
        return [
            'errors' => $errors,
            'warnings' => $this->uniqueWarnings($warnings),
            'subject_count' => count($records),
            'unit_total' => $units,
            'blocking' => $errors !== [],
        ];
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
