<?php
declare(strict_types=1);
require_once __DIR__ . '/group_accounting.php';

function instructor_rate_schema_ready(): bool {
    static $ready = null;
    if ($ready === null) {
        $ready = (bool) query("SELECT 1 FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='instructor_rate_history'")->fetchColumn();
    }
    return $ready;
}

/**
 * Super Admin is the sole authority for instructor hourly rates.
 * Accounting and every other role remain read-only. A history row is written
 * in the same transaction as the profile update; unchanged values are not
 * recorded as changes and therefore cannot inflate the audit trail.
 */
function save_instructor_rate(int $facultyId, string $rate, ?string $reason = null): void {
    [$actor] = workflow_actor('superadmin');
    if ($facultyId < 1) throw new DomainException('Select a valid instructor.');
    $reason = trim((string) $reason);
    if (mb_strlen($reason) > 255) throw new DomainException('Keep the rate change reason within 255 characters.');
    if (!instructor_rate_schema_ready()) throw new DomainException('Instructor rate history storage is not available. Apply migration 034 before changing rates.');
    $amount = cents_decimal(money_cents(trim($rate)));
    $pdo = db();
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        $record = query("SELECT f.hourly_rate FROM faculty_profiles f JOIN employees e ON e.employee_id=f.faculty_id
            JOIN users u ON u.user_id=e.user_id WHERE f.faculty_id=? AND u.role='faculty' FOR UPDATE", [$facultyId])->fetch();
        if (!$record) throw new DomainException('Instructor not found.');
        if ($record['hourly_rate'] !== $amount) {
            query('UPDATE faculty_profiles SET hourly_rate=? WHERE faculty_id=?', [$amount, $facultyId]);
            query('INSERT INTO instructor_rate_history (faculty_id,previous_rate,new_rate,actor_user_id,reason)
                VALUES (?,?,?,?,?)', [$facultyId, $record['hourly_rate'], $amount, (int)$actor['user_id'], $reason === '' ? null : $reason]);
            $historyId = (int) $pdo->lastInsertId();
            audit('instructor_rate_updated', (int)$actor['user_id'], $facultyId,
                json_encode([
                    'previous_rate'=>$record['hourly_rate'],
                    'new_rate'=>$amount,
                    'reason'=>$reason === '' ? null : $reason,
                    'rate_history_id'=>$historyId,
                    'authority'=>'superadmin',
                ], JSON_THROW_ON_ERROR));
        }
        if ($ownsTransaction) $pdo->commit();
    } catch (Throwable $error) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
