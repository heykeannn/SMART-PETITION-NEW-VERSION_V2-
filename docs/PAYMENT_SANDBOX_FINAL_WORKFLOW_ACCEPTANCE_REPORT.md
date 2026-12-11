# Payment Sandbox Final Workflow Acceptance Report

**Date:** 7 December 2026 (Asia/Manila)  
**Project:** `/opt/lampp/htdocs/SMART-PETITION-BACKUP`  
**Result:** The current source runs on the guarded isolated 8120/8131 sandbox. A new hosted Maya sandbox payment and a declined payment returned to the authenticated student page and were independently reconciled. Cashier certification and the Accounting gate work on isolated synthetic data. The entire 1–11 sequence was **not** newly completed for one group; the limitations below remain open.

## Starting and stopping the sandbox

Run these in **two separate terminals** from `/opt/lampp/htdocs/SMART-PETITION-BACKUP`. The private files must already exist with owner-only permissions. The launchers reject the institutional database, live mode, non-sandbox credentials, and public attempt storage.

Terminal 1, Laravel Maya service:

```bash
cd /opt/lampp/htdocs/SMART-PETITION-BACKUP
EVSU_MAYA_CREDENTIALS_FILE=/home/kean/.local/share/evsu/payment_phase_9_3/maya-shared-sandbox.env \
EVSU_MAYA_DEMO_ENV=/home/kean/.local/share/evsu/payment_phase_9_3/presentation-app-20261207/.env \
python3 tools/start_maya_laravel_service.py
```

Terminal 2, **current project source** with the private synthetic environment:

```bash
cd /opt/lampp/htdocs/SMART-PETITION-BACKUP
EVSU_MAYA_CREDENTIALS_FILE=/home/kean/.local/share/evsu/payment_phase_9_3/maya-shared-sandbox.env \
EVSU_MAYA_DEMO_ROOT=/home/kean/.local/share/evsu/payment_phase_9_3/presentation-app-20261207 \
python3 tools/start_maya_demo_app.py
```

**Browser URL:** `http://127.0.0.1:8120/student/student_payment.php` after normal synthetic student sign-in at `http://127.0.0.1:8120/student/student_login.php`. Cashier monitoring is `http://127.0.0.1:8120/cashier/payment_monitor.php` after normal Cashier sign-in. Both processes were listening on loopback at the final check. Press **Ctrl+C in each launcher terminal** to stop them. If the launch terminals are unavailable, stop the exact listening processes with:

```bash
kill "$(lsof -t -iTCP:8120 -sTCP:LISTEN)"
kill "$(lsof -t -iTCP:8131 -sTCP:LISTEN)"
```

The synthetic account password hashes temporarily changed for browser acceptance were restored to their original values, and the temporary backup was deleted. No test login password is left installed.

## Root causes and implementation

The previous Pay Now restoration was exercised on a temporary 8121 current-source server, while the Maya service returned to 8120. Port 8120 was stopped and its old launcher served an outdated presentation copy. The guarded 8120 launcher now serves the **current project root**, passes the private synthetic environment into PHP, keeps uploads and sessions under private paths, enables the GPC gate only in that isolated runtime, and matches the service's 8120 return URL. The 8131 launcher retains the existing Maya gateway, credential, database, and live-mode guards.

The current source lacked the approved Group Payment Certification service, Cashier monitoring pages, sidebar route, and Accounting gate that existed in the isolated presentation copy. Those modules were reused and fitted into the current petition service and workflow UI. The Cashier can certify only an issued, Cashier-published assessment whose eligible member snapshot, exact centavo totals, and independently verified PHP payments all agree. Duplicate certifications are rejected. The immutable PDF and its SHA-256 are held in private storage. Accounting's existing manual approval now requires a current valid Cashier certification in the isolated GPC runtime. Cashier is absent from the petition approval sequence and PAOS signatories.

The copied private GPC migrations originally used versions 38/39, but this working tree already uses version 39 for a different migration. The new current-source GPC files are versions **43/44**. The isolated database already had the exact GPC tables and PDF columns; their matching 43/44 markers were added only after checking that schema. The institutional database was not migrated. A future staged deployment must apply these migrations deliberately and separately; the active runtime keeps the GPC flag off.

Webhook support was added to the existing Laravel service: a sandbox-only POST route, official sandbox IP allowlist and two published public keys, five-minute timestamp window, RSA-SHA256 signature verification over Maya's flattened payload, strict checkout/reference/amount/currency/ownership validation, independent Secret-key Payment Details reconciliation, and an idempotent private SQLite event log. The webhook does not credit the native PHP ledger itself. Terminal provider states with mismatched details now remain locked for reconciliation. This follows Maya's [webhook security specification](https://developers.maya.ph/reference/webhook-security) and [Checkout event guide](https://developers.maya.ph/reference/configuring-your-webhook-for-maya-checkout).

### Files changed for this continuation

| Area | Files |
|---|---|
| Isolated launcher | `tools/start_maya_demo_app.py` |
| Cashier/GPC | `app/group_payments.php`, `app/group_payment_certification.php`, `cashier/payment_monitor.php`, `cashier/payment_confirmation.php`, `cashier/group_payment_certification.php`, `cashier/components/cashier_sidebar.php` |
| Accounting gate | `app/petitions.php`, `workflow.php` |
| GPC schema | `assets/database/migrations/043_group_payment_certification.sql`, `044_gpc_immutable_documents.sql` |
| Maya webhook and reconciliation | `laravel/config/services.php`, `laravel/routes/api.php`, `laravel/app/Services/MayaWebhookVerifier.php`, `MayaSandboxGateway.php`, `laravel/app/Http/Controllers/MayaSandboxWebhookController.php`, `laravel/database/migrations/2026_12_07_130000_create_maya_sandbox_webhook_events_table.php` |
| Regression checks | `tests/test_gpc_current_source_gate.php`, `laravel/tests/Feature/MayaWebhookTest.php`, `laravel/tests/Feature/MayaSandboxIntegrationTest.php` |

All pre-existing unrelated working-tree changes were preserved.

## Browser acceptance and evidence

| Step | Result and evidence |
|---|---|
| 1–2. Student assessment and Pay Now | **PASS.** Normal authenticated synthetic student on current-source 8120 saw published assessments and Pay Now for an unpaid PHP 1,383.04 assessment. [Student Pay Now](screenshots/payment_final_student_pay_now_8120.png). |
| 3–4. Hosted sandbox checkout and payment | **PASS.** A new Maya-hosted checkout `8f30fb66-ff4d-4dc5-9053-a139e83941a5` completed with Maya's published sandbox card. No live payment instrument or institutional database was used. |
| 5–7. Return, verification, receipt, balance | **PASS.** Browser returned to `8120/student/student_payment.php`; the server fetched Maya Payment Details independently, recorded synthetic payment **333** once, displayed PAID, and reduced the student's outstanding total from PHP 4,149.12 to PHP 2,766.08. [Verified return](screenshots/payment_final_return_verified_8120.png), [test receipt](screenshots/payment_final_receipt_8120.png). Replaying the return URL did not add a second paid row for assessment 25. |
| 8. Cashier monitoring | **PASS for dashboard and a previously verified Maya group payment.** [Cashier dashboard](screenshots/payment_final_cashier_dashboard_8120.png), [Maya group monitor](screenshots/payment_final_cashier_maya_monitor_8120.png). Fresh payment 333 belongs to a legacy individual assessment without `group_assessment_id`; the group monitor lists only published group assessments, so that exact new payment is visible in Cashier aggregates but not its group-detail list. |
| 9. Cashier certification | **PASS on a separate fully paid synthetic group.** Group 52 had eight eligible verified payers and exact PHP 4,149.11 collections. Normal Cashier browser action created `EVSU-GPC-2026-000025` (ID 28), including a private immutable PDF with matching SHA-256. [GPC screenshot](screenshots/payment_final_gpc_cashier_8120.png). This group had historical Accounting approval before the new certification. |
| 10. Accounting approval | **PASS in rollback-only service acceptance, not a fresh browser approval.** The current-source service rejected a fully paid group without certification, accepted a valid certification for manual Accounting approval, recorded the event, and rolled the test transaction back. No pending Accounting-stage group existed for a clean new browser approval. |
| 11. Downstream approvals and PAOS | **PARTIAL.** Existing group 52 has a PAOS document and historical complete approvals; the current-source financial computation regression passed. No fresh group was advanced through every downstream browser approval in this run. |

The Cashier PDF route returned HTTP 200 to both authorized Cashier and Accounting sessions and HTTP 403 to the student session. Cashier monitoring still shows no petition approval or PAOS signature action.

### Negative cases

| Case | Result |
|---|---|
| Declined provider payment | **PASS in hosted browser.** Maya's published insufficient-funds sandbox card returned `PY0105`; the browser returned to 8120, showed FAILED / Retry Pay Now, and recorded zero paid rows for assessment 26. [Failed payment](screenshots/payment_final_failed_card_8120.png). Maya's [sandbox test guide](https://developers.maya.ph/reference/testing-and-validating-your-maya-checkout-integration) lists this outcome. |
| Cancelled checkout | **PASS from the preceding current-source 8121 browser acceptance and confirmed in the 8120 private store.** Assessment 28 remains `cancelled`, with no paid ledger row and a retry action. [Prior cancellation screenshot](screenshots/student_pay_now_isolated_cancelled.png). A fresh cancellation was not repeated on 8120. |
| Duplicate return and certification | **PASS.** Return replay left one paid row for assessment 25. An already certified snapshot shows View certification, with no second Certify button. Existing GPC service rejects a duplicate current certification. |
| Missing verified member / no GPC | **PASS.** Rollback-only current-source test removed one member's verified state and observed certification denial; it separately observed Accounting approval denial without certification. |
| Unauthorized access | **PASS for GPC PDF student denial** and existing authenticated student checkout guard. The student GPC request returned 403; Laravel signed internal requests and replay rejection passed automated tests. |
| Invalid amount, currency, reference, host | **PASS in isolated Laravel tests.** They reject wrong currency and untrusted hosts and keep provider mismatches from becoming paid; new test keeps a mismatched failed response locked for reconciliation. |
| Partial payment UI | **NOT BROWSER TESTED.** The current isolated data has no partially paid assessment. The existing remaining-balance policy and labels were retained; no artificial paid ledger fixture was inserted for this case. |
| Gateway unavailable | **PASS in the preceding current-source browser report.** Published assessments stayed visible with disabled Pay Now and Cashier guidance. Not repeated in this 8120 run. |

## Test and database verification

- PHP syntax: all 17 relevant modified/new PHP files passed `php -l`; the Python launcher passed `py_compile`.
- Laravel: **11 tests, 50 assertions passed** in `MayaWebhookTest` and `MayaSandboxIntegrationTest`; `vendor/bin/pint --dirty --format agent` completed. The POST webhook route appears in `artisan route:list`.
- Current-source GPC rollback test: **4 checks passed** (member underpayment denial, missing certification denial, valid certification Accounting approval, no persisted approval/history changes).
- Native `tests/test_paos_financial_computation.php`: passed exact-cent allocation and PAOS financial output checks.
- Database: isolated `evsu_phase9_3_demo_a73a36f127` has payment 333 for assessment 25; assessments 26 and 28 have zero paid rows. The separate private Maya attempt store records `paid`, `failed`, and `cancelled` respectively. Institutional `evsu_petition_system` has **zero paid `maya_sandbox` rows** and no GPC 43/44 markers. Private webhook event count is **zero**.
- Whole-tree `git diff --check` reports trailing whitespace only in pre-existing unrelated `assets/css/student_layout.css` and `assets/database/schema/current_schema.sql`; scoped changed tracked PHP files passed that check.

## Webhook readiness and remaining blockers

The local webhook endpoint rejects an unsigned loopback request with HTTP 401. Generated-key feature tests exercised a valid signature and duplicate event plus bad IP, timestamp, signature, and amount. **No actual external Maya sandbox webhook was delivered or accepted.** Loopback `127.0.0.1:8131` is not a public HTTPS:443 endpoint, and no sandbox webhook subscription was registered for it. Production delivery, official-key real event verification, and retry behavior remain unaccepted. Independent browser-return Payment Details verification succeeded without webhook delivery.

The full 1–11 flow remains blocked by test data lineage: the new hosted payment was on a legacy individual assessment with no published group-assessment link; the certified eight-member group had historical Accounting and downstream approvals. A new isolated published group with an unpaid eligible member, followed by payment, Cashier certification, fresh Accounting browser approval, and downstream approvals is required to prove the complete sequence in one lineage. The partial-payment browser branch also lacks a suitable synthetic fixture. Neither limitation permits representing those steps as newly passed.

No live payments, institutional financial records, credentials, approval formulas, or unrelated dashboard designs were changed.
