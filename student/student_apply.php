<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'student';
require dirname(__DIR__) . '/app/page.php';
require dirname(__DIR__) . '/app/student_data.php';
require dirname(__DIR__) . '/app/apply_petition.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="<?= e(url('/assets/icons/evsu_logo.png')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="<?= e(url('/assets/css/student_apply.css')) ?>?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/css/student_apply.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
    <title>Apply for Petition - EVSU Petition Portal</title>
<meta name="app-base" content="<?= e(base_path()) ?>"><link rel="stylesheet" href="<?= e(url("/assets/css/auth.css")) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/student_layout.css')) ?>?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/css/student_layout.css') ?>">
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
                    <button onclick="studentDashboard()">Dashboard</button>
                    <button class="apply">Apply for Petition</button>
                    <button onclick="myPetition()">My Petition</button>
                    <button onclick="paymentAssessment()">Payment Assessment</button>
                </nav>
            </aside>
            <main class="content"><?php messages($error); if (!$subjects): ?><p class="auth_message"><?= e($subjectAvailabilityMessage) ?> <a href="<?= e(url('/student/student_settings.php')) ?>">Open Student Settings</a></p><?php endif; ?>
                <div class="content_title">
                    <h3>Apply for Petition</h3>
                    <p>Choose from subjects matched to your saved academic preferences, then upload your grade proof for staff review.</p>
                    <?php if (($academicResolution['state'] ?? '') === 'ready'): ?><p class="academic_readonly">Target: <?= e($targetYearLabels[(int)$academicProfile['target_petition_year_level']] . ' · ' . $academicProfile['target_petition_semester']) ?> · Curriculum: <?= e($academicProfile['curriculum_name']) ?> · <a href="<?= e(url('/student/student_settings.php')) ?>">Change in Student Settings</a></p><?php endif; ?>
                </div>
                <form action="<?= e(url('/student/student_apply.php')) ?>" method="post" enctype="multipart/form-data">
<?= csrf_field() ?>
                    <div class="petition_form">
                        <div class="apply_form">
                            <div class="step">
                                <div class="step1">
                                    <h4>Step 1</h4>
                                    <p>Select Semester</p>
                                    <div class="semester_options"><?php foreach ($terms as $termId => $termLabel): ?><label class="semester_option"><input type="radio" name="semester" value="<?= (int)$termId ?>" required><span><?= e($termLabel) ?></span></label><?php endforeach; ?></div>
                                    <label for="subject">Select Subject to Petition</label>
                                    <select name="subject" id="subject" required disabled>
                                        <option value="">Choose a subject</option>
                                        <?php foreach($subjects as $subject): ?>
                                            <option value="<?= (int)$subject['subject_id'] ?>" data-semester="<?= (int)$subject['semester_id'] ?>" data-subject-code="<?= e($subject['subject_code']) ?>" data-subject-name="<?= e($subject['subject_name']) ?>" data-prerequisite-status="<?= e($subject['prerequisite_status']) ?>">
                                                <?= htmlspecialchars($subject['subject_code']) ?> - <?= htmlspecialchars($subject['subject_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <p class="no_subjects_message" id="no_subjects_message" hidden>No subjects available for this semester.</p>
                                </div>
                                <div class="step2">
                                    <h4>Step 2</h4>
                                    <p>Your Grade for this Subject</p>
                                    <div class="grade_options">
                                        <label class="grade_option">
                                            <input type="radio" name="grade" value="5.00" required>
                                            <span>5.00</span>
                                        </label>
                                        <label class="grade_option">
                                            <input type="radio" name="grade" value="4.00">
                                            <span>4.00</span>
                                        </label>
                                        <label class="grade_option">
                                            <input type="radio" name="grade" value="INC">
                                            <span>INC</span>
                                        </label>
                                        <label class="grade_option">
                                            <input type="radio" name="grade" value="DRP">
                                            <span>DRP</span>
                                        </label>
                                    </div>
                                </div>
                                <div class="step3">
                                    <label for="file-upload" class="file-dropzone">
                                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                            <polyline points="17 8 12 3 7 8"></polyline>
                                            <line x1="12" y1="3" x2="12" y2="15"></line>
                                        </svg>
                                        <span class="upload-title">Click to upload grade slip / certification</span>
                                        <span class="upload-subtitle">PDF, JPG or PNG · max 5MB</span>
                                        <input id="file-upload" name="grade_proof" type="file" accept=".pdf,.jpg,.jpeg,.png" required>
                                    </label>
                                </div>
                                <div class="step4">
                                    <h4>Grade Document Review</h4>
                                    <div class="ocr_status" id="ocr_status">
                                        <div class="ocr_icon">
                                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none">
                                                <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2"/>
                                                <path d="M12 8V12L14.5 14.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                                            </svg>
                                        </div>
                                        <div class="ocr_text">
                                            <strong>Awaiting Upload</strong>
                                            <span>Awaiting document upload.</span>
                                        </div>
                                    </div>
                                    <div class="ocr_result" id="ocr_result">
                                        <div class="grade_result">
                                            <span>Selected Subject</span>
                                            <strong id="selected_subject">-</strong>
                                        </div>
                                        <div class="grade_result">
                                            <span>Selected Grade</span>
                                            <strong id="entered_grade">-</strong>
                                        </div>
                                        <div class="grade_result">
                                            <span>Detected Subject</span>
                                            <strong id="detected_subject">-</strong>
                                        </div>
                                        <div class="grade_result">
                                            <span>Detected Grade</span>
                                            <strong id="detected_grade">-</strong>
                                        </div>
                                        <div class="ocr_verified">
                                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                                                <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2"/>
                                                <path d="M8 12L10.5 14.5L16 9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                            </svg>
                                            <span id="verification_text">Pending staff verification</span>
                                        </div>
                                    </div>
                                    <button type="submit" name="submit_petition" class="submit_petition">Submit Petition</button>
                                </div>
                            </div>
                            <div class="readme">
                                <div class="readme1">
                                    <h4>Individual Petitions</h4>
                                    <p>Eligible students may submit a petition individually. There is no minimum group size for review or approval. Petitions are grouped by subject and academic term and remain subject to staff eligibility review and the normal approval process.</p>
                                </div>
                                <div class="readme2">
                                    <h4>Eligibility Requirements</h4>
                                    <ul>
                                        <li>Subject must match your saved program, curriculum, target year level, and target semester.</li>
                                        <li>Subject must be within the First–Third Year, First or Second Semester petition scope.</li>
                                        <li>Subject is not offered in the current term's regular block.</li>
                                        <li>Uploaded proof must match the encoded grade.</li>
                                        <li>Student must be officially enrolled for the term.</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
    <script src="<?= e(url('/assets/js/student_apply.js')) ?>?v=<?= filemtime(dirname(__DIR__) . '/assets/js/student_apply.js') ?>"></script>
    <script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/student_dropdown.js')) ?>"></script>
</body>
</html>
