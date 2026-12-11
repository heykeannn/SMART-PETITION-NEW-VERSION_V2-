<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/standalone_subject_prerequisites.php';
require_once __DIR__ . '/active_petition_subjects.php';

const PREREQUISITE_VERIFICATION_STATES = [
    'UNVERIFIED',
    'VERIFIED_NO_PREREQUISITES',
    'VERIFIED_WITH_PREREQUISITES',
];

const CURRICULUM_CSV_LEGACY_HEADER = ['program_code','curriculum_name','effective_academic_year','subject_code','curriculum_year_level','curriculum_semester','classification','prerequisite_subject_codes','prerequisite_verification_status'];
const CURRICULUM_CSV_IDENTITY_HEADER = ['program_code','curriculum_name','curriculum_version','effective_academic_year','subject_code','subject_title','academic_units','lecture_hours','laboratory_hours','curriculum_year_level','curriculum_semester','classification','prerequisite_subject_codes','prerequisite_verification_status','prerequisite_source_reference'];

function subjects_all(): array {
    return query('SELECT subject_id, subject_code, subject_name FROM subjects WHERE is_active=1 ORDER BY subject_code')->fetchAll();
}

function curriculum_programs(): array {
    return query('SELECT p.program_id,p.program_code,p.program_name,d.department_code FROM programs p JOIN departments d ON d.department_id=p.department_id WHERE p.is_active=1 ORDER BY p.program_code')->fetchAll();
}

function curriculum_list(?int $programId = null, ?string $year = null): array {
    $sql = "SELECT c.*, p.program_code, p.program_name,
        (SELECT COUNT(*) FROM curriculum_subjects cs WHERE cs.curriculum_id=c.curriculum_id) AS subject_count,
        (SELECT COUNT(*) FROM subject_prerequisites sp WHERE sp.curriculum_id=c.curriculum_id) AS prerequisite_count
        FROM curriculums c JOIN programs p ON p.program_id=c.program_id WHERE 1=1";
    $params = [];
    if ($programId) { $sql .= ' AND c.program_id=?'; $params[] = $programId; }
    if ($year !== null && $year !== '') { $sql .= ' AND c.effective_academic_year=?'; $params[] = $year; }
    $sql .= ' ORDER BY p.program_code, c.curriculum_name, c.effective_academic_year';
    return query($sql, $params)->fetchAll();
}

function curriculum_create(int $programId, string $name, ?string $version, ?string $year, int $isActive): int {
    if ($programId <= 0 || trim($name) === '') throw new DomainException('Program and curriculum name are required.');
    if ($isActive !== 0) throw new DomainException('New curriculums must be created inactive and activated through the reviewed activation workflow.');
    try {
        query('INSERT INTO curriculums (program_id, curriculum_name, curriculum_version, effective_academic_year, is_active) VALUES (?,?,?,?,?)',
            [$programId, trim($name), $version ?: null, $year ?: null, $isActive ? 1 : 0]);
    } catch (PDOException $e) {
        throw new DomainException('A curriculum with the same program, name, and academic year already exists.');
    }
    $id = (int)db()->lastInsertId();
    audit('curriculum_created', (int)current_user()['user_id'], $id, json_encode(['program_id'=>$programId,'name'=>$name], JSON_THROW_ON_ERROR));
    return $id;
}

function curriculum_update(int $curriculumId, string $name, ?string $version, ?string $year, int $isActive, bool $activationConfirmed = false): void {
    if ($curriculumId <= 0 || trim($name) === '') throw new DomainException('Curriculum name is required.');
    $previous = query('SELECT is_active FROM curriculums WHERE curriculum_id=?', [$curriculumId])->fetchColumn();
    if ($previous === false) throw new DomainException('Curriculum not found.');
    if ($isActive) {
        $isDocumentImport = (bool)query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='curriculum_document_imports'")->fetchColumn()
            && (bool)query('SELECT 1 FROM curriculum_document_imports WHERE curriculum_id=? LIMIT 1', [$curriculumId])->fetchColumn();
        if (!$activationConfirmed) throw new DomainException('Confirm activation through the curriculum review dialog.');
        $issues = curriculum_activation_issues($curriculumId, $name, $version, $year);
        if ($issues) throw new DomainException('This curriculum cannot be activated: ' . implode(' ', $issues));
    }
    try {
        query('UPDATE curriculums SET curriculum_name=?, curriculum_version=?, effective_academic_year=?, is_active=? WHERE curriculum_id=?',
            [trim($name), $version ?: null, $year ?: null, $isActive ? 1 : 0, $curriculumId]);
    } catch (PDOException $e) {
        throw new DomainException('A curriculum with the same program, name, and academic year already exists.');
    }
    audit('curriculum_updated', (int)current_user()['user_id'], $curriculumId);
    if ((int)$previous !== ($isActive ? 1 : 0)) audit($isActive ? 'curriculum_activated' : 'curriculum_deactivated', (int)current_user()['user_id'], $curriculumId, json_encode(['program_id'=>(int)query('SELECT program_id FROM curriculums WHERE curriculum_id=?', [$curriculumId])->fetchColumn(),'active'=>$isActive ? 1 : 0], JSON_THROW_ON_ERROR));
}

/** Return curriculum-wide blockers; subject review is enforced per subject at petition time. */
function curriculum_activation_issues(int $curriculumId, ?string $name = null, ?string $version = null, ?string $year = null): array {
    $curriculum = query('SELECT c.*,p.program_code FROM curriculums c JOIN programs p ON p.program_id=c.program_id WHERE c.curriculum_id=?', [$curriculumId])->fetch();
    if (!$curriculum) return ['The curriculum does not exist.'];
    $name = $name ?? (string)$curriculum['curriculum_name'];
    $version = $version ?? (string)($curriculum['curriculum_version'] ?? '');
    $year = $year ?? (string)($curriculum['effective_academic_year'] ?? '');
    $issues = [];
    if (trim($name) === '' || trim($version) === '' || !preg_match('/^\d{4}[-–]\d{4}$/u', trim($year))) $issues[] = 'Valid curriculum name, official version reference, and effective academic year are required.';
    $imported = (bool)query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='curriculum_document_imports'")->fetchColumn()
        && (bool)query('SELECT 1 FROM curriculum_document_imports WHERE curriculum_id=? LIMIT 1', [$curriculumId])->fetchColumn();
    if (!academic_foundation_schema_ready()) {
        $issues[] = 'Student admission-cohort and verified-standing schema is not installed.';
    } elseif ((int)query("SELECT COUNT(*) FROM curriculum_applicable_cohorts WHERE curriculum_id=? AND program_id=(SELECT program_id FROM curriculums WHERE curriculum_id=?) AND review_status='VERIFIED'", [$curriculumId,$curriculumId])->fetchColumn() === 0) {
        $issues[] = 'No verified admission cohort is mapped to this curriculum.';
    }
    if ($imported && (int)query('SELECT COUNT(*) FROM curriculum_subjects WHERE curriculum_id=?', [$curriculumId])->fetchColumn() === 0) $issues[] = 'At least one curriculum subject is required.';
    // Subject definitions, prerequisite reviews, and subject-scoped requirements
    // are evaluated by student_curriculum_subject_eligibility(). They do not
    // block unrelated subjects from an otherwise applicable active curriculum.
    // Curriculum-level notes (including TOPCIT/DICT source notes) stay global
    // blockers until an authorized review resolves their meaning.
    if ((int)query("SELECT COUNT(*) FROM curriculum_academic_notes WHERE curriculum_id=? AND review_status<>'VERIFIED'", [$curriculumId])->fetchColumn() > 0) $issues[] = 'Curriculum level academic notes still require review.';
    $edges = query('SELECT target_curriculum_subject_id AS target, prerequisite_curriculum_subject_id AS prereq FROM subject_prerequisites WHERE curriculum_id=?', [$curriculumId])->fetchAll();
    foreach ($edges as $edge) {
        $sameCurriculum = (int)query('SELECT COUNT(*) FROM curriculum_subjects WHERE curriculum_id=? AND curriculum_subject_id IN (?,?)', [$curriculumId,(int)$edge['target'],(int)$edge['prereq']])->fetchColumn();
        if ($sameCurriculum !== 2) { $issues[] = 'A prerequisite relationship points outside this curriculum.'; break; }
    }
    $misassignedEdge = query('SELECT 1 FROM subject_prerequisites sp
        LEFT JOIN curriculum_subjects t ON t.curriculum_subject_id=sp.target_curriculum_subject_id
        LEFT JOIN curriculum_subjects p ON p.curriculum_subject_id=sp.prerequisite_curriculum_subject_id
        WHERE (t.curriculum_id=? OR p.curriculum_id=?) AND sp.curriculum_id<>? LIMIT 1',[$curriculumId,$curriculumId,$curriculumId])->fetchColumn();
    if ($misassignedEdge) $issues[] = 'A prerequisite relationship is recorded under the wrong curriculum.';
    $graph = array_map(static fn(array $edge): array => ['target'=>(int)$edge['target'],'prereq'=>(int)$edge['prereq']], $edges);
    foreach (array_unique(array_column($graph, 'target')) as $target) {
        $prereqs = array_column(array_filter($graph, static fn(array $edge): bool => $edge['target'] === (int)$target), 'prereq');
        if (has_circular_prerequisite($curriculumId, (int)$target, array_map('intval', $prereqs), array_values(array_filter($graph, static fn(array $edge): bool => $edge['target'] !== (int)$target)))) { $issues[] = 'Prerequisite relationships contain a circular dependency.'; break; }
    }
    return array_values(array_unique($issues));
}

/** Count imported subjects with review blockers that will remain unavailable after activation. */
function curriculum_subject_readiness_summary(int $curriculumId): array {
    $imported = (bool)query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='curriculum_document_imports'")->fetchColumn()
        && (bool)query('SELECT 1 FROM curriculum_document_imports WHERE curriculum_id=? LIMIT 1', [$curriculumId])->fetchColumn();
    $total = (int)query('SELECT COUNT(*) FROM curriculum_subjects WHERE curriculum_id=?', [$curriculumId])->fetchColumn();
    if (!$imported || $total === 0) return ['total'=>$total,'restricted'=>0];
    $hasDefinitions = (bool)query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='curriculum_subject_definitions'")->fetchColumn();
    $definitionCheck = $hasDefinitions
        ? "OR NOT EXISTS (SELECT 1 FROM curriculum_subject_definitions d WHERE d.curriculum_id=cs.curriculum_id AND d.curriculum_subject_id=cs.curriculum_subject_id AND TRIM(d.subject_code)<>'' AND TRIM(d.subject_title)<>'')"
        : 'OR 1=1';
    $restricted = (int)query("SELECT COUNT(*) FROM curriculum_subjects cs
        WHERE cs.curriculum_id=? AND (
            cs.document_review_status<>'VERIFIED'
            OR cs.prerequisite_verification_status NOT IN ('VERIFIED_NO_PREREQUISITES','VERIFIED_WITH_PREREQUISITES')
            OR EXISTS (SELECT 1 FROM curriculum_subject_requirements r WHERE r.curriculum_id=cs.curriculum_id AND r.curriculum_subject_id=cs.curriculum_subject_id AND r.review_status<>'VERIFIED')
            {$definitionCheck}
        )", [$curriculumId])->fetchColumn();
    return ['total'=>$total,'restricted'=>$restricted];
}

/** Imported curriculum identities require both a reviewed row and a stored curriculum-scoped definition. */
function curriculum_subject_identity_is_reviewed(int $curriculumId, int $curriculumSubjectId): bool {
    if ($curriculumId <= 0 || $curriculumSubjectId <= 0
        || !query('SELECT 1 FROM curriculum_subjects WHERE curriculum_id=? AND curriculum_subject_id=?',[$curriculumId,$curriculumSubjectId])->fetchColumn()) return false;
    $isImport = (bool)query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='curriculum_document_imports'")->fetchColumn()
        && (bool)query('SELECT 1 FROM curriculum_document_imports WHERE curriculum_id=? LIMIT 1',[$curriculumId])->fetchColumn();
    if (!$isImport) return true;
    $hasReview = (bool)query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='curriculum_subjects' AND column_name='document_review_status'")->fetchColumn();
    $hasDefinitions = (bool)query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='curriculum_subject_definitions'")->fetchColumn();
    return $hasReview && $hasDefinitions
        && query("SELECT 1 FROM curriculum_subjects cs JOIN curriculum_subject_definitions d
            ON d.curriculum_id=cs.curriculum_id AND d.curriculum_subject_id=cs.curriculum_subject_id
            WHERE cs.curriculum_id=? AND cs.curriculum_subject_id=? AND cs.document_review_status='VERIFIED'
              AND TRIM(d.subject_code)<>'' AND TRIM(d.subject_title)<>''",[$curriculumId,$curriculumSubjectId])->fetchColumn() !== false;
}

/** Resolve an identity by official code only when exactly one program-scoped definition exists. */
function curriculum_subject_identity_is_unambiguous_for_program(int $programId, int $curriculumSubjectId): bool {
    if ($programId <= 0 || $curriculumSubjectId <= 0) return false;
    $owner = query('SELECT c.program_id FROM curriculum_subjects cs JOIN curriculums c ON c.curriculum_id=cs.curriculum_id WHERE cs.curriculum_subject_id=?',[$curriculumSubjectId])->fetchColumn();
    $subject = curriculum_subject_get($curriculumSubjectId);
    if (!$owner || (int)$owner !== $programId || !$subject || trim((string)$subject['subject_code']) === '') return false;
    $identity = academic_identity_sql('s','d','cs');
    $count = (int)query("SELECT COUNT(*) FROM curriculum_subjects cs JOIN curriculums c ON c.curriculum_id=cs.curriculum_id
        JOIN subjects s ON s.subject_id=cs.subject_id {$identity['join']}
        WHERE c.program_id=? AND UPPER(TRIM({$identity['code']}))=UPPER(TRIM(?))",
        [$programId,(string)$subject['subject_code']])->fetchColumn();
    return $count === 1;
}

function curriculum_subjects_list(int $curriculumId): array {
    $identity = academic_identity_sql('s', 'd', 'cs');
    return query("SELECT cs.*, {$identity['code']} AS subject_code, {$identity['title']} AS subject_name,
        {$identity['units']} AS units, " . ($identity['join'] !== '' ? 'd.lecture_hours, d.laboratory_hours, d.source_reference' : 'NULL AS lecture_hours, NULL AS laboratory_hours, NULL AS source_reference') . ",
        s.subject_id, s.department_id
        FROM curriculum_subjects cs JOIN subjects s ON s.subject_id=cs.subject_id
        {$identity['join']}
        WHERE cs.curriculum_id=? ORDER BY cs.curriculum_year_level, cs.curriculum_semester, s.subject_code", [$curriculumId])->fetchAll();
}

function curriculum_subject_add(int $curriculumId, int $subjectId, int $yearLevel, string $semester, string $classification): int {
    if ($curriculumId <= 0 || $subjectId <= 0 || $yearLevel < 1) throw new DomainException('Curriculum, subject, and year level are required.');
    if (!in_array($semester, ['1st Semester','2nd Semester','Summer','Midyear'], true)) throw new DomainException('Invalid semester.');
    if (!in_array($classification, ['required','elective'], true)) throw new DomainException('Invalid classification.');
    try {
        query('INSERT INTO curriculum_subjects (curriculum_id, subject_id, curriculum_year_level, curriculum_semester, subject_classification) VALUES (?,?,?,?,?)',
            [$curriculumId, $subjectId, $yearLevel, $semester, $classification]);
    } catch (PDOException $e) {
        throw new DomainException('This subject is already mapped to the selected curriculum.');
    }
    $id = (int)db()->lastInsertId();
    audit('curriculum_subject_added', (int)current_user()['user_id'], $id);
    return $id;
}

function curriculum_subject_update(int $id, int $yearLevel, string $semester, string $classification): void {
    if ($id <= 0 || $yearLevel < 1) throw new DomainException('Invalid curriculum subject.');
    if (!in_array($semester, ['1st Semester','2nd Semester','Summer','Midyear'], true)) throw new DomainException('Invalid semester.');
    if (!in_array($classification, ['required','elective'], true)) throw new DomainException('Invalid classification.');
    $mapping = query('SELECT curriculum_id FROM curriculum_subjects WHERE curriculum_subject_id=?',[$id])->fetch();
    if (!$mapping) throw new DomainException('Curriculum subject not found.');
    query('UPDATE curriculum_subjects SET curriculum_year_level=?, curriculum_semester=?, subject_classification=? WHERE curriculum_subject_id=?',
        [$yearLevel, $semester, $classification, $id]);
    curriculum_subject_require_review_after_edit((int)$mapping['curriculum_id'],$id);
    audit('curriculum_subject_updated', (int)current_user()['user_id'], $id);
}

/** Edits that can change imported academic meaning invalidate only that subject's review. */
function curriculum_subject_require_review_after_edit(int $curriculumId, int $curriculumSubjectId): void {
    $isImport = (bool)query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='curriculum_document_imports'")->fetchColumn()
        && (bool)query('SELECT 1 FROM curriculum_document_imports WHERE curriculum_id=? LIMIT 1',[$curriculumId])->fetchColumn();
    if (!$isImport) return;
    $columns = query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='curriculum_subjects' AND column_name IN ('document_review_status','document_reviewed_by','document_reviewed_at')")->fetchColumn();
    if ((int)$columns !== 3) return;
    query("UPDATE curriculum_subjects SET document_review_status='REVIEW_REQUIRED',document_reviewed_by=NULL,document_reviewed_at=NULL WHERE curriculum_id=? AND curriculum_subject_id=?",[$curriculumId,$curriculumSubjectId]);
}

function curriculum_subject_definition_save(int $curriculumId, int $curriculumSubjectId, string $code, string $title, string $units, string $lectureHours, string $laboratoryHours, string $sourceReference): void {
    if (!academic_schema_capabilities()['curriculum_subject_definitions']) throw new DomainException('Curriculum-specific subject definitions require migration 021 before they can be edited.');
    if ($curriculumId <= 0 || $curriculumSubjectId <= 0 || trim($code) === '' || trim($title) === '') throw new DomainException('Curriculum subject code and official title are required.');
    $mapping = query('SELECT curriculum_id FROM curriculum_subjects WHERE curriculum_subject_id=?', [$curriculumSubjectId])->fetch();
    if (!$mapping || (int)$mapping['curriculum_id'] !== $curriculumId) throw new DomainException('Curriculum subject does not belong to the selected curriculum.');
    $unitValue = filter_var(trim($units), FILTER_VALIDATE_FLOAT);
    if ($unitValue === false || $unitValue < 0 || $unitValue > 99.9) throw new DomainException('Academic units must be a number from 0 to 99.9.');
    $normalizeHours = static function (string $value, string $label): ?float {
        if (trim($value) === '') return null;
        $number = filter_var(trim($value), FILTER_VALIDATE_FLOAT);
        if ($number === false || $number < 0 || $number > 99.9) throw new DomainException($label . ' must be blank or a number from 0 to 99.9.');
        return (float)$number;
    };
    if (mb_strlen(trim($code)) > 30 || mb_strlen(trim($title)) > 150) throw new DomainException('Curriculum subject code or title is too long.');
    if (mb_strlen(trim($sourceReference)) > 255) throw new DomainException('Source reference must be at most 255 characters.');
    try {
        query('INSERT INTO curriculum_subject_definitions (curriculum_id,curriculum_subject_id,subject_code,subject_title,academic_units,lecture_hours,laboratory_hours,source_reference) VALUES (?,?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE subject_code=VALUES(subject_code),subject_title=VALUES(subject_title),academic_units=VALUES(academic_units),lecture_hours=VALUES(lecture_hours),laboratory_hours=VALUES(laboratory_hours),source_reference=VALUES(source_reference)',
            [$curriculumId,$curriculumSubjectId,trim($code),trim($title),(float)$unitValue,$normalizeHours($lectureHours,'Lecture hours'),$normalizeHours($laboratoryHours,'Laboratory hours'),trim($sourceReference) ?: null]);
    } catch (PDOException $e) {
        throw new DomainException('The curriculum-specific subject code is already used in this curriculum.');
    }
    curriculum_subject_require_review_after_edit($curriculumId,$curriculumSubjectId);
    audit('curriculum_subject_definition_saved', (int)current_user()['user_id'], $curriculumSubjectId, json_encode(['curriculum_id'=>$curriculumId,'subject_code'=>trim($code)], JSON_THROW_ON_ERROR));
}

function curriculum_subject_remove(int $id): void {
    // Prevent removal if prerequisite references exist
    $refs = (int)query('SELECT COUNT(*) FROM subject_prerequisites WHERE target_curriculum_subject_id=? OR prerequisite_curriculum_subject_id=?', [$id,$id])->fetchColumn();
    if ($refs > 0) throw new DomainException('Cannot remove a curriculum subject that is used in prerequisite relationships.');
    $records = (int)query('SELECT COUNT(*) FROM student_subject_records WHERE curriculum_subject_id=?', [$id])->fetchColumn();
    if ($records > 0) throw new DomainException('Cannot remove a curriculum subject that has academic records.');
    query('DELETE FROM curriculum_subjects WHERE curriculum_subject_id=?', [$id]);
    audit('curriculum_subject_removed', (int)current_user()['user_id'], $id);
}

function prerequisites_for_curriculum(int $curriculumId): array {
    $targetIdentity = academic_identity_sql('ts', 'td', 'tcs');
    $prereqIdentity = academic_identity_sql('ps', 'pd', 'pcs');
    return query("SELECT sp.*, {$targetIdentity['code']} AS target_code, {$targetIdentity['title']} AS target_name, tcs.curriculum_year_level AS target_year, tcs.curriculum_semester AS target_semester,
        {$prereqIdentity['code']} AS prereq_code, {$prereqIdentity['title']} AS prereq_name, pcs.curriculum_year_level AS prereq_year, pcs.curriculum_semester AS prereq_semester
        FROM subject_prerequisites sp
        JOIN curriculum_subjects tcs ON tcs.curriculum_subject_id=sp.target_curriculum_subject_id
        JOIN subjects ts ON ts.subject_id=tcs.subject_id
        {$targetIdentity['join']}
        JOIN curriculum_subjects pcs ON pcs.curriculum_subject_id=sp.prerequisite_curriculum_subject_id
        JOIN subjects ps ON ps.subject_id=pcs.subject_id
        {$prereqIdentity['join']}
        WHERE sp.curriculum_id=? ORDER BY ts.subject_code, ps.subject_code", [$curriculumId])->fetchAll();
}

function prerequisites_list_by_target(int $curriculumId): array {
    $rows = prerequisites_for_curriculum($curriculumId);
    $map = [];
    foreach ($rows as $r) {
        $map[(int)$r['target_curriculum_subject_id']][] = $r;
    }
    return $map;
}

function has_circular_prerequisite(int $curriculumId, int $targetId, array $newPrereqIds, array $existingEdges): bool {
    // Build adjacency: target -> prereqs
    $adj = [];
    foreach ($existingEdges as $e) {
        $adj[(int)$e['target']][] = (int)$e['prereq'];
    }
    // apply new edges for target
    $adj[$targetId] = $newPrereqIds;
    // DFS cycle detection
    $state = []; // 0=unvisited,1=visiting,2=done
    $dfs = function($node) use (&$dfs, &$state, $adj): bool {
        $state[$node] = 1;
        foreach ($adj[$node] ?? [] as $nb) {
            if (($state[$nb] ?? 0) === 1) return true;
            if (($state[$nb] ?? 0) === 0 && $dfs($nb)) return true;
        }
        $state[$node] = 2;
        return false;
    };
    foreach (array_keys($adj) as $node) {
        if (($state[$node] ?? 0) === 0 && $dfs($node)) return true;
    }
    return false;
}

function set_prerequisites(int $curriculumId, int $targetCsId, array $prereqCsIds): void {
    if ($curriculumId <= 0 || $targetCsId <= 0) throw new DomainException('Invalid target subject.');
    // validate same curriculum
    $target = query('SELECT curriculum_id FROM curriculum_subjects WHERE curriculum_subject_id=?', [$targetCsId])->fetch();
    if (!$target || (int)$target['curriculum_id'] !== $curriculumId) throw new DomainException('Target subject does not belong to this curriculum.');
    $prereqCsIds = array_values(array_unique(array_map('intval', $prereqCsIds)));
    if (in_array($targetCsId, $prereqCsIds, true)) throw new DomainException('A subject cannot be its own prerequisite.');
    foreach ($prereqCsIds as $pid) {
        $p = query('SELECT curriculum_id FROM curriculum_subjects WHERE curriculum_subject_id=?', [$pid])->fetch();
        if (!$p || (int)$p['curriculum_id'] !== $curriculumId) throw new DomainException('Prerequisite subject does not belong to this curriculum.');
    }
    // existing edges excluding target
    $existing = query('SELECT target_curriculum_subject_id AS target, prerequisite_curriculum_subject_id AS prereq FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id<>?', [$curriculumId, $targetCsId])->fetchAll();
    $existingEdges = array_map(fn($r)=>['target'=>(int)$r['target'],'prereq'=>(int)$r['prereq']], $existing);
    if (has_circular_prerequisite($curriculumId, $targetCsId, $prereqCsIds, $existingEdges)) {
        throw new DomainException('The requested prerequisite relationship would create a circular dependency.');
    }
    $pdo = db(); $pdo->beginTransaction();
    try {
        $existingIds = query('SELECT prerequisite_curriculum_subject_id FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id=? ORDER BY prerequisite_curriculum_subject_id', [$curriculumId, $targetCsId])->fetchAll(PDO::FETCH_COLUMN);
        $sortedNewIds = $prereqCsIds;
        sort($existingIds); sort($sortedNewIds);
        query('DELETE FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id=?', [$curriculumId, $targetCsId]);
        foreach ($prereqCsIds as $pid) {
            query('INSERT INTO subject_prerequisites (curriculum_id, target_curriculum_subject_id, prerequisite_curriculum_subject_id) VALUES (?,?,?)',
                [$curriculumId, $targetCsId, $pid]);
        }
        if ($existingIds !== $sortedNewIds && (bool)query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='curriculum_subjects' AND column_name='prerequisite_verification_status'")->fetchColumn()) {
            query("UPDATE curriculum_subjects SET prerequisite_verification_status='UNVERIFIED', prerequisite_verified_by=NULL, prerequisite_verified_at=NULL, prerequisite_source_reference=NULL WHERE curriculum_subject_id=? AND curriculum_id=?", [$targetCsId, $curriculumId]);
        }
        audit('prerequisites_updated', (int)current_user()['user_id'], $targetCsId, json_encode($prereqCsIds));
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function import_curriculum_csv_parse(string $path): array {
    $handle = fopen($path, 'rb');
    if (!$handle) throw new DomainException('CSV file could not be read.');
    $versionLimit = (int)query("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='curriculums' AND column_name='curriculum_version'")->fetchColumn();
    $header = fgetcsv($handle);
    $format = $header === CURRICULUM_CSV_IDENTITY_HEADER ? 'identity' : ($header === CURRICULUM_CSV_LEGACY_HEADER ? 'legacy' : null);
    if ($format === null) {
        fclose($handle);
        throw new DomainException('CSV header must be either: ' . implode(',', CURRICULUM_CSV_LEGACY_HEADER) . ' or: ' . implode(',', CURRICULUM_CSV_IDENTITY_HEADER));
    }
    $rows = [];
    $seenMappings = [];
    while (($values = fgetcsv($handle)) !== false) {
        if ($values === [null] || (count($values) === 1 && trim((string)$values[0]) === '')) continue;
        $expectedColumns = $format === 'identity' ? 15 : 9;
        if (count($values) !== $expectedColumns) { $rows[] = ['errors'=>["Expected exactly {$expectedColumns} columns for the selected CSV header."], 'raw'=>$values]; continue; }
        if ($format === 'identity') {
            [$programCode,$curriculumName,$curriculumVersion,$year,$subjectCode,$subjectTitle,$units,$lectureHours,$laboratoryHours,$yearLevel,$semester,$classification,$prereqCodes,$prereqStatus,$sourceReference] = array_map('trim', $values);
        } else {
            [$programCode,$curriculumName,$year,$subjectCode,$yearLevel,$semester,$classification,$prereqCodes,$prereqStatus] = array_map('trim', $values);
            $curriculumVersion = $subjectTitle = $units = $lectureHours = $laboratoryHours = $sourceReference = '';
        }
        $errors = [];
        $program = $programCode === '' ? null : query('SELECT program_id,department_id FROM programs WHERE program_code=? AND is_active=1', [$programCode])->fetch();
        if (!$program) $errors[] = 'Program not found.';
        $subject = $subjectCode === '' ? null : query('SELECT subject_id,subject_name,units FROM subjects WHERE subject_code=? AND is_active=1', [$subjectCode])->fetch();
        if (!$subject && $format === 'legacy') $errors[] = 'Subject not found.';
        if ($format === 'identity') {
            if ($versionLimit < 1 || mb_strlen($curriculumVersion) > $versionLimit) $errors[] = 'Curriculum version exceeds the database column limit; migration 022 is required for the revised BSIT version.';
            if ($subjectTitle === '') $errors[] = 'Official subject title is required.';
            $unitValue = filter_var($units, FILTER_VALIDATE_FLOAT);
            if ($unitValue === false || $unitValue < 0 || $unitValue > 99.9) $errors[] = 'Academic units must be a number from 0 to 99.9.';
            foreach ([['lecture hours',$lectureHours],['laboratory hours',$laboratoryHours]] as [$label,$hours]) {
                if ($hours !== '') { $hourValue = filter_var($hours, FILTER_VALIDATE_FLOAT); if ($hourValue === false || $hourValue < 0 || $hourValue > 99.9) $errors[] = ucfirst($label) . ' must be blank or a number from 0 to 99.9.'; }
            }
            if ($sourceReference !== '' && mb_strlen($sourceReference) > 255) $errors[] = 'Source reference must be at most 255 characters.';
        }
        $mappingKey = $programCode . '|' . $curriculumName . '|' . $year . '|' . $subjectCode;
        if (isset($seenMappings[$mappingKey])) $errors[] = 'Duplicate curriculum subject mapping in the CSV.';
        $seenMappings[$mappingKey] = true;
        $yl = filter_var($yearLevel, FILTER_VALIDATE_INT);
        if ($yl === false || $yl < 1) $errors[] = 'Invalid year level.';
        if (!in_array($semester, ['1st Semester','2nd Semester','Summer','Midyear'], true)) $errors[] = 'Invalid semester.';
        if (!in_array($classification, ['required','elective'], true)) $errors[] = 'Invalid classification.';
        if (!in_array($prereqStatus, PREREQUISITE_VERIFICATION_STATES, true)) $errors[] = 'Invalid prerequisite verification status.';
        if ($prereqStatus === 'VERIFIED_NO_PREREQUISITES' && $prereqCodes !== '') $errors[] = 'VERIFIED_NO_PREREQUISITES cannot include prerequisite subject codes.';
        if ($prereqStatus === 'VERIFIED_WITH_PREREQUISITES' && $prereqCodes === '') $errors[] = 'VERIFIED_WITH_PREREQUISITES requires at least one prerequisite subject code.';
        $rows[] = [
            'program_code'=>$programCode,
            'curriculum_name'=>$curriculumName,
            'curriculum_version'=>$curriculumVersion,
            'effective_academic_year'=>$year,
            'subject_code'=>$subjectCode,
            'subject_title'=>$format === 'identity' ? $subjectTitle : (string)($subject['subject_name'] ?? ''),
            'academic_units'=>$format === 'identity' ? (float)$units : (float)($subject['units'] ?? 0),
            'lecture_hours'=>$format === 'identity' && $lectureHours !== '' ? (float)$lectureHours : null,
            'laboratory_hours'=>$format === 'identity' && $laboratoryHours !== '' ? (float)$laboratoryHours : null,
            'curriculum_year_level'=>$yl === false ? 0 : (int)$yl,
            'curriculum_semester'=>$semester,
            'classification'=>$classification,
            'prerequisite_subject_codes'=>$prereqCodes,
            'prerequisite_verification_status'=>$prereqStatus,
            'prerequisite_source_reference'=>$sourceReference ?: null,
            'program_id'=>$program ? (int)$program['program_id'] : null,
            'subject_id'=>$subject ? (int)$subject['subject_id'] : null,
            'subject_department_id'=>$program ? (int)$program['department_id'] : null,
            'identity_format'=>$format,
            'errors'=>$errors,
        ];
    }
    fclose($handle);
    return $rows;
}

function import_curriculum_commit(array $rows): array {
    $pdo = db(); $pdo->beginTransaction();
    $created = 0; $mapped = 0; $skipped = 0;
    try {
        // First create/find every curriculum and mapping so prerequisites can
        // reference a row that appears later in the CSV.
        $curriculumCache = [];
        $mappingCache = [];
        foreach ($rows as $row) {
            if (!empty($row['errors'])) { $skipped++; continue; }
            $key = $row['program_id'] . '|' . $row['curriculum_name'] . '|' . $row['effective_academic_year'];
            if (!isset($curriculumCache[$key])) {
                $existing = query('SELECT curriculum_id FROM curriculums WHERE program_id=? AND curriculum_name=? AND (effective_academic_year <=> ?)', [$row['program_id'], $row['curriculum_name'], $row['effective_academic_year']])->fetch();
                if ($existing) {
                    $curriculumCache[$key] = (int)$existing['curriculum_id'];
                } else {
                    query('INSERT INTO curriculums (program_id, curriculum_name, curriculum_version, effective_academic_year, is_active) VALUES (?,?,?,?,1)', [$row['program_id'], $row['curriculum_name'], $row['curriculum_version'] ?: null, $row['effective_academic_year'] ?: null]);
                    $curriculumCache[$key] = (int)$pdo->lastInsertId();
                    $created++;
                }
            }
            $curriculumId = $curriculumCache[$key];
            // A 15-column identity import may introduce a new global subject code,
            // or reuse the stable subject row while storing curriculum-specific
            // title/units in curriculum_subject_definitions.
            if (!$row['subject_id']) {
                $registeredSubject = subject_identity_find((int)$row['program_id'],(string)$row['subject_code'],(string)$row['subject_title'],(float)$row['academic_units']);
                if ($registeredSubject !== null) {
                    $row['subject_id'] = $registeredSubject;
                }
            }
            if (!$row['subject_id']) {
                try {
                    query('INSERT INTO subjects (subject_code, subject_name, units, department_id) VALUES (?,?,?,?)', [$row['subject_code'], $row['subject_title'], $row['academic_units'], $row['subject_department_id']]);
                    $row['subject_id'] = (int)$pdo->lastInsertId();
                } catch (PDOException $e) {
                    $existingSubject = query('SELECT subject_id FROM subjects WHERE subject_code=? AND is_active=1', [$row['subject_code']])->fetch();
                    if (!$existingSubject) throw new DomainException('Subject code could not be created safely: ' . $row['subject_code']);
                    $row['subject_id'] = (int)$existingSubject['subject_id'];
                }
            }
            // Student petition availability also requires the legacy program link.
            // Re-imports repair missing links without changing stable subject IDs.
            try {
                query('INSERT IGNORE INTO subject_programs (subject_id, program_id) VALUES (?,?)',
                    [$row['subject_id'], $row['program_id']]);
            } catch(PDOException $error) {
                if(subject_identity_duplicate_error($error))throw new DomainException('This subject already exists.');
                throw $error;
            }
            subject_identity_reserve((int)$row['program_id'],(string)$row['subject_code'],(string)$row['subject_title'],(float)$row['academic_units'],(int)$row['subject_id']);
            // subject mapping
            $existingCs = query('SELECT curriculum_subject_id FROM curriculum_subjects WHERE curriculum_id=? AND subject_id=?', [$curriculumId, $row['subject_id']])->fetch();
            if ($existingCs) {
                $csId = (int)$existingCs['curriculum_subject_id'];
            } else {
                query('INSERT INTO curriculum_subjects (curriculum_id, subject_id, curriculum_year_level, curriculum_semester, subject_classification) VALUES (?,?,?,?,?)',
                    [$curriculumId, $row['subject_id'], $row['curriculum_year_level'], $row['curriculum_semester'], $row['classification']]);
                $csId = (int)$pdo->lastInsertId();
                $mapped++;
            }
            $mappingCache[$key . '|' . $row['subject_code']] = ['curriculum_id'=>$curriculumId, 'curriculum_subject_id'=>$csId, 'row'=>$row];
            if ($row['identity_format'] === 'identity') {
                query('INSERT INTO curriculum_subject_definitions (curriculum_id,curriculum_subject_id,subject_code,subject_title,academic_units,lecture_hours,laboratory_hours,source_reference) VALUES (?,?,?,?,?,?,?,?)
                    ON DUPLICATE KEY UPDATE subject_code=VALUES(subject_code),subject_title=VALUES(subject_title),academic_units=VALUES(academic_units),lecture_hours=VALUES(lecture_hours),laboratory_hours=VALUES(laboratory_hours),source_reference=VALUES(source_reference)',
                    [$curriculumId,$csId,$row['subject_code'],$row['subject_title'],$row['academic_units'],$row['lecture_hours'],$row['laboratory_hours'],$row['prerequisite_source_reference']]);
            }
        }
        foreach ($mappingCache as $entry) {
            $row = $entry['row'];
            $curriculumId = (int)$entry['curriculum_id'];
            $csId = (int)$entry['curriculum_subject_id'];
            // Resolve prerequisite codes only within this curriculum.
            $prereqIds = [];
            if ($row['prerequisite_subject_codes'] !== '') {
                foreach (explode(';', $row['prerequisite_subject_codes']) as $code) {
                    $code = trim($code);
                    if ($code === '') continue;
                    $prereq = $mappingCache[$row['program_id'] . '|' . $row['curriculum_name'] . '|' . $row['effective_academic_year'] . '|' . $code] ?? null;
                    if (!$prereq) throw new DomainException('Prerequisite subject ' . $code . ' is not mapped to the same curriculum in the import.');
                    $prereqIds[] = (int)$prereq['curriculum_subject_id'];
                }
            }
            if ($prereqIds) {
                $existingEdges = query('SELECT target_curriculum_subject_id AS target, prerequisite_curriculum_subject_id AS prereq FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id<>?', [$curriculumId, $csId])->fetchAll();
                $existingEdges = array_map(fn($r)=>['target'=>(int)$r['target'],'prereq'=>(int)$r['prereq']], $existingEdges);
                if (has_circular_prerequisite($curriculumId, $csId, $prereqIds, $existingEdges)) throw new DomainException('Circular prerequisite relationship detected for ' . $row['subject_code'] . '.');
            }
            query('DELETE FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id=?', [$curriculumId, $csId]);
            foreach ($prereqIds as $pid) query('INSERT INTO subject_prerequisites (curriculum_id, target_curriculum_subject_id, prerequisite_curriculum_subject_id) VALUES (?,?,?)', [$curriculumId, $csId, $pid]);
            query('UPDATE curriculum_subjects SET prerequisite_verification_status=?, prerequisite_verified_by=NULL, prerequisite_verified_at=NULL, prerequisite_source_reference=? WHERE curriculum_subject_id=? AND curriculum_id=?', [$row['prerequisite_verification_status'], $row['prerequisite_source_reference'], $csId, $curriculumId]);
        }
        audit('curriculum_import', (int)current_user()['user_id'], null, json_encode(['created'=>$created,'mapped'=>$mapped,'skipped'=>$skipped]));
        $pdo->commit();
        return ['created'=>$created,'mapped'=>$mapped,'skipped'=>$skipped];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function prerequisite_verification_label(string $status): string {
    return match ($status) {
        'VERIFIED_NO_PREREQUISITES' => 'Verified: No Prerequisites',
        'VERIFIED_WITH_PREREQUISITES' => 'Verified: Prerequisites Present',
        default => 'Unverified',
    };
}

function set_prerequisite_verification(int $curriculumId, int $targetCsId, string $status, ?string $sourceReference = null): void {
    $capabilities = academic_schema_capabilities();
    if (!$capabilities['curriculum_subject_definitions'] || !(bool)query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='curriculum_subjects' AND column_name='prerequisite_verification_status'")->fetchColumn()) throw new DomainException('Prerequisite verification requires migration 020 before it can be changed.');
    $actor = current_user();
    if (!$actor || $actor['role'] !== 'superadmin') throw new DomainException('Only authorized Super Admin users can verify prerequisites.');
    if (!in_array($status, PREREQUISITE_VERIFICATION_STATES, true)) throw new DomainException('Invalid prerequisite verification status.');
    $actorProfile = profile($actor);
    $target = query('SELECT cs.curriculum_subject_id, (SELECT COUNT(*) FROM subject_prerequisites sp WHERE sp.curriculum_id=cs.curriculum_id AND sp.target_curriculum_subject_id=cs.curriculum_subject_id) AS prerequisite_count FROM curriculum_subjects cs WHERE cs.curriculum_id=? AND cs.curriculum_subject_id=?', [$curriculumId, $targetCsId])->fetch();
    if (!$target) throw new DomainException('Target subject does not belong to this curriculum.');
    $count = (int)$target['prerequisite_count'];
    if ($status === 'VERIFIED_NO_PREREQUISITES' && $count > 0) throw new DomainException('A subject with prerequisite relationships cannot be marked as having no prerequisites.');
    if ($status === 'VERIFIED_WITH_PREREQUISITES' && $count === 0) throw new DomainException('Add at least one prerequisite relationship before marking prerequisites as verified.');
    $sourceReference = $sourceReference !== null ? trim($sourceReference) : null;
    if ($sourceReference !== null && mb_strlen($sourceReference) > 255) throw new DomainException('Source reference must be at most 255 characters.');
    query('UPDATE curriculum_subjects SET prerequisite_verification_status=?, prerequisite_verified_by=?, prerequisite_verified_at=UTC_TIMESTAMP(), prerequisite_source_reference=? WHERE curriculum_id=? AND curriculum_subject_id=?', [$status, (int)$actorProfile['employee_id'], $sourceReference ?: null, $curriculumId, $targetCsId]);
    audit('prerequisite_verification_updated', (int)$actor['user_id'], $targetCsId, json_encode(['status'=>$status,'source_reference'=>$sourceReference], JSON_THROW_ON_ERROR));
}

/** Save a subject's prerequisite definition and current-term petition availability together. */
function save_direct_subject_prerequisite_management(int $programId, int $curriculumId, int $targetCsId, array $prerequisiteIds, string $hasPrerequisites, string $sourceReference, bool $academicAccuracyConfirmed, ?int $semesterId = null, ?int $acceptsPetitions = null): void {
    $actor = current_user();
    if (!$actor || ($actor['role'] ?? '') !== 'superadmin') throw new DomainException('Only an authorized Super Admin can update subject prerequisites.');
    if ($programId < 1 || $curriculumId < 1 || $targetCsId < 1) throw new DomainException('Select a valid subject.');
    if (!in_array($hasPrerequisites, ['yes','no'], true)) throw new DomainException('Choose whether this subject has prerequisites.');
    if (!$academicAccuracyConfirmed) throw new DomainException('Confirm that the prerequisite information matches the official academic source.');
    $sourceReference = trim($sourceReference);
    if ($sourceReference === '' || mb_strlen($sourceReference) > 255) throw new DomainException('Provide an official source reference (up to 255 characters).');
    $rawIds = array_map('intval', $prerequisiteIds);
    if (count($rawIds) !== count(array_unique($rawIds))) throw new DomainException('A prerequisite subject was selected more than once.');
    $prerequisiteIds = array_values($rawIds);
    if ($hasPrerequisites === 'yes' && !$prerequisiteIds) throw new DomainException('Select at least one prerequisite subject.');
    if ($hasPrerequisites === 'no' && $prerequisiteIds) throw new DomainException('Remove selected prerequisites before confirming that none are required.');
    if (in_array($targetCsId, $prerequisiteIds, true)) throw new DomainException('A subject cannot be its own prerequisite.');
    $targetOwner = query('SELECT c.program_id FROM curriculum_subjects cs JOIN curriculums c ON c.curriculum_id=cs.curriculum_id WHERE cs.curriculum_id=? AND cs.curriculum_subject_id=?', [$curriculumId,$targetCsId])->fetchColumn();
    if ($targetOwner === false || (int)$targetOwner !== $programId) throw new DomainException('The selected subject does not belong to this academic program.');
    foreach ($prerequisiteIds as $id) {
        $owner = query('SELECT c.program_id FROM curriculum_subjects cs JOIN curriculums c ON c.curriculum_id=cs.curriculum_id WHERE cs.curriculum_id=? AND cs.curriculum_subject_id=?',[$curriculumId,$id])->fetchColumn();
        if ($owner === false || (int)$owner !== $programId) throw new DomainException('Choose prerequisites from this subject’s academic program and exact subject set.');
    }
    $existing = query('SELECT target_curriculum_subject_id AS target,prerequisite_curriculum_subject_id AS prereq FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id<>?',[$curriculumId,$targetCsId])->fetchAll();
    if (has_circular_prerequisite($curriculumId,$targetCsId,$prerequisiteIds,array_map(static fn(array $edge): array => ['target'=>(int)$edge['target'],'prereq'=>(int)$edge['prereq']],$existing))) {
        throw new DomainException('This selection would create a circular prerequisite relationship.');
    }
    if (($semesterId === null) !== ($acceptsPetitions === null) || ($acceptsPetitions !== null && !in_array($acceptsPetitions,[0,1],true))) throw new DomainException('Choose a valid petition availability for the selected term.');
    $profile = profile($actor);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $existingIds = query('SELECT prerequisite_curriculum_subject_id FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id=? ORDER BY prerequisite_curriculum_subject_id',[$curriculumId,$targetCsId])->fetchAll(PDO::FETCH_COLUMN);
        $oldIds = array_map('intval',$existingIds); $newIds = $prerequisiteIds;
        sort($oldIds); sort($newIds);
        query('DELETE FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id=?',[$curriculumId,$targetCsId]);
        foreach ($prerequisiteIds as $id) query('INSERT INTO subject_prerequisites (curriculum_id,target_curriculum_subject_id,prerequisite_curriculum_subject_id) VALUES (?,?,?)',[$curriculumId,$targetCsId,$id]);
        $state = $hasPrerequisites === 'yes' ? 'VERIFIED_WITH_PREREQUISITES' : 'VERIFIED_NO_PREREQUISITES';
        query('UPDATE curriculum_subjects SET prerequisite_verification_status=?,prerequisite_verified_by=?,prerequisite_verified_at=UTC_TIMESTAMP(),prerequisite_source_reference=? WHERE curriculum_id=? AND curriculum_subject_id=?',[$state,(int)$profile['employee_id'],$sourceReference,$curriculumId,$targetCsId]);
        if ($semesterId !== null) {
            $mapping = query('SELECT cs.subject_id FROM curriculum_subjects cs JOIN subject_programs sp ON sp.subject_id=cs.subject_id AND sp.program_id=? WHERE cs.curriculum_id=? AND cs.curriculum_subject_id=?',[$programId,$curriculumId,$targetCsId])->fetchColumn();
            if ($mapping === false || !query('SELECT 1 FROM semesters WHERE semester_id=? AND is_active=1',[$semesterId])->fetchColumn()) throw new DomainException('The selected subject or academic term is no longer available.');
            $current = query('SELECT is_regular_offered FROM subject_offerings WHERE subject_id=? AND semester_id=?',[(int)$mapping,$semesterId])->fetchColumn();
            $regular = $current === false ? 0 : (int)$current;
            query('INSERT INTO subject_offerings(subject_id,semester_id,accepts_petitions,is_regular_offered) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE accepts_petitions=VALUES(accepts_petitions)',[(int)$mapping,$semesterId,$acceptsPetitions,$regular]);
            audit('curriculum_subject_offering_updated',(int)$actor['user_id'],$targetCsId,json_encode(['program_id'=>$programId,'curriculum_id'=>$curriculumId,'semester_id'=>$semesterId,'accepts_petitions'=>$acceptsPetitions,'is_regular_offered'=>$regular],JSON_THROW_ON_ERROR));
        }
        audit('prerequisite_verification_updated',(int)$actor['user_id'],$targetCsId,json_encode(['program_id'=>$programId,'curriculum_id'=>$curriculumId,'status'=>$state,'source_reference'=>$sourceReference,'confirmed'=>$academicAccuracyConfirmed],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        if ($oldIds !== $newIds) audit('prerequisites_updated',(int)$actor['user_id'],$targetCsId,json_encode($prerequisiteIds,JSON_THROW_ON_ERROR));
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Configure an existing program subject's term offering without creating catalog identities. */
function set_curriculum_subject_petition_offering(int $curriculumId, int $curriculumSubjectId, int $semesterId, int $acceptsPetitions, int $isRegularOffered): void {
    $actor = current_user();
    if (!$actor || ($actor['role'] ?? '') !== 'superadmin') throw new DomainException('Only an authorized Super Admin can change petition subject availability.');
    if ($curriculumId < 1 || $curriculumSubjectId < 1 || $semesterId < 1 || !in_array($acceptsPetitions, [0,1], true) || !in_array($isRegularOffered, [0,1], true)) {
        throw new DomainException('Select a valid subject term and availability state.');
    }
    $subject = query('SELECT cs.subject_id,c.program_id FROM curriculum_subjects cs JOIN curriculums c ON c.curriculum_id=cs.curriculum_id JOIN subject_programs sp ON sp.subject_id=cs.subject_id AND sp.program_id=c.program_id WHERE cs.curriculum_id=? AND cs.curriculum_subject_id=?', [$curriculumId,$curriculumSubjectId])->fetch();
    if (!$subject) throw new DomainException('The exact subject identity is not mapped to this curriculum program. No subject was changed.');
    if (!query('SELECT 1 FROM semesters WHERE semester_id=? AND is_active=1',[$semesterId])->fetchColumn()) throw new DomainException('Choose an active academic term.');
    $pdo = db();
    $pdo->beginTransaction();
    try {
        query('INSERT INTO subject_offerings(subject_id,semester_id,accepts_petitions,is_regular_offered) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE accepts_petitions=VALUES(accepts_petitions),is_regular_offered=VALUES(is_regular_offered)', [(int)$subject['subject_id'],$semesterId,$acceptsPetitions,$isRegularOffered]);
        audit('curriculum_subject_offering_updated',(int)$actor['user_id'],$curriculumSubjectId,json_encode(['curriculum_id'=>$curriculumId,'subject_id'=>(int)$subject['subject_id'],'semester_id'=>$semesterId,'accepts_petitions'=>$acceptsPetitions,'is_regular_offered'=>$isRegularOffered],JSON_THROW_ON_ERROR));
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function curriculums_for_program(int $programId, bool $activeOnly = true): array {
    if ($programId <= 0) return [];
    $sql = 'SELECT curriculum_id, curriculum_name, curriculum_version, effective_academic_year, is_active FROM curriculums WHERE program_id=?';
    $params = [$programId];
    if ($activeOnly) { $sql .= ' AND is_active=1'; }
    $sql .= ' ORDER BY curriculum_name, effective_academic_year';
    $rows = query($sql, $params)->fetchAll();
    if (!$activeOnly) return $rows;
    return array_values(array_filter($rows, static function (array $row): bool {
        $isImport = (bool)query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='curriculum_document_imports'")->fetchColumn()
            && (bool)query('SELECT 1 FROM curriculum_document_imports WHERE curriculum_id=? LIMIT 1', [(int)$row['curriculum_id']])->fetchColumn();
        return !$isImport || curriculum_activation_issues((int)$row['curriculum_id']) === [];
    }));
}

/** Migration 024 capability check; this feature remains closed until the additive migration is installed. */
function academic_foundation_schema_ready(): bool {
    foreach (['curriculum_applicable_cohorts','student_academic_profiles','semesters'] as $table) {
        if (!query('SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?', [$table])->fetchColumn()) return false;
    }
    foreach (['admission_academic_year','admission_evidence_proof_id','curriculum_assignment_status','curriculum_assignment_source_reference','curriculum_assignment_verified_by','curriculum_assignment_verified_at',
        'standing_verification_status','fourth_year_standing_met','standing_evidence_proof_id','standing_source_reference','standing_verified_by','standing_verified_at','target_petition_semester'] as $column) {
        if (!query('SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?', ['student_academic_profiles',$column])->fetchColumn()) return false;
    }
    if (!query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='academic_proofs' AND column_name='evidence_purpose'")->fetchColumn()) return false;
    foreach (['review_status','source_reference','verified_by','verified_at'] as $column) {
        if (!query('SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?', ['curriculum_applicable_cohorts',$column])->fetchColumn()) return false;
    }
    foreach ([['semesters','semester'],['student_academic_profiles','target_petition_semester']] as [$table,$column]) {
        $type=query('SELECT column_type FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?',[$table,$column])->fetchColumn();
        if (!$type || !str_contains((string)$type,'Summer') || !str_contains((string)$type,'Midyear')) return false;
    }
    return (int)query('SELECT COUNT(*) FROM schema_versions WHERE version=24')->fetchColumn() === 1;
}

/** Require an explicitly configured employee-backed academic verifier. Empty configuration fails closed. */
function academic_foundation_verifier(): array {
    $actor = current_user();
    $allowed = array_values(array_filter(array_map('trim', explode(',', env('ACADEMIC_FOUNDATION_VERIFIER_ROLES', '')))));
    if (!$actor || !$allowed || !in_array((string)$actor['role'], $allowed, true)) throw new DomainException('Academic verification is unavailable until an authorized verifier role is configured.');
    $employeeId = query('SELECT employee_id FROM employees WHERE user_id=?', [(int)$actor['user_id']])->fetchColumn();
    if (!$employeeId) throw new DomainException('An employee account is required to verify academic records.');
    return ['user'=>$actor, 'employee_id'=>(int)$employeeId];
}

function academic_foundation_transaction(callable $operation): mixed {
    $pdo=db(); $owns=!$pdo->inTransaction(); $savepoint='academic_foundation_review';
    if($owns) $pdo->beginTransaction(); else $pdo->exec('SAVEPOINT '.$savepoint);
    try {
        $result=$operation();
        if($owns) $pdo->commit(); else $pdo->exec('RELEASE SAVEPOINT '.$savepoint);
        return $result;
    } catch(Throwable $error) {
        if($owns && $pdo->inTransaction()) $pdo->rollBack();
        elseif(!$owns) $pdo->exec('ROLLBACK TO SAVEPOINT '.$savepoint);
        throw $error;
    }
}

function student_curriculum_assignment_is_verified(array $profile, int $programId): bool {
    if (!academic_foundation_schema_ready() || (int)($profile['program_id'] ?? 0) !== $programId
        || ($profile['curriculum_assignment_status'] ?? '') !== 'VERIFIED' || empty($profile['admission_academic_year'])) return false;
    return (bool)query("SELECT 1 FROM curriculum_applicable_cohorts WHERE curriculum_id=? AND program_id=? AND admission_academic_year=? AND review_status='VERIFIED'",
        [(int)$profile['curriculum_id'],$programId,$profile['admission_academic_year']])->fetchColumn();
}

function student_curriculum_assignment_verify(int $studentId, int $curriculumId, string $admissionYear, string $source): void {
    if (!academic_foundation_schema_ready()) throw new DomainException('Migration 024 is required for verified curriculum assignment.');
    $verifier = academic_foundation_verifier();
    if (!preg_match('/^\d{4}-\d{4}$/D', $admissionYear) || trim($source)==='' || mb_strlen($source)>255) throw new DomainException('Admission academic year and source evidence are required.');
    $student = query('SELECT program_id FROM students WHERE student_id=? AND is_deleted=0',[$studentId])->fetch();
    if (!$student || !query("SELECT 1 FROM curriculum_applicable_cohorts WHERE curriculum_id=? AND program_id=? AND admission_academic_year=? AND review_status='VERIFIED'",[$curriculumId,(int)$student['program_id'],$admissionYear])->fetchColumn()) {
        throw new DomainException('No verified curriculum applicability mapping matches this student program and admission year.');
    }
    $proofId = query("SELECT proof_id FROM academic_proofs WHERE student_id=? AND verification_status='verified' AND evidence_purpose IN ('admission_cohort','curriculum_assignment') ORDER BY uploaded_at DESC LIMIT 1",[$studentId])->fetchColumn();
    if (!$proofId) throw new DomainException('Curriculum assignment requires verified admission or curriculum evidence belonging to this student.');
    academic_foundation_transaction(static function() use($curriculumId,$admissionYear,$source,$verifier,$studentId,$proofId):void {
        query('INSERT IGNORE INTO student_academic_profiles(student_id) VALUES(?)',[$studentId]);
        query("UPDATE student_academic_profiles SET curriculum_id=?,admission_academic_year=?,admission_evidence_proof_id=?,curriculum_assignment_status='VERIFIED',curriculum_assignment_source_reference=?,curriculum_assignment_verified_by=?,curriculum_assignment_verified_at=UTC_TIMESTAMP() WHERE student_id=?",
            [$curriculumId,$admissionYear,(int)$proofId,trim($source),(int)$verifier['employee_id'],$studentId]);
        audit('student_curriculum_assignment_verified',(int)$verifier['user']['user_id'],$studentId,json_encode(['curriculum_id'=>$curriculumId,'admission_academic_year'=>$admissionYear,'proof_id'=>(int)$proofId,'source_reference'=>trim($source)],JSON_THROW_ON_ERROR));
    });
}

function curriculum_cohort_verify(int $curriculumId, string $admissionYear, string $source): void {
    if(!academic_foundation_schema_ready()) throw new DomainException('Migration 024 is required for curriculum cohort applicability.');
    $verifier=academic_foundation_verifier();
    if(!preg_match('/^\d{4}-\d{4}$/D',$admissionYear)||trim($source)===''||mb_strlen($source)>255) throw new DomainException('A valid admission academic year and source are required.');
    $curriculum=query('SELECT program_id FROM curriculums WHERE curriculum_id=?',[$curriculumId])->fetchColumn();
    if(!$curriculum) throw new DomainException('Curriculum not found.');
    academic_foundation_transaction(static function() use($curriculumId,$curriculum,$admissionYear,$source,$verifier):void {
        query("INSERT INTO curriculum_applicable_cohorts(curriculum_id,program_id,admission_academic_year,review_status,source_reference,verified_by,verified_at) VALUES(?,?,?,'VERIFIED',?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE program_id=VALUES(program_id),review_status='VERIFIED',source_reference=VALUES(source_reference),verified_by=VALUES(verified_by),verified_at=UTC_TIMESTAMP()",
            [$curriculumId,(int)$curriculum,$admissionYear,trim($source),(int)$verifier['employee_id']]);
        audit('curriculum_admission_cohort_verified',(int)$verifier['user']['user_id'],$curriculumId,json_encode(['admission_academic_year'=>$admissionYear,'source_reference'=>trim($source)],JSON_THROW_ON_ERROR));
    });
}

function student_fourth_year_standing_verify(int $studentId, bool $met, int $proofId, string $source): void {
    if (!academic_foundation_schema_ready()) throw new DomainException('Migration 024 is required for verified academic standing.');
    $verifier=academic_foundation_verifier();
    if (trim($source)==='' || mb_strlen($source)>255) throw new DomainException('A source reference is required.');
    if (!query("SELECT 1 FROM academic_proofs WHERE proof_id=? AND student_id=? AND verification_status='verified' AND evidence_purpose='fourth_year_standing'",[$proofId,$studentId])->fetchColumn()) throw new DomainException('Standing requires verified Fourth Year Standing evidence belonging to this student.');
    academic_foundation_transaction(static function() use($studentId,$met,$proofId,$source,$verifier):void {
        $updated=query("UPDATE student_academic_profiles SET standing_verification_status='VERIFIED',fourth_year_standing_met=?,standing_evidence_proof_id=?,standing_source_reference=?,standing_verified_by=?,standing_verified_at=UTC_TIMESTAMP() WHERE student_id=?",
            [$met?1:0,$proofId,trim($source),(int)$verifier['employee_id'],$studentId]);
        if($updated->rowCount()!==1) throw new DomainException('A student academic profile must exist before standing can be verified.');
        audit('student_fourth_year_standing_verified',(int)$verifier['user']['user_id'],$studentId,json_encode(['met'=>$met,'proof_id'=>$proofId,'source_reference'=>trim($source)],JSON_THROW_ON_ERROR));
    });
}

function curriculum_is_applicable_for_program(int $curriculumId, int $programId): bool {
    if ($curriculumId <= 0 || $programId <= 0) return false;
    if (!academic_foundation_schema_ready()) return false;
    $row = query('SELECT curriculum_id FROM curriculums WHERE curriculum_id=? AND program_id=? AND is_active=1', [$curriculumId,$programId])->fetchColumn();
    if (!$row) return false;
    $isImport = (bool)query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='curriculum_document_imports'")->fetchColumn()
        && (bool)query('SELECT 1 FROM curriculum_document_imports WHERE curriculum_id=? LIMIT 1', [$curriculumId])->fetchColumn();
    if (!query("SELECT 1 FROM curriculum_applicable_cohorts WHERE curriculum_id=? AND program_id=? AND review_status='VERIFIED' LIMIT 1",[$curriculumId,$programId])->fetchColumn()) return false;
    return !$isImport || curriculum_activation_issues($curriculumId) === [];
}

function student_academic_profile_get(int $studentId): ?array {
    if ($studentId <= 0) return null;
    $row = query('SELECT sap.*, c.curriculum_name, c.curriculum_version, c.effective_academic_year, c.program_id,
        p.program_code, p.program_name
        FROM student_academic_profiles sap
        LEFT JOIN curriculums c ON c.curriculum_id=sap.curriculum_id
        LEFT JOIN programs p ON p.program_id=c.program_id
        WHERE sap.student_id=?', [$studentId])->fetch();
    return $row ?: null;
}

function curriculum_subjects_for_target(int $curriculumId, int $yearLevel, string $semester): array {
    if ($curriculumId <= 0) return [];
    $identity = academic_identity_sql('s', 'd', 'cs');
    $definitionFields = $identity['join'] !== '' ? 'd.lecture_hours, d.laboratory_hours' : 'NULL AS lecture_hours, NULL AS laboratory_hours';
    return query("SELECT cs.curriculum_subject_id, cs.curriculum_year_level, cs.curriculum_semester, cs.subject_classification,
        {$identity['code']} AS subject_code, {$identity['title']} AS subject_name,
        {$identity['units']} AS units, {$definitionFields}
        FROM curriculum_subjects cs JOIN subjects s ON s.subject_id=cs.subject_id
        {$identity['join']}
        WHERE cs.curriculum_id=? AND cs.curriculum_year_level=? AND cs.curriculum_semester=?
        ORDER BY {$identity['code']}", [$curriculumId, $yearLevel, $semester])->fetchAll();
}

function subject_prerequisite_display(int $curriculumId, int $targetCsId): array {
    $rows = direct_prerequisites($curriculumId, $targetCsId);
    $status = (bool)query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='curriculum_subjects' AND column_name='prerequisite_verification_status'")->fetchColumn()
        ? query('SELECT prerequisite_verification_status FROM curriculum_subjects WHERE curriculum_id=? AND curriculum_subject_id=?', [$curriculumId, $targetCsId])->fetchColumn()
        : 'UNVERIFIED';
    if (!in_array($status, PREREQUISITE_VERIFICATION_STATES, true)) $status = 'UNVERIFIED';
    return ['status' => $status, 'label' => prerequisite_verification_label($status), 'items' => $rows];
}

/**
 * Policy-neutral explanation for a student academic resolution state.
 * Presentation only: this does not change eligibility or assignment policy.
 */
function student_academic_resolution_message(string $state): string {
    return match ($state) {
        'profile_missing' => 'Your student academic profile is unavailable. Contact the academic office.',
        'profile_incomplete' => 'Your student academic profile is incomplete. Contact the academic office.',
        'profile_mismatch' => 'Your selected subject identity does not match your academic program. Contact the academic office for a targeted identity review.',
        default => 'Your academic information could not be resolved. Contact the academic office.',
    };
}

/**
 * Resolve the authenticated student's program and optional academic profile.
 * Petition availability must not depend on profile-level target preferences.
 */
function student_petition_profile(int $studentId): array {
    $student = query('SELECT s.student_id, s.program_id, s.year_level, p.program_code, p.program_name
        FROM students s JOIN programs p ON p.program_id=s.program_id
        WHERE s.student_id=? AND s.is_deleted=0', [$studentId])->fetch();
    if (!$student) return ['student' => null, 'profile' => null, 'state' => 'profile_missing'];
    $profile = student_academic_profile_get($studentId);
    return ['student' => $student, 'profile' => $profile, 'state' => 'ready'];
}

function curriculum_academic_note_scope_schema_ready(): bool {
    static $ready = null;
    if ($ready !== null) return $ready;
    $requiredColumns = ['applicability_status','scope_source_reference','scope_reviewed_by','scope_reviewed_at'];
    foreach ($requiredColumns as $column) {
        if (!query('SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?', ['curriculum_academic_notes',$column])->fetchColumn()) return $ready = false;
    }
    foreach (['curriculum_academic_note_subjects'] as $table) {
        if (!query('SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?',[$table])->fetchColumn()) return $ready = false;
    }
    return $ready = true;
}

/** True means this reviewed note still blocks this exact subject's petition. */
function curriculum_academic_note_scope_blocks_subject(string $scope, bool $mappedToSubject, bool $reviewedText, bool $mappedRequirementVerified): bool {
    return match ($scope) {
        // An unresolved note remains stored for an authorized applicability
        // decision, but cannot be treated as a curriculum-wide restriction.
        'UNREVIEWED' => false,
        'GLOBAL' => true,
        'SUBJECTS' => $mappedToSubject,
        'RESOLVED' => !$reviewedText || ($mappedToSubject && !$mappedRequirementVerified),
        'INFORMATIONAL' => false,
        default => true,
    };
}

function curriculum_academic_notes_for_review(int $curriculumId): array {
    if ($curriculumId <= 0 || !curriculum_academic_note_scope_schema_ready()) return [];
    $notes = query('SELECT note_id,curriculum_id,note_text,source_reference,review_status,applicability_status,scope_source_reference
        FROM curriculum_academic_notes WHERE curriculum_id=? ORDER BY note_id',[$curriculumId])->fetchAll();
    foreach ($notes as &$note) {
        $noteId = (int)$note['note_id'];
        $note['mapped_subject_ids'] = array_map('intval',query('SELECT curriculum_subject_id FROM curriculum_academic_note_subjects WHERE note_id=? AND curriculum_id=? ORDER BY curriculum_subject_id',[$noteId,$curriculumId])->fetchAll(PDO::FETCH_COLUMN));
    }
    unset($note);
    return $notes;
}

/** Authorized academic-verifier decision for curriculum-note meaning and exact applicability. */
function curriculum_academic_note_scope_review(int $curriculumId, int $noteId, string $scope, array $subjectIds, string $sourceReference, bool $confirmTextReview): void {
    if (!curriculum_academic_note_scope_schema_ready()) throw new DomainException('Migration 028 is required before curriculum note scope can be reviewed.');
    if ($curriculumId <= 0 || $noteId <= 0) throw new DomainException('Select a valid curriculum note.');
    $allowedScopes = ['UNREVIEWED','GLOBAL','SUBJECTS','RESOLVED','INFORMATIONAL'];
    if (!in_array($scope,$allowedScopes,true)) throw new DomainException('Select a supported note applicability decision.');
    $subjectIds = array_map('intval',$subjectIds);
    if (in_array(0,$subjectIds,true)) throw new DomainException('Select valid subject identities.');
    $uniqueSubjectIds = array_values(array_unique($subjectIds));
    if (count($uniqueSubjectIds) !== count($subjectIds)) throw new DomainException('Remove duplicate subject identities from the review.');
    if (in_array($scope,['SUBJECTS','RESOLVED'],true) && !$uniqueSubjectIds) throw new DomainException('Select at least one affected subject identity.');
    if (!in_array($scope,['SUBJECTS','RESOLVED'],true) && $uniqueSubjectIds) throw new DomainException('Subject mappings are only used for subject-scoped decisions.');
    $sourceReference = trim($sourceReference);
    if ($scope !== 'UNREVIEWED' && ($sourceReference === '' || mb_strlen($sourceReference) > 255)) throw new DomainException('An official source or review reference up to 255 characters is required.');
    $verifier = academic_foundation_verifier();
    academic_foundation_transaction(static function() use($curriculumId,$noteId,$scope,$uniqueSubjectIds,$sourceReference,$confirmTextReview,$verifier):void {
        $note = query('SELECT note_id,review_status FROM curriculum_academic_notes WHERE note_id=? AND curriculum_id=? FOR UPDATE',[$noteId,$curriculumId])->fetch();
        if (!$note) throw new DomainException('The selected note does not belong to this curriculum.');
        foreach ($uniqueSubjectIds as $subjectId) {
            if (!query('SELECT 1 FROM curriculum_subjects WHERE curriculum_id=? AND curriculum_subject_id=?',[$curriculumId,$subjectId])->fetchColumn()) {
                throw new DomainException('Every selected subject must belong to the note curriculum.');
            }
        }
        $textReviewed = $confirmTextReview || $note['review_status'] === 'VERIFIED';
        if (in_array($scope,['RESOLVED','INFORMATIONAL'],true) && !$textReviewed) {
            throw new DomainException('Review the note against its official source before marking it resolved or informational.');
        }
        if ($scope === 'RESOLVED') {
            foreach ($uniqueSubjectIds as $subjectId) {
                if (!query("SELECT 1 FROM curriculum_subject_requirements WHERE curriculum_id=? AND curriculum_subject_id=? AND review_status='VERIFIED' AND source_reference=? LIMIT 1",[$curriculumId,$subjectId,$sourceReference])->fetchColumn()) {
                    throw new DomainException('Resolved notes require a verified subject-specific requirement with the same official source reference for every mapped subject.');
                }
            }
        }
        if ($confirmTextReview) {
            query("UPDATE curriculum_academic_notes SET review_status='VERIFIED',reviewed_by=?,reviewed_at=UTC_TIMESTAMP() WHERE note_id=? AND curriculum_id=?",
                [(int)$verifier['employee_id'],$noteId,$curriculumId]);
        }
        query('DELETE FROM curriculum_academic_note_subjects WHERE note_id=? AND curriculum_id=?',[$noteId,$curriculumId]);
        foreach ($uniqueSubjectIds as $subjectId) {
            query('INSERT INTO curriculum_academic_note_subjects(note_id,curriculum_id,curriculum_subject_id) VALUES(?,?,?)',[$noteId,$curriculumId,$subjectId]);
        }
        $reviewed = $scope === 'UNREVIEWED' ? null : (int)$verifier['employee_id'];
        query('UPDATE curriculum_academic_notes SET applicability_status=?,scope_source_reference=?,scope_reviewed_by=?,scope_reviewed_at=? WHERE note_id=? AND curriculum_id=?',
            [$scope,$scope === 'UNREVIEWED' ? null : $sourceReference,$reviewed,$reviewed === null ? null : gmdate('Y-m-d H:i:s'),$noteId,$curriculumId]);
        audit('curriculum_academic_note_scope_reviewed',(int)$verifier['user']['user_id'],$noteId,json_encode([
            'curriculum_id'=>$curriculumId,'applicability_status'=>$scope,'curriculum_subject_ids'=>$uniqueSubjectIds,
            'scope_source_reference'=>$scope === 'UNREVIEWED' ? null : $sourceReference,'text_review_confirmed'=>$confirmTextReview,
        ],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
    });
}

function curriculum_academic_note_subject_blockers(int $curriculumId, int $curriculumSubjectId): array {
    if (!curriculum_academic_note_scope_schema_ready()) {
        // Preserve legacy notes pending a scoped review, but do not apply an
        // unknown policy to every subject without evidence of applicability.
        return [];
    }
    $notes = query('SELECT note_id,review_status,applicability_status,scope_source_reference FROM curriculum_academic_notes WHERE curriculum_id=? ORDER BY note_id',[$curriculumId])->fetchAll();
    $reasons = [];
    foreach ($notes as $note) {
        $noteId = (int)$note['note_id'];
        $mapped = (bool)query('SELECT 1 FROM curriculum_academic_note_subjects WHERE note_id=? AND curriculum_id=? AND curriculum_subject_id=?',[$noteId,$curriculumId,$curriculumSubjectId])->fetchColumn();
        $mappingCount = (int)query('SELECT COUNT(*) FROM curriculum_academic_note_subjects WHERE note_id=? AND curriculum_id=?',[$noteId,$curriculumId])->fetchColumn();
        $sourceReference = (string)($note['scope_source_reference'] ?? '');
        $verifiedRequirement = $mapped && $sourceReference !== '' && (bool)query("SELECT 1 FROM curriculum_subject_requirements WHERE curriculum_id=? AND curriculum_subject_id=? AND review_status='VERIFIED' AND source_reference=? LIMIT 1",[$curriculumId,$curriculumSubjectId,$sourceReference])->fetchColumn();
        if (curriculum_academic_note_scope_blocks_subject((string)$note['applicability_status'],$mapped,$note['review_status']==='VERIFIED',$verifiedRequirement)
            || (in_array($note['applicability_status'],['SUBJECTS','RESOLVED'],true) && $mappingCount===0)) {
            $reasons[] = match ($note['applicability_status']) {
                'SUBJECTS' => 'An academic note applies to this subject and remains pending implementation or authorized review.',
                'RESOLVED' => 'The subject-specific resolution for an academic note is incomplete.',
                'INFORMATIONAL' => 'A curriculum source note has not been confirmed as reviewed against its official source.',
                'GLOBAL' => 'A curriculum-wide academic requirement remains in force for this subject.',
                default => 'A curriculum source note has unresolved scope; an authorized academic reviewer must determine which subjects it affects.',
            };
        }
    }
    return array_values(array_unique($reasons));
}

/**
 * Evaluate academic requirements for one curriculum subject. Academic records
 * count only when both the result and the record are verified by staff.
 */
function student_curriculum_subject_eligibility(int $studentId, int $curriculumId, int $targetCsId): array {
    $target = query("SELECT cs.curriculum_subject_id,cs.curriculum_id,cs.prerequisite_verification_status,c.program_id
        FROM curriculum_subjects cs JOIN curriculums c ON c.curriculum_id=cs.curriculum_id
        JOIN students st ON st.student_id=? AND st.is_deleted=0 AND st.program_id=c.program_id
        WHERE cs.curriculum_subject_id=? AND cs.curriculum_id=?", [$studentId,$targetCsId,$curriculumId])->fetch();
    if (!$target) return ['eligible'=>false,'status'=>'blocked','reasons'=>['The subject identity is not mapped to the student\'s academic program.'],'missing'=>[]];
    $reasons = [];
    $missing = [];
    if (!curriculum_subject_identity_is_reviewed($curriculumId,$targetCsId)) $reasons[] = 'The curriculum-specific subject identity has not been academically verified.';
    if (!curriculum_subject_identity_is_unambiguous_for_program((int)$target['program_id'],$targetCsId)) $reasons[] = 'This subject code has multiple curriculum-specific identities in the program. An authorized administrator must resolve the exact applicable identity.';
    $reasons = array_merge($reasons,curriculum_academic_note_subject_blockers($curriculumId,$targetCsId));
    $verification = (string)($target['prerequisite_verification_status'] ?? 'UNVERIFIED');
    if ($verification === 'UNVERIFIED') $reasons[] = 'Prerequisite information for this subject has not been academically verified.';
    elseif (!in_array($verification, ['VERIFIED_NO_PREREQUISITES','VERIFIED_WITH_PREREQUISITES'], true)) $reasons[] = 'Prerequisite verification status is invalid.';
    $prerequisiteCount = (int)query('SELECT COUNT(*) FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id=?', [$curriculumId,$targetCsId])->fetchColumn();
    $targetEdges = query('SELECT curriculum_id,target_curriculum_subject_id,prerequisite_curriculum_subject_id FROM subject_prerequisites WHERE target_curriculum_subject_id=?',[$targetCsId])->fetchAll();
    foreach ($targetEdges as $edge) {
        $belongs = (int)$edge['curriculum_id'] === $curriculumId
            && (int)$edge['target_curriculum_subject_id'] !== (int)$edge['prerequisite_curriculum_subject_id']
            && (bool)query('SELECT 1 FROM curriculum_subjects WHERE curriculum_id=? AND curriculum_subject_id=?',[$curriculumId,(int)$edge['prerequisite_curriculum_subject_id']])->fetchColumn();
        if (!$belongs) {
            $reasons[] = 'A prerequisite relationship for this subject is structurally invalid or points outside its curriculum.';
            break;
        }
    }
    if ($targetEdges && $verification === 'VERIFIED_WITH_PREREQUISITES') {
        $graphRows = query('SELECT target_curriculum_subject_id AS target,prerequisite_curriculum_subject_id AS prereq FROM subject_prerequisites WHERE curriculum_id=?',[$curriculumId])->fetchAll();
        $graph = array_map(static fn(array $edge): array => ['target'=>(int)$edge['target'],'prereq'=>(int)$edge['prereq']],$graphRows);
        foreach (array_unique(array_column($graph,'target')) as $graphTarget) {
            $graphPrereqs = array_column(array_filter($graph,static fn(array $edge): bool => $edge['target']===(int)$graphTarget),'prereq');
            if (has_circular_prerequisite($curriculumId,(int)$graphTarget,array_map('intval',$graphPrereqs),array_values(array_filter($graph,static fn(array $edge): bool => $edge['target']!==(int)$graphTarget)))) {
                $reasons[] = 'Prerequisite relationships contain a circular dependency.';
                break;
            }
        }
    }
    if ($verification === 'VERIFIED_NO_PREREQUISITES' && $prerequisiteCount > 0) $reasons[] = 'Stored prerequisite relationships conflict with the verified no-prerequisites review.';
    if ($verification === 'VERIFIED_WITH_PREREQUISITES' && $prerequisiteCount === 0) $reasons[] = 'Prerequisites are marked present, but no reviewed prerequisite relationship is stored.';

    if ($verification === 'VERIFIED_WITH_PREREQUISITES') {
        $prerequisites = query('SELECT prerequisite_curriculum_subject_id FROM subject_prerequisites WHERE curriculum_id=? AND target_curriculum_subject_id=?', [$curriculumId,$targetCsId])->fetchAll(PDO::FETCH_COLUMN);
        foreach ($prerequisites as $prerequisiteId) {
            $studentProgramId = (int)query('SELECT program_id FROM students WHERE student_id=? AND is_deleted=0',[$studentId])->fetchColumn();
            if (!curriculum_subject_identity_is_unambiguous_for_program($studentProgramId,(int)$prerequisiteId)) {
                $identity = curriculum_subject_get((int)$prerequisiteId);
                $missing[] = ['subject_code'=>$identity['subject_code'] ?? ('Curriculum subject #' . (int)$prerequisiteId),'reason'=>'This prerequisite code has multiple curriculum-specific identities in the program and requires administrator resolution.'];
                continue;
            }
            if (!curriculum_subject_identity_is_reviewed($curriculumId,(int)$prerequisiteId)) {
                $identity = curriculum_subject_get((int)$prerequisiteId);
                $missing[] = ['subject_code'=>$identity['subject_code'] ?? ('Curriculum subject #' . (int)$prerequisiteId),'reason'=>'The curriculum-specific prerequisite identity has not been academically verified.'];
                continue;
            }
            $completion = student_curriculum_completion_state($studentId, (int)$prerequisiteId);
            if ($completion['state'] !== 'passed') {
                $code = curriculum_subject_get((int)$prerequisiteId)['subject_code'] ?? ('Curriculum subject #' . (int)$prerequisiteId);
                $missing[] = ['subject_code'=>$code,'reason'=>$completion['reason']];
            }
        }
        if ($missing) $reasons[] = 'One or more required prerequisites are not verified as passed.';
    }

    $requirements = query("SELECT requirement_kind,requirement_text,review_status FROM curriculum_subject_requirements WHERE curriculum_id=? AND curriculum_subject_id=?", [$curriculumId,$targetCsId])->fetchAll();
    foreach ($requirements as $requirement) {
        $kind = (string)$requirement['requirement_kind'];
        $text = trim((string)$requirement['requirement_text']);
        if ($kind !== 'special' && (string)$requirement['review_status'] !== 'VERIFIED') {
            $reasons[] = 'An extracted academic requirement remains unresolved.';
            continue;
        }
        if ($kind !== 'special') continue;
        if ((string)$requirement['review_status'] !== 'VERIFIED') {
            $reasons[] = 'A special academic requirement has not been reviewed.';
            continue;
        }
        if (preg_match('/\bCACR\b/i', $text)) {
            $required = query("SELECT cs.curriculum_subject_id FROM curriculum_subjects cs WHERE cs.curriculum_id=? AND cs.subject_classification='required' AND cs.curriculum_year_level BETWEEN 1 AND 3 AND cs.curriculum_semester IN ('1st Semester','2nd Semester')", [$curriculumId])->fetchAll(PDO::FETCH_COLUMN);
            $cacrMissing = [];
            foreach ($required as $requiredId) {
                $studentProgramId = (int)query('SELECT program_id FROM students WHERE student_id=? AND is_deleted=0',[$studentId])->fetchColumn();
                if (!curriculum_subject_identity_is_unambiguous_for_program($studentProgramId,(int)$requiredId)) {
                    $identity=curriculum_subject_get((int)$requiredId);
                    $cacrMissing[]=['subject_code'=>$identity['subject_code'] ?? ('Curriculum subject #' . (int)$requiredId),'reason'=>'CACR: This subject code has multiple curriculum-specific identities in the program and requires administrator resolution.'];
                    continue;
                }
                if (!curriculum_subject_identity_is_reviewed($curriculumId,(int)$requiredId)) {
                    $identity=curriculum_subject_get((int)$requiredId);
                    $cacrMissing[]=['subject_code'=>$identity['subject_code'] ?? ('Curriculum subject #' . (int)$requiredId),'reason'=>'CACR: The required curriculum-specific subject identity has not been academically verified.'];
                    continue;
                }
                $completion = student_curriculum_completion_state($studentId, (int)$requiredId);
                if ($completion['state'] !== 'passed') {
                    $identity = curriculum_subject_get((int)$requiredId);
                    $cacrMissing[] = ['subject_code'=>$identity['subject_code'] ?? ('Curriculum subject #' . (int)$requiredId),'reason'=>'CACR: ' . $completion['reason']];
                }
            }
            if ($cacrMissing) {
                $missing = array_merge($missing, $cacrMissing);
                $reasons[] = 'CACR requires verified completion of every required curriculum subject from First Year through Third Year, Second Semester.';
            }
        } elseif (preg_match('/fourth[- ]year standing|4th[- ]year standing/i', $text)) {
            $standing=academic_foundation_schema_ready()
                ? query("SELECT sap.standing_verification_status,sap.fourth_year_standing_met,p.verification_status AS proof_status FROM student_academic_profiles sap LEFT JOIN academic_proofs p ON p.proof_id=sap.standing_evidence_proof_id AND p.student_id=sap.student_id WHERE sap.student_id=?",[$studentId])->fetch()
                : null;
            if(!$standing || $standing['standing_verification_status']!=='VERIFIED' || $standing['proof_status']!=='verified' || $standing['fourth_year_standing_met']===null) $reasons[] = 'Fourth Year Standing is pending authorized registrar verification with academic evidence.';
            elseif((int)$standing['fourth_year_standing_met']!==1) $reasons[] = 'Verified academic evidence does not establish Fourth Year Standing.';
        } else {
            $reasons[] = 'This special academic requirement has no implemented, policy-approved eligibility handler.';
        }
    }
    $reasons = array_values(array_unique($reasons));
    return ['eligible'=>!$reasons,'status'=>$reasons ? 'pending' : 'eligible','reasons'=>$reasons,'missing'=>$missing];
}

/** Resolve evidence against the curriculum-specific subject identity. */
function student_curriculum_completion_state(int $studentId, int $curriculumSubjectId): array {
    $records = query("SELECT completion_status,verification_status FROM student_subject_records WHERE student_id=? AND curriculum_subject_id=? ORDER BY record_id DESC", [$studentId,$curriculumSubjectId])->fetchAll();
    foreach ($records as $record) {
        if ($record['verification_status'] === 'verified' && $record['completion_status'] === 'passed') return ['state'=>'passed','reason'=>''];
    }
    foreach ($records as $record) {
        if ($record['verification_status'] !== 'verified') continue;
        if ($record['completion_status'] === 'failed') return ['state'=>'failed','reason'=>'A verified academic record reports failure.'];
        if ($record['completion_status'] === 'incomplete') return ['state'=>'incomplete','reason'=>'The subject is incomplete (including INC) and does not count as completed.'];
    }
    if ($records) return ['state'=>'pending','reason'=>'Academic record exists but has not been verified as passed.'];
    return ['state'=>'missing','reason'=>'No verified academic completion record is available. Submit official academic proof for authorized review.'];
}

/** Preparation-only items use the same program/term/offering and prerequisite rules as the student picker. */
function student_curriculum_target_review_items(int $studentId): array {
    $items = [];
    // Match the standalone prerequisite subject list and final submission path:
    // only exact identities with an active petition offering in the student's
    // registered program are relevant here.
    foreach (student_curriculum_petition_subjects($studentId,true) as $subject) {
        if (empty($subject['eligible_to_submit'])) $items[] = [
            'subject_code'=>$subject['subject_code'],'subject_name'=>$subject['subject_name'],
            'reasons'=>$subject['eligibility_reasons'] ?? [],'missing'=>$subject['missing_academic_requirements'] ?? [],
        ];
    }
    return $items;
}

/**
 * Return program-scoped subject identities joined to petitionable terms.
 * Curriculum subject rows are retained internally as exact identity anchors;
 * activation and admission-cohort assignment are not student prerequisites.
 * Academic year and semester are selected from active petition offerings on
 * the application page; profile-level target preferences are not required.
 */
function student_curriculum_petition_subjects(int $studentId, bool $includePreparation = false): array {
    if (standalone_program_subject_identity_schema_ready()) return student_standalone_petition_subjects($studentId,$includePreparation);
    $resolved = student_petition_profile($studentId);
    if ($resolved['state'] !== 'ready') return [];
    $student = $resolved['student'];
    $identity = academic_identity_sql('s', 'd', 'cs');
    $prereqIdentity = academic_identity_sql('ps', 'pd', 'pcs');
    $verificationStatus = (bool)query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='curriculum_subjects' AND column_name='prerequisite_verification_status'")->fetchColumn() ? 'cs.prerequisite_verification_status' : "'UNVERIFIED'";
    $curriculumFilter = '';
    $availabilityGate = active_petition_subject_schema_ready()
        ? "AND EXISTS (SELECT 1 FROM program_subject_petition_availability pa WHERE pa.program_id=c.program_id AND pa.subject_id=s.subject_id AND pa.status='OPEN')"
        : '';
    $params = [(int)$student['program_id'],(int)$student['program_id'],$studentId];
    $rows = query("SELECT DISTINCT
            s.subject_id, {$identity['code']} AS subject_code, {$identity['title']} AS subject_name, {$identity['units']} AS units,
            cs.curriculum_subject_id, cs.curriculum_id, cs.curriculum_year_level, cs.curriculum_semester,
            cs.subject_classification, t.semester_id, t.semester, t.academic_year,
            {$verificationStatus} AS prerequisite_verification_status,
            CASE WHEN {$verificationStatus}='VERIFIED_NO_PREREQUISITES' THEN 'Verified: No Prerequisites'
                 WHEN {$verificationStatus}='VERIFIED_WITH_PREREQUISITES' THEN 'Verified: Prerequisites Present'
                 ELSE 'Prerequisite Information Not Yet Verified' END AS prerequisite_status,
            (SELECT GROUP_CONCAT(CONCAT(COALESCE(pd.subject_code,ps.subject_code), ' — ', COALESCE(pd.subject_title,ps.subject_name)) ORDER BY COALESCE(pd.subject_code,ps.subject_code) SEPARATOR ', ')
             FROM subject_prerequisites sp2
             JOIN curriculum_subjects pcs ON pcs.curriculum_subject_id=sp2.prerequisite_curriculum_subject_id
             JOIN subjects ps ON ps.subject_id=pcs.subject_id
             {$prereqIdentity['join']}
             WHERE sp2.curriculum_id=cs.curriculum_id
               AND sp2.target_curriculum_subject_id=cs.curriculum_subject_id) AS prerequisite_codes
        FROM curriculum_subjects cs
        JOIN curriculums c ON c.curriculum_id=cs.curriculum_id AND c.program_id=?
        JOIN subjects s ON s.subject_id=cs.subject_id AND s.is_active=1
         {$identity['join']}
        JOIN subject_programs sp ON sp.subject_id=s.subject_id AND sp.program_id=?
        JOIN subject_offerings o ON o.subject_id=s.subject_id
        JOIN semesters t ON t.semester_id=o.semester_id AND t.is_active=1
        WHERE 1=1
          {$curriculumFilter}
          AND EXISTS (SELECT 1 FROM student_term_enrollments en WHERE en.student_id=? AND en.status='enrolled')
          AND o.is_regular_offered=0 {$availabilityGate}
          AND UTC_TIMESTAMP() BETWEEN t.petition_open_at AND t.petition_close_at
         ORDER BY t.academic_year DESC, t.semester_id, {$identity['code']}",
        $params)->fetchAll();
    $eligibleRows = [];
    $identityCounts = [];
    foreach ($rows as $row) {
        $identityKey = strtoupper(trim((string)$row['subject_code'])) . ':' . (int)$row['semester_id'];
        $identityCounts[$identityKey] = ($identityCounts[$identityKey] ?? 0) + 1;
    }
    foreach ($rows as $row) {
        $identityKey = strtoupper(trim((string)$row['subject_code'])) . ':' . (int)$row['semester_id'];
        if (($identityCounts[$identityKey] ?? 0) !== 1 || !curriculum_subject_identity_is_unambiguous_for_program((int)$student['program_id'],(int)$row['curriculum_subject_id'])) continue;
        $eligibility = student_curriculum_subject_eligibility($studentId, (int)$row['curriculum_id'], (int)$row['curriculum_subject_id']);
        if (!$eligibility['eligible'] && !$includePreparation) continue;
        $row['eligibility_status'] = $eligibility['status'];
        $row['eligible_to_submit'] = (bool)$eligibility['eligible'];
        $row['eligibility_reasons'] = $eligibility['reasons'];
        $row['missing_academic_requirements'] = $eligibility['missing'];
        $row['direct_prerequisite_items'] = [];
        if ((string)$row['prerequisite_verification_status'] === 'VERIFIED_WITH_PREREQUISITES') {
            foreach (direct_prerequisites((int)$row['curriculum_id'],(int)$row['curriculum_subject_id']) as $prerequisite) {
                $completion = student_curriculum_completion_state($studentId,(int)$prerequisite['curriculum_subject_id']);
                $latestProof = academic_foundation_schema_ready() ? query("SELECT p.verification_status FROM academic_proof_records pr JOIN academic_proofs p ON p.proof_id=pr.proof_id JOIN student_subject_records r ON r.record_id=pr.record_id WHERE r.student_id=? AND r.curriculum_subject_id=? ORDER BY p.uploaded_at DESC,p.proof_id DESC LIMIT 1",[$studentId,(int)$prerequisite['curriculum_subject_id']])->fetchColumn() : false;
                $prerequisite['completion_state'] = (string)$completion['state'];
                $prerequisite['completion_message'] = (string)$completion['reason'];
                $prerequisite['evidence_status'] = is_string($latestProof) ? $latestProof : 'none';
                $row['direct_prerequisite_items'][] = $prerequisite;
            }
        }
        $eligibleRows[] = $row;
    }
    return $eligibleRows;
}

/**
 * Subject picker and eligibility based on exact standalone program identities.
 * Enrollment, term window, petition offering, identity review, prerequisite
 * review, and verified completion stay server enforced. Curriculum placement,
 * version, activation, and cohort assignment are not consulted.
 */
function student_standalone_petition_subjects(int $studentId, bool $includePreparation = false): array {
    if (!standalone_program_subject_identity_schema_ready()) return [];
    $resolved=student_petition_profile($studentId);
    if (($resolved['state']??'')!=='ready') return [];
    $student=$resolved['student'];
    // Canonical admin availability is authoritative. The offering still supplies
    // the exact term, window, year level, and historical dependency, but its
    // legacy accepts_petitions flag is not a second source of truth.
    $availabilityGate = active_petition_subject_schema_ready()
        ? "AND EXISTS (SELECT 1 FROM program_subject_petition_availability pa WHERE pa.program_id=i.program_id AND pa.subject_id=i.subject_id AND pa.status='OPEN')"
        : '';
    $rows=query("SELECT i.program_subject_identity_id,i.subject_id,i.subject_code,i.subject_title AS subject_name,
            i.academic_units AS units,i.identity_review_status,
            o.semester_id,o.accepts_petitions,o.is_regular_offered,o.min_petitioners,
            t.semester,t.academic_year,
            COALESCE(r.review_status,'UNVERIFIED') AS prerequisite_review_status,
            COALESCE((SELECT GROUP_CONCAT(CONCAT(pi.subject_code,' — ',pi.subject_title) ORDER BY pi.subject_code SEPARATOR ', ')
              FROM program_subject_identity_prerequisite_edges e JOIN program_subject_identity_prerequisite_reviews pr ON pr.review_id=e.review_id
              JOIN program_subject_identities pi ON pi.program_subject_identity_id=e.prerequisite_identity_id
              WHERE pr.program_subject_identity_id=i.program_subject_identity_id),'') AS prerequisite_codes
        FROM program_subject_identities i
        JOIN subject_programs sp ON sp.subject_id=i.subject_id AND sp.program_id=i.program_id
        JOIN program_subject_identity_offerings o ON o.program_subject_identity_id=i.program_subject_identity_id
        JOIN semesters t ON t.semester_id=o.semester_id AND t.is_active=1
        LEFT JOIN program_subject_identity_prerequisite_reviews r ON r.program_subject_identity_id=i.program_subject_identity_id
        WHERE i.program_id=? AND o.is_regular_offered=0 {$availabilityGate}
          AND EXISTS (SELECT 1 FROM student_term_enrollments en WHERE en.student_id=? AND en.status='enrolled')
          AND EXISTS (SELECT 1 FROM subjects s WHERE s.subject_id=i.subject_id AND s.is_active=1)
          AND EXISTS (SELECT 1 FROM programs p WHERE p.program_id=i.program_id AND p.is_active=1)
          AND UTC_TIMESTAMP() BETWEEN t.petition_open_at AND t.petition_close_at
        ORDER BY t.academic_year DESC,t.semester_id,i.subject_code,i.subject_title,i.program_subject_identity_id",[(int)$student['program_id'],$studentId])->fetchAll();
    $eligible=[];
    foreach($rows as $row){
        $id=(int)$row['program_subject_identity_id'];
        $placement=student_verified_program_subject_placement($id);
        $row['curriculum_year_level']=$placement['curriculum_year_level']??null;
        $row['curriculum_semester']=$placement['curriculum_semester']??null;
        $reasons=[];$missing=[];
        if(!program_subject_identity_is_structurally_valid($id,(int)$student['program_id']))$reasons[]='The exact subject record is missing required identity data or a valid program association.';
        $prerequisiteConfig=program_subject_identity_prerequisite_configuration_for_student($id);
        $review=(string)$prerequisiteConfig['review_status'];
        $edges=$prerequisiteConfig['prerequisites'];
        if(!empty($prerequisiteConfig['mapping_error']))$reasons[]='The program-level prerequisite decision cannot be matched to one exact subject identity; academic review is required.';
        if($review==='VERIFIED_NO_PREREQUISITES' && $edges)$reasons[]='Prerequisite review conflicts with saved prerequisite relationships.';
        elseif($review==='VERIFIED_WITH_PREREQUISITES' && !$edges)$reasons[]='Prerequisite review is incomplete; no exact prerequisite relationships are saved.';
        // No explicit Super Admin prerequisite configuration means "no prerequisites
        // configured", which must not require extra prerequisite confirmation. Only
        // block when a configured graph exists but its review state is inconsistent.
        elseif(!in_array($review,['VERIFIED_NO_PREREQUISITES','VERIFIED_WITH_PREREQUISITES'],true) && $edges)$reasons[]='Prerequisites have not been configured for this subject.';
        foreach($review==='VERIFIED_WITH_PREREQUISITES'?$edges:[] as $pre){
            $pid=(int)$pre['program_subject_identity_id'];
            $completion=student_standalone_completion_state($studentId,$pid);
            if(!program_subject_identity_is_structurally_valid($pid,(int)$student['program_id']))$missing[]=['subject_code'=>$pre['subject_code'],'reason'=>'The exact prerequisite record is missing required identity data or a valid program association.'];
            elseif($completion['state']!=='passed')$missing[]=['subject_code'=>$pre['subject_code'],'reason'=>$completion['reason']];
        }
        if($missing)$reasons[]='One or more prerequisites are not verified as passed.';
        $requirements=query("SELECT requirement_id,requirement_kind,requirement_text,review_status,applicability_status,resolved_prerequisite_identity_id FROM program_subject_identity_requirements WHERE program_subject_identity_id=?",[$id])->fetchAll();
        foreach($requirements as $req){
            // Explicit prerequisite saves replace legacy prerequisite interpretations only.
            if(!empty($prerequisiteConfig['configuration_id']) && ($req['applicability_status']==='PREREQUISITE'||strtolower((string)$req['requirement_kind'])==='prerequisite'))continue;
            // Legacy prerequisite notes with no authoritative Super Admin configuration
            // are treated as "no prerequisites configured" and must not block a valid
            // open subject. Non-prerequisite academic requirements (for example verified
            // fourth-year standing) still require authorized review and remain blocking.
            if($req['review_status']!=='VERIFIED'||$req['applicability_status']==='UNRESOLVED'){
                $kind=strtolower((string)($req['requirement_kind']??''));
                $isPrerequisiteNote=$req['applicability_status']==='PREREQUISITE'||str_contains($kind,'prereq')||$kind==='ambiguous';
                if(!$isPrerequisiteNote||$edges||$review==='VERIFIED_WITH_PREREQUISITES'){
                    $reasons[]='A subject-specific academic requirement is pending authorized review.';
                }
                continue;
            }
            if($req['applicability_status']==='PREREQUISITE'){
                $resolvedId=(int)($req['resolved_prerequisite_identity_id']??0);
                if(!$resolvedId||!in_array($resolvedId,array_map(static fn(array $edge):int=>(int)$edge['program_subject_identity_id'],$edges),true))$reasons[]='A reviewed prerequisite requirement is not represented in the standalone prerequisite graph.';
                continue;
            }
            if(in_array($req['applicability_status'],['INFORMATIONAL','NOT_APPLICABLE'],true))continue;
            if($req['applicability_status']==='SPECIAL'&&preg_match('/fourth[- ]year standing|4th[- ]year standing/i',(string)$req['requirement_text'])){
                $standing=academic_foundation_schema_ready()?query("SELECT standing_verification_status,fourth_year_standing_met FROM student_academic_profiles WHERE student_id=?",[$studentId])->fetch():null;
                if(!$standing||$standing['standing_verification_status']!=='VERIFIED'||$standing['fourth_year_standing_met']===null||(int)$standing['fourth_year_standing_met']!==1)$reasons[]='Verified Fourth Year Standing is required for this subject.';
            } else $reasons[]='A verified subject-specific academic requirement requires an authorized eligibility rule.';
        }
        $row['curriculum_subject_id']=$id; // compatibility key for the existing picker; value is the standalone identity ID.
        $row['prerequisite_configuration_id']=$prerequisiteConfig['configuration_id']??null;
        $row['prerequisite_verification_status']=$review;
        $row['prerequisite_status']=match($review){'VERIFIED_NO_PREREQUISITES'=>'Verified: No Prerequisites','VERIFIED_WITH_PREREQUISITES'=>'Verified: Prerequisites Present',default=>'Prerequisite Information Not Yet Verified'};
        $row['direct_prerequisite_items']=[];
        if($review==='VERIFIED_WITH_PREREQUISITES')foreach($edges as $pre){$completion=student_standalone_completion_state($studentId,(int)$pre['program_subject_identity_id']);$pre['curriculum_subject_id']=(int)$pre['program_subject_identity_id'];$pre['completion_state']=$completion['state'];$pre['completion_message']=$completion['reason'];$pre['evidence_status']=standalone_student_latest_evidence_status($studentId,(int)$pre['program_subject_identity_id']);$row['direct_prerequisite_items'][]=$pre;}
        $row['eligibility_status']=$reasons?'pending':'eligible';$row['eligible_to_submit']=!$reasons;$row['eligibility_reasons']=$reasons;$row['missing_academic_requirements']=$missing;
        if($reasons&&!$includePreparation)continue;
        $eligible[]=$row;
    }
    // The picker is one entry per canonical subject identity. Offerings remain
    // historical records; when several are open, the newest academic term is
    // the petition processing term for this one selectable subject row.
    $canonicalRows=[];
    foreach($eligible as $row){
        $key=subject_identity_normalize_code((string)$row['subject_code']).'|'.subject_identity_normalize_title((string)$row['subject_name']).'|'.number_format((float)$row['units'],1,'.','');
        if(!isset($canonicalRows[$key])){$canonicalRows[$key]=$row;continue;}
        if(!empty($row['eligible_to_submit'])&&empty($canonicalRows[$key]['eligible_to_submit']))$canonicalRows[$key]=$row;
    }
    return array_values($canonicalRows);
}

/** Only verified, exact curriculum mappings establish academic placement. */
function student_verified_program_subject_placement(int $identityId): array {
    if($identityId<1)return [];
    $row=query("SELECT cs.curriculum_year_level,cs.curriculum_semester
        FROM program_subject_identity_legacy_map m
        JOIN curriculum_subjects cs ON cs.curriculum_subject_id=m.curriculum_subject_id
        JOIN curriculums c ON c.curriculum_id=cs.curriculum_id
        WHERE m.program_subject_identity_id=? AND m.source_document_review_status='VERIFIED'
          AND cs.document_review_status='VERIFIED'
        ORDER BY (c.is_active=1) DESC,c.effective_academic_year DESC,c.curriculum_id DESC,cs.curriculum_subject_id DESC LIMIT 1",[$identityId])->fetch();
    return $row?:[];
}

function student_standalone_completion_state(int $studentId,int $identityId): array {
    $records=query("SELECT completion_status,verification_status FROM student_subject_records WHERE student_id=? AND program_subject_identity_id=? ORDER BY record_id DESC",[$studentId,$identityId])->fetchAll();
    foreach($records as $r)if($r['verification_status']==='verified'&&$r['completion_status']==='passed')return ['state'=>'passed','reason'=>''];
    foreach($records as $r)if($r['verification_status']==='verified'&&$r['completion_status']==='failed')return ['state'=>'failed','reason'=>'A verified academic record reports failure.'];
    foreach($records as $r)if($r['verification_status']==='verified'&&$r['completion_status']==='incomplete')return ['state'=>'incomplete','reason'=>'The subject is incomplete and does not count as completed.'];
    return $records?['state'=>'pending','reason'=>'Academic record is not verified as passed.']:['state'=>'missing','reason'=>'No verified academic completion record is available. Submit official academic proof for authorized review.'];
}

function standalone_student_latest_evidence_status(int $studentId,int $identityId): string {
    $status=query("SELECT p.verification_status FROM academic_proof_records pr JOIN academic_proofs p ON p.proof_id=pr.proof_id JOIN student_subject_records r ON r.record_id=pr.record_id WHERE r.student_id=? AND r.program_subject_identity_id=? ORDER BY p.uploaded_at DESC,p.proof_id DESC LIMIT 1",[$studentId,$identityId])->fetchColumn();
    return is_string($status)?$status:'none';
}

function student_petition_subject_is_eligible(int $studentId, int $subjectId, int $semesterId): bool {
    foreach (student_curriculum_petition_subjects($studentId) as $row) {
        if ((int)$row['subject_id'] === $subjectId && (int)$row['semester_id'] === $semesterId) return true;
    }
    return false;
}

function curriculum_get(int $curriculumId): ?array {
    if ($curriculumId <= 0) return null;
    $row = query('SELECT c.*, p.program_code, p.program_name FROM curriculums c JOIN programs p ON p.program_id=c.program_id WHERE c.curriculum_id=?', [$curriculumId])->fetch();
    return $row ?: null;
}

function curriculum_subject_get(int $csId): ?array {
    if ($csId <= 0) return null;
    $identity = academic_identity_sql('s', 'd', 'cs');
    $definitionFields = $identity['join'] !== '' ? 'd.lecture_hours, d.laboratory_hours, d.source_reference' : 'NULL AS lecture_hours, NULL AS laboratory_hours, NULL AS source_reference';
    $row = query("SELECT cs.*, {$identity['code']} AS subject_code, {$identity['title']} AS subject_name,
        {$identity['units']} AS units, {$definitionFields},
        s.subject_id FROM curriculum_subjects cs JOIN subjects s ON s.subject_id=cs.subject_id
        {$identity['join']} WHERE cs.curriculum_subject_id=?", [$csId])->fetch();
    return $row ?: null;
}

function direct_prerequisites(int $curriculumId, int $targetCsId): array {
    $identity = academic_identity_sql('ps', 'pd', 'pcs');
    return query("SELECT pcs.curriculum_subject_id, {$identity['code']} AS subject_code, {$identity['title']} AS subject_name, pcs.curriculum_year_level, pcs.curriculum_semester
        FROM subject_prerequisites sp
        JOIN curriculum_subjects pcs ON pcs.curriculum_subject_id=sp.prerequisite_curriculum_subject_id
        JOIN subjects ps ON ps.subject_id=pcs.subject_id
        {$identity['join']}
        WHERE sp.curriculum_id=? AND sp.target_curriculum_subject_id=?", [$curriculumId, $targetCsId])->fetchAll();
}

function dependent_subjects(int $curriculumId, int $csId): array {
    $identity = academic_identity_sql('ts', 'td', 'tcs');
    return query("SELECT tcs.curriculum_subject_id, {$identity['code']} AS subject_code, {$identity['title']} AS subject_name, tcs.curriculum_year_level, tcs.curriculum_semester
        FROM subject_prerequisites sp
        JOIN curriculum_subjects tcs ON tcs.curriculum_subject_id=sp.target_curriculum_subject_id
        JOIN subjects ts ON ts.subject_id=tcs.subject_id
        {$identity['join']}
        WHERE sp.curriculum_id=? AND sp.prerequisite_curriculum_subject_id=?", [$curriculumId, $csId])->fetchAll();
}

function indirect_prerequisites(int $curriculumId, int $targetCsId): array {
    // Collect all prerequisites reachable beyond direct ones.
    $direct = array_column(direct_prerequisites($curriculumId, $targetCsId), 'curriculum_subject_id');
    $direct = array_map('intval', $direct);
    $visited = [];
    $stack = $direct;
    while ($stack) {
        $node = array_pop($stack);
        if (isset($visited[$node])) continue;
        $visited[$node] = true;
        foreach (direct_prerequisites($curriculumId, $node) as $p) {
            $pid = (int)$p['curriculum_subject_id'];
            if (!in_array($pid, $direct, true) && !isset($visited[$pid])) $stack[] = $pid;
        }
    }
    // Exclude direct
    $resultIds = array_diff(array_keys($visited), $direct);
    if (!$resultIds) return [];
    $out = [];
    foreach ($resultIds as $rid) {
        $r = curriculum_subject_get((int)$rid);
        if ($r) $out[] = $r;
    }
    return $out;
}

function prerequisite_status_label(int $curriculumId, int $targetCsId): string {
    $status = (bool)query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='curriculum_subjects' AND column_name='prerequisite_verification_status'")->fetchColumn()
        ? query('SELECT prerequisite_verification_status FROM curriculum_subjects WHERE curriculum_id=? AND curriculum_subject_id=?', [$curriculumId, $targetCsId])->fetchColumn()
        : 'UNVERIFIED';
    return prerequisite_verification_label(is_string($status) ? $status : 'UNVERIFIED');
}

function petition_scope_label(int $yearLevel, string $semester): string {
    if ($yearLevel >= 1 && $yearLevel <= 3 && in_array($semester, ['1st Semester','2nd Semester'], true)) return 'Within Petition Scope';
    if (in_array($semester, ['Midyear','Summer'], true)) return 'Regular Enrollment Only';
    return 'Outside Petition Scope';
}
?>
