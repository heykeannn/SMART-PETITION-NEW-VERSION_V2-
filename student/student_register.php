<?php require dirname(__DIR__) . '/app/register_student.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/studentlogin.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/auth.css')) ?>">
    <title>Complete Registration | Student Petition Portal</title>
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/action_buttons.css')) ?>">
</head>
<body>
<div class="main">
    <div class="login_card">
        <img src="<?= e(url('/assets/icons/evsu_logo.png')) ?>" alt="EVSU logo">
        <h2>Student Petition Portal</h2>
        <h4>Eastern Visayas State University</h4>
        <div class="userinput">
            <?php messages($error); ?>
            <h2>Complete Registration</h2>
            <p class="auth_hint">Email verified. Complete your student profile to finish signing up.</p>
            <form method="post">
                <?= csrf_field() ?>
                <label class="sr_only" for="first_name">First Name</label>
                <input id="first_name" name="first_name" placeholder="First Name" autocomplete="given-name" maxlength="100" value="<?= e($firstNameValue) ?>" required>
                <label class="sr_only" for="last_name">Last Name</label>
                <input id="last_name" name="last_name" placeholder="Last Name" autocomplete="family-name" maxlength="100" value="<?= e($lastNameValue) ?>" required>
                <?php if ($nameSuggestion): ?><p class="auth_hint">Your name was automatically filled from your verified EVSU email. Please review and correct it if necessary.</p><?php endif; ?>
                <label class="sr_only" for="program_id">Program</label>
                <?php
                $programGroups = [];
                foreach ($programs as $program) {
                    $category = trim((string) ($program['category'] ?? '')) ?: 'Other Programs';
                    $programGroups[$category][] = $program;
                }
                ?>
                <select id="program_id" name="program_id" required>
                    <option value="">Select your program</option>
                    <?php foreach ($programGroups as $category => $group): ?>
                        <optgroup label="<?= e($category) ?>">
                            <?php foreach ($group as $program): ?>
                                <option value="<?= (int) $program['program_id'] ?>" <?= post('program_id') === (string) $program['program_id'] ? 'selected' : '' ?>><?= e($program['program_name']) ?> (<?= e($program['program_code']) ?>)</option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
                <label class="sr_only" for="year_level">Current Year Level</label>
                <input type="number" id="year_level" name="year_level" placeholder="Current Year Level" min="1" max="32767" step="1" value="<?= e(post('year_level')) ?>" required>
                <div class="clicker">
                    <button type="submit" name="action" value="register">Complete Registration</button>
                </div>
            </form>
        </div>
    </div>
    <div class="backpage"><a href="<?= e(url('/index.php')) ?>">← Back to Homepage</a></div>
</div>
</body>
</html>
