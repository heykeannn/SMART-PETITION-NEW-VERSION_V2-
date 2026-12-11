<?php
declare(strict_types=1);

require_once __DIR__ . '/curriculum_management.php';
require_once __DIR__ . '/curriculum_document_parser.php';

final class CurriculumDocumentImportService
{
    private const PARSER_VERSION = '1.0.0';
    public function schemaReady(): bool
    {
        $required = [
            'curriculum_document_imports', 'curriculum_subject_requirements', 'curriculum_academic_notes',
        ];
        foreach ($required as $table) {
            if (!(bool)query('SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?', [$table])->fetchColumn()) return false;
        }
        foreach ([
            'curriculum_document_imports' => ['curriculum_identity_sha256','source_sha256','parser_version','imported_by'],
            'curriculum_subject_requirements' => ['requirement_kind','review_status','source_reference','reviewed_by','reviewed_at'],
            'curriculum_academic_notes' => ['review_status','reviewed_by','reviewed_at'],
        ] as $table => $columns) {
            foreach ($columns as $column) {
                if (!(bool)query('SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?', [$table,$column])->fetchColumn()) return false;
            }
        }
        foreach (['document_review_status', 'document_source_reference', 'document_reviewed_by', 'document_reviewed_at'] as $column) {
            if (!(bool)query('SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?', ['curriculum_subjects', $column])->fetchColumn()) return false;
        }
        $versionLength = (int)query("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='curriculums' AND column_name='curriculum_version'")->fetchColumn();
        return $versionLength >= 100
            && academic_schema_capabilities()['curriculum_subject_definitions']
            && (bool)query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='curriculum_subjects' AND column_name='prerequisite_verification_status'")->fetchColumn();
    }

    public function importEnabled(): bool
    {
        return env('CURRICULUM_DOCUMENT_IMPORT_ENABLED', '0') === '1' && $this->schemaReady();
    }

    /** Correct an existing inactive import only when the exact original source fingerprint is supplied. */
    public function reviewExisting(array $preview, array $actor): array
    {
        if (!$this->importEnabled()) throw new DomainException('Curriculum document review persistence is unavailable until its feature flag and schema are ready.');
        $freshActor = current_user();
        if (!$freshActor || $freshActor['role'] !== 'superadmin' || (int)$freshActor['user_id'] !== (int)($actor['user_id'] ?? 0)) throw new DomainException('A valid Super Admin session is required.');
        $curriculumId = (int)($preview['existing_curriculum_id'] ?? 0);
        $sourceHash = strtolower((string)($preview['metadata']['source_sha256'] ?? ''));
        $programId = (int)($preview['program_id'] ?? 0);
        $name = trim((string)($preview['metadata']['curriculum_name'] ?? ''));
        $version = trim((string)($preview['metadata']['curriculum_version'] ?? ''));
        $year = trim((string)($preview['metadata']['effective_academic_year'] ?? ''));
        $records = $preview['records'] ?? null;
        $validation = (new CurriculumExtractionValidator())->validate($preview);
        if ($curriculumId <= 0 || !preg_match('/^[a-f0-9]{64}$/', $sourceHash) || !is_array($records) || !empty($validation['errors'])) throw new DomainException('The existing curriculum review preview is invalid or has blocking validation errors.');
        if ($name === '' || $version === '' || !preg_match('/^\d{4}[-–]\d{4}$/u', $year)) throw new DomainException('Correct the curriculum name, official version reference, and effective academic year before saving.');
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $existing = query('SELECT c.*,i.import_id,i.source_sha256,i.document_references,i.subject_count FROM curriculums c JOIN curriculum_document_imports i ON i.curriculum_id=c.curriculum_id WHERE c.curriculum_id=? AND i.program_id=? FOR UPDATE', [$curriculumId,$programId])->fetch();
            if (!$existing || (int)$existing['is_active'] === 1) throw new DomainException('Only the matching inactive imported curriculum can be corrected.');
            if (!hash_equals((string)$existing['source_sha256'], $sourceHash)) throw new DomainException('The uploaded document fingerprint does not match this curriculum import. No records were changed.');
            if (count($records) !== (int)$existing['subject_count']) throw new DomainException('The source document subject count differs from the existing import; review is stopped to prevent remapping records.');
            $employeeId = (int)profile($freshActor)['employee_id'];
            $before = ['name'=>$existing['curriculum_name'],'version'=>$existing['curriculum_version'],'effective_academic_year'=>$existing['effective_academic_year']];
            query('UPDATE curriculums SET curriculum_name=?,curriculum_version=?,effective_academic_year=? WHERE curriculum_id=?', [$name,$version,$year,$curriculumId]);
            $identityMap = [];
            foreach ($records as $record) {
                if (!is_array($record)) throw new DomainException('A curriculum subject row is malformed.');
                $code = strtoupper(trim((string)($record['subject_code'] ?? '')));
                if ($code === '' || isset($identityMap[$code])) throw new DomainException('The source contains a blank or duplicate subject code.');
                $mapping = query('SELECT cs.curriculum_subject_id,cs.curriculum_year_level,cs.curriculum_semester,d.subject_code FROM curriculum_subjects cs JOIN curriculum_subject_definitions d ON d.curriculum_subject_id=cs.curriculum_subject_id WHERE cs.curriculum_id=? AND UPPER(d.subject_code)=? FOR UPDATE', [$curriculumId,$code])->fetch();
                if (!$mapping) throw new DomainException('Subject ' . $code . ' does not map to the existing curriculum. No new curriculum subject will be created.');
                $conflict = $this->analyzeSubjectConflicts($record,$programId,$name,$version,$year,$curriculumId);
                if ($conflict['differences'] && (empty($record['record_reviewed']) || empty($record['subject_conflict_reviewed']))) throw new DomainException($code . ' has an unresolved subject identity conflict. Review the side-by-side definitions and explicitly accept this curriculum-specific mapping.');
                $id = (int)$mapping['curriculum_subject_id'];
                $source = $this->sourceReference((string)($preview['source_format'] ?? 'docx'), (array)($record['source'] ?? []));
                $status = !empty($record['record_reviewed']) ? 'VERIFIED' : (!empty($record['review_flags']) ? 'REVIEW_REQUIRED' : 'EXTRACTED');
                query('UPDATE curriculum_subjects SET curriculum_year_level=?,curriculum_semester=?,document_review_status=?,document_source_reference=?,document_reviewed_by=?,document_reviewed_at=? WHERE curriculum_id=? AND curriculum_subject_id=?', [(int)$record['year_level'],(string)$record['semester'],$status,$source,!empty($record['record_reviewed']) ? $employeeId : null,!empty($record['record_reviewed']) ? gmdate('Y-m-d H:i:s') : null,$curriculumId,$id]);
                query('UPDATE curriculum_subject_definitions SET subject_code=?,subject_title=?,academic_units=?,lecture_hours=?,laboratory_hours=?,source_reference=? WHERE curriculum_id=? AND curriculum_subject_id=?', [$code,trim((string)$record['subject_title']),(float)$record['units'],(float)$record['lecture_hours'],(float)$record['laboratory_hours'],$source,$curriculumId,$id]);
                $identityMap[$code] = ['id'=>$id,'record'=>$record,'source'=>$source];
            }
            $mappedCount = (int)query('SELECT COUNT(*) FROM curriculum_subjects WHERE curriculum_id=?', [$curriculumId])->fetchColumn();
            if (count($identityMap) !== $mappedCount) throw new DomainException('The corrected source does not cover the exact existing subject mappings. No records were changed.');
            foreach ($identityMap as $code=>$entry) {
                $record = $entry['record']; $id = (int)$entry['id'];
                $classification = (new CurriculumExtractionValidator())->classifyRequirement((string)($record['raw_requirement'] ?? ''));
                if ($classification['type'] === 'subject_code' && !empty($record['confirm_prerequisites'])) {
                    $desiredPrerequisiteIds = [];
                    foreach ($classification['candidates'] as $candidate) {
                        if (!isset($identityMap[$candidate])) throw new DomainException($code . ' refers to unresolved subject ' . $candidate . '.');
                        $prereqId = (int)$identityMap[$candidate]['id'];
                        $desiredPrerequisiteIds[] = $prereqId;
                    }
                    $currentPrerequisiteIds = query('SELECT prerequisite_curriculum_subject_id FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id=? FOR UPDATE', [$curriculumId,$id])->fetchAll(PDO::FETCH_COLUMN);
                    foreach ($currentPrerequisiteIds as $currentPrerequisiteId) if (!in_array((int)$currentPrerequisiteId,$desiredPrerequisiteIds,true)) query('DELETE FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id=? AND prerequisite_curriculum_subject_id=?', [$curriculumId,$id,(int)$currentPrerequisiteId]);
                    foreach ($desiredPrerequisiteIds as $prereqId) query('INSERT IGNORE INTO subject_prerequisites (curriculum_id,target_curriculum_subject_id,prerequisite_curriculum_subject_id) VALUES (?,?,?)', [$curriculumId,$id,$prereqId]);
                    query("UPDATE curriculum_subjects SET prerequisite_verification_status='VERIFIED_WITH_PREREQUISITES',prerequisite_verified_by=?,prerequisite_verified_at=UTC_TIMESTAMP(),prerequisite_source_reference=? WHERE curriculum_id=? AND curriculum_subject_id=?", [$employeeId,$entry['source'],$curriculumId,$id]);
                    $raw = trim((string)($record['raw_requirement'] ?? ''));
                    if ($raw !== '') query("UPDATE curriculum_subject_requirements SET review_status='VERIFIED',source_reference=?,reviewed_by=?,reviewed_at=UTC_TIMESTAMP() WHERE curriculum_id=? AND curriculum_subject_id=? AND requirement_kind='ambiguous' AND requirement_text=?", [$entry['source'],$employeeId,$curriculumId,$id,$raw]);
                } elseif ($classification['type'] === 'blank_review' && !empty($record['blank_requisite_reviewed'])) {
                    if ((int)query('SELECT COUNT(*) FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id=?', [$curriculumId,$id])->fetchColumn() > 0) throw new DomainException($code . ' has stored prerequisite links but the reviewed source cell is blank. Resolve this conflict in Prerequisites before saving.');
                    query("UPDATE curriculum_subjects SET prerequisite_verification_status='VERIFIED_NO_PREREQUISITES',prerequisite_verified_by=?,prerequisite_verified_at=UTC_TIMESTAMP(),prerequisite_source_reference=? WHERE curriculum_id=? AND curriculum_subject_id=?", [$employeeId,$entry['source'],$curriculumId,$id]);
                    query("UPDATE curriculum_subject_requirements SET review_status='VERIFIED',source_reference=?,reviewed_by=?,reviewed_at=UTC_TIMESTAMP() WHERE curriculum_id=? AND curriculum_subject_id=? AND requirement_kind='ambiguous' AND requirement_text=''", [$entry['source'],$employeeId,$curriculumId,$id]);
                } elseif ($classification['type'] === 'special' && !empty($record['special_requirement_reviewed'])) {
                    if ((int)query('SELECT COUNT(*) FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id=?', [$curriculumId,$id])->fetchColumn() > 0) throw new DomainException($code . ' has stored prerequisite links but the source classifies its requisite as special. Resolve this conflict in Prerequisites before saving.');
                    query("UPDATE curriculum_subjects SET prerequisite_verification_status='VERIFIED_NO_PREREQUISITES',prerequisite_verified_by=?,prerequisite_verified_at=UTC_TIMESTAMP(),prerequisite_source_reference=? WHERE curriculum_id=? AND curriculum_subject_id=?", [$employeeId,$entry['source'],$curriculumId,$id]);
                } else {
                    query("UPDATE curriculum_subjects SET prerequisite_verification_status='UNVERIFIED',prerequisite_verified_by=NULL,prerequisite_verified_at=NULL,prerequisite_source_reference=NULL WHERE curriculum_id=? AND curriculum_subject_id=?", [$curriculumId,$id]);
                    if ($classification['type'] === 'blank_review') query("UPDATE curriculum_subject_requirements SET review_status='REVIEW_REQUIRED',reviewed_by=NULL,reviewed_at=NULL WHERE curriculum_id=? AND curriculum_subject_id=? AND requirement_kind='ambiguous' AND requirement_text=''", [$curriculumId,$id]);
                }
                $specials = array_unique(array_merge($classification['special_requirements'], (array)($record['special_requirements'] ?? [])));
                foreach ($specials as $special) {
                    $status = !empty($record['special_requirement_reviewed']) ? 'VERIFIED' : 'REVIEW_REQUIRED';
                    $exists = query('SELECT requirement_id FROM curriculum_subject_requirements WHERE curriculum_id=? AND curriculum_subject_id=? AND requirement_kind=? AND requirement_text=? LIMIT 1', [$curriculumId,$id,'special',(string)$special])->fetchColumn();
                    if (!$exists) query('INSERT INTO curriculum_subject_requirements (curriculum_id,curriculum_subject_id,requirement_kind,requirement_text,review_status,source_reference,reviewed_by,reviewed_at) VALUES (?,?,?,?,?,?,?,?)', [$curriculumId,$id,'special',(string)$special,$status,$entry['source'],!empty($record['special_requirement_reviewed']) ? $employeeId : null,!empty($record['special_requirement_reviewed']) ? gmdate('Y-m-d H:i:s') : null]);
                    else query('UPDATE curriculum_subject_requirements SET review_status=?,source_reference=?,reviewed_by=?,reviewed_at=? WHERE requirement_id=?', [$status,$entry['source'],!empty($record['special_requirement_reviewed']) ? $employeeId : null,!empty($record['special_requirement_reviewed']) ? gmdate('Y-m-d H:i:s') : null,(int)$exists]);
                }
                if (($classification['type'] === 'ambiguous' || ($classification['type'] === 'subject_code' && empty($record['confirm_prerequisites']))) && trim((string)($record['raw_requirement'] ?? '')) !== '') {
                    $raw = trim((string)$record['raw_requirement']);
                    $reviewedUnresolved = !empty($record['ambiguous_requirement_reviewed']);
                    $status = $reviewedUnresolved ? 'REVIEWED_UNRESOLVED' : 'REVIEW_REQUIRED';
                    $requirementId = query("SELECT requirement_id FROM curriculum_subject_requirements WHERE curriculum_id=? AND curriculum_subject_id=? AND requirement_kind='ambiguous' AND requirement_text=? LIMIT 1", [$curriculumId,$id,$raw])->fetchColumn();
                    if ($requirementId) query('UPDATE curriculum_subject_requirements SET review_status=?,source_reference=?,reviewed_by=?,reviewed_at=? WHERE requirement_id=?', [$status,$entry['source'],$reviewedUnresolved ? $employeeId : null,$reviewedUnresolved ? gmdate('Y-m-d H:i:s') : null,(int)$requirementId]);
                    else query('INSERT INTO curriculum_subject_requirements (curriculum_id,curriculum_subject_id,requirement_kind,requirement_text,review_status,source_reference,reviewed_by,reviewed_at) VALUES (?,?,?,?,?,?,?,?)', [$curriculumId,$id,'ambiguous',$raw,$status,$entry['source'],$reviewedUnresolved ? $employeeId : null,$reviewedUnresolved ? gmdate('Y-m-d H:i:s') : null]);
                }
            }
            $edges = query('SELECT target_curriculum_subject_id AS target,prerequisite_curriculum_subject_id AS prereq FROM subject_prerequisites WHERE curriculum_id=?', [$curriculumId])->fetchAll();
            $graph = [];
            foreach ($edges as $edge) $graph[(string)$edge['target']][] = (string)$edge['prereq'];
            if ($this->hasCycle($graph)) throw new DomainException('Reviewed prerequisite relationships would create a circular dependency.');
            foreach ((array)($preview['metadata']['academic_notes'] ?? []) as $note) {
                $note = trim((string)$note);
                if ($note === '') continue;
                $existingNoteId = query('SELECT note_id FROM curriculum_academic_notes WHERE curriculum_id=? AND note_text=? LIMIT 1', [$curriculumId,$note])->fetchColumn();
                if ($existingNoteId) {
                    query('UPDATE curriculum_academic_notes SET review_status=?,reviewed_by=?,reviewed_at=? WHERE note_id=?', [!empty($preview['metadata']['academic_notes_reviewed']) ? 'VERIFIED' : 'REVIEW_REQUIRED',!empty($preview['metadata']['academic_notes_reviewed']) ? $employeeId : null,!empty($preview['metadata']['academic_notes_reviewed']) ? gmdate('Y-m-d H:i:s') : null,(int)$existingNoteId]);
                    continue;
                }
                query('INSERT INTO curriculum_academic_notes (curriculum_id,note_text,source_reference,review_status,reviewed_by,reviewed_at) VALUES (?,?,?,?,?,?)', [$curriculumId,$note,'Document-level source note',!empty($preview['metadata']['academic_notes_reviewed']) ? 'VERIFIED' : 'REVIEW_REQUIRED',!empty($preview['metadata']['academic_notes_reviewed']) ? $employeeId : null,!empty($preview['metadata']['academic_notes_reviewed']) ? gmdate('Y-m-d H:i:s') : null]);
            }
            $refs = array_values(array_unique(array_merge((array)json_decode((string)$existing['document_references'], true), (array)($preview['metadata']['document_references'] ?? []))));
            $identityHash = hash('sha256', implode("\n", [$programId,mb_strtolower($name),mb_strtolower($version),mb_strtolower($year)]));
            $collision = query('SELECT import_id FROM curriculum_document_imports WHERE curriculum_identity_sha256=? AND import_id<>? LIMIT 1', [$identityHash,(int)$existing['import_id']])->fetchColumn();
            if ($collision) throw new DomainException('The corrected curriculum identity is already associated with a different import.');
            query('UPDATE curriculum_document_imports SET curriculum_identity_sha256=?,document_references=?,subject_count=?,unit_total=? WHERE import_id=?', [$identityHash,json_encode($refs,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),count($records),(float)$validation['unit_total'],(int)$existing['import_id']]);
            audit('curriculum_document_import_corrected',(int)$freshActor['user_id'],$curriculumId,json_encode(['before'=>$before,'after'=>['name'=>$name,'version'=>$version,'effective_academic_year'=>$year],'source_sha256'=>$sourceHash,'subject_records_reviewed'=>count(array_filter($records,static fn(array $r): bool => !empty($r['record_reviewed']))),'subject_conflicts_accepted'=>count(array_filter($records,static fn(array $r): bool => !empty($r['subject_conflict_reviewed'])))],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
            $pdo->commit();
            return ['curriculum_id'=>$curriculumId,'subject_count'=>count($records)];
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($error instanceof DomainException) throw $error;
            error_log('Existing curriculum correction rolled back: ' . get_class($error) . ': ' . $error->getMessage());
            throw new DomainException('The curriculum correction failed and all changes were rolled back.');
        }
    }

    /** @return list<string> */
    public function importUnavailableReasons(): array
    {
        $reasons = [];
        if (env('CURRICULUM_DOCUMENT_IMPORT_ENABLED', '0') !== '1') {
            $reasons[] = 'The server feature flag is disabled.';
        }
        if (!$this->schemaReady()) {
            $reasons[] = 'Required curriculum import database structures are missing or incomplete.';
        }
        return $reasons;
    }

    /** @return array{global:?array,definitions:list<array<string,mixed>>,differences:list<array<string,mixed>>,identity_matches:list<array<string,mixed>>} */
    public function analyzeSubjectConflicts(array $record, int $programId, string $curriculumName, string $curriculumVersion, string $effectiveYear, ?int $excludeCurriculumId = null): array
    {
        $code = strtoupper(trim((string)($record['subject_code'] ?? '')));
        $global = query('SELECT subject_id,subject_name,units FROM subjects WHERE subject_code=?', [$code])->fetch() ?: null;
        $definitions = query(
            'SELECT d.subject_title,d.academic_units,d.lecture_hours,d.laboratory_hours,c.program_id,c.curriculum_name,c.curriculum_version,c.effective_academic_year
             FROM curriculum_subject_definitions d
             JOIN curriculum_subjects cs ON cs.curriculum_subject_id=d.curriculum_subject_id
             JOIN curriculums c ON c.curriculum_id=cs.curriculum_id
             WHERE d.subject_code=? ORDER BY c.program_id,c.curriculum_name,c.effective_academic_year,c.curriculum_version',
            [$code]
        )->fetchAll();
        $differences = [];
        $compare = static function (string $field, mixed $existing, mixed $imported, string $source) use (&$differences): void {
            $same = is_numeric($existing) && is_numeric($imported)
                ? abs((float)$existing - (float)$imported) <= 0.01
                : strcasecmp(trim((string)$existing), trim((string)$imported)) === 0;
            if (!$same) $differences[] = ['field'=>$field,'existing'=>$existing,'imported'=>$imported,'source'=>$source];
        };
        if ($global) {
            $compare('Subject title', $global['subject_name'], $record['subject_title'] ?? '', 'Global subject catalog');
            $compare('Units', $global['units'], $record['units'] ?? '', 'Global subject catalog');
        }
        foreach ($definitions as $definition) {
            $source = trim((string)$definition['curriculum_name'] . ' · ' . (string)($definition['curriculum_version'] ?? '') . ' · ' . (string)($definition['effective_academic_year'] ?? ''));
            $compare('Subject title', $definition['subject_title'], $record['subject_title'] ?? '', $source);
            $compare('Units', $definition['academic_units'], $record['units'] ?? '', $source);
            $compare('Lecture hours', $definition['lecture_hours'], $record['lecture_hours'] ?? '', $source);
            $compare('Laboratory hours', $definition['laboratory_hours'], $record['laboratory_hours'] ?? '', $source);
        }
        $identityMatches = query(
            'SELECT curriculum_id,curriculum_name,curriculum_version,effective_academic_year FROM curriculums WHERE program_id=? AND curriculum_name=? AND effective_academic_year <=> ?',
            [$programId,$curriculumName,$effectiveYear !== '' ? $effectiveYear : null]
        )->fetchAll();
        if ($excludeCurriculumId !== null) $identityMatches = array_values(array_filter($identityMatches, static fn(array $row): bool => (int)$row['curriculum_id'] !== $excludeCurriculumId));
        return ['global'=>$global,'definitions'=>$definitions,'differences'=>$differences,'identity_matches'=>$identityMatches];
    }

    /**
     * @param array<string,mixed> $preview
     * @param array<string,mixed> $actor
     * @return array{curriculum_id:int,subject_count:int,prerequisite_count:int,unresolved_count:int}
     */
    public function import(array $preview, array $actor): array
    {
        if (!$this->importEnabled()) throw new DomainException('Database import is disabled until migrations 020–023 are installed, verified in an isolated database, and CURRICULUM_DOCUMENT_IMPORT_ENABLED is explicitly enabled. No document import was written.');
        $freshActor = current_user();
        if (!$freshActor || (int)$freshActor['user_id'] !== (int)($actor['user_id'] ?? 0) || $freshActor['role'] !== 'superadmin') {
            throw new DomainException('Your Super Admin session is no longer valid. Sign in again before importing.');
        }
        $programId = (int)($preview['program_id'] ?? 0);
        $name = trim((string)($preview['metadata']['curriculum_name'] ?? ''));
        $version = trim((string)($preview['metadata']['curriculum_version'] ?? ''));
        $effectiveYear = trim((string)($preview['metadata']['effective_academic_year'] ?? ''));
        $sourceHash = strtolower((string)($preview['metadata']['source_sha256'] ?? ''));
        $sourceFormat = strtolower((string)($preview['source_format'] ?? ''));
        $records = $preview['records'] ?? null;
        if ($programId <= 0 || $name === '' || $version === '' || $effectiveYear === '' || mb_strlen($name) > 150 || mb_strlen($version) > 100 || mb_strlen($effectiveYear) > 20) throw new DomainException('Enter a valid curriculum name, version, and effective academic year before importing.');
        if (!preg_match('/^[a-f0-9]{64}$/', $sourceHash) || !in_array($sourceFormat, ['docx','pdf'], true) || !is_array($records)) throw new DomainException('The source document preview is incomplete or invalid. Upload the document again.');

        $normalized = $preview;
        $normalized['validation'] = (new CurriculumExtractionValidator())->validate($normalized);
        if (!empty($normalized['validation']['errors'])) throw new DomainException('Resolve critical validation errors before importing: ' . implode(' ', array_slice($normalized['validation']['errors'], 0, 5)));
        if (count($records) < 1 || count($records) > 200) throw new DomainException('The number of curriculum records is outside the allowed range.');

        $identityHash = hash('sha256', implode("\n", [
            (string)$programId,
            mb_strtolower($name),
            mb_strtolower($version),
            mb_strtolower($effectiveYear),
        ]));
        $pdo = db();
        $curriculumId = 0;
        $prerequisiteCount = 0;
        $unresolvedCount = 0;
        $reviewedSubjectConflicts = [];
        try {
            $pdo->beginTransaction();
            $program = query('SELECT p.program_id,p.program_code,p.program_name,p.department_id FROM programs p WHERE p.program_id=? AND p.is_active=1 FOR UPDATE', [$programId])->fetch();
            if (!$program) throw new DomainException('The selected academic program is no longer active.');
            $detectedCode = trim((string)($preview['metadata']['program_code'] ?? ''));
            if ($detectedCode !== '' && strcasecmp($detectedCode, (string)$program['program_code']) !== 0) throw new DomainException('The source document program does not match the selected academic program.');
            $employeeId = (int)profile($freshActor)['employee_id'];
            $prior = query('SELECT import_id FROM curriculum_document_imports WHERE source_sha256=? OR curriculum_identity_sha256=? FOR UPDATE', [$sourceHash, $identityHash])->fetch();
            if ($prior) throw new DomainException('This document or curriculum identity has already been imported.');
            $existing = query('SELECT curriculum_id FROM curriculums WHERE program_id=? AND curriculum_name=? AND effective_academic_year <=> ? LIMIT 1 FOR UPDATE', [$programId, $name, $effectiveYear !== '' ? $effectiveYear : null])->fetch();
            if ($existing) throw new DomainException('A curriculum with this program, name, and effective academic year already exists. Select a distinct identity or inspect the existing curriculum.');

            query('INSERT INTO curriculums (program_id,curriculum_name,curriculum_version,effective_academic_year,is_active) VALUES (?,?,?,?,0)', [$programId,$name,$version ?: null,$effectiveYear ?: null]);
            $curriculumId = (int)$pdo->lastInsertId();
            $identityMap = [];
            $definitionInsert = $pdo->prepare('INSERT INTO curriculum_subject_definitions (curriculum_id,curriculum_subject_id,subject_code,subject_title,academic_units,lecture_hours,laboratory_hours,source_reference) VALUES (?,?,?,?,?,?,?,?)');
            $mappingInsert = $pdo->prepare("INSERT INTO curriculum_subjects (curriculum_id,subject_id,curriculum_year_level,curriculum_semester,subject_classification,document_review_status,document_source_reference,document_reviewed_by,document_reviewed_at,prerequisite_verification_status) VALUES (?,?,?,?,'required',?,?,?,?, 'UNVERIFIED')");

            foreach ($records as $record) {
                if (!is_array($record)) throw new DomainException('A curriculum record is malformed.');
                $code = strtoupper(trim((string)($record['subject_code'] ?? '')));
                $title = trim((string)($record['subject_title'] ?? ''));
                $units = filter_var($record['units'] ?? null, FILTER_VALIDATE_FLOAT);
                $lecture = filter_var($record['lecture_hours'] ?? null, FILTER_VALIDATE_FLOAT);
                $lab = filter_var($record['laboratory_hours'] ?? null, FILTER_VALIDATE_FLOAT);
                $year = filter_var($record['year_level'] ?? null, FILTER_VALIDATE_INT);
                $semester = (string)($record['semester'] ?? '');
                if ($code === '' || mb_strlen($code) > 30 || $title === '' || mb_strlen($title) > 150 || $units === false || $units < 0 || $units > 99.9 || $lecture === false || $lecture < 0 || $lecture > 99.9 || $lab === false || $lab < 0 || $lab > 99.9 || $year === false || $year < 1 || !in_array($semester, ['1st Semester','2nd Semester','Summer','Midyear'], true)) throw new DomainException('A subject has invalid code, title, placement, units, or hours.');
                if ($units <= 0) throw new DomainException($code . ' has zero units and cannot be represented in the global subject catalog schema.');
                if (isset($identityMap[$code])) throw new DomainException('Duplicate subject code: ' . $code . '.');

                $subjectConflict = $this->analyzeSubjectConflicts($record, $programId, $name, $version, $effectiveYear);
                if ($subjectConflict['differences'] && empty($record['subject_conflict_reviewed'])) {
                    throw new DomainException($code . ' has existing subject or curriculum identity conflicts. Review the side-by-side definitions before confirming this mapping.');
                }
                if ($subjectConflict['differences'] && empty($record['record_reviewed'])) {
                    throw new DomainException($code . ' must be marked reviewed before confirming its curriculum-specific mapping.');
                }
                if ($subjectConflict['differences']) $reviewedSubjectConflicts[] = $code;

                $registeredSubject = subject_identity_find($programId,$code,$title,(float)$units);
                $global = $registeredSubject === null ? query('SELECT subject_id,subject_name,units FROM subjects WHERE subject_code=? FOR UPDATE', [$code])->fetch() : null;
                if ($registeredSubject !== null) {
                    $subjectId = $registeredSubject;
                } elseif (!$global) {
                    query('INSERT INTO subjects (subject_code,subject_name,units,department_id,is_active) VALUES (?,?,?,?,1)', [$code,$title,$units,(int)$program['department_id']]);
                    $subjectId = (int)$pdo->lastInsertId();
                } else {
                    $subjectId = (int)$global['subject_id'];
                }
                try {
                    query('INSERT INTO subject_programs (subject_id,program_id) VALUES (?,?) ON DUPLICATE KEY UPDATE program_id=VALUES(program_id)', [$subjectId,$programId]);
                } catch(PDOException $error) {
                    if(subject_identity_duplicate_error($error))throw new DomainException('This subject already exists.');
                    throw $error;
                }
                subject_identity_reserve($programId,$code,$title,(float)$units,$subjectId);
                $sourceReference = $this->sourceReference($sourceFormat, (array)($record['source'] ?? []));
                $reviewStatus = !empty($record['record_reviewed']) ? 'VERIFIED' : (!empty($record['review_flags']) ? 'REVIEW_REQUIRED' : 'EXTRACTED');
                $mappingInsert->execute([$curriculumId,$subjectId,(int)$year,$semester,$reviewStatus,$sourceReference,!empty($record['record_reviewed']) ? $employeeId : null,!empty($record['record_reviewed']) ? gmdate('Y-m-d H:i:s') : null]);
                $curriculumSubjectId = (int)$pdo->lastInsertId();
                $definitionInsert->execute([$curriculumId,$curriculumSubjectId,$code,$title,$units,$lecture,$lab,$sourceReference]);
                $identityMap[$code] = ['id'=>$curriculumSubjectId,'record'=>$record,'source'=>$sourceReference];
            }

            $edgeGraph = [];
            foreach ($identityMap as $code => $entry) {
                $record = $entry['record'];
                $raw = trim((string)($record['raw_requirement'] ?? ''));
                $requirement = (new CurriculumExtractionValidator())->classifyRequirement($raw);
                $specials = array_values(array_unique(array_merge($requirement['special_requirements'], (array)($record['special_requirements'] ?? []))));
                $confirmedPrerequisites = !empty($record['confirm_prerequisites']);
                $blankReviewed = !empty($record['blank_requisite_reviewed']);
                $specialReviewed = !empty($record['special_requirement_reviewed']);
                if ($requirement['type'] === 'subject_code' && $confirmedPrerequisites) {
                    $missingReference = false;
                    foreach ($requirement['candidates'] as $prerequisiteCode) {
                        if (!isset($identityMap[$prerequisiteCode])) {
                            $missingReference = true;
                            break;
                        }
                    }
                    if ($missingReference) {
                        $unresolvedCount++;
                        $this->saveRequirement($curriculumId, (int)$entry['id'], 'ambiguous', $raw, false, $entry['source'], !empty($record['ambiguous_requirement_reviewed']), $employeeId);
                        continue;
                    }
                    foreach ($requirement['candidates'] as $prerequisiteCode) {
                        $prerequisiteId = (int)$identityMap[$prerequisiteCode]['id'];
                        if ($prerequisiteId === (int)$entry['id']) throw new DomainException($code . ' cannot be its own prerequisite.');
                        query('INSERT INTO subject_prerequisites (curriculum_id,target_curriculum_subject_id,prerequisite_curriculum_subject_id) VALUES (?,?,?)', [$curriculumId,(int)$entry['id'],$prerequisiteId]);
                        $edgeGraph[$code][] = $prerequisiteCode;
                        $prerequisiteCount++;
                    }
                    query("UPDATE curriculum_subjects SET prerequisite_verification_status='VERIFIED_WITH_PREREQUISITES',prerequisite_verified_by=?,prerequisite_verified_at=UTC_TIMESTAMP(),prerequisite_source_reference=? WHERE curriculum_subject_id=?", [$employeeId,$entry['source'],(int)$entry['id']]);
                } elseif ($requirement['type'] === 'blank_review') {
                    if ($blankReviewed) query("UPDATE curriculum_subjects SET prerequisite_verification_status='VERIFIED_NO_PREREQUISITES',prerequisite_verified_by=?,prerequisite_verified_at=UTC_TIMESTAMP(),prerequisite_source_reference=? WHERE curriculum_subject_id=?", [$employeeId,$entry['source'],(int)$entry['id']]);
                    else {
                        $unresolvedCount++;
                        // A blank source cell is a pending absence review, not ambiguous text.
                        // Keep it unverified on the curriculum subject until an academic reviewer confirms it.
                    }
                } elseif ($requirement['type'] === 'special') {
                    foreach ($specials as $special) $this->saveRequirement($curriculumId, (int)$entry['id'], 'special', (string)$special, $specialReviewed, $entry['source'], false, $employeeId);
                    if ($specialReviewed) query("UPDATE curriculum_subjects SET prerequisite_verification_status='VERIFIED_NO_PREREQUISITES',prerequisite_verified_by=?,prerequisite_verified_at=UTC_TIMESTAMP(),prerequisite_source_reference=? WHERE curriculum_subject_id=?", [$employeeId,$entry['source'],(int)$entry['id']]);
                    if (!$specialReviewed) $unresolvedCount++;
                } elseif ($requirement['type'] === 'ambiguous' && $raw !== '') {
                    $this->saveRequirement($curriculumId, (int)$entry['id'], 'ambiguous', $raw, false, $entry['source'], !empty($record['ambiguous_requirement_reviewed']), $employeeId);
                    $unresolvedCount++;
                }
                if ($specials !== [] && $requirement['type'] !== 'special') {
                    foreach ($specials as $special) $this->saveRequirement($curriculumId, (int)$entry['id'], 'special', (string)$special, $specialReviewed, $entry['source'], false, $employeeId);
                    if (!$specialReviewed) $unresolvedCount++;
                }
                if ($requirement['type'] === 'subject_code' && !$confirmedPrerequisites) {
                    // A syntactically valid subject-code list is a pending requisite review,
                    // not ambiguous text. It remains UNVERIFIED until the reviewer confirms edges.
                    $unresolvedCount++;
                }
            }
            if ($this->hasCycle($edgeGraph)) throw new DomainException('The reviewed prerequisites contain a circular relationship.');

            foreach ((array)($preview['metadata']['academic_notes'] ?? []) as $note) {
                $note = trim((string)$note);
                if ($note !== '') query('INSERT INTO curriculum_academic_notes (curriculum_id,note_text,source_reference,review_status,reviewed_by,reviewed_at) VALUES (?,?,?,?,?,?)', [$curriculumId,$note,'Document-level source note',!empty($preview['metadata']['academic_notes_reviewed']) ? 'VERIFIED' : 'REVIEW_REQUIRED',!empty($preview['metadata']['academic_notes_reviewed']) ? $employeeId : null,!empty($preview['metadata']['academic_notes_reviewed']) ? gmdate('Y-m-d H:i:s') : null]);
            }
            $references = array_values(array_unique(array_filter(array_map('strval', (array)($preview['metadata']['document_references'] ?? [])))));
            query('INSERT INTO curriculum_document_imports (curriculum_id,program_id,curriculum_identity_sha256,source_sha256,source_filename,source_format,parser_version,document_references,imported_by,subject_count,unit_total) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [
                $curriculumId,$programId,$identityHash,$sourceHash,substr((string)($preview['metadata']['source_filename'] ?? 'curriculum-document'),0,255),$sourceFormat,self::PARSER_VERSION,json_encode($references,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), (int)$freshActor['user_id'],count($records),(float)$normalized['validation']['unit_total'],
            ]);
            audit('curriculum_document_imported', (int)$freshActor['user_id'], $curriculumId, json_encode(['source_sha256'=>$sourceHash,'subjects'=>count($records),'prerequisites'=>$prerequisiteCount,'unresolved'=>$unresolvedCount,'reviewed_subject_conflicts'=>array_values(array_unique($reviewedSubjectConflicts))], JSON_THROW_ON_ERROR));
            $pdo->commit();
            return ['curriculum_id'=>$curriculumId,'subject_count'=>count($records),'prerequisite_count'=>$prerequisiteCount,'unresolved_count'=>$unresolvedCount];
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            try { audit('curriculum_document_import_failed', (int)$freshActor['user_id'], null, json_encode(['source_sha256'=>$sourceHash,'error'=>substr($error->getMessage(),0,400)], JSON_UNESCAPED_UNICODE)); } catch (Throwable $auditError) { error_log('Curriculum document import failure audit unavailable: ' . get_class($auditError)); }
            if ($error instanceof DomainException) throw $error;
            error_log('Curriculum document import rolled back: ' . get_class($error));
            throw new DomainException('The curriculum import failed and all database changes were rolled back. No partial curriculum was saved.');
        }
    }

    private function saveRequirement(int $curriculumId, int $curriculumSubjectId, string $kind, string $text, bool $verified, ?string $source, bool $reviewedUnresolved = false, ?int $reviewedBy = null): void
    {
        $status = $verified ? 'VERIFIED' : ($reviewedUnresolved ? 'REVIEWED_UNRESOLVED' : 'REVIEW_REQUIRED');
        $isReviewed = $verified || $reviewedUnresolved;
        query('INSERT INTO curriculum_subject_requirements (curriculum_id,curriculum_subject_id,requirement_kind,requirement_text,review_status,source_reference,reviewed_by,reviewed_at) VALUES (?,?,?,?,?,?,?,?)', [$curriculumId,$curriculumSubjectId,$kind,$text,$status,$source,$isReviewed ? $reviewedBy : null,$isReviewed ? gmdate('Y-m-d H:i:s') : null]);
    }

    /** @param array<string,mixed> $source */
    private function sourceReference(string $format, array $source): string
    {
        $parts = [strtoupper($format)];
        foreach (['page','line','table','row'] as $key) if (isset($source[$key])) $parts[] = $key . ' ' . (int)$source[$key];
        return substr(implode(': ', [$parts[0], implode(', ', array_slice($parts, 1))]), 0, 255);
    }

    /** @param array<string,list<string>> $graph */
    private function hasCycle(array $graph): bool
    {
        $active = []; $done = [];
        $visit = function(string|int $node) use (&$visit,&$active,&$done,$graph): bool {
            $node = (string)$node;
            if (isset($active[$node])) return true;
            if (isset($done[$node])) return false;
            $active[$node] = true;
            foreach ($graph[$node] ?? [] as $next) if ($visit($next)) return true;
            unset($active[$node]); $done[$node] = true; return false;
        };
        foreach (array_keys($graph) as $node) if ($visit($node)) return true;
        return false;
    }
}
