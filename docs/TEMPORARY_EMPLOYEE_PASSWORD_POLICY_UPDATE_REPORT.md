# Temporary Employee Password Policy Update Report

**Date:** 2026-12-02  
**Scope:** Super Admin temporary employee password creation/reset and employee first-login password change.

## Authentication report review

Reviewed the Obsidian vault copy of `EVSU_FULL_SYSTEM_ARCHITECTURE_AUDIT.md` and the repository reports `SYSTEM_FUNCTIONAL_TEST_REPORT.md`, `AI_RESTORATION_HANDOFF.md`, and `SYSTEM_AUDIT_2026-10-18.md`. Those reports describe the shared role gate, `must_change_password`, `auth_version` session invalidation, password hashing, and login rate limiting. The vault reports no connected Codex document session was available; the local Obsidian vault files were read directly.

## Modified files

- `app/temporary_employee_password.php` — added the temporary-only policy and common/predictable password denylist.
- `app/login_employee.php` — temporary-password accounts now redirect directly to Change Password after successful login.
- `app/auth.php` — unchanged; existing server-side forced-change gate remains active for protected employee routes.
- `app/change_password.php` — unchanged; permanent password policy, current-password verification, reuse prevention, hashing, and forced-flag update remain intact.
- `superadmin/management_action.php` — applies the temporary policy to employee reset, employee account creation, and instructor account creation; retains the strict Super Admin policy; requires matching confirmation.
- `superadmin/management.php` — updates reset and creation controls, requirements text, and blocklist data for client validation.
- `assets/js/admin_reset_password.js` and `assets/js/admin_temporary_password.js` — validates length, byte limit, denylist/predictable patterns, and confirmation before submission.
- `assets/css/superadmin_management.css` — retains the modal design with a maroon header and white, high-contrast title and close control.
- `tests/employee_password_reset_http_checks.php` and `tests/employee_password_policy_isolated.php` — added isolated backend, login/session, and policy coverage.
- Screenshots: `docs/screenshots/temporary_employee_password_modal_desktop.png`, `docs/screenshots/temporary_employee_password_modal_mobile.png`, and `docs/screenshots/temporary_employee_change_password_gate.png`.
- This report is also copied to `/home/kean/Documents/EVSU_Knowledge/04 - Development/TEMPORARY_EMPLOYEE_PASSWORD_POLICY_UPDATE_REPORT.md`.

`superadmin/management.php` already contained unrelated uncommitted layout/sidebar edits before this task; those were preserved. `employee/employee_changepass.php` also had unrelated pre-existing theme/sidebar edits and was not changed in this task. No PaddleOCR, curriculum, prerequisite, PAOS, accounting, payment, or approval workflow files were changed. No schema or migration file was changed, and no migration was executed.

## Security behavior

- Super Admin temporary employee passwords must be nonempty, at least 8 characters, at most 72 characters and at most 72 bytes. Character classes are optional. The password and confirmation must match.
- A shared server/browser denylist rejects common passwords and predictable variants, including normalized blocked words, repeated characters, and common numeric/alphabetic sequences.
- Employee and instructor temporary passwords are still stored using `password_hash(..., PASSWORD_DEFAULT)`. The reset audit event contains no password value.
- Reset increments `auth_version`, invalidating prior sessions, and sets `must_change_password=1`. Employee login now directs that account to Change Password. `require_role()` continues blocking protected routes until the flag is cleared.
- The change-password handler still requires the current password, rejects reuse, enforces the existing 12-character mixed-class permanent policy, stores a secure hash, increments `auth_version`, and clears `must_change_password` only as part of a successful update.
- Employee login's existing database-backed IP/account rate limits are unchanged.
- Super Admin account passwords remain subject to the existing strict policy. Student and permanent employee policies were not weakened.

### Expiration and compromised-password coverage

The current `users` schema has `must_change_password`, generic `created_at`/`updated_at`, and no temporary-password timestamp or expiration field. `updated_at` changes for unrelated account edits, so it cannot safely represent a temporary-password deadline. No 24-hour expiry was added because that requires reliable timestamp persistence; no unauthorized schema migration was run.

The denylist catches common and predictable known-compromised choices locally but is not a complete check against all breached-password corpora. No external breached-password service or corpus is configured. Comprehensive breach checking and 24-hour expiry remain limitations.

## Actual test results

- `LOGIN_TEST_DB_USERNAME=root LOGIN_TEST_DB_PASSWORD='' php tests/employee_password_policy_isolated.php` — **38 checks passed** against a randomly named database created from the checked-in current schema and dropped by the test harness. No migrations ran. Coverage included lowercase-only temporary password acceptance; empty, short, common/predictable, and over-72-byte rejection; confirmation mismatch; account creation; strict Super Admin password policy; secure hashing; forced redirect; direct dashboard blocking; session invalidation; permanent policy and reuse; flag clearing; audit contents; and employee login rate limiting.
- Authenticated Playwright MCP on the isolated test server — Super Admin login, reset modal, client-side acceptance/rejection checks, mobile modal viewport, and an employee's direct Change Password landing page were verified. No JavaScript console errors were reported.
- `php -l` — all changed PHP and test files passed.
- `node --check` — both changed JavaScript files passed.
- `git diff --check` — passed for task source/test changes.
- Broader `tests/login_database.php` was also attempted on an isolated database but stopped in its unrelated student registration/email setup (`Registration mail missing`) after 64 checks. The focused employee-password suite completed successfully independently.

## Screenshots

### Super Admin reset modal, desktop

![Super Admin reset modal on desktop, showing maroon header and updated policy text](screenshots/temporary_employee_password_modal_desktop.png)

### Super Admin reset modal, mobile

![Super Admin reset modal at a mobile viewport](screenshots/temporary_employee_password_modal_mobile.png)

### Employee first-login password-change gate

![Authenticated employee lands on Change Password and sees the required-change notice](screenshots/temporary_employee_change_password_gate.png)

## Remaining limitations

- Temporary passwords do not yet expire automatically after 24 hours because there is no dedicated persisted expiry timestamp and no schema change was authorized.
- The local denylist cannot establish whether an arbitrary password appears in every current breach corpus.
- The broader student-inclusive login test stops on the unrelated registration email setup issue noted above; the isolated employee-specific suite passes all 38 checks.

## Copy integrity

The workspace and Documents report copies were compared byte-for-byte after writing. Their exact matching SHA-256 digest is provided with the completion summary; including a file's own digest inside that file would alter the digest.
