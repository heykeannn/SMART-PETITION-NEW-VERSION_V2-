<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/curriculum_management.php';
$pageRole = 'superadmin';
require dirname(__DIR__) . '/app/page.php';

$tab = $_GET['tab'] ?? 'curriculums';
if (!in_array($tab, ['curriculums','subjects','prerequisites','import'], true)) $tab = 'curriculums';
$error = '';
$programs = curriculum_programs();
$subjects = subjects_all();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    try {
        if ($action === 'create_curriculum') {
            curriculum_create((int)post('program_id'), post('curriculum_name'), post('curriculum_version'), post('effective_academic_year'), post('is_active') === '1' ? 1 : 0);
            flash('Curriculum created.');
            redirect('/superadmin/curriculum_management.php?tab=curriculums');
        } elseif ($action === 'update_curriculum') {
            curriculum_update((int)post('curriculum_id'), post('curriculum_name'), post('curriculum_version'), post('effective_academic_year'), post('is_active') === '1' ? 1 : 0);
            flash('Curriculum updated.');
            redirect('/superadmin/curriculum_management.php?tab=curriculums');
        } elseif ($action === 'toggle_curriculum') {
            $c = query('SELECT * FROM curriculums WHERE curriculum_id=?', [(int)post('curriculum_id')])->fetch();
            if (!$c) throw new DomainException('Curriculum not found.');
            curriculum_update((int)$c['curriculum_id'], $c['curriculum_name'], $c['curriculum_version'], $c['effective_academic_year'], $c['is_active'] ? 0 : 1);
            flash('Curriculum status updated.');
            redirect('/superadmin/curriculum_management.php?tab=curriculums');
        } elseif ($action === 'add_curriculum_subject') {
            curriculum_subject_add((int)post('curriculum_id'), (int)post('subject_id'), (int)post('year_level'), post('semester'), post('classification'));
            flash('Subject added to curriculum.');
            redirect('/superadmin/curriculum_management.php?tab=subjects&curriculum_id=' . (int)post('curriculum_id'));
        } elseif ($action === 'update_curriculum_subject') {
            curriculum_subject_update((int)post('cs_id'), (int)post('year_level'), post('semester'), post('classification'));
            flash('Curriculum subject updated.');
            redirect('/superadmin/curriculum_management.php?tab=subjects&curriculum_id=' . (int)post('curriculum_id') . '&edit_cs_id=' . (int)post('cs_id'));
        } elseif ($action === 'save_curriculum_subject_definition') {
            curriculum_subject_definition_save((int)post('curriculum_id'), (int)post('cs_id'), post('subject_code'), post('subject_title'), post('academic_units'), post('lecture_hours'), post('laboratory_hours'), post('source_reference'));
            flash('Curriculum-specific subject definition saved. Historical subject records were not changed.');
            redirect('/superadmin/curriculum_management.php?tab=subjects&curriculum_id=' . (int)post('curriculum_id') . '&edit_identity_cs_id=' . (int)post('cs_id'));
        } elseif ($action === 'remove_curriculum_subject') {
            curriculum_subject_remove((int)post('cs_id'));
            flash('Curriculum subject removed.');
            redirect('/superadmin/curriculum_management.php?tab=subjects&curriculum_id=' . (int)post('curriculum_id'));
        } elseif ($action === 'save_prerequisites') {
            $prereqIds = array_map('intval', $_POST['prereq_ids'] ?? []);
            set_prerequisites((int)post('curriculum_id'), (int)post('target_cs_id'), $prereqIds);
            flash('Prerequisites saved.');
            redirect('/superadmin/curriculum_management.php?tab=prerequisites&curriculum_id=' . (int)post('curriculum_id') . '&target_cs_id=' . (int)post('target_cs_id'));
        } elseif ($action === 'save_prerequisite_verification') {
            set_prerequisite_verification((int)post('curriculum_id'), (int)post('target_cs_id'), post('verification_status'), post('source_reference'));
            flash('Prerequisite verification status saved.');
            redirect('/superadmin/curriculum_management.php?tab=prerequisites&curriculum_id=' . (int)post('curriculum_id') . '&target_cs_id=' . (int)post('target_cs_id'));
        } elseif ($action === 'upload_curriculum_csv') {
            if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) throw new DomainException('Upload a CSV file.');
            if (($_FILES['csv_file']['size'] ?? 0) > 2 * 1024 * 1024) throw new DomainException('CSV file must be 2 MB or smaller.');
            $rows = import_curriculum_csv_parse($_FILES['csv_file']['tmp_name']);
            $_SESSION['curriculum_import_preview'] = $rows;
            flash('CSV parsed. Review the preview below.');
            redirect('/superadmin/curriculum_management.php?tab=import');
        } elseif ($action === 'confirm_curriculum_import') {
            $rows = $_SESSION['curriculum_import_preview'] ?? null;
            if (!is_array($rows)) throw new DomainException('No import preview available.');
            if (array_filter($rows, fn($r) => !empty($r['errors']))) {
                throw new DomainException('Resolve all CSV validation errors before importing.');
            }
            $result = import_curriculum_commit($rows);
            unset($_SESSION['curriculum_import_preview']);
            flash('Import complete. Created curriculums: ' . $result['created'] . ', mapped subjects: ' . $result['mapped'] . ', skipped: ' . $result['skipped']);
            redirect('/superadmin/curriculum_management.php?tab=curriculums');
        }
    } catch (DomainException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('Curriculum management error: ' . get_class($e));
        $error = 'Operation failed. Please try again.';
    }
}

$curriculumFilterProgram = filter_var($_GET['program_id'] ?? '', FILTER_VALIDATE_INT) ?: null;
$curriculumFilterYear = $_GET['year'] ?? '';
$curriculums = curriculum_list($curriculumFilterProgram ?: null, $curriculumFilterYear);
$selectedCurriculumId = filter_var($_GET['curriculum_id'] ?? '', FILTER_VALIDATE_INT) ?: (count($curriculums) ? (int)$curriculums[0]['curriculum_id'] : 0);
$selectedCurriculum = null;
foreach ($curriculums as $c) if ((int)$c['curriculum_id'] === $selectedCurriculumId) $selectedCurriculum = $c;
$curriculumSubjects = $selectedCurriculumId ? curriculum_subjects_list($selectedCurriculumId) : [];
$prereqMap = $selectedCurriculumId ? prerequisites_list_by_target($selectedCurriculumId) : [];
$targetCsId = filter_var($_GET['target_cs_id'] ?? '', FILTER_VALIDATE_INT) ?: 0;
$editCurriculumId = filter_var($_GET['edit_curriculum_id'] ?? '', FILTER_VALIDATE_INT) ?: 0;
$editCurriculum = $editCurriculumId ? curriculum_get($editCurriculumId) : null;
$editCsId = filter_var($_GET['edit_cs_id'] ?? '', FILTER_VALIDATE_INT) ?: 0;
$editCs = $editCsId ? curriculum_subject_get($editCsId) : null;
$editIdentityCsId = filter_var($_GET['edit_identity_cs_id'] ?? '', FILTER_VALIDATE_INT) ?: 0;
$editIdentityCs = $editIdentityCsId ? curriculum_subject_get($editIdentityCsId) : null;

// Subject filters
$subjectSearch = trim((string)($_GET['subject_search'] ?? ''));
$filterYear = $_GET['filter_year'] ?? '';
$filterSemester = $_GET['filter_semester'] ?? '';
$filterClassification = $_GET['filter_classification'] ?? '';
$filteredSubjects = $curriculumSubjects;
if ($subjectSearch !== '') {
    $filteredSubjects = array_filter($filteredSubjects, fn($cs) => stripos($cs['subject_code'], $subjectSearch) !== false || stripos($cs['subject_name'], $subjectSearch) !== false);
}
if ($filterYear !== '') $filteredSubjects = array_filter($filteredSubjects, fn($cs) => (int)$cs['curriculum_year_level'] === (int)$filterYear);
if ($filterSemester !== '') $filteredSubjects = array_filter($filteredSubjects, fn($cs) => $cs['curriculum_semester'] === $filterSemester);
if ($filterClassification !== '') $filteredSubjects = array_filter($filteredSubjects, fn($cs) => $cs['subject_classification'] === $filterClassification);

// Dependency viewer selection
$dependencyCsId = filter_var($_GET['dependency_cs_id'] ?? '', FILTER_VALIDATE_INT) ?: 0;
$dependencySubject = $dependencyCsId ? curriculum_subject_get($dependencyCsId) : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="app-base" content="<?= e(base_path()) ?>">
    <link rel="shortcut icon" href="<?= e(url('/assets/icons/evsu_logo.png')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="<?= e(url('/assets/css/superadmin_layout.css')) ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
    <title>Curriculum & Prerequisites - EVSU</title>
</head>
<body>
<div class="main">
    <div class="main2">
        <header>
            <div class="brand"><img src="<?= e(url('/assets/icons/evsu_logo.png')) ?>" alt="logo"><p>Smart Petitioned Subject Management System</p></div>
            <div class="student_container"><p><?= e($displayName) ?></p></div>
        </header>
    </div>
    <div class="main_content">
        <aside class="sidebar">
            <div class="sidebar_header"><h3>SUPER ADMIN</h3></div>
            <nav class="sidebar_nav">
                <button onclick="adminDashboard()">Dashboard</button>
                <button onclick="adminManagement()">Management</button>
                <button class="active">Curriculum & Prerequisites</button>
            </nav>
        </aside>
        <main class="content">
            <?php messages($error); ?>
            <h2>Curriculum & Prerequisites</h2>
            <p>
                <a href="?tab=curriculums">Curriculums</a> |
                <a href="?tab=subjects<?= $selectedCurriculumId ? '&curriculum_id='.$selectedCurriculumId : '' ?>">Curriculum Subjects</a> |
                <a href="?tab=prerequisites<?= $selectedCurriculumId ? '&curriculum_id='.$selectedCurriculumId : '' ?>">Prerequisites</a> |
                <a href="?tab=import">Import</a>
            </p>

            <?php if ($tab === 'curriculums'): ?>
                <?php if (!$curriculums): ?><p class="auth_message">No curriculum has been configured yet. Create or import an approved curriculum before assigning student academic profiles.</p><?php endif; ?>
                <?php if ($editCurriculum): ?>
                    <h3>Edit Curriculum</h3>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update_curriculum">
                        <input type="hidden" name="curriculum_id" value="<?= (int)$editCurriculum['curriculum_id'] ?>">
                        <label>Curriculum Name <input type="text" name="curriculum_name" value="<?= e($editCurriculum['curriculum_name']) ?>" required></label>
                        <label>Version <input type="text" name="curriculum_version" value="<?= e($editCurriculum['curriculum_version'] ?? '') ?>"></label>
                        <label>Effective Academic Year <input type="text" name="effective_academic_year" value="<?= e($editCurriculum['effective_academic_year'] ?? '') ?>"></label>
                        <label>Status <select name="is_active"><option value="1" <?= $editCurriculum['is_active'] ? 'selected' : '' ?>>Active</option><option value="0" <?= !$editCurriculum['is_active'] ? 'selected' : '' ?>>Inactive</option></select></label>
                        <button type="submit">Save</button>
                        <a href="?tab=curriculums">Cancel</a>
                    </form>
                <?php else: ?>
                    <h3>Create Curriculum</h3>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="create_curriculum">
                        <label>Program
                            <select name="program_id" required>
                                <option value="">Select</option>
                                <?php foreach ($programs as $p): ?>
                                    <option value="<?= (int)$p['program_id'] ?>"><?= e($p['program_code']) ?> - <?= e($p['program_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label>Curriculum Name <input type="text" name="curriculum_name" required></label>
                        <label>Version <input type="text" name="curriculum_version"></label>
                        <label>Effective Academic Year <input type="text" name="effective_academic_year" placeholder="2025-2026"></label>
                        <label>Status <select name="is_active"><option value="1">Active</option><option value="0">Inactive</option></select></label>
                        <button type="submit">Create</button>
                    </form>
                <?php endif; ?>

                <h3>Curriculum List</h3>
                <form method="get">
                    <input type="hidden" name="tab" value="curriculums">
                    <label>Program
                        <select name="program_id">
                            <option value="">All</option>
                            <?php foreach ($programs as $p): ?>
                                <option value="<?= (int)$p['program_id'] ?>" <?= $curriculumFilterProgram === (int)$p['program_id'] ? 'selected' : '' ?>><?= e($p['program_code']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Year <input type="text" name="year" value="<?= e($curriculumFilterYear) ?>"></label>
                    <button type="submit">Filter</button>
                </form>
                <table border="1" cellpadding="6">
                    <thead><tr><th>Program</th><th>Name</th><th>Version</th><th>Year</th><th>Status</th><th>Subjects</th><th>Prereqs</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($curriculums as $c): ?>
                        <tr>
                            <td><?= e($c['program_code']) ?></td>
                            <td><?= e($c['curriculum_name']) ?></td>
                            <td><?= e($c['curriculum_version'] ?? '') ?></td>
                            <td><?= e($c['effective_academic_year'] ?? '') ?></td>
                            <td><?= $c['is_active'] ? 'Active' : 'Inactive' ?></td>
                            <td><?= (int)$c['subject_count'] ?></td>
                            <td><?= (int)$c['prerequisite_count'] ?></td>
                            <td>
                                <a href="?tab=curriculums&edit_curriculum_id=<?= (int)$c['curriculum_id'] ?>">Edit</a>
                                <form method="post" style="display:inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_curriculum">
                                    <input type="hidden" name="curriculum_id" value="<?= (int)$c['curriculum_id'] ?>">
                                    <button type="submit"><?= $c['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>

            <?php elseif ($tab === 'subjects'): ?>
                <h3>Curriculum Subjects</h3>
                <form method="get">
                    <input type="hidden" name="tab" value="subjects">
                    <label>Curriculum
                        <select name="curriculum_id" onchange="this.form.submit()">
                            <?php foreach ($curriculums as $c): ?>
                                <option value="<?= (int)$c['curriculum_id'] ?>" <?= $selectedCurriculumId === (int)$c['curriculum_id'] ? 'selected' : '' ?>><?= e($c['program_code']) ?> - <?= e($c['curriculum_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </form>
                <?php if ($selectedCurriculum): ?>
                    <?php if ($editCs): ?>
                        <h4>Edit Curriculum Subject</h4>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="update_curriculum_subject">
                            <input type="hidden" name="curriculum_id" value="<?= (int)$selectedCurriculumId ?>">
                            <input type="hidden" name="cs_id" value="<?= (int)$editCs['curriculum_subject_id'] ?>">
                            <p><?= e($editCs['subject_code']) ?> - <?= e($editCs['subject_name']) ?></p>
                            <label>Year Level <input type="number" name="year_level" min="1" max="6" value="<?= (int)$editCs['curriculum_year_level'] ?>" required></label>
                            <label>Semester
                                <select name="semester">
                                    <?php foreach (['1st Semester','2nd Semester','Summer','Midyear'] as $sem): ?>
                                        <option value="<?= e($sem) ?>" <?= $editCs['curriculum_semester'] === $sem ? 'selected' : '' ?>><?= e($sem) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>Classification
                                <select name="classification">
                                    <?php foreach (['required','elective'] as $cls): ?>
                                        <option value="<?= e($cls) ?>" <?= $editCs['subject_classification'] === $cls ? 'selected' : '' ?>><?= e($cls) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <button type="submit">Save</button>
                            <a href="?tab=subjects&curriculum_id=<?= (int)$selectedCurriculumId ?>">Cancel</a>
                        </form>
                    <?php else: ?>
                        <h4>Add Subject</h4>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="add_curriculum_subject">
                            <input type="hidden" name="curriculum_id" value="<?= (int)$selectedCurriculumId ?>">
                            <label>Subject
                                <select name="subject_id" required>
                                    <?php foreach ($subjects as $s): ?>
                                        <option value="<?= (int)$s['subject_id'] ?>"><?= e($s['subject_code']) ?> - <?= e($s['subject_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>Year Level <input type="number" name="year_level" min="1" max="6" required></label>
                            <label>Semester
                                <select name="semester">
                                    <option value="1st Semester">1st Semester</option>
                                    <option value="2nd Semester">2nd Semester</option>
                                    <option value="Summer">Summer</option>
                                    <option value="Midyear">Midyear</option>
                                </select>
                            </label>
                            <label>Classification
                                <select name="classification">
                                    <option value="required">Required</option>
                                    <option value="elective">Elective</option>
                                </select>
                            </label>
                            <button type="submit">Add</button>
                        </form>
                    <?php endif; ?>

                    <?php if ($editIdentityCs): ?>
                        <h4>Curriculum-Specific Subject Definition</h4>
                        <p>These values apply only to this curriculum mapping. The global subject record and historical petitions remain unchanged.</p>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="save_curriculum_subject_definition">
                            <input type="hidden" name="curriculum_id" value="<?= (int)$selectedCurriculumId ?>">
                            <input type="hidden" name="cs_id" value="<?= (int)$editIdentityCs['curriculum_subject_id'] ?>">
                            <label>Curriculum Subject Code <input type="text" name="subject_code" maxlength="30" value="<?= e($editIdentityCs['subject_code']) ?>" required></label>
                            <label>Official Subject Title <input type="text" name="subject_title" maxlength="150" value="<?= e($editIdentityCs['subject_name']) ?>" required></label>
                            <label>Academic Units <input type="number" name="academic_units" min="0" max="99.9" step="0.1" value="<?= e((string)$editIdentityCs['units']) ?>" required></label>
                            <label>Lecture Hours <input type="number" name="lecture_hours" min="0" max="99.9" step="0.1" value="<?= e((string)($editIdentityCs['lecture_hours'] ?? '')) ?>"></label>
                            <label>Laboratory Hours <input type="number" name="laboratory_hours" min="0" max="99.9" step="0.1" value="<?= e((string)($editIdentityCs['laboratory_hours'] ?? '')) ?>"></label>
                            <label>Source Reference <input type="text" name="source_reference" maxlength="255" value="<?= e((string)($editIdentityCs['source_reference'] ?? '')) ?>" placeholder="Approved curriculum page or resolution"></label>
                            <button type="submit">Save Definition</button>
                            <a href="?tab=subjects&curriculum_id=<?= (int)$selectedCurriculumId ?>">Cancel</a>
                        </form>
                    <?php endif; ?>

                    <h4>Subjects</h4>
                    <form method="get">
                        <input type="hidden" name="tab" value="subjects">
                        <input type="hidden" name="curriculum_id" value="<?= (int)$selectedCurriculumId ?>">
                        <label>Search <input type="text" name="subject_search" value="<?= e($subjectSearch) ?>" placeholder="code or title"></label>
                        <label>Year <select name="filter_year"><option value="">All</option><?php for ($i=1;$i<=4;$i++): ?><option value="<?= $i ?>" <?= $filterYear===(string)$i?'selected':'' ?>>Year <?= $i ?></option><?php endfor; ?></select></label>
                        <label>Semester <select name="filter_semester"><option value="">All</option><?php foreach (['1st Semester','2nd Semester','Summer','Midyear'] as $sem): ?><option value="<?= e($sem) ?>" <?= $filterSemester===$sem?'selected':'' ?>><?= e($sem) ?></option><?php endforeach; ?></select></label>
                        <label>Class <select name="filter_classification"><option value="">All</option><option value="required" <?= $filterClassification==='required'?'selected':'' ?>>Required</option><option value="elective" <?= $filterClassification==='elective'?'selected':'' ?>>Elective</option></select></label>
                        <button type="submit">Filter</button>
                    </form>
                    <table border="1" cellpadding="6">
                        <thead><tr><th>Code</th><th>Title</th><th>Year</th><th>Semester</th><th>Class</th><th>Scope</th><th>Actions</th></tr></thead>
                        <tbody>
                        <?php foreach ($filteredSubjects as $cs): ?>
                            <tr>
                                <td><?= e($cs['subject_code']) ?></td>
                                <td><?= e($cs['subject_name']) ?></td>
                                <td><?= (int)$cs['curriculum_year_level'] ?></td>
                                <td><?= e($cs['curriculum_semester']) ?></td>
                                <td><?= e($cs['subject_classification']) ?></td>
                                <td><?= e(petition_scope_label((int)$cs['curriculum_year_level'], $cs['curriculum_semester'])) ?></td>
                                <td>
                                    <a href="?tab=subjects&curriculum_id=<?= (int)$selectedCurriculumId ?>&edit_cs_id=<?= (int)$cs['curriculum_subject_id'] ?>">Edit</a>
                                    <a href="?tab=subjects&curriculum_id=<?= (int)$selectedCurriculumId ?>&edit_identity_cs_id=<?= (int)$cs['curriculum_subject_id'] ?>">Identity</a>
                                    <form method="post" style="display:inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="remove_curriculum_subject">
                                        <input type="hidden" name="curriculum_id" value="<?= (int)$selectedCurriculumId ?>">
                                        <input type="hidden" name="cs_id" value="<?= (int)$cs['curriculum_subject_id'] ?>">
                                        <button type="submit">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
                <?php if ($selectedCurriculum && !$curriculumSubjects): ?><p class="auth_message">No subjects have been mapped to this curriculum.</p><?php endif; ?>

            <?php elseif ($tab === 'prerequisites'): ?>
                <h3>Prerequisite Management</h3>
                <form method="get">
                    <input type="hidden" name="tab" value="prerequisites">
                    <label>Curriculum
                        <select name="curriculum_id" onchange="this.form.submit()">
                            <?php foreach ($curriculums as $c): ?>
                                <option value="<?= (int)$c['curriculum_id'] ?>" <?= $selectedCurriculumId === (int)$c['curriculum_id'] ? 'selected' : '' ?>><?= e($c['program_code']) ?> - <?= e($c['curriculum_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </form>
                <?php if ($selectedCurriculum): ?>
                    <form method="get">
                        <input type="hidden" name="tab" value="prerequisites">
                        <input type="hidden" name="curriculum_id" value="<?= (int)$selectedCurriculumId ?>">
                        <label>Target Subject
                            <select name="target_cs_id" onchange="this.form.submit()">
                                <option value="">Select</option>
                                <?php foreach ($curriculumSubjects as $cs): ?>
                                    <option value="<?= (int)$cs['curriculum_subject_id'] ?>" <?= $targetCsId === (int)$cs['curriculum_subject_id'] ? 'selected' : '' ?>><?= e($cs['subject_code']) ?> - <?= e($cs['subject_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </form>
                    <?php if ($targetCsId): ?>
                        <?php $current = array_column($prereqMap[$targetCsId] ?? [], 'prerequisite_curriculum_subject_id'); ?>
                        <p>Status: <?= e(prerequisite_status_label($selectedCurriculumId, $targetCsId)) ?></p>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="save_prerequisites">
                            <input type="hidden" name="curriculum_id" value="<?= (int)$selectedCurriculumId ?>">
                            <input type="hidden" name="target_cs_id" value="<?= (int)$targetCsId ?>">
                            <p>Select prerequisites:</p>
                            <?php foreach ($curriculumSubjects as $cs): ?>
                                <?php if ((int)$cs['curriculum_subject_id'] === $targetCsId) continue; ?>
                                <label>
                                    <input type="checkbox" name="prereq_ids[]" value="<?= (int)$cs['curriculum_subject_id'] ?>" <?= in_array((int)$cs['curriculum_subject_id'], $current, true) ? 'checked' : '' ?>>
                                    <?= e($cs['subject_code']) ?> - <?= e($cs['subject_name']) ?> (Y<?= (int)$cs['curriculum_year_level'] ?> <?= e($cs['curriculum_semester']) ?>)
                                </label><br>
                            <?php endforeach; ?>
                            <button type="submit">Save Prerequisites</button>
                        </form>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="save_prerequisite_verification">
                            <input type="hidden" name="curriculum_id" value="<?= (int)$selectedCurriculumId ?>">
                            <input type="hidden" name="target_cs_id" value="<?= (int)$targetCsId ?>">
                            <label>Verification Status
                                <select name="verification_status" required>
                                    <?php $verificationStatus = $editCs['prerequisite_verification_status'] ?? (curriculum_subject_get($targetCsId)['prerequisite_verification_status'] ?? 'UNVERIFIED'); ?>
                                    <?php foreach (PREREQUISITE_VERIFICATION_STATES as $status): ?><option value="<?= e($status) ?>" <?= $verificationStatus === $status ? 'selected' : '' ?>><?= e(prerequisite_verification_label($status)) ?></option><?php endforeach; ?>
                                </select>
                            </label>
                            <label>Source reference <input type="text" name="source_reference" maxlength="255" value="<?= e(curriculum_subject_get($targetCsId)['prerequisite_source_reference'] ?? '') ?>" placeholder="Approved curriculum page or resolution"></label>
                            <button type="submit">Save Verification Status</button>
                        </form>
                    <?php endif; ?>

                    <h4>Existing Prerequisite Relationships</h4>
                    <table border="1" cellpadding="6">
                        <thead><tr><th>Target</th><th>Prerequisite</th><th>Target Year/Sem</th><th>Prereq Year/Sem</th></tr></thead>
                        <tbody>
                        <?php foreach (prerequisites_for_curriculum($selectedCurriculumId) as $r): ?>
                            <tr>
                                <td><?= e($r['target_code']) ?> - <?= e($r['target_name']) ?></td>
                                <td><?= e($r['prereq_code']) ?> - <?= e($r['prereq_name']) ?></td>
                                <td>Y<?= (int)$r['target_year'] ?> <?= e($r['target_semester']) ?></td>
                                <td>Y<?= (int)$r['prereq_year'] ?> <?= e($r['prereq_semester']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>

                    <h4>Subject Dependency Viewer</h4>
                    <form method="get">
                        <input type="hidden" name="tab" value="prerequisites">
                        <input type="hidden" name="curriculum_id" value="<?= (int)$selectedCurriculumId ?>">
                        <label>Subject
                            <select name="dependency_cs_id" onchange="this.form.submit()">
                                <option value="">Select</option>
                                <?php foreach ($curriculumSubjects as $cs): ?>
                                    <option value="<?= (int)$cs['curriculum_subject_id'] ?>" <?= $dependencyCsId === (int)$cs['curriculum_subject_id'] ? 'selected' : '' ?>><?= e($cs['subject_code']) ?> - <?= e($cs['subject_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </form>
                    <?php if ($dependencySubject): ?>
                        <p><strong><?= e($dependencySubject['subject_code']) ?> - <?= e($dependencySubject['subject_name']) ?></strong> (Y<?= (int)$dependencySubject['curriculum_year_level'] ?> <?= e($dependencySubject['curriculum_semester']) ?>) - <?= e(petition_scope_label((int)$dependencySubject['curriculum_year_level'], $dependencySubject['curriculum_semester'])) ?></p>
                        <p><strong>Direct Prerequisites:</strong>
                            <?php $dps = direct_prerequisites($selectedCurriculumId, $dependencyCsId); ?>
                            <?= $dps ? e(implode(', ', array_map(fn($r)=>$r['subject_code'].' - '.$r['subject_name'], $dps))) : 'None' ?>
                        </p>
                        <p><strong>Indirect Prerequisites:</strong>
                            <?php $ips = indirect_prerequisites($selectedCurriculumId, $dependencyCsId); ?>
                            <?= $ips ? e(implode(', ', array_map(fn($r)=>$r['subject_code'].' - '.$r['subject_name'], $ips))) : 'None' ?>
                        </p>
                        <p><strong>Subjects Depending On This Subject:</strong>
                            <?php $deps = dependent_subjects($selectedCurriculumId, $dependencyCsId); ?>
                            <?= $deps ? e(implode(', ', array_map(fn($r)=>$r['subject_code'].' - '.$r['subject_name'], $deps))) : 'None' ?>
                        </p>
                    <?php endif; ?>
                <?php endif; ?>

            <?php elseif ($tab === 'import'): ?>
                <h3>Curriculum Import</h3>
                <p>Legacy CSV header: <code><?= e(implode(',', CURRICULUM_CSV_LEGACY_HEADER)) ?></code></p>
                <p>Identity CSV header: <code><?= e(implode(',', CURRICULUM_CSV_IDENTITY_HEADER)) ?></code></p>
                <p>The legacy nine-column format remains supported. Use the fifteen-column identity format for curriculum version, official title, units, lecture/laboratory hours, and source reference. Separate multiple prerequisite subject codes with semicolons. Accepted status values are <code>UNVERIFIED</code>, <code>VERIFIED_NO_PREREQUISITES</code>, and <code>VERIFIED_WITH_PREREQUISITES</code>. A verified-no-prerequisites row must have no prerequisite codes; a verified-with-prerequisites row must have at least one.</p>
                <p><a href="<?= e(url('/assets/templates/curriculum_import_template.csv')) ?>" download>Download CSV Template</a></p>
                <form method="post" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="upload_curriculum_csv">
                    <input type="file" name="csv_file" accept=".csv" required>
                    <button type="submit">Upload and Preview</button>
                </form>
                <?php if (isset($_SESSION['curriculum_import_preview'])): ?>
                    <h4>Preview</h4>
                    <table border="1" cellpadding="6">
                        <thead><tr><th>Program</th><th>Curriculum</th><th>Subject</th><th>Year</th><th>Semester</th><th>Prerequisite Verification</th><th>Errors</th></tr></thead>
                        <tbody>
                        <?php foreach ($_SESSION['curriculum_import_preview'] as $r): ?>
                            <tr>
                                <td><?= e($r['program_code'] ?? '') ?></td>
                                <td><?= e($r['curriculum_name'] ?? '') ?></td>
                                <td><?= e($r['subject_code'] ?? '') ?></td>
                                <td><?= e((string)($r['curriculum_year_level'] ?? '')) ?></td>
                                <td><?= e($r['curriculum_semester'] ?? '') ?></td>
                                <td><?= e(prerequisite_verification_label($r['prerequisite_verification_status'] ?? 'UNVERIFIED')) ?></td>
                                <td><?= e(implode('; ', $r['errors'] ?? [])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="confirm_curriculum_import">
                        <button type="submit">Confirm Import</button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </main>
    </div>
</div>
<script src="<?= e(url('/assets/js/nextpage.js')) ?>"></script>
</body>
</html>
