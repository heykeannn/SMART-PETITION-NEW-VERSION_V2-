<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'campus_director';
require dirname(__DIR__) . '/app/page.php';
require_once dirname(__DIR__) . '/app/petitions.php';
require_once dirname(__DIR__) . '/app/group_accounting.php';
require_once dirname(__DIR__) . '/app/paos.php';
require_once dirname(__DIR__) . '/app/paos_view.php';

$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT);
if (!$id) {
    http_response_code(404);
    exit('Invalid petition group ID.');
}

$directorProfile = profile($user);
$directorScope = executive_approval_scope($user);
if (!$directorScope['ready']) { http_response_code(403); exit(e($directorScope['error'])); }

$identity = academic_identity_sql('s', 'v', 'g');
$group = query(
    "SELECT g.*, {$identity['code']} AS subject_code, {$identity['title']} AS subject_name, {$identity['units']} AS units, s.department_id,
            t.academic_year, t.semester, d.department_name,
            (SELECT COUNT(*) FROM petition_group_members gm JOIN petitions p2 ON p2.petition_id = gm.petition_id WHERE gm.group_id = g.group_id AND p2.status IN ('pending','under_review','approved')) AS current_petitioners
     FROM petition_groups g
     JOIN subjects s ON s.subject_id = g.subject_id
     {$identity['join']}
     JOIN semesters t ON t.semester_id = g.semester_id
     JOIN departments d ON d.department_id = s.department_id
     WHERE g.group_id = ?",
    [$id]
)->fetch();

if (!$group) {
    http_response_code(404);
    exit('Petition group not found or you do not have permission to view it.');
}
$directorAccess = executive_group_visibility($user,(int)$id,$group);
if (!$directorAccess['can_view']) {
    http_response_code(403); exit(e($directorAccess['reason']));
}

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = post('action');
    try {
        if ($action === 'decide_group') {
            $decision = post('decision');
            $remarks = post('remarks');
            process_group_approval($id, 'campus_director', 3, $decision, $remarks, (int)$directorProfile['employee_id']);
            flash('Petition group decision recorded: ' . strtoupper($decision) . '.');
            redirect('/campusdirector/view_petition.php?id=' . $id . '&paos=1');
        }
    } catch (DomainException $e) {
        $error = $e->getMessage();
    }
}

$petitions = query(
    'SELECT p.*, st.student_number, st.first_name, st.last_name, prog.program_code
     FROM petitions p
     JOIN students st ON st.student_id = p.student_id
     LEFT JOIN programs prog ON prog.program_id = st.program_id
     WHERE p.group_id = ?
     ORDER BY p.created_at ASC',
    [$id]
)->fetchAll();

$petitionsWithDocs = [];
foreach ($petitions as $p) {
    $docs = query(
        'SELECT d.*, e.first_name AS verifier_first, e.last_name AS verifier_last
         FROM petition_documents d
         LEFT JOIN employees e ON e.employee_id = d.verified_by
         WHERE d.petition_id = ?',
        [$p['petition_id']]
    )->fetchAll();
    $p['documents'] = $docs;
    $petitionsWithDocs[] = $p;
}

$approvals = query(
    'SELECT a.*, e.first_name, e.last_name
     FROM petition_approvals a
     LEFT JOIN employees e ON e.employee_id = a.approver_id
     WHERE a.group_id = ?
     ORDER BY a.sequence_no ASC',
    [$id]
)->fetchAll();

$assessments = query(
    'SELECT a.assessment_id, a.amount, a.status AS assessment_status, p.petition_id,
            COALESCE((SELECT SUM(pay.amount) FROM payments pay WHERE pay.assessment_id = a.assessment_id AND pay.status = "paid" AND pay.verified_at IS NOT NULL), 0) AS paid_amount
     FROM fee_assessments a
     JOIN petitions p ON p.petition_id = a.petition_id
     WHERE p.group_id = ? AND a.status = "issued"
     ORDER BY a.assessment_id ASC',
    [$id]
)->fetchAll();

$instructorName = query(
    "SELECT CONCAT(e.first_name, ' ', e.last_name)
     FROM employees e
     WHERE e.employee_id = ?",
    [$group['assigned_faculty_id']]
)->fetchColumn();

$statusClass = 'yellow';
if (in_array($group['status'], ['approved', 'completed'], true)) {
    $statusClass = 'green';
} elseif (in_array($group['status'], ['rejected', 'cancelled'], true)) {
    $statusClass = 'red';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="<?= e(url('/assets/css/campusdirector_dashboard.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/approval_remarks.css')) ?>">
    <link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
    <title>Campus Director | Petition Review</title>
    <meta name="app-base" content="<?= e(base_path()) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/auth.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/employee_layout.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/paos.css')) ?>">
    <style>
        .review_container { max-width: 1180px; margin: 20px auto; padding: 0 20px; }
        .review_card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 16px; overflow: hidden; }
        .review_card_header { padding: 14px 18px; background: #fafafa; border-bottom: 1px solid #eee; display: flex; justify-content: space-between; align-items: center; gap: 12px; }
        .review_card_header h3 { font-size: 16px; color: #333; margin: 0; }
        .review_card_body { padding: 16px 18px; }
        .info_grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; }
        .info_item small { display: block; color: #888; font-size: 12px; text-transform: uppercase; margin-bottom: 4px; }
        .info_item strong { font-size: 14px; color: #333; }
        .compact_table { width: 100%; border-collapse: collapse; font-size: 14px; }
        .compact_table th, .compact_table td { padding: 10px 12px; border-bottom: 1px solid #eee; text-align: left; vertical-align: middle; }
        .compact_table th { background: #f6f2f2; font-size: 13px; white-space: nowrap; }
        .compact_table tr:last-child td { border-bottom: none; }
        .status_badge.green { background: #d4edda; color: #155724; }
        .status_badge.yellow { background: #fff3cd; color: #856404; }
        .status_badge.red { background: #f8d7da; color: #721c24; }
        .back_link { display: inline-flex; align-items: center; gap: 7px; padding: 7px 12px; border: 1px solid #8b1210; border-radius: 5px; color: #8b1210; background: #fff; text-decoration: none; font-size: 13px; font-weight: 700; margin-bottom: 16px; }
        .back_link:hover { background: #f7e9e8; }
        .decision_buttons { display: flex; gap: 12px; flex-wrap: wrap; }
        .btn_approve { background: #28a745; color: #fff; border: none; padding: 10px 18px; border-radius: 6px; font-weight: 700; cursor: pointer; }
        .btn_reject { background: #dc3545; color: #fff; border: none; padding: 10px 18px; border-radius: 6px; font-weight: 700; cursor: pointer; }
        .btn_approve:hover { background: #218838; }
        .btn_reject:hover { background: #c82333; }
        .doc_link { color: #8b1210; text-decoration: none; font-weight: 600; }
        .doc_link:hover { text-decoration: underline; }
        @media (max-width: 900px) { .review_container { padding: 0 12px; } }
    </style>
    <link rel="stylesheet" href="<?= e(url('/assets/css/employee_theme.css')) ?>">
    <script defer src="<?= e(url('/assets/js/employee_sidebar_icons.js')) ?>"></script>
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/action_buttons.css')) ?>">
</head>
<body>
<div class="main">
    <div class="main2">
        <header>
            <div class="brand">
                <img src="<?= e(url('/assets/icons/evsu_logo.png')) ?>" alt="evsulogo">
                <p>Smart Petitioned Subject Management System</p>
            </div>
            <div class="student_profile" id="profileButton">
                <div class="student_container">
                    <p><?= e($displayName) ?></p>
                    <span class="dropdown_arrow">⌄</span>
                </div>
                <div class="profile_dropdown" id="profileDropdown">
                    <div class="profile_info">
                        <p><?= e($user['email']) ?></p><span><?= e($profileLabel) ?></span>
                    </div>
                    <div class="profile_divider"></div>
                    <?php require dirname(__DIR__).'/app/campus_director_profile_link.php'; ?>
                    <form class="logout_form" method="post" action="<?= e(url('/logout.php')) ?>"><?= csrf_field() ?><button type="submit" class="logout_button">Logout</button></form>
                </div>
            </div>
        </header>
    </div>
    <div class="main_content">
        <aside class="sidebar">
            <div class="sidebar_header"><h3>CAMPUS DIRECTOR</h3></div>
            <nav class="sidebar_nav">
                <a href="<?= e(url('/campusdirector/campusdirector_dashboard.php')) ?>" class="dashboard">Dashboard</a>
            </nav>
        </aside>
        <main class="content">
            <div class="review_container">
                <a href="<?= e(url('/campusdirector/campusdirector_dashboard.php')) ?>" class="back_link">
                    <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
                </a>
                <?php messages($error); ?>
                <?php
                $paosDocument = paos_available() ? paos_document((int)$id) : null;
                if ($paosDocument) {
                    echo paos_render_notice($paosDocument,$user,($_GET['paos'] ?? '') === '1'
                        ? 'PAOS document updated after your Campus Director action'
                        : 'PAOS document for this petition group');
                }
                ?>

                <div class="review_card">
                    <div class="review_card_header">
                        <h3><?= e($group['subject_code']) ?> — <?= e($group['subject_name']) ?></h3>
                        <span class="status_badge <?= $statusClass ?>"><?= e(str_replace('_', ' ', strtoupper($group['status']))) ?></span>
                    </div>
                    <div class="review_card_body">
                        <div class="info_grid">
                            <div class="info_item"><small>Reference</small><strong><?= e($group['reference_no']) ?></strong></div>
                            <div class="info_item"><small>Department</small><strong><?= e($group['department_name']) ?></strong></div>
                            <div class="info_item"><small>Academic Term</small><strong><?= e($group['academic_year']) ?> (<?= e($group['semester']) ?>)</strong></div>
                            <div class="info_item"><small>Petitioners</small><strong><?= (int)$group['current_petitioners'] ?></strong></div>
                            <div class="info_item"><small>Instructor</small><strong><?= e($instructorName ?: 'Not yet assigned') ?></strong></div>
                            <div class="info_item"><small>Status</small><strong><?= e(str_replace('_', ' ', strtoupper($group['status']))) ?></strong></div>
                        </div>
                    </div>
                </div>

                <div class="review_card">
                    <div class="review_card_header"><h3>Petitioners</h3></div>
                    <div class="review_card_body">
                        <div class="table_responsive">
                            <table class="compact_table reports_table">
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Student ID</th>
                                        <th>Program</th>
                                        <th>Declared Grade</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($petitionsWithDocs as $p): ?>
                                        <tr>
                                            <td><?= e($p['first_name'] . ' ' . $p['last_name']) ?></td>
                                            <td><?= e($p['student_number']) ?></td>
                                            <td><?= e($p['program_code'] ?: 'N/A') ?></td>
                                            <td><?= e($p['declared_grade'] ?? 'Not applicable to this petition reason') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="review_card">
                    <div class="review_card_header"><h3>Supporting Documents</h3></div>
                    <div class="review_card_body">
                        <?php foreach ($petitionsWithDocs as $p): ?>
                            <p style="margin: 0 0 8px; font-weight: 700;"><?= e($p['first_name'] . ' ' . $p['last_name']) ?></p>
                            <?php if (empty($p['documents'])): ?>
                                <p style="margin: 0 0 12px; color: #888;">No documents uploaded.</p>
                            <?php else: ?>
                                <ul style="margin: 0 0 12px 18px;">
                                    <?php foreach ($p['documents'] as $doc): ?>
                                        <li style="margin-bottom: 4px;">
                                            <a href="<?= e(url('/document.php?id=' . (int)$doc['document_id'])) ?>" class="doc_link"><?= e($doc['original_filename']) ?></a>
                                            <span class="status_badge <?= $doc['status'] === 'verified' ? 'green' : ($doc['status'] === 'rejected' ? 'red' : 'yellow') ?>">
                                                <?= e(strtoupper($doc['status'])) ?>
                                            </span>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="review_card">
                    <div class="review_card_header"><h3>Approval History</h3></div>
                    <div class="review_card_body">
                        <?php if (empty($approvals)): ?>
                            <p style="margin: 0; color: #888;">No approval records yet.</p>
                        <?php else: ?>
                            <ul style="margin: 0; padding-left: 18px;">
                                <?php foreach ($approvals as $ap): ?>
                                    <li style="margin-bottom: 8px;">
                                        Stage <?= (int)$ap['sequence_no'] ?> — <?= e(ucwords(str_replace('_', ' ', $ap['approval_role']))) ?>:
                                        <span class="status_badge <?= $ap['status'] === 'approved' ? 'green' : ($ap['status'] === 'rejected' ? 'red' : 'yellow') ?>">
                                            <?= e(strtoupper($ap['status'])) ?>
                                        </span>
                                        <?php if (!empty($ap['first_name'])): ?> by <?= e($ap['first_name'] . ' ' . $ap['last_name']) ?><?php endif; ?>
                                        <?php if (!empty($ap['remarks'])): ?> — <?= e($ap['remarks']) ?><?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="review_card">
                    <div class="review_card_header"><h3>Payment / Assessment Status</h3></div>
                    <div class="review_card_body">
                        <?php if (empty($assessments)): ?>
                            <p style="margin: 0; color: #888;">No issued assessment found.</p>
                        <?php else: ?>
                            <div class="table_responsive">
                                <table class="compact_table reports_table">
                                    <thead>
                                        <tr>
                                            <th>Assessment #</th>
                                            <th>Assessed Amount</th>
                                            <th>Paid Amount</th>
                                            <th>Remaining Balance</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($assessments as $a): ?>
                                            <?php $remaining = max(0, (float)$a['amount'] - (float)$a['paid_amount']); ?>
                                            <tr>
                                                <td>#<?= (int)$a['assessment_id'] ?></td>
                                                <td>₱<?= e(number_format((float)$a['amount'], 2, '.', ',')) ?></td>
                                                <td>₱<?= e(number_format((float)$a['paid_amount'], 2, '.', ',')) ?></td>
                                                <td>₱<?= e(number_format($remaining, 2, '.', ',')) ?></td>
                                                <td>
                                                    <?php if ((float)$a['paid_amount'] >= (float)$a['amount'] && (float)$a['amount'] > 0): ?>
                                                        <span class="status_badge green">FULLY PAID</span>
                                                    <?php elseif ((float)$a['paid_amount'] > 0): ?>
                                                        <span class="status_badge yellow">PARTIALLY PAID</span>
                                                    <?php else: ?>
                                                        <span class="status_badge red">UNPAID</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php
                if ($directorAccess['pending']):
                ?>
                <div class="review_card">
                    <div class="review_card_header"><h3>Campus Director Decision</h3></div>
                    <div class="review_card_body">
                        <form method="post" data-approval-form action="<?= e(url('/campusdirector/view_petition.php?id=' . $id)) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="decide_group">
                            <div class="approval_suggestions" role="group" aria-label="Suggested Remarks">
                                <span class="approval_suggestions_label">Suggested Remarks</span>
                                <div class="approval_suggestions_chips">
                                    <?php foreach (PETITION_APPROVAL_SUGGESTIONS as $suggestion): ?>
                                        <button type="button" class="approval_suggestion" data-approval-suggestion="<?= e($suggestion) ?>" aria-pressed="false"><?= e($suggestion) ?></button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <label class="field_label" for="remarks">Remarks</label>
                            <textarea id="remarks" name="remarks" data-approval-remarks rows="3" maxlength="4000" style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 6px; font-family: inherit; font-size: 14px;"></textarea>
                            <p class="approval_remarks_help">Remarks are optional for approval but required for rejection.</p>
                            <div class="decision_buttons">
                                <button type="submit" name="decision" value="approved" class="btn_approve">Approve</button>
                                <button type="submit" name="decision" value="rejected" class="btn_reject">Reject</button>
                            </div>
                        </form>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
</div>
<script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
<script src="<?= e(url('/assets/js/student_dropdown.js')) ?>"></script>
<script src="<?= e(asset_url('/assets/js/approval_remarks.js')) ?>"></script>
<script src="<?= e(asset_url('/assets/js/paos.js')) ?>"></script>
</body>
</html>
?>
