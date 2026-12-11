---
title: "Adaptive Petition Application Implementation Report"
date: 2026-12-01
phase: "Adaptive Petition Application and Smart Prerequisite Validation"
status: "Implemented; isolated student workflow validated; prerequisite evidence end-to-end retest remains outstanding"
project: "Smart Petitioned Subject Management System EVSU"
database_schema: 24
production_database_modified: false
migrations_executed: false
production_curriculum_activated: false
---

# Adaptive Petition Application Implementation Report

## Completion status

The guided student application is implemented and was exercised through authenticated Playwright sessions against the disposable schema-24 database `evsu_standalone_prereq_20261201d`. The student can proceed through petition information, classification, reason, prerequisite/evidence guidance, and petition-grade evidence. Server submission retains the existing enrollment, offering, exact subject identity, prerequisite, duplicate, and petition-group checks.

A complete prerequisite-evidence upload through authorized academic verification and then petitioning a dependent subject was **not** repeated in this phase. The existing evidence engine was reused; its prior isolated service regression result is documented in [[STANDALONE_PREREQUISITE_MANAGEMENT_IMPLEMENTATION_REPORT]] and is not represented here as a new test. The separate HTTP test harness could not complete because its schema fixture uses positional inserts that do not match the current schema. Overall status is therefore implemented with a remaining integration-test requirement, not a claim that every prerequisite evidence scenario has been freshly revalidated.

## Implementation

- Replaced the single-page form flow with five guided steps and a progress indicator:
  1. Academic year, semester, and subject.
  2. Existing EVSU Student or Transferee Student.
  3. Petition reason and required explanation.
  4. Exact configured prerequisite summary and matching evidence instructions.
  5. Petition-grade declaration, upload, and preliminary OCR display.
- Added the seven requested petition reasons and reason-specific instructions. Student classification, reason type, and explanation are validated server-side with allowlists and length checks.
- Added the academic year to the submitted form and verify it matches the exact selected semester returned by the server-side eligibility service.
- Uses each eligible offering's exact prerequisite verification state and exact curriculum-subject identity. A verified no-prerequisite definition explicitly skips prerequisite evidence. Unavailable subjects remain outside the selectable list; the existing review-items panel gives the affected subject and unmet/unverified reason, with a link to the established Academic Evidence page.
- Existing EVSU guidance directs the student to the Student Portal grades/academic record. Transferee guidance accepts prior-school records and states that equivalency requires authorized review. Neither classification nor OCR establishes academic authenticity or equivalency.
- The current OCR preview now displays preliminary detections for student ID, subject row/title, grade, academic year, and semester. The application still sends the original file for staff review; extracted values do not create or verify academic records.
- No database migration or new schema field was added. Classification, reason category, and explanation are persisted as labeled lines in the existing `petitions.reason` field. The existing Department Head applicant table already renders this field, so authorized reviewers can read the values without changing the approval workflow.
- No curriculum creation/import/activation, PAOS, Accounting, payment, or approval logic was modified.

## Files changed

- `student/student_apply.php`
- `app/apply_petition.php`
- `app/petitions.php`
- `assets/js/student_apply.js`
- `assets/css/student_apply.css`
- `tests/test_individual_petitions.php` — supplies the new required classification, reason, and academic-year values to its isolated request fixture.

The petition service file had pre-existing uncommitted changes in this checkout; those were preserved. This phase changed only the validation and storage of the adaptive application fields in that file.

## Browser screenshots

All screenshots use synthetic fixtures only.

![Prerequisite and evidence guidance](./screenshots/adaptive_petition_step4.png)

![Transferee classification guidance](./screenshots/adaptive_petition_transferee_step.png)

![Authorized reviewer view of persisted classification and reason](./screenshots/adaptive_petition_reviewer_reason.png)

![Preliminary OCR field extraction](./screenshots/adaptive_petition_ocr_preview.png)

## Actual test results

### Authenticated isolated Playwright workflow

| Scenario | Result |
|---|---|
| Normal student sign-in against the isolated runtime | Passed using a synthetic student account. |
| Academic year, semester, and subject selection | Passed; the year/semester pairing filters the eligible subject. |
| Existing EVSU student instructions | Passed; Student Portal grade-record guidance appeared. |
| Transferee instructions | Passed; prior-school records and authorized equivalency review guidance appeared. |
| Reason selection and dynamic instruction | Passed for “Transfer-related Academic Deficiency”; explanation was required. |
| Explicit verified no-prerequisite subject | Passed; the form said no prerequisite-grade evidence was requested. |
| Synthetic OCR sample | Passed; preview detected the synthetic student ID, selected subject row/title, grade, academic year, and semester. The interface continued to say OCR is preliminary and staff makes the final review. |
| Forged subject ID via authenticated multipart HTTP `fetch`, valid session and CSRF | Blocked by the existing server-side offering/program/eligibility check. Response rendered the unavailable-subject message. Before/after counts for the test student’s petitions, petition groups, and documents were unchanged (`0/1/1`). |
| Valid synthetic petition submission | Passed for an eligible synthetic no-prerequisite subject. One isolated petition/document membership was added to the existing isolated group. |
| Persistence and authorized reviewer visibility | Passed; classification, reason category, and explanation were stored in labeled `petitions.reason` lines and rendered in the synthetic Department Head review table. No reviewer action was taken. |
| Mobile layout at 390 px | Passed; document and body widths were 390 px, with no horizontal overflow. |
| Browser console and application requests | No console errors or warnings on the validated page. The OCR language-data request returned HTTP 200. |

The synthetic successful petition was created only in `evsu_standalone_prereq_20261201d`. The isolated server used a separate temporary session directory and the existing private test upload directory. The production `.env` was not changed.

### Prerequisite regression tests

| Test | Result |
|---|---|
| `tests/test_student_curriculum_eligibility.php` | **29 assertions passed** against `evsu_test_phase5411_20261130`; included passed, failed, INC, missing/unverified evidence, unverified definition, ambiguous identity, CACR, Fourth Year Standing, prior-year target, and rollback/preservation checks. |
| `tests/test_phase543_prerequisite_admin.php` | **14 assertions passed** against the same schema-24 test database; original prerequisite edges and review states were restored. |
| `tests/test_phase5411_prerequisite_evidence.php` | Not rerun in this phase. Its prior 30-assertion isolated result remains in [[STANDALONE_PREREQUISITE_MANAGEMENT_IMPLEMENTATION_REPORT]]. |
| `tests/test_individual_petitions.php` | **Partial; 7 checks passed before a later approval-stage blocker.** After updating the isolated fixture with the new required fields and exact synthetic subject identity, multipart submission, group formation, duplicate blocking, and the Department Head stage passed. The suite then stopped at the existing Accounting stage because its fixture has no issued and fully paid assessments. Temporary test DB resources were removed; cleanup emitted warnings for a nested `uploads/paos` directory. No production data was written. The full legacy workflow suite remains unpassed. |
| PHP/JavaScript syntax checks | Passed for all changed PHP and JavaScript application files. |

The prerequisite regression suites exercised the existing eligibility engine but did not create or verify academic evidence through the browser in this phase. The fresh HTTP upload/reviewer path for prerequisite evidence remains the principal functional retest.

## Database and production preservation

Before and after isolated testing, the active MariaDB schema was read-only inspected through the local XAMPP connection. It remains `evsu_petition_system`, with schema marker 24. The final values match the previously recorded baseline:

- Students: 3
- Petitions: 7
- Petition groups: 5
- Academic proofs / proof links / student subject records: 0 / 0 / 0
- Active BSIT curricula: 0

No production academic records, petitions, verifier configuration, or curriculum status were changed. No migrations were executed. Test-only changes were limited to the two named disposable databases; the eligibility suite rolled back its fixtures, and the prerequisite-admin suite restored its original edge and review state.

## Confirmed behavior and remaining limitations

- Existing prerequisite eligibility remains server-side. In the authenticated synthetic page, subjects with an INC prerequisite, a failed prerequisite, missing verified completion, or an unverified prerequisite definition were listed as needing review with the corresponding unmet reason; they were not offered as selectable petition subjects.
- A verified no-prerequisite definition was exercised successfully. This does not establish that production BSIT subjects are ready: the production BSIT definitions remain unverified, as recorded in the standalone implementation report.
- Missing prerequisite records are submitted through the existing Academic Evidence interface in Student Settings. The new wizard links there and names missing subjects in the existing review panel; it does not duplicate that upload/reviewer workflow inside the petition form.
- Transferee equivalency is intentionally not inferred from OCR or student classification. An authorized academic verifier and institutional equivalency policy remain necessary before a transferred subject can satisfy a prerequisite.
- The existing petition grade field continues to accept the canonical legacy values `5.00`, `4.00`, `INC`, and `DRP`; this phase did not reinterpret target petition grades or define grade-equivalency rules.
- The Department Head review table displays the stored labeled reason text. No separate classification database column or migration was introduced.

## Exact next recommended action

Complete the isolated `tests/test_individual_petitions.php` fixture with valid synthetic assessment and paid-payment rows so the existing Accounting gate can be exercised without weakening assertions; fix its temporary-directory cleanup warnings, then rerun the suite. Also perform one isolated browser acceptance run that uploads prerequisite evidence, has the synthetic authorized verifier record a decision, verifies the exact subject record is linked, and then submits a dependent-subject petition. Keep production BSIT inactive until its subject identities/prerequisite definitions and verifier authorization are institutionally reviewed.

## Obsidian links

- [[STANDALONE_PREREQUISITE_MANAGEMENT_IMPLEMENTATION_REPORT]]
- [[Curriculum and Prerequisite Validation]]
- [[Implementation Status and Open Issues]]
- [[Schema and Relationships]]
