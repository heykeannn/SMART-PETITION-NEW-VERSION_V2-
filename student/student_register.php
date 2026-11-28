<?php require dirname(__DIR__) . '/app/register_student.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="<?= e(url('/assets/icons/evsu_logo.png')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="<?= e(url('/assets/css/studentlogin.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/auth.css')) ?>">
    <title>Complete Registration | Student Petition Portal</title>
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
                <input id="first_name" name="first_name" placeholder="First Name" autocomplete="given-name" maxlength="100" value="<?= e(post('first_name')) ?>" required>
                <label class="sr_only" for="last_name">Last Name</label>
                <input id="last_name" name="last_name" placeholder="Last Name" autocomplete="family-name" maxlength="100" value="<?= e(post('last_name')) ?>" required>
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
                <label class="sr_only" for="curriculum_id">Applicable Curriculum</label>
                <select id="curriculum_id" name="curriculum_id">
                    <option value="">Select curriculum (after program)</option>
                    <?php foreach ($curriculums as $c): ?>
                        <option value="<?= (int)$c['curriculum_id'] ?>" <?= post('curriculum_id') === (string)$c['curriculum_id'] ? 'selected' : '' ?>><?= e($c['curriculum_name']) ?> <?= e($c['effective_academic_year'] ?? '') ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (post('program_id') !== '' && !$curriculums): ?><p class="auth_hint">No applicable curriculum has been configured for the selected program. You may finish registration, but new petition subject selection will remain unavailable until an academic profile can be configured.</p><?php endif; ?>
                <label class="sr_only" for="year_level">Current Year Level</label>
                <input type="number" id="year_level" name="year_level" placeholder="Current Year Level" min="1" max="32767" step="1" value="<?= e(post('year_level')) ?>" required>
                <label class="sr_only" for="target_year_level">Target Petition Year Level</label>
                <select id="target_year_level" name="target_year_level">
                    <option value="">Target petition year level</option>
                    <?php foreach ([1=>'First Year',2=>'Second Year',3=>'Third Year'] as $y=>$l): ?>
                        <option value="<?= $y ?>" <?= post('target_year_level') === (string)$y ? 'selected' : '' ?>><?= e($l) ?></option>
                    <?php endforeach; ?>
                </select>
                <label class="sr_only" for="target_semester">Target Petition Semester</label>
                <select id="target_semester" name="target_semester">
                    <option value="">Target petition semester</option>
                    <?php foreach (['1st Semester','2nd Semester'] as $s): ?>
                        <option value="<?= e($s) ?>" <?= post('target_semester') === $s ? 'selected' : '' ?>><?= e($s) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="clicker">
                    <button type="submit" name="action" value="preview">Preview Subjects</button>
                    <button type="submit" name="action" value="register">Complete Registration</button>
                </div>
                <?php if (is_array($preview)): ?>
                    <h3>Subject Preview</h3>
                    <?php if (!$preview): ?><p>No subjects found for the selected curriculum target.</p><?php else: ?>
                    <table border="1" cellpadding="6">
                        <thead><tr><th>Code</th><th>Title</th><th>Year</th><th>Semester</th><th>Prerequisites</th></tr></thead>
                        <tbody>
                        <?php foreach ($preview as $s): ?>
                            <?php $csId=(int)$s['curriculum_subject_id']; $pr=subject_prerequisite_display((int)post('curriculum_id'), $csId); ?>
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
            </form>
        </div>
    </div>
    <div class="backpage"><a href="<?= e(url('/index.php')) ?>">← Back to Homepage</a></div>
</div>
</body>
</html>
