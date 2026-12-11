# Student Profile and Settings Cleanup Report

Date: 2026-12-01
Status: Source changes implemented; authenticated browser acceptance pending

## Summary

The student My Profile and Edit Settings views no longer render Target Petition Year Level, Target Semester, related guidance, or profile picture controls. My Profile retains Student ID, Registered Email, Academic Program, First Name, optional Middle Name, Last Name, Current Year Level, Edit Settings, and Back to Dashboard. The existing `assets/icons/student.png` avatar remains in the header. Student avatar requests now always use that icon, and the student avatar endpoint rejects non-GET requests. Existing uploaded avatar files and database fields were left in place.

Student settings saves now update only the student name and current year level. They do not set, clear, or require academic profile preferences. The Academic Evidence panel remains because students use it to submit proof for authorized review; its exact prerequisite subject selector is hidden until “Academic subject record” is selected. Apply for Petition continues to derive academic-year and semester choices from active offerings. The offering query no longer requires profile target preferences; it retains the registered-program filter, verified term enrollment, petition-window checks, exact curriculum subject identity, prerequisite evaluation, and final server-side eligibility validation. No database columns were dropped and no migrations were run.

## Modified files

- `app/student_account_view.php` — removed target preference fields, helper copy, and the student profile picture upload form.
- `student/student_settings.php` — removed profile preference loading and POST handling.
- `assets/css/student_settings.css` — ensured conditional settings fields honor the HTML `hidden` state despite the shared flex-field style.
- `app/student_settings.php` — student profile updates leave academic profile preferences and assignments untouched.
- `app/student_account_menu.php` — header and dropdown use the existing default student icon directly.
- `student/avatar.php` — GET redirects to the default icon; upload methods return HTTP 405. Existing files are not deleted.
- `app/apply_petition.php` — no-subject guidance refers to the year/semester selected in Apply for Petition.
- `student/student_apply.php` — removed the saved-target banner and updated subject search guidance.
- `app/curriculum_management.php` — student petition profile resolution no longer requires target preferences; available curriculum offerings are no longer filtered by saved target year/semester.

No employee or Super Admin profile handlers were changed. No PAOS, Accounting, or approval workflow files were intentionally changed for this task.

## Screenshots

The available pre-change screenshot is from the prior authenticated synthetic-student settings review. It shows the unchanged maroon header and student avatar; the capture is viewport-cropped before the full form ends. The authenticated post-change page could not be captured because the current Playwright browser redirected to Student Login.

- Before: [`standalone_student_settings.png`](./screenshots/standalone_student_settings.png) — SHA-256 `c66a83b7fda7f13c3a360762f90c99d80b3e950d00fcbd7c686c09e6cfd44b74`
- Current Playwright result: [`student_profile_cleanup_login_blocked.png`](./screenshots/student_profile_cleanup_login_blocked.png) — SHA-256 `cb80537dbf6e6e0787437fe3affed59979810d713b6c4f6892c658cdad1940e7`. This is the login redirect, not a screenshot of the changed authenticated interface.

## Actual validation results

| Check | Result |
|---|---|
| Source scan for removed target preference labels, avatar upload field/action, and old saved-target copy | Passed: no matches in the student profile/settings/apply view sources. |
| Existing header avatar source | Passed by source inspection: both header locations use `assets/icons/student.png`. |
| Apply academic year and semester controls | Preserved by source inspection: the required academic-year select and semester radio group remain populated from current offerings. |
| Enrollment, program, and prerequisite flow | Preserved by source inspection: offering query retains registered-program joins, verified enrollment join, open petition window, exact curriculum subject IDs, and eligibility evaluator. |
| PHP syntax checks | Passed for `app/student_account_view.php` and `app/academic_evidence.php` using `/opt/lampp/bin/php -l`. |
| `git diff --check` for changed files | Passed: no output. |
| Playwright UI review | MCP navigated to `student/student_apply.php` and redirected to `student_login.php`; an authenticated session was unavailable. The supplied screenshot shows the Apply layout and the separate Academic Evidence settings panel. The prerequisite subject control was displayed before its evidence type was selected; CSS now enforces its intended hidden state. Authenticated save/apply, responsive, and console checks remain pending. |
| Before/after authenticated screenshots | Partial: the report retains a prior authenticated before screenshot; the current after screenshot is blocked by login redirect. |
| Database-backed settings and petition regression tests | Not run: the PHP runtime is unavailable in this environment. |
| Obsidian vault report review | The requested vault folder was absent on initial inspection. The repository reports `STUDENT_SETTINGS_SIMPLIFICATION_REPORT.md`, `STUDENT_PETITION_PREREQUISITE_INTEGRATION_IMPLEMENTATION_REPORT.md`, and the adaptive petition implementation/completion reports were reviewed instead. The requested report copy was subsequently created in the specified Development folder. |

## Limitations and follow-up

Provide an authenticated synthetic student session to complete Playwright checks for removed fields, the default avatar, Save Changes, Apply for Petition, responsive layout, and browser console errors. Run the PHP settings and petition integration tests against an isolated database test schema. The requested external Obsidian report copy is present at `/home/kean/Documents/EVSU_Knowledge/04 - Development/STUDENT_PROFILE_CLEANUP_REPORT.md`; its SHA-256 was verified against this repository copy.

No actual avatar uploads or stored records were deleted. Existing target preference values remain stored for compatibility, but student settings no longer modify them and the Apply flow no longer requires them.
