<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'student';
require dirname(__DIR__) . '/app/page.php';
require dirname(__DIR__) . '/app/student_data.php';
require_once dirname(__DIR__) . '/app/academic_setup.php';
require_once dirname(__DIR__) . '/app/curriculum_management.php';
$academicResolution = student_petition_profile((int)$accountProfile['student_id']);
$academicProfile = $academicResolution['profile'];
$availablePetitionSubjects = $academicResolution['state'] === 'ready' ? student_curriculum_petition_subjects((int)$accountProfile['student_id']) : [];
$targetYearLabels = [1 => 'First Year', 2 => 'Second Year', 3 => 'Third Year', 4 => 'Fourth Year'];
$enrollmentVerified = student_has_verified_enrollment((int)$accountProfile['student_id']);
$verifiedTerms = student_verified_terms((int)$accountProfile['student_id']);
$verifiedTermLabels = [];
foreach (array_slice($verifiedTerms, 0, 3) as $term) {
    $verifiedTermLabels[] = $term['academic_year'] . ' — ' . ($term['semester'] === 'Summer' ? 'Summer Class (S)' : $term['semester']);
}
$extraVerifiedTerms = max(0, count($verifiedTerms) - count($verifiedTermLabels));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="<?= e(url('/assets/icons/evsu_logo.png')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="<?= e(url('/assets/css/student_dashboard.css')) ?>?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/css/student_dashboard.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
    <title>Student Dashboard - EVSU Petition Portal</title>
<meta name="app-base" content="<?= e(base_path()) ?>"><link rel="stylesheet" href="<?= e(url("/assets/css/auth.css")) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/student_layout.css')) ?>?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/css/student_layout.css') ?>">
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
                        <span class="notification_badge" id="notificationBadge" <?= $unreadNotificationCount ? '' : 'hidden' ?>><?= $unreadNotificationCount ?></span>
                        <div class="notification_dropdown" id="notificationDropdown">
                            <div class="notification_header">
                                <strong>Notifications</strong>
                                <button type="button" id="markAllRead">Mark all as read</button>
                            </div>
                            <?= render_notification_items($notifications) ?>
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
                        <a href="<?= e(url('/student/student_profile.php')) ?>">My Profile</a>
                        <a href="<?= e(url('/student/student_settings.php')) ?>">Settings</a>
                        <form class="logout_form" method="post" action="<?= e(url("/logout.php")) ?>"><?= csrf_field() ?><button type="submit" class="logout_button">Logout</button></form>
                    </div>
                </div>
            </header>
        </div>
        <div class="main_content">
            <aside class="sidebar">
                <div class="sidebar_header">
                    <h3>STUDENT</h3>
                </div>
                <nav class="sidebar_nav">
                    <button class="dashboard">Dashboard</button>
                    <button onclick="applyPetition()">Apply for Petition</button>
                    <button onclick="myPetition()">My Petition</button>
                    <button onclick="paymentAssessment()">Payment Assessment</button>
                </nav>
            </aside>
            <main class="content">
                <div class="skeleton_scope" data-skeleton="student">
                    <div class="skeleton_overlay skeleton_student" aria-hidden="true">
                        <div class="studentwelcome skeleton_welcome">
                            <span class="skel_line skel_w260 skel_h34"></span>
                            <span class="skel_line skel_w300 skel_h14"></span>
                            <span class="skel_line skel_w200 skel_h14"></span>
                        </div>
                        <section class="enrollment_status skeleton_card skeleton_panel">
                            <span class="enrollment_status_icon skeleton_block skeleton_circle"></span>
                            <div class="enrollment_status_copy skeleton_stack">
                                <span class="skel_line skel_w260 skel_h16"></span>
                                <span class="skel_line skel_w_full skel_h13"></span>
                                <span class="skel_line skel_p70 skel_h13"></span>
                            </div>
                        </section>
                        <div class="dashboard_cards skeleton_cards">
                            <?php foreach (['card1', 'card2', 'card3'] as $skeletonCard): ?>
                                <div class="<?= $skeletonCard ?> skeleton_card">
                                    <div class="skeleton_card_copy">
                                        <span class="skel_line skel_w110 skel_h12"></span>
                                        <span class="skel_line skel_w80 skel_h30"></span>
                                    </div>
                                    <span class="card_icon skeleton_block"></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="skeleton_content" data-skeleton-content>
                        <div class="studentwelcome">
                            <h3>Welcome, <?= e($displayName) ?></h3>
                            <p><?= e($accountProfile["program_name"]) ?> / Year <?= (int)$accountProfile["year_level"] ?></p>
                            <p>Student ID: <?= e($accountProfile["student_number"]) ?></p>
                        </div>
                        <section class="academic_summary" aria-labelledby="academic_summary_title">
                            <div class="academic_summary_header">
                                <div><h3 id="academic_summary_title">Academic Petition Profile</h3><p>Subjects use your saved curriculum and petition target.</p></div>
                                <a class="academic_edit_button" href="<?= e(url('/student/student_settings.php')) ?>">Edit Academic Preferences</a>
                            </div>
                            <?php if ($academicResolution['state'] === 'ready'): ?>
                                <div class="academic_summary_grid">
                                    <div><span>Program</span><strong><?= e($accountProfile['program_name']) ?></strong></div>
                                    <div><span>Current Year Level</span><strong><?= e($targetYearLabels[(int)$accountProfile['year_level']] ?? 'Year ' . (int)$accountProfile['year_level']) ?></strong></div>
                                    <div><span>Curriculum Version</span><strong><?= e($academicProfile['curriculum_name'] . ($academicProfile['curriculum_version'] ? ' · ' . $academicProfile['curriculum_version'] : '')) ?></strong></div>
                                    <div><span>Target Petition</span><strong><?= e($targetYearLabels[(int)$academicProfile['target_petition_year_level']] . ' · ' . $academicProfile['target_petition_semester']) ?></strong></div>
                                </div>
                            <?php else: ?><p class="academic_notice">Complete your academic profile to view available petition subjects.</p><a class="academic_edit_button" href="<?= e(url('/student/student_settings.php')) ?>">Complete Academic Profile</a><?php endif; ?>
                        </section>
                        <?php if ($academicResolution['state'] === 'ready'): ?>
                        <section class="available_subjects" aria-labelledby="available_subjects_title">
                            <div class="academic_summary_header"><div><h3 id="available_subjects_title">Available Petition Subjects</h3><p>Current petition availability for your saved target.</p></div></div>
                            <?php if (!$availablePetitionSubjects): ?><p class="academic_empty">No currently available petition subjects match this curriculum target.</p>
                            <?php else: ?><div class="subject_table_wrap"><table class="subject_table"><thead><tr><th>Subject</th><th>Curriculum Placement</th><th>Units</th><th>Prerequisite Information</th></tr></thead><tbody>
                                <?php foreach ($availablePetitionSubjects as $subject): ?><tr><td><strong><?= e($subject['subject_code']) ?></strong><br><span><?= e($subject['subject_name']) ?></span></td><td><?= e($subject['curriculum_year_level'] . ' Year · ' . $subject['curriculum_semester']) ?></td><td><?= e((string)($subject['units'] ?? '—')) ?></td><td><span class="status_badge"><?= e($subject['prerequisite_status']) ?></span><?php if (!empty($subject['prerequisite_codes'])): ?><br><?= e($subject['prerequisite_codes']) ?><?php endif; ?></td></tr><?php endforeach; ?>
                            </tbody></table></div><?php endif; ?>
                        </section>
                        <?php endif; ?>
                        <section class="enrollment_status <?= $enrollmentVerified ? 'verified' : 'pending' ?>" aria-label="Enrollment verification status">
                            <div class="enrollment_status_icon">
                                <i class="fa-solid <?= $enrollmentVerified ? 'fa-circle-check' : 'fa-clock' ?>"></i>
                            </div>
                            <div class="enrollment_status_copy">
                                <strong>Enrollment Verification: <?= $enrollmentVerified ? 'Verified' : 'Pending' ?></strong>
                                <?php if ($enrollmentVerified): ?>
                                    <p>Your academic enrollment is verified. You can now apply for eligible petition subjects in Apply for Petition.</p>
                                    <?php if ($verifiedTermLabels): ?>
                                        <p class="enrollment_terms">Verified term<?= count($verifiedTermLabels) === 1 ? '' : 's' ?>: <?= e(implode(', ', $verifiedTermLabels)) ?><?= $extraVerifiedTerms > 0 ? ' and ' . $extraVerifiedTerms . ' more' : '' ?></p>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <p>Your enrollment is pending verification. Please contact the System Administrator to verify your academic enrollment before submitting a petition.</p>
                                <?php endif; ?>
                            </div>
                        </section>
                        <div class="dashboard_cards">
                            <div class="card1">
                                <div>
                                    <p>MY PETITIONS</p>
                                    <h3><?= count($petitions) ?></h3>
                                </div>
                                <svg class="card_icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                    <path d="M6 3h9l3 3v15H6V3z"/>
                                    <path d="M15 3v4h3"/>
                                    <path d="M9 11h6"/>
                                    <path d="M9 15h6"/>
                                </svg>
                            </div>
                            <div class="card2">
                                <div>
                                    <p>APPROVED</p>
                                    <h3><?= $approved_count ?></h3>
                                </div>
                                <svg class="card_icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                    <circle cx="12" cy="12" r="9"/>
                                    <path d="m8 12 2.5 2.5L16 9"/>
                                </svg>
                            </div>
                            <div class="card3">
                                <div>
                                    <p>AMOUNT PAYABLE</p>
                                    <h3>₱<?= number_format($total_outstanding, 2) ?></h3>
                                </div>
                                <svg class="card_icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                    <rect x="3" y="5" width="18" height="14" rx="2"/>
                                    <path d="M3 10h18"/>
                                    <path d="M7 15h4"/>
                                </svg>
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
