<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/standalone_subject_prerequisites.php';
require_once __DIR__ . '/petition_batches.php';

/**
 * True when the additive migration 042 structure is available. All availability
 * enforcement fails closed until this structure exists, so removing the table
 * can never silently reopen every subject.
 */
function active_petition_subject_schema_ready(): bool {
    static $ready = null;
    if ($ready === null) {
        $ready = (bool) query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='program_subject_petition_availability'")->fetchColumn();
    }
    return $ready;
}

/** Active terms ordered newest-first; the first active row is the provisioning term. */
function active_petition_terms(): array {
    return query("SELECT semester_id,academic_year,semester,is_active,petition_open_at,petition_close_at,
            (is_active=1 AND UTC_TIMESTAMP() BETWEEN petition_open_at AND petition_close_at) AS window_open
        FROM semesters
        ORDER BY is_active DESC,academic_year DESC,
            FIELD(semester,'Summer','Midyear','2nd Semester','1st Semester') ASC,semester_id DESC")->fetchAll();
}

function active_petition_current_term(): ?array {
    foreach (active_petition_terms() as $term) if ((int) $term['is_active'] === 1) return $term;
    return null;
}

/** Authoritative availability for one canonical program subject. */
function active_petition_subject_is_open(int $programId, int $subjectId): bool {
    if ($programId < 1 || $subjectId < 1 || !active_petition_subject_schema_ready()) return false;
    return (bool) query("SELECT 1 FROM program_subject_petition_availability WHERE program_id=? AND subject_id=? AND status='OPEN'", [$programId, $subjectId])->fetchColumn();
}

/** Only a verified, exact curriculum mapping supplies display placement. */
function active_petition_verified_placement(int $identityId): array {
    if ($identityId < 1) return [];
    $row = query("SELECT cs.curriculum_year_level,cs.curriculum_semester
        FROM program_subject_identity_legacy_map m
        JOIN curriculum_subjects cs ON cs.curriculum_subject_id=m.curriculum_subject_id
        JOIN curriculums c ON c.curriculum_id=cs.curriculum_id
        WHERE m.program_subject_identity_id=? AND m.source_document_review_status='VERIFIED'
          AND cs.document_review_status='VERIFIED'
        ORDER BY (c.is_active=1) DESC,c.effective_academic_year DESC,c.curriculum_id DESC,cs.curriculum_subject_id DESC LIMIT 1", [$identityId])->fetch();
    return $row ?: [];
}

/**
 * One canonical subject can still have several historical identity rows.
 * Pick the identity with the strongest verified academic context, preferring
 * the term being opened, without ever merging or deleting the others.
 */
function active_petition_select_representative(array $identities, array $offerings, int $termId): ?array {
    $best = null;
    $bestScore = -INF;
    foreach ($identities as $identity) {
        $id = (int) $identity['program_subject_identity_id'];
        $score = 0.0;
        if (($identity['identity_review_status'] ?? '') === 'VERIFIED') $score += 100;
        if (str_starts_with((string) ($identity['prerequisite_review_status'] ?? ''), 'VERIFIED')) $score += 50;
        $hasTerm = false; $hasAny = false; $verifiedYear = 0;
        foreach ($offerings as $offering) {
            if ((int) $offering['program_subject_identity_id'] !== $id) continue;
            $hasAny = true;
            if ((int) $offering['semester_id'] === $termId) $hasTerm = true;
            if ($verifiedYear < 1 && (int) ($offering['year_level'] ?? 0) > 0) $verifiedYear = (int) $offering['year_level'];
        }
        if ($hasTerm) $score += 30; elseif ($hasAny) $score += 15;
        if (!empty($identity['has_groups'])) $score += 8;
        if (!empty($identity['has_petitions'])) $score += 4;
        if (!empty($identity['has_records'])) $score += 2;
        // Stable, deterministic tie-break: the oldest exact identity wins.
        $score -= $id / 1000000;
        if ($score > $bestScore) { $bestScore = $score; $best = $identity; }
    }
    return $best;
}

/** All exact identity rows for one canonical program subject. */
function active_petition_identity_candidates(int $programId, int $subjectId): array {
    return query("SELECT i.program_subject_identity_id,i.subject_code,i.subject_title,i.academic_units,i.identity_review_status,
            COALESCE(r.review_status,'UNVERIFIED') AS prerequisite_review_status,
            EXISTS(SELECT 1 FROM program_subject_identity_offerings o WHERE o.program_subject_identity_id=i.program_subject_identity_id) AS has_offering,
            EXISTS(SELECT 1 FROM petition_groups g WHERE g.program_subject_identity_id=i.program_subject_identity_id) AS has_groups,
            EXISTS(SELECT 1 FROM petitions p WHERE p.program_subject_identity_id=i.program_subject_identity_id) AS has_petitions,
            EXISTS(SELECT 1 FROM student_subject_records sr WHERE sr.program_subject_identity_id=i.program_subject_identity_id) AS has_records
        FROM program_subject_identities i
        LEFT JOIN program_subject_identity_prerequisite_reviews r ON r.program_subject_identity_id=i.program_subject_identity_id
        WHERE i.program_id=? AND i.subject_id=?
        ORDER BY i.program_subject_identity_id", [$programId, $subjectId])->fetchAll();
}

function active_petition_offerings_for_identities(array $identityIds): array {
    if (!$identityIds) return [];
    $placeholders = implode(',', array_fill(0, count($identityIds), '?'));
    return query("SELECT o.program_subject_identity_id,o.semester_id,o.year_level,o.accepts_petitions,o.is_regular_offered,o.min_petitioners,
            t.academic_year,t.semester,t.is_active AS term_active,
            (t.is_active=1 AND UTC_TIMESTAMP() BETWEEN t.petition_open_at AND t.petition_close_at) AS window_open
        FROM program_subject_identity_offerings o
        JOIN semesters t ON t.semester_id=o.semester_id
        WHERE o.program_subject_identity_id IN ($placeholders)
        ORDER BY t.is_active DESC,t.academic_year DESC,
            FIELD(t.semester,'Summer','Midyear','2nd Semester','1st Semester') ASC,o.semester_id DESC,o.program_subject_identity_id", $identityIds)->fetchAll();
}

function active_petition_groups_for_identities(array $identityIds): array {
    if (!$identityIds) return [];
    $placeholders = implode(',', array_fill(0, count($identityIds), '?'));
    return query("SELECT g.group_id,g.program_subject_identity_id,g.semester_id,g.status,
            EXISTS(SELECT 1 FROM petition_approvals a WHERE a.group_id=g.group_id AND a.sequence_no=1 AND a.status='approved') AS department_head_approved
        FROM petition_groups g WHERE g.program_subject_identity_id IN ($placeholders)
        ORDER BY g.group_id DESC", $identityIds)->fetchAll();
}

/**
 * Canonical, deduplicated catalog for one program. Search and status filtering
 * happen in PHP so summary counts always describe the whole program scope.
 */
function active_petition_subject_catalog(int $programId): array {
    if ($programId < 1 || !active_petition_subject_schema_ready()) return [];
    $subjects = query("SELECT s.subject_id,s.subject_code,s.subject_name,s.units,
            p.program_code,p.program_name,
            COALESCE(a.status,'CLOSED') AS availability_status,
            a.semester_id AS availability_semester_id,a.opened_at,a.closed_at
        FROM subjects s
        JOIN subject_programs sp ON sp.subject_id=s.subject_id AND sp.program_id=?
        JOIN programs p ON p.program_id=sp.program_id
        LEFT JOIN program_subject_petition_availability a ON a.program_id=sp.program_id AND a.subject_id=s.subject_id
        WHERE s.is_active=1
        ORDER BY s.subject_code,s.subject_name", [$programId])->fetchAll();
    $currentTerm = active_petition_current_term();
    $currentTermId = (int) ($currentTerm['semester_id'] ?? 0);
    $catalog = [];
    foreach ($subjects as $subject) {
        $subjectId = (int) $subject['subject_id'];
        $identities = active_petition_identity_candidates($programId, $subjectId);
        if (!$identities) {
            // A canonical subject without an exact program identity can never be
            // opened; still show it once so the gap is visible to Super Admin.
            $catalog[] = [
                'subject_id' => $subjectId,'subject_code' => $subject['subject_code'],'subject_name' => $subject['subject_name'],
                'units' => $subject['units'],'program_code' => $subject['program_code'],'program_name' => $subject['program_name'],
                'availability_status' => 'CLOSED','status' => 'CLOSED','status_note' => 'Exact program identity missing',
                'identity_id' => 0,'identity_count' => 0,'year_level' => null,'semester_id' => (int) ($subject['availability_semester_id'] ?? 0),
                'academic_year' => '','semester' => '','semester_label' => 'Not scheduled','window_open' => false,'has_open_batch' => false,
                'opened_at' => $subject['opened_at'],'closed_at' => $subject['closed_at'],'action_label' => 'Manage Subject',
                'can_open' => false,
            ];
            continue;
        }
        $identityIds = array_map(static fn(array $row): int => (int) $row['program_subject_identity_id'], $identities);
        $offerings = active_petition_offerings_for_identities($identityIds);
        $groups = active_petition_groups_for_identities($identityIds);
        $representative = active_petition_select_representative($identities, $offerings, $currentTermId);
        $identityId = (int) ($representative['program_subject_identity_id'] ?? 0);
        $displayOffering = null;
        foreach ($offerings as $offering) {
            if ((int) $offering['program_subject_identity_id'] !== $identityId) continue;
            if ($displayOffering === null) $displayOffering = $offering;
            if ($currentTermId > 0 && (int) $offering['semester_id'] === $currentTermId) { $displayOffering = $offering; break; }
        }
        $displayTerm = $displayOffering ? (int) $displayOffering['semester_id'] : (int) ($subject['availability_semester_id'] ?? 0);
        $hasOpenBatch = false;
        foreach ($groups as $group) {
            if ((int) $group['program_subject_identity_id'] !== $identityId) continue;
            if ($displayTerm > 0 && (int) $group['semester_id'] !== $displayTerm) continue;
            if (petition_batch_is_open($group)) { $hasOpenBatch = true; break; }
        }
        $yearLevel = $displayOffering ? (int) ($displayOffering['year_level'] ?? 0) : 0;
        if ($yearLevel < 1) {
            foreach ($offerings as $offering) if ((int) ($offering['year_level'] ?? 0) > 0) { $yearLevel = (int) $offering['year_level']; break; }
        }
        if ($yearLevel < 1) {
            $placement = active_petition_verified_placement($identityId);
            $yearLevel = (int) ($placement['curriculum_year_level'] ?? 0);
        }
        $status = in_array($subject['availability_status'], ['OPEN','CLOSED'], true) ? $subject['availability_status'] : 'CLOSED';
        $windowOpen = $displayOffering ? (bool) (int) $displayOffering['window_open'] : false;
        $statusNote = $status === 'CLOSED'
            ? (!empty($subject['closed_at']) ? 'Closed by Super Admin' : 'Not open for petitions')
            : (!$displayOffering ? 'No current-term offering' : (!$windowOpen ? 'Waiting for the global petition window' : (!$hasOpenBatch ? 'Open batch will be prepared' : 'Accepting petitions')));
        $catalog[] = [
            'subject_id' => $subjectId,'subject_code' => $subject['subject_code'],'subject_name' => $subject['subject_name'],
            'units' => $subject['units'],'program_code' => $subject['program_code'],'program_name' => $subject['program_name'],
            'availability_status' => $status,'status' => $status,'status_note' => $statusNote,
            'identity_id' => $identityId,'identity_count' => count($identities),
            'year_level' => $yearLevel ?: null,'semester_id' => $displayTerm,
            'academic_year' => $displayOffering['academic_year'] ?? '','semester' => $displayOffering['semester'] ?? '',
            'semester_label' => $displayOffering ? ($displayOffering['academic_year'] . ' — ' . $displayOffering['semester']) : 'Not scheduled',
            'window_open' => $windowOpen,'has_open_batch' => $hasOpenBatch,
            'opened_at' => $subject['opened_at'],'closed_at' => $subject['closed_at'],
            'action_label' => $status === 'OPEN' ? 'Close' : (!empty($subject['closed_at']) ? 'Reopen' : 'Open'),
            'can_open' => true,
        ];
    }
    return $catalog;
}

function active_petition_subject_summary(array $catalog): array {
    $open = 0;
    foreach ($catalog as $row) if (($row['status'] ?? '') === 'OPEN') $open++;
    return ['total' => count($catalog), 'open' => $open, 'closed' => count($catalog) - $open];
}

function active_petition_filter_catalog(array $catalog, string $search, string $status): array {
    $search = trim($search);
    $status = strtoupper(trim($status));
    return array_values(array_filter($catalog, static function (array $row) use ($search, $status): bool {
        if (in_array($status, ['OPEN','CLOSED'], true) && ($row['status'] ?? '') !== $status) return false;
        if ($search === '') return true;
        return stripos((string) $row['subject_code'], $search) !== false || stripos((string) $row['subject_name'], $search) !== false;
    }));
}

/** Representative identity used by the Open/Close/Reopen action. */
function active_petition_representative_identity(int $programId, int $subjectId, int $termId): int {
    $identities = active_petition_identity_candidates($programId, $subjectId);
    if (!$identities) return 0;
    $identityIds = array_map(static fn(array $row): int => (int) $row['program_subject_identity_id'], $identities);
    $offerings = active_petition_offerings_for_identities($identityIds);
    $representative = active_petition_select_representative($identities, $offerings, $termId);
    return (int) ($representative['program_subject_identity_id'] ?? 0);
}

/**
 * Reuse an already-open batch or create one legitimately authorized pending
 * batch. Historical/cancelled/approved batches are never reopened or reused.
 */
function active_petition_ensure_open_batch(int $programId, int $identityId, int $semesterId): int {
    $offering = query('SELECT o.*,i.subject_id,t.is_active,t.petition_open_at,t.petition_close_at,
            (UTC_TIMESTAMP() BETWEEN t.petition_open_at AND t.petition_close_at) AS window_open
        FROM program_subject_identity_offerings o
        JOIN program_subject_identities i USING(program_subject_identity_id)
        JOIN semesters t USING(semester_id)
        WHERE o.program_subject_identity_id=? AND o.semester_id=? FOR UPDATE', [$identityId, $semesterId])->fetch();
    if (!$offering) throw new DomainException('Save the exact subject offering for the selected term before opening petitions.');
    foreach (petition_batch_groups($offering, true) as $group) {
        if (petition_batch_is_open($group)) return (int) $group['group_id'];
    }
    if (!(int) $offering['is_active']) throw new DomainException('Petitions cannot be opened for an inactive academic term.');
    if (!petition_group_reference_schema_ready()) throw new DomainException('Petition group references are unavailable because migration 034 is required. No availability change was saved.');
    $referenceNo = next_petition_group_reference();
    query("INSERT INTO petition_groups(reference_no,subject_id,program_subject_identity_id,semester_id,min_petitioners,status)
        VALUES(?,?,?,?,?,'pending')", [$referenceNo, (int) $offering['subject_id'], $identityId, $semesterId, (int) $offering['min_petitioners']]);
    $groupId = (int) db()->lastInsertId();
    $actor = current_user();
    audit('petition_batch_created', $actor ? (int) $actor['user_id'] : null, $groupId, json_encode([
        'reference_no' => $referenceNo,'program_id' => $programId,'program_subject_identity_id' => $identityId,
        'semester_id' => $semesterId,'min_petitioners' => (int) $offering['min_petitioners'],'source' => 'active_petition_subject_open',
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    return $groupId;
}

/**
 * Open/Reopen/Close one canonical subject. The canonical availability row is
 * the single authority; the current-term offering and an open pending batch are
 * provisioned/reused so students can actually submit without a second manual
 * offering step. Historical terms, groups, petitions, and evidence are kept.
 */
function active_petition_set_status(int $programId, int $subjectId, string $action): array {
    $actor = current_user();
    if (!$actor || ($actor['role'] ?? '') !== 'superadmin') throw new DomainException('Only Super Admin may change active petition subjects.');
    $action = strtolower(trim($action));
    if (!in_array($action, ['open','reopen','close'], true)) throw new DomainException('Choose Open, Reopen, or Close.');
    if (!active_petition_subject_schema_ready()) throw new DomainException('Apply migration 042 before managing active petition subjects.');
    $subject = query('SELECT s.subject_id,s.subject_code,s.subject_name,p.program_code
        FROM subjects s JOIN subject_programs sp ON sp.subject_id=s.subject_id AND sp.program_id=?
        JOIN programs p ON p.program_id=sp.program_id
        WHERE s.subject_id=? AND s.is_active=1', [$programId, $subjectId])->fetch();
    if (!$subject) throw new DomainException('Select an active subject linked to this academic program.');
    $term = active_petition_current_term();
    if (!$term) throw new DomainException('No active academic term is configured.');
    $semesterId = (int) $term['semester_id'];
    $identityId = active_petition_representative_identity($programId, $subjectId, $semesterId);
    if ($identityId < 1) throw new DomainException('This subject has no exact program identity. Save Subject Details first.');

    $pdo = db();
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        query('SELECT program_id FROM programs WHERE program_id=? FOR UPDATE', [$programId])->fetchColumn();
        $now = gmdate('Y-m-d H:i:s');
        $actorId = (int) $actor['user_id'];
        if ($action === 'close') {
            query("INSERT INTO program_subject_petition_availability
                    (program_id,subject_id,status,semester_id,opened_at,opened_by,closed_at,closed_by)
                VALUES(?,?,'CLOSED',?,NULL,NULL,?,?)
                ON DUPLICATE KEY UPDATE status='CLOSED',closed_at=VALUES(closed_at),closed_by=VALUES(closed_by),
                    semester_id=COALESCE(program_subject_petition_availability.semester_id,VALUES(semester_id))",
                [$programId, $subjectId, $semesterId, $now, $actorId]);
            // Keep the current term flag aligned; historical term offerings are untouched.
            query('UPDATE program_subject_identity_offerings o
                JOIN program_subject_identities i ON i.program_subject_identity_id=o.program_subject_identity_id
                SET o.accepts_petitions=0
                WHERE i.program_id=? AND i.subject_id=? AND o.semester_id=?', [$programId, $subjectId, $semesterId]);
            audit('active_petition_subject_closed', $actorId, $identityId, json_encode([
                'program_id' => $programId,'subject_id' => $subjectId,'subject_code' => $subject['subject_code'],
                'semester_id' => $semesterId,'identity_id' => $identityId,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            if ($ownsTransaction) $pdo->commit();
            return ['status' => 'CLOSED','identity_id' => $identityId,'semester_id' => $semesterId,'group_id' => null];
        }

        $offering = query('SELECT * FROM program_subject_identity_offerings WHERE program_subject_identity_id=? AND semester_id=? FOR UPDATE', [$identityId, $semesterId])->fetch();
        $yearLevel = $offering ? (int) ($offering['year_level'] ?? 0) : 0;
        if ($yearLevel < 1) {
            $fallback = query('SELECT year_level FROM program_subject_identity_offerings
                WHERE program_subject_identity_id=? AND year_level IS NOT NULL ORDER BY updated_at DESC LIMIT 1', [$identityId])->fetchColumn();
            $yearLevel = (int) $fallback;
        }
        if ($yearLevel < 1) {
            $placement = active_petition_verified_placement($identityId);
            $yearLevel = (int) ($placement['curriculum_year_level'] ?? 0);
        }
        if ($yearLevel < 1) $yearLevel = 1;
        $minimum = $offering ? (int) $offering['min_petitioners'] : 1;
        if ($minimum < 1) $minimum = 1;
        query('INSERT INTO program_subject_identity_offerings
                (program_subject_identity_id,semester_id,year_level,accepts_petitions,is_regular_offered,min_petitioners)
            VALUES(?,?,?,1,0,?)
            ON DUPLICATE KEY UPDATE year_level=VALUES(year_level),accepts_petitions=1,is_regular_offered=0,min_petitioners=VALUES(min_petitioners)',
            [$identityId, $semesterId, $yearLevel, $minimum]);
        query("INSERT INTO program_subject_petition_availability
                (program_id,subject_id,status,semester_id,opened_at,opened_by,closed_at,closed_by)
            VALUES(?,?,'OPEN',?,?,?,NULL,NULL)
            ON DUPLICATE KEY UPDATE status='OPEN',semester_id=VALUES(semester_id),opened_at=VALUES(opened_at),
                opened_by=VALUES(opened_by),closed_at=NULL,closed_by=NULL",
            [$programId, $subjectId, $semesterId, $now, $actorId]);
        $groupId = active_petition_ensure_open_batch($programId, $identityId, $semesterId);
        audit('active_petition_subject_opened', $actorId, $identityId, json_encode([
            'program_id' => $programId,'subject_id' => $subjectId,'subject_code' => $subject['subject_code'],
            'semester_id' => $semesterId,'identity_id' => $identityId,'group_id' => $groupId,'action' => $action,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        if ($ownsTransaction) $pdo->commit();
        return ['status' => 'OPEN','identity_id' => $identityId,'semester_id' => $semesterId,'group_id' => $groupId];
    } catch (Throwable $error) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
