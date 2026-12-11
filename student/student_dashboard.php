<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'student';
require dirname(__DIR__) . '/app/page.php';
require dirname(__DIR__) . '/app/student_data.php';
require_once dirname(__DIR__) . '/app/academic_setup.php';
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
    <link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/student_dashboard.css')) ?>?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/css/student_dashboard.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
    <title>Student Dashboard - EVSU Petition Portal</title>
<meta name="app-base" content="<?= e(base_path()) ?>"><link rel="stylesheet" href="<?= e(url("/assets/css/auth.css")) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/student_layout.css')) ?>?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/css/student_layout.css') ?>">
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/skeleton_loading.css')) ?>">
    <script src="<?= e(asset_url('/assets/js/skeleton_loading.js')) ?>"></script>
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
                <?php require dirname(__DIR__) . '/app/student_account_menu.php'; ?>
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
                        <section class="enrollment_status skeleton_card skeleton_panel">
                            <span class="enrollment_status_icon skeleton_block skeleton_circle"></span>
                            <div class="enrollment_status_copy skeleton_stack">
                                <span class="skel_line skel_w260 skel_h16"></span>
                                <span class="skel_line skel_w_full skel_h13"></span>
                                <span class="skel_line skel_p70 skel_h13"></span>
                            </div>
                        </section>
                    </div>
                    <div class="skeleton_content" data-skeleton-content>
                        <div class="studentwelcome">
                            <h3>Welcome, <?= e($displayName) ?></h3>
                            <p><?= e($accountProfile["program_name"]) ?> / Year <?= (int)$accountProfile["year_level"] ?></p>
                            <p>Student ID: <?= e($accountProfile["student_number"]) ?></p>
                        </div>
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
                        <section class="enrollment_status <?= $enrollmentVerified ? 'verified' : 'pending' ?>" aria-label="Enrollment verification status">
                            <div class="enrollment_status_icon">
                                <i class="fa-solid <?= $enrollmentVerified ? 'fa-circle-check' : 'fa-clock' ?>"></i>
                            </div>
                            <div class="enrollment_status_copy">
                                <strong>Enrollment Verification: <?= $enrollmentVerified ? 'Verified' : 'Pending' ?></strong>
                                <?php if ($enrollmentVerified): ?>
                                    <p>Your academic enrollment is verified. Browse available petition offerings across year levels and academic terms in Apply for Petition.</p>
                                    <?php if ($verifiedTermLabels): ?>
                                        <p class="enrollment_terms">Verified term<?= count($verifiedTermLabels) === 1 ? '' : 's' ?>: <?= e(implode(', ', $verifiedTermLabels)) ?><?= $extraVerifiedTerms > 0 ? ' and ' . $extraVerifiedTerms . ' more' : '' ?></p>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <p>Your enrollment is pending verification. Please contact the System Administrator to verify your academic enrollment before submitting a petition.</p>
                                <?php endif; ?>
                            </div>
                            <?php if ($enrollmentVerified): ?>
                                <button type="button" class="enrollment_dismiss" aria-label="Dismiss enrollment verification notification"
                                    data-dismiss-key="evsu:enrollment:<?= (int)$accountProfile['student_id'] ?>:verified:<?= hash('sha256', serialize($verifiedTerms)) ?>">
                                    <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><path d="m6 6 12 12M18 6 6 18"/></svg>
                                </button>
                            <?php endif; ?>
                        </section>
                    </div>
                </div>
            </main>
        </div>
    </div>
    
    <script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
    <script src="<?= e(asset_url('/assets/js/student_dropdown.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/student_sidebar_icons.js')) ?>"></script>
    
</body>
</html>
