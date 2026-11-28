<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/academic_setup.php';
require_once dirname(__DIR__) . '/app/student_records.php';
$pageRole = 'superadmin'; require dirname(__DIR__) . '/app/page.php';
$section = in_array($_GET['section'] ?? 'users', ['users','students','subjects','instructors','academic','academic_setup'], true) ? ($_GET['section'] ?? 'users') : 'users';
$departments = query('SELECT * FROM departments ORDER BY department_code')->fetchAll();
$programs = query('SELECT p.*, d.department_code FROM programs p JOIN departments d ON d.department_id=p.department_id ORDER BY p.program_code')->fetchAll();
$subjects = $section === 'subjects' ? query('SELECT s.*, d.department_code FROM subjects s JOIN departments d ON d.department_id=s.department_id ORDER BY s.subject_code')->fetchAll() : [];
$users = $section === 'users' ? query("SELECT u.user_id,u.email,u.username,u.role,u.is_active,e.employee_number,e.first_name,e.last_name,d.department_code,d.department_name FROM users u JOIN employees e ON e.user_id=u.user_id LEFT JOIN departments d ON d.department_id=e.department_id WHERE u.role <> 'student' ORDER BY e.last_name,e.first_name")->fetchAll() : [];
$instructors = $section === 'instructors' ? query("SELECT e.employee_id,e.user_id,e.employee_number,e.first_name,e.last_name,u.email,u.username,u.is_active,d.department_code,f.academic_rank,f.hourly_rate,f.external_load_count FROM employees e JOIN users u ON u.user_id=e.user_id JOIN faculty_profiles f ON f.faculty_id=e.employee_id LEFT JOIN departments d ON d.department_id=e.department_id ORDER BY e.last_name,e.first_name")->fetchAll() : [];
$semesters = $section === 'academic_setup' ? query('SELECT * FROM semesters ORDER BY academic_year DESC,semester_id DESC')->fetchAll() : [];
$selectedSemesterId = $section === 'academic_setup' ? filter_var($_GET['semester_id'] ?? null, FILTER_VALIDATE_INT) : false;
if ($section === 'academic_setup' && !$selectedSemesterId && $semesters) $selectedSemesterId = (int)$semesters[0]['semester_id'];
$offeringSubjects = $section === 'academic_setup' && $selectedSemesterId ? query('SELECT s.subject_id,s.subject_code,s.subject_name,o.accepts_petitions,o.is_regular_offered FROM subjects s LEFT JOIN subject_offerings o ON o.subject_id=s.subject_id AND o.semester_id=? WHERE s.is_active=1 ORDER BY s.subject_code', [$selectedSemesterId])->fetchAll() : [];
$students = $section === 'academic_setup' ? query('SELECT s.student_id,s.student_number,s.first_name,s.last_name,p.program_code FROM students s JOIN programs p ON p.program_id=s.program_id WHERE s.is_deleted=0 ORDER BY s.student_number')->fetchAll() : [];
$studentRows = $section === 'students' ? query("SELECT s.student_id,s.student_number,s.first_name,s.last_name,s.year_level,s.is_deleted,p.program_code,
  (SELECT COUNT(*) FROM petition_group_members pgm WHERE pgm.student_id=s.student_id) AS petition_count
  FROM students s JOIN programs p ON p.program_id=s.program_id WHERE s.is_deleted=0 ORDER BY s.student_number")->fetchAll() : [];
$enrollments = $section === 'academic_setup' ? query("SELECT en.student_id,en.semester_id,en.status,en.verified_at,s.student_number,CONCAT(s.first_name,' ',s.last_name) name,p.program_code,t.academic_year,t.semester FROM student_term_enrollments en JOIN students s ON s.student_id=en.student_id JOIN programs p ON p.program_id=s.program_id JOIN semesters t ON t.semester_id=en.semester_id ORDER BY t.academic_year DESC,t.semester_id DESC,s.student_number LIMIT 200")->fetchAll() : [];
$pendingEnrollments = $section === 'academic_setup' ? pending_enrollment_students() : [];
$rosterAvailable = $section === 'academic_setup' ? official_roster_table_exists() : false;
$roster = $section === 'academic_setup' && $rosterAvailable ? query('SELECT * FROM official_student_roster ORDER BY student_number LIMIT 500')->fetchAll() : [];
$csvPreview = $section === 'academic_setup' && is_array($_SESSION['enrollment_csv_preview'] ?? null) ? $_SESSION['enrollment_csv_preview'] : null;
$semesterGroups = [];
if ($section === 'academic_setup') {
    $semesterSort = ['1st Semester' => 1, '2nd Semester' => 2, 'Summer' => 3];
    foreach ($semesters as $semesterTerm) $semesterGroups[$semesterTerm['academic_year']][] = $semesterTerm;
    foreach ($semesterGroups as &$semesterGroup) {
        usort($semesterGroup, static fn(array $a, array $b): int =>
            ($semesterSort[$a['semester']] ?? 9) <=> ($semesterSort[$b['semester']] ?? 9));
    }
    unset($semesterGroup);
}
function action_form(string $action, string $section, array $fields = []): string { $html='<form method="post" action="'.e(url('/superadmin/management_action.php')).'">'.csrf_field().'<input type="hidden" name="action" value="'.e($action).'"/><input type="hidden" name="section" value="'.e($section).'"/>'; foreach($fields as $key=>$value) $html.='<input type="hidden" name="'.e($key).'" value="'.e($value).'"/>'; return $html; }
function input(string $name, string $label, string $value = '', bool $required = true, string $type = 'text'): string {
    $field = '<input type="'.e($type).'" name="'.e($name).'" value="'.e($value).'" '.($type === 'number' ? 'step="any" ' : '').($required?'required':'').'>';
    if ($type === 'password') {
        $field = '<span class="employee_password_field">'.$field.'<button type="button" class="employee_password_toggle" aria-label="Show password" aria-pressed="false"><img src="'.e(url('/assets/icons/showpass.png')).'" alt="" aria-hidden="true"></button></span>';
    }
    return '<label>'.e($label).$field.'</label>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="app-base" content="<?= e(base_path()) ?>">
    <link rel="shortcut icon" href="<?= e(url('/assets/icons/evsu_logo.png')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="<?= e(url('/assets/css/superadmin_management.css')) ?>?v=<?= filemtime(dirname(__DIR__) . '/assets/css/superadmin_management.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
    <link rel="stylesheet" href="<?= e(url('/assets/css/auth.css')) ?>">
    <title>Super Admin Management - EVSU Petition Portal</title>
    <link rel="stylesheet" href="<?= e(url('/assets/css/admin_password.css')) ?>?v=<?= filemtime(dirname(__DIR__) . '/assets/css/admin_password.css') ?>">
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
                            <p><?= e($user["email"]) ?></p>
                            <span><?= e($profileLabel) ?></span>
                        </div>
                        <div class="profile_divider"></div>
                        <a href="#">My Profile</a>
                        <form class="logout_form" method="post" action="<?= e(url("/logout.php")) ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="logout_button">Logout</button>
                        </form>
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
                    <button type="button" onclick="adminPmanagement()">Petition Management</button>
                    <button type="button" class="<?= $section === 'users' ? 'active_page' : '' ?>" onclick="<?= $section !== 'users' ? "adminManagement('users')" : '' ?>">User Management</button>
                    <button type="button" onclick="adminWorkflow()">Workflow Monitoring</button>
                    <button type="button" onclick="adminReports()">Reports &amp; Analytics</button>
                    <button type="button" onclick="adminLogs()">System Logs</button>
                    <button type="button" onclick="adminSettings()">Settings</button>
                </nav>
            </aside>

            <main class="content">
                <div class="admin_welcome">
                    <h3>Management</h3>
                    <p>Manage users, subjects, instructors, departments, and programs.</p>
                </div>

                <!-- Section Tabs -->
                <nav class="section_tabs">
                    <?php foreach(['users' => 'Users', 'students' => 'Students', 'subjects' => 'Subjects', 'instructors' => 'Instructors', 'academic' => 'Departments &amp; Programs', 'academic_setup' => 'Academic Setup'] as $key => $label): ?>
                    <a class="section_tab<?= $section === $key ? ' active' : '' ?>" href="<?= e(url('/superadmin/management.php?section='.$key)) ?>">
                        <?= $label ?>
                    </a>
                    <?php endforeach; ?>
                </nav>

                <!-- Flash Messages -->
                <?php messages(); ?>

                <?php if($section === 'users'): ?>
                <!-- ===================== USERS SECTION ===================== -->
                <div class="mgt_card">
                    <h2><i class="fa-solid fa-user-plus"></i>Add Employee Account</h2>
                    <form method="post" action="<?= e(url('/superadmin/management_action.php')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="save_user">
                        <input type="hidden" name="section" value="users">
                        <div class="formgrid">
                            <?= input('employee_number', 'Employee No.') ?>
                            <?= input('first_name', 'First Name') ?>
                            <?= input('last_name', 'Last Name') ?>
                            <?= input('email', 'Email', '', true, 'email') ?>
                            <?= input('username', 'Username') ?>
                            <?= input('password', 'Initial Password', '', true, 'password') ?>
                            <label>Role
                                <select name="role" required>
                    <?php foreach(['department_head','superadmin','accounting','campus_director','vpaa','university_president'] as $r): ?>
                                    <option value="<?= $r ?>"><?= e(ucwords(str_replace('_', ' ', $r))) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>Department
                                <select name="department_id">
                                    <option value="">None</option>
                                    <?php foreach($departments as $d): ?>
                                    <option value="<?= $d['department_id'] ?>"><?= e($d['department_code'] . ' — ' . $d['department_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        </div>
                        <button type="submit" class="btn_primary">
                            <i class="fa-solid fa-floppy-disk"></i> Save User
                        </button>
                    </form>
                </div>

                <div class="mgt_card">
                    <h2><i class="fa-solid fa-users"></i>Employee Accounts</h2>
                    <div class="employee_search">
                        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                        <label class="visually_hidden" for="employeeSearch">Search employee accounts</label>
                        <input type="search" id="employeeSearch"
                            placeholder="Search by Employee No., Name, Email, Role, or Department..."
                            aria-controls="employeeAccountsBody" autocomplete="off">
                    </div>
                    <div class="table_wrapper">
                        <table class="mgt_table" id="employeeAccountsTable">
                            <thead>
                                <tr>
                                    <th>Employee No.</th>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Role</th>
                                    <th>Department</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="employeeAccountsBody">
                                <?php foreach($users as $row): ?>
                                <tr class="employee_account_row" data-search="<?= e(implode(' ', [
                                    $row['employee_number'],
                                    $row['first_name'] . ' ' . $row['last_name'],
                                    $row['email'],
                                    str_replace('_', ' ', $row['role']),
                                    $row['department_code'] ?? '',
                                    $row['department_name'] ?? '',
                                ])) ?>">
                                    <td><?= e($row['employee_number']) ?></td>
                                    <td><?= e($row['first_name'] . ' ' . $row['last_name']) ?></td>
                                    <td><?= e($row['email']) ?></td>
                                    <td><?= e(ucwords(str_replace('_', ' ', $row['role']))) ?></td>
                                    <td><?= e($row['department_code'] ?? '—') ?></td>
                                    <td>
                                        <span class="status_badge <?= $row['is_active'] ? 'active' : 'inactive' ?>">
                                            <?= $row['is_active'] ? 'Active' : 'Inactive' ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="account_actions">
                                        <?php if($row['role'] !== 'superadmin'): ?>
                                        <button type="button" class="btn_reset_password js_reset_password"
                                            data-user-id="<?= e($row['user_id']) ?>"
                                            data-employee-name="<?= e($row['first_name'] . ' ' . $row['last_name']) ?>"
                                            data-employee-email="<?= e($row['email']) ?>">
                                            <i class="fa-solid fa-key"></i> Reset Password
                                        </button>
                                        <?php endif; ?>
                                        <?= action_form('toggle_user', 'users', ['user_id' => $row['user_id']]) ?>
                                        <button type="submit" class="<?= $row['is_active'] ? 'btn_danger' : 'btn_success' ?>">
                                            <i class="fa-solid <?= $row['is_active'] ? 'fa-ban' : 'fa-check' ?>"></i>
                                            <?= $row['is_active'] ? 'Deactivate' : 'Activate' ?>
                                        </button>
                                        </form>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if(!empty($users)): ?>
                                <tr id="employeeSearchEmpty" hidden>
                                    <td colspan="7">
                                        <div class="empty_state employee_search_empty" role="status" aria-live="polite">
                                            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                                            <p>No employees found matching your search.</p>
                                        </div>
                                    </td>
                                </tr>
                                <?php endif; ?>
                                <?php if(empty($users)): ?>
                                <tr>
                                    <td colspan="7">
                                        <div class="empty_state">
                                            <i class="fa-solid fa-users"></i>
                                            <p>No employee accounts found.</p>
                                        </div>
                                    </td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="reset_modal" id="resetPasswordModal" role="dialog" aria-modal="true" aria-labelledby="resetPasswordTitle" hidden>
                    <div class="reset_modal_content">
                        <div class="reset_modal_header">
                            <h2 id="resetPasswordTitle">Reset Employee Password</h2>
                            <button type="button" class="reset_modal_close js_close_reset" aria-label="Close reset password dialog">&times;</button>
                        </div>
                        <form method="post" action="<?= e(url('/superadmin/management_action.php')) ?>" id="resetPasswordForm" class="reset_modal_body">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="reset_employee_password">
                            <input type="hidden" name="section" value="users">
                            <input type="hidden" name="user_id" id="resetUserId">
                            <div class="reset_identity">
                                <div class="reset_identity_row"><span>Employee Name:</span><strong id="resetEmployeeName"></strong></div>
                                <div class="reset_identity_row"><span>Employee Email:</span><strong id="resetEmployeeEmail"></strong></div>
                            </div>
                            <label class="reset_password_label" for="resetTemporaryPassword">New Temporary Password
                                <span class="employee_password_field">
                                    <input type="password" name="password" id="resetTemporaryPassword" autocomplete="new-password" minlength="12" maxlength="72" required>
                                    <button type="button" class="employee_password_toggle" aria-label="Show password" aria-pressed="false"><img src="<?= e(url('/assets/icons/showpass.png')) ?>" alt="" aria-hidden="true"></button>
                                </span>
                            </label>
                            <label class="reset_password_label" for="resetConfirmPassword">Confirm Temporary Password
                                <span class="employee_password_field">
                                    <input type="password" name="confirm_password" id="resetConfirmPassword" autocomplete="new-password" minlength="12" maxlength="72" required>
                                    <button type="button" class="employee_password_toggle" aria-label="Show password" aria-pressed="false"><img src="<?= e(url('/assets/icons/showpass.png')) ?>" alt="" aria-hidden="true"></button>
                                </span>
                            </label>
                            <p class="reset_password_help"><strong>Password requirement:</strong> 12&ndash;72 characters, including uppercase, lowercase, a number, and a special character.</p>
                            <p class="reset_password_error" id="resetPasswordError" role="alert" hidden></p>
                            <div class="reset_modal_footer">
                                <button type="button" class="btn_reset_cancel js_close_reset">Cancel</button>
                                <button type="submit" class="btn_reset_confirm" id="confirmPasswordReset">Confirm Reset</button>
                            </div>
                        </form>
                    </div>
                </div>

                <?php elseif($section === 'students'): ?>
                <div class="mgt_card">
                    <h2><i class="fa-solid fa-user-graduate"></i>Student Records</h2>
                    <div class="table_wrapper">
                    <table class="mgt_table">
                        <thead><tr><th>Student No.</th><th>Name</th><th>Program</th><th>Year</th><th>Petitions</th><th>Action</th></tr></thead>
                        <tbody>
                        <?php foreach($studentRows as $row): $impact = student_deletion_impact((int)$row['student_id']) ?? []; ?>
                        <tr>
                            <td><?= e($row['student_number']) ?></td>
                            <td><?= e($row['first_name'] . ' ' . $row['last_name']) ?></td>
                            <td><?= e($row['program_code']) ?></td>
                            <td><?= (int)$row['year_level'] ?></td>
                            <td><?= (int)$row['petition_count'] ?></td>
                            <td>
                                <button type="button" class="btn_danger js_delete_student"
                                    data-student-id="<?= (int)$row['student_id'] ?>"
                                    data-student-name="<?= e($row['first_name'] . ' ' . $row['last_name']) ?>"
                                    data-student-number="<?= e($row['student_number']) ?>"
                                    data-program="<?= e($row['program_code']) ?>"
                                    data-year="<?= (int)$row['year_level'] ?>"
                                    data-petitions="<?= (int)($impact['petitions'] ?? $row['petition_count']) ?>"
                                    data-active-petitions="<?= (int)($impact['active_petitions'] ?? 0) ?>"
                                    data-shared-groups="<?= (int)($impact['shared_groups'] ?? 0) ?>"
                                    data-payments="<?= (int)($impact['payments'] ?? 0) ?>"
                                    data-paos="<?= (int)($impact['paos_documents'] ?? 0) ?>"
                                    data-proofs="<?= (int)($impact['academic_proofs'] ?? 0) ?>"
                                    data-petition-documents="<?= (int)($impact['petition_documents'] ?? 0) ?>"
                                    data-enrollments="<?= (int)($impact['enrollments'] ?? 0) ?>"
                                    data-subject-records="<?= (int)($impact['subject_records'] ?? 0) ?>"
                                    data-notifications="<?= (int)($impact['notifications'] ?? 0) ?>">
                                    <i class="fa-solid fa-trash"></i> Delete
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if(empty($studentRows)): ?>
                        <tr><td colspan="6"><div class="empty_state"><p>No active student records found.</p></div></td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                    </div>
                </div>

                <!-- First confirmation: identity and impact summary -->
                <div class="reset_modal" id="deleteStudentIntroModal" role="dialog" aria-modal="true" aria-labelledby="deleteStudentIntroTitle" hidden>
                    <div class="reset_modal_content">
                        <div class="reset_modal_header">
                            <h2 id="deleteStudentIntroTitle">Delete Student Record</h2>
                            <button type="button" class="reset_modal_close js_delete_student_cancel" aria-label="Close delete student dialog">&times;</button>
                        </div>
                        <div class="reset_modal_body">
                            <div class="reset_identity">
                                <div class="reset_identity_row"><span>Student Number:</span><strong id="ds_number"></strong></div>
                                <div class="reset_identity_row"><span>Student Name:</span><strong id="ds_name"></strong></div>
                                <div class="reset_identity_row"><span>Program:</span><strong id="ds_program"></strong></div>
                                <div class="reset_identity_row"><span>Year Level:</span><strong id="ds_year"></strong></div>
                                <div class="reset_identity_row"><span>Number of Petitions:</span><strong id="ds_petitions"></strong></div>
                                <div class="reset_identity_row"><span>Affected Records:</span><strong id="ds_impact"></strong></div>
                            </div>
                            <p class="auth_message">Are you sure you want to delete this student account? This action may affect associated student records and petition data.</p>
                            <div class="reset_modal_footer">
                                <button type="button" class="btn_reset_cancel js_delete_student_cancel">Cancel</button>
                                <button type="button" class="btn_primary" id="ds_continue">Continue</button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Second confirmation: exact DELETE text and administrator password -->
                <div class="reset_modal" id="deleteStudentConfirmModal" role="dialog" aria-modal="true" aria-labelledby="deleteStudentConfirmTitle" hidden>
                    <div class="reset_modal_content">
                        <div class="reset_modal_header">
                            <h2 id="deleteStudentConfirmTitle">Confirm Student Deletion</h2>
                            <button type="button" class="reset_modal_close js_delete_student_cancel" aria-label="Close delete student dialog">&times;</button>
                        </div>
                        <form method="post" action="<?= e(url('/superadmin/management_action.php')) ?>" id="deleteStudentForm" class="reset_modal_body">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete_student">
                            <input type="hidden" name="section" value="students">
                            <input type="hidden" name="student_id" id="ds_student_id">
                            <p class="auth_message">Please confirm this action. Deleting this student account will remove access to the system and may affect associated records. This action may not be reversible.</p>
                            <label class="reset_password_label">Reason for deletion (required)
                                <textarea name="deletion_reason" id="ds_reason" class="delete_modal_textarea" required maxlength="255" rows="3"></textarea>
                            </label>
                            <p><strong>Second confirmation:</strong> Type <code>DELETE</code> exactly.</p>
                            <label class="reset_password_label">Confirmation text
                                <input type="text" name="confirm_text" id="ds_confirm" autocomplete="off" required>
                            </label>
                            <label class="reset_password_label">Administrator password
                                <span class="employee_password_field">
                                    <input type="password" name="admin_password" id="ds_password" autocomplete="current-password" required>
                                    <button type="button" class="employee_password_toggle" aria-label="Show password" aria-pressed="false"><img src="<?= e(url('/assets/icons/showpass.png')) ?>" alt="" aria-hidden="true"></button>
                                </span>
                            </label>
                            <p class="reset_password_error" id="ds_error" role="alert" hidden></p>
                            <div class="reset_modal_footer">
                                <button type="button" class="btn_reset_cancel js_delete_student_cancel">Cancel</button>
                                <button type="submit" class="btn_danger" id="ds_submit" disabled><span id="ds_submit_label">Confirm Deletion</span></button>
                            </div>
                        </form>
                    </div>
                </div>
                <script>
                (function(){
                    const introModal = document.getElementById('deleteStudentIntroModal');
                    const confirmModal = document.getElementById('deleteStudentConfirmModal');
                    const form = document.getElementById('deleteStudentForm');
                    if (!introModal || !confirmModal || !form) return;

                    const studentId = document.getElementById('ds_student_id');
                    const number = document.getElementById('ds_number');
                    const name = document.getElementById('ds_name');
                    const program = document.getElementById('ds_program');
                    const year = document.getElementById('ds_year');
                    const petitions = document.getElementById('ds_petitions');
                    const impact = document.getElementById('ds_impact');
                    const reason = document.getElementById('ds_reason');
                    const confirmation = document.getElementById('ds_confirm');
                    const password = document.getElementById('ds_password');
                    const submit = document.getElementById('ds_submit');
                    const submitLabel = document.getElementById('ds_submit_label');
                    const errorMessage = document.getElementById('ds_error');
                    let opener = null;
                    let isSubmitting = false;

                    function openModal(modal) {
                        modal.hidden = false;
                        modal.classList.add('show');
                        document.body.classList.add('reset_modal_open');
                    }

                    function closeModal(modal) {
                        modal.classList.remove('show');
                        modal.hidden = true;
                        if (!document.querySelector('.reset_modal.show')) {
                            document.body.classList.remove('reset_modal_open');
                        }
                    }

                    function resetForm() {
                        form.reset();
                        isSubmitting = false;
                        submit.disabled = true;
                        submit.classList.remove('is_loading');
                        submitLabel.textContent = 'Confirm Deletion';
                        confirmation.setCustomValidity('');
                        errorMessage.hidden = true;
                        errorMessage.textContent = '';
                        form.querySelectorAll('.employee_password_field input').forEach(function (field) {
                            field.type = 'password';
                        });
                    }

                    function closeAll() {
                        closeModal(confirmModal);
                        closeModal(introModal);
                        resetForm();
                        if (opener) opener.focus();
                    }

                    function updateSummary(button) {
                        number.textContent = button.dataset.studentNumber || '';
                        name.textContent = button.dataset.studentName || '';
                        program.textContent = button.dataset.program || '';
                        year.textContent = button.dataset.year ? 'Year ' + button.dataset.year : '';
                        petitions.textContent = button.dataset.petitions || '0';
                        const uploaded = Number(button.dataset.proofs || 0) + Number(button.dataset.petitionDocuments || 0);
                        impact.textContent =
                            'Petitions: ' + (button.dataset.petitions || 0) +
                            ' (' + (button.dataset.activePetitions || 0) + ' active); ' +
                            'shared groups: ' + (button.dataset.sharedGroups || 0) + '; ' +
                            'payments: ' + (button.dataset.payments || 0) + '; ' +
                            'PAOS documents: ' + (button.dataset.paos || 0) + '; ' +
                            'uploaded requirements: ' + uploaded + '; ' +
                            'enrollments: ' + (button.dataset.enrollments || 0) + '; ' +
                            'subject records: ' + (button.dataset.subjectRecords || 0) + '; ' +
                            'notifications: ' + (button.dataset.notifications || 0) + '.';
                    }

                    document.querySelectorAll('.js_delete_student').forEach(function (button) {
                        button.addEventListener('click', function () {
                            opener = button;
                            resetForm();
                            studentId.value = button.dataset.studentId || '';
                            updateSummary(button);
                            openModal(introModal);
                            document.getElementById('ds_continue').focus();
                        });
                    });

                    document.getElementById('ds_continue').addEventListener('click', function () {
                        closeModal(introModal);
                        openModal(confirmModal);
                        confirmation.focus();
                    });

                    document.querySelectorAll('.js_delete_student_cancel').forEach(function (button) {
                        button.addEventListener('click', closeAll);
                    });

                    introModal.addEventListener('click', function (event) {
                        if (event.target === introModal) closeAll();
                    });
                    confirmModal.addEventListener('click', function (event) {
                        if (event.target === confirmModal) closeAll();
                    });
                    document.addEventListener('keydown', function (event) {
                        if (event.key === 'Escape' && (introModal.classList.contains('show') || confirmModal.classList.contains('show'))) {
                            closeAll();
                        }
                    });

                    function validate() {
                        const valid = confirmation.value === 'DELETE'
                            && reason.value.trim().length > 0
                            && password.value.length > 0;
                        submit.disabled = !valid || isSubmitting;
                    }

                    [confirmation, reason, password].forEach(function (field) {
                        field.addEventListener('input', function () {
                            if (field === confirmation) confirmation.setCustomValidity('');
                            validate();
                        });
                    });

                    form.addEventListener('submit', function (event) {
                        if (isSubmitting) {
                            event.preventDefault();
                            return;
                        }
                        validate();
                        if (confirmation.value !== 'DELETE') {
                            confirmation.setCustomValidity('Type DELETE exactly to confirm.');
                        }
                        if (!form.checkValidity() || confirmation.value !== 'DELETE' || reason.value.trim() === '' || password.value === '') {
                            event.preventDefault();
                            form.reportValidity();
                            return;
                        }
                        confirmation.setCustomValidity('');
                        isSubmitting = true;
                        submit.disabled = true;
                        submit.classList.add('is_loading');
                        submitLabel.textContent = 'Deleting…';
                    });
                })();
                </script>
                <?php elseif($section === 'subjects'): ?>
                <!-- ===================== SUBJECTS SECTION ===================== -->
                <div class="mgt_card">
                    <h2><i class="fa-solid fa-book"></i>Add Subject</h2>
                    <form method="post" action="<?= e(url('/superadmin/management_action.php')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="save_subject">
                        <input type="hidden" name="section" value="subjects">
                        <div class="formgrid">
                            <?= input('subject_code', 'Subject Code') ?>
                            <?= input('subject_name', 'Subject Name') ?>
                            <?= input('units', 'Units', '', true, 'number') ?>
                            <label>Department
                                <select name="department_id" required>
                                    <?php foreach($departments as $d): ?>
                                    <option value="<?= $d['department_id'] ?>"><?= e($d['department_code'] . ' — ' . $d['department_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>Program (optional)
                                <select name="program_id">
                                    <option value="">None</option>
                                    <?php foreach($programs as $p): ?>
                                    <option value="<?= $p['program_id'] ?>"><?= e($p['program_code'] . ' — ' . $p['program_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        </div>
                        <button type="submit" class="btn_primary">
                            <i class="fa-solid fa-plus"></i> Save Subject
                        </button>
                    </form>
                </div>

                <div class="mgt_card">
                    <h2><i class="fa-solid fa-list"></i>Subjects</h2>
                    <div class="table_wrapper">
                        <table class="mgt_table">
                            <thead>
                                <tr>
                                    <th>Code</th>
                                    <th>Subject Name</th>
                                    <th>Units</th>
                                    <th>Department</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($subjects as $row): ?>
                                <tr>
                                    <td><?= e($row['subject_code']) ?></td>
                                    <td><?= e($row['subject_name']) ?></td>
                                    <td><?= e($row['units']) ?></td>
                                    <td><?= e($row['department_code']) ?></td>
                                    <td>
                                        <?= action_form('delete_subject', 'subjects', ['subject_id' => $row['subject_id']]) ?>
                                        <button type="submit" class="btn_danger">
                                            <i class="fa-solid fa-trash"></i> Delete
                                        </button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if(empty($subjects)): ?>
                                <tr>
                                    <td colspan="5">
                                        <div class="empty_state">
                                            <i class="fa-solid fa-book"></i>
                                            <p>No subjects found.</p>
                                        </div>
                                    </td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <?php elseif($section === 'instructors'): ?>
                <!-- ===================== INSTRUCTORS SECTION ===================== -->
                <div class="mgt_card">
                    <h2><i class="fa-solid fa-chalkboard-user"></i>Add Instructor</h2>
                    <form method="post" action="<?= e(url('/superadmin/management_action.php')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="save_instructor">
                        <input type="hidden" name="section" value="instructors">
                        <div class="formgrid">
                            <?= input('employee_number', 'Employee No.') ?>
                            <?= input('first_name', 'First Name') ?>
                            <?= input('last_name', 'Last Name') ?>
                            <?= input('email', 'Email', '', true, 'email') ?>
                            <?= input('username', 'Username') ?>
                            <?= input('password', 'Initial Password', '', true, 'password') ?>
                            <?= input('academic_rank', 'Academic Rank') ?>
                            <?= input('external_load_count', 'External Load Count', '0', true, 'number') ?>
                            <label>Department
                                <select name="department_id" required>
                                    <?php foreach($departments as $d): ?>
                                    <option value="<?= $d['department_id'] ?>"><?= e($d['department_code'] . ' — ' . $d['department_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        </div>
                        <button type="submit" class="btn_primary">
                            <i class="fa-solid fa-floppy-disk"></i> Save Instructor
                        </button>
                    </form>
                </div>

                <div class="mgt_card">
                    <h2><i class="fa-solid fa-person-chalkboard"></i>Instructors</h2>
                    <div class="table_wrapper">
                        <table class="mgt_table">
                            <thead>
                                <tr>
                                    <th>Employee No.</th>
                                    <th>Name</th>
                                    <th>Academic Rank</th>
                                    <th>Department</th>
                                    <th>Hourly Rate</th>
                                    <th>External Load</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($instructors as $row): ?>
                                <tr>
                                    <td><?= e($row['employee_number']) ?></td>
                                    <td><?= e($row['first_name'] . ' ' . $row['last_name']) ?></td>
                                    <td><?= e($row['academic_rank']) ?></td>
                                    <td><?= e($row['department_code'] ?? '—') ?></td>
                                    <td><?= $row['hourly_rate'] === null ? 'Not Set' : '₱'.e($row['hourly_rate']) ?></td>
                                    <td><?= e($row['external_load_count']) ?></td>
                                    <td>
                                        <span class="status_badge <?= $row['is_active'] ? 'active' : 'inactive' ?>">
                                            <?= $row['is_active'] ? 'Active' : 'Inactive' ?>
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if(empty($instructors)): ?>
                                <tr>
                                    <td colspan="7">
                                        <div class="empty_state">
                                            <i class="fa-solid fa-chalkboard-user"></i>
                                            <p>No instructors found.</p>
                                        </div>
                                    </td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <?php elseif($section === 'academic_setup'): ?>
                <!-- ===================== ACADEMIC SETUP SECTION ===================== -->
                <div class="mgt_card">
                    <h2><i class="fa-solid fa-calendar-days"></i>Create Semester</h2>
                    <form method="post" action="<?= e(url('/superadmin/management_action.php')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="save_semester">
                        <input type="hidden" name="section" value="academic_setup">
                        <div class="formgrid">
                            <?= input('academic_year', 'Academic Year (e.g. 2026-2027)') ?>
                            <label>Semester
                                <select name="semester" required>
                                    <?php foreach(['1st Semester','2nd Semester','Summer'] as $termName): ?><option value="<?= e($termName) ?>"><?= e($termName) ?></option><?php endforeach; ?>
                                </select>
                            </label>
                            <?= input('petition_open_at', 'Petition Opens (UTC)', '', true, 'datetime-local') ?>
                            <?= input('petition_close_at', 'Petition Closes (UTC)', '', true, 'datetime-local') ?>
                            <label class="checkbox_field"><input type="checkbox" name="is_active" value="1"> Active</label>
                        </div>
                        <button type="submit" class="btn_primary"><i class="fa-solid fa-plus"></i> Save Semester</button>
                    </form>
                </div>

                <div class="mgt_card">
                    <h2><i class="fa-solid fa-calendar-check"></i>Semesters</h2>
                    <div class="table_wrapper"><table class="mgt_table">
                        <thead><tr><th>Academic Year</th><th>Semester</th><th>Petition Window (UTC)</th><th>Status</th><th>Actions</th></tr></thead>
                        <tbody>
                        <?php foreach($semesters as $term): ?>
                        <tr>
                            <td colspan="5">
                                <form method="post" action="<?= e(url('/superadmin/management_action.php')) ?>">
                                    <?= csrf_field() ?><input type="hidden" name="action" value="save_semester"><input type="hidden" name="section" value="academic_setup"><input type="hidden" name="semester_id" value="<?= (int)$term['semester_id'] ?>">
                                    <div class="formgrid">
                                        <label>Academic Year<input name="academic_year" maxlength="20" value="<?= e($term['academic_year']) ?>" required></label>
                                        <label>Semester<select name="semester" required><?php foreach(['1st Semester','2nd Semester','Summer'] as $termName): ?><option value="<?= e($termName) ?>" <?= $term['semester']===$termName?'selected':'' ?>><?= e($termName) ?></option><?php endforeach; ?></select></label>
                                        <label>Opens<input type="datetime-local" name="petition_open_at" value="<?= e(str_replace(' ','T',substr($term['petition_open_at'],0,16))) ?>" required></label>
                                        <label>Closes<input type="datetime-local" name="petition_close_at" value="<?= e(str_replace(' ','T',substr($term['petition_close_at'],0,16))) ?>" required></label>
                                        <label class="checkbox_field"><input type="checkbox" name="is_active" value="1" <?= $term['is_active']?'checked':'' ?>> Active</label>
                                    </div>
                                    <button type="submit" class="btn_primary"><i class="fa-solid fa-floppy-disk"></i> Update</button>
                                </form>
                                <?= action_form('toggle_semester','academic_setup',['semester_id'=>$term['semester_id']]) ?>
                                <button type="submit" class="<?= $term['is_active']?'btn_danger':'btn_success' ?>"><?= $term['is_active']?'Deactivate':'Activate' ?></button></form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if(!$semesters): ?><tr><td colspan="5"><div class="empty_state"><p>No semesters configured.</p></div></td></tr><?php endif; ?>
                        </tbody>
                    </table></div>
                </div>

                <div class="mgt_card">
                    <h2><i class="fa-solid fa-book-open"></i>Subject Offerings</h2>
                    <form method="get" action="<?= e(url('/superadmin/management.php')) ?>" class="formgrid">
                        <input type="hidden" name="section" value="academic_setup">
                        <label>Semester<select name="semester_id" required><?php foreach($semesters as $term): ?><option value="<?= (int)$term['semester_id'] ?>" <?= (int)$selectedSemesterId===(int)$term['semester_id']?'selected':'' ?>><?= e($term['academic_year'].' — '.$term['semester']) ?></option><?php endforeach; ?></select></label>
                        <button type="submit" class="btn_primary">Load Subjects</button>
                    </form>
                    <?php if($selectedSemesterId): ?>
                    <form method="post" action="<?= e(url('/superadmin/management_action.php')) ?>">
                        <?= csrf_field() ?><input type="hidden" name="action" value="save_offerings"><input type="hidden" name="section" value="academic_setup"><input type="hidden" name="semester_id" value="<?= (int)$selectedSemesterId ?>">
                        <div class="table_wrapper"><table class="mgt_table"><thead><tr><th>Subject</th><th>Accepts Petitions</th><th>Regularly Offered</th></tr></thead><tbody>
                        <?php foreach($offeringSubjects as $subject): ?><tr><td><?= e($subject['subject_code'].' — '.$subject['subject_name']) ?></td><td><input type="checkbox" name="accepts_petitions[<?= (int)$subject['subject_id'] ?>]" value="1" <?= $subject['accepts_petitions']?'checked':'' ?>></td><td><input type="checkbox" name="is_regular_offered[<?= (int)$subject['subject_id'] ?>]" value="1" <?= $subject['is_regular_offered']===null || $subject['is_regular_offered']?'checked':'' ?>></td></tr><?php endforeach; ?>
                        <?php if(!$offeringSubjects): ?><tr><td colspan="3">No active subjects are available.</td></tr><?php endif; ?>
                        </tbody></table></div>
                        <button type="submit" class="btn_primary"><i class="fa-solid fa-floppy-disk"></i> Save Offering Flags</button>
                    </form>
                    <?php endif; ?>
                </div>

                <div class="mgt_card">
                    <h2><i class="fa-solid fa-user-clock"></i>Pending Enrollment Verification</h2>
                    <p class="pending_enrollment_hint">Newly registered students appear here until a verified term enrollment exists. Confirm or correct the program and year level against official records, then select the appropriate academic term. Only active terms with open petition windows make petition subjects available.</p>
                    <?php if (!$pendingEnrollments): ?>
                        <div class="empty_state">
                            <i class="fa-solid fa-user-check"></i>
                            <p>No students are awaiting enrollment verification.</p>
                        </div>
                    <?php else: ?>
                        <div class="table_wrapper"><table class="mgt_table">
                            <thead><tr><th>Student</th><th>Student ID</th><th>Email</th><th>Academic Program</th><th>Declared Year</th><th>Registered</th><th>Status</th><th>Verify Enrollment</th></tr></thead>
                            <tbody>
                            <?php foreach ($pendingEnrollments as $pending): ?>
                            <tr>
                                <td><?= e(trim($pending['first_name'] . ' ' . $pending['last_name'])) ?></td>
                                <td><?= e($pending['student_number']) ?></td>
                                <td><?= e($pending['email']) ?></td>
                                <td><?= e($pending['program_code'] . ' — ' . $pending['program_name']) ?></td>
                                <td>Year <?= (int)$pending['year_level'] ?></td>
                                <td><?= e(gmdate('M j, Y g:i A', strtotime((string)$pending['created_at']))) ?> UTC</td>
                                <td><span class="status_badge pending">Pending</span></td>
                                <td>
                                    <form method="post" action="<?= e(url('/superadmin/management_action.php')) ?>" class="enrollment_verify_form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="save_enrollment">
                                        <input type="hidden" name="section" value="academic_setup">
                                        <input type="hidden" name="student_id" value="<?= (int)$pending['student_id'] ?>">
                                        <select name="semester_id" required aria-label="Academic term">
                                            <option value="">Select term</option>
                                            <?php foreach ($semesters as $term): ?>
                                            <option value="<?= (int)$term['semester_id'] ?>"><?= e($term['academic_year'] . ' — ' . $term['semester']) ?><?= $term['is_active'] ? '' : ' (inactive)' ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <select name="program_id" required aria-label="Academic program">
                                            <?php foreach ($programs as $program): ?>
                                            <option value="<?= (int)$program['program_id'] ?>" <?= (int)$program['program_id'] === (int)$pending['program_id'] ? 'selected' : '' ?>><?= e($program['program_code'] . ' — ' . $program['program_name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <input type="number" name="year_level" min="1" max="32767" step="1" value="<?= (int)$pending['year_level'] ?>" required aria-label="Year level">
                                        <button type="submit" class="btn_success"><i class="fa-solid fa-user-check"></i> Verify</button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table></div>
                    <?php endif; ?>
                </div>

                <div class="mgt_card">
                    <h2><i class="fa-solid fa-user-graduate"></i>Manual Student Enrollment</h2>
                    <form method="post" action="<?= e(url('/superadmin/management_action.php')) ?>">
                        <?= csrf_field() ?><input type="hidden" name="action" value="save_enrollment"><input type="hidden" name="section" value="academic_setup">
                        <div class="formgrid">
                            <label>Registered Student<select name="student_id" required><?php foreach($students as $student): ?><option value="<?= (int)$student['student_id'] ?>"><?= e($student['student_number'].' — '.$student['first_name'].' '.$student['last_name']) ?></option><?php endforeach; ?></select></label>
                            <label>Semester<select name="semester_id" required><?php foreach($semesters as $term): ?><option value="<?= (int)$term['semester_id'] ?>"><?= e($term['academic_year'].' — '.$term['semester']) ?></option><?php endforeach; ?></select></label>
                            <label>Program<select name="program_id" required><?php foreach($programs as $program): ?><option value="<?= (int)$program['program_id'] ?>"><?= e($program['program_code'].' — '.$program['program_name']) ?></option><?php endforeach; ?></select></label>
                            <?= input('year_level','Year Level','1',true,'number') ?>
                        </div>
                        <button type="submit" class="btn_primary"><i class="fa-solid fa-floppy-disk"></i> Save Enrollment</button>
                    </form>
                </div>

                <div class="mgt_card">
                    <h2><i class="fa-solid fa-file-csv"></i>CSV Enrollment Import</h2>
                    <p>Maximum 512 KB and 2,000 rows. Required header: <code>student_number,semester,year_level,program_code</code>. Use <code>2026-2027|1st Semester</code> when a semester name is not unique.</p>
                    <form method="post" enctype="multipart/form-data" action="<?= e(url('/superadmin/management_action.php')) ?>">
                        <?= csrf_field() ?><input type="hidden" name="action" value="preview_enrollment_csv"><input type="hidden" name="section" value="academic_setup">
                        <label>CSV file<input type="file" name="enrollment_csv" accept=".csv,text/csv" required></label>
                        <button type="submit" class="btn_primary">Preview CSV</button>
                    </form>
                    <?php if($csvPreview): $validCount=0; ?>
                    <div class="table_wrapper"><table class="mgt_table"><thead><tr><th>Row</th><th>Student</th><th>Semester</th><th>Year</th><th>Program</th><th>Result</th></tr></thead><tbody>
                    <?php foreach($csvPreview['rows'] as $row): $valid=!$row['errors']; if($valid)$validCount++; ?><tr><td><?= (int)$row['row'] ?></td><td><?= e($row['student_number']) ?></td><td><?= e($row['semester']) ?></td><td><?= e($row['year_level']) ?></td><td><?= e($row['program_code']) ?></td><td><?= $valid?'Valid':e(implode(' ', $row['errors'])) ?></td></tr><?php endforeach; ?>
                    </tbody></table></div>
                    <p><?= (int)$validCount ?> valid row(s). Uploading only created this preview; nothing has been saved.</p>
                    <?php if($validCount): ?><form method="post" action="<?= e(url('/superadmin/management_action.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="confirm_enrollment_csv"><input type="hidden" name="section" value="academic_setup"><input type="hidden" name="preview_token" value="<?= e($csvPreview['token']) ?>"><button type="submit" class="btn_success">Confirm and Save Valid Rows</button></form><?php endif; ?>
                    <?php endif; ?>
                </div>

                <div class="mgt_card">
                    <h2><i class="fa-solid fa-clipboard-list"></i>Official Registration Roster</h2>
                    <?php if(!$rosterAvailable): ?>
                    <p class="auth_message">Roster storage is not installed. Review and apply <code>assets/database/migrations/009_official_student_roster.sql</code> before using this optional control. Registration continues with its existing email-domain and OTP checks while the table is absent.</p>
                    <?php else: ?>
                    <form method="post" action="<?= e(url('/superadmin/management_action.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="save_roster_student"><input type="hidden" name="section" value="academic_setup"><div class="formgrid"><?= input('student_number','Official Student Number') ?><?= input('email','Official Email','',true,'email') ?></div><button type="submit" class="btn_primary">Save Roster Entry</button></form>
                    <div class="table_wrapper"><table class="mgt_table"><thead><tr><th>Student Number</th><th>Email</th><th>Status</th><th>Action</th></tr></thead><tbody>
                    <?php foreach($roster as $entry): ?><tr><td><?= e($entry['student_number']) ?></td><td><?= e($entry['email']) ?></td><td><?= $entry['is_active']?'Active':'Inactive' ?></td><td><?= action_form('toggle_roster_student','academic_setup',['student_number'=>$entry['student_number']]) ?><button type="submit" class="<?= $entry['is_active']?'btn_danger':'btn_success' ?>"><?= $entry['is_active']?'Deactivate':'Activate' ?></button></form></td></tr><?php endforeach; ?>
                    <?php if(!$roster): ?><tr><td colspan="4">Roster is empty; registration behavior is unchanged.</td></tr><?php endif; ?>
                    </tbody></table></div>
                    <?php endif; ?>
                </div>

                <div class="mgt_card">
                    <h2><i class="fa-solid fa-list-check"></i>Recent Enrollments</h2>
                    <div class="table_wrapper"><table class="mgt_table"><thead><tr><th>Student</th><th>Name</th><th>Program</th><th>Semester</th><th>Status</th><th>Verified</th></tr></thead><tbody>
                    <?php foreach($enrollments as $entry): ?><tr><td><?= e($entry['student_number']) ?></td><td><?= e($entry['name']) ?></td><td><?= e($entry['program_code']) ?></td><td><?= e($entry['academic_year'].' — '.$entry['semester']) ?></td><td><?= e($entry['status']) ?></td><td><?= e($entry['verified_at']) ?></td></tr><?php endforeach; ?>
                    <?php if(!$enrollments): ?><tr><td colspan="6">No verified term enrollments found.</td></tr><?php endif; ?>
                    </tbody></table></div>
                </div>

                <?php else: ?>
                <!-- ===================== ACADEMIC SECTION ===================== -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(400px, 1fr)); gap: 22px;">

                    <div>
                        <div class="mgt_card">
                            <h2><i class="fa-solid fa-building-columns"></i>Add Department</h2>
                            <form method="post" action="<?= e(url('/superadmin/management_action.php')) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="save_department">
                                <input type="hidden" name="section" value="academic">
                                <div class="formgrid">
                                    <?= input('department_code', 'Code') ?>
                                    <?= input('department_name', 'Department Name') ?>
                                </div>
                                <button type="submit" class="btn_primary">
                                    <i class="fa-solid fa-plus"></i> Save Department
                                </button>
                            </form>
                        </div>

                        <div class="mgt_card">
                            <h2><i class="fa-solid fa-list"></i>Departments</h2>
                            <div class="table_wrapper">
                                <table class="mgt_table">
                                    <thead>
                                        <tr>
                                            <th>Code</th>
                                            <th>Department Name</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach($departments as $d): ?>
                                        <tr>
                                            <td><?= e($d['department_code']) ?></td>
                                            <td><?= e($d['department_name']) ?></td>
                                            <td>
                                                <?= action_form('delete_department', 'academic', ['department_id' => $d['department_id']]) ?>
                                                <button type="submit" class="btn_danger">
                                                    <i class="fa-solid fa-trash"></i> Delete
                                                </button>
                                                </form>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                        <?php if(empty($departments)): ?>
                                        <tr>
                                            <td colspan="3">
                                                <div class="empty_state">
                                                    <i class="fa-solid fa-building-columns"></i>
                                                    <p>No departments found.</p>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div>
                        <div class="mgt_card">
                            <h2><i class="fa-solid fa-graduation-cap"></i>Add Program</h2>
                            <form method="post" action="<?= e(url('/superadmin/management_action.php')) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="save_program">
                                <input type="hidden" name="section" value="academic">
                                <div class="formgrid">
                                    <?= input('program_code', 'Code') ?>
                                    <?= input('program_name', 'Program Name') ?>
                                    <label>Department
                                        <select name="department_id" required>
                                            <?php foreach($departments as $d): ?>
                                            <option value="<?= $d['department_id'] ?>"><?= e($d['department_code']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                </div>
                                <button type="submit" class="btn_primary">
                                    <i class="fa-solid fa-plus"></i> Save Program
                                </button>
                            </form>
                        </div>

                        <div class="mgt_card">
                            <h2><i class="fa-solid fa-list"></i>Programs</h2>
                            <div class="table_wrapper">
                                <table class="mgt_table">
                                    <thead>
                                        <tr>
                                            <th>Code</th>
                                            <th>Program Name</th>
                                            <th>Department</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach($programs as $p): ?>
                                        <tr>
                                            <td><?= e($p['program_code']) ?></td>
                                            <td><?= e($p['program_name']) ?></td>
                                            <td><?= e($p['department_code']) ?></td>
                                            <td>
                                                <?= action_form('delete_program', 'academic', ['program_id' => $p['program_id']]) ?>
                                                <button type="submit" class="btn_danger">
                                                    <i class="fa-solid fa-trash"></i> Delete
                                                </button>
                                                </form>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                        <?php if(empty($programs)): ?>
                                        <tr>
                                            <td colspan="4">
                                                <div class="empty_state">
                                                    <i class="fa-solid fa-graduation-cap"></i>
                                                    <p>No programs found.</p>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                </div>
                <?php endif; ?>

            </main>
        </div>
    </div>

    <script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/admin_password.js')) ?>?v=<?= filemtime(dirname(__DIR__) . '/assets/js/admin_password.js') ?>"></script>
    <script src="<?= e(url('/assets/js/admin_reset_password.js')) ?>?v=<?= filemtime(dirname(__DIR__) . '/assets/js/admin_reset_password.js') ?>"></script>
    <script src="<?= e(url('/assets/js/admin_dropdown.js')) ?>"></script>
    <script>
        // management.php does not use petitionManagementButton/Menu dropdowns,
        // so we override admin_dropdown.js safely after it loads.
        document.addEventListener('DOMContentLoaded', function() {
            const pmBtn = document.getElementById('petitionManagementButton');
            const pmMenu = document.getElementById('petitionManagementMenu');
            if (!pmBtn || !pmMenu) return; // elements absent on this page — no-op
        });

        document.addEventListener('DOMContentLoaded', function() {
            const employeeSearch = document.getElementById('employeeSearch');
            const employeeRows = Array.from(document.querySelectorAll('.employee_account_row'));
            const employeeSearchEmpty = document.getElementById('employeeSearchEmpty');

            if (!employeeSearch || employeeRows.length === 0) return;

            const normalizeSearchText = (value) => value.trim().toLocaleLowerCase().replace(/\s+/g, ' ');
            employeeSearch.addEventListener('input', function() {
                const query = normalizeSearchText(employeeSearch.value);
                let matchCount = 0;

                employeeRows.forEach(function(row) {
                    const matches = normalizeSearchText(row.dataset.search || '').includes(query);
                    row.hidden = !matches;
                    if (matches) matchCount += 1;
                });

                if (employeeSearchEmpty) employeeSearchEmpty.hidden = matchCount !== 0;
            });
        });
    </script>

</body>
</html>
