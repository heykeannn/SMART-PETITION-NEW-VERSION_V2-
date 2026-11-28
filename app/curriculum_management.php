<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';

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

function curriculum_update(int $curriculumId, string $name, ?string $version, ?string $year, int $isActive): void {
    if ($curriculumId <= 0 || trim($name) === '') throw new DomainException('Curriculum name is required.');
    try {
        query('UPDATE curriculums SET curriculum_name=?, curriculum_version=?, effective_academic_year=?, is_active=? WHERE curriculum_id=?',
            [trim($name), $version ?: null, $year ?: null, $isActive ? 1 : 0, $curriculumId]);
    } catch (PDOException $e) {
        throw new DomainException('A curriculum with the same program, name, and academic year already exists.');
    }
    audit('curriculum_updated', (int)current_user()['user_id'], $curriculumId);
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
    query('UPDATE curriculum_subjects SET curriculum_year_level=?, curriculum_semester=?, subject_classification=? WHERE curriculum_subject_id=?',
        [$yearLevel, $semester, $classification, $id]);
    audit('curriculum_subject_updated', (int)current_user()['user_id'], $id);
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
            query('INSERT IGNORE INTO subject_programs (subject_id, program_id) VALUES (?,?)',
                [$row['subject_id'], $row['program_id']]);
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

function curriculums_for_program(int $programId, bool $activeOnly = true): array {
    if ($programId <= 0) return [];
    $sql = 'SELECT curriculum_id, curriculum_name, curriculum_version, effective_academic_year, is_active FROM curriculums WHERE program_id=?';
    $params = [$programId];
    if ($activeOnly) { $sql .= ' AND is_active=1'; }
    $sql .= ' ORDER BY curriculum_name, effective_academic_year';
    return query($sql, $params)->fetchAll();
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
 * Resolve the authenticated student's academic profile from the database.
 * The caller supplies only the student id; program and preferences are never
 * trusted from session, URL, hidden fields, or browser storage.
 */
function student_petition_profile(int $studentId): array {
    $student = query('SELECT s.student_id, s.program_id, s.year_level, p.program_code, p.program_name
        FROM students s JOIN programs p ON p.program_id=s.program_id
        WHERE s.student_id=? AND s.is_deleted=0', [$studentId])->fetch();
    if (!$student) return ['student' => null, 'profile' => null, 'state' => 'profile_missing'];
    $profile = student_academic_profile_get($studentId);
    if (!$profile || !$profile['curriculum_id'] || !$profile['target_petition_year_level'] || !$profile['target_petition_semester']) {
        return ['student' => $student, 'profile' => $profile, 'state' => 'profile_incomplete'];
    }
    if ((int)$profile['program_id'] !== (int)$student['program_id']) {
        return ['student' => $student, 'profile' => $profile, 'state' => 'profile_mismatch'];
    }
    return ['student' => $student, 'profile' => $profile, 'state' => 'ready'];
}

/**
 * Return curriculum-eligible subjects joined to currently petitionable terms.
 * Curriculum semester is deliberately compared with the saved target
 * preference, while t.semester remains the active academic period for the
 * petition record and enrollment check.
 */
function student_curriculum_petition_subjects(int $studentId): array {
    $resolved = student_petition_profile($studentId);
    if ($resolved['state'] !== 'ready') return [];
    $student = $resolved['student'];
    $profile = $resolved['profile'];
    $identity = academic_identity_sql('s', 'd', 'cs');
    $prereqIdentity = academic_identity_sql('ps', 'pd', 'pcs');
    $verificationStatus = (bool)query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='curriculum_subjects' AND column_name='prerequisite_verification_status'")->fetchColumn() ? 'cs.prerequisite_verification_status' : "'UNVERIFIED'";
    return query("SELECT DISTINCT
            s.subject_id, {$identity['code']} AS subject_code, {$identity['title']} AS subject_name, {$identity['units']} AS units,
            cs.curriculum_subject_id, cs.curriculum_year_level, cs.curriculum_semester,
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
        JOIN curriculums c ON c.curriculum_id=cs.curriculum_id AND c.is_active=1
        JOIN subjects s ON s.subject_id=cs.subject_id AND s.is_active=1
         {$identity['join']}
        JOIN subject_programs sp ON sp.subject_id=s.subject_id AND sp.program_id=?
        JOIN subject_offerings o ON o.subject_id=s.subject_id
        JOIN semesters t ON t.semester_id=o.semester_id AND t.is_active=1 AND t.semester=cs.curriculum_semester
        JOIN student_term_enrollments en ON en.semester_id=t.semester_id AND en.student_id=? AND en.status='enrolled'
        WHERE cs.curriculum_id=?
          AND cs.curriculum_year_level=?
          AND cs.curriculum_semester=?
          AND cs.curriculum_year_level BETWEEN 1 AND 3
          AND cs.curriculum_semester IN ('1st Semester','2nd Semester')
          AND o.accepts_petitions=1 AND o.is_regular_offered=0
          AND UTC_TIMESTAMP() BETWEEN t.petition_open_at AND t.petition_close_at
         ORDER BY t.academic_year DESC, t.semester_id, {$identity['code']}",
        [(int)$student['program_id'], $studentId, (int)$profile['curriculum_id'],
         (int)$profile['target_petition_year_level'], $profile['target_petition_semester']])->fetchAll();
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
