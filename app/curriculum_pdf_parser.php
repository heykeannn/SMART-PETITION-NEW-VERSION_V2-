<?php
declare(strict_types=1);

final class CurriculumPdfParserException extends RuntimeException
{
    public string $reason;

    public function __construct(string $message, string $reason = 'pdf_error')
    {
        parent::__construct($message);
        $this->reason = $reason;
    }
}

/**
 * Local Poppler-backed extractor for the EVSU Curriculum Checklist layout.
 * It returns neutral records only; it never opens a database connection.
 */
final class CurriculumPdfParser
{
    private const MAX_BYTES = 20 * 1024 * 1024;
    private const MAX_TEXT_BYTES = 12 * 1024 * 1024;
    private const COMMAND_TIMEOUT_SECONDS = 15.0;
    private const POPPLER_TEXT = '/usr/bin/pdftotext';
    private const POPPLER_INFO = '/usr/bin/pdfinfo';

    /** @return array{metadata:array<string,mixed>,records:list<array<string,mixed>>,validation:array<string,mixed>} */
    public function parse(string $path): array
    {
        $this->validateFile($path);
        $info = $this->runCommand([self::POPPLER_INFO, $path], 2 * 1024 * 1024);
        if (preg_match('/^Encrypted:\s+yes/im', $info['stdout'])) {
            throw new CurriculumPdfParserException('Encrypted PDF files are not supported for local extraction.', 'encrypted_pdf');
        }
        $pageCount = 0;
        if (preg_match('/^Pages:\s+(\d+)/im', $info['stdout'], $match)) {
            $pageCount = (int)$match[1];
        }

        $textResult = $this->runCommand([self::POPPLER_TEXT, '-layout', '-nopgbrk', '-enc', 'UTF-8', $path, '-'], self::MAX_TEXT_BYTES);
        $text = $textResult['stdout'];
        $letters = preg_replace('/[^\p{L}]/u', '', $text) ?? '';
        if (trim($text) === '' || strlen($letters) < 20) {
            throw new CurriculumPdfParserException('This PDF has no usable text layer. OCR is required before curriculum extraction.', 'scanned_pdf');
        }

        $metadata = [
            'program_code' => null,
            'program_name' => null,
            'curriculum_version' => null,
            'document_references' => [],
            'academic_notes' => [],
            'effective_academic_year' => null,
            'document_total_units' => null,
            'source_filename' => basename($path),
            'source_sha256' => hash_file('sha256', $path),
            'page_count' => $pageCount,
            'extraction_tool' => 'pdftotext -layout',
        ];
        $records = [];
        $warnings = [];
        $errors = [];
        $term = null;
        $pending = null;
        $lineNumber = 0;
        $page = 1;
        $inElectiveSection = false;
        $headerComplete = false;
        $metadataHeaderLines = [];

        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $lineNumber++;
            if (str_contains($line, "\f")) $page++;
            $line = str_replace("\f", '', $line);
            $trimmed = $this->normalizeText($line);
            if ($trimmed === '') continue;

            if (!$headerComplete && !$inElectiveSection) $metadataHeaderLines[] = $trimmed;
            if (preg_match('/\b(?:Recommended Electives|Approved by virtue)\b/i', $trimmed)) $inElectiveSection = true;
            $this->readMetadata($trimmed, $metadata, false);
            $headingTerm = $this->termFromHeading($trimmed);
            if ($headingTerm !== null) {
                $headerComplete = true;
                $this->finishPending($pending, $errors, $lineNumber);
                $pending = null;
                $term = $headingTerm;
                continue;
            }
            if ($this->isPolicyNote($trimmed)) {
                $warnings[] = ['type' => 'policy_note', 'text' => $trimmed, 'page' => $page];
            }
            if (preg_match('/TOTAL\s+UNITS\s*[: ]+(\d+(?:\.\d+)?)/i', $trimmed, $match)) {
                $metadata['document_total_units'] = (float)$match[1];
                continue;
            }
            if ($this->isIgnoredLine($trimmed)) continue;

            $parsed = $this->parseCourseLine($line, $term, $lineNumber, $page);
            if ($parsed !== null) {
                $this->finishPending($pending, $errors, $lineNumber);
                $pending = null;
                $records[] = $parsed;
                continue;
            }

            $code = $this->findSubjectCode($line);
            if ($code !== null && $term !== null) {
                $this->finishPending($pending, $errors, $lineNumber);
                $pending = [
                    'code' => $code,
                    'title' => $this->titleAfterCode($line, $code),
                    'term' => $term,
                    'line' => $lineNumber,
                    'page' => $page,
                ];
                continue;
            }

            if ($pending !== null) {
                $continuation = $this->parseContinuationLine($line, $pending, $lineNumber, $page);
                if ($continuation !== null) {
                    $records[] = $continuation;
                    $pending = null;
                } elseif (!$this->looksLikeHeader($trimmed)) {
                    $pending['title'] = $this->normalizeText($pending['title'] . ' ' . $trimmed);
                }
            }
        }
        $this->finishPending($pending, $errors, $lineNumber);
        if ($metadataHeaderLines) $this->readMetadata(implode(' ', $metadataHeaderLines), $metadata, true);

        $primaryReferences = (array)($metadata['_primary_curriculum_references'] ?? []);
        $primaryBoardResolution = null;
        $primaryCmo = null;
        foreach ($primaryReferences as $reference) {
            if ($primaryBoardResolution === null && str_starts_with($reference, 'Board Resolution No.')) $primaryBoardResolution = $reference;
            if ($primaryCmo === null && str_starts_with($reference, 'CMO No.')) $primaryCmo = $reference;
        }
        $versionReferences = array_values(array_filter([$primaryBoardResolution, $primaryCmo]));
        $metadata['curriculum_version'] = $versionReferences ? implode('; ', $versionReferences) : null;
        $metadata['curriculum_version_source'] = $versionReferences ? 'Official references before curriculum term tables' : null;
        unset($metadata['_primary_curriculum_references']);
        $metadata['document_references'] = array_values(array_unique((array)$metadata['document_references']));

        return [
            'metadata' => $metadata,
            'records' => $records,
            'validation' => [
                'errors' => $errors,
                'warnings' => $warnings,
                'source_format' => 'pdf',
                'page_count' => $pageCount,
            ],
        ];
    }

    private function validateFile(string $path): void
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new CurriculumPdfParserException('PDF file is missing or unreadable.', 'missing_file');
        }
        $realPath = realpath($path);
        $size = filesize($path);
        if ($realPath === false || $size === false || $size <= 0 || $size > self::MAX_BYTES) {
            throw new CurriculumPdfParserException('PDF file exceeds the permitted size.', 'file_size');
        }
        $handle = fopen($realPath, 'rb');
        $signature = $handle ? fread($handle, 5) : false;
        if (is_resource($handle)) fclose($handle);
        if ($signature !== '%PDF-') {
            throw new CurriculumPdfParserException('The file is not a valid PDF package.', 'file_signature');
        }
        if (!is_executable(self::POPPLER_TEXT) || !is_executable(self::POPPLER_INFO)) {
            throw new CurriculumPdfParserException('Poppler pdftotext and pdfinfo are required for local PDF extraction.', 'missing_poppler');
        }
    }

    /** @param list<string> $command @return array{stdout:string,stderr:string} */
    private function runCommand(array $command, int $maxOutput): array
    {
        $pipes = [];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            throw new CurriculumPdfParserException('The local PDF extraction command could not be started.', 'process_start');
        }
        foreach ($pipes as $pipe) stream_set_blocking($pipe, false);
        $stdout = '';
        $stderr = '';
        $started = microtime(true);
        $timedOut = false;
        while (true) {
            $stdout .= (string)stream_get_contents($pipes[1]);
            $stderr .= (string)stream_get_contents($pipes[2]);
            if (strlen($stdout) + strlen($stderr) > $maxOutput) {
                proc_terminate($process);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($process);
                throw new CurriculumPdfParserException('PDF extraction produced excessive output.', 'output_limit');
            }
            $status = proc_get_status($process);
            if (!$status['running']) break;
            if (microtime(true) - $started > self::COMMAND_TIMEOUT_SECONDS) {
                $timedOut = true;
                proc_terminate($process);
                break;
            }
            usleep(20000);
        }
        $stdout .= (string)stream_get_contents($pipes[1]);
        $stderr .= (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        if ($timedOut) throw new CurriculumPdfParserException('PDF extraction exceeded the execution time limit.', 'timeout');
        if ($exitCode !== 0) {
            throw new CurriculumPdfParserException('Poppler could not read the PDF: ' . $this->safeProcessError($stderr), 'malformed_pdf');
        }
        return ['stdout' => $stdout, 'stderr' => $stderr];
    }

    private function safeProcessError(string $error): string
    {
        $error = $this->normalizeText($error);
        return $error === '' ? 'unsupported or malformed document.' : substr($error, 0, 240);
    }

    /** @param array<string,mixed> $metadata */
    private function readMetadata(string $text, array &$metadata, bool $primaryContext): void
    {
        if (preg_match('/^BSIT(?:\s|$)/i', $text)) $metadata['program_code'] = 'BSIT';
        if (stripos($text, 'Bachelor of Science in Information Technology') !== false) {
            $metadata['program_name'] = 'Bachelor of Science in Information Technology';
        }
        if (preg_match('/Effective\s+First\s+Semester,?\s*S\.?Y\.?\s*(\d{4})\s*[-\x{2013}]\s*(\d{4})/iu', $text, $match)) {
            $metadata['effective_academic_year'] = $match[1] . '-' . $match[2];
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
        if (preg_match('/\bCHED\b[^.]{0,180}/iu', $text, $match)) $metadata['document_references'][] = $this->normalizeText($match[0]);
        if (preg_match('/\b(TOPCIT|DICT\s+Diagnostic\s+Exam(?:ination)?)\b/i', $text)) $metadata['academic_notes'][] = $text;
    }

    /** @return array{year_level:int,semester:string}|null */
    private function termFromHeading(string $text): ?array
    {
        $upper = strtoupper($text);
        $year = null;
        if (preg_match('/\b(FIRST|SECOND|THIRD|FOURTH)\s+YEAR\b/', $upper, $match)) {
            $year = ['FIRST' => 1, 'SECOND' => 2, 'THIRD' => 3, 'FOURTH' => 4][$match[1]];
        }
        if (str_contains($upper, 'SUMMER') || str_contains($upper, 'THIRD TERM')) {
            return ['year_level' => $year ?? 3, 'semester' => 'Summer'];
        }
        if ($year !== null && str_contains($upper, 'FIRST SEMESTER')) return ['year_level' => $year, 'semester' => '1st Semester'];
        if ($year !== null && str_contains($upper, 'SECOND SEMESTER')) return ['year_level' => $year, 'semester' => '2nd Semester'];
        return null;
    }

    private function isPolicyNote(string $text): bool
    {
        return stripos($text, 'TOPCIT') !== false || stripos($text, 'DICT Diagnostic') !== false || stripos($text, 'CACR') !== false;
    }

    private function isIgnoredLine(string $text): bool
    {
        return $this->looksLikeHeader($text)
            || preg_match('/^TOTAL\b/i', $text) === 1
            || preg_match('/^(Name|Home Address|Student No\.|Contact No\.)\s*:/i', $text) === 1
            || preg_match('/\b(?:[a-z]\)\s*)?(General Education|ITE Common Courses|ITE Professional Courses|Professional Electives)\s+\d+(?:\.\d+)?\b/i', $text) === 1;
    }

    private function looksLikeHeader(string $text): bool
    {
        return stripos($text, 'COURSE NO') !== false || stripos($text, 'DESCRIPTIVE TITLE') !== false || stripos($text, 'PRE-REQUISITE') !== false || stripos($text, 'CO-REQUISITE') !== false;
    }

    /** @return array<string,mixed>|null */
    private function parseCourseLine(string $line, ?array $term, int $lineNumber, int $page): ?array
    {
        if ($term === null) return null;
        $columns = array_values(array_filter(array_map([$this, 'normalizeText'], preg_split('/\s{2,}/', trim($line)) ?: []), static fn(string $v): bool => $v !== ''));
        $codeIndex = null;
        foreach ($columns as $index => $column) {
            if ($this->isSubjectCode($column)) {
                $codeIndex = $index;
                break;
            }
        }
        if ($codeIndex === null) return null;
        $numberIndexes = [];
        for ($index = $codeIndex + 1; $index < count($columns) && count($numberIndexes) < 3; $index++) {
            if ($this->isNumber($columns[$index])) $numberIndexes[] = $index;
        }
        if (count($numberIndexes) !== 3) return null;
        $title = $this->normalizeText(implode(' ', array_slice($columns, $codeIndex + 1, $numberIndexes[0] - $codeIndex - 1)));
        if ($title === '') return null;
        $requirement = $this->classifyRequirement($this->normalizeText(implode(' ', array_slice($columns, $numberIndexes[2] + 1))));
        return $this->record($columns[$codeIndex], $title, $columns[$numberIndexes[0]], $columns[$numberIndexes[1]], $columns[$numberIndexes[2]], $requirement, $term, $lineNumber, $page);
    }

    /** @param array<string,mixed> $pending @return array<string,mixed>|null */
    private function parseContinuationLine(string $line, array $pending, int $lineNumber, int $page): ?array
    {
        $columns = array_values(array_filter(array_map([$this, 'normalizeText'], preg_split('/\s{2,}/', trim($line)) ?: []), static fn(string $v): bool => $v !== ''));
        $numberIndexes = [];
        foreach ($columns as $index => $column) {
            if ($this->isNumber($column)) $numberIndexes[] = $index;
        }
        if (count($numberIndexes) < 3) return null;
        $start = count($numberIndexes) - 3;
        $numbers = array_slice($numberIndexes, $start, 3);
        $titleContinuation = $this->normalizeText(implode(' ', array_slice($columns, 0, $numbers[0])));
        $title = $this->normalizeText($pending['title'] . ' ' . $titleContinuation);
        $requirement = $this->classifyRequirement($this->normalizeText(implode(' ', array_slice($columns, $numbers[2] + 1))));
        return $this->record($pending['code'], $title, $columns[$numbers[0]], $columns[$numbers[1]], $columns[$numbers[2]], $requirement, $pending['term'], $pending['line'], $page);
    }

    private function findSubjectCode(string $line): ?string
    {
        if (preg_match('/(?<![A-Z0-9])([A-Z][A-Z0-9]*(?:\s+[A-Z0-9]+)*\s+\d{2,3}[A-Z]?)(?=\s{2,}|\s*$)/i', $line, $match)) return $this->normalizeText($match[1]);
        return null;
    }

    private function titleAfterCode(string $line, string $code): string
    {
        $position = stripos($line, $code);
        return $position === false ? '' : $this->normalizeText(substr($line, $position + strlen($code)));
    }

    private function isSubjectCode(string $value): bool
    {
        return (bool)preg_match('/^[A-Z][A-Z0-9]*(?:\s+[A-Z0-9]+)*\s+\d{2,3}[A-Z]?$/i', trim($value));
    }

    private function isNumber(string $value): bool
    {
        return preg_match('/^\d+(?:\.\d+)?$/', trim($value)) === 1;
    }

    /** @param array{type:string,codes:list<string>,special:list<string>,flags:list<string>} $requirement @return array<string,mixed> */
    private function record(string $code, string $title, string $lecture, string $laboratory, string $units, array $requirement, array $term, int $line, int $page): array
    {
        return [
            'program_code' => 'BSIT',
            'year_level' => $term['year_level'],
            'semester' => $term['semester'],
            'subject_code' => $this->normalizeText($code),
            'subject_title' => $this->normalizeText($title),
            'lecture_hours' => (float)$lecture,
            'laboratory_hours' => (float)$laboratory,
            'units' => (float)$units,
            'raw_requirement' => $requirement['raw'] ?? '',
            'requirement_type' => $requirement['type'],
            'prerequisite_candidates' => $requirement['codes'],
            'special_requirements' => $requirement['special'],
            'review_flags' => $requirement['flags'],
            'source' => ['line' => $line, 'page' => $page],
        ];
    }

    /** @return array{type:string,codes:list<string>,special:list<string>,flags:list<string>,raw:string} */
    private function classifyRequirement(string $text): array
    {
        $text = $this->normalizeText($text);
        if ($text === '') return ['type' => 'blank_review', 'codes' => [], 'special' => [], 'flags' => ['Blank requisite cell requires human review.'], 'raw' => ''];
        $upper = strtoupper($text);
        $special = [];
        if (str_contains($upper, 'CACR')) $special[] = 'CACR';
        if (str_contains($upper, '4TH YEAR STANDING') || str_contains($upper, 'FOURTH YEAR STANDING')) $special[] = 'Fourth Year Standing';
        if ($special) return ['type' => 'special_requirement', 'codes' => [], 'special' => $special, 'flags' => ['Special academic requirement; no prerequisite edge inferred.'], 'raw' => $text];
        $codes = [];
        $ambiguous = false;
        foreach (preg_split('/\s*,\s*/', $text) ?: [] as $part) {
            $part = $this->normalizeText($part);
            if ($this->isSubjectCode($part)) $codes[] = $part;
            else $ambiguous = true;
        }
        if ($ambiguous || !$codes) return ['type' => 'ambiguous_review', 'codes' => $codes, 'special' => [], 'flags' => ['Requisite text is not an unambiguous comma-separated subject-code list.'], 'raw' => $text];
        return ['type' => 'subject_code_candidate', 'codes' => array_values(array_unique($codes)), 'special' => [], 'flags' => ['Subject-code prerequisite candidates require human confirmation.'], 'raw' => $text];
    }

    /** @param array<string,mixed>|null $pending @param list<string> $errors */
    private function finishPending(?array $pending, array &$errors, int $line): void
    {
        if ($pending !== null) $errors[] = 'Unsupported or incomplete subject row near line ' . $line . ': ' . $pending['code'];
    }

    private function normalizeText(string $value): string
    {
        $value = str_replace(["\xc2\xa0", "\xe2\x80\x93", "\xe2\x80\x94"], [' ', '-', '-'], $value);
        return trim((string)preg_replace('/\s+/u', ' ', $value));
    }
}
