<?php
/**
 * Shared Accounting navigation. The containing page authenticates and
 * authorizes the user before including this component.
 */
$accountingNavigation = [
    ['label' => 'Dashboard', 'page' => 'accounting_dashboard.php', 'handler' => 'accountingDashboard'],
    ['label' => 'Instructor Rates', 'page' => 'accounting_dashboard.php', 'handler' => 'accountingInstructorRates', 'key' => 'instructor-rates'],
    ['label' => 'Assessments', 'page' => 'accounting_assessments.php', 'handler' => 'accountingAssessments'],
    ['label' => 'Payment Verification', 'page' => 'accounting_payment.php', 'handler' => 'accountingPayment'],
    ['label' => 'PAOS Documents', 'page' => 'paos_documents.php', 'handler' => 'paosDocuments'],
    ['label' => 'Approval Queue', 'page' => 'workflow.php', 'path' => '/workflow.php'],
];
$accountingCurrentPage = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
?>
<aside class="sidebar">
    <div class="sidebar_header">
        <h3>ACCOUNTING</h3>
    </div>
    <nav class="sidebar_nav" aria-label="Accounting navigation">
        <?php foreach ($accountingNavigation as $navigationItem): ?>
            <?php $isAccountingActive = $navigationItem['page'] === $accountingCurrentPage
                && !isset($navigationItem['key']); ?>
            <?php if (isset($navigationItem['path'])): ?>
                <button type="button" data-nav-key="approval-queue"<?= $isAccountingActive ? ' class="dashboard" aria-current="page"' : '' ?> onclick="window.location.href='<?= e(url($navigationItem['path'])) ?>'">
                    <?= e($navigationItem['label']) ?>
                </button>
            <?php else: ?>
                <button type="button" data-nav-key="<?= e($navigationItem['key'] ?? strtolower(str_replace(' ', '-', $navigationItem['label']))) ?>"<?= $isAccountingActive ? ' class="dashboard" aria-current="page"' : '' ?> onclick="<?= e($navigationItem['handler']) ?>()">
                    <?= e($navigationItem['label']) ?>
                </button>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>
</aside>
<script>
(() => {
    const nav = document.currentScript.previousElementSibling;
    if (!nav || !nav.matches('.sidebar')) return;
    const defaultActiveKey = nav.querySelector('[aria-current="page"]')?.dataset.navKey || 'dashboard';
    const syncActiveItem = () => {
        const ratesActive = location.pathname.endsWith('/accounting_dashboard.php')
            && location.hash === '#instructor-rates';
        const activeKey = ratesActive ? 'instructor-rates' : defaultActiveKey;
        nav.querySelectorAll('.sidebar_nav button').forEach((item) => {
            const active = item.dataset.navKey === activeKey;
            item.classList.toggle('dashboard', active);
            if (active) item.setAttribute('aria-current', 'page');
            else item.removeAttribute('aria-current');
        });
    };
    window.addEventListener('hashchange', syncActiveItem);
    syncActiveItem();
})();
</script>
