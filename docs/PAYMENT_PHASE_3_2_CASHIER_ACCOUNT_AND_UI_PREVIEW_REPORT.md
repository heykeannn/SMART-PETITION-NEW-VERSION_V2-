# Payment Phase 3.2 — Cashier Account and UI Preview

Date: 2026-12-04 (Asia/Manila)  
Status: **Cashier account and read-only preview deployed; isolated acceptance passed; localhost smoke checks passed. Cashier financial workflow remains disabled.**

## Objective and scope

Deployed Cashier account provisioning, Employee Login authentication, and a read-only dashboard/assessment queue preview. Super Admin can create, edit, activate, and deactivate Cashier employee accounts using the existing form and temporary-password process. No Cashier account was created in the active database; the isolated browser suite used synthetic accounts only.

Reviewed the latest relevant reports before deployment:

- [Phase 3 — Accounting and Cashier Implementation](PAYMENT_PHASE_3_ACCOUNTING_AND_CASHIER_IMPLEMENTATION_REPORT.md): original staged Cashier UI, account integration, and migration 035.
- [Phase 3.1 — Final Acceptance and Deployment Readiness](PAYMENT_PHASE_3_1_FINAL_ACCEPTANCE_AND_DEPLOYMENT_READINESS_REPORT.md): 90 isolated acceptance assertions passed; Phase 3.1 was complete and the active application/database remained unchanged.
- This Phase 3.2 report and the [Phase 2.3 migration 034 deployment report](PAYMENT_PHASE_2_3_MIGRATION_034_DEPLOYMENT_REPORT.md): migration deployment checks and backup/restore procedure.

The Phase 3.1 report confirms the former staging activity is complete. Its original full Phase 3 patch was not used because it contains an `.env` secret hunk and replaces Accounting workflow code. A sanitized, narrowly scoped Phase 3.2 patch was generated and reviewed instead.

## Deployed application changes

The following application files were deployed:

- `app/auth.php` — adds the Cashier dashboard to the existing employee role redirect map. The current temporary-password session handling was preserved.
- `app/cashier_schema.php` — checks migration readiness and reads the default-disabled `CASHIER_FINANCIAL_WORKFLOW_ENABLED` flag.
- `app/cashier_preview.php` — provides read-only access to existing Accounting assessment data.
- `superadmin/management.php` — adds Cashier immediately after Accounting in the existing Role dropdown and permits editing an existing Cashier account.
- `superadmin/management_action.php` — allows the existing `save_user` validation and password workflow to create Cashier accounts after the Cashier schema is available. Existing activation/deactivation handling is reused.
- `cashier/cashier_dashboard.php`, `cashier/assessment_queue.php`, and `cashier/components/cashier_sidebar.php` — reuse the staged dashboard/sidebar design and render actual existing assessment/payment data read-only.
- `.env.example` — documents `CASHIER_FINANCIAL_WORKFLOW_ENABLED=0`.
- `.env` — explicitly sets `CASHIER_FINANCIAL_WORKFLOW_ENABLED=0`; the file remains ignored and was not included in the deployment patch.
- `assets/database/migrations/035_cashier_role_and_assessment_forwarding.sql`, `assets/database/schema/current_schema.sql`, and `assets/database/documentation/MIGRATION_HISTORY.md` — record migration 035 and the deployed schema.

No new Cashier financial action handler was deployed. Every POST to the Cashier assessment queue is rejected server-side with HTTP 403, including a valid-CSRF direct POST. The queue exposes no publish or return forms. Existing `app/group_accounting.php`, Accounting assessment/payment pages, and `workflow.php` were unchanged by this deployment. No changes were made to official approval roles, PAOS signatories, or the existing Accounting formulas and workflow.

The form layout, fields, colors, and stylesheets were preserved. No new stylesheet was deployed. Cashier preview figures come from existing database records; no sample payment statistics were added.

## Sanitized patch

The reviewed patch is stored outside the website root at:

`/home/kean/.local/share/evsu/phase3_staging/PAYMENT_PHASE_3_2_CASHIER_ACCOUNT_UI_PREVIEW_DEPLOYMENT.patch`

SHA-256: `b265c08268b38a541a671eb898a0f83a4ce14cb2370dad64a3ef5647595d8639`

The patch passed `patch --dry-run -p1` before deployment. It contains no `.env`, credentials, Accounting workflow replacement, or Phase 4 implementation.

## Active database deployment and safety evidence

- Target identity: `evsu_petition_system`.
- Before migration: marker 34; `users.role` did not contain `cashier`; required tables/columns existed; `users` and `group_assessments` used InnoDB; workflow-event table was absent.
- Migration 035: **applied**. The active schema is marker 35, `users.role` contains `cashier`, and `group_assessment_workflow_events` is InnoDB with both expected indexes and both foreign keys. The new event table has zero rows.
- Historical preservation: all 56 pre-existing business-table full-row fingerprints matched after migration. The 25 pre-existing schema marker rows were preserved and marker 35 was added. The official `petition_approvals.approval_role` enum remains unchanged and excludes Cashier.
- MariaDB `read_only` was enabled before the encrypted backup and held through migration. It was restored to its original `OFF` state after post-migration verification. The event scheduler was `OFF`; the captured pre-migration process review found no application database clients.
- Apache stop was not independently verified before migration 035. Apache was running and serving the project during the final localhost checks; an unprivileged `lampp startapache` attempt reported that root is required. MariaDB `read_only=ON` was held through backup and migration, and the pre-migration process review found no application database clients. The database maintenance control passed, but the Phase 2.3 Apache-stop control is recorded as unverified rather than passed.

### Backup and restore rehearsal

- Encrypted backup: `/home/kean/.local/share/evsu/migration_backups/phase32_035_20261204_kb9Qx7/evsu_petition_system.sql.gz.gpg`
- SHA-256: `f36816cba9cf66930968698a219689e2dd48006eac14f36daddc2da384788a23`
- Backup directory, dump, manifest, fingerprint file, and separate encryption key use mode 0700/0600 as appropriate. The key is stored separately at `/home/kean/.local/share/evsu-deployment-keys/phase32_035_20261204_kb9Qx7.key`; the key contents are not included here or in the patch.
- GPG decryption and `gzip -t` passed.
- Restore rehearsal into a unique private recovery schema matched all **57 base-table fingerprints** and schema marker 34. The recovery schema was removed after checking its identity and matching fingerprints.

## Isolated authenticated browser acceptance

The browser run used a fresh synthetic database clone at marker 34, applied migrations 034 and 035 to that clone, and served the current worktree snapshot on loopback-only test ports. The runtime database user could not access `evsu_petition_system`; mail was captured locally; no production credentials or records were used. The synthetic database and runtime account were removed after production table fingerprints were rechecked.

**67 PASS, 0 FAIL** assertions covered:

- Cashier appears directly after Accounting in the existing Role dropdown.
- Super Admin creates a Cashier through the existing account form; the account receives role `cashier` and a required temporary password.
- Super Admin edits the Cashier account without role escalation, deactivates it, confirms normal login is rejected, then reactivates it.
- Cashier signs in through Employee Login, is forced to replace the temporary password, and reaches `/cashier/cashier_dashboard.php`.
- Cashier dashboard, sidebar, and read-only queue render. Existing assessment and payment records are shown without new sample statistics.
- Accounting and Student roles cannot access Cashier routes. Cashier cannot access Accounting assessment/payment pages, Super Admin rate authority, or official approval routes.
- With `CASHIER_FINANCIAL_WORKFLOW_ENABLED=0`, a direct Cashier financial POST returns HTTP 403 and leaves assessment, payment, and handoff-event row counts unchanged. The Cashier UI has no publication/return controls.
- The existing Accounting page successfully published a synthetic assessment without adding any Cashier handoff events. Accounting manual receipt verification and the existing Department Head → Accounting → Campus Director → VPAA → President approvals passed. PAOS V1–V6, final notification, and existing document access checks also passed.

Browser results are saved in [browser-results.json](screenshots/payment_phase3_2/browser-results.json). Representative sanitized synthetic screenshots:

![Super Admin Cashier account](screenshots/payment_phase3_2/phase3-cashier-account-created.png)

![Cashier dashboard and sidebar](screenshots/payment_phase3_2/phase3-cashier-dashboard.png)

![Read-only Cashier assessment queue](screenshots/payment_phase3_2/phase3_2-cashier-assessment-queue.png)

Additional synthetic approval screenshots and the generated test PDF are in `docs/screenshots/payment_phase3_2/`.

## Actual localhost verification

The deployed application was checked at the actual local XAMPP URL after migration and code deployment:

- `GET http://localhost/SMART-PETITION-BACKUP/` — HTTP **200**.
- `GET http://localhost/SMART-PETITION-BACKUP/employee/employee_login.php` — HTTP **200**.
- Anonymous `GET http://localhost/SMART-PETITION-BACKUP/cashier/cashier_dashboard.php` — HTTP **303** to Employee Login, confirming the route remains authenticated.
- PHP syntax checks passed for all deployed PHP files and the existing Employee Login, Accounting, and approval files.

The deployment was not signed into using a real Super Admin or newly created Cashier account. Create the desired account through Super Admin → User Management → Add Employee Account, then use Employee Login to inspect the dashboard. The isolated authenticated browser suite verifies the same account and login flow with synthetic identities.

## Remaining limitations

- PayMongo, GCash, Group Payment Certification, assessment forwarding, Cashier publication, and Cashier financial mutations remain disabled or unimplemented. Phase 4 was not started.
- No real Cashier account was created; the active database contains no synthetic deployment account.
- No active Super Admin session was used for a real-account browser screenshot. Localhost home/login/auth-gate smoke checks passed, and authenticated account/UI screenshots come from the isolated synthetic browser run.
- The source tree contains unrelated pre-existing user edits. They were preserved; the deployment patch changed only the listed Cashier/schema files and `.env` feature flag.

## Final status

**Migration 035 and the Cashier account/read-only preview deployment are complete.** Super Admin can create and manage a Cashier account; Cashier authentication redirects to the dashboard; routes are server-authorized; the financial feature flag is `0`; legacy Accounting and approval code remains intact; isolated browser acceptance and actual localhost smoke checks passed.

## Post-deployment sidebar verification

Visual review of the deployed preview showed that the Cashier sidebar links could render white-on-white, and the active link did not use the employee theme's active-state class. The issue was confined to the Cashier preview presentation. Stylesheet order in `cashier/cashier_dashboard.php` and `cashier/assessment_queue.php` now lets the employee theme take precedence, and `cashier/components/cashier_sidebar.php` uses the existing `is_active` class. No business logic, route authorization, financial workflow, or shared design system was changed.

The corrected current application tree was served only on loopback against an isolated synthetic database with `CASHIER_FINANCIAL_WORKFLOW_ENABLED=0`. Focused browser verification: **2 PASS, 0 FAIL** — dashboard sidebar text/background/active colors render correctly; the assessment-queue link is visible and active on that page; and no financial mutation controls appear. PHP syntax checks passed for all three affected PHP files. These are supplemental assertions, separate from the 67-assertion acceptance run above.

![Verified Cashier dashboard sidebar](screenshots/payment_phase3_2/phase3-cashier-dashboard-sidebar-verified.png)

![Verified Cashier queue sidebar](screenshots/payment_phase3_2/phase3_2-cashier-queue-sidebar-verified.png)

Screenshot SHA-256 values: dashboard `b1aef54e3ca6ea89410d5d485dac1d4be65813e4bc4cd6f4b2ab93f290cfcbaa`; queue `d12df96b25e265c30cfc1ef384caeda0fe605ed65b1ccbc12910010d7615cd87`. The equivalent full-resolution evidence is retained in private Phase 3.2 evidence storage.

## Secure account creation and credential handling

To create the desired account, sign in as an authorized Super Admin, open **User Management → Add Employee Account**, choose **Cashier** (listed after Accounting), complete the employee details, and set the required temporary password through the existing form. Save the account, then sign in through **Employee Login** using the new credentials; the first login requires a password change. Do not send temporary passwords in chat or email. No real Cashier account was created during deployment.

The superseded private staging patch contains secret-bearing environment material and must not be applied or shared. Rotate any credentials that were present in that old patch—database login, SMTP relay, and OCR/external-service API token, where configured—through the owning local/provider interfaces; then update only the protected local secret store or ignored `.env`, revoke the old values, and verify the application and test mail sink. Never put replacement values in a patch, report, shell history, or chat. This phase did not disclose or rotate credential values. The sanitized patch remains the only approved patch artifact, with SHA-256 recorded above.

## Final verification addendum

The focused UI correction was made after the initial deployment report was generated. Current local Cashier dashboard and queue PHP files pass syntax checks, and the two isolated browser assertions above pass. The active Cashier financial feature flag remains `0`; no production database writes were performed for this correction. The local site and Employee Login were already returning HTTP 200, and unauthenticated direct Cashier dashboard access was redirecting to Employee Login (HTTP 303) in the recorded localhost smoke checks. Migration 035 was already present at schema marker 35 before this addendum; it was not rerun. Apache was not restarted as part of this visual-only correction.

The user-facing next step is personal inspection of the deployed preview. Keep all Cashier financial workflow mutations disabled until that review and separate authorization.
