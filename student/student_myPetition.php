<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'student';
require dirname(__DIR__) . '/app/page.php';
require dirname(__DIR__) . '/app/student_data.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/student_myPetition.css')) ?>?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/css/student_myPetition.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
    <title>My Petitions - EVSU Petition Portal</title>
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
                    <button onclick="applyPetition()">Apply for Petition</button>
                    <button class="myPetition">My Petition</button>
                    <button onclick="paymentAssessment()">Payment Assessment</button>
                </nav>
            </aside>
            <main class="content"><?php messages(); ?>
                <div class="mypetition_head">
                    <h3>My Petitions</h3>
                    <p>Manage your active subject petitions.</p>
                </div>
                <div class="petition_listing">
                    <div class="petition_controls">
                        <div class="search_box">
                            <i class="fa-solid fa-magnifying-glass"></i>
                            <input type="text" id="searchInput" placeholder="Search reference or subject">
                        </div>
                        <div class="status_filter">
                            <select id="statusFilter">
                                <option value="all">All status</option>
                                <option value="under_review">Under Review</option>
                                <option value="approved">Approved</option>
                                <option value="pending">Pending</option>
                            </select>
                        </div>
                    </div>
                    <div class="table_container">
                        <table>
                            <thead>
                                <tr>
                                    <th>Reference</th>
                                    <th>Subject</th>
                                    <th>Petitioners</th>
                                    <th>Instructor</th>
                                    <th>Status</th>
                                    <th class="text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($petitions)): ?>
                                    <?php foreach ($petitions as $row): ?>
                                        <?php $finalPaos = ($row['status'] === 'approved') ? paos_student_final_document($user,(int)$row['group_id'],false) : null; ?>
                                        <tr>
                                            <td class="ref_code"><?php echo htmlspecialchars($row['reference_no']); ?><br><small>Group: <?= e($row['group_reference_no']) ?></small></td>
                                            <td>
                                                <div class="subject_code"><?php echo htmlspecialchars($row['subject_code']); ?></div>
                                                <div class="subject_name"><?php echo htmlspecialchars($row['subject_title']); ?></div>
                                            </td>
                                            <td>
                                                <span class="p_count"><?php echo htmlspecialchars($row['current_petitioners']); ?></span> 
                                            </td>
                                            <td class="instructor_name"><?php echo htmlspecialchars($row['instructor'] ?? 'Not yet assigned'); ?></td>
                                            <td>
                                                <span class="status_badge status_gathering">
                                                    <span class="dot"></span> <?php echo $finalPaos ? 'FULLY APPROVED' : strtoupper(htmlspecialchars($row['status'])); ?>
                                                </span>
                                                <?php if ($finalPaos): ?><div><strong>PAOS Control Number:</strong> <?= e($finalPaos['document']['control_no']) ?><br><span>Document: Final PAOS Form — V6</span></div><?php endif; ?>
                                            </td>
                                            <td class="text_right">
                                                <a href="<?= e(url('/student/view_petition.php?id=' . (int)$row['id'])) ?>" class="btn_open petition_details_open" data-details-url="<?= e(url('/student/view_petition.php?id=' . (int)$row['id'] . '&fragment=1')) ?>" aria-haspopup="dialog">Open</a>
                                                <?php if ($finalPaos && paos_student_distribution_enabled()): ?>
                                                    <a href="<?= e(paos_document_url((int)$row['group_id'],'view',6)) ?>" class="btn_open paos_icon_action" target="_blank" rel="noopener" title="View Final PAOS (opens in a new tab)" aria-label="View Final PAOS (opens in a new tab)"><img src="<?= e(asset_url('/assets/icons/student/view_paos.svg')) ?>" width="16" height="16" alt="" aria-hidden="true"></a>
                                                    <a href="<?= e(paos_document_url((int)$row['group_id'],'download',6)) ?>" class="btn_open paos_icon_action paos_download_action" title="Download Approved PAOS" aria-label="Download Final PAOS PDF"><img src="<?= e(asset_url('/assets/icons/student/download_paos.svg')) ?>" width="16" height="16" alt="" aria-hidden="true"></a>
                                                <?php elseif ($finalPaos): ?>
                                                    <span>Student PAOS access awaits institutional privacy authorization.</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6">
                                            <div class="empty_state">
                                                <i class="fa-regular fa-folder-open"></i>
                                                <p class="empty_title">No petition groups found</p>
                                                <p class="empty_sub">You haven't joined or created any subject petitions yet.</p>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="petition_footer">
                        <span class="showing_text">
                            Showing <?php echo !empty($petitions) ? count($petitions) : 0; ?> of <?php echo !empty($petitions) ? count($petitions) : 0; ?> petition group(s)
                        </span>
                        <div class="pagination">
                            <button class="page_btn" disabled><i class="fa-solid fa-chevron-left"></i></button>
                            <span class="page_num">1 / 1</span>
                            <button class="page_btn" disabled><i class="fa-solid fa-chevron-right"></i></button>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <div id="petitionDetailsModal" class="petition_modal_overlay" hidden>
        <div class="petition_modal_backdrop" data-modal-dismiss="true" aria-hidden="true"></div>
        <section class="petition_modal_dialog" role="dialog" aria-modal="true" aria-labelledby="petition-modal-shell-title" tabindex="-1">
            <header class="petition_modal_shell_header">
                <h2 id="petition-modal-shell-title" class="sr_only">Petition Details</h2>
                <button type="button" class="petition_modal_close" data-modal-close aria-label="Close petition details"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
            </header>
            <div id="petitionDetailsModalContent" class="petition_modal_content" aria-live="polite" aria-busy="false">
                <div class="petition_modal_loading" role="status"><span class="petition_modal_spinner" aria-hidden="true"></span><span>Loading petition details…</span></div>
            </div>
            <footer class="petition_modal_footer">
                <button type="button" class="petition_modal_footer_close" data-modal-close>Close</button>
            </footer>
        </section>
    </div>
    
    <script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
    <script src="<?= e(asset_url('/assets/js/student_dropdown.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/student_sidebar_icons.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/student_petition_details_modal.js')) ?>?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/js/student_petition_details_modal.js') ?>" defer></script>
    
</body>
</html>
