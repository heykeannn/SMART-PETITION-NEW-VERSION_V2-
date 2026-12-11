# Campus Director campus-wide access and My Profile

Date: 2026-12-03 (Asia/Manila).

## Status

Source implementation and focused isolated validation passed. **Live account correction and live Director acceptance remain blocked** by missing Super Admin authentication and unconfirmed campus boundary. No production account, financial record, approval, or PAOS revision was changed. No production schema changes or migrations were performed.

## Root cause and corrected policy

The previous implementation equated the Director's employee department with campus scope. It filtered dashboard, shared queue, details, approval service and PAOS access by department, excluding group 22 in department 1 for `test_director` in department 9. My Profile also offered an inappropriate department-correction workflow.

Directors now use one shared campus authorization check, independent of `department_id`. Department Heads retain their existing department checks. Director creation/editing normalizes department to SQL NULL server-side, including forged nonempty department submissions. Existing blank-password edits preserve the password hash and increment `auth_version`; old sessions must sign in again. Actual approving employee IDs and PAOS signatories remain unchanged by this policy.

### Campus boundary limitation

Targeted inspection of the actual XAMPP database found **no campus table, campus columns, employee-to-campus assignment, or campus setting**. The PAOS template names EVSU Ormoc, but that alone does not establish that every database record belongs to that campus.

The implementation therefore supports an explicitly confirmed single-campus deployment using administrator-controlled configuration:

```dotenv
DIRECTOR_CAMPUS_SCOPE_MODE=single_campus
DIRECTOR_CAMPUS_NAME="EVSU Ormoc City Campus"
```

These values have **not** been added to the active environment: confirmation that this database exclusively contains EVSU Ormoc records is pending. Until scope is established, Director dashboard records are withheld with an actionable message, and queue/detail/approval/PAOS access is denied. My Profile remains accessible for personal updates.

NULL department never establishes campus authority. A database containing campus metadata is also rejected by the single-campus mode until explicit Director/group campus mappings are supported. Real multi-campus routing was not implemented or claimed; reliable mappings would require a separate scoped change. No employee can change these configuration values through My Profile.

## Production account inspection and current petition

| Username | User ID | Employee ID | Active | Department before/after this task |
|---|---:|---:|---|---|
| demo.director.ormoc | 5 | 4 | Yes | NULL / NULL (untouched) |
| test_director | 27 | 14 | Yes | 9 / 9 (correction awaiting authenticated Super Admin) |

Only Employee 14 has an obsolete Director department assignment. No additional Director production account changes were made.

The localhost Employee Login page is open for manual Super Admin sign-in. Once authenticated, the new **Edit Account** link reuses the existing `save_user` transaction. Saving User 27 with both password fields blank will store NULL department, preserve credentials/role/status and record the actual Super Admin in the audit trail. No authentication was bypassed to make this change.

Live read-only verification through the configured XAMPP connection (`127.0.0.1:3306`, database `evsu_petition_system`):

- Group 22: `EVSU-G-658A8BA09A08`, status `under_review`, subject CCNA 323, department 1.
- Sequential Department Head and Accounting approvals are committed; current workflow step is 3.
- `group_fully_paid(22)` is true.
- PAOS `EVSU-PAOS-2026-000002` remains V3, current stage 2, `in_progress`.
- No Director approval was added. Authenticated `test_director` visibility on localhost has **not** been verified because the required login/campus confirmation is unavailable.

## Files changed

| File | Change |
|---|---|
| [app/campus_scope.php](../app/campus_scope.php) | New shared campus boundary validation; unknown/mapped-but-unsupported campus scope fails closed. |
| [.env.example](../.env.example) | Documents empty campus configuration keys; active environment untouched. |
| [app/petitions.php](../app/petitions.php) | Director approval uses campus scope; DH department, actor, sequence, payment and duplicate protections retained. |
| [app/paos.php](../app/paos.php) | Director PAOS authorization uses campus scope and existing workflow/payment requirements. |
| [workflow.php](../workflow.php) | Director queue/history uses campus guard and executive sequential readiness filters; DH department filter retained. |
| [campusdirector/campusdirector_dashboard.php](../campusdirector/campusdirector_dashboard.php) | Campus-wide queue/statistics when scope is confirmed; only ready or historically acted-on groups are listed. |
| [campusdirector/view_petition.php](../campusdirector/view_petition.php) | Campus guard replaces department restriction; direct premature access denied. |
| [campusdirector/my_profile.php](../campusdirector/my_profile.php) | Read-only assigned campus replaces department; correction controls/history removed from normal profile. |
| [app/employee_profile.php](../app/employee_profile.php) | Retains name updates and protected-field whitelist; retires department-request services. |
| [superadmin/management.php](../superadmin/management.php) | Reuses account form for edits; Director department hidden/disabled; role changes remain protected. |
| [superadmin/management_action.php](../superadmin/management_action.php) | Forces Director department NULL, audits legacy assignment removal, retires old correction action. |
| [assets/js/admin_employee_scope.js](../assets/js/admin_employee_scope.js) | Toggles department field with role; DH remains required. |
| [assets/js/admin_temporary_password.js](../assets/js/admin_temporary_password.js) | Blank password permitted only for existing-account edit. Creation policy retained. |
| [assets/css/superadmin_management.css](../assets/css/superadmin_management.css) | One scoped rule makes the existing label layout respect the hidden department field. |

The obsolete `superadmin/components/employee_department_corrections.php` component was removed. Historical request/review audit records remain intact. Existing header My Profile component was reused above Logout; no sidebar/header redesign was performed.

Focused tests added: [browser checks](../tests/test_campus_director_campus_browser.js), [database assertions](../tests/test_campus_director_campus.php). Earlier department-based test expectations are superseded by this policy.

## Actual focused test results

Synthetic clone: `evsu_director_campus_20261203`; private uploads and session storage; browser application at `127.0.0.1:8098`, with an explicitly synthetic single-campus boundary. A second test server on port 8099 tested missing configuration. These are **not localhost production acceptance tests**.

| Verification | Result |
|---|---|
| Authenticated Playwright UI/HTTP flow | 52 checks passed: Director creation without department, forged department handled, legacy account editing, temporary password change, profile and Logout clicks, personal persistence, protected-field rejection, two-department dashboard/queue/details/PAOS access, premature access rejection, DH scope, Director approval, duplicate prevention, VPAA routing. |
| Unknown campus boundary | 5 authenticated checks passed: no dashboard disclosure; queue/details/PAOS and approval POST denied. |
| Campus metadata without supported mapping | 4 authenticated checks passed: single-campus configuration cannot override missing mappings. Probe table created/dropped only in the isolated database. |
| Session refresh following correction | 3 authenticated checks passed: actual Super Admin Save User, stale Director session revoked, original password reauthentication loads current campus scope. |
| Database assertions | 27 passed: SQL NULL persistence including forged input; password/identity/status preservation; version increment; no partial DH account; financial snapshots and individual allocations unchanged; old approvals/payments/PAOS rows and PDF hashes preserved; actual new Director actor and V4 PAOS link; Stage 4 readiness; no duplicate/premature approvals; Super Admin audit attribution. |
| Syntax/editor diagnostics | 11 PHP and 3 JavaScript syntax checks passed; focused editor diagnostics reported no errors. |

Total: **64 authenticated browser checks and 27 database assertions passed**. Browser execution exposed a shared CSS label rule overriding the HTML `hidden` attribute; the scoped CSS fix was applied and the complete focused browser flow then passed without JavaScript exceptions.

Synthetic group 102 was paid and explicitly Accounting-approved through existing handlers; the NULL-department Director saw it alongside department-1 group 101. The Director approved only synthetic group 101, producing its own V4 with the actual employee/signatory and enabling VPAA. No production approval/payment actions occurred. The previous financial/PAOS regression findings were reused; financial formulas and downstream routing were not rewritten.

## Authenticated screenshot evidence

All screenshots contain synthetic records:

- [Super Admin Director edit, department hidden](screenshots/campus_director_campus/01_superadmin_director_edit.png)
- [Director campus-wide dashboard](screenshots/campus_director_campus/02_campus_dashboard.png)
- [My Profile desktop](screenshots/campus_director_campus/03_profile_desktop.png)
- [My Profile mobile](screenshots/campus_director_campus/04_profile_mobile.png)

## Security and data integrity

Authentication, CSRF, active-role checks, account version enforcement, exact actor matching, sequential approvals, payment readiness and transactional duplicate prevention remain in place. Profile input accepts only CSRF/action and personal first/last names. Forged department, campus, role and status updates were rejected. Accounting and DH roles cannot acquire Director scope through profile input. No passwords or plaintext production credentials appear in this report.

All ten production table fingerprints matched the protected pre-task baseline using the same ordered XAMPP mysql batch serialization: users, employees, petition_groups, petitions, petition_approvals, group_assessments, fee_assessments, payments, paos_documents, paos_document_versions. Employee 4 and all historical financial/approval records remain unchanged.

## Remaining actions and manual testing

1. Confirm whether `evsu_petition_system` exclusively serves EVSU Ormoc City Campus. If it contains multiple campuses, do not enable single-campus mode; supply an authoritative campus mapping design first.
2. After exclusive-campus confirmation, configure the two administrator-controlled environment keys shown above. No database migration is needed for a single-campus deployment.
3. Sign in as Super Admin at localhost. Open Management → Users → `test_director` → **Edit Account** (User 27). Confirm existing identity fields, leave both password fields blank and click **Save User**. Department is absent for the Director role. Verify success and SQL NULL through the authorized management workflow.
4. Sign in again as `test_director` using its existing password. Verify dashboard and Approval Queue show `EVSU-G-658A8BA09A08`; open details and PAOS V3. **Do not approve this live petition just to test visibility.**
5. Use header → My Profile: confirm assigned campus, no department/request controls, editable names and protected identifiers. Confirm Logout works.
6. Department Head checks remain department-scoped. Cross-campus acceptance requires actual campus mappings if a multi-campus deployment is later introduced; this implementation deliberately denies that unsupported case.

The live account correction and production acceptance must not be marked complete until steps 1–4 succeed.

## Rollback

Protected pre-task source copies and a task-specific patch are stored under `/home/kean/evsu-director-campus-20261203-PDPbKy/`. Reverse application was successfully dry-run checked. Review subsequent edits before rollback; do not reset the shared working tree.

```bash
cd /opt/lampp/htdocs/SMART-PETITION-BACKUP
patch -p1 -R --dry-run -i /home/kean/evsu-director-campus-20261203-PDPbKy/campus-scope-changes.patch
# Only after reviewing the dry run:
patch -p1 -R -i /home/kean/evsu-director-campus-20261203-PDPbKy/campus-scope-changes.patch
```

No production database rollback is currently necessary: no production DML/DDL was performed. If the account correction is subsequently applied, preserve its audit record and use authorized Super Admin management for any reviewed correction; never reset passwords or delete approvals to roll back UI/source. Remove only newly added campus environment keys if they were subsequently configured. Existing PAOS files and financial data require no alteration.
