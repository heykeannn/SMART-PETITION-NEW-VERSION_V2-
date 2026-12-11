# Campus Director My Profile Implementation

Date: 2026-12-03 (Asia/Manila)

## Result

Implemented My Profile and a small, authorized department-correction flow. **37 authenticated Playwright checks and 17 database checks passed on isolated synthetic records.** No production account, department assignment, password, petition, payment, or PAOS record was changed during implementation/testing. No migration was needed.

## Features and authorization

- One shared **My Profile** link, with the existing profile-icon style, appears above Logout in the Campus Director dashboard, petition detail page, shared approval queue, and profile page. Existing header/dropdown and sidebar designs are retained.
- [My Profile](../campusdirector/my_profile.php) displays the existing default avatar, first/last names, email, username, employee number, role, assigned department, and active status. Existing generic profile field styles and the default image asset are reused.
- First and last names can be saved for the signed-in Director only. Email, username, employee number, role, status, identity and effective department are read-only. Crafted protected-field submissions are rejected server-side, rather than silently applied. No photo-upload/storage or email-verification subsystem was added.
- The department selector reads real `departments` rows, with no default selection or unrestricted/NULL option. Submitting a request leaves existing scope intact.
- Requests and decisions are append-only entries in the existing `audit_logs` table. A small **Department correction requests** card in Super Admin's existing employee-management page supplies **Apply department** and **Decline** controls; there is no separate approval module or database table.
- The existing authenticated, CSRF-protected Super Admin management endpoint applies the requested department from the stored request, revalidates the employee and department, locks the target, rejects duplicate/stale decisions, increments `users.auth_version`, and records the actual administrator and old/new departments. Other employee fields/passwords remain unchanged. Declining a request preserves scope and sessions.
- Applying a correction requires Director reauthentication through the existing auth-version mechanism. Subsequent requests read the newly committed employee department. Existing petition, queue, approval-service and PAOS scope checks remain in place.

## Files

New runtime files:

- [Profile service](../app/employee_profile.php)
- [Shared dropdown link](../app/campus_director_profile_link.php)
- [Campus Director profile page](../campusdirector/my_profile.php)
- [Super Admin request controls](../superadmin/components/employee_department_corrections.php)
- [Scoped profile styling](../assets/css/employee_profile.css)

Targeted edits:

- [Director dashboard](../campusdirector/campusdirector_dashboard.php), [petition detail](../campusdirector/view_petition.php), and [shared queue](../workflow.php): include the shared dropdown link only for Campus Directors.
- [Employee management](../superadmin/management.php) and [existing POST handler](../superadmin/management_action.php): load the service, display pending requests, and authorize review through the existing Super Admin flow.
- [Management styles](../assets/css/superadmin_management.css): narrowly scoped wrapping/layout rules for the new correction card only.

Added [authenticated browser test](../tests/test_campus_director_profile_browser.js) and [database checks](../tests/test_campus_director_profile.php). Unrelated working-tree changes were preserved. Authentication internals, approval routing, financial services, PAOS templates and student/prerequisite/OCR logic were not modified.

## Actual verification

Tests ran through XAMPP PHP/MariaDB against `evsu_director_profile_20261203` at `http://127.0.0.1:8097`, using synthetic employee accounts and separate private sessions/uploads. Accounting's normal services prepared an isolated paid, Accounting-approved group for the visibility check. No production approval or payment action was performed.

| Focused scenario | Actual result |
|---|---|
| Header My Profile navigation and Logout | PASS: actual clicks, one profile entry, successful logout and subsequent login redirect |
| Account values/default picture | PASS: correct names, identifiers, role, department and status; existing avatar loads |
| Authorized personal edits | PASS: first/last name changes persist after refresh |
| Protected self-modification | PASS: department, role, active status, target user ID, employee number and email POST overrides rejected |
| Department options | PASS: actual database options; nonexistent department rejected |
| CSRF and role authorization | PASS: missing CSRF returns 419; non-Director profile access and Director calls to the Super Admin handler return 403 |
| Pending request | PASS: no scope change; duplicate pending request blocked; department-1 petition and PAOS remain inaccessible to department-9 account |
| Super Admin Apply | PASS: real Apply button commits department 9 → 1; duplicate decision rejected; exact administrator audited |
| Session scope | PASS: old Director session redirected to login; unchanged password works; reauthenticated account reads department 1 |
| Corrected Stage 3 visibility | PASS: eligible Accounting-approved petition appears; detail/Approve control and PAOS become accessible without approving the petition |
| Decline | PASS: current department and active session preserved; review status recorded |
| Responsive UI | PASS: 390px layout has no horizontal page overflow; screenshots inspected |
| Database integrity | PASS: only intended synthetic profile/scope/version changes; passwords, privileges and other employees preserved; prior financial and PAOS snapshots/signatories/PDF hashes unchanged |

Results: [37 browser assertions](./screenshots/campus_director_profile/browser-results.json), [17 database assertions](./screenshots/campus_director_profile/database-results.json). PHP/JavaScript syntax checks and editor diagnostics passed. The active Apache profile URL returns the expected unauthenticated HTTP 303 login redirect; authenticated production acceptance was not performed.

Before/after fingerprints match across nine production account/workflow/financial/PAOS tables, including all `users` and `employees`. Employee 4 remains unchanged. The live `test_director` account (User 27 / Employee 14) is still active in department 9; its requested correction has **not** been submitted or applied by this task. Existing approved historical data remains untouched.

## Authenticated screenshots

- [Desktop profile](./screenshots/campus_director_profile/01_profile_desktop.png)
- [Mobile pending correction](./screenshots/campus_director_profile/02_profile_mobile_pending.png)
- [Super Admin Apply/Decline controls](./screenshots/campus_director_profile/03_superadmin_correction_review.png) — supplementary reverse request shown here was declined; no second scope change occurred.
- [Corrected profile](./screenshots/campus_director_profile/04_corrected_profile_desktop.png)
- [Profile dropdown above Logout](./screenshots/campus_director_profile/05_profile_dropdown.png)

All screenshots use authenticated synthetic accounts; they are not screenshots of the live user's production profile.

## Manual production use / remaining step

1. Sign in normally as `test_director`. Open the header dropdown → **My Profile**, or `http://localhost/SMART-PETITION-BACKUP/campusdirector/my_profile.php`.
2. Confirm User 27 / Employee 14's current assigned department is Department of Information Technology. Select **Computer Department** (ID 1) under Department correction and submit the request. This action alone must not expose Computer Department petitions.
3. Sign in as Super Admin. Open Employee/User Management at `http://localhost/SMART-PETITION-BACKUP/superadmin/management.php?section=users#departmentCorrections`. Verify the requesting account and department 9 → 1 change, then click **Apply department** if authorized.
4. Sign back in as `test_director` using the existing password. Confirm My Profile shows Computer Department and the dashboard retrieves eligible petitions, including `EVSU-G-658A8BA09A08` when its existing Stage 3/payment checks still pass.

The actual authorized request/review remains a manual production action. No password reset, broad department access, automatic production approval, or special case for this user was introduced. Profile pictures currently use the shared default image; account identifiers remain managed by Super Admin. The complete downstream approval suite was not repeated because its implementation is unchanged.

## Rollback

Protected source copies, production integrity baselines and task-only patch: `/home/kean/evsu-director-profile-20261203-o2XL8s/`. Reverse applicability passed. After reviewing any subsequent edits, from the project root:

```bash
git apply --reverse --check /home/kean/evsu-director-profile-20261203-o2XL8s/profile-implementation.patch
git apply --reverse /home/kean/evsu-director-profile-20261203-o2XL8s/profile-implementation.patch
```

No schema rollback is needed. Preserve existing audit requests/decisions and authorized department assignments; do not reset passwords or remove approval/PAOS history. Any later department reassignment must use authorized employee management and session invalidation, not silent SQL rollback. The temporary isolated server is stopped after testing; synthetic data and protected evidence are retained for reproducibility.

Identical report copy: `/home/kean/Documents/EVSU_Knowledge/CAMPUS_DIRECTOR_MY_PROFILE_IMPLEMENTATION.md`.
