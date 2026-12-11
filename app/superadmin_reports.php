<?php
declare(strict_types=1);

/** Build report calendar ranges in Manila and UTC query boundaries for UTC-stored timestamps. */
function superadmin_report_period(string $key): array {
    $manila = new DateTimeZone(APP_DISPLAY_TIMEZONE);
    $utc = new DateTimeZone('UTC');
    $now = new DateTimeImmutable('now', $manila);
    $year = (int)$now->format('Y');
    $ranges = [
        'this_year' => [new DateTimeImmutable($year . '-01-01 00:00:00', $manila), new DateTimeImmutable(($year + 1) . '-01-01 00:00:00', $manila), 'This Year'],
        'last_year' => [new DateTimeImmutable(($year - 1) . '-01-01 00:00:00', $manila), new DateTimeImmutable($year . '-01-01 00:00:00', $manila), 'Last Year'],
        'this_month' => [$now->modify('first day of this month')->setTime(0, 0), $now->modify('first day of next month')->setTime(0, 0), 'This Month'],
        'last_month' => [$now->modify('first day of last month')->setTime(0, 0), $now->modify('first day of this month')->setTime(0, 0), 'Last Month'],
    ];
    if (!isset($ranges[$key])) throw new InvalidArgumentException('Invalid reporting period.');
    [$start, $end, $label] = $ranges[$key];
    return [
        'start_utc' => $start->setTimezone($utc)->format('Y-m-d H:i:s'),
        'end_utc' => $end->setTimezone($utc)->format('Y-m-d H:i:s'),
        'start' => $start->format('M j, Y'),
        'end' => $end->modify('-1 day')->format('M j, Y'),
        'start_local' => $start,
        'end_local' => $end,
        'label' => $label,
    ];
}

function superadmin_report_data(string $key): array {
    $period = superadmin_report_period($key);
    $identity = academic_identity_sql('s', 'v', 'g');
    // The final approval record is required even if a legacy row says approved.
    $rows = query("SELECT g.group_id,g.status,g.created_at,
        EXISTS(SELECT 1 FROM petition_approvals a WHERE a.group_id=g.group_id
            AND a.sequence_no=5 AND a.approval_role='university_president' AND a.status='approved') AS final_approval,
        EXISTS(SELECT 1 FROM petition_administrative_actions x WHERE x.group_id=g.group_id
            AND x.action_type='cancelled') AS admin_cancelled
        FROM petition_groups g WHERE g.created_at >= ? AND g.created_at < ?
        ORDER BY g.created_at,g.group_id", [$period['start_utc'], $period['end_utc']])->fetchAll();
    $counts = ['total'=>count($rows),'approved'=>0,'pending'=>0,'rejected'=>0];
    $monthly = [];
    $cursor = $period['start_local'];
    while ($cursor < $period['end_local']) {
        $monthly[$cursor->format('Y-m')] = ['label'=>$cursor->format('M'), 'count'=>0];
        $cursor = $cursor->modify('+1 month');
    }
    foreach ($rows as $row) {
        $status = $row['status'];
        if ($status === 'cancelled' || $status === 'rejected' || (bool)$row['admin_cancelled']) {
            ++$counts['rejected'];
        } elseif (in_array($status, ['approved','completed'], true) && (bool)$row['final_approval']) {
            ++$counts['approved'];
        } else {
            ++$counts['pending'];
        }
        $createdAt = new DateTimeImmutable((string)$row['created_at'], new DateTimeZone('UTC'));
        $monthKey = $createdAt->setTimezone(new DateTimeZone(APP_DISPLAY_TIMEZONE))->format('Y-m');
        ++$monthly[$monthKey]['count'];
    }
    $subjects = query("SELECT {$identity['code']} AS subject_code,{$identity['title']} AS subject_name,COUNT(*) AS petition_count
        FROM petition_groups g JOIN subjects s ON s.subject_id=g.subject_id {$identity['join']}
        WHERE g.created_at >= ? AND g.created_at < ?
        GROUP BY s.subject_id,s.subject_code,s.subject_name" . ($identity['join'] ? ',v.subject_code,v.subject_title' : '') . "
        ORDER BY petition_count DESC,s.subject_code LIMIT 4", [$period['start_utc'], $period['end_utc']])->fetchAll();
    return ['key'=>$key,'label'=>$period['label'],'start'=>$period['start'],'end'=>$period['end'],
        'generated_at'=>app_display_datetime(gmdate('Y-m-d H:i:s')), 'counts'=>$counts,
        'monthly'=>array_values($monthly), 'subjects'=>$subjects];
}

function superadmin_report_lines(array $report): array {
    $c = $report['counts'];
    $lines = ['Smart Petitioned Subject Management System EVSU', 'Reports & Analytics',
        'Period: ' . $report['label'] . ' (' . $report['start'] . ' to ' . $report['end'] . ')',
        'Generated: ' . $report['generated_at'], '', 'Petition group statistics',
        'Total: ' . $c['total'], 'Approved: ' . $c['approved'],
        'Pending: ' . $c['pending'], 'Rejected (including cancellations): ' . $c['rejected'],
        '', 'Monthly petition activity'];
    foreach ($report['monthly'] as $month) $lines[] = $month['label'] . ': ' . $month['count'];
    $lines[] = '';
    $lines[] = 'Petition status distribution';
    foreach (['approved','pending','rejected'] as $status) {
        $lines[] = ucfirst($status) . ': ' . $c[$status] . ' (' . ($c['total'] ? number_format(100*$c[$status]/$c['total'], 1) : '0.0') . '%)';
    }
    return $lines;
}
