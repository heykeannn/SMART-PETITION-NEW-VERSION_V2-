<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'superadmin';
require dirname(__DIR__) . '/app/page.php';
$logs = query("SELECT a.audit_id, a.action, a.entity_id, a.details, a.ip_address, a.created_at,
    COALESCE(NULLIF(TRIM(CONCAT(e.first_name, ' ', e.last_name)), ''), u.username, 'System') AS administrator,
    CASE
        WHEN a.entity_id IS NULL THEN '-'
        WHEN a.action LIKE 'petition_group%' THEN CONCAT('Petition group #', a.entity_id)
        WHEN a.action LIKE 'petition%' THEN CONCAT('Petition #', a.entity_id)
        ELSE CONCAT('Entity #', a.entity_id)
    END AS entity_label
    FROM audit_logs a
    LEFT JOIN users u ON u.user_id = a.actor_user_id
    LEFT JOIN employees e ON e.user_id = u.user_id
    ORDER BY a.created_at DESC, a.audit_id DESC
    LIMIT 200")->fetchAll();
$totalLogs = (int)query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="<?= e(url('/assets/icons/evsu_logo.png')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="<?= e(url('/assets/css/admin_systemlogs.css')) ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
    <title>Super Admin System Logs - EVSU Petition Portal</title>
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
                    <button onclick="adminDashboard()">Dashboard</button>
                    <button onclick="adminPmanagement()">Petition Management</button>
                    <button onclick="adminUmanagement()">User Management </button>
                    <button onclick="adminWorkflow()">Workflow Monitoring</button>
                    <button onclick="adminReports()">Reports & Analytics </button>
                    <button class="dashboard">System Logs</button>
                    <button onclick="adminSettings()">Settings</button>
                    <button onclick="paosDocuments()">PAOS Documents</button>
                </nav>
            </aside>
            <main class="content">
                <div class="admin_welcome">
                    <h3>System Logs</h3>
                    <p>Track system activities, audit trails, and user actions.</p>
                </div>
                <div class="dashboard_cards">
                    <div class="logs_toolbar">
                        <div class="petition_search">
                            <i class="fa-solid fa-magnifying-glass"></i>
                            <input type="text" id="logSearch" placeholder="Search Activity...">
                        </div>
                        <div class="user_actions">
                            <select id="logUserFilter">
                                <option value="">User</option>
                                <option value="Admin">Admin</option>
                                <option value="Faculty">Faculty</option>
                                <option value="Student">Student</option>
                            </select>
                            <select id="logActivityFilter">
                                <option value="">Activity</option>
                                <option value="Approved Petition">Approved Petition</option>
                                <option value="Added Subject">Added Subject</option>
                                <option value="Reviewed Petition">Reviewed Petition</option>
                                <option value="Submitted Petition">Submitted Petition</option>
                            </select>
                            <select id="logDateFilter">
                                <option value="">Date</option>
                                <option value="Today">Today</option>
                                <option value="Yesterday">Yesterday</option>
                                <option value="This Week">This Week</option>
                            </select>
                        </div>
                    </div>
                    <div class="petition_table_container">
                        <table class="petition_table">
                            <thead>
                                <tr>
                                    <th>Date & Time</th>
                                    <th>Administrator</th>
                                    <th>Action</th>
                                    <th>Affected Entity</th>
                                    <th>Details</th>
                                    <th>IP Address</th>
                                </tr>
                            </thead>
                            <tbody id="logTableBody">
                                <?php if (!$logs): ?>
                                <tr><td colspan="6">No audit records found.</td></tr>
                                <?php else: foreach ($logs as $log): ?>
                                <tr>
                                    <td><?= e(gmdate('M j, Y g:i A', strtotime($log['created_at']))) ?> UTC</td>
                                    <td><?= e($log['administrator']) ?></td>
                                    <td><?= e(ucwords(str_replace('_', ' ', $log['action']))) ?></td>
                                    <td><?= e($log['entity_label']) ?></td>
                                    <td><?= $log['details'] !== null && $log['details'] !== '' ? nl2br(e($log['details'])) : '-' ?></td>
                                    <td><?= e($log['ip_address'] ?? '-') ?></td>
                                </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="petition_pagination">
                        <p>Showing <?= count($logs) ?> of <?= $totalLogs ?> logs</p>
                        <div class="pagination_buttons">
                            <button type="button">
                                <i class="fa-solid fa-chevron-left"></i>
                            </button>
                            <button type="button" class="active">1</button>
                            <button type="button">2</button>
                            <button type="button">
                                <i class="fa-solid fa-chevron-right"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>
    
    <script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/admin_dropdown.js')) ?>"></script>

</body>
</html>
