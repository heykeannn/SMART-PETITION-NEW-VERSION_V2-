<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$pageRole = 'faculty'; require dirname(__DIR__) . '/app/page.php';
?>
<!doctype html>
<html lang="en">
<head><link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="app-base" content="<?= e(base_path()) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/auth.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/skeleton_loading.css')) ?>">
    <script src="<?= e(asset_url('/assets/js/skeleton_loading.js')) ?>"></script>
    <title>Faculty Dashboard</title>
    <link rel="stylesheet" href="<?= e(url('/assets/css/employee_theme.css')) ?>">
    <script defer src="<?= e(url('/assets/js/employee_sidebar_icons.js')) ?>"></script>
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/action_buttons.css')) ?>">
</head>
<body>
    <main style="max-width:760px;margin:60px auto;padding:28px;background:#fff;border-radius:12px;font-family:Arial,sans-serif">
        <div class="skeleton_scope skeleton_faculty" data-skeleton="faculty">
            <div class="skeleton_overlay" aria-hidden="true">
                <span class="skel_line skel_w220 skel_h34"></span>
                <span class="skel_line skel_w300 skel_h16"></span>
                <span class="skel_line skel_w_full skel_h14"></span>
                <span class="skel_line skel_p90 skel_h14"></span>
                <span class="skel_line skel_w120 skel_h40 skel_round"></span>
            </div>
            <div class="skeleton_content" data-skeleton-content>
                <h1>Faculty Dashboard</h1>
                <p>Welcome, <?= e($displayName) ?>.</p>
                <p>Your instructor profile is active. Petition assignments and teaching load will appear here as those workflow modules are enabled.</p>
                <form method="post" action="<?= e(url('/logout.php')) ?>"><?= csrf_field() ?><button type="submit">Logout</button></form>
            </div>
        </div>
    </main>
</body>
</html>
