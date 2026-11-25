<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'superadmin';
require dirname(__DIR__) . '/app/page.php';
require_once dirname(__DIR__) . '/app/petitions.php';
$petitions = superadmin_petitions();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="<?= e(url('/assets/icons/evsu_logo.png')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="<?= e(url('/assets/css/superadmin_petition_management.css')) ?>?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/css/superadmin_petition_management.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
    <title>Super Admin Petition Management - EVSU Petition Portal</title>
<meta name="app-base" content="<?= e(base_path()) ?>"><link rel="stylesheet" href="<?= e(url("/assets/css/auth.css")) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/superadmin_layout.css')) ?>">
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
                        <a href="#">My Profile</a>
                        <form class="logout_form" method="post" action="<?= e(url("/logout.php")) ?>"><?= csrf_field() ?><button type="submit" class="logout_button">Logout</button></form>
                    </div>
                </div>
            </header>
        </div>
        <div class="main_content">
            <aside class="sidebar">
                <div class="sidebar_header">
                    <h3>SUPER ADMIN</h3>
                </div>
                <nav class="sidebar_nav">
                    <button type="button" onclick="adminDashboard()">Dashboard</button>
                    <button type="button" class="dashboard" onclick="adminPmanagement()">Petition Management</button>
                    <div class="sidebar_dropdown" hidden>
                        <button type="button" class="dashboard" id="petitionManagementButton">
                            <span>Petition Management</span>
                            <span class="dropdown_arrow">⌄</span>
                        </button>
                        <div class="sidebar_dropdown_menu" id="petitionManagementMenu">
                            <button type="button" class="all_petitions">All Petitions</button>
                            <button type="button" onclick="adminPending()">Pending Petitions</button>
                            <button type="button" onclick="adminApproved()">Approved Petitions</button>
                            <button type="button" onclick="adminRejected()">Rejected Petitions</button>
                        </div>
                    </div>
                    <button type="button" onclick="adminUmanagement()">User Management</button>
                    <button type="button" onclick="adminWorkflow()">Workflow Monitorin</button>
                    <button type="button" onclick="adminReports()">Reports & Analytic</button>
                    <button type="button" onclick="adminLogs()">System Logs</button>
                    <button type="button" onclick="adminSettings()">Settings</button>
                </nav>
            </aside>
            <main class="content">
                <?php messages(); ?>
                <div class="admin_welcome">
                    <h3>All Petitions</h3>
                    <p>View and monitor all student petitions across the approval workflow.</p>
                </div>
                <nav class="section_tabs" aria-label="Petition sections">
                    <a class="section_tab active" href="<?= e(url('/superadmin/admin_petition_management.php')) ?>">All Petitions</a>
                    <a class="section_tab" href="<?= e(url('/superadmin/pending_petitions.php')) ?>">Pending Petitions</a>
                    <a class="section_tab" href="<?= e(url('/superadmin/approved_petitions.php')) ?>">Approved Petitions</a>
                    <a class="section_tab" href="<?= e(url('/superadmin/rejected_petitions.php')) ?>">Rejected Petitions</a>
                </nav>
                <div class="petition_toolbar">
                    <div class="petition_search">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <input type="text" placeholder="Search Petition...">
                    </div>
                    <button type="button" class="refresh_button">
                        <i class="fa-solid fa-rotate-right"></i> Refresh</button>
                </div>
                <div class="petition_table_container">
                    <table class="petition_table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Subject</th>
                                <th>Student</th>
                                <th>Program</th>
                                <th>Current Stage</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody id="petitionTableBody">
                            <?php foreach ($petitions as $petition): ?>
                            <tr>
                                <td><?= e($petition['reference_no']) ?></td>
                                <td><?= e($petition['subject_code']) ?></td>
                                <td><?= e($petition['first_name'] . ' ' . $petition['last_name']) ?></td>
                                <td><?= e($petition['program_code']) ?></td>
                                <td><?= e($petition['current_stage']) ?></td>
                                <td>
                                    <?php $statusClass = in_array($petition['group_status'], ['approved','completed'], true) ? 'approved' : ($petition['group_status'] === 'pending' ? 'pending' : 'review'); ?>
                                    <span class="status <?= e($statusClass) ?>">
                                        <?= e(ucwords(str_replace('_', ' ', $petition['group_status']))) ?>
                                    </span>
                                </td>
                                <td>
                                    <button type="button" class="view_button" onclick="window.location.href='<?= e(url('/superadmin/view_petition.php?id=' . $petition['petition_id'])) ?>'">View</button>
                                    <?php if (in_array($petition['group_status'], ['pending','under_review'], true)): ?>
                                    <button type="button" class="view_button cancel_petition_button js_cancel_petition"
                                        data-petition-id="<?= (int)$petition['petition_id'] ?>"
                                        data-reference="<?= e($petition['reference_no']) ?>"
                                        data-subject="<?= e($petition['subject_code'].' – '.$petition['subject_name']) ?>"
                                        data-affected="<?= (int)$petition['affected_students'] ?>">Delete</button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <div class="no_petitions" id="noPetitions">
                        <i class="fa-solid fa-folder-open"></i>
                        <h4>No petitions found</h4>
                        <p>There are currently no student petitions to display.</p>
                    </div>
                </div>
            </main>
        </div>
    </div>
    <div class="cancel_petition_modal" id="cancelPetitionModal" role="dialog" aria-modal="true" aria-labelledby="cancelPetitionTitle" hidden>
        <div class="cancel_petition_dialog" role="document">
            <div class="cancel_petition_header">
                <h3 id="cancelPetitionTitle">Delete Petition</h3>
                <button type="button" class="cancel_petition_close js_cancel_close" aria-label="Close">&times;</button>
            </div>
            <form method="post" action="<?= e(url('/superadmin/petition_action.php')) ?>" id="cancelPetitionForm" class="cancel_petition_form">
                <?= csrf_field() ?><input type="hidden" name="action" value="administrative_cancel"><input type="hidden" name="petition_id">
                <div class="cancel_petition_body">
                    <h4 class="cancel_petition_body_title">Delete Petition</h4>
                    <p>This action will administratively cancel the entire petition group and notify all affected students. Petition records will be preserved.</p>
                    <dl class="cancel_petition_details">
                        <dt>Petition Reference:</dt><dd id="cancelReference"></dd>
                        <dt>Subject:</dt><dd id="cancelSubject"></dd>
                        <dt>Affected Students:</dt><dd id="cancelAffected"></dd>
                    </dl>
                    <label for="cancelReason">Reason for Cancellation:</label>
                    <textarea id="cancelReason" name="reason" maxlength="1000" rows="4" required></textarea>
                </div>
                <div class="cancel_petition_footer">
                    <button type="button" class="js_cancel_close">Cancel</button>
                    <button type="submit" class="confirm_cancel_button">Confirm Delete</button>
                </div>
            </form>
        </div>
    </div>
    
    <script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/admin_dropdown.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/refresh.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/admin_petition_filter.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/admin_petition_cancel.js')) ?>"></script>
    
</body>
</html>
