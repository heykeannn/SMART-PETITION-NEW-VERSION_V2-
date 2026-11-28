<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="<?= e(url('/assets/icons/evsu_logo.png')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="<?= e(url('/assets/css/student_dashboard.css')) ?>?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/css/student_dashboard.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
    <title><?= $editing ? 'Settings' : 'My Profile' ?> - EVSU Petition Portal</title>
<meta name="app-base" content="<?= e(base_path()) ?>"><link rel="stylesheet" href="<?= e(url("/assets/css/auth.css")) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/student_layout.css')) ?>?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/css/student_layout.css') ?>">
<link rel="stylesheet" href="<?= e(url('/assets/css/student_settings.css')) ?>">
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
                    <button onclick="applyPetition()">Apply for Petition</button>
                    <button onclick="myPetition()">My Petition</button>
                    <button onclick="paymentAssessment()">Payment Assessment</button>
                </nav>
            </aside>
            <main class="content">
                <section class="settings_card" aria-labelledby="settings_title">
                    <h1 id="settings_title"><?= $editing ? 'Account Settings' : 'My Profile' ?></h1>
                    <p class="settings_hint"><?= $editing ? 'Keep your personal details and current year level up to date. Student ID, email and program are managed by the university.' : 'Your current personal and academic information.' ?></p>
                    <?php messages($error); ?>
                    <?php if ($editing): ?><form method="post" action="<?= e(url('/student/student_settings.php')) ?>"><?= csrf_field() ?><?php endif; ?>
                    <div class="settings_grid">
                        <?php if ($editing && isset($curriculumNotice) && $curriculumNotice !== ''): ?><p class="settings_notice settings_wide"><?= e($curriculumNotice) ?></p><?php endif; ?>
                        <?php foreach (['student_number'=>'Student ID', 'email'=>'Registered Email', 'program_name'=>'Academic Program'] as $key=>$label): ?>
                        <div class="settings_field <?= $key === 'program_name' ? 'settings_wide' : '' ?>">
                            <label for="<?= e($key) ?>"><?= e($label) ?></label>
                            <input id="<?= e($key) ?>" value="<?= e($key === 'email' ? $user['email'] : $accountProfile[$key]) ?>" readonly>
                        </div>
                        <?php endforeach; ?>
                        <?php foreach (['first_name'=>'First Name', 'middle_name'=>'Middle Name', 'last_name'=>'Last Name'] as $key=>$label): ?>
                        <div class="settings_field">
                            <label for="<?= e($key) ?>"><?= e($label) ?><?= $key === 'middle_name' ? ' (optional)' : '' ?></label>
                            <input id="<?= e($key) ?>" name="<?= e($key) ?>" value="<?= e($values[$key] ?? '') ?>" maxlength="100"
                                autocomplete="<?= ['first_name'=>'given-name','middle_name'=>'additional-name','last_name'=>'family-name'][$key] ?>"
                                <?= !$editing ? 'readonly' : ($key !== 'middle_name' ? 'required' : (!$hasMiddle ? 'disabled' : '')) ?>>
                            <?php if ($editing && $key === 'middle_name' && !$hasMiddle): ?><small>Middle name editing is awaiting administrator setup.</small><?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                        <div class="settings_field settings_wide">
                            <label for="curriculum_id">Applicable Curriculum</label>
                            <?php if ($editing): ?>
                            <select id="curriculum_id" name="curriculum_id">
                                <option value="">Select curriculum</option>
                                <?php foreach ($curriculums as $c): ?>
                                    <option value="<?= (int)$c['curriculum_id'] ?>" <?= (string)($values['curriculum_id'] ?? '') === (string)$c['curriculum_id'] ? 'selected' : '' ?>><?= e($c['curriculum_name']) ?> <?= e($c['effective_academic_year'] ?? '') ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php else: ?><input id="curriculum_id" value="<?= e($academicProfile['curriculum_name'] ?? 'Not set') ?>" readonly><?php endif; ?>
                        </div>
                        <div class="settings_field">
                            <label for="target_year_level">Target Petition Year Level</label>
                            <?php if ($editing): ?>
                            <select id="target_year_level" name="target_year_level">
                                <option value="">Select</option>
                                <?php foreach ([1=>'First Year',2=>'Second Year',3=>'Third Year'] as $y=>$l): ?>
                                    <option value="<?= $y ?>" <?= (string)($values['target_year_level'] ?? '') === (string)$y ? 'selected' : '' ?>><?= e($l) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php else: ?><input id="target_year_level" value="<?= e($values['target_year_level'] ?? 'Not set') ?>" readonly><?php endif; ?>
                        </div>
                        <div class="settings_field">
                            <label for="target_semester">Target Petition Semester</label>
                            <?php if ($editing): ?>
                            <select id="target_semester" name="target_semester">
                                <option value="">Select</option>
                                <?php foreach (['1st Semester','2nd Semester'] as $s): ?>
                                    <option value="<?= e($s) ?>" <?= ($values['target_semester'] ?? '') === $s ? 'selected' : '' ?>><?= e($s) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php else: ?><input id="target_semester" value="<?= e($values['target_semester'] ?? 'Not set') ?>" readonly><?php endif; ?>
                        </div>
                        <div class="settings_field">
                            <label for="year_level">Year Level</label>
                            <?php if ($editing): ?>
                            <select id="year_level" name="year_level" required>
                                <option value="">Select year level</option>
                                <?php foreach ([1=>'1st Year',2=>'2nd Year',3=>'3rd Year',4=>'4th Year'] as $year=>$label): ?>
                                <option value="<?= $year ?>" <?= (string)$values['year_level'] === (string)$year ? 'selected' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php else: ?><input id="year_level" value="Year <?= (int)$values['year_level'] ?>" readonly><?php endif; ?>
                        </div>
                    </div>
                    <?php if ($editing && is_array($preview)): ?>
                    <h3>Subject Preview</h3>
                    <?php if (!$preview): ?><p>No subjects found for the selected curriculum target.</p><?php else: ?>
                    <table border="1" cellpadding="6">
                        <thead><tr><th>Code</th><th>Title</th><th>Year</th><th>Semester</th><th>Prerequisites</th></tr></thead>
                        <tbody>
                        <?php foreach ($preview as $s): ?>
                            <?php $pr=subject_prerequisite_display((int)$selectedCurriculumId, (int)$s['curriculum_subject_id']); ?>
                            <tr>
                                <td><?= e($s['subject_code']) ?></td>
                                <td><?= e($s['subject_name']) ?></td>
                                <td><?= (int)$s['curriculum_year_level'] ?></td>
                                <td><?= e($s['curriculum_semester']) ?></td>
                                <td><?= e($pr['label'] ?? prerequisite_verification_label($pr['status'])) ?><?= $pr['items'] ? ': '.e(implode(', ', array_map(fn($r)=>$r['subject_code'], $pr['items']))) : '' ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                    <?php endif; ?>
                    <?php if ($editing): ?>
                    <p class="settings_hint">Changing your year level does not change existing petitions or verified enrollment. Subject availability still depends on your program, verified term enrollment and the petition window.</p>
                    <div class="settings_actions"><button class="settings_primary" type="submit">Save Changes</button><a href="<?= e(url('/student/student_dashboard.php')) ?>">Cancel</a></div>
                    </form>
                    <?php else: ?>
                    <div class="settings_actions"><a class="settings_primary" href="<?= e(url('/student/student_settings.php')) ?>">Edit Settings</a><a href="<?= e(url('/student/student_dashboard.php')) ?>">Back to Dashboard</a></div>
                    <?php endif; ?>
                </section>
            </main>
        </div>
    </div>
    <script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
    <script src="<?= e(url('/assets/js/student_dropdown.js')) ?>"></script>
</body>
</html>

