# Active Petition Subjects Monitoring UI Fix

**Date:** 2026-12-07  
**Scope:** Super Admin Subject & Prerequisite Management interface only

## Finding and implementation

I reviewed the latest Active Petition Subjects synchronization, Subject Management UI, and Student All Available Subjects reports, then inspected the existing uncommitted source. In the authenticated browser before this change, the first table showed all 70 canonical subjects, including 69 closed subjects, plus 70 action buttons and 70 Manage Subject links. Its default `all` filter duplicated the original management table below it.

The first table now displays only `OPEN` rows from the existing `active_petition_subject_catalog()`. Its Total/Open/Closed counts still cover the full selected program. Search, status filtering, and all editing controls were removed. It has four columns, the requested empty message, and eight-row pagination when needed. On narrow screens, each row displays its four values together without horizontal page scrolling.

The original table retains its academic program filter, search, subject identity, units, prerequisites, academic status, and Manage Subject buttons. It now also displays Petition Status, derived from the same canonical availability catalog. Open/Close triggers sit in the Subject Details tab of the existing Manage Subject modal. They reuse the existing confirmation dialog, CSRF-protected POST handler, `active_petition_set_status()` service, and audit behavior. Successful changes reopen the same subject modal and refresh both tables. The existing term offering setting remains available, with a note that Petition availability controls new student selections.

**Files changed:** [`superadmin/subject_prerequisite_management.php`](../superadmin/subject_prerequisite_management.php), [`superadmin/components/subject_management_modal.php`](../superadmin/components/subject_management_modal.php), [`assets/css/subject_prerequisite_management.css`](../assets/css/subject_prerequisite_management.css), and [`assets/js/subject_prerequisite_management.js`](../assets/js/subject_prerequisite_management.js). No migration, schema, student page, petition service, eligibility rule, or financial code was changed. Existing unrelated uncommitted work was preserved.

## Actual verification

Authenticated Playwright tests used a disposable clone, `evsu_active_monitor_ui_20261207`, of the existing synthetic migration-042 test database, with isolated browser accounts and server storage. No state-changing test used the active database.

| Check | Result |
| --- | --- |
| Initial state: 70 total, 1 open, 69 closed | Pass: monitoring table had exactly one row, `CCNA 213`; 69 closed subjects were absent. Four requested headers and zero controls were present. |
| Original table | Pass: seven headers including the new Petition Status, 80 historical exact-identity rows and 80 Manage Subject buttons; existing program filter and subject search remained. No direct Edit Prerequisites button appeared in the table. |
| Open a second subject through Manage Subject | Pass: modal confirmation and existing service changed canonical subject 5 to `OPEN`; monitoring showed two rows, summary 70/2/68, original row showed Open, and the same modal reopened with success feedback. |
| Close the second subject | Pass: its monitoring row disappeared, summary returned to 70/1/69, original row showed Closed, and feedback confirmed existing petitions were unchanged. |
| Close the last open subject | Pass: summary became 70/0/70; the exact message **“No subjects currently open for petitions.”** appeared in a compact 240 px desktop section. |
| Reopen the eligible subject | Pass: summary and monitoring returned to 70/1/69. Student Apply showed `0 available subjects` while it was closed and `1 available subject` after reopening; search found `CCNA 213` but not closed `IT 303`. |
| Closed-subject server check | Pass: an authenticated student direct grade-check POST for the closed subject returned HTTP 422 JSON, “Select an exact available subject offering.” |
| Authorization and CSRF | Pass: a student availability POST returned HTTP 403; an admin POST without CSRF returned HTTP 419. These expected test requests produced browser HTTP error console entries. |
| Pagination | Pass: with ten temporary `OPEN` rows in the disposable database, page one displayed eight and page two displayed two; summary was 70/10/60. The temporary statuses were restored to 70/1/69. |
| Record integrity | Pass: petition count stayed 9 and the petition ID/status/group fingerprint stayed `002e17b0cfda11810cd5632cf5822f5b`; subjects and exact identities stayed 80 each; subjects 5 and 33 each had one availability row; all six migration-040 triggers remained. |
| Availability audit | Pass: the existing audit log recorded the subject 5 open/close and subject 33 close/reopen actions. |
| Desktop and mobile | Pass: at 1440 px and 390 px, the document width matched the viewport. At 390 × 844, the monitoring row showed code, description, program, and Open status together without sideways scrolling. The Manage Subject modal fit 370 px wide and its body scrolled internally to the availability control. |

The second opened subject, `IT 303`, remained absent from the student's eligible picker because its prerequisite completion was not verified and a subject-specific academic requirement awaited review. This is existing eligibility behavior, confirmed through the existing subject service; it was not bypassed for this UI change. Pre-existing canonical subject descriptions can differ from historical exact-identity titles, so the monitoring table uses the canonical catalog description while the original table retains its exact identity title.

**Screenshots:** [before, desktop](screenshots/active-petition-monitor-before-desktop.png); [after, desktop](screenshots/active-petition-monitor-after-desktop.png); [empty state, desktop](screenshots/active-petition-monitor-empty-desktop.png); [after, mobile](screenshots/active-petition-monitor-after-mobile.png); [empty state, mobile](screenshots/active-petition-monitor-empty-mobile.png); [Manage Subject, desktop](screenshots/active-petition-manage-modal-open-desktop.png); [Manage Subject, mobile](screenshots/active-petition-manage-modal-mobile.png).

## Deployment status and limits

The fix is implemented in the shared project web-root source. No separate production deployment or active-database write was performed. State changes, student synchronization, and security checks were verified in the isolated clone; the active environment was not used for those tests. The temporary server was stopped and the clone was dropped afterward. PHP and JavaScript syntax checks passed, and the test server log had no PHP fatal errors or warnings. The existing availability service remains the sole status authority, with the existing eligibility and petition checks still applied to students.
