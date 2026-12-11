<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/instructor_rates.php';
$pageRole = 'superadmin';
require dirname(__DIR__) . '/app/page.php';

$rateError = '';
$rateDraft = null;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        if (post('action') !== 'save_rate') throw new DomainException('Unknown rate action.');
        $facultyId = filter_var(post('faculty_id'), FILTER_VALIDATE_INT);
        if (!$facultyId || $facultyId < 1) throw new DomainException('Select a valid instructor.');
        save_instructor_rate($facultyId, post('hourly_rate'), post('reason'));
        flash('Instructor hourly rate saved. Published assessments and existing PAOS documents remain unchanged.');
        redirect('/superadmin/instructor_rates.php?faculty=' . $facultyId . '#rate-history');
    } catch (DomainException $exception) {
        $rateError = $exception->getMessage();
    } catch (Throwable $exception) {
        error_log('Super Admin instructor rate update failed: ' . get_class($exception));
        $rateError = 'Unable to save the rate. Please try again.';
    }
    if ($rateError !== '') {
        $rateDraft = ['faculty_id' => post('faculty_id'), 'hourly_rate' => post('hourly_rate'), 'reason' => post('reason')];
    }
}

$rateSearch = is_string($_GET['instructor_search'] ?? null) ? mb_substr(trim($_GET['instructor_search']), 0, 100) : '';
$like = '%' . $rateSearch . '%';
$instructors = query("SELECT f.faculty_id,f.academic_rank,f.hourly_rate,e.employee_number,
        CONCAT(e.first_name,' ',e.last_name) AS name,d.department_name,u.is_active
    FROM faculty_profiles f
    JOIN employees e ON e.employee_id=f.faculty_id
    JOIN users u ON u.user_id=e.user_id
    LEFT JOIN departments d ON d.department_id=e.department_id
    WHERE u.role='faculty' AND (CONCAT(e.first_name,' ',e.last_name) LIKE ? OR e.employee_number LIKE ? OR d.department_name LIKE ?)
    ORDER BY e.last_name,e.first_name", [$like, $like, $like])->fetchAll();

$history = [];
$rateSchemaReady = instructor_rate_schema_ready();
if ($rateSchemaReady) {
    $history = query("SELECT h.rate_history_id,h.previous_rate,h.new_rate,h.reason,h.created_at,
            CONCAT(e.first_name,' ',e.last_name) AS instructor_name,e.employee_number,actor.email AS actor_email
        FROM instructor_rate_history h
        JOIN employees e ON e.employee_id=h.faculty_id
        JOIN users actor ON actor.user_id=h.actor_user_id
        ORDER BY h.rate_history_id DESC LIMIT 100")->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="app-base" content="<?= e(base_path()) ?>">
    <link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/superadmin_management.css')) ?>?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/css/superadmin_management.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
    <link rel="stylesheet" href="<?= e(url('/assets/css/auth.css')) ?>">
    <title>Instructor Rates - EVSU Petition Portal</title>
    <link rel="stylesheet" href="<?= e(url('/assets/css/superadmin_layout.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/employee_theme.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/superadmin_sidebar.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/superadmin_instructor_rates.css')) ?>">
    <script defer src="<?= e(url('/assets/js/employee_sidebar_icons.js')) ?>"></script>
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
                            <p><?= e($user['email']) ?></p>
                            <span><?= e($profileLabel) ?></span>
                        </div>
                        <div class="profile_divider"></div>
                        <form class="logout_form" method="post" action="<?= e(url('/logout.php')) ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="logout_button">Logout</button>
                        </form>
                    </div>
                </div>
            </header>
        </div>

        <div class="main_content">
            <?php require __DIR__ . '/components/superadmin_sidebar.php'; ?>

            <main class="content">
                <div class="admin_welcome">
                    <h3>Instructor Rate Management</h3>
                    <p>Super Admin maintains instructor hourly rates. Accounting, Department Head, and other roles are read-only. Rate changes apply only to new calculations; published assessments, payments, and PAOS snapshots are never rewritten.</p>
                </div>

                <?php messages($rateError); ?>
                <?php if (!$rateSchemaReady): ?>
                <p class="auth_message" role="alert">Instructor rate history storage is not available. Apply migration 034 before changing rates.</p>
                <?php endif; ?>

                <div class="mgt_card">
                    <h2><i class="fa-solid fa-magnifying-glass"></i>Find Instructor</h2>
                    <form method="get" action="<?= e(url('/superadmin/instructor_rates.php')) ?>#instructor-rates" class="rate-search-form">
                        <label>Search instructor, employee number, or department
                            <input type="search" name="instructor_search" maxlength="100" value="<?= e($rateSearch) ?>" placeholder="Name, employee number, or department">
                        </label>
                        <button type="submit" class="btn_primary">Search Rates</button>
                    </form>
                </div>

                <div class="mgt_card rate-list-card" id="instructor-rates">
                    <h2><i class="fa-solid fa-chalkboard-user"></i>Instructor Rates</h2>
                    <div class="table_wrapper">
                        <table class="mgt_table rate-table">
                            <thead>
                                <tr>
                                    <th>Employee No.</th>
                                    <th>Instructor</th>
                                    <th>Department</th>
                                    <th>Rank</th>
                                    <th>Current Rate / hr</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($instructors as $instructor): ?>
                                <tr>
                                    <td><?= e($instructor['employee_number']) ?></td>
                                    <td><?= e($instructor['name']) ?><?= (int)$instructor['is_active'] === 0 ? ' <small>(Inactive)</small>' : '' ?></td>
                                    <td><?= e($instructor['department_name'] ?? '—') ?></td>
                                    <td><?= e($instructor['academic_rank']) ?></td>
                                    <td><?= $instructor['hourly_rate'] === null ? 'Not Set' : '₱' . e(number_format((float)$instructor['hourly_rate'], 2, '.', ',')) ?></td>
                                    <td>
                                        <?php if (!$rateSchemaReady): ?>
                                        <small>Read-only until migration 034 is applied.</small>
                                        <?php else: ?>
                                        <button type="button" class="rate-edit-button" data-edit-rate
                                            data-faculty-id="<?= (int)$instructor['faculty_id'] ?>"
                                            data-name="<?= e($instructor['name']) ?>"
                                            data-employee-number="<?= e($instructor['employee_number']) ?>"
                                            data-department="<?= e($instructor['department_name'] ?? '—') ?>"
                                            data-rank="<?= e($instructor['academic_rank']) ?>"
                                            data-rate="<?= e($instructor['hourly_rate'] ?? '') ?>"
                                            aria-label="Edit hourly rate for <?= e($instructor['name']) ?>">Edit</button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (!$instructors): ?>
                                <tr><td colspan="6"><div class="empty_state"><i class="fa-solid fa-chalkboard-user"></i><p>No instructors found.</p></div></td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="mgt_card rate-history-card" id="rate-history">
                    <h2><i class="fa-solid fa-clock-rotate-left"></i>Rate Change History</h2>
                    <p>Immutable history of hourly-rate changes. Each save also creates an <code>instructor_rate_updated</code> audit record.</p>
                    <?php if (!$rateSchemaReady): ?>
                    <p>Apply migration 034 to enable rate history and rate changes.</p>
                    <?php else: ?>
                    <div class="table_wrapper">
                        <table class="mgt_table rate-history-table">
                            <thead>
                                <tr><th>When</th><th>Instructor</th><th>Previous</th><th>New</th><th>Reason</th><th>Changed By</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($history as $entry): ?>
                                <tr>
                                    <td><?= e(app_display_datetime((string)$entry['created_at'])) ?></td>
                                    <td><?= e($entry['instructor_name']) ?><br><small><?= e($entry['employee_number']) ?></small></td>
                                    <td><?= $entry['previous_rate'] === null ? 'Not Set' : '₱' . e($entry['previous_rate']) ?></td>
                                    <td>₱<?= e($entry['new_rate']) ?></td>
                                    <td><?= e($entry['reason'] ?? '—') ?></td>
                                    <td><?= e($entry['actor_email']) ?></td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (!$history): ?><tr><td colspan="6">No rate changes recorded yet.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                </div>
            </main>
        </div>
    </div>

    <dialog class="rate-edit-dialog" id="rateEditDialog" aria-labelledby="rateEditTitle"
        data-reopen-faculty="<?= e($rateDraft['faculty_id'] ?? '') ?>"
        data-reopen-rate="<?= e($rateDraft['hourly_rate'] ?? '') ?>"
        data-reopen-reason="<?= e($rateDraft['reason'] ?? '') ?>">
        <form method="post" action="<?= e(url('/superadmin/instructor_rates.php')) ?>#instructor-rates" id="rateEditForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_rate">
            <input type="hidden" name="faculty_id" id="rateFacultyId">
            <div class="reset_modal_header rate-modal-header">
                <h2 id="rateEditTitle">Edit Instructor Rate</h2>
                <button type="button" class="reset_modal_close" data-close-rate aria-label="Close Edit Instructor Rate">&times;</button>
            </div>
            <div class="reset_modal_body rate-modal-body">
                <p class="rate-modal-error" id="rateModalError" role="alert"<?= $rateError === '' ? ' hidden' : '' ?>><?= e($rateError) ?></p>
                <div class="rate-instructor-summary">
                    <strong id="rateInstructorName"></strong>
                    <span id="rateEmployeeNumber"></span>
                    <div class="rate-summary-details"><span><small>Department</small><span id="rateDepartment"></span></span><span><small>Rank</small><span id="rateRank"></span></span></div>
                </div>
                <div class="rate-current"><span>Current hourly rate</span><strong id="rateCurrent"></strong></div>
                <label for="rateNewHourly">New Hourly Rate (PHP)
                    <input id="rateNewHourly" type="number" name="hourly_rate" min="0" max="9999999999.99" step="0.01" inputmode="decimal" required>
                </label>
                <label for="rateReason">Reason for Adjustment (Optional)
                    <input id="rateReason" type="text" name="reason" maxlength="255" placeholder="e.g. Approved rate adjustment">
                </label>
            </div>
            <div class="rate-modal-footer"><button type="button" class="rate-cancel-button" data-close-rate>Cancel</button><button type="submit" class="btn_primary" id="rateSaveButton">Save Rate</button></div>
        </form>
    </dialog>

    <script defer src="<?= e(asset_url('/assets/js/superadmin_instructor_rates.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/admin_dropdown.js')) ?>"></script>
</body>
</html>
