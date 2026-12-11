<?php
/**
 * Shared Department Head navigation. The surrounding page is responsible for
 * authenticating and authorizing the user before including this component.
 */
$departmentHeadNavigation = [
    ['label' => 'Dashboard', 'page' => 'departHead_dashboard.php', 'handler' => 'departDashboard'],
    ['label' => 'Petition Groups', 'page' => 'departHead_petition_groups.php', 'handler' => 'departGroups'],
    ['label' => 'Instructors', 'page' => 'departHead_instructors.php', 'handler' => 'departIntructors'],
    ['label' => 'Subjects', 'page' => 'departHead_subjects.php', 'handler' => 'departSubjects'],
    ['label' => 'Students', 'page' => 'departHead_students.php', 'handler' => 'departStudents'],
    ['label' => 'Reports', 'page' => 'departHead_reports.php', 'handler' => 'departReports'],
    ['label' => 'PAOS Documents', 'page' => 'paos_documents.php', 'handler' => 'paosDocuments'],
];
$departmentHeadCurrentPage = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
?>
<aside class="sidebar">
    <div class="sidebar_header">
        <h3>DEPARTMENT HEAD</h3>
    </div>
    <nav class="sidebar_nav" aria-label="Department Head navigation">
        <?php foreach ($departmentHeadNavigation as $navigationItem): ?>
            <?php $isDepartmentHeadActive = $departmentHeadCurrentPage === $navigationItem['page']
                || ($navigationItem['page'] === 'departHead_petition_groups.php' && in_array($departmentHeadCurrentPage, ['view_petition.php', 'workflow.php'], true)); ?>
            <button type="button"<?= $isDepartmentHeadActive ? ' class="dashboard" aria-current="page"' : '' ?> onclick="<?= e($navigationItem['handler']) ?>()">
                <?= e($navigationItem['label']) ?>
            </button>
        <?php endforeach; ?>
    </nav>
</aside>
