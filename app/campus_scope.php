<?php
declare(strict_types=1);

/** NULL department is never the authority for campus access. */
function campus_director_scope(): array {
    $mode=env('DIRECTOR_CAMPUS_SCOPE_MODE');
    $name=trim(env('DIRECTOR_CAMPUS_NAME'));
    if($mode!=='single_campus' || $name==='') return ['ready'=>false,'name'=>null,
        'error'=>'Campus scope is not confirmed. An administrator must establish the assigned campus before Campus Director access is enabled.'];
    // This installation has no campus mapping model. Never treat a database
    // containing campus metadata as one campus merely because a department is NULL.
    static $hasCampusMetadata;
    $hasCampusMetadata ??= (bool)query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE()
        AND (column_name LIKE '%campus%' OR table_name LIKE '%campus%') LIMIT 1")->fetchColumn();
    if($hasCampusMetadata) return ['ready'=>false,'name'=>null,
        'error'=>'Campus records require an explicit Director-to-campus mapping. Cross-campus access is blocked until that mapping is supported.'];
    return ['ready'=>true,'name'=>$name,'error'=>''];
}
function campus_director_has_campus_access(array $user): bool {
    return ($user['role'] ?? '')==='campus_director' && campus_director_scope()['ready'];
}

/** Executive roles belong to this application's institution; departments are not their scope. */
function executive_approval_scope(array $user): array {
    if (empty($user['is_active']) || !in_array($user['role'] ?? '', ['campus_director','vpaa','university_president'], true)) {
        return ['ready'=>false,'error'=>'An active authorized stakeholder account is required.'];
    }
    // The current installation has no institution mapping model. Do not silently
    // carry instance-wide access into a future schema with institutional boundaries.
    static $hasInstitutionMetadata;
    $hasInstitutionMetadata ??= (bool)query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE()
        AND (column_name LIKE '%institution_id%' OR table_name IN ('institutions','employee_institutions')) LIMIT 1")->fetchColumn();
    if ($hasInstitutionMetadata) return ['ready'=>false,'error'=>'Institutional authorization mappings must be established before stakeholder access is enabled.'];
    return $user['role'] === 'campus_director' ? campus_director_scope() : ['ready'=>true,'error'=>''];
}
