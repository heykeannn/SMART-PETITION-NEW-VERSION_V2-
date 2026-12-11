<?php
require_once dirname(__DIR__).'/app/bootstrap.php';
$pageRole='campus_director';
require dirname(__DIR__).'/app/page.php';
require_once dirname(__DIR__).'/app/employee_profile.php';
require_once dirname(__DIR__).'/app/campus_scope.php';
$error='';
if(($_SERVER['REQUEST_METHOD'] ?? '')==='POST'){
    try{
        if(post('action')==='save_personal'){
            update_employee_personal_profile($_POST);
            flash('Personal information saved.');
        }else throw new DomainException('Invalid profile action.');
        redirect('/campusdirector/my_profile.php');
    }catch(DomainException $e){$error=$e->getMessage();}
    catch(Throwable $e){error_log('Employee profile action failed: '.get_class($e));$error='Unable to save your profile request. Please try again.';}
}
$directorScope=campus_director_scope();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="app-base" content="<?= e(base_path()) ?>">
    <title>My Profile | Campus Director</title>
    <link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/campusdirector_dashboard.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/auth.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/employee_layout.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/employee_theme.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/student_settings.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/employee_profile.css')) ?>">
    <script defer src="<?= e(url('/assets/js/employee_sidebar_icons.js')) ?>"></script>
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/action_buttons.css')) ?>">
</head>
<body>
<div class="main">
    <div class="main2"><header>
        <div class="brand"><img src="<?= e(url('/assets/icons/evsu_logo.png')) ?>" alt="evsulogo"><p>Smart Petitioned Subject Management System</p></div>
        <div class="student_profile" id="profileButton">
            <div class="student_container"><p><?= e($displayName) ?></p><span class="dropdown_arrow">⌄</span></div>
            <div class="profile_dropdown" id="profileDropdown">
                <div class="profile_info"><p><?= e($user['email']) ?></p><span><?= e($profileLabel) ?></span></div>
                <div class="profile_divider"></div>
                <?php require dirname(__DIR__).'/app/campus_director_profile_link.php'; ?>
                <form class="logout_form" method="post" action="<?= e(url('/logout.php')) ?>"><?= csrf_field() ?><button class="logout_button" type="submit">Logout</button></form>
            </div>
        </div>
    </header></div>
    <div class="main_content">
        <aside class="sidebar"><div class="sidebar_header"><h3>CAMPUS DIRECTOR</h3></div><nav class="sidebar_nav"><a class="dashboard" href="<?= e(url('/campusdirector/campusdirector_dashboard.php')) ?>">Dashboard</a></nav></aside>
        <main class="content employee_profile_page">
            <section class="settings_card" aria-labelledby="profileTitle">
                <div class="employee_profile_intro"><img src="<?= e(url('/assets/icons/student.png')) ?>" alt="Default profile picture" width="72" height="72"><div><h1 id="profileTitle">My Profile</h1><p>Campus Director</p></div></div>
                <?php messages($error); ?>
                <form method="post" id="personalProfileForm">
                    <?= csrf_field() ?><input type="hidden" name="action" value="save_personal">
                    <div class="settings_grid">
                        <?php foreach(['first_name'=>'First name','last_name'=>'Last name'] as $field=>$label): ?>
                        <div class="settings_field"><label for="<?= $field ?>"><?= $label ?></label><input id="<?= $field ?>" name="<?= $field ?>" maxlength="100" required autocomplete="<?= $field==='first_name' ? 'given-name' : 'family-name' ?>" value="<?= e($accountProfile[$field]) ?>"></div>
                        <?php endforeach; ?>
                        <?php foreach(['email'=>['Email',$user['email']],'username'=>['Username',$user['username']],'employee_number'=>['Employee number',$accountProfile['employee_number']],'role'=>['Assigned role','Campus Director'],'campus'=>['Assigned campus',$directorScope['name'] ?? 'Not configured'],'status'=>['Account status',$user['is_active'] ? 'Active' : 'Inactive']] as $field=>[$label,$value]): ?>
                        <div class="settings_field"><label for="<?= $field ?>"><?= $label ?></label><input id="<?= $field ?>" value="<?= e((string)$value) ?>" readonly></div>
                        <?php endforeach; ?>
                    </div>
                    <p class="settings_hint">Names can be updated here. Account identifiers, role and campus authorization are managed by Super Admin.</p>
                    <div class="settings_actions"><button class="settings_primary" type="submit">Save personal information</button><a href="<?= e(url('/campusdirector/campusdirector_dashboard.php')) ?>">Back to Dashboard</a></div>
                </form>
            </section>
        </main>
    </div>
</div>
<script src="<?= e(url('/assets/js/student_dropdown.js')) ?>"></script>
</body>
</html>
