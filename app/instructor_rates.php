<?php
declare(strict_types=1);
require_once __DIR__ . '/group_accounting.php';

function save_instructor_rate(int $facultyId, string $rate): void {
    [$actor] = workflow_actor('accounting');
    if ($facultyId < 1) throw new DomainException('Select a valid instructor.');
    $amount = cents_decimal(money_cents(trim($rate)));
    $pdo = db(); $pdo->beginTransaction();
    try {
        $record = query("SELECT f.hourly_rate FROM faculty_profiles f JOIN employees e ON e.employee_id=f.faculty_id
            JOIN users u ON u.user_id=e.user_id WHERE f.faculty_id=? AND u.role='faculty' FOR UPDATE", [$facultyId])->fetch();
        if (!$record) throw new DomainException('Instructor not found.');
        if ($record['hourly_rate'] !== $amount) {
            query('UPDATE faculty_profiles SET hourly_rate=? WHERE faculty_id=?', [$amount,$facultyId]);
            audit('instructor_rate_updated', (int)$actor['user_id'], $facultyId,
                json_encode(['previous_rate'=>$record['hourly_rate'],'new_rate'=>$amount], JSON_THROW_ON_ERROR));
        }
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
