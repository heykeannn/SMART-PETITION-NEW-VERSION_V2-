<?php
declare(strict_types=1);

/** Normalize punctuation/spacing used in institutional subject codes. */
function subject_identity_normalize_code(string $code): string {
    return preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($code))) ?? '';
}

/** Normalize display-title punctuation while preserving letters and digits. */
function subject_identity_normalize_title(string $title): string {
    $title = mb_strtoupper(trim($title), 'UTF-8');
    return preg_replace('/[^\p{L}\p{N}]/u', '', $title) ?? '';
}

function subject_identity_registry_ready(): bool {
    return (bool)query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='subject_identity_registry'")->fetchColumn();
}

function subject_identity_find(int $programId, string $code, string $title, float $units): ?int {
    if (!subject_identity_registry_ready()) return null;
    $id = query('SELECT canonical_subject_id FROM subject_identity_registry WHERE program_id=? AND normalized_code=? AND normalized_title=? AND academic_units=?',
        [$programId,subject_identity_normalize_code($code),subject_identity_normalize_title($title),number_format($units,1,'.','')])->fetchColumn();
    return $id === false ? null : (int)$id;
}

function subject_identity_duplicate_error(PDOException $error): bool {
    $driverCode=(int)($error->errorInfo[1]??0);
    return $driverCode===1062||$driverCode===1644||str_contains($error->getMessage(),'This subject already exists.');
}

/** Reserve a program-scoped master identity; its unique key is the concurrency guard. */
function subject_identity_reserve(int $programId, string $code, string $title, float $units, int $subjectId): void {
    if (!subject_identity_registry_ready()) throw new DomainException('Subject identity safeguards require migration 040.');
    $normalizedCode = subject_identity_normalize_code($code);
    $normalizedTitle = subject_identity_normalize_title($title);
    if ($programId < 1 || $subjectId < 1 || $normalizedCode === '' || $normalizedTitle === '' || $units <= 0) {
        throw new DomainException('A valid program-scoped subject identity is required.');
    }
    $existing = query('SELECT canonical_subject_id FROM subject_identity_registry WHERE program_id=? AND normalized_code=? AND normalized_title=? AND academic_units=? FOR UPDATE',
        [$programId,$normalizedCode,$normalizedTitle,number_format($units,1,'.','')])->fetchColumn();
    if ($existing !== false) {
        if ((int)$existing !== $subjectId) throw new DomainException('This subject already exists.');
        return;
    }
    try {
        query('INSERT INTO subject_identity_registry(program_id,normalized_code,normalized_title,academic_units,canonical_subject_id) VALUES(?,?,?,?,?)',
            [$programId,$normalizedCode,$normalizedTitle,number_format($units,1,'.',''),$subjectId]);
    } catch(PDOException $error) {
        if(subject_identity_duplicate_error($error))throw new DomainException('This subject already exists.');
        throw $error;
    }
}

function subject_identity_canonical_subject_id(int $programId, int $subjectId): int {
    if ($programId < 1 || $subjectId < 1) return $subjectId;
    $canonical = query('SELECT canonical_subject_id FROM subject_master_aliases WHERE program_id=? AND alias_subject_id=?',[$programId,$subjectId])->fetchColumn();
    return $canonical === false ? $subjectId : (int)$canonical;
}
