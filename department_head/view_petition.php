<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'department_head';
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

// Load group details scoped to Department Head's department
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
     WHERE g.group_id = ? AND s.department_id = ?",
    [$id, (int)$accountProfile['department_id']]
)->fetch();

if (!$group) {
    http_response_code(404);
    exit('Petition group not found or you do not have permission to view it.');
}

$error = '';

// Handle POST actions
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = post('action');
    try {
        if ($action === 'assign_instructor') {
            $facultyId = filter_var(post('faculty_id'), FILTER_VALIDATE_INT);
            if (!$facultyId || $facultyId < 1) throw new DomainException('Select a valid instructor before assigning.');
            assign_group_instructor($id, (int)$facultyId);
            flash('Instructor assigned.');
            redirect('/department_head/view_petition.php?id=' . $id);
        } elseif ($action === 'verify_document') {
            $docId = (int)post('document_id');
            $docStatus = post('doc_status');
            verify_petition_document($docId, $docStatus, (int)$accountProfile['employee_id'], (int)$accountProfile['department_id']);
            flash("Document status updated to {$docStatus}.");
            redirect('/department_head/view_petition.php?id=' . $id);
        } elseif ($action === 'decide_group') {
            $decision = post('decision');
            $remarks = post('remarks');
            process_group_approval($id, 'department_head', 1, $decision, $remarks, (int)$accountProfile['employee_id'], (int)$accountProfile['department_id']);
            flash('Petition group decision recorded: ' . strtoupper($decision) . '.');
            redirect('/department_head/view_petition.php?id=' . $id . ($decision === 'approved' ? '&paos=1' : ''));
        }
    } catch (DomainException $e) {
        $error = $e->getMessage();
    }
}

// Load petitions in this cohort
$petitions = query(
    'SELECT p.*, st.student_number, st.first_name, st.last_name, prog.program_code
     FROM petitions p
     JOIN students st ON st.student_id = p.student_id
     LEFT JOIN programs prog ON prog.program_id = st.program_id
     WHERE p.group_id = ?
     ORDER BY p.created_at ASC',
    [$id]
)->fetchAll();

// Load documents for each petition
$petitionsWithDocs = [];
$totalDocs = 0;
$verifiedDocs = 0;
foreach ($petitions as $p) {
    $docs = query(
        'SELECT d.*, e.first_name AS verifier_first, e.last_name AS verifier_last
         FROM petition_documents d
         LEFT JOIN employees e ON e.employee_id = d.verified_by
         WHERE d.petition_id = ?',
        [$p['petition_id']]
    )->fetchAll();
    foreach ($docs as $d) {
        $totalDocs++;
        if ($d['status'] === 'verified') $verifiedDocs++;
    }
    $p['documents'] = $docs;
    $petitionsWithDocs[] = $p;
}

// Load approval history for this group
$approvals = query(
    'SELECT a.*, e.first_name, e.last_name
     FROM petition_approvals a
     LEFT JOIN employees e ON e.employee_id = a.approver_id
     WHERE a.group_id = ?
     ORDER BY a.sequence_no ASC',
    [$id]
)->fetchAll();

$instructors = eligible_group_instructors((int)$accountProfile['department_id'], (int)$group['subject_id']);
$assignedName = query("SELECT CONCAT(e.first_name,' ',e.last_name) FROM employees e
    JOIN users u ON u.user_id=e.user_id WHERE e.employee_id=? AND u.is_active=1", [$group['assigned_faculty_id']])->fetchColumn();
$deptHeadApproval = null;
foreach ($approvals as $appr) {
    if ($appr['approval_role'] === 'department_head' && (int)$appr['sequence_no'] === 1) {
        $deptHeadApproval = $appr;
        break;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review Petition Group | EVSU</title>
    <link rel="stylesheet" href="<?= e(url('/assets/css/department_groups.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/approval_remarks.css')) ?>">
    <link rel="shortcut icon" href="<?= e(url('/assets/icons/evsu_logo.png')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
    <meta name="app-base" content="<?= e(base_path()) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/auth.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/employee_layout.css')) ?>">
    <style>
        .review_container {
            max-width: 1200px;
            margin: 20px auto;
            padding: 0 20px;
        }
        .header_card {
            background: #fff;
            border-radius: 8px;
            padding: 24px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 24px;
        }
        .header_top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 1px solid #eee;
            padding-bottom: 16px;
            margin-bottom: 16px;
        }
        .header_title h2 {
            color: #8b1210;
            font-size: 24px;
            margin-bottom: 6px;
        }
        .header_title p {
            color: #666;
            font-size: 14px;
        }
        .badge_lg {
            padding: 6px 14px;
            font-size: 13px;
            font-weight: bold;
            border-radius: 20px;
            text-transform: uppercase;
        }
        .status_pending { background: #fff3cd; color: #856404; }
        .status_under_review { background: #cce5ff; color: #004085; }
        .status_approved { background: #d4edda; color: #155724; }
        .status_rejected { background: #f8d7da; color: #721c24; }
        .info_grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
        }
        .info_item small {
            display: block;
            color: #888;
            font-size: 12px;
            text-transform: uppercase;
            margin-bottom: 4px;
        }
        .info_item strong {
            font-size: 15px;
            color: #333;
        }
        .students_card {
            background: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 24px;
            overflow: hidden;
        }
        .card_title_bar {
            padding: 16px 24px;
            background: #fafafa;
            border-bottom: 1px solid #eee;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .card_title_bar h3 {
            font-size: 18px;
            color: #333;
        }
        .doc_badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 600;
        }
        .doc_verified { background: #d4edda; color: #155724; }
        .doc_pending { background: #fff3cd; color: #856404; }
        .doc_rejected { background: #f8d7da; color: #721c24; }
        .btn_verify_doc {
            background: #28a745;
            color: white;
            border: none;
            padding: 4px 10px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12px;
            font-weight: bold;
        }
        .btn_reject_doc {
            background: #dc3545;
            color: white;
            border: none;
            padding: 4px 10px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12px;
            font-weight: bold;
        }
        .decision_card {
            background: #fff;
            border-radius: 8px;
            padding: 24px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 40px;
        }
        .decision_card h3 {
            color: #8b1210;
            font-size: 18px;
            margin-bottom: 12px;
        }
        .decision_form textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 6px;
            font-family: inherit;
            font-size: 14px;
            margin-bottom: 16px;
            resize: vertical;
        }
        .decision_buttons {
            display: flex;
            gap: 12px;
        }
        .btn_approve {
            background: #28a745;
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 6px;
            font-size: 15px;
            font-weight: bold;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .btn_reject {
            background: #dc3545;
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 6px;
            font-size: 15px;
            font-weight: bold;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .btn_approve:hover { background: #218838; }
        .btn_reject:hover { background: #c82333; }
        .back_link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 7px 12px;
            border: 1px solid #8b1210;
            border-radius: 5px;
            color: #8b1210;
            background: #fff;
            text-decoration: none;
            font-size: 13px;
            font-weight: 700;
            line-height: 1;
            margin-bottom: 16px;
        }
        .back_link:hover { background: #f7e9e8; }
        .back_link:focus-visible { outline: 2px solid #8b1210; outline-offset: 2px; }
        .assigned_instructor_current {
            margin: 0 0 14px;
            padding: 10px 12px;
            background: #fafafa;
            border: 1px solid #eee;
            border-radius: 6px;
            font-size: 14px;
            color: #444;
        }
        .instructor_assign_form { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; }
        .instructor_assign_form .field { flex: 1 1 320px; min-width: 0; }
        .instructor_assign_form label { display: block; margin-bottom: 6px; font-weight: 700; font-size: 13px; color: #333; }
        .instructor_assign_form select {
            width: 100%; height: 38px; padding: 0 10px;
            border: 1px solid #ccc; border-radius: 6px;
            background: #fff; color: #333; font: 14px Arial, sans-serif;
        }
        .instructor_assign_form select:focus { border-color: #8b1210; outline: 2px solid rgba(139,18,16,.18); }
        .instructor_assign_form .btn_approve { height: 38px; padding: 0 14px; font-size: 13px; white-space: nowrap; }
        .instructor_assign_form .btn_approve:disabled { opacity: .55; cursor: not-allowed; }
        .instructor_hint { flex: 1 1 100%; margin: 0; color: #8b1210; font-size: 13px; font-weight: 600; }
        .table_empty { text-align: center; padding: 24px; color: #888; }
        .reason_cell { max-width: 250px; font-size: 13px; color: #444; overflow-wrap: anywhere; }
        .petition_status { font-size: 12px; font-weight: 700; color: #555; }
        .decision_summary { background: #f9f9f9; padding: 16px; border-radius: 6px; border-left: 4px solid #ccc; }
        .decision_summary.approved { border-left-color: #28a745; }
        .decision_summary.rejected { border-left-color: #dc3545; }
        .decision_summary p { margin-bottom: 6px; font-size: 14px; color: #555; }
        .decision_summary p:last-child { margin-bottom: 0; }
        .field_label { display: block; font-weight: 700; margin-bottom: 6px; color: #333; }
        @media (max-width: 700px) {
            .review_container { margin: 12px auto; padding: 0 12px; }
            .header_card, .decision_card { padding: 16px; }
            .header_top { flex-direction: column; gap: 10px; }
            .info_grid { gap: 10px; }
            .instructor_assign_form .field { flex-basis: 100%; }
            .decision_buttons { flex-wrap: wrap; }
        }
    </style>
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
                    <div class="notification" id="notificationButton">
                        <i class="fa-solid fa-bell"></i>
                        <span class="notification_badge" id="notificationBadge" hidden>0</span>
                    </div>
                    <div class="student_container">
                        <p><?= e($displayName) ?></p>
                        <span class="dropdown_arrow">⌄</span>
                    </div>
                    <div class="profile_dropdown" id="profileDropdown">
                        <div class="profile_info">
                            <p><?= e($user['email']) ?></p>
                            <span><?= e($profileLabel) ?></span>
                        </div>
                        <div class="profile_divider"></div>
                        <form class="logout_form" method="post" action="<?= e(url('/logout.php')) ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="logout_button">Logout</button>
                        </form>
                    </div>
                </div>
            </header>
        </div>

        <div class="review_container">
            <a href="<?= e(url('/department_head/departHead_petition_groups.php')) ?>" class="back_link">
                <i class="fa-solid fa-arrow-left"></i> Back to Petition Groups
            </a>

            <?php messages($error); ?>
            <?php
            $paosDocument = paos_available() ? paos_document((int)$id) : null;
            if ($paosDocument) {
                echo paos_render_notice($paosDocument,$user,($_GET['paos'] ?? '') === '1'
                    ? 'PAOS document updated after your Department Head action'
                    : 'PAOS document for this petition group');
            }
            ?>

            <!-- Header Card -->
            <div class="header_card">
                <div class="header_top">
                    <div class="header_title">
                        <h2><?= e($group['subject_code']) ?> — <?= e($group['subject_name']) ?></h2>
                        <p>Reference: <strong><?= e($group['reference_no']) ?></strong> | Department: <?= e($group['department_name']) ?></p>
                    </div>
                    <div>
                        <?php
                            $statusClass = 'status_pending';
                            if ($group['status'] === 'approved' || $group['status'] === 'completed') $statusClass = 'status_approved';
                            elseif ($group['status'] === 'under_review') $statusClass = 'status_under_review';
                            elseif ($group['status'] === 'rejected' || $group['status'] === 'cancelled') $statusClass = 'status_rejected';
                        ?>
                        <span class="badge_lg <?= $statusClass ?>">
                            • <?= e(str_replace('_', ' ', strtoupper($group['status']))) ?>
                        </span>
                    </div>
                </div>
                <div class="info_grid">
                    <div class="info_item">
                        <small>Academic Term</small>
                        <strong><?= e($group['academic_year']) ?> (<?= e($group['semester']) ?>)</strong>
                    </div>
                    <div class="info_item">
                        <small>Units</small>
                        <strong><?= e($group['units']) ?> units</strong>
                    </div>
                    <div class="info_item">
                        <small>Petitioners Count</small>
                        <strong><?= (int)$group['current_petitioners'] ?></strong>
                    </div>
                    <div class="info_item">
                        <small>Verified Documents</small>
                        <strong><?= $verifiedDocs ?> / <?= $totalDocs ?></strong>
                    </div>
                </div>
            </div>

            <div class="decision_card">
                <h3>Assigned Instructor</h3>
                <p class="assigned_instructor_current">
                    <strong><?= e($assignedName ?: 'Not yet assigned') ?></strong>
                    <?php if ($assignedName && (int)$group['assigned_faculty_id']): ?>
                        <?php $assignedRate = query('SELECT hourly_rate FROM faculty_profiles WHERE faculty_id=?', [$group['assigned_faculty_id']])->fetchColumn(); ?>
                        <span> · <?= $assignedRate === null || $assignedRate === false ? 'Not Set' : '₱'.number_format((float)$assignedRate, 2).'/hr' ?></span>
                    <?php endif; ?>
                </p>
                <?php if (!$deptHeadApproval && in_array($group['status'], ['pending','under_review'], true)): ?>
                <form method="post" class="instructor_assign_form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="assign_instructor">
                    <div class="field">
                        <label for="faculty_id">Active department instructor</label>
                        <select id="faculty_id" name="faculty_id" required>
                            <option value="">Select instructor</option>
                            <?php foreach ($instructors as $faculty): ?>
                            <option value="<?= (int)$faculty['faculty_id'] ?>" <?= (int)$group['assigned_faculty_id'] === (int)$faculty['faculty_id'] ? 'selected' : '' ?>><?= e($faculty['name']) ?> (<?= $faculty['hourly_rate'] === null ? 'Not Set' : '₱'.number_format((float)$faculty['hourly_rate'], 2).'/hr' ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn_approve" id="assignInstructorBtn" disabled>Assign Instructor</button>
                    <?php if (empty($instructors)): ?>
                        <p class="instructor_hint">No eligible active instructors are available for this subject in your department.</p>
                    <?php endif; ?>
                </form>
                <?php endif; ?>
            </div>
            <!-- Student Petitioners List -->
            <div class="students_card">
                <div class="card_title_bar">
                    <h3>Student Applicants (<?= count($petitionsWithDocs) ?>)</h3>
                </div>
                <div class="table_responsive">
                    <table class="students_table">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Program</th>
                                <th>Declared Grade</th>
                                <th>Reason</th>
                                <th>Submitted Documents</th>
                                <th>Petition Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($petitionsWithDocs)): ?>
                                <tr>
                                    <td colspan="6" class="table_empty">
                                        No student applications submitted yet for this group.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($petitionsWithDocs as $p): ?>
                                    <tr>
                                        <td>
                                            <strong><?= e($p['first_name'] . ' ' . $p['last_name']) ?></strong><br>
                                            <small style="color:#666;"><?= e($p['student_number']) ?></small>
                                        </td>
                                        <td><?= e($p['program_code'] ?? 'N/A') ?></td>
                                        <td>
                                            <span style="font-weight:bold; color:#8b1210;"><?= e($p['declared_grade']) ?></span>
                                        </td>
                                        <td class="reason_cell">
                                            <?= e($p['reason'] ?: 'No remarks provided') ?>
                                        </td>
                                        <td>
                                            <?php if (empty($p['documents'])): ?>
                                                <small style="color:#999;">No files</small>
                                            <?php else: ?>
                                                <?php foreach ($p['documents'] as $doc): ?>
                                                    <div style="margin-bottom:8px;">
                                                        <a href="<?= e(url('/document.php?id=' . $doc['document_id'])) ?>" target="_blank" style="color:#0056b3; font-weight:600; text-decoration:none;">
                                                            <i class="fa-solid fa-file-pdf"></i> <?= e($doc['original_filename']) ?>
                                                        </a>
                                                        <br>
                                                        <span class="doc_badge doc_<?= e($doc['status']) ?>">
                                                            <?= strtoupper(e($doc['status'])) ?>
                                                        </span>
                                                        
                                                        <!-- Document verification controls -->
                                                        <?php if ($doc['status'] !== 'verified'): ?>
                                                            <form method="post" action="view_petition.php?id=<?= $id ?>" style="display:inline; margin-left:6px;">
                                                                <?= csrf_field() ?>
                                                                <input type="hidden" name="action" value="verify_document">
                                                                <input type="hidden" name="document_id" value="<?= (int)$doc['document_id'] ?>">
                                                                <input type="hidden" name="doc_status" value="verified">
                                                                <button type="submit" class="btn_verify_doc" title="Mark as Verified">
                                                                    <i class="fa-solid fa-check"></i> Verify
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>

                                                        <?php if ($doc['status'] !== 'rejected'): ?>
                                                            <form method="post" action="view_petition.php?id=<?= $id ?>" style="display:inline; margin-left:4px;">
                                                                <?= csrf_field() ?>
                                                                <input type="hidden" name="action" value="verify_document">
                                                                <input type="hidden" name="document_id" value="<?= (int)$doc['document_id'] ?>">
                                                                <input type="hidden" name="doc_status" value="rejected">
                                                                <button type="submit" class="btn_reject_doc" title="Mark as Rejected">
                                                                    <i class="fa-solid fa-xmark"></i> Reject
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="petition_status">
                                                <?= strtoupper(e($p['status'])) ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Department Head Decision Card -->
            <div class="decision_card">
                <h3>Department Head Evaluation</h3>

                <?php if ($deptHeadApproval): ?>
                    <div class="decision_summary <?= $deptHeadApproval['status'] === 'approved' ? 'approved' : 'rejected' ?>">
                        <p style="margin-bottom:8px;">
                            <strong>Decision:</strong> 
                            <span class="badge_lg <?= $deptHeadApproval['status'] === 'approved' ? 'status_approved' : 'status_rejected' ?>">
                                <?= strtoupper(e($deptHeadApproval['status'])) ?>
                            </span>
                        </p>
                        <p style="margin-bottom:6px; font-size:14px; color:#555;">
                            <strong>Reviewed by:</strong> <?= e($deptHeadApproval['first_name'] . ' ' . $deptHeadApproval['last_name']) ?> on <?= e($deptHeadApproval['acted_at']) ?> UTC
                        </p>
                        <?php if (!empty($deptHeadApproval['remarks'])): ?>
                            <p style="font-size:14px; color:#444;">
                                <strong>Remarks:</strong> <?= nl2br(e($deptHeadApproval['remarks'])) ?>
                            </p>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <form method="post" action="view_petition.php?id=<?= $id ?>" class="decision_form" data-approval-form>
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
                        <label for="remarks" class="field_label">
                            Evaluation Remarks / Recommendation:
                        </label>
                        <textarea name="remarks" id="remarks" data-approval-remarks rows="4" placeholder="Enter evaluation notes, instructor recommendation, or reason if rejecting..."></textarea>
                        <p class="approval_remarks_help">Remarks are optional for approval but required for rejection.</p>

                        <div class="decision_buttons">
                            <button type="submit" name="decision" value="approved" class="btn_approve">
                                <i class="fa-solid fa-check"></i> Approve Petition Group
                            </button>
                            <button type="submit" name="decision" value="rejected" class="btn_reject" data-confirm-reject="Are you sure you want to REJECT this petition group?">
                                <i class="fa-solid fa-xmark"></i> Reject Petition Group
                            </button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/student_dropdown.js')) ?>"></script>
    <script src="<?= e(asset_url('/assets/js/approval_remarks.js')) ?>"></script>
    <script>
        (function () {
            const select = document.getElementById('faculty_id');
            const button = document.getElementById('assignInstructorBtn');
            if (!select || !button) return;
            const sync = () => { button.disabled = !select.value; };
            select.addEventListener('change', sync);
            sync();
        })();
    </script>
</body>
</html>
