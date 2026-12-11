<?php
declare(strict_types=1);

/** A readable record contradicts the registered owner, program, or requested subject. */
class PetitionGradeIdentityConflict extends DomainException {}

/** Internal extraction states: fallback may correct an OCR subject mismatch or unreadable row. */
class PetitionGradeSubjectMismatch extends DomainException {}
class PetitionGradeRowIncomplete extends DomainException {}

function petition_grade_file(array $file): array {
    $path = $file['tmp_name'] ?? '';
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
        throw new DomainException('Choose an academic grade record to upload.');
    }
    $size = filesize($path);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    $extensions = ['application/pdf'=>'pdf', 'image/jpeg'=>'jpg', 'image/png'=>'png'];
    if (!$size || $size > 5242880 || !isset($extensions[$mime])) {
        throw new DomainException('Choose a PDF, JPG or PNG file up to 5 MB.');
    }
    if ($mime !== 'application/pdf') {
        $dimensions = @getimagesize($path);
        if (!$dimensions || $dimensions[0] * $dimensions[1] > 24000000) throw new DomainException('Choose a readable image under 24 megapixels.');
    }
    return [$size, $mime, $extensions[$mime]];
}

// Keep external readers bounded and never interpolate a client-supplied filename.
function petition_record_command(array $command): string {
    $isOcr = basename((string)($command[0] ?? '')) === 'tesseract';
    try {
        $process = @proc_open(array_merge(['/usr/bin/timeout','-k','1','15','/usr/bin/prlimit','--as=805306368','--fsize=16777216','--'], $command),
            [0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['file','/dev/null','w']], $pipes);
    } catch (Throwable) {
        if ($isOcr) error_log('EVSU OCR failure stage=process_start');
        return '';
    }
    if (!$process) {
        if ($isOcr) error_log('EVSU OCR failure stage=process_start');
        return '';
    }
    $text = stream_get_contents($pipes[1], 524289);
    fclose($pipes[1]);
    $exitCode = proc_close($process);
    $tooLarge = is_string($text) && strlen($text) > 524288;
    if ($exitCode !== 0 || !is_string($text) || $tooLarge || ($isOcr && trim($text) === '')) {
        if ($isOcr) {
            $stage = $exitCode === 124 || $exitCode === 137 ? 'timeout_or_resource_limit'
                : ($tooLarge ? 'output_limit' : ($exitCode !== 0 ? 'process_exit' : 'empty_output'));
            error_log('EVSU OCR failure stage=' . $stage . ' exit_code=' . (string)$exitCode);
        }
        return '';
    }
    return $text;
}

/** Cluster TSV words by their visible row; Tesseract may assign table columns different line IDs. */
function petition_tsv_layout(string $tsv): array {
    $byPage = [];
    foreach (explode("\n", $tsv) as $raw) {
        $c = explode("\t", rtrim($raw, "\r"), 12);
        if (count($c) !== 12 || $c[0] !== '5' || trim($c[11]) === '') continue;
        $page = (int)$c[1]; $top = (int)$c[7]; $left = (int)$c[6]; $width = (int)$c[8];
        $height = max(1,(int)$c[9]);
        $byPage[$page][] = ['text'=>$c[11], 'left'=>$left, 'right'=>$left+$width, 'center'=>$left+$width/2,
            'top'=>$top, 'center_y'=>$top+$height/2, 'conf'=>(float)$c[10], 'height'=>$height];
    }
    $lines = [];
    foreach ($byPage as $page=>$words) {
        $heights = array_column($words,'height'); sort($heights);
        $medianHeight = $heights[(int)floor(count($heights)/2)] ?? 10;
        $rowTolerance = max(3,min(18,(int)round($medianHeight*0.55)));
        usort($words,static fn($a,$b)=>[$a['center_y'],$a['left']] <=> [$b['center_y'],$b['left']]);
        $pageRows = [];
        foreach ($words as $word) {
            $last = count($pageRows)-1;
            if ($last >= 0 && abs($word['center_y']-$pageRows[$last]['center_y']) <= $rowTolerance) {
                $pageRows[$last]['words'][] = $word;
                $centers = array_column($pageRows[$last]['words'],'center_y'); sort($centers);
                $pageRows[$last]['center_y'] = $centers[(int)floor(count($centers)/2)];
                $pageRows[$last]['top'] = min($pageRows[$last]['top'],$word['top']);
            } else {
                $pageRows[] = ['page'=>(int)$page,'top'=>$word['top'],'center_y'=>$word['center_y'],'words'=>[$word]];
            }
        }
        foreach ($pageRows as $line) {
            usort($line['words'],static fn($a,$b)=>$a['left'] <=> $b['left']);
            $line['text'] = implode(' ',array_column($line['words'],'text'));
            $line['confidence'] = array_sum(array_column($line['words'],'conf')) / max(1,count($line['words']));
            $lines[] = $line;
        }
    }
    usort($lines,static fn($a,$b)=>[$a['page'],$a['top']] <=> [$b['page'],$b['top']]);
    return $lines;
}

function petition_grade_normalize_code(string $code): string {
    $code = preg_replace('/\(\s*\*+\s*\)|\*+$/u', '', trim($code)) ?? trim($code);
    return strtoupper(preg_replace('/[^A-Z0-9]/i', '', $code) ?? '');
}

function petition_grade_normalize_text(string $text): string {
    $text = mb_strtolower($text, 'UTF-8');
    $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? '';
    return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
}

/** Call the loopback-only PaddleOCR service. Failure remains eligible for the configured local fallback. */
function petition_paddle_ocr(string $path): array {
    $endpoint = rtrim(env('PETITION_OCR_URL', 'http://127.0.0.1:8001'), '/') . '/ocr';
    $token = env('PETITION_OCR_TOKEN');
    $endpointParts = parse_url($endpoint);
    if (!function_exists('curl_init') || $token === '' || ($endpointParts['scheme'] ?? '') !== 'http'
        || ($endpointParts['host'] ?? '') !== '127.0.0.1' || (int)($endpointParts['port'] ?? 80) !== 8001) {
        throw new DomainException('Local PaddleOCR is not configured.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    $curl = curl_init($endpoint);
    if ($curl === false) throw new DomainException('Local PaddleOCR could not be initialized.');
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => ['file' => new CURLFile($path, (string)$mime, 'evidence.' . ($mime === 'image/png' ? 'png' : 'jpg'))],
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Accept: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_TIMEOUT => max(30, (int)env('PETITION_OCR_HTTP_TIMEOUT', '150')),
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_MAXFILESIZE => 1048576,
    ]);
    $body = curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $error = curl_error($curl);
    curl_close($curl);
    if (!is_string($body) || $status !== 200 || strlen($body) > 1048576) {
        error_log('EVSU PaddleOCR request failed status=' . $status . ' error=' . ($error !== '' ? 'transport' : 'service'));
        throw new DomainException('Local PaddleOCR is unavailable or could not read the image.');
    }
    $payload = json_decode($body, true);
    if (!is_array($payload) || !is_array($payload['rows'] ?? null)) {
        throw new DomainException('Local PaddleOCR returned an invalid response.');
    }
    return $payload;
}

function petition_grade_value(string $value): string {
    $value = strtoupper(str_replace(',', '.', trim($value)));
    return preg_match('/^(?:\d{1,3}(?:\.\d{1,2})?|INC|DRP|PASS(?:ED)?|FAIL(?:ED)?)$/D', $value) ? $value : '';
}

/** Preliminary screening only; an authorized academic reviewer remains responsible for the final outcome. */
function petition_grade_preliminary_result(string $grade, string $purpose): array {
    $grade = strtoupper(str_replace(',', '.', trim($grade)));
    if ($purpose === 'target') {
        if (is_numeric($grade) && (float)$grade === 5.0) return ['state'=>'failed_target','message'=>'A detected grade of 5.0 is a preliminary reason to apply. The Department Head will verify the original record.'];
        if (in_array($grade, ['INC','INCOMPLETE'], true)) return ['state'=>'blocked_incomplete','message'=>'INC is incomplete and cannot be submitted through the failed-subject petition route.'];
        if (is_numeric($grade) && (float)$grade >= 1.0 && (float)$grade <= 3.0) return ['state'=>'blocked_passing','message'=>'The detected passing grade does not establish a failed-subject petition reason.'];
        return ['state'=>'unresolved','message'=>'The detected grade does not establish a failed-subject petition reason. Contact the academic office for an authorized resolution.'];
    }
    if ($purpose !== 'prerequisite') return ['state'=>'unresolved','message'=>'The academic result could not be interpreted.'];
    if (is_numeric($grade) && (float)$grade >= 1.0 && (float)$grade <= 3.0) return ['state'=>'passed','message'=>'Preliminary passing result. The Department Head must verify the original record.'];
    if (is_numeric($grade) && (float)$grade === 5.0) return ['state'=>'failed','message'=>'A grade of 5.0 does not satisfy this prerequisite.'];
    if (in_array($grade, ['INC','INCOMPLETE'], true)) return ['state'=>'incomplete','message'=>'INC does not satisfy this prerequisite.'];
    return ['state'=>'unresolved','message'=>'This grade needs authorized interpretation before it can satisfy the prerequisite.'];
}

/** Do not reject a possibly cropped title as a known different historical identity. */
function petition_grade_title_conflicts(string $title, string $target): bool {
    return $title !== '' && $title !== $target && !str_contains($target, $title);
}

/** Name, program, and photograph are consistency signals only, never verification. */
function petition_grade_consistency(string $text, array $student): array {
    $identity = petition_grade_identity($text, $student);
    if ($identity['state'] === 'mismatch') {
        throw new PetitionGradeIdentityConflict('The visible portal account name does not match your registered profile. Upload your own official record or contact the academic office.');
    }
    $programCode = trim((string)($student['program_code'] ?? ''));
    $programFound = $programCode !== '' && preg_match('/(?<![\p{L}\p{N}])'.preg_quote($programCode, '/').'(?![\p{L}\p{N}])/iu', $text) === 1;
    if ($programCode !== '' && !$programFound && preg_match('/\b(?:BSIT|BSCS|BSHM|BSED|BEED|BSBA|BSA)\b/iu', $text)) {
        throw new PetitionGradeIdentityConflict('The academic program shown in the record differs from your registered program. Contact the academic office if the portal display is abbreviated.');
    }
    return ['identity'=>$identity['label'], 'identity_state'=>$identity['state'],
        'account_name'=>$identity['detected'] !== '' ? $identity['detected'] : 'Not detected',
        'program'=>$programFound ? $programCode : 'Not detected — authorized review required',
        'portal'=>preg_match('/\bEVSU\b|student\s+portal/i', $text) ? 'EVSU portal interface detected' : 'Portal header not detected — authorized review required',
        'check_allowed'=>true];
}

function petition_grade_attempt(array $row): array {
    return $row + ['term'=>trim($row['semester'].' '.$row['year']), 'outcome'=>petition_grade_outcome($row['grade'])];
}

function petition_grade_attempt_summary(array $attempts): array {
    $chosen = count($attempts) === 1 ? $attempts[0] : null;
    $confidence = array_values(array_filter(array_column($attempts, 'confidence'), 'is_numeric'));
    return ['grade'=>$chosen['grade'] ?? 'Multiple attempts — authorized review required',
        'completion_grade'=>$chosen['completion_grade'] ?? '',
        'outcome'=>$chosen['outcome'] ?? 'Awaiting academic interpretation',
        'term'=>$chosen['term'] ?? 'Historical term not identified', 'year'=>$chosen['year'] ?? '',
        'semester'=>$chosen['semester'] ?? '', 'section'=>$chosen['section'] ?? '',
        'confidence'=>$confidence ? round(array_sum($confidence) / count($confidence), 1) : null,
        'attempts'=>$attempts, 'ambiguous'=>!$chosen || $chosen['year'] === '' || $chosen['semester'] === '',
        'profile_picture'=>'Visual review required', 'review'=>'Pending authorized academic review', 'review_required'=>true];
}

function petition_grade_no_subject(bool $codeSeen, bool $titleConflict, bool $otherReadable): never {
    if ($titleConflict) {
        throw new PetitionGradeSubjectMismatch('The readable record shows the requested code with a different subject title. Upload a record with the exact prerequisite code and title.');
    }
    if (!$codeSeen && $otherReadable) {
        throw new PetitionGradeSubjectMismatch('The readable grades do not include the requested prerequisite code. Upload a record showing the exact prerequisite.');
    }
    $message = 'The exact selected subject was not found with a complete description and readable grade.';
    if ($codeSeen) throw new PetitionGradeRowIncomplete($message);
    throw new DomainException($message);
}

/** Paddle returns positioned rows; only prerequisite matching requires exact normalized titles. */
function petition_record_match_paddle(array $payload, array $subject, array $student = [], bool $prerequisite = false): array {
    $signals = petition_grade_consistency((string)($payload['text'] ?? ''), $student);
    $targetCode = petition_grade_normalize_code((string)$subject['subject_code']);
    $targetTitle = petition_grade_normalize_text((string)$subject['subject_name']);
    $rows = $matches = [];
    $codeSeen = $titleConflict = $otherReadable = $exactSeen = false;
    foreach ($payload['rows'] ?? [] as $row) {
        if (!is_array($row)) continue;
        $description = (string)($row['subject_description'] ?? '');
        $code = (string)($row['subject_code'] ?? '');
        $grade = strtoupper(str_replace(',', '.', trim((string)($row['grade'] ?? ''))));
        $validGrade = petition_grade_value($grade) !== '';
        $title = petition_grade_normalize_text($description);
        similar_text($targetTitle, $title, $similarity);
        $matchesTitle = $title !== '' && ($prerequisite ? $title === $targetTitle : ($similarity >= 90 || str_contains($title, $targetTitle)));
        $unambiguous = $validGrade && ($row['review_status'] ?? '') !== 'incomplete_or_ambiguous';
        $normalized = ['year'=>(string)($row['academic_year'] ?? ''), 'semester'=>(string)($row['semester'] ?? ''),
            'grade'=>$grade, 'completion_grade'=>(string)($row['completion_grade'] ?? ''), 'code'=>$code,
            'section'=>(string)($row['section'] ?? ''), 'title'=>$description,
            'confidence'=>is_numeric($row['confidence'] ?? null) ? round((float)$row['confidence'], 1) : null,
            'review_status'=>($prerequisite ? $unambiguous : $validGrade) && $matchesTitle ? 'pending_authorized_review' : 'incomplete_or_ambiguous'];
        $rows[] = $normalized;
        if (petition_grade_normalize_code($code) !== $targetCode) {
            $otherReadable = $otherReadable || ($unambiguous && $title !== '' && preg_match('/(?=.*\p{L})(?=.*\d)/u', $code));
            continue;
        }
        $codeSeen = true;
        if (!$matchesTitle) {
            $titleConflict = $titleConflict || ($unambiguous && petition_grade_title_conflicts($title, $targetTitle));
            continue;
        }
        $exactSeen = true;
        if (!$prerequisite || $unambiguous) {
            $attempt = petition_grade_attempt($normalized);
            unset($attempt['review_status']);
            $matches[] = $attempt;
        }
    }
    if (!$matches) petition_grade_no_subject($codeSeen, $prerequisite && !$exactSeen && $titleConflict, $prerequisite && $otherReadable);
    if (!$prerequisite && (count($matches) !== 1 || $matches[0]['grade'] === '')) {
        throw new DomainException('The selected subject row is ambiguous or its grade is incomplete.');
    }
    return ['code'=>$subject['subject_code'], 'title'=>$subject['subject_name'], 'match'=>'Exact subject code and description',
        'detected_rows'=>$rows, 'ocr_engine'=>'PaddleOCR PP-OCRv5 Mobile'] + $signals + petition_grade_attempt_summary($matches);
}

function petition_grade_outcome(string $grade): string {
    $policy = json_decode(env('PETITION_GRADE_OUTCOMES','{}'), true);
    $outcome = match (strtoupper($grade)) {
        'INC'=>'Incomplete', 'DRP'=>'Dropped', 'PASS','PASSED'=>'Passed', 'FAIL','FAILED'=>'Failed',
        default=>is_array($policy) ? ($policy[$grade] ?? null) : null,
    };
    return in_array($outcome,['Passed','Failed','Incomplete','Dropped'],true) ? $outcome : 'Awaiting academic interpretation';
}

function petition_grade_term_context(string $text, array $previous, bool $explicit = false): array {
    $year = preg_match('/\b(20\d{2})\s*[-–\/]\s*(20\d{2})\b/u', $text, $ym) ? $ym[1].'-'.$ym[2] : '';
    $semesterPattern = $explicit
        ? '/\b(?:(first|second|third|1st|2nd|3rd)\s*(?:semester|term)\b|(summer|midyear)\s*(?:semester|term|class)?\b)/i'
        : '/\b(first|second|third|1st|2nd|3rd|summer|midyear)\s*(?:semester|term|class)?\b/i';
    $semester = '';
    if (preg_match($semesterPattern, $text, $sm)) $semester = strtolower(($sm[1] ?? '') ?: $sm[2]);
    elseif (preg_match('/\bsem(?:ester)?\s*[:.]?\s*([123])\b/i', $text, $sm)) $semester = $sm[1];
    $semester = match($semester) {'first','1st','1'=>'First Semester','second','2nd','2'=>'Second Semester',
        'third','3rd','3'=>'Third Semester','summer','midyear'=>'Summer',default=>''};
    return ['semester'=>$semester !== '' ? $semester : ($year !== '' && $previous['year'] !== '' && $year !== $previous['year'] ? '' : $previous['semester']),
        'year'=>$year !== '' ? $year : ($semester !== '' && $semester !== $previous['semester'] ? '' : $previous['year'])];
}

/** Positional EVSU table parser. A row is usable only when all cells map to the detected columns. */
function petition_record_match_tsv(string $tsv, array $subject, array $student = [], bool $prerequisite = false): array {
    $lines = petition_tsv_layout($tsv);
    if (!$lines) throw new DomainException('No readable text was found. Upload a clear full-screen or scrolling screenshot of the portal grade page.');
    $signals = petition_grade_consistency(implode("\n", array_column($lines,'text')), $student);
    $tableHeaders = [];
    foreach ($lines as $i=>$line) {
        $found = [];
        foreach ($line['words'] as $word) {
            $token = strtolower(preg_replace('/[^a-z.]/i','',$word['text']) ?? '');
            if (in_array($token,['grade','comp.','comp','code','sec.','sec','description'],true)) $found[$token] = $word['center'];
        }
        if (isset($found['grade'],$found['code'],$found['description']) && $found['grade'] < $found['code'] && $found['code'] < $found['description']) {
            $tableHeaders[] = ['grade'=>$found['grade'],'completion'=>$found['comp.'] ?? $found['comp'] ?? null,'code'=>$found['code'],'description'=>$found['description'],
                'section'=>$found['sec.'] ?? $found['sec'] ?? null,'line'=>$i,'page'=>$line['page'],'top'=>$line['top']];
        }
    }
    if (!$tableHeaders) {
        throw new DomainException('The grade table columns could not be identified. Enable Desktop site or capture a wider screenshot with the complete table visible.');
    }
    $targetCode = petition_grade_normalize_code((string)$subject['subject_code']);
    $targetTitle = petition_grade_normalize_text((string)$subject['subject_name']);
    $matches = []; $detectedRows=[];
    $codeSeen = $exactSeen = $titleConflict = $otherReadable = false;
    $context = ['semester'=>'','year'=>'']; $page = null;
    foreach ($lines as $idx=>$line) {
        if ($line['page'] !== $page) {
            $context = ['semester'=>'','year'=>''];
            $page = $line['page'];
        }
        $header = null;
        foreach ($tableHeaders as $candidateHeader) {
            if ($candidateHeader['page']!==$line['page']) continue;
            if ($candidateHeader['top'] < $line['top']) $header=$candidateHeader;
            elseif ($header===null) $header=$candidateHeader; // first visible table is cropped above its header
        }
        if (!$header) continue;
        $gradeCodeMid = ($header['grade']+$header['code'])/2;
        $gradeCompletionMid = $header['completion'] !== null ? ($header['grade']+$header['completion'])/2 : $gradeCodeMid;
        $completionCodeMid = $header['completion'] !== null ? ($header['completion']+$header['code'])/2 : $gradeCodeMid;
        $codeDescMid = ($header['code']+$header['description'])/2;
        $codeSectionMid = $header['section'] !== null ? ($header['code']+$header['section'])/2 : $codeDescMid;
        $sectionDescriptionMid = $header['section'] !== null ? ($header['section']+$header['description'])/2 : $codeDescMid;
        $gradeWords=[]; $completionWords=[]; $codeWords=[]; $sectionWords=[]; $descriptionWords=[];
        foreach ($line['words'] as $word) {
            if ($word['center'] < $gradeCompletionMid) $gradeWords[]=$word;
            elseif ($header['completion'] !== null && $word['center'] < $completionCodeMid) $completionWords[]=$word;
            elseif ($word['center'] < $codeSectionMid) $codeWords[]=$word;
            elseif ($word['center'] < $sectionDescriptionMid && $header['section'] !== null) $sectionWords[]=$word;
            else $descriptionWords[]=$word;
        }
        $codeText = implode(' ',array_column($codeWords,'text'));
        // Some OCR engines include the portal's trailing asterisk in the code cell.
        $normalizedCode = petition_grade_normalize_code($codeText);
        $gradeTokens=[];
        foreach ($gradeWords as $word) if (preg_match('/^(\d{1,3}(?:[.,]\d{1,2})?|INC|DRP|PASS(?:ED)?|FAIL(?:ED)?)$/iu',trim($word['text']),$gm)) {
            $gradeTokens[]=['value'=>strtoupper(str_replace(',','.',$gm[1])),'conf'=>$word['conf']];
        }
        $uniqueGradeTokens=array_values(array_unique(array_column($gradeTokens,'value')));
        if (!$prerequisite && count($uniqueGradeTokens)>1) {
            usort($gradeTokens,static fn($a,$b)=>$b['conf'] <=> $a['conf']);
            if (count($gradeTokens)>1 && $gradeTokens[0]['value']!==$gradeTokens[1]['value'] && $gradeTokens[0]['conf']-$gradeTokens[1]['conf']>=20) {
                $uniqueGradeTokens=[$gradeTokens[0]['value']];
            }
        }
        $description = trim(implode(' ',array_column($descriptionWords,'text')));
        $grade = count($uniqueGradeTokens) === 1 ? $uniqueGradeTokens[0] : '';
        $candidate = $normalizedCode === $targetCode;
        $looksLikeCode = preg_match('/(?=.*[A-Z])(?=.*\d)/i', $codeText) && !preg_match('/(?:AY)?20\d{6}/i', $normalizedCode);
        $isTermBanner = !$candidate && $grade === '' && preg_match('/^\s*(?:course|academic\s+year|AY|sem(?:ester)?)\s*[:.]/i', $line['text']);
        if (!$prerequisite || (!$candidate && !$looksLikeCode) || $isTermBanner) {
            $context = petition_grade_term_context($line['text'], $context, $prerequisite);
        }
        $confidence = round(array_sum(array_column($line['words'],'conf')) / count($line['words']), 1);
        if ($candidate && !$prerequisite && $grade === '') {
            throw new DomainException('The selected subject code was found, but its grade is not readable in the Grade column. Upload a clearer screenshot.');
        }
        $normalizedDescription = petition_grade_normalize_text($description);
        // A title can wrap only into the next nearby description-only line(s), not into another row.
        // In strict mode read the full continuation even if the first line already equals the target.
        if ($candidate && ($prerequisite || !str_contains($normalizedDescription,$targetTitle))) {
            $lineHeight = max(18,(int)max(array_column($line['words'],'height')));
            for ($next=$idx+1; $next<count($lines); $next++) {
                $continuation=$lines[$next];
                if ($continuation['page']!==$line['page'] || $continuation['top']-$line['top']>$lineHeight*2) break;
                $nextHeader=false;
                foreach ($tableHeaders as $h) if ($h['line'] === $next) $nextHeader=true;
                if ($nextHeader) break;
                $outsideDescription=false; $nextDescription=[];
                foreach ($continuation['words'] as $word) {
                    if ($word['center'] >= $sectionDescriptionMid) $nextDescription[]=$word['text'];
                    elseif ($prerequisite || ($word['center'] >= $gradeCodeMid && $word['center'] < $codeSectionMid)) $outsideDescription=true;
                }
                if ($outsideDescription) break;
                if ($nextDescription) $description = trim($description.' '.implode(' ',$nextDescription));
                $normalizedDescription=petition_grade_normalize_text($description);
                if (!$prerequisite && str_contains($normalizedDescription,$targetTitle)) break;
            }
        }
        $completionTokens = array_values(array_unique(array_filter(array_map('petition_grade_value', array_column($completionWords,'text')), static fn($v)=>$v !== '')));
        $row = ['code'=>trim($codeText), 'title'=>$description, 'grade'=>$grade,
            'completion_grade'=>count($completionTokens) === 1 ? $completionTokens[0] : '',
            'section'=>trim(implode(' ',array_column($sectionWords,'text'))),
            'year'=>$context['year'], 'semester'=>$context['semester'], 'confidence'=>$confidence];
        $isTermMetadata = preg_match('/\b(?:course|AY|sem(?:ester)?)\b/i',$line['text']) === 1;
        if ($looksLikeCode && (!$isTermMetadata || ($prerequisite && $grade !== ''))) {
            $detectedRows[] = $row + ['review_status'=>$grade === '' || $normalizedDescription === '' ? 'incomplete_or_ambiguous' : 'pending_authorized_review'];
            if (!$candidate && $grade !== '' && $normalizedDescription !== '') $otherReadable = true;
        }
        if (!$candidate) continue;
        $codeSeen = true;
        similar_text($targetTitle,$normalizedDescription,$titleSimilarity);
        $matchesTitle = $prerequisite ? $normalizedDescription === $targetTitle
            : (str_contains($normalizedDescription,$targetTitle) || $titleSimilarity >= 90.0);
        if (!$matchesTitle) {
            if (!$prerequisite) throw new DomainException('The selected subject code was found but its description is incomplete or conflicts with the subject. Enable Desktop site and capture the full row.');
            $titleConflict = $titleConflict || ($grade !== '' && petition_grade_title_conflicts($normalizedDescription, $targetTitle));
            continue;
        }
        $exactSeen = true;
        if ($grade === '') continue;
        $row['confidence'] = round($confidence * min(1,$titleSimilarity/100), 1);
        if (!$prerequisite) { $row['code'] = $subject['subject_code']; $row['title'] = $subject['subject_name']; }
        $matches[] = petition_grade_attempt($row);
    }
    if (!$matches) petition_grade_no_subject($codeSeen, $prerequisite && !$exactSeen && $titleConflict, $prerequisite && $otherReadable);
    $result = petition_grade_attempt_summary($matches);
    if (!$prerequisite) $result['ambiguous'] = count($matches) !== 1 || $matches[0]['term'] === '';
    return ['code'=>$subject['subject_code'], 'title'=>$subject['subject_name'], 'match'=>'Exact subject code and description',
        'detected_rows'=>$detectedRows] + $signals + $result;
}

function petition_grade_identity(string $text, array $student): array {
    $expected = array_values(array_filter(array_map('petition_grade_normalize_text', [(string)($student['first_name'] ?? ''),
        (string)($student['middle_name'] ?? ''), (string)($student['last_name'] ?? '')])));
    $lines = preg_split('/\R/u',$text) ?: [];
    $best = 0; $detected = ''; $afterPortal = false;
    if (!$expected) return ['state'=>'not_detected','label'=>'Account name not detected','detected'=>''];
    foreach ($lines as $raw) {
        $line = trim($raw);
        if ($line === '') continue;
        $labelled = preg_match('/^(?:student(?:\s+full)?\s+name|account\s+name|name)\s*:\s*(.+)$/iu', $line, $name) === 1;
        $candidate = $labelled ? trim($name[1]) : $line;
        $n = ' '.petition_grade_normalize_text($candidate).' ';
        $hits = 0;
        foreach ($expected as $part) if (str_contains($n,' '.$part.' ')) $hits++;
        if ($hits > $best) { $best=$hits; $detected=$candidate; }
        $looksLikeName = preg_match('/^[\p{L}][\p{L}\x{2019}\x{27}.,-]*(?:\s+[\p{L}][\p{L}\x{2019}\x{27}.,-]*){1,4}$/u', $candidate)
            && !preg_match('/\b(?:evsu|portal|grade|grades|student|program|course|semester|term|first|second|third|summer|midyear|comp|code|description|section|OC|BSIT|BSCS|BSHM|BSED|BEED|BSBA|BSA)\b/i', $candidate);
        // Only an explicit owner field, or an apparent name immediately under the portal header,
        // is a contradiction. Arbitrary OCR fragments (e.g. a wrapped course title) are not names.
        if ($looksLikeName && ($labelled || $afterPortal) && $hits === 0) {
            return ['state'=>'mismatch','label'=>'Name mismatch','detected'=>$candidate];
        }
        $afterPortal = preg_match('/^(?:EVSU\b.*|student\s+portal)$/i', $line) === 1;
    }
    if ($best === 0) return ['state'=>'not_detected','label'=>'Account name not detected','detected'=>''];
    if ($best === count($expected)) return ['state'=>'matched','label'=>'Full name matched','detected'=>$detected];
    return ['state'=>'partial','label'=>'Partial name matched — academic review required','detected'=>$detected];
}

/** Upscale small portal text, grayscale and strengthen contrast on an isolated temporary copy. */
function petition_prepare_ocr_image(string $path): ?string {
    if (!extension_loaded('gd') || !function_exists('imagecreatefromstring')) return null;
    $bytes = @file_get_contents($path);
    $source = is_string($bytes) ? @imagecreatefromstring($bytes) : false;
    if (!$source) return null;
    $width=imagesx($source); $height=imagesy($source);
    if ($width<1 || $height<1) { imagedestroy($source); return null; }
    // EVSU grade tables use small portal text. Scale as far as the bounded
    // 40 MP working-image budget permits (normally 3x or 4x for screenshots).
    $scale = 1;
    foreach ([4,3,2] as $candidateScale) {
        if ($width*$height*$candidateScale*$candidateScale <= 40000000) { $scale=$candidateScale; break; }
    }
    $prepared = imagecreatetruecolor($width*$scale,$height*$scale);
    imagecopyresampled($prepared,$source,0,0,0,0,$width*$scale,$height*$scale,$width,$height);
    imagefilter($prepared,IMG_FILTER_GRAYSCALE);
    imagefilter($prepared,IMG_FILTER_CONTRAST,-18);
    imagedestroy($source);
    $dir=sys_get_temp_dir().'/petition-ocr-'.bin2hex(random_bytes(16));
    if (!mkdir($dir,0700)) { imagedestroy($prepared); return null; }
    $output=$dir.'/prepared.png';
    if (!imagepng($prepared,$output,6)) { imagedestroy($prepared); rmdir($dir); return null; }
    imagedestroy($prepared);
    return $output;
}

function petition_image_tsv(string $path): string {
    $binary = (string)env('PETITION_TESSERACT','/usr/bin/tesseract');
    if (!is_executable($binary)) throw new DomainException('Server OCR is unavailable. Your file has not been verified; contact the academic office or try again later.');
    $prepared=petition_prepare_ocr_image($path);
    $ocrPath=$prepared ?: $path;
    try {
        // PSM 6 preserves the repeated five-column portal rows better than
        // sparse-text mode; row geometry is reconstructed from the TSV below.
        $tsv = petition_record_command([$binary,$ocrPath,'stdout','--psm','6','tsv']);
        if ($tsv === '') throw new DomainException('The screenshot could not be read. Upload a clearer full-screen image with the complete grade table.');
        return $tsv;
    } finally {
        if ($prepared && is_file($prepared)) { $dir=dirname($prepared); unlink($prepared); rmdir($dir); }
    }
}

/** Keep PDF page counting and text extraction subject to the existing process limits. */
function petition_pdf_page_count(string $path): int {
    $info = petition_record_command(['/usr/bin/pdfinfo',$path]);
    if (!preg_match('/^Pages:\s+(\d+)/m',$info,$pages) || (int)$pages[1] < 1 || (int)$pages[1] > 3) {
        throw new DomainException('Upload up to three pages containing the subject and grade.');
    }
    return (int)$pages[1];
}

function petition_pdf_native_text(string $path): string {
    petition_pdf_page_count($path);
    return petition_record_command(['/usr/bin/pdftotext','-layout',$path,'-']);
}

/** Run the configured engines on one image; true identity conflicts are never fallback candidates. */
function petition_grade_read_image(string $path, array $subject, array $student, bool $prerequisite, bool $pdfPage = false): array {
    $usePaddle = $prerequisite || env('PETITION_OCR_ENGINE', 'tesseract') === 'paddle';
    $primaryMismatch = null;
    if ($usePaddle) {
        try {
            return petition_record_match_paddle(petition_paddle_ocr($path), $subject, $student, $prerequisite);
        } catch (PetitionGradeIdentityConflict $conflict) {
            throw $conflict;
        } catch (DomainException $error) {
            if (env('PETITION_OCR_FALLBACK', '1') !== '1') throw $error;
            if ($error instanceof PetitionGradeSubjectMismatch) $primaryMismatch = $error;
        }
    }
    try {
        $tsv = petition_image_tsv($path);
        try {
            $record = petition_record_match_tsv($tsv, $subject, $student, $prerequisite);
        } catch (PetitionGradeIdentityConflict | PetitionGradeSubjectMismatch | PetitionGradeRowIncomplete $error) {
            throw $error;
        } catch (DomainException $error) {
            if (!$pdfPage) throw $error;
            $record = petition_record_match_native(implode("\n", array_column(petition_tsv_layout($tsv), 'text')), $subject, $student, $prerequisite);
        }
        $record['ocr_engine'] = $usePaddle ? 'Tesseract fallback' : 'Tesseract';
        return $record;
    } catch (PetitionGradeIdentityConflict | PetitionGradeSubjectMismatch | PetitionGradeRowIncomplete $error) {
        throw $error;
    } catch (DomainException $error) {
        throw $primaryMismatch ?? $error;
    }
}

/** Search every accepted page. Use the native text first, and render pages that need OCR. */
function petition_grade_read_pdf(string $path, array $subject, array $student, bool $prerequisite): array {
    $pageCount = petition_pdf_page_count($path);
    $textPages = explode("\f", petition_record_command(['/usr/bin/pdftotext','-layout',$path,'-']));
    $records = [];
    $attempts = $detectedRows = [];
    $dir = null;
    $mismatch = $incomplete = $lastError = null;
    try {
        for ($page = 1; $page <= $pageCount; $page++) {
            $text = $textPages[$page - 1] ?? '';
            $record = null;
            $nativeError = null;
            if (preg_match('/\S/u', $text)) {
                try {
                    if ($prerequisite) {
                        $record = petition_record_match_native($text, $subject, $student, true);
                    } else {
                        $signals = petition_grade_consistency($text, $student);
                        $record = petition_record_match($text, $subject) + $signals;
                    }
                    $record['ocr_engine'] = 'PDF text';
                } catch (PetitionGradeIdentityConflict $conflict) {
                    throw $conflict;
                } catch (DomainException $error) {
                    $nativeError = $error;
                }
            }
            if ($record === null) {
                $prefix = null;
                try {
                    if ($dir === null) {
                        $dir = sys_get_temp_dir().'/petition-grade-'.bin2hex(random_bytes(16));
                        if (!@mkdir($dir, 0700)) throw new DomainException('The record could not be prepared for local OCR.');
                    }
                    $prefix = $dir.'/page';
                    petition_record_command(['/usr/bin/pdftoppm','-f',(string)$page,'-l',(string)$page,'-singlefile','-scale-to','3000','-png',$path,$prefix]);
                    $image = $prefix.'.png';
                    if (!is_file($image) || !filesize($image)) throw new DomainException('A PDF page could not be rendered.');
                    $record = petition_grade_read_image($image, $subject, $student, $prerequisite, true);
                } catch (PetitionGradeIdentityConflict $conflict) {
                    throw $conflict;
                } catch (DomainException $error) {
                    foreach ([$error, $nativeError] as $failure) {
                        if ($failure instanceof PetitionGradeRowIncomplete) $incomplete = $failure;
                        if ($failure instanceof PetitionGradeSubjectMismatch) $mismatch = $failure;
                    }
                    $lastError = $error;
                    continue;
                } finally {
                    if ($prefix !== null && is_file($prefix.'.png')) unlink($prefix.'.png');
                }
            }
            $records[] = $record;
            foreach ($record['attempts'] as $attempt) $attempts[] = $attempt + ['page'=>$page];
            foreach ($record['detected_rows'] ?? [] as $row) $detectedRows[] = $row + ['page'=>$page];
        }
    } finally {
        if ($dir !== null && is_dir($dir)) rmdir($dir);
    }
    if (!$records) throw $incomplete ?? $mismatch ?? $lastError ?? new DomainException('No readable subject row was found in the PDF.');
    if (!$prerequisite && count($records) !== 1) throw new DomainException('The selected subject row is ambiguous or its grade is incomplete.');
    if (!$prerequisite) return $records[0];
    $engines = implode(' + ', array_unique(array_column($records, 'ocr_engine')));
    return ['ocr_engine'=>$engines, 'detected_rows'=>$detectedRows] + petition_grade_attempt_summary($attempts) + $records[0];
}

/** Read an already validated, private upload. Returned OCR observations are never verification. */
function petition_extract_grade_record(string $path, string $mime, array $subject, array $student, bool $prerequisite = false): array {
    if (!is_file($path) || !is_readable($path) || !in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true)) {
        throw new DomainException('Choose a readable PDF, JPG or PNG grade record.');
    }
    if (petition_grade_normalize_code((string)($subject['subject_code'] ?? '')) === ''
        || petition_grade_normalize_text((string)($subject['subject_name'] ?? '')) === '') {
        throw new DomainException('A subject code and title are required to check a grade record.');
    }
    try {
        $record = $mime === 'application/pdf' ? petition_grade_read_pdf($path, $subject, $student, $prerequisite)
            : petition_grade_read_image($path, $subject, $student, $prerequisite);
        if (array_key_exists('check_allowed', $record) && !$record['check_allowed']) {
            throw new PetitionGradeIdentityConflict('The visible portal account name does not match your registered profile. Upload your own official record or contact the academic office.');
        }
        return $record;
    } catch (PetitionGradeSubjectMismatch $error) {
        throw new PetitionGradeIdentityConflict($error->getMessage(), 0, $error);
    } catch (DomainException $error) {
        throw $error;
    } catch (Throwable $error) {
        error_log('EVSU OCR failure stage=extraction type='.get_class($error));
        throw new DomainException('The grade record could not be read. Upload a clearer document or contact the academic office.');
    }
}

/** Text PDFs and non-portal scans may list code, title, then grade on one line. */
function petition_record_match_native(string $text, array $subject, array $student, bool $prerequisite): array {
    $signals = petition_grade_consistency($text, $student);
    $targetCode = petition_grade_normalize_code((string)$subject['subject_code']);
    $targetTitle = petition_grade_normalize_text((string)$subject['subject_name']);
    $matches = $rows = [];
    $context = ['semester'=>'','year'=>''];
    $codeSeen = $exactSeen = $titleConflict = $otherReadable = false;
    $codePattern = implode('[\s\p{P}]*', str_split($targetCode));
    foreach (preg_split('/\R/u', $text) ?: [] as $line) {
        // Use an exact code prefix for the selected subject. For unrelated rows,
        // require a conventional alphanumeric code and a readable grade to reject the upload.
        $candidate = preg_match('~^\s*\|?\s*('.$codePattern.')(?:\s*\(\s*\*+\s*\)|\*+)?[\s|:–—-]+(.*?)\s*\|?\s*$~iu', $line, $parts) === 1;
        if (!$candidate && !preg_match('~^\s*\|?\s*([A-Z]+(?:[ -][A-Z]+){0,2}[ -]?\d+[A-Z]?)[\s|:–—-]+(.*?)\s*\|?\s*$~iu', $line, $parts)) {
            $context = petition_grade_term_context($line, $context, true);
            continue;
        }
        $codeSeen = $codeSeen || $candidate;
        $title = trim($parts[2]);
        $grade = '';
        if (preg_match('/^(.+?)[\s|:–—-]+(\d{1,3}(?:[.,]\d{1,2})?|INC|DRP|PASS(?:ED)?|FAIL(?:ED)?)$/iu', $title, $cells)) {
            $title = trim($cells[1]);
            $grade = petition_grade_value($cells[2]);
            // Another grade-like token at the end could be part of the title (e.g. Programming 1).
            // If it is not part of the exact title, leave an uncertain row for review instead.
            if (petition_grade_normalize_text($title) !== $targetTitle && preg_match('/\s(?:\d{1,3}[.,]\d{1,2}|INC|DRP|PASS(?:ED)?|FAIL(?:ED)?)$/i', $title)) $grade = '';
        }
        $normalized = petition_grade_normalize_text($title);
        $row = ['code'=>$parts[1], 'title'=>$title, 'grade'=>$grade, 'completion_grade'=>'', 'section'=>'', 'confidence'=>null] + $context;
        $rows[] = $row + ['review_status'=>$grade !== '' && $normalized !== '' ? 'pending_authorized_review' : 'incomplete_or_ambiguous'];
        if (!$candidate) {
            $otherReadable = $otherReadable || ($grade !== '' && $normalized !== '');
            continue;
        }
        if ($normalized !== $targetTitle) {
            $titleConflict = $titleConflict || ($grade !== '' && petition_grade_title_conflicts($normalized, $targetTitle));
            continue;
        }
        $exactSeen = true;
        if ($grade !== '') $matches[] = petition_grade_attempt($row);
    }
    if (!$matches) petition_grade_no_subject($codeSeen, $prerequisite && !$exactSeen && $titleConflict, $prerequisite && $otherReadable);
    if (!$prerequisite && count($matches) !== 1) throw new DomainException('The selected subject row is ambiguous or its grade is incomplete.');
    $summary = petition_grade_attempt_summary($matches);
    if (!$prerequisite) $summary['ambiguous'] = false;
    return ['code'=>$subject['subject_code'], 'title'=>$subject['subject_name'], 'match'=>'Exact subject code and title',
        'detected_rows'=>$rows] + $signals + $summary;
}

// Retained for backwards-compatible callers.
function petition_record_match(string $text, array $subject): array {
    $words = static fn(string $s): string => implode('[\s|]+',array_map(static fn($word)=>preg_quote($word,'~'),preg_split('/\s+/u',trim($s))));
    $identity = $words($subject['subject_code']) . '[\s|–—-]+' . $words($subject['subject_name']);
    $pattern = '~^\s*' . $identity . '[\s|:–—-]+(\d{1,3}[.,]\d{1,2}|INC|DRP|PASS(?:ED)?|FAIL(?:ED)?)\s*\|?\s*$~iu';
    $rows = [];
    foreach (preg_split('/\R/u',$text) ?: [] as $line) if (preg_match($pattern,$line,$match)) $rows[] = strtoupper(str_replace(',','.',$match[1]));
    if (count($rows) !== 1) throw new DomainException('Upload a clear record showing one row with the selected code, title and corresponding grade, or contact the academic office for review.');
    $grade = $rows[0];
    preg_match_all('/\b20\d{2}\s*[-–\/]\s*20\d{2}\b/u',$text,$years);
    preg_match_all('/\b(?:1st|first|2nd|second|summer|midyear)\s*(?:semester|term)\b/i',$text,$terms);
    $unique = static fn(array $items): string => count(array_unique($items)) === 1 ? $items[0] : '';
    return ['code'=>$subject['subject_code'],'title'=>$subject['subject_name'],'grade'=>$grade,
        'term'=>trim($unique($terms[0]).' '.$unique($years[0])),'outcome'=>petition_grade_outcome($grade),
        'match'=>'Exact subject code and title','identity'=>'Not checked in text PDF','profile_picture'=>'Visual review required',
        'review'=>'Pending authorized academic review','confidence'=>null,'attempts'=>[],'ambiguous'=>false,'review_required'=>true];
}
