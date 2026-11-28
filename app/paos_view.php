<?php
declare(strict_types=1);
require_once __DIR__ . '/paos.php';

function paos_format_datetime(?string $value): string {
    if ($value === null || $value === '') return '—';
    $time = strtotime($value);
    return $time === false ? e($value) : gmdate('M j, Y g:i A',$time) . ' UTC';
}

function paos_document_url(int $groupId, string $mode = 'view', ?int $version = null): string {
    $query = ['group_id'=>$groupId,'mode'=>$mode];
    if ($version !== null) $query['version'] = $version;
    return url('/paos_document.php?' . http_build_query($query));
}

function paos_render_status_badge(array $document): string {
    $status = (string)$document['status'];
    return '<span class="status_badge ' . e(paos_status_class($status)) . '"><span class="badge_dot"></span>' . e(paos_status_label($status)) . '</span>';
}

function paos_render_actions(array $document, array $user, bool $showHistory = false): string {
    $groupId = (int)$document['group_id'];
    $currentVersion = (int)$document['current_version'];
    $status = (string)$document['status'];
    $canView = paos_can_view($user,$groupId);
    $html = '<div class="paos_actions">';
    if ($canView && $currentVersion > 0 && $status !== 'generation_failed') {
        $html .= '<a class="paos_btn paos_btn_primary" target="_blank" rel="noopener" href="' . e(paos_document_url($groupId,'view')) . '"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i> View PAOS</a>';
        $html .= '<a class="paos_btn" href="' . e(paos_document_url($groupId,'download')) . '"><i class="fa-solid fa-download" aria-hidden="true"></i> Download PDF</a>';
    } elseif ($canView && $currentVersion > 0 && $status === 'generation_failed') {
        $html .= '<a class="paos_btn" target="_blank" rel="noopener" href="' . e(paos_document_url($groupId,'view',$currentVersion)) . '"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> View last successful version (v' . $currentVersion . ')</a>';
    }
    if ($canView && $status === 'generation_failed' && paos_can_retry($user,$document)) {
        $html .= '<form method="post" action="' . e(url('/paos_documents.php')) . '" class="paos_inline_form">' . csrf_field()
            . '<input type="hidden" name="action" value="paos_retry"><input type="hidden" name="group_id" value="' . $groupId . '">'
            . '<button type="submit" class="paos_btn paos_btn_warn"><i class="fa-solid fa-rotate" aria-hidden="true"></i> Retry generation</button></form>';
    }
    if ($showHistory && $canView) {
        $html .= '<a class="paos_btn paos_btn_ghost" href="' . e(url('/paos_documents.php?group_id=' . $groupId)) . '"><i class="fa-solid fa-list" aria-hidden="true"></i> Version history</a>';
    }
    $html .= '</div>';
    return $html;
}

function paos_render_notice(array $document, array $user, string $title = 'PAOS document updated'): string {
    $currentVersion = (int)$document['current_version'];
    $version = $currentVersion > 0 ? paos_version((int)$document['paos_id'],$currentVersion) : null;
    $updated = $version['generated_at'] ?? $document['updated_at'];
    $status = (string)$document['status'];
    $html = '<section class="paos_notice" role="status" aria-live="polite" data-paos-notice>';
    $html .= '<div class="paos_notice_head"><div><p class="paos_eyebrow">PAOS DOCUMENT</p><h3>' . e($title) . '</h3></div>' . paos_render_status_badge($document) . '</div>';
    $html .= '<dl class="paos_meta">';
    $html .= '<div><dt>Control number</dt><dd>' . e($document['control_no'] ?: 'Pending assignment') . '</dd></div>';
    $html .= '<div><dt>Document version</dt><dd>' . ($currentVersion > 0 ? 'Version ' . $currentVersion : 'Not generated') . '</dd></div>';
    $html .= '<div><dt>Current stage</dt><dd>' . e(paos_stage_label((int)$document['current_stage'])) . '</dd></div>';
    $html .= '<div><dt>Document status</dt><dd>' . e(paos_status_label($status)) . '</dd></div>';
    $html .= '<div><dt>Last updated</dt><dd>' . paos_format_datetime($updated) . '</dd></div>';
    $html .= '</dl>';
    if ($status === 'generation_failed') {
        $html .= '<p class="paos_alert" role="alert"><strong>PDF generation failed for stage ' . (int)($document['pending_stage'] ?? 0) . '.</strong> The approval remains committed. Retry generation without repeating the approval.</p>';
    }
    $html .= paos_render_actions($document,$user,true);
    $html .= '<button type="button" class="paos_dismiss" data-paos-dismiss aria-label="Close PAOS notice">Close</button>';
    $html .= '</section>';
    return $html;
}

function paos_render_summary(array $document): string {
    $version = (int)$document['current_version'] > 0 ? paos_version((int)$document['paos_id'],(int)$document['current_version']) : null;
    $html = '<section class="paos_card"><div class="paos_card_head"><div><p class="paos_eyebrow">PAOS REGISTRY RECORD</p><h3>' . e($document['control_no'] ?: 'Control number pending') . '</h3></div>' . paos_render_status_badge($document) . '</div><div class="paos_card_body"><dl class="paos_meta">';
    $rows = [
        'Petition reference'=>$document['reference_no'] ?? '',
        'Subject'=>trim(($document['subject_code'] ?? '') . ' - ' . ($document['subject_name'] ?? '')),
        'Academic year / semester'=>trim(($document['academic_year'] ?? '') . ' / ' . ($document['semester'] ?? '')),
        'Assigned instructor'=>$document['instructor'] ?? '',
        'Current stage'=>paos_stage_label((int)$document['current_stage']),
        'Current version'=>$version ? 'Version ' . (int)$version['version_no'] : 'Not generated',
        'First generated'=>$document['first_generated_at'] ?? null,
        'Last updated'=>$document['updated_at'] ?? null,
    ];
    foreach ($rows as $label=>$value) {
        $html .= '<div><dt>' . e($label) . '</dt><dd>' . (in_array($label,['First generated','Last updated'],true) ? paos_format_datetime($value) : e($value !== '' ? $value : '—')) . '</dd></div>';
    }
    if (!empty($document['closure_reason'])) $html .= '<div class="paos_wide"><dt>Closure reason</dt><dd>' . e($document['closure_reason']) . '</dd></div>';
    if (!empty($document['closed_at'])) $html .= '<div><dt>Closed at</dt><dd>' . paos_format_datetime($document['closed_at']) . '</dd></div>';
    $html .= '</dl></div></section>';
    return $html;
}

function paos_render_version_history(array $versions, int $groupId): string {
    $html = '<section class="paos_card"><div class="paos_card_head"><div><p class="paos_eyebrow">DOCUMENT HISTORY</p><h3>Version history</h3></div></div><div class="paos_card_body">';
    if (!$versions) {
        $html .= '<p class="paos_empty">No PAOS version has been generated yet.</p></div></section>';
        return $html;
    }
    $html .= '<div class="table_responsive"><table class="reports_table paos_table"><thead><tr><th scope="col">Version</th><th scope="col">Stage</th><th scope="col">Recorded actor</th><th scope="col">Approved at</th><th scope="col">Generated at</th><th scope="col">SHA-256</th><th scope="col">File</th></tr></thead><tbody>';
    foreach ($versions as $version) {
        $hash = (string)$version['sha256'];
        $html .= '<tr><td><strong>v' . (int)$version['version_no'] . '</strong></td><td>' . e(paos_stage_label((int)$version['workflow_stage'])) . '</td><td>' . e($version['actor_name']) . '</td><td>' . paos_format_datetime($version['approved_at']) . '</td><td>' . paos_format_datetime($version['generated_at']) . '</td><td><code title="' . e($hash) . '">' . e(substr($hash,0,12)) . '…</code></td><td><a class="paos_link" target="_blank" rel="noopener" href="' . e(paos_document_url($groupId,'view',(int)$version['version_no'])) . '">View</a> <a class="paos_link" href="' . e(paos_document_url($groupId,'download',(int)$version['version_no'])) . '">Download</a></td></tr>';
    }
    $html .= '</tbody></table></div></div></section>';
    return $html;
}
