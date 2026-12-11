# GCash Settings Role Correction

Date: 2026-12-10 (Asia/Manila)  
Status: **IMPLEMENTED / VERIFIED**

## Change

- GCash account number and QR configuration now live in the Cashier module and Cashier sidebar.
- The existing `gcash_payment_settings` row, QR normalization, 2 MB limit, PNG/JPEG checks, audit action, and student QR URL are reused.
- Cashier save routes require an active Cashier session and the shared settings helper independently checks the actor.
- Super Admin, Student, Accounting, and other roles are rejected by the save helper and Cashier endpoint. The former Super Admin save endpoint returns 404.
- The Cashier QR view uses the existing authenticated QR endpoint. Student QR retrieval/download remains available.
- Super Admin retains Student Registration Settings and no longer loads or renders GCash settings controls.
- No payment verification, OCR, balance, or Accounting behavior changed. No schema change was made.

## Authorization model

The existing model uses the Cashier role for Cashier pages and filters payment review by the Cashier's assigned subject department. It has no separate entitlement for the institution-wide GCash account. The development database currently has one active Cashier account, so the settings helper allows only that sole active Cashier; it fails closed if more than one active Cashier exists until a shared-settings permission is defined. The current Cashier has no department assignment, so existing department-scoped payment review remains unavailable; this settings page does not change that restriction.

## Files changed

- `app/gcash_settings.php`
- `cashier/gcash_settings.php`
- `cashier/save_gcash_settings.php`
- `cashier/components/cashier_sidebar.php`
- `assets/css/cashier_ui.css`
- `student/gcash_qr.php`
- `superadmin/settings.php`
- `superadmin/save_gcash_settings.php`
- `tests/test_gcash_phase51.php`
- `tests/test_gcash_settings_roles.php`
- `docs/PAYMENT_PHASE_5_2_GCASH_STUDENT_MODAL_CHECKPOINT.md`
- this checkpoint

## Database and testing

- No migration or database schema change.
- The role test used a synthetic QR and account number, restored the original settings row, removed its audit events and temporary files, and confirmed the payment record count was unchanged.
- Role/endpoint suite: **15/15 passed**. It verified Cashier save/update, Super Admin/Student/Accounting direct-request rejection, legacy endpoint denial, student account-number/QR retrieval and download, and settings restoration.
- Payment regressions: Phase 5.1 **18/18**, 5.3 **20/20**, 5.4 **44/44**, 5.5 **43/43**, and 5.6 **24/24** passed.
- Browser UI check on the authenticated Cashier page: stylesheet loaded with a cache version; desktop showed the styled form and dashed upload area; a synthetic PNG showed its filename and preview. At 390 px mobile width, fields fit with no horizontal overflow and the Save button remained full-width.
- PHP syntax checks passed for the changed PHP pages, endpoint, shared settings helper, QR route, and tests. No production payment or merchant settings were used.
- The development database had no saved GCash settings before the test; the synthetic row and audit events were removed afterward. Payment records were not modified.

## Remaining operational note

The development Cashier has no subject-department match. This prevents payment verification under the existing authorization rule and was not bypassed. If another active Cashier is added, settings access fails closed pending an explicit shared-settings permission decision.
