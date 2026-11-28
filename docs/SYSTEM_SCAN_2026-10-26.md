# Project scan - 26 October 2026

> **Historical-record note (2026-11-26):** this dated report is preserved as
> written, including pre-reorganization SQL filenames and line numbers. The
> current locations are `assets/database/schema/current_schema.sql`,
> `assets/database/legacy/v2_schema_proposal.sql`, and
> `assets/database/legacy/legacy_schema.sql`. See
> `assets/database/documentation/MIGRATION_HISTORY.md`.

The project has an authentication and petition-submission foundation, but the end-to-end petition workflow remains incomplete. The normal submission form is blocked by a missing CSRF token. The principal findings in [the 18 October audit](SYSTEM_AUDIT_2026-10-18.md) remain applicable to the inspected source.

This scan changes no application code, configuration, or database records. This report is the only added project file.

## Scope and validation

- Inventory before this report: **228 files**, including **102 runtime files** under `.runtime/` and **126 other files**. Runtime database files and logs were inventoried, not opened as application source or audited for their stored contents.
- All **106 first-party source files** were included in static scanning: **56 PHP, 13 JavaScript, 34 CSS, and 3 SQL**. Backend controllers, authorization, uploads, data queries, role-page integration, and JavaScript behavior received focused review.
- Configuration and documentation were inspected, including `.htaccess`, `.env.example`, `.gitignore`, `.vscode/launch.json`, database documentation, and the earlier audit. No applicable `AGENTS.md` was found in the checked project/ancestor locations.
- All **59 PHP files passed `php -l`**, including the three vendored PHPMailer source files. Syntax success does not establish workflow correctness.
- Static form scan found **one POST form without CSRF**. Static local link/form scan found **five nonexistent PHP targets**, listed below.
- Isolated PHP CLI probe invoked the real bootstrap with a submission-shaped POST lacking a token: **HTTP 419**. A separate valid-token control passed bootstrap. Neither probe accessed the database.
- All 34 stylesheets were scanned for local `url(...)` references and duplicate contents: no missing CSS-referenced local assets; three exact-duplicate groups. Basic brace counts balance, which is not a CSS parser or browser validation.
- PHPMailer identifies itself locally as **7.1.1**. Dependency scope was metadata, syntax, and application integration; no advisory lookup or comprehensive third-party security audit was performed.
- No database import, authenticated browser workflow, live SMTP delivery, payment transaction, concurrency test, or visual/accessibility certification was performed. There is no application regression suite: `tests/smtp_server.php` is a local SMTP sink.

## Confirmed findings

Priority: **P1** blocks a core workflow or materially misrepresents its data; **P2** is a functional, configuration, or maintenance issue. These priorities describe this implementation, not a confirmed university policy.

### 1. P1 - Student petition submission lacks a CSRF token

Evidence: `student/student_apply.php:70`, `app/bootstrap.php:28`, `app/bootstrap.php:43`.

The petition form contains no `csrf_field()`. The logout form's token belongs to a separate form and is not submitted with the petition. Bootstrap rejects the request before the submission handler runs. The isolated probe reproduced status 419.

Correction: include the token inside the petition form, then verify an authenticated submission persists the petition, membership, document metadata, and private document.

### 2. P1 - Document review and approval progression are missing

Evidence: `app/petition_detail.php:8`, `app/petitions.php:50`, `assets/database/schema.sql:106`, `assets/database/schema.sql:115`.

Detail pages display records and document downloads, but there is no verification/rejection handler for documents and no approval initialization or decision handler. First-party PHP contains no writer for these review decisions or subsequent petition/group status transitions. Executive pages use an unpopulated `$subject_summary`, fixed zero counters, and inactive Open controls.

Correction: implement the agreed review and approval order, with reviewer scope checks, remarks, transaction-protected decisions, status history, and correction handling.

### 3. P1 - Minimum petitioner count is displayed but does not govern progression

Evidence: `app/petitions.php:50`, `app/petitions.php:72`, `app/petitions.php:78`.

The application snapshots a minimum count but has no eligible-member threshold evaluation. Displayed counts include pending and under-review submissions without verified evidence. They cannot be treated as a verified eligible count.

Correction: define eligibility and evaluate the threshold after review or membership changes, using consistent transaction boundaries.

### 4. P1 - Assessment issuance and payment processing are not implemented

Evidence: `accounting/accounting_assessments.php:101`, `accounting/accounting_payment.php:109`, `app/petitions.php:82`.

Accounting templates have no corresponding data loaders or handlers for fee calculation/issuance and payment verification. Student pages only read existing assessment/payment records. The payment form points to a nonexistent endpoint.

Correction: implement the approved fee calculation, issued assessment snapshots, payment recording/verification, balances, duplicate protection, and downstream progression.

### 5. P1 - Total Fee and My Share use the same individual amount

Evidence: `app/petitions.php:82`, `student/student_payment.php:91`.

Both columns alias `fee_assessments.amount`, which belongs to an individual petition. The query supplies no separate class/group total. The current labels imply a distinction the data does not support.

Correction: provide the actual group total and student share, or change the labels to match the stored meaning. Expose paid amount and remaining balance for partial payments.

### 6. P1 - Faculty and subject maintenance routes are missing

| Referencing file | Missing target |
| --- | --- |
| `accounting/accounting_payment.php:109` | `accounting/process_payment.php` |
| `department_head/departHead_instructors.php:100` | `department_head/edit_instructor.php` |
| `department_head/departHead_instructors.php:136` | `department_head/add_instructor_process.php` |
| `department_head/departHead_subjects.php:131` | `department_head/process_add_subject.php` |
| `department_head/departHead_subjects.php:170` | `department_head/process_edit_subject.php` |

The canonical schema also lacks faculty profiles/assignments. Student and department queries return `NULL AS instructor`. The department dashboard's named instructors, rates, and loads are sample HTML.

Correction: implement the underlying model and scoped handlers before presenting these controls as operational.

### 7. P1 - Administrative maintenance and academic setup lack web handlers

Evidence: `superadmin/admin_user_management.php:212`, `superadmin/admin_subject_management.php:239`, `assets/js/admin_user.js`, `assets/js/admin_subject.js`, `app/petitions.php:4`.

Admin user/subject rows are static. The associated scripts only open and close add modals; save/update/delete operations are not connected. CLI account provisioning exists, but there is no implemented administrative process for the academic records that subject availability requires: departments, programs, terms/windows, mappings, offerings, and verified enrollments.

Correction: connect validated maintenance/import operations to the canonical model and preserve historical records through deactivation where appropriate.

### 8. P1 - Database variants cannot be substituted for one another

Evidence: `tools/setup.php:14`, `assets/database/schema.sql`, `assets/database/schema_v2.sql`, `assets/database/README.md:3`.

| Schema | Tables | Relationship to current PHP |
| --- | ---: | --- |
| `schema.sql` | 21 | Installer input and current application contract |
| `schema_v2.sql` | 24 | Separate proposal with incompatible table/field meanings |
| `schema_legacy.sql` | 14 | Older design and different database name |

The v2 proposal lacks current dependencies including `users.auth_version`, `student_otps`, `auth_rate_limits`, `petition_groups`, and `fee_assessments`. It treats petitions as shared groups, while current PHP treats them as individual submissions. The database README describes `schema.sql` as the original design, which obscures the actual installer contract. No migration is supplied.

Correction: identify the canonical schema in setup documentation and use an explicit reviewed migration for any model change.

### 9. P2 - Dashboards, logs, reports, and workflow tracking show placeholders

Evidence: `superadmin/admin_report.php:93`, `superadmin/admin_logs.php:112`, `superadmin/admin_workflow.php`, `department_head/departHead_reports.php`, and executive/accounting dashboards.

Examples include fixed report totals (124 petitions, 86 approved), hardcoded audit-log rows, a fixed workflow timeline, and zero/empty dashboards without loaders. Department reports contain sample per-subject rows. These screens cannot establish actual system status.

Correction: replace sample values with scoped, term-aware queries and actual audit history; connect report/export controls where required.

### 10. P2 - Shared admin JavaScript accesses absent elements

Evidence: `assets/js/admin_dropdown.js:38`, `assets/js/admin_dropdown.js:41`, `superadmin/admin.php:145`.

The DOMContentLoaded callback calls `.classList` on `petitionManagementMenu` without checking whether the element exists. Several pages load the script without the expected menu IDs, including the admin dashboard. That callback will throw on those pages; this does not mean all other page scripts necessarily stop.

Correction: guard optional elements or initialize the menu only on pages that contain it.

### 11. P2 - Password requirements disagree between browser and server

Evidence: `assets/js/password_validation.js:18`, `employee/employee_changepass.php:46`, `app/change_password.php:9`.

The browser advertises eight characters plus character classes. The backend accepts 12-72 bytes and does not impose those class checks. A password labeled strong by the browser can be rejected by the server. The error describes characters even though `strlen()` counts bytes. Recovery is an instruction to contact an administrator, without an implemented admin reset operation.

Correction: align policy, units, messages, and validation, and implement the chosen recovery process.

### 12. P2 - Development launch omits the protective router

Evidence: `.vscode/launch.json:31`, `tools/dev_router.php:1`, `.htaccess:1`.

The supplied built-in-server launch does not pass `tools/dev_router.php`. That leaves the router's sensitive-path restrictions unused in this launch mode. Apache configuration and actual exposure were not tested; this is a configuration risk, not proof of an observed leak.

Correction: wire the router into the development launch and verify path restrictions in the intended serving environment.

### 13. P2 - Setup and validation are incomplete

Evidence: `.env.example`, `app/config.php:24`, `tools/setup.php:13`, `README.md`, `tests/smtp_server.php`.

There is no local `.env`, and the installer references a missing `docs/SETUP.md`. A separately configured Apache process could still provide environment settings; the checkout alone does not establish the live server's state. The README is only a title/image. The test directory has no regression assertions.

Correction: document reproducible configuration, installation, account/academic provisioning, private uploads, SMTP, backups, and verification. Add meaningful coverage for authorization, OTP lifecycle, submission, and the eventual approval/payment workflow.

## Additional gaps and limits

- Most search/status/pagination controls are not connected. Department badge comparisons use display phrases such as `FULLY APPROVED` while the schema stores values such as `approved`.
- Notification read state is only a DOM change. No persistent notification backend exists in the canonical schema.
- Withdrawal, document correction, resubmission, and class activation have no implemented workflow. Faculty/Cashier/Registrar appear in UI concepts but are absent from canonical roles; whether separate roles are required needs confirmed policy.
- OCR is not implemented; the current upload message correctly states this. Its absence is only a requirements gap if OCR is in scope.
- Clickable `div` elements and incomplete modal focus handling warrant keyboard/accessibility review. No browser accessibility assessment was performed.
- Exact duplicate CSS groups: `admin_approved.css` / `admin_pending.css` / `admin_rejected.css` / `superadmin_petition_management.css`; `campusdirector_dashboard.css` / `president_dashboard.css` / `vicepresident_dashboard.css`; `employeelogin.css` / `superadmin_login.css`.

## Safeguards present in the source

The implemented backend uses prepared statements, password hashing, role and ownership checks, department-scoped document access, central POST CSRF validation, expiring hashed OTPs, database-backed rate limits, session regeneration/version checks, transactional submission, uniqueness constraints, upload MIME/size checks, random private filenames, and authorized downloads. These are source observations, not an end-to-end security certification.

## Suggested implementation order

1. Fix the petition form token and document the canonical setup; verify a real authenticated submission.
2. Implement evidence/eligibility review and the eligible-member threshold.
3. Implement the agreed approval order, faculty assignment, and status history.
4. Implement fee issuance, payment verification, and final class processing according to confirmed policy.
5. Connect administrative maintenance, real dashboards/reports/logs, notifications, and lifecycle actions.
6. Align remaining UI behavior and run end-to-end acceptance tests.
