<?php
declare(strict_types=1);

/** Cashier account and preview support; no financial workflow operations live here. */
function cashier_role_schema_ready(): bool {
    $role = (string)query("SELECT column_type FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='users' AND column_name='role'")->fetchColumn();
    return str_contains($role, "'cashier'");
}

function cashier_schema_ready(): bool {
    static $ready = null;
    if ($ready !== null) return $ready;
    $events = (bool)query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='group_assessment_workflow_events'")->fetchColumn();
    $ready = cashier_role_schema_ready() && $events;
    return $ready;
}

function cashier_financial_workflow_enabled(): bool {
    return filter_var(env('CASHIER_FINANCIAL_WORKFLOW_ENABLED', '0'), FILTER_VALIDATE_BOOLEAN);
}

function cashier_preview_require_schema(): void {
    if (!cashier_schema_ready()) {
        http_response_code(503);
        exit('Cashier account preview requires migration 035.');
    }
}
