# Forced Employee Password Change Improvement Report

**Date:** 2026-12-02  
**Scope:** Super Admin-issued temporary passwords for employee accounts only.

## Summary

Employees who sign in with a temporary password recorded as issued by a Super Admin now receive a short-lived, server-side password-change grant. They land directly on Change Password, where only New Password and Confirm New Password are shown. The page warns once, focuses the New Password field, and Cancel performs a CSRF-protected logout. Voluntary password changes continue to require Current Password.

The permanent employee password policy remains unchanged: 12–72 characters, with uppercase, lowercase, number, and special character; confirmation must match. The new password cannot match the current/temporary password. Password updates are hashed and update the credential version; only a successful atomic update clears the forced-change flag and restricted grant.

## Modified files

- `app/auth.php` — creates a 10-minute restricted grant after successful authentication only when the employee’s current credential version matches the latest issuance audit entry made by an account whose role is Super Admin; binds grant to employee ID and credential version; expires/revokes invalid grants and keeps mandatory-change route protection.
- `app/change_password.php` — bypasses Current Password verification only for a valid restricted grant; keeps rate limiting and permanent policy; rejects temporary-password reuse; conditionally updates the matching credential version, clears the flag only on successful update, invalidates the grant, and regenerates the session ID.
- `employee/employee_changepass.php` — conditionally omits Current Password only in the restricted flow; adds the single administrator-issued warning, autofocus, and CSRF logout Cancel; normal change retains the current-password field and behavior.
- `assets/css/employee_changepass.css` — reduces vertical spacing for the restricted form and styles its notice while retaining the existing page design.
- `tests/employee_password_policy_isolated.php` — disposable isolated database and HTTP-flow coverage, including checking that the restricted session contains no plaintext temporary password.
- `tests/employee_password_reset_http_checks.php` — HTTP assertions for the restricted page, expiry, cancel logout, password update, and voluntary-change behavior.

No schema migration was executed. No student authentication, PaddleOCR, Curriculum/Prerequisite Management, PAOS, Accounting, payment, or approval workflow files were changed for this task.

## Authentication and security controls

- A restricted grant is established only after successful employee authentication, based on a server-side issuance audit record associated with the employee’s current `auth_version`; it is not based on URL parameters, hidden inputs, or client-side flags.
- The session grant contains employee ID, credential version, issue time, and 10-minute expiry. It contains no plaintext password. Every validation checks the employee identity, role, mandatory-change state, credential version, expiry, and Super Admin issuance record.
- Invalid/expired grants are removed and require login again. Protected employee routes remain blocked while `must_change_password` is set.
- The restricted update still uses CSRF protection, password-change rate limiting, secure password hashing, confirmation, and the existing strict permanent policy. It rejects reuse by verifying the proposed password against the current hash.
- A successful update conditionally increments `auth_version`, clears `must_change_password`, removes the restricted grant, and regenerates the session ID. A reset invalidates older sessions through the credential version.
- Voluntary Account Settings password changes still verify Current Password. Employee, student, and Super Admin permanent password requirements were not relaxed.

## Screenshots

Before — existing forced-change page included Current Password:

![Before: forced employee password change](screenshots/temporary_employee_change_password_gate.png)

After — authenticated restricted flow, desktop:

![After: forced employee password change desktop](screenshots/forced_employee_password_change_after_desktop.png)

After — authenticated restricted flow, mobile:

![After: forced employee password change mobile](screenshots/forced_employee_password_change_after_mobile.png)

## Actual validation results

- `LOGIN_TEST_DB_USERNAME=root LOGIN_TEST_DB_PASSWORD='' php tests/employee_password_policy_isolated.php` — **PASS, 48 isolated employee-password checks**. The script created and removed its temporary database and HTTP server.
- The checks covered temporary-password login and immediate redirect, omission of Current Password, single warning and autofocus, direct dashboard blocking, no plaintext temporary password in session data, invalid/expired session requiring reauthentication, CSRF logout on Cancel, successful password update, temporary/old password rejection, flag clearing, normal password-change current-password verification, unchanged strict permanent policy, credential/session invalidation, rate limiting, and unauthorized reset restrictions.
- Authenticated Playwright MCP — **PASS**. The restricted page showed only New Password and Confirm New Password, the exact administrator-issued warning, the existing permanent-password requirements and visibility controls, focused New Password, and secure Cancel. Browser console: **0 errors, 0 warnings**.
- PHP syntax checks — **PASS** for the two application files, employee page, and two test files.
- `git diff --check` — reports one trailing-whitespace line at line 1 of `assets/database/schema/current_schema.sql`, outside this task’s modified-file scope. No source change was made to that file for this task.

## Remaining limitations

- The restricted password-change grant expires after 10 minutes; after expiry the employee must sign in again with the temporary credential.
- The existing schema does not provide a temporary-credential expiration timestamp. No schema change or migration was made; this flow enforces short-lived restricted access, not a new credential-expiration policy.
- Browser verification used a disposable authenticated test account and isolated test database. It does not establish behavior for every deployed role/account configuration.

## Report copy integrity

The copy at `/home/kean/Documents/EVSU_Knowledge/04 - Development/FORCED_EMPLOYEE_PASSWORD_CHANGE_IMPROVEMENT_REPORT.md` is byte-identical to this report. SHA-256 is recorded in the delivery message after both copies are written.
