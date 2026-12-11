---
title: "Student Account Settings Simplification"
date: 2026-12-01
status: "UI change implemented; authenticated browser and isolated save validation blocked"
project: "Smart Petitioned Subject Management System EVSU"
---

# Student Account Settings Simplification

## Change summary

Removed the following curriculum/academic verification display fields from the shared account view:

- Applicable Curriculum
- Admission Academic Year
- Curriculum Assignment Verification
- Academic Standing Verification
- The helper text explaining who assigns a curriculum and that editable year level does not establish verified standing
- The redundant curriculum assignment/cohort review warning banner

The complete field containers were removed from the settings grid. Remaining grid items auto-flow into the existing two-column layout and one-column mobile layout; no spacer or empty wrapper was added. The existing evidence notice remains because it gives students actionable information about when evidence submission is available.

Retained in the account view: Student ID, Registered Email, Academic Program, First/Middle/Last Name, Year Level, Target Petition Year Level, Target Curriculum Period, Save Changes, academic evidence submission, and the current subject preview. Password management/navigation was untouched.

## Files

### Modified

- [`../app/student_account_view.php`](../app/student_account_view.php): removed the requested display containers and curriculum warning paragraph.

### Inspected, not modified

- [`../student/student_settings.php`](../student/student_settings.php): continues to load the student academic profile and target preferences used by the existing workflow.
- [`../app/student_settings.php`](../app/student_settings.php): backend update validation and curriculum assignment safeguards remain unchanged.
- [`../assets/css/student_settings.css`](../assets/css/student_settings.css): existing responsive grid rules remain unchanged; its notice style is still used by the evidence availability notice.
- [`../assets/css/student_dashboard.css`](../assets/css/student_dashboard.css)
- [`../assets/css/student_layout.css`](../assets/css/student_layout.css)

No database schema, academic record, prerequisite validator, eligibility check, or migration was changed.

## Browser screenshots and MCP observations

The available Playwright MCP tab began blank. Navigating to the local student settings URL redirected to Student Login. No authenticated student session or test-account credentials were available in the browser, so the actual settings page could not be rendered for before/after screenshots. A sign-in request was sent asking for a test student session; none was available before this report was prepared.

The captured screenshot records the authentication redirect only; it is **not** a before or after settings screenshot:

![Playwright MCP reached Student Login instead of the authenticated settings page](./screenshots/student_settings_auth_redirect.png)

Therefore authenticated visual confirmation, empty-space inspection, responsive viewport inspection, and a real browser save are **not claimed as passed**.

## Actual validation results

| Check | Result |
|---|---|
| PHP syntax | Passed: `/opt/lampp/bin/php -l app/student_account_view.php` reported no syntax errors. |
| Removed-label scan in rendered view source | Passed: none of the four removed labels, curriculum banner output, or `curriculumNotice` remain in `app/student_account_view.php`. |
| Preserved-control source scan | Passed: identity fields, names, year level, target year/period, Save Changes, and Academic Evidence controls remain present. |
| Whitespace/diff check | Passed: `git diff --check -- app/student_account_view.php` returned no issues. |
| MCP login page console | Passed for the observed login page only: zero console errors or warnings. This does not validate settings-page JavaScript. |
| Settings page before/after screenshots | Blocked: browser redirected to login; no authenticated session. |
| Account save regression | Not run: existing test scripts create database fixtures, and the isolated schema preflight failed with MariaDB error 1044 (the application DB account lacks access to `evsu_test_phase55_20261201`). No test writes occurred. Production DB was not used for test writes. |
| Responsive rendered layout | Not run: requires the authenticated settings page. Source CSS confirms the existing grid switches to one column at 600px, but this is not a browser validation. |

The attempted database preflight failed before any application test or write. No migrations or production data changes were made.

## Remaining validation

To complete the requested browser acceptance checks, provide an authenticated test-student session in the shared Playwright browser and grant the isolated test DB account access to a disposable schema. Then capture the settings page before and after the change, verify mobile/desktop flow, and submit Save Changes for that synthetic student. Do not use a real student account or the production database for the save test.

The implementation removes only presentation markup. Prerequisite eligibility, evidence verification, curriculum assignment authorization, and all backend validation continue unchanged.
