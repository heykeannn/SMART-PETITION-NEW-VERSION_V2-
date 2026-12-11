<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';

function student_middle_name_supported(): bool {
    return (bool)query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='students' AND COLUMN_NAME='middle_name'")->fetchColumn();
}

function update_student_settings(array $fields): void {
    $actor = current_user();
    if (!$actor || $actor['role'] !== 'student') throw new DomainException('Only students can update their own profile.');
    $names = [];
    foreach (['first_name', 'middle_name', 'last_name'] as $key) {
        if (!is_string($fields[$key] ?? '')) throw new DomainException('Enter valid names.');
        $names[$key] = trim($fields[$key] ?? '');
        if (($key !== 'middle_name' && $names[$key] === '') || mb_strlen($names[$key]) > 100
            || preg_match('/[\x00-\x1F\x7F]/u', $names[$key])) {
            throw new DomainException('First and last names are required. Names must be at most 100 characters without control characters.');
        }
    }
    $year = $fields['year_level'] ?? null;
    if (!is_string($year) || !in_array($year, ['1', '2', '3', '4'], true)) throw new DomainException('Select a year level from 1st to 4th Year.');
    $hasMiddle = student_middle_name_supported();
    if (!$hasMiddle && $names['middle_name'] !== '') throw new DomainException('Middle name updates are not available yet. Please contact the administrator.');
    $pdo = db();
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    else $pdo->exec('SAVEPOINT student_settings_update');
    try {
        $before = query('SELECT * FROM students WHERE user_id=? FOR UPDATE', [$actor['user_id']])->fetch();
        if (!$before) throw new DomainException('Student profile not found.');
        $sql = 'UPDATE students SET first_name=?, last_name=?, year_level=?';
        $params = [$names['first_name'], $names['last_name'], (int)$year];
        if ($hasMiddle) { $sql .= ', middle_name=?'; $params[] = $names['middle_name'] === '' ? null : $names['middle_name']; }
        $params[] = $actor['user_id'];
        query($sql . ' WHERE user_id=?', $params);

        // Student account edits leave academic profile preferences and assignments untouched.
        $changes = [];
        foreach (['first_name', 'last_name', 'year_level', ...($hasMiddle ? ['middle_name'] : [])] as $key) {
            $after = $key === 'year_level' ? $year : $names[$key];
            if ((string)($before[$key] ?? '') !== (string)$after) $changes[$key] = ['from'=>$before[$key] ?? null, 'to'=>$after];
        }
        if ($changes) audit('student_profile_updated', (int)$actor['user_id'], (int)$before['student_id'], json_encode($changes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        if ($ownsTransaction) $pdo->commit();
        else $pdo->exec('RELEASE SAVEPOINT student_settings_update');
    } catch (Throwable $error) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        elseif (!$ownsTransaction) $pdo->exec('ROLLBACK TO SAVEPOINT student_settings_update');
        throw $error;
    }
    // Only identity is stored in the session. profile() reloads academic data on every request.
}
