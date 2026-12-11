<?php
// Shared Super Admin navigation. Keep routes and labels here so every page renders the same items.
$superAdminNavigation = [
    ['label' => 'Dashboard', 'href' => '/superadmin/admin.php', 'icon' => 'dashboard.svg', 'active' => ['admin.php']],
    ['label' => 'Petition Management', 'href' => '/superadmin/admin_petition_management.php', 'icon' => 'petition-management.svg', 'active' => ['admin_petition_management.php', 'pending_petitions.php', 'approved_petitions.php', 'rejected_petitions.php', 'view_petition.php']],
    ['label' => 'User Management', 'href' => '/superadmin/management.php?section=users', 'icon' => 'user-management.svg', 'active' => ['admin_user_management.php']],
    ['label' => 'Instructor Rates', 'href' => '/superadmin/instructor_rates.php', 'icon' => 'user-management.svg', 'active' => ['instructor_rates.php']],
    ['label' => 'Subject & Prerequisite Management', 'href' => '/superadmin/subject_prerequisite_management.php', 'icon' => 'curriculum-prerequisites.svg', 'active' => ['subject_prerequisite_management.php', 'curriculum_management.php', 'admin_subject_management.php']],
    ['label' => 'Workflow Monitoring', 'href' => '/superadmin/admin_workflow.php', 'icon' => 'workflow-monitoring.svg', 'active' => ['admin_workflow.php']],
    ['label' => 'Reports & Analytics', 'href' => '/superadmin/admin_report.php', 'icon' => 'reports-analytics.svg', 'active' => ['admin_report.php']],
    ['label' => 'System Logs', 'href' => '/superadmin/admin_logs.php', 'icon' => 'system-logs.svg', 'active' => ['admin_logs.php']],
    ['label' => 'Settings', 'href' => '/superadmin/settings.php', 'icon' => 'settings.svg', 'active' => ['settings.php']],
    ['label' => 'PAOS Documents', 'href' => '/paos_documents.php', 'icon' => 'paos-documents.svg', 'active' => ['paos_documents.php']],
];
$superAdminCurrentPage = basename(parse_url($_SERVER['SCRIPT_NAME'] ?? '', PHP_URL_PATH) ?: '');
$superAdminManagementSection = (string)($_GET['section'] ?? 'users');
?>
<aside class="sidebar superadmin_sidebar">
    <div class="sidebar_header"><h3>SUPER ADMIN</h3></div>
    <nav class="sidebar_nav" aria-label="Super Admin navigation">
        <?php foreach ($superAdminNavigation as $item): ?>
            <?php
                $isActive = in_array($superAdminCurrentPage, $item['active'], true);
                if ($superAdminCurrentPage === 'management.php') {
                    $isAcademicManagement = in_array($superAdminManagementSection, ['subjects', 'academic_setup'], true);
                    $isActive = $item['label'] === ($isAcademicManagement ? 'Subject & Prerequisite Management' : 'User Management');
                }
            ?>
            <a class="superadmin_nav_link<?= $isActive ? ' is_active' : '' ?>" href="<?= e(url($item['href'])) ?>"<?= $isActive ? ' aria-current="page"' : '' ?>>
                <span class="superadmin_nav_icon" aria-hidden="true"><img src="<?= e(url('/assets/icons/superadmin/' . $item['icon'])) ?>" alt=""></span>
                <span class="superadmin_nav_label"><?= e($item['label']) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
</aside>
