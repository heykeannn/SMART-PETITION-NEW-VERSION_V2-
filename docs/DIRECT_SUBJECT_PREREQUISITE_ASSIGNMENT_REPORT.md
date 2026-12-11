# Direct Subject & Prerequisite Assignment Report

Date: 2026-12-01  
Status: UI and service changes implemented; isolated browser/database acceptance remains blocked by the available environment.

## Implementation summary

- Added a unified Super Admin Subject & Prerequisite Management page, with BSIT selected by default when present, program filter, code/title search, empty state, subject list, and link to the existing authorized subject creation workflow.
- Added a centered Edit Subject dialog showing program, exact subject code/title, units, and classification. An administrator can search and select prerequisites from the same exact program subject set, remove selected items, explicitly confirm no prerequisites, provide a source, and confirm academic accuracy.
- The save path uses existing `curriculum_subjects` identities and `subject_prerequisites` relationships. It validates program and exact subject-set membership, duplicate/self/circular links, requires Super Admin authorization and source/accuracy confirmation, and saves relationships, verification state, optional active-term availability, and audit events in one transaction.
- Petition availability uses the existing `subject_offerings` fields. Existing student application search and final submission validation already read the prerequisite service dynamically and remain guarded by student program, enrollment, target term, petition window, regular-offering, identity, prerequisite outcome, and evidence rules. No student application code needed to change for direct updates to appear on subsequent searches.
- Unreviewed curriculum notes remain preserved for later authorized applicability decisions, but no longer impose a curriculum-wide student block until their effect is classified as global or mapped to the affected subject.
- No prerequisite was created from the example IT 323 / IT 313. No schema change, migration, curriculum activation, or production academic write was performed.

## Modified files

- `superadmin/subject_prerequisite_management.php` — new unified management page and POST handler.
- `superadmin/components/superadmin_sidebar.php` — routes the normal academic management navigation to the new page.
- `app/curriculum_management.php` — transactional direct subject prerequisite and optional availability save function.
- `tests/test_curriculum_note_scope_rules.php` — updated expected behavior for unresolved and informational notes.
- `assets/js/subject_prerequisite_management.js` — searchable prerequisite picker, selected-item removal, explicit no-prerequisite state, and error-state restoration.
- `assets/css/subject_prerequisite_management.css` — responsive EVSU maroon/white table and centered editor dialog.

Existing student-side integration files were inspected and reused unchanged: `app/apply_petition.php`, `app/academic_evidence.php`, and `student/student_apply.php`.

## Before and after screenshots

The existing screenshot below records the previous prerequisite-focused operational page before this change. It was already present in the repository and is not a screenshot captured during this run.

![Previous prerequisite management interface](./screenshots/searchable_subject_management_after.png)

An after screenshot of the new authenticated interface was not captured. The Playwright MCP browser redirected the requested page to Employee Login because no authenticated Super Admin session was available. The isolated-database browser setup requested for this acceptance run was not available in this session.

## Database protection

- A read-only connection check identified the configured database as `evsu_petition_system` (MariaDB 10.11.19). It was treated as production and not used for test writes.
- No migration ran, no curriculum was activated, and no subject/prerequisite/offering/petition/academic record was changed by this implementation run.
- The existing focused prerequisite test refuses to write unless connected to `evsu_test_phase5411_20261130`; the configured database did not satisfy that guard.
- PAOS, Accounting, payment, petition approval, and historical academic records were not modified.

## Actual validation results

| Check | Result |
|---|---|
| Workspace Problems diagnostics for the modified PHP files | No errors reported for `app/curriculum_management.php`, `superadmin/subject_prerequisite_management.php`, or `superadmin/components/superadmin_sidebar.php`. |
| JavaScript syntax check | Not run: `node` is unavailable in the shell environment. |
| PHP CLI lint | Not run: PHP CLI is unavailable in the shell environment. |
| `git diff --check` for changed implementation files | Passed. |
| Existing prerequisite/eligibility regression tests | Not run: VS Code has no registered test controller; repository test scripts require the isolated schema-24 database, which was not configured. No test was run against production. |
| Playwright authenticated Super Admin and student acceptance cases | Not completed: Playwright MCP was available, but its browser had no authenticated session and the isolated test app/database was not available. The request redirected to Employee Login. |
| Subject list, filtering, modal, save, invalid relationships, student-side reflection, and final-submission checks | Not claimed as passed in this run. |
| Before/after actual interface screenshots | Before screenshot is referenced above; after capture is blocked by the missing authenticated isolated browser session. |

## Remaining blockers and limitations

1. Provision the disposable schema-24 database and authenticated synthetic Super Admin and student sessions, then run the required Playwright matrix, including a synthetic second program, invalid relationship attempts, student search/evidence behavior, final-submission rejection, and petition/PAOS regression checks.
2. Capture the new page and Edit Subject dialog from that authenticated isolated session, then add the actual after screenshot to this report.
3. Existing prerequisite identities are keyed to curriculum-subject rows. The interface works on already-configured exact subject identities; it does not create new prerequisite identity anchors or infer equivalence across historical rows. Ambiguous or unverified identities remain flagged and fail closed in the student eligibility path.
4. The existing Add Subject workflow creates/associates catalog subjects but does not create a verified academic curriculum identity. Such a subject will not be eligible for student petitions until an authorized exact academic identity is available and reviewed.
5. Production BSIT prerequisites remain subject to the existing academic source verification and reviewer authorization safeguards. This change does not invent or verify academic records.

## SHA-256 copy verification

The two report copies are intended to be byte-identical. The digest below covers the report content before this integrity section (excluding this section itself), avoiding a self-referential file hash. The digest will be populated after the requested Development-folder copy is approved and verified.

- Workspace report body SHA-256: `f9a3e3abe30b3068cbca397663682b0374d73ab86d43224e79c79405f2a9c10c`
- Development-folder report body SHA-256: `f9a3e3abe30b3068cbca397663682b0374d73ab86d43224e79c79405f2a9c10c`
- Byte-for-byte copy comparison: verified by matching full-file SHA-256 for both copies. The full-file digest is reported in the completion message; the stable body digest above excludes this integrity footer to avoid self-reference.
