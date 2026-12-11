# Demo Campus Director Account Creation

Date: 2026-12-03 (Asia/Manila)

## Actual status

**Awaiting Super Admin authentication; no account was created or changed.** The user has explicitly authorized employee number `DEMO-CD-02`, username `demo.director02`, email `demo.director02@example.test`, name Demo Campus Director, role `campus_director`, active status, and Computer Department scope (`department_id=1`). The previous availability checks remain recorded below. No credential has been generated or disclosed.

## Focused findings

- [Super Admin employee creation](../superadmin/management.php) posts to [the existing authenticated handler](../superadmin/management_action.php), action `save_user`. The handler requires a signed-in Super Admin and valid CSRF token, creates the user and employee in one transaction, hashes the password with `PASSWORD_DEFAULT`, sets `must_change_password=1`, and records `employee_temporary_password_issued` with credential version 1. The user table defaults new accounts to active.
- [Temporary-password validation](../app/temporary_employee_password.php) rejects weak and predictable passwords. The inspected creation UI and service accept an initial password; they do not include an automatic password generator. A cryptographically random temporary credential must be supplied through this existing issuance path, with its one-time display confined to the authorized local interface or terminal.
- [Employee authentication](../app/auth.php) validates the issued credential and permits a restricted password-change session when the Super Admin issuance audit matches. [Password change](../app/change_password.php) enforces a different strong password before normal dashboard access.
- [The existing workflow](../app/petitions.php) maps `campus_director` to approval sequence **3**. No workflow change is required.
- Director Employee ID **4**, User ID **5**, remains active with role `campus_director`, employee number `DEMO-EMP-004`, and **NULL department_id**. The [Campus Director dashboard](../campusdirector/campusdirector_dashboard.php) applies department filtering only when a department is assigned; copying this NULL value would provide broad access.
- Both CCNA 323 (subject ID 12) and CCNA 313 (subject ID 15) belong to **Computer Department, department ID 1**. The user has now expressly confirmed this scope for the new account. No unrestricted scope was assigned.
- Employee number `DEMO-CD-02` was checked and is available for the required new employee profile.

## Verification performed

- Connected read-only to the active database using the XAMPP MySQL binary and `/opt/lampp/var/mysql/mysql.sock`.
- Checked username/email collisions, Employee ID 4, department relationships, active Super Admin availability, relevant user/employee schema defaults, and approval-step mapping.
- Opened the actual localhost Super Admin account-management URL with Playwright. It redirected to Employee Login; a signed-in Super Admin session is unavailable. No authentication was bypassed.
- On continuation, reused the completed investigation and opened the actual localhost account-management URL again with Playwright. It still redirected to Employee Login. Requested manual Super Admin login through the user-input interface. Department selection and employee number are now authorized; authentication remains pending.
- Account creation, new-account authentication, mandatory password-change completion, and authenticated Campus Director dashboard access **have not been performed and are not claimed as passing**.

## Changes and integrity

Only this report and its identical requested external copy were created. No database writes, schema changes, account edits, existing password resets, or workflow changes were performed. Employee ID 4 was not modified. No plaintext passwords appear in either report.

## Required next actions

1. Sign in as Super Admin in the opened Playwright localhost Employee Login page and notify the agent that login is complete. Do not send credentials in chat. This is the only outstanding prerequisite for creation.
2. Create the authorized account using the existing Add Employee Account form and secure temporary-password issuance path, display its generated temporary password once locally, and verify committed role, status, department ID 1, and issuance audit.
3. Verify authentication with the issued credential and the required password-change redirect. Leave the issued temporary password usable for the user's manual login; the user completes the mandatory change through the normal interface before dashboard access. Update both report copies with actual results.

Rollback: no account or application rollback is required because creation has not occurred.
