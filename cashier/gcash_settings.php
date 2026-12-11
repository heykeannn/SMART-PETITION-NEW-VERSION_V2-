<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/gcash_settings.php';
$pageRole = 'cashier';
require dirname(__DIR__) . '/app/page.php';
if (!gcash_settings_cashier_authorized((int)$user['user_id'])) {
    http_response_code(403);
    exit('GCash settings are unavailable while the Cashier settings permission is ambiguous.');
}
$gcashSettings = gcash_payment_settings();
?>
<!DOCTYPE html>
<html lang="en">
<head><link rel="icon" type="image/png" href="<?= e(asset_url('/assets/icons/evsu_logo.png')) ?>">
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="app-base" content="<?= e(base_path()) ?>">
<title>GCash Settings | Cashier</title>
<link rel="stylesheet" href="<?= e(asset_url('/assets/css/accounting_dashboard.css')) ?>">
<link rel="stylesheet" href="<?= e(asset_url('/assets/css/employee_layout.css')) ?>">
<link rel="stylesheet" href="<?= e(asset_url('/assets/css/employee_theme.css')) ?>">
<link rel="stylesheet" href="<?= e(asset_url('/assets/css/cashier_ui.css')) ?>">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css">
<script defer src="<?= e(asset_url('/assets/js/employee_sidebar_icons.js')) ?>"></script>
    <link rel="stylesheet" href="<?= e(asset_url('/assets/css/action_buttons.css')) ?>">
</head>
<body class="cashier_gcash_settings_page">
<div class="main"><div class="main2"><?php require __DIR__ . '/components/cashier_header.php'; ?></div>
<div class="main_content">
    <?php require __DIR__ . '/components/cashier_sidebar.php'; ?>
    <main class="content cashier_content">
        <div class="studentwelcome"><h3>GCash Settings</h3><p>Manage the GCash account and QR image used for student payments.</p></div>
        <?php messages(); ?>
        <section class="cashier_gcash_card" aria-labelledby="gcash-settings-title">
            <div class="cashier_gcash_heading"><h4 id="gcash-settings-title">Payment Account</h4><p>Changes apply to the GCash payment details shown to students.</p></div>
            <form class="cashier_gcash_form" method="post" action="<?= e(url('/cashier/save_gcash_settings.php')) ?>" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <div class="cashier_gcash_field">
                    <label for="gcashAccountNumber">GCash account number</label>
                    <input id="gcashAccountNumber" name="gcash_account_number" type="text" inputmode="numeric" pattern="09[0-9]{9}" maxlength="11" value="<?= e($gcashSettings['account_number'] ?? '') ?>" placeholder="09XXXXXXXXX" autocomplete="off" required>
                </div>
                <div class="cashier_gcash_field">
                    <label for="gcashQr">GCash QR image</label>
                    <div class="cashier_gcash_upload">
                        <svg class="cashier_gcash_upload_icon" viewBox="0 0 48 48" aria-hidden="true" focusable="false"><path d="M24 31V8m0 0-9 9m9-9 9 9M9 29v11h30V29" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <div class="cashier_gcash_upload_copy">
                            <strong>Upload a GCash QR image</strong>
                            <span id="gcashQrHelp" class="cashier_gcash_hint">PNG or JPEG, up to 2 MB.</span>
                            <output id="gcashQrFilename" class="cashier_gcash_filename" aria-live="polite">No file selected</output>
                        </div>
                        <input id="gcashQr" class="cashier_gcash_file" name="gcash_qr" type="file" accept="image/png,image/jpeg" aria-describedby="gcashQrHelp gcashQrFilename" required>
                    </div>
                    <div id="gcashSelectedPreview" class="cashier_gcash_preview" hidden>
                        <img id="gcashSelectedPreviewImage" alt="Selected GCash QR image preview">
                        <span>Selected QR preview</span>
                    </div>
                    <?php if ($gcashSettings): ?>
                        <div class="cashier_gcash_preview cashier_gcash_saved_preview">
                            <img src="<?= e(gcash_qr_url()) ?>" alt="Currently saved GCash QR image">
                            <span>Currently saved QR image</span>
                        </div>
                        <p class="cashier_gcash_saved_at">Last updated <?= e(app_display_datetime((string)$gcashSettings['updated_at'])) ?>.</p>
                    <?php endif; ?>
                </div>
                <button class="cashier_gcash_save" type="submit">Save GCash Settings</button>
            </form>
        </section>
    </main>
</div></div>
<script src="<?= e(asset_url('/assets/js/student_dropdown.js')) ?>"></script>
<script>
(() => {
    const input = document.getElementById('gcashQr');
    const filename = document.getElementById('gcashQrFilename');
    const preview = document.getElementById('gcashSelectedPreview');
    const image = document.getElementById('gcashSelectedPreviewImage');
    let previewUrl = null;
    if (!input || !filename || !preview || !image) return;
    input.addEventListener('change', () => {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = null;
        const file = input.files && input.files[0];
        filename.textContent = file ? file.name : 'No file selected';
        preview.hidden = true;
        image.removeAttribute('src');
        if (file && ['image/png', 'image/jpeg'].includes(file.type)) {
            previewUrl = URL.createObjectURL(file);
            image.src = previewUrl;
            preview.hidden = false;
        }
    });
    window.addEventListener('beforeunload', () => {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
    }, { once: true });
})();
</script>
</body>
</html>
