<?php
declare(strict_types=1);

/** All report dates use the database connection's UTC timezone and half-open ranges. */
function superadmin_report_period(string $key): array {
    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $year = (int)$now->format('Y');
    $month = (int)$now->format('n');
    $ranges = [
        'this_year' => ["$year-01-01", ($year + 1) . '-01-01', 'This Year'],
        'last_year' => [($year - 1) . '-01-01', "$year-01-01", 'Last Year'],
        'this_month' => [$now->format('Y-m-01'), $now->modify('first day of next month')->format('Y-m-d'), 'This Month'],
        'last_month' => [$now->modify('first day of last month')->format('Y-m-d'), $now->format('Y-m-01'), 'Last Month'],
    ];
    if (!isset($ranges[$key])) throw new InvalidArgumentException('Invalid reporting period.');
    return $ranges[$key];
}

function superadmin_report_data(string $key): array {
    [$start, $end, $label] = superadmin_report_period($key);
    $identity = academic_identity_sql('s', 'v', 'g');
    // The final approval record is required even if a legacy row says approved.
    $rows = query("SELECT g.group_id,g.status,g.created_at,
        EXISTS(SELECT 1 FROM petition_approvals a WHERE a.group_id=g.group_id
            AND a.sequence_no=5 AND a.approval_role='university_president' AND a.status='approved') AS final_approval,
        EXISTS(SELECT 1 FROM petition_administrative_actions x WHERE x.group_id=g.group_id
            AND x.action_type='cancelled') AS admin_cancelled
        FROM petition_groups g WHERE g.created_at >= ? AND g.created_at < ?
        ORDER BY g.created_at,g.group_id", [$start, $end])->fetchAll();
    $counts = ['total'=>count($rows),'approved'=>0,'pending'=>0,'rejected'=>0];
    $monthly = [];
    $cursor = new DateTimeImmutable($start, new DateTimeZone('UTC'));
    $stop = new DateTimeImmutable($end, new DateTimeZone('UTC'));
    while ($cursor < $stop) {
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
        ++$monthly[substr($row['created_at'], 0, 7)]['count'];
    }
    $subjects = query("SELECT {$identity['code']} AS subject_code,{$identity['title']} AS subject_name,COUNT(*) AS petition_count
        FROM petition_groups g JOIN subjects s ON s.subject_id=g.subject_id {$identity['join']}
        WHERE g.created_at >= ? AND g.created_at < ?
        GROUP BY s.subject_id,s.subject_code,s.subject_name" . ($identity['join'] ? ',v.subject_code,v.subject_title' : '') . "
        ORDER BY petition_count DESC,s.subject_code LIMIT 4", [$start,$end])->fetchAll();
    return ['key'=>$key,'label'=>$label,'start'=>$start,'end'=>$end,
        'generated_at'=>gmdate('Y-m-d H:i:s') . ' UTC', 'counts'=>$counts,
        'monthly'=>array_values($monthly), 'subjects'=>$subjects];
}

function superadmin_report_lines(array $report): array {
    $c = $report['counts'];
    $lines = ['Smart Petitioned Subject Management System EVSU', 'Reports & Analytics',
        'Period: ' . $report['label'] . ' (' . $report['start'] . ' to ' . date('Y-m-d', strtotime($report['end'] . ' -1 day')) . ')',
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
