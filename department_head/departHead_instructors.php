<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'department_head';
require dirname(__DIR__) . '/app/page.php';
require_once dirname(__DIR__) . '/app/department_instructors.php';
try {
    $instructors = department_instructors();
} catch (DomainException $error) {
    http_response_code(403); exit(e($error->getMessage()));
}
$departmentName = query('SELECT department_name FROM departments WHERE department_id=?', [instructor_department()])->fetchColumn();
$form = $_SESSION['instructor_form'] ?? [];
unset($_SESSION['instructor_form']);
$openForm = (bool)$form;
if (isset($_GET['edit'])) {
    $editId = filter_var($_GET['edit'], FILTER_VALIDATE_INT);
    $record = null;
    foreach ($instructors as $instructor) if ($editId && (int)$instructor['id'] === $editId) $record = $instructor;
    if (!$record) { http_response_code(404); exit('Instructor not found in your department.'); }
    $form = $record + ['employee_id'=>$record['id'], 'academic_rank'=>$record['rank'], 'current_load'=>$record['load_count']];
    $openForm = true;
}
$editing = !empty($form['employee_id']);
$field = static fn(string $key): string => e((string)($form[$key] ?? ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="<?= e(url('/assets/css/department_instructors.css')) ?>">
    <link rel="shortcut icon" href="<?= e(url('/assets/icons/evsu_logo.png')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
    <title>Department Head | Instructors</title>
<meta name="app-base" content="<?= e(base_path()) ?>"><link rel="stylesheet" href="<?= e(url("/assets/css/auth.css")) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/employee_layout.css')) ?>">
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
                    <button onclick="departDashboard()">Dashboard</button>
                    <button onclick="departGroups()">Petition Groups</button>
                    <button class="dashboard">Instructors</button>
                    <button onclick="departSubjects()">Subjects</button>
                    <button onclick="departStudents()">Students</button>
                    <button onclick="departReports()">Reports</button>
                </nav>
            </aside>
            <main class="content">
                <?php messages(); ?>
                <div class="instructor_header_container">
                    <div class="studentwelcome">
                        <h3>Instructor Management</h3>
                        <p>Manage instructor accounts, ranks and external loads for your department. Hourly rates are set by Accounting.</p>
                    </div>
                    <?php if ($editing): ?>
                    <a class="btn_add_instructor" href="<?= e(url('/department_head/departHead_instructors.php')) ?>">Add Instructor</a>
                    <?php else: ?>
                    <button class="btn_add_instructor" id="openAddModal">
                        <i class="fa-solid fa-plus"></i> Add Instructor
                    </button>
                    <?php endif; ?>
                </div>
                <div class="students_table_card">
                    <div class="table_responsive">
                        <table class="students_table">
                            <thead>
                                <tr>
                                    <th>Instructor</th>
                                    <th>Rank</th>
                                    <th>Department</th>
                                    <th>Rate / hr</th>
                                    <th>External Load</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($instructors)): ?>
                                    <?php foreach ($instructors as $row): ?>
                                        <tr>
                                            <td class="instructor_name_bold"><?php echo htmlspecialchars($row['name']); ?></td>
                                            <td class="text_muted"><?php echo htmlspecialchars($row['rank']); ?></td>
                                            <td class="text_muted"><?php echo htmlspecialchars($row['department']); ?></td>
                                            <td class="text_muted"><?= $row['rate'] === null ? 'Not Set' : '₱'.number_format((float)$row['rate'], 2) ?></td>
                                            <td class="text_muted"><?php echo htmlspecialchars($row['load_count']); ?></td>
                                            <td>
                                                <a href="<?= e(url('/department_head/departHead_instructors.php?edit=' . (int)$row['id'])) ?>" class="action_btn edit_btn">
                                                    <i class="fa-solid fa-pen"></i> Edit
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" class="table_empty_state">
                                            <i class="fa-solid fa-user-tie"></i>
                                            <p>No instructor records found.</p>
                                            <span>Click "+ Add Instructor" to create a new entry.</span>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="table_footer">
                        <p>Showing <?php echo !empty($instructors) ? count($instructors) : 0; ?> instructor(s)</p>
                        <div class="pagination">
                            <button class="page_btn" disabled><i class="fa-solid fa-chevron-left"></i></button>
                            <span class="page_number">1 / 1</span>
                            <button class="page_btn" disabled><i class="fa-solid fa-chevron-right"></i></button>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>
    <div class="modal_overlay<?= $openForm ? ' show' : '' ?>" id="addInstructorModal">
        <div class="modal_container">
            <div class="modal_header">
                <h3><i class="fa-solid fa-user-plus"></i> <?= $editing ? 'Edit Instructor' : 'Add New Instructor' ?></h3>
                <button type="button" class="modal_close" id="closeAddModal">&times;</button>
            </div>
            <form action="<?= e(url('/department_head/add_instructor_process.php')) ?>" method="POST" id="addInstructorForm">
<?= csrf_field() ?>
                <input type="hidden" name="employee_id" value="<?= $field('employee_id') ?>">
                <div class="modal_body">
                    <!-- Row 1: Employee Number + External Load -->
                    <div class="form_row">
                        <div class="form_group">
                            <label for="employee_number">Employee Number</label>
                            <input type="text" id="employee_number" name="employee_number" maxlength="30" value="<?= $field('employee_number') ?>" required>
                        </div>
                        <div class="form_group">
                            <label for="current_load">External Load</label>
                            <input type="number" id="current_load" name="current_load" placeholder="0" min="0" max="2147483647" step="1" value="<?= e((string)($form['current_load'] ?? '0')) ?>" required>
                        </div>
                    </div>
                    <div class="form_row">
                        <div class="form_group"><label for="first_name">First Name</label><input type="text" id="first_name" name="first_name" maxlength="100" value="<?= $field('first_name') ?>" required></div>
                        <div class="form_group"><label for="last_name">Last Name</label><input type="text" id="last_name" name="last_name" maxlength="100" value="<?= $field('last_name') ?>" required></div>
                    </div>
                    <div class="form_row">
                        <div class="form_group"><label for="email">Email</label><input type="email" id="email" name="email" maxlength="254" value="<?= $field('email') ?>" required></div>
                        <div class="form_group"><label for="username">Username</label><input type="text" id="username" name="username" maxlength="100" autocomplete="off" value="<?= $field('username') ?>" required></div>
                    </div>
                    <div class="form_row">
                        <div class="form_group">
                            <label for="academic_rank">Academic Rank</label>
                            <input type="text" id="academic_rank" name="academic_rank" maxlength="100" value="<?= $field('academic_rank') ?>" list="academic_ranks" required>
                            <datalist id="academic_ranks"><option value="Instructor I"><option value="Instructor II"><option value="Instructor III"><option value="Assistant Professor I"><option value="Assistant Professor II"><option value="Associate Professor I"><option value="Professor I"><option value="Professor II"></datalist>
                        </div>
                        <div class="form_group">
                            <label for="department">Department</label>
                            <input type="text" id="department" value="<?= e((string)$departmentName) ?>" readonly>
                            <small>Instructors are saved to your assigned department.</small>
                        </div>
                    </div>
                </div>
                <div class="modal_footer">
                    <button type="button" class="btn_cancel" id="cancelAddModal">Cancel</button>
                    <button type="submit" class="btn_submit"><i class="fa-solid fa-check"></i> Save Instructor</button>
                </div>
            </form>
        </div>
    </div>
    
    <script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/student_dropdown.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/instructor_modal.js')) ?>"></script>
    
</body>
</html>
