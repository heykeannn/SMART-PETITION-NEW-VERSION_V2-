<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'campus_director';
require dirname(__DIR__) . '/app/page.php';

// Fetch petition groups that are relevant to Campus Director for the director's campus.
// A group belongs to the director's campus if its subject's department matches the employee's department_id.
$directorProfile = profile($user);
$directorDeptId = (int)($directorProfile['department_id'] ?? 0);

$where = '';
$params = [];
if ($directorDeptId > 0) {
    $where = ' AND s.department_id = ?';
    $params[] = $directorDeptId;
}

// Fetch all petition groups that are in workflow or completed/rejected
$rawGroups = query("
    SELECT
        g.group_id,
        g.reference_no,
        g.status AS group_status,
        s.subject_code,
        s.subject_name AS subject_title,
        CONCAT(e.first_name, ' ', e.last_name) AS instructor,
        (SELECT COUNT(*) FROM petition_group_members gm JOIN petitions p2 ON p2.petition_id = gm.petition_id WHERE gm.group_id = g.group_id AND p2.status IN ('pending','under_review','approved')) AS petitioners,
        COALESCE(ap.completed_step, 0) AS completed_step,
        ap_cd.status AS cd_approval_status
    FROM petition_groups g
    JOIN subjects s ON s.subject_id = g.subject_id
    LEFT JOIN employees e ON e.employee_id = g.assigned_faculty_id
    LEFT JOIN (
        SELECT group_id, MAX(CASE WHEN status = 'approved' THEN sequence_no ELSE 0 END) AS completed_step
        FROM petition_approvals
        GROUP BY group_id
    ) ap ON ap.group_id = g.group_id
    LEFT JOIN petition_approvals ap_cd ON ap_cd.group_id = g.group_id AND ap_cd.sequence_no = 3 AND ap_cd.approval_role = 'campus_director'
    WHERE g.status NOT IN ('cancelled')
      $where
    ORDER BY g.created_at DESC
", $params)->fetchAll();

// Process overview counts and formatted rows
$awaitingCount = 0;
$actedCount = 0;
$affectedStudents = 0;
$subject_summary = [];

foreach ($rawGroups as $row) {
    $completedStep = (int)$row['completed_step'];
    $groupStatus = $row['group_status'];
    $cdStatus = $row['cd_approval_status'];

    // Determine status string for Campus Director view
    // Sequence 1: department_head, Sequence 2: accounting, Sequence 3: campus_director
    if ($groupStatus === 'rejected') {
        $displayStatus = 'REJECTED';
    } elseif ($groupStatus === 'approved' || $groupStatus === 'completed') {
        $displayStatus = 'APPROVED';
    } elseif ($completedStep >= 3) {
        $displayStatus = 'APPROVED';
    } elseif ($completedStep === 2 && $groupStatus === 'under_review') {
        $displayStatus = 'AWAITING MY APPROVAL';
    } elseif ($completedStep === 1) {
        $displayStatus = 'AWAITING PAYMENT';
    } else {
        $displayStatus = 'PENDING';
    }

    // Card counts logic:
    // AWAITING MY APPROVAL: sequence 2 approved, sequence 3 not acted on, group is under_review
    if ($completedStep === 2 && $groupStatus === 'under_review') {
        $awaitingCount++;
        $affectedStudents += (int)$row['petitioners'];
    }
    // ACTED ON: campus director has a record in petition_approvals (sequence 3)
    if (!empty($cdStatus)) {
        $actedCount++;
    }

    $subject_summary[] = [
        'group_id' => $row['group_id'],
        'reference' => $row['reference_no'],
        'subject_code' => $row['subject_code'],
        'subject_title' => $row['subject_title'],
        'petitioners' => $row['petitioners'],
        'instructor' => $row['instructor'] ?: 'Not yet assigned',
        'status' => $displayStatus,
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="<?= e(url('/assets/css/campusdirector_dashboard.css')) ?>">
    <link rel="shortcut icon" href="<?= e(url('/assets/icons/evsu_logo.png')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
    <title>Campus Director | Dashboard</title>
<meta name="app-base" content="<?= e(base_path()) ?>"><link rel="stylesheet" href="<?= e(url("/assets/css/auth.css")) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/employee_layout.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/skeleton_loading.css')) ?>">
    <script src="<?= e(asset_url('/assets/js/skeleton_loading.js')) ?>"></script>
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
                        <div class="notification_dropdown" id="notificationDropdown">
                            <div class="notification_header">
                                <strong>Notifications</strong>
                                <button type="button" id="markAllRead">Mark all as read</button>
                            </div>
                        </div>
                    </div>
                    <div class="student_container">
                        <p><?= e($displayName) ?></p>
                        <span class="dropdown_arrow">⌄</span>
                    </div>
                    <div class="profile_dropdown" id="profileDropdown">
                        <div class="profile_info">
                            <p><?= e($user["email"]) ?></p><span><?= e($profileLabel) ?></span>
                        </div>
                        <div class="profile_divider"></div>
                        <form class="logout_form" method="post" action="<?= e(url("/logout.php")) ?>"><?= csrf_field() ?><button type="submit" class="logout_button">Logout</button></form>
                    </div>
                </div>
            </header>
        </div>
        <div class="main_content">
            <aside class="sidebar">
                <div class="sidebar_header">
                    <h3>CAMPUS DIRECTOR</h3>
                </div>
                <nav class="sidebar_nav">
                    <button class="dashboard">Dashboard</button>
                </nav>
            </aside>
            <main class="content">
                <div class="skeleton_scope" data-skeleton="campus_director">
                    <div class="skeleton_overlay skeleton_executive" aria-hidden="true">
                        <div class="studentwelcome skeleton_welcome">
                            <span class="skel_line skel_w320 skel_h34"></span>
                            <span class="skel_line skel_w360 skel_h14"></span>
                        </div>
                        <div class="reports_container">
                            <div class="report_section">
                                <span class="skel_line skel_w160 skel_h16"></span>
                                <div class="dashboard_cards skeleton_cards">
                                    <?php for ($i = 0; $i < 3; $i++): ?>
                                        <div class="report_card skeleton_card">
                                            <span class="skel_line skel_w110 skel_h12"></span>
                                            <span class="skel_line skel_w90 skel_h30"></span>
                                        </div>
                                    <?php endfor; ?>
                                </div>
                            </div>
                            <div class="report_section">
                                <span class="skel_line skel_w190 skel_h16"></span>
                                <div class="table_card_container skeleton_table">
                                    <div class="table_toolbar">
                                        <span class="skel_line skel_w280 skel_h38"></span>
                                        <span class="skel_line skel_w160 skel_h38"></span>
                                    </div>
                                    <div class="skeleton_table_body">
                                        <div class="skeleton_table_head">
                                            <?php for ($i = 0; $i < 6; $i++): ?>
                                                <span class="skel_line skel_w70 skel_h11"></span>
                                            <?php endfor; ?>
                                        </div>
                                        <?php for ($row = 0; $row < 5; $row++): ?>
                                            <div class="skeleton_table_row">
                                                <span class="skel_line skel_w90 skel_h12"></span>
                                                <span class="skel_line skel_w120 skel_h12"></span>
                                                <span class="skel_line skel_w40 skel_h12"></span>
                                                <span class="skel_line skel_w100 skel_h12"></span>
                                                <span class="skel_line skel_w80 skel_h22 skel_round"></span>
                                                <span class="skel_line skel_w44 skel_h26"></span>
                                            </div>
                                        <?php endfor; ?>
                                    </div>
                                    <div class="table_footer">
                                        <span class="skel_line skel_w180 skel_h12"></span>
                                        <span class="skel_line skel_w90 skel_h30 skel_round"></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="skeleton_content" data-skeleton-content>
                        <div class="studentwelcome">
                            <h3>EVSU Campus Director Approval Queue</h3>
                    <p>Review petition requests requiring your approval or action.</p>
                </div>
                <div class="reports_container">
                    <div class="report_section">
                        <h4 class="section_title">Petition Overview</h4>
                        <div class="dashboard_cards">
                            <div id="card2" class="report_card">
                                <span>AWAITING MY APPROVAL</span>
                                <h2><?= (int)$awaitingCount ?></h2>
                            </div>
                            <div id="card3" class="report_card">
                                <span>ACTED ON</span>
                                <h2><?= (int)$actedCount ?></h2>
                            </div>
                            <div id="card4" class="report_card">
                                <span>STUDENTS AFFECTED</span>
                                <h2><?= (int)$affectedStudents ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="report_section">
                        <h4 class="section_title">Per-Subject Summary</h4>
                        <div class="table_card_container">
                            <div class="table_toolbar">
                                <div class="search_box">
                                    <i class="fa-solid fa-magnifying-glass"></i>
                                    <input type="text" placeholder="Search reference or subject">
                                </div>
                                <div class="filter_box">
                                    <select name="status_filter" id="statusFilter">
                                        <option value="">All statuses</option>
                                        <option value="AWAITING MY APPROVAL">Awaiting My Approval</option>
                                        <option value="APPROVED">Approved</option>
                                        <option value="REJECTED">Rejected</option>
                                        <option value="CLASS ACTIVATED">Class Activated</option>
                                    </select>
                                </div>
                            </div>
                            <div class="table_responsive">
                                <table class="reports_table">
                                    <thead>
                                        <tr>
                                            <th>Reference</th>
                                            <th>Subject</th>
                                            <th>Petitioners</th>
                                            <th>Instructor</th>
                                            <th>Status</th>
                                            <th class="text_center">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!empty($subject_summary)): ?>
                                            <?php foreach ($subject_summary as $row): ?>
                                                <?php 
                                                    $status_upper = strtoupper($row['status'] ?? '');
                                                    $badge_class = '';
                                                    if (in_array($status_upper, ['CLASS ACTIVATED', 'FULLY APPROVED'])) {
                                                        $badge_class = 'green';
                                                    } elseif (in_array($status_upper, ['AWAITING PAYMENT', 'FOR DEPARTMENT HEAD REVIEW', 'PENDING'])) {
                                                        $badge_class = 'yellow';
                                                    } elseif ($status_upper === 'REJECTED') {
                                                        $badge_class = 'red';
                                                    }
                                                ?>
                                                <tr>
                                                    <td class="ref_code"><?php echo htmlspecialchars($row['reference'] ?? 'EVSU-PSMS-2026-0001'); ?></td>
                                                    <td>
                                                        <div class="subject_cell">
                                                            <span class="subject_code"><?php echo htmlspecialchars($row['subject_code'] ?? $row['subject']); ?></span>
                                                            <span class="subject_title"><?php echo htmlspecialchars($row['subject_title'] ?? 'Subject Description'); ?></span>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <span class="petitioner_count"><?php echo htmlspecialchars($row['petitioners']); ?></span>
                                                    </td>
                                                    <td class="instructor_name"><?php echo htmlspecialchars($row['instructor']); ?></td>
                                                    <td>
                                                        <span class="status_badge <?php echo $badge_class; ?>">
                                                            <span class="badge_dot"></span>
                                                            <?php echo htmlspecialchars($status_upper); ?>
                                                        </span>
                                                    </td>
                                                    <td class="text_center">
                                                        <a href="<?= e(url('/campusdirector/view_petition.php?id=' . (int)$row['group_id'])) ?>" class="btn_open">Open</a>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr class="empty_row">
                                                <td colspan="6">
                                                    <div class="empty_state">
                                                        <i class="fa-solid fa-folder-open"></i>
                                                        <p>No record found</p>
                                                        <span>There are currently no subject petition records available.</span>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php if (!empty($subject_summary)): ?>
                                <div class="table_footer">
                                    <span class="footer_info">Showing <?php echo count($subject_summary); ?> of 10 petition group(s)</span>
                                    <div class="pagination">
                                        <button type="button" class="page_btn" disabled><i class="fa-solid fa-chevron-left"></i></button>
                                        <span class="page_num">1 / 2</span>
                                        <button type="button" class="page_btn"><i class="fa-solid fa-chevron-right"></i></button>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    </div>
                    </div>
                </div>
            </main>
        </div>
    </div>
    
    <script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/student_dropdown.js')) ?>"></script>
    
</body>
</html>
