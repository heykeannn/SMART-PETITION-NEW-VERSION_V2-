<?php
declare(strict_types=1);
require_once __DIR__ . '/cashier_schema.php';
require_once __DIR__ . '/group_accounting.php';

/** Read-only records from the existing Accounting data model. */
function cashier_preview_groups(): array {
    return accounting_groups();
}

function cashier_preview_group(int $groupId): array {
    return accounting_group($groupId);
}

function cashier_preview_assessment(int $groupId): array|false {
    return query('SELECT * FROM group_assessments WHERE group_id=?', [$groupId])->fetch();
}
