<?php
declare(strict_types=1);
$cashierPage = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
?>
<aside class="sidebar">
    <div class="sidebar_header"><h3>CASHIER</h3></div>
    <nav class="sidebar_nav" aria-label="Cashier navigation">
        <a class="<?= $cashierPage === 'cashier_dashboard.php' ? 'is_active' : '' ?>"<?= $cashierPage === 'cashier_dashboard.php' ? ' aria-current="page"' : '' ?> href="<?= e(url('/cashier/cashier_dashboard.php')) ?>"><span class="employee_nav_icon" aria-hidden="true"><i class="fa-solid fa-table-cells-large"></i></span><span class="employee_nav_label">Dashboard</span></a>
        <a class="<?= $cashierPage === 'assessment_queue.php' ? 'is_active' : '' ?>"<?= $cashierPage === 'assessment_queue.php' ? ' aria-current="page"' : '' ?> href="<?= e(url('/cashier/assessment_queue.php')) ?>"><span class="employee_nav_icon" aria-hidden="true"><i class="fa-solid fa-clipboard-list"></i></span><span class="employee_nav_label">Assessment Queue</span></a>
        <a class="<?= $cashierPage === 'GCash_verification.php' ? 'is_active' : '' ?>"<?= $cashierPage === 'GCash_verification.php' ? ' aria-current="page"' : '' ?> href="<?= e(url('/cashier/GCash_verification.php')) ?>"><span class="employee_nav_icon" aria-hidden="true"><i class="fa-solid fa-money-check-dollar"></i></span><span class="employee_nav_label">GCash Verification</span></a>
        <a class="<?= $cashierPage === 'gcash_settings.php' ? 'is_active' : '' ?>"<?= $cashierPage === 'gcash_settings.php' ? ' aria-current="page"' : '' ?> href="<?= e(url('/cashier/gcash_settings.php')) ?>"><span class="employee_nav_icon" aria-hidden="true"><i class="fa-solid fa-qrcode"></i></span><span class="employee_nav_label">GCash Settings</span></a>
        <?php if (env('GPC_ACCOUNTING_APPROVAL_REQUIRED', '0') === '1'): ?><a class="<?= $cashierPage === 'payment_monitor.php' ? 'is_active' : '' ?>"<?= $cashierPage === 'payment_monitor.php' ? ' aria-current="page"' : '' ?> href="<?= e(url('/cashier/payment_monitor.php')) ?>"><span class="employee_nav_icon" aria-hidden="true"><i class="fa-solid fa-money-check-dollar"></i></span><span class="employee_nav_label">Payment Monitoring</span></a><?php endif; ?>
    </nav>
</aside>
