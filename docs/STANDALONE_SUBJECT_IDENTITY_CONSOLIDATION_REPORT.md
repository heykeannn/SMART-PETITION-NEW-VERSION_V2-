# Standalone Subject Identity Consolidation

**Date:** 2026-12-07  
**Project:** `/opt/lampp/htdocs/SMART-PETITION-BACKUP`  
**Status:** Implemented in the active project source and tested against a disposable local database. No external deployment or active database migration was performed. The relevant source files are untracked in the pre-existing dirty working tree, so they must be included in any later commit or deployment.

## Previous workflow and confirmed redundancy

Super Admin → Subject & Prerequisite Management had a page-level **Add exact standalone program identity** expansion with linked subject, code, title, units, lecture/lab hours, and **Add as Unverified**. The Manage Subject modal then had a separate collapsed code/description editor and an Offering tab. An administrator could encounter three entry points for one subject. The page-level form created `program_subject_identities` rows attached to `subjects` through `subject_programs`; the modal editor changed only code and title. Year level and term live on `program_subject_identity_offerings`, while the active/inactive subject status lives on `subjects`.

The pre-implementation review covered the subject-management UI report, the subject deduplication report, migration 040's registry and six guards, the exact identity service, and the student and Accounting read paths. The active database already has 92 scoped registry claims and seven preserved master aliases. No active catalog subject was missing an exact identity at inspection time. The isolated browser fixture supplied the missing-identity case.

## Consolidated workflow

The page-level identity registration expansion and its controls are removed from the HTML. **Manage Subject** now has exactly **Subject Details**, **Petition Batches**, and **Prerequisites** tabs. Subject Details contains code, description, read-only program, academic units, lecture hours, laboratory hours, year level, semester, subject status, source reference, current verification state, existing petition offering settings, and one **Save Changes** action. Year/semester remain term offering data; program and active status retain their existing authoritative records. Missing class hours are blank rather than invented. The modal remains scrollable and uses its established maroon/white styling.

Catalog subjects with no exact program identity appear with **Manage Subject**. Their first Subject Details save creates one unverified identity, its existing prerequisite review row, and an offering only when an academic term and year are selected. Later saves reuse the identity. If an existing identity has academic history and genuinely changed academic values, Subject Details provides an explicit **Create a new unverified exact identity** choice. This creates a new identity without copying the old term offering; the old identity, batch, and academic values remain untouched. Existing identities and their IDs are retained. Petition Batches and Prerequisites remain in their existing tabs; their handlers were not replaced.

The consolidated service checks Super Admin role, program link, code/title, decimal units and class hours, subject status, term, year, and offering settings. It locks the program and relevant records, uses `subject_identity_reserve` and normalized sibling checks, writes atomically, and records an audit event. Academic changes need a cited source and confirmation and stay **UNVERIFIED** until the existing review action. An identity with petition or student academic history cannot be overwritten; the administrator must explicitly create a new unverified identity in Subject Details and configure its offering separately. A catalog master is synchronized when it represented the edited exact identity, belongs to one program, is not shared by another exact identity, and has no legacy offering or petition-group history. Distinct or shared exact identities retain their own academic values; this avoids rewriting other program records or historical source differences. Subject status uses the catalog master. Existing verification and audit evidence is preserved through audit history; a changed identity's current verification is cleared to prevent a stale verified label.

The existing verification control remains under Advanced academic record review; its confirmation now explicitly includes class hours. No curriculum activation or new academic approval step was added.

## Files and database

- `superadmin/subject_prerequisite_management.php`: removed redundant expansion and old UI POST action; added consolidated save and missing-identity rows.
- `superadmin/components/subject_management_modal.php`: Subject Details tab and form; existing batch/prerequisite panels retained.
- `app/standalone_subject_prerequisites.php`: transactional consolidated save. Existing identity, offering, prerequisite, and review services remain available for their dependent workflows.
- `assets/js/subject_prerequisite_management.js`: three-tab navigation, draft handling, term selection, and return state for the consolidated form.
- `assets/css/subject_prerequisite_management.css`: scoped details fields and responsive presentation.
- `superadmin/components/subject_identity_advanced_review.php`: confirmation wording includes class hours.
- `docs/screenshots/subject-details-*.png`: authenticated before/after evidence.

**Schema changes:** none. `program_subject_identities`, `program_subject_identity_offerings`, `subjects`, `subject_programs`, prerequisite tables, foreign keys, `subject_identity_registry`, `subject_master_aliases`, and migration 040's triggers remain in place. No active database records were edited for this task. Financial formulas, PAOS generation, student eligibility, prerequisite rules, and staff approval services were not changed.

## Browser and acceptance results

No browser MCP was exposed in this session; authenticated local Playwright Chromium inspected the rendered pages and used a disposable clone of the active schema/data named `evsu_subject_consolidation_20261207`, plus synthetic Super Admin, Accounting, student, and catalog fixtures. All writes were to that clone. The local app ran at `127.0.0.1:8100`. The earlier before screenshots used an existing synthetic database at `127.0.0.1:8099`.

| Check | Actual result |
| --- | --- |
| Separate page-level registration section | **Pass:** absent from rendered page; page and modal before/after screenshots captured. |
| Three modal tabs and required fields | **Pass:** Subject Details, Petition Batches, Prerequisites; all requested academic fields and Save Changes rendered. |
| New exact identity | **Pass:** synthetic catalog subject 83 created identity 81 once, with 3.0 units, 2.0 lecture hours, 3.0 lab hours, and UNVERIFIED state. Subject 85 created identity 83 and term 7/year 2 in one save. |
| Existing detail edit and refresh | **Pass:** synthetic identity 81's description and units persisted after refresh; its sole matching catalog master updated to the same values. A second synthetic identity edit also synchronized its catalog master after the final history guard was added. Both remain linked to the same IDs. |
| Duplicate prevention | **Pass:** normalized sibling identity edit was rejected; replaying a new-identity save for subject 83 was rejected without adding a row. A later explicit evidence-backed historical fork created a distinct identity, not a duplicate. Migration 040 retained all six identity triggers and seven archived aliases. |
| Invalid values and program tampering | **Pass:** zero units, negative lecture hours, and an unlinked program were rejected by the server. |
| Academic verification/history | **Pass:** academic edits remained UNVERIFIED; an attempted in-place edit after a petition batch existed was rejected. The explicit historical fork created unverified identity 84 while old identity 81, its offering, and cancelled batch 29 remained unchanged. The two pre-existing verified identities retained VERIFIED status. |
| Offering and batches | **Pass:** term 7/year 2/accept petitions/minimum 3 persisted; existing Create Open Batch made synthetic batch 29 and Cancel Empty Batch cancelled it. |
| Prerequisites | **Pass:** existing Edit Prerequisites control opened. Prerequisite configuration table checksum matched the active source after all tests. |
| Accounting and historical records | **Pass:** Accounting's `accounting_group()` still selects exact-identity units and lecture/lab hours. Existing petitions, group assessments, payments, PAOS documents, and prerequisite configuration tables had matching checksums in active source and test clone. No financial or historical row was modified by the new save. |
| Student selection | **Partial:** authenticated synthetic student opened the existing Student Apply picker without browser errors; it showed zero available subjects because that student had no verified term enrollment. The eligibility path was unchanged; a verified-enrollment selection was not repeated in this run. |
| Authorization | **Pass:** synthetic Accounting POST with a valid session CSRF token returned HTTP 403; unauthenticated POST returned HTTP 419. |
| Desktop/mobile | **Pass:** 1440×1000 and 390×844. Desktop modal was 850px wide; mobile modal was 370px wide with 390px document width. Body scrolled internally (920px content in 728px viewport), and Save Changes remained reachable. No browser page errors on final views. |
| Syntax | **Pass:** PHP lint on changed PHP files and Node JavaScript parse check. |

### Screenshots

| State | Evidence |
| --- | --- |
| Before page and modal | [Page](screenshots/subject-details-before-page.png), [modal](screenshots/subject-details-before-modal.png) |
| After page and desktop modal | [Page](screenshots/subject-details-after-page.png), [modal](screenshots/subject-details-after-desktop.png) |
| After mobile | [Top](screenshots/subject-details-after-mobile.png), [scrolled to Save Changes](screenshots/subject-details-after-mobile-scrolled.png) |
| New identity workflow | [New identity after save](screenshots/subject-details-created-identity.png), [explicit historical fork](screenshots/subject-details-new-identity-from-history.png) |

## Remaining limits and rollout

An exact identity with existing petition or student academic records cannot have its academic values changed in place. The explicit new-identity choice handles a genuine, cited academic change and leaves the historical identity and its offerings intact. The new identity must receive a separate term offering when appropriate. Year level and semester must be selected together for a new offering. Existing missing/unverified academic evidence remains missing/unverified; this UI does not bypass the student picker’s enrollment, offering, prerequisite, or verified-placement rules. The synthetic student’s unverified enrollment blocked a full selection regression in this run. The separate academic verification review still must be completed where required by the existing workflow. The disposable test clone was removed after acceptance and the test server was stopped; screenshots and this report are the retained evidence.

For source rollback, revert only the consolidated changes in the six files listed above and remove the `subject-details-*` screenshots/report if desired. Keep the previous source versions of the modal, page and JavaScript together so their tab keys and form action agree. Do not reset the dirty working tree or restore the active database; this task made no active database or schema changes. If a later deployment writes real subject details, preserve those records and audit events and plan a separate data correction rather than deleting historical rows.
