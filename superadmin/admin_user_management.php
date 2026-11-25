<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
// Legacy route: keep old links working while using the database-backed manager.
redirect('/superadmin/management.php?section=users');
$pageRole = 'superadmin';
require dirname(__DIR__) . '/app/page.php';
$departments = query('SELECT department_id, department_code, department_name FROM departments ORDER BY department_code')->fetchAll();
$users = query("SELECT u.user_id, u.email, u.username, u.role, e.employee_number,
                       e.first_name, e.last_name, d.department_code
                FROM users u
                JOIN employees e ON e.user_id = u.user_id
                LEFT JOIN departments d ON d.department_id = e.department_id
                WHERE u.role <> 'student'
                ORDER BY e.last_name, e.first_name")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="<?= e(url('/assets/icons/evsu_logo.png')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="<?= e(url('/assets/css/admin_usermanagement.css')) ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
    <title>Super Admin User Management - EVSU Petition Portal</title>
<meta name="app-base" content="<?= e(base_path()) ?>"><link rel="stylesheet" href="<?= e(url("/assets/css/auth.css")) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/admin_password.css')) ?>">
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
                                <button type="button" id="markAllRead">
                                    Mark all as read
                                </button>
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
                    <button type="button" onclick="adminDashboard()">Dashboard</button>
                    <button type="button" onclick="adminPmanagement()">Petition Management</button>
                    <button type="button" class="dashboard">User Management</button>
                    <button type="button" onclick="adminWorkflow()">Workflow Monitoring</button>
                    <button type="button" onclick="adminReports()">Reports & Analytics</button>
                    <button type="button" onclick="adminLogs()">System Logs</button>
                    <button type="button" onclick="adminSettings()">Settings</button>
                </nav>
            </aside>
            <main class="content">
                <div class="admin_welcome">
                    <h3>User Management</h3>
                    <p>
                        Manage students, faculty, employees, and system administrators.
                    </p>
                </div>
                <?php messages(); ?>
                <div class="petition_toolbar">
                    <div class="petition_search">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <input type="text" placeholder="Search User...">
                    </div>
                    <div class="user_actions">
                        <button type="button" class="add_user_button">
                            <i class="fa-solid fa-user-plus"></i> Add Employee</button>
                        <button type="button" class="refresh_button">
                            <i class="fa-solid fa-rotate-right"></i> Refresh</button>
                    </div>
                </div>
                <div class="petition_table_container">
                    <table class="petition_table">
                        <thead>
                            <tr>
                                <th>Employee No.</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Role</th>
                                <th>Department</th>
                            </tr>
                        </thead>
                        <tbody id="userTableBody">
                            <?php foreach ($users as $row): ?>
                            <tr>
                                <td><?= e($row['employee_number']) ?></td>
                                <td><?= e($row['first_name'] . ' ' . $row['last_name']) ?></td>
                                <td><?= e($row['email']) ?></td>
                                <td><?= e(ucwords(str_replace('_', ' ', $row['role']))) ?></td>
                                <td><?= e($row['department_code'] ?? '—') ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <div class="no_petitions" id="noUsers">
                        <i class="fa-solid fa-users"></i>
                        <h4>No users found</h4>
                        <p>There are currently no users available.</p>
                    </div>
                </div>
            </main>
            <div class="employee_modal" id="employeeModal">
                <div class="employee_modal_content">
                    <div class="employee_modal_header">
                        <h3>Add Employee</h3>
                        <button type="button" class="employee_modal_close" id="closeEmployeeModal"><i class="fa-solid fa-xmark"></i></button>
                    </div>
                    <form method="post" action="<?= e(url('/superadmin/management_action.php')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="save_user">
                        <input type="hidden" name="section" value="users">
                    <div class="employee_modal_body">
                        <div class="employee_form_row">
                            <div class="employee_form_group">
                                <label for="employeeId">Employee ID</label>
                                <input type="text" id="employeeId" name="employee_number" placeholder="e.g. EMP-002" required>
                            </div>
                            <div class="employee_form_group">
                                <label for="employeeRole">Role</label>
                                <select id="employeeRole" name="role" required>
                                    <option value="department_head">Department Head</option>
                                    <option value="superadmin">Super Admin</option>
                                    <option value="accounting">Accounting</option>
                                    <option value="campus_director">Campus Director</option>
                                    <option value="vpaa">VPAA</option>
                                    <option value="university_president">University President</option>
                                </select>
                            </div>
                        </div>
                        <div class="employee_form_row">
                            <div class="employee_form_group">
                                <label for="employeeFirstName">First Name</label>
                                <input type="text" id="employeeFirstName" name="first_name" placeholder="e.g. Kiryll Dave" required>
                            </div>
                            <div class="employee_form_group">
                                <label for="employeeLastName">Last Name</label>
                                <input type="text" id="employeeLastName" name="last_name" placeholder="e.g. Bangcoyo" required>
                            </div>
                        </div>
                        <div class="employee_form_group">
                            <label for="employeeEmail">EVSU Email</label>
                            <input type="email" id="employeeEmail" name="email" placeholder="e.g. kirylldavebangcoyo@evsu.edu.ph" required>
                        </div>
                        <div class="employee_form_group">
                            <label for="employeeDepartment">Department</label>
                            <select id="employeeDepartment" name="department_id">
                                <option value="">None</option>
                                <?php foreach ($departments as $department): ?>
                                <option value="<?= e($department['department_id']) ?>"><?= e($department['department_code'] . ' — ' . $department['department_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="employee_form_group">
                            <label for="employeeUsername">Username</label>
                            <input type="text" id="employeeUsername" name="username" placeholder="Enter username" required>
                        </div>
                        <div class="employee_form_row">
                            <div class="employee_form_group">
                                <label for="employeePassword">Password</label>
                                <div class="employee_password_field">
                                    <input type="password" id="employeePassword" name="password" placeholder="Enter password" autocomplete="new-password" required>
                                    <button type="button" class="employee_password_toggle" data-password-target="employeePassword" aria-label="Show password" aria-pressed="false">
                                        <img src="<?= e(url('/assets/icons/showpass.png')) ?>" alt="" aria-hidden="true">
                                    </button>
                                </div>
                            </div>
                            <div class="employee_form_group">
                                <label for="employeeConfirmPassword">Confirm Password</label>
                                <div class="employee_password_field">
                                    <input type="password" id="employeeConfirmPassword" placeholder="Confirm password" autocomplete="new-password" required>
                                    <button type="button" class="employee_password_toggle" data-password-target="employeeConfirmPassword" aria-label="Show password" aria-pressed="false">
                                        <img src="<?= e(url('/assets/icons/showpass.png')) ?>" alt="" aria-hidden="true">
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="employee_modal_footer">
                        <button type="button" class="employee_cancel_button" id="cancelEmployeeModal">Cancel</button>
                        <button type="submit" class="employee_save_button" id="saveEmployee">
                            <i class="fa-solid fa-user-plus"></i>Add Employee</button>
                    </div>
                    </form>
                </div>
            </div> 
        </div>
    </div>

    <script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/admin_password.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/admin_dropdown.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/admin_user.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/refresh.js')) ?>"></script>

</body>
</html>
