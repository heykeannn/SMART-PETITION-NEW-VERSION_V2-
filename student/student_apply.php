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
    <link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/student_apply.css')) ?>?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/css/student_apply.css') ?>">
    <title>Apply for Petition - EVSU Petition Portal</title>
<meta name="app-base" content="<?= e(base_path()) ?>"><link rel="stylesheet" href="<?= e(url("/assets/css/auth.css")) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/student_layout.css')) ?>?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/css/student_layout.css') ?>">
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
                    <button onclick="studentDashboard()">Dashboard</button>
                    <button class="apply">Apply for Petition</button>
                    <button onclick="myPetition()">My Petition</button>
                    <button onclick="paymentAssessment()">Payment Assessment</button>
                </nav>
            </aside>
            <main class="content"><?php messages($error); ?>
                <div class="content_title">
                    <h3>Apply for Petition</h3>
                    <p>Select an available subject you wish to petition.</p>
                </div>
                <form action="<?= e(url('/student/student_apply.php')) ?>" method="post" enctype="multipart/form-data" id="petitionApplicationForm" data-submission-available="<?= !empty($submissionAvailable) ? '1' : '0' ?>">
<?= csrf_field() ?>
                    <input type="hidden" name="academic_year" id="academic_year" value="">
                    <input type="hidden" name="semester" id="selected_semester_id" value="">
                    <div class="petition_form">
                        <div class="apply_form">
                            <div class="application_card">
                                <section class="form_section subject_selection"><h4>Available Petitionable Subjects</h4>
                                    <p class="subject_selection_intro">Browse subjects from all year levels and semesters.</p>
                                    <label class="subject_search_label" for="subject_search">Search subjects</label>
                                    <input type="search" id="subject_search" placeholder="Search subject code or name..." autocomplete="off" aria-controls="subject_cards">
                                    <p id="subject_match_count" class="subject_match_count" role="status" aria-live="polite"><?= count($subjects) ?> available subject<?= count($subjects) === 1 ? '' : 's' ?></p>
                                    <input type="hidden" name="subject" id="selected_subject_id" value="<?= e((string)($applicationDraft['subject'] ?? '')) ?>">
                                    <input type="hidden" name="curriculum_subject_id" id="selected_curriculum_subject_id" value="<?= e((string)($applicationDraft['curriculum_subject_id'] ?? '')) ?>">
                                    <select id="subject_catalog" class="subject_catalog_source" tabindex="-1" aria-hidden="true" disabled>
                                        <option value="">Choose a subject</option>
                                        <?php foreach($subjects as $subject): $preliminaryEligibility=petition_preliminary_application_eligibility($subject,$studentId); ?>
                                        <option value="<?= (int)$subject['subject_id'] ?>" data-curriculum-subject-id="<?= (int)$subject['curriculum_subject_id'] ?>" data-semester="<?= (int)$subject['semester_id'] ?>" data-academic-year="<?= e($subject['academic_year']) ?>" data-year-level="<?= e((string)($subject['curriculum_year_level'] ?? '')) ?>" data-semester-label="<?= e((string)($subject['curriculum_semester'] ?? '')) ?>" data-subject-code="<?= e($subject['subject_code']) ?>" data-subject-name="<?= e($subject['subject_name']) ?>" data-submit-eligible="<?= !empty($subject['eligible_to_submit']) ? '1' : '0' ?>" data-eligibility-message="<?= e($preliminaryEligibility['message']) ?>" data-prerequisite-review-status="<?= e((string)($subject['prerequisite_verification_status'] ?? 'UNVERIFIED')) ?>" data-prerequisite-mapping-error="<?= !empty($subject['eligibility_reasons']) && array_filter($subject['eligibility_reasons'],static fn($reason)=>str_contains((string)$reason,'cannot be matched')) ? '1' : '0' ?>" data-prerequisite-decision-conflict="<?= !empty($subject['eligibility_reasons']) && array_filter($subject['eligibility_reasons'],static fn($reason)=>str_contains((string)$reason,'reviews conflict')) ? '1' : '0' ?>" data-prerequisite-items="<?= e(json_encode($subject['direct_prerequisite_items'] ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE)) ?>" <?= (string)($applicationDraft['curriculum_subject_id'] ?? '') === (string)$subject['curriculum_subject_id'] && (string)($applicationDraft['semester'] ?? '') === (string)$subject['semester_id'] ? 'selected' : '' ?>>
                                                <?= e($subject['subject_code']) ?> — <?= e($subject['subject_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div id="subject_cards" class="subject_cards" aria-label="Available petitionable subjects">
                                    <?php foreach($subjects as $index=>$subject): $level=(int)($subject['curriculum_year_level'] ?? 0); $levelLabel=$level>=1&&$level<=4 ? $level.(['','st','nd','rd','th'][$level]).' Year' : ''; $placementSemester=(string)($subject['curriculum_semester']??''); $placementLabel=$levelLabel!==''&&$placementSemester!=='' ? $levelLabel.' · '.$placementSemester : 'Academic placement pending'; ?>
                                        <button type="button" class="subject_offer_card" data-option-index="<?= $index+1 ?>" aria-pressed="false">
                                            <span class="subject_offer_main"><strong><?= e($subject['subject_code']) ?></strong><span class="subject_offer_title"><?= e($subject['subject_name']) ?></span><span class="subject_offer_meta"><?= e($placementLabel) ?></span><span class="subject_offer_available">● Available</span></span><span class="subject_offer_indicator" aria-hidden="true">○</span>
                                        </button>
                                    <?php endforeach; ?>
                                    </div>
                                    <p class="no_subjects_message" id="no_subjects_message" <?= $subjects ? 'hidden' : '' ?>><?= e($subjectAvailabilityMessage) ?></p>
                                    <p class="no_subjects_message" id="no_search_results" hidden>No subjects match your search.</p>
                                    <div class="selected_subject_summary" id="selected_subject_summary" hidden><span>Selected subject</span><strong id="selected_subject_label"></strong></div>
                                    <button type="button" id="continue_to_verification" class="continue_verification" disabled>Continue to Grade Verification</button>
                                </section>
                                <div id="petition_verification_flow" hidden>
                                <section class="form_section"><h4>Academic Grade Evidence</h4>
                                    <label for="file-upload" class="file-dropzone grade_file_dropzone">
                                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                            <polyline points="17 8 12 3 7 8"></polyline>
                                            <line x1="12" y1="3" x2="12" y2="15"></line>
                                        </svg>
                                    <span class="upload-title">Upload your official grade record or screenshot</span>
                                    <span class="upload-subtitle">PDF, JPG or PNG · up to 5 MB</span>
                                    <input id="file-upload" name="grade_record" type="file" accept=".pdf,.jpg,.jpeg,.png" required disabled>
                                    </label>
                                    <div id="grade_upload_progress"></div>
                                </section>
                                <section class="form_section" id="detected_grade_section" hidden>
                                    <h4>Detected Academic Information</h4>
                                    <div id="target_record_summary" aria-live="polite"></div>
                                </section>
                                <section class="form_section" id="prerequisite_evidence_section" hidden>
                                    <h4>Prerequisite Grade Evidence</h4>
                                    <div id="prerequisite_uploaders"></div>
                                </section>
                                <p id="application_eligibility_notice" class="adaptive_notice" role="status" aria-live="polite" hidden></p>
                                <section class="form_section" id="final_submission_section">
                                    <h4>Submit Petition</h4>
                                    <p id="submission_readiness" class="adaptive_notice" aria-live="polite"></p>
                                    <button type="submit" name="form_action" value="submit_petition" class="submit_petition" id="submit_petition_button" disabled>Submit Petition</button>
                                </section>
                                </div>
                            </div>
                            <aside class="readme petition_guidance" aria-label="Petition application guidance">
                                <section class="readme1">
                                    <h4>Individual Petitions</h4>
                                    <p>You may submit an individual petition. Petitions are grouped by subject and term, then reviewed through the existing staff and approval process.</p>
                                </section>
                                <section class="readme2">
                                    <h4>Eligibility Requirements</h4>
                                    <ul>
                                        <li>Your selected subject must belong to your registered program and be available during the active petition period.</li>
                                        <li>For a failed-subject petition, the target grade must preliminarily read as 5.0.</li>
                                        <li>Required prerequisite evidence must preliminarily read as passed. The Department Head verifies the original evidence after submission.</li>
                                        <li>The server checks your enrollment, offering, subject identity, evidence, and existing petition state when you submit.</li>
                                    </ul>
                                </section>
                                <section class="readme3">
                                    <h4>Grade Evidence Upload</h4>
                                    <ul>
                                        <li>Open the official EVSU Student Portal, choose Grades, and capture the account name, profile area, academic program, term, and complete subject row.</li>
                                        <li>On mobile, use the browser menu to enable Desktop site before opening Grades. Normal mobile view may hide descriptions behind horizontal scrolling.</li>
                                        <li>Upload a full-screen or scrolling screenshot. Keep the selected subject code, description, and grade readable; do not crop the row manually.</li>
                                        <li>Accepted files: PDF, JPG, JPEG or PNG, up to 5 MB.</li>
                                        <li>OCR is preliminary. A Department Head reviews the original evidence before academic approval; OCR does not verify a grade or approve a petition.</li>
                                    </ul>
                                </section>
                            </aside>
                        </div>
                    </div>
                </form>
            </main>
        </div>
    </div>

    <script>window.petitionApplicationDraft = <?= json_encode($applicationDraft, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>;</script>
    <script src="<?= e(url('/assets/js/student_upload_progress.js')) ?>?v=<?= filemtime(dirname(__DIR__) . '/assets/js/student_upload_progress.js') ?>"></script>
    <script src="<?= e(url('/assets/js/student_apply.js')) ?>?v=<?= filemtime(dirname(__DIR__) . '/assets/js/student_apply.js') ?>"></script>
    <script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
    <script src="<?= e(asset_url('/assets/js/student_dropdown.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/student_sidebar_icons.js')) ?>"></script>
</body>
</html>
