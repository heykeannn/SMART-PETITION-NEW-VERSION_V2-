<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'department_head';
require dirname(__DIR__) . '/app/page.php';
require_once dirname(__DIR__) . '/app/petitions.php';
require_once dirname(__DIR__) . '/app/department_instructors.php';
$instructorLoading = department_instructor_loading((int)$accountProfile['department_id']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="<?= e(url('/assets/css/department_dashboard.css')) ?>">
    <link rel="shortcut icon" href="<?= e(url('/assets/icons/evsu_logo.png')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
    <title>Department Head | Dashboard</title>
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
                    <h3>DEPARTMENT HEAD</h3>
                </div>
                <nav class="sidebar_nav">
                    <button class="dashboard">Dashboard</button>
                    <button onclick="departGroups()">Petition Groups</button>
                    <button onclick="departIntructors()">Instructors</button>
                    <button onclick="departSubjects()">Subjects</button>
                    <button onclick="departStudents()">Students</button>
                    <button onclick="departReports()">Reports</button>
                    <button onclick="paosDocuments()">PAOS Documents</button>
                </nav>
            </aside>
            <main class="content">
                <div class="skeleton_scope" data-skeleton="department_head">
                    <div class="skeleton_overlay skeleton_department" aria-hidden="true">
                        <div class="studentwelcome skeleton_welcome">
                            <span class="skel_line skel_w260 skel_h34"></span>
                            <span class="skel_line skel_w340 skel_h14"></span>
                        </div>
                        <div class="dashboard_cards skeleton_cards">
                            <?php foreach (['card1', 'card2', 'card3', 'card4'] as $skeletonCard): ?>
                                <div class="<?= $skeletonCard ?> skeleton_card">
                                    <div class="skeleton_card_copy">
                                        <span class="skel_line skel_w110 skel_h12"></span>
                                        <span class="skel_line skel_w56 skel_h30"></span>
                                    </div>
                                    <span class="card_icon skeleton_block"></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="instructor_loading skeleton_panel">
                            <div class="instructor_loading_header">
                                <span class="skel_line skel_w170 skel_h20"></span>
                                <span class="skel_line skel_w260 skel_h13"></span>
                            </div>
                            <div class="instructor_list">
                                <?php for ($i = 0; $i < 3; $i++): ?>
                                    <div class="instructor_item skeleton_row">
                                        <div class="skeleton_stack">
                                            <span class="skel_line skel_w180 skel_h14"></span>
                                            <span class="skel_line skel_w240 skel_h12"></span>
                                        </div>
                                        <span class="skel_line skel_w70 skel_h28 skel_round"></span>
                                    </div>
                                <?php endfor; ?>
                            </div>
                        </div>
                    </div>
                    <div class="skeleton_content" data-skeleton-content>
                        <div class="studentwelcome">
                            <h3>Welcome, <?= e($displayName) ?></h3>
                            <p>Petition demand, endorsements, and instructor capacity.</p>
                        </div>
                        <div class="dashboard_cards">
                            <div class="card1">
                                <div>
                                    <p>FOR MY REVIEW</p>
                                    <h3>0</h3>
                                </div>
                                <i class="fa-solid fa-file-circle-check card_icon"></i>
                            </div>
                            <div class="card2">
                                <div>
                                    <p>PENDING</p>
                                    <h3>0</h3>
                                </div>
                                <i class="fa-solid fa-users card_icon"></i>
                            </div>
                            <div class="card3">
                                <div>
                                    <p>ENDORSED / IN PROCESS</p>
                                    <h3>0</h3>
                                </div>
                                <i class="fa-solid fa-spinner card_icon"></i>
                            </div>
                            <div class="card4">
                                <div>
                                    <p>TOTAL PETITIONERS</p>
                                    <h3>0</h3>
                                </div>
                                <i class="fa-solid fa-user-group card_icon"></i>
                            </div>
                        </div>
                        <div class="instructor_loading">
                            <div class="instructor_loading_header">
                                <h4>Instructor Loading</h4>
                                <p>Current petition class assignments</p>
                            </div>
                            <div class="instructor_list">
                                <?php if (empty($instructorLoading)): ?>
                                    <div class="instructor_item instructor_empty">
                                        <div class="instructor_details">
                                            <strong>No active instructors yet</strong>
                                            <span>Add and activate instructors in Instructor Management to see their teaching load.</span>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($instructorLoading as $instructor): ?>
                                        <div class="instructor_item">
                                            <div class="instructor_details">
                                                <strong><?= e($instructor['name']) ?></strong>
                                                <span><?= e($instructor['subjects']) ?> · <?= $instructor['hourly_rate'] === null ? 'Not Set' : '₱'.number_format((float)$instructor['hourly_rate'], 2).'/hr' ?></span>
                                            </div>
                                            <div class="load_badge"><?= (int)$instructor['teaching_load'] ?> <?= (int)$instructor['teaching_load'] === 1 ? 'load' : 'loads' ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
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
