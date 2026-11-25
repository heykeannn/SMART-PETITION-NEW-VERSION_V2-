<?php
declare(strict_types=1);
require_once __DIR__ . '/app/bootstrap.php';
$pageRole = array_values(array_diff(array_keys(DASHBOARDS), ['student','superadmin']));
require __DIR__ . '/app/page.php';
require_once __DIR__ . '/app/petitions.php';

$error = '';
$actorStep = workflow_step_for_role($user['role']);
if ($actorStep === null) { http_response_code(403); exit('This account has no approval workflow stage.'); }

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        $groupId = filter_var(post('group_id'), FILTER_VALIDATE_INT);
        $decision = post('decision');
        if (!$groupId) throw new DomainException('Invalid petition group.');
        process_group_approval(
            (int)$groupId,
            $user['role'],
            $actorStep,
            $decision,
            post('remarks'),
            (int)$accountProfile['employee_id'],
            $user['role'] === 'department_head' ? (int)$accountProfile['department_id'] : null
        );
        flash('Petition decision recorded successfully.');
        redirect('/workflow.php');
    } catch (DomainException $exception) { $error = $exception->getMessage(); }
}

$departmentFilter = $user['role'] === 'department_head' ? ' AND s.department_id=?' : '';
$params = [$actorStep];
if ($user['role'] === 'department_head') $params[] = (int)$accountProfile['department_id'];
$groups = query(
    "SELECT g.group_id, g.reference_no, g.status, s.subject_code, s.subject_name,
            d.department_name, t.academic_year, t.semester,
            COUNT(DISTINCT p.petition_id) AS petition_count,
            pa.status AS current_approval_status
     FROM petition_groups g
     JOIN subjects s ON s.subject_id=g.subject_id
     JOIN departments d ON d.department_id=s.department_id
     JOIN semesters t ON t.semester_id=g.semester_id
     JOIN petitions p ON p.group_id=g.group_id
     LEFT JOIN petition_approvals pa ON pa.group_id=g.group_id AND pa.sequence_no=?
     WHERE g.status IN ('pending','under_review','approved','awaiting_payment')
       {$departmentFilter}
     GROUP BY g.group_id, g.reference_no, g.status, s.subject_code, s.subject_name,
              d.department_name, t.academic_year, t.semester, pa.status
     HAVING COALESCE((SELECT MAX(sequence_no) FROM petition_approvals x
                      WHERE x.group_id=g.group_id AND x.status='approved'),0)=?
     ORDER BY g.created_at ASC",
    array_merge($params, [$actorStep - 1])
)->fetchAll();
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Approval Workflow | EVSU</title><link rel="stylesheet" href="<?= e(url('/assets/css/auth.css')) ?>"></head>
<body><main style="max-width:1100px;margin:32px auto;padding:24px;background:#fff">
<h1><?= e(ucwords(str_replace('_',' ', $user['role']))) ?> Approval Queue</h1>
<?php messages($error); ?>
<p>Server-enforced workflow stage <?= (int)$actorStep ?> of <?= count(PETITION_WORKFLOW) ?>.</p>
<?php if (!$groups): ?><p>No petition groups are currently awaiting your approval.</p><?php endif; ?>
<?php foreach ($groups as $group): ?>
<section style="border:1px solid #ddd;padding:16px;margin:16px 0">
<h2><?= e($group['reference_no']) ?> — <?= e($group['subject_code']) ?></h2>
<p><?= e($group['subject_name']) ?> · <?= e($group['department_name']) ?> · <?= e($group['petition_count']) ?> petitioner(s)</p>
<p>Status: <strong><?= e($group['status']) ?></strong></p>
<form method="post" action="<?= e(url('/workflow.php')) ?>">
<?= csrf_field() ?><input type="hidden" name="group_id" value="<?= (int)$group['group_id'] ?>">
<label>Remarks<br><textarea name="remarks" rows="3" maxlength="4000" required></textarea></label><br>
<button type="submit" name="decision" value="approved">Approve</button>
<button type="submit" name="decision" value="rejected">Reject</button>
</form></section>
<?php endforeach; ?>
<a href="<?= e(url(DASHBOARDS[$user['role']])) ?>">Back to dashboard</a>
</main></body></html>
