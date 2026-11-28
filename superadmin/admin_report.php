<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'superadmin';
require dirname(__DIR__) . '/app/page.php';
require_once dirname(__DIR__) . '/app/superadmin_reports.php';
$period = is_string($_GET['period'] ?? null) ? $_GET['period'] : 'this_year';
try { $report = superadmin_report_data($period); }
catch (InvalidArgumentException $error) { http_response_code(400); exit(e($error->getMessage())); }
$counts = $report['counts'];
$maximum = max(array_column($report['monthly'], 'count'));
$axisMaximum = max(4, (int)ceil($maximum / 4) * 4);
$approvedEnd = $counts['total'] ? 100 * $counts['approved'] / $counts['total'] : 0;
$pendingEnd = $counts['total'] ? 100 * ($counts['approved'] + $counts['pending']) / $counts['total'] : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="<?= e(url('/assets/icons/evsu_logo.png')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="<?= e(url('/assets/css/admin_reports.css') . '?v=' . filemtime(dirname(__DIR__) . '/assets/css/admin_reports.css')) ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
    <title>Super Admin Reports & Analytics - EVSU Petition Portal</title>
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
                    <button onclick="adminUmanagement()">User Management</button>
                    <button onclick="adminWorkflow()">Workflow Monitoring</button>
                    <button class="dashboard">Reports & Analytics</button>
                    <button onclick="adminLogs()">System Logs</button>
                    <button onclick="adminSettings()">Settings</button>
                </nav>
            </aside>
            <main class="content">
                <div class="admin_welcome">
                    <h3>Reports & Analytics</h3>
                    <p>View system statistics and petition performance.</p>
                </div>
                <div class="reports_toolbar">
                    <div class="reports_filter">
                        <select id="reportPeriod" aria-label="Reporting period" onchange="location.href='<?= e(url('/superadmin/admin_report.php')) ?>?period='+encodeURIComponent(this.value)">
                            <?php foreach (['this_year'=>'This Year','last_year'=>'Last Year','this_month'=>'This Month','last_month'=>'Last Month'] as $key=>$label): ?>
                            <option value="<?= e($key) ?>" <?= $period === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="button" class="generate_report_button" onclick="location.href='<?= e(url('/superadmin/report_export.php')) ?>?period=<?= e($period) ?>&format=html'">
                        <i class="fa-solid fa-file-lines"></i>
                        Generate Report
                    </button>
                </div>
                <div class="dashboard_cards">
                    <div class="dashboard_card">
                        <div class="dashboard_card_icon">
                            <i class="fa-solid fa-file-lines"></i>
                        </div>
                        <div class="dashboard_card_content">
                            <span>Total Petitions</span>
                            <h3 data-report-count="<?= $counts['total'] ?>"><?= $counts['total'] ?></h3>
                        </div>
                    </div>
                    <div class="dashboard_card">
                        <div class="dashboard_card_icon">
                            <i class="fa-solid fa-circle-check"></i>
                        </div>
                        <div class="dashboard_card_content">
                            <span>Approved</span>
                            <h3 data-report-count="<?= $counts['approved'] ?>"><?= $counts['approved'] ?></h3>
                        </div>
                    </div>
                    <div class="dashboard_card">
                        <div class="dashboard_card_icon">
                            <i class="fa-solid fa-clock"></i>
                        </div>
                        <div class="dashboard_card_content">
                            <span>Pending</span>
                            <h3 data-report-count="<?= $counts['pending'] ?>"><?= $counts['pending'] ?></h3>
                        </div>
                    </div>
                    <div class="dashboard_card">
                        <div class="dashboard_card_icon">
                            <i class="fa-solid fa-circle-xmark"></i>
                        </div>
                        <div class="dashboard_card_content">
                            <span title="Includes administratively cancelled petition groups">Rejected</span>
                            <h3 data-report-count="<?= $counts['rejected'] ?>"><?= $counts['rejected'] ?></h3>
                        </div>
                    </div>
                </div>
                <div class="reports_grid">
                    <div class="report_panel activity_panel">
                        <div class="report_panel_header">
                            <div>
                                <h3>Petition Activity</h3>
                                <p>Monthly petition activity for the selected period.</p>
                            </div>
                        </div>
                        <div class="activity_chart">
                            <div class="chart_y_axis">
                                <span><?= $axisMaximum ?></span>
                                <span><?= (int)round($axisMaximum * .75) ?></span>
                                <span><?= (int)round($axisMaximum * .5) ?></span>
                                <span><?= (int)round($axisMaximum * .25) ?></span>
                                <span>0</span>
                            </div>
                            <div class="chart_area">
                                <div class="chart_grid">
                                    <span></span>
                                    <span></span>
                                    <span></span>
                                    <span></span>
                                    <span></span>
                                </div>
                                <div class="chart_bars">
                                    <?php foreach ($report['monthly'] as $month): ?>
                                    <div class="chart_column" title="<?= e($month['label'] . ': ' . $month['count'] . ' petition groups') ?>">
                                        <small class="chart_value" data-report-count="<?= (int)$month['count'] ?>"><?= (int)$month['count'] ?></small>
                                        <div class="chart_bar" style="height: <?= $month['count'] ? round(100*$month['count']/$axisMaximum, 2) : 0 ?>%;"></div>
                                        <span><?= e($month['label']) ?></span>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="report_panel status_panel">
                        <div class="report_panel_header">
                            <div>
                                <h3>Petition Status</h3>
                                <p>Current petition distribution.</p>
                            </div>
                        </div>
                        <div class="status_chart">
                            <div class="status_circle" style="background: <?= $counts['total'] ? 'conic-gradient(rgb(139,18,16) 0 ' . $approvedEnd . '%, rgb(220,170,50) ' . $approvedEnd . '% ' . $pendingEnd . '%, rgb(150,150,150) ' . $pendingEnd . '% 100%)' : 'rgb(235,235,235)' ?>;" title="Approved <?= $counts['approved'] ?>, Pending <?= $counts['pending'] ?>, Rejected <?= $counts['rejected'] ?>">
                                <div>
                                    <strong data-report-count="<?= $counts['total'] ?>"><?= $counts['total'] ?></strong>
                                    <span>Total</span>
                                </div>
                            </div>
                            <div class="status_legend">
                                <div>
                                    <span class="legend_dot approved"></span>
                                    <p>Approved</p>
                                    <strong><span data-report-count="<?= $counts['approved'] ?>"><?= $counts['approved'] ?></span> (<span data-report-percent="<?= $counts['total'] ? round(100*$counts['approved']/$counts['total'], 1) : 0 ?>"><?= $counts['total'] ? round(100*$counts['approved']/$counts['total'], 1) : 0 ?></span>%)</strong>
                                </div>
                                <div>
                                    <span class="legend_dot pending"></span>
                                    <p>Pending</p>
                                    <strong><span data-report-count="<?= $counts['pending'] ?>"><?= $counts['pending'] ?></span> (<span data-report-percent="<?= $counts['total'] ? round(100*$counts['pending']/$counts['total'], 1) : 0 ?>"><?= $counts['total'] ? round(100*$counts['pending']/$counts['total'], 1) : 0 ?></span>%)</strong>
                                </div>
                                <div>
                                    <span class="legend_dot rejected"></span>
                                    <p title="Includes administratively cancelled petition groups">Rejected</p>
                                    <strong><span data-report-count="<?= $counts['rejected'] ?>"><?= $counts['rejected'] ?></span> (<span data-report-percent="<?= $counts['total'] ? round(100*$counts['rejected']/$counts['total'], 1) : 0 ?>"><?= $counts['total'] ? round(100*$counts['rejected']/$counts['total'], 1) : 0 ?></span>%)</strong>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="report_panel subjects_panel">
                    <div class="report_panel_header">
                        <div>
                            <h3>Most Petitioned Subjects</h3>
                            <p>Subjects with the highest number of petitions.</p>
                        </div>
                    </div>
                    <div class="subject_report_list">
                        <?php if (!$report['subjects']): ?><div class="subject_report_item">No petitions in this period.</div><?php endif; ?>
                        <?php foreach ($report['subjects'] as $subject): ?>
                        <div class="subject_report_item">
                            <div class="subject_report_info">
                                <strong><?= e($subject['subject_code'] . ' - ' . $subject['subject_name']) ?></strong>
                                <span><span data-report-count="<?= (int)$subject['petition_count'] ?>"><?= (int)$subject['petition_count'] ?></span> <?= (int)$subject['petition_count'] === 1 ? 'petition' : 'petitions' ?></span>
                            </div>
                            <div class="subject_progress">
                                <div style="width: <?= $counts['total'] ? round(100*$subject['petition_count']/$counts['total'], 2) : 0 ?>%;"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="report_actions">
                    <button type="button" class="export_pdf_button" onclick="location.href='<?= e(url('/superadmin/report_export.php')) ?>?period=<?= e($period) ?>&format=pdf'">
                        <i class="fa-solid fa-file-pdf"></i>
                        Export PDF
                    </button>
                    <button type="button" class="export_excel_button" onclick="location.href='<?= e(url('/superadmin/report_export.php')) ?>?period=<?= e($period) ?>&format=xlsx'">
                        <i class="fa-solid fa-file-excel"></i>
                        Export Excel
                    </button>
                </div>
            </main>
        </div>
    </div>

    <script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/admin_dropdown.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/admin_reports_animations.js') . '?v=' . filemtime(dirname(__DIR__) . '/assets/js/admin_reports_animations.js')) ?>"></script>

</body>
</html>
