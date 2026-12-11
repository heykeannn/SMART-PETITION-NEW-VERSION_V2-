---
title: "Standalone Prerequisite Management Implementation Report"
date: 2026-12-01
status: "Partial implementation; isolated BSIT prerequisite workflow validated; production rollout blocked"
project: "Smart Petitioned Subject Management System EVSU"
scope: "Standalone prerequisite operations, student petition eligibility, BSIT pilot"
schema_version: 24
migrations_executed: false
production_records_modified: false
production_curriculum_activated: false
---

# Standalone Prerequisite Management Implementation Report

## Completion status

**Partial; not production-ready.** The operational Super Admin navigation is prerequisite-focused, ordinary student eligibility no longer requires an active curriculum or a verified student curriculum assignment, and the isolated BSIT workflow passed focused prerequisite, evidence, settings, and HTTP checks.

The application still uses exact `curriculum_subjects` identities internally because the existing prerequisite relationship schema is keyed to those IDs. The active BSIT rows can serve as identity anchors without curriculum activation. The active BSIT definitions remain unreviewed, so production students still cannot safely use them. This work did not create a new global subject identity model or change the database schema.

## Implementation decisions

- The Super Admin sidebar and normal section navigation now present **Prerequisite Management** as the only workflow in this module. The primary view filters by academic program, offers code/title search, shows prerequisite definitions and review status, and links to the existing editor. Curriculum import, activation, cohort, and mapping routes and data remain in the codebase as legacy/supporting internals; they are not linked from the normal prerequisite interface.
- Prerequisite relationships continue to use the tested prerequisite service and exact program-scoped subject identity. A changed relationship list resets review; no relationship list means no prerequisites only after an explicit verified decision. Ambiguous repeated codes remain excluded until resolved.
- No bulk prerequisite import was added: the existing schema does not provide a safe provenance/identity-resolution batch workflow, and imported rows must not be treated as reviewed automatically.
- `student_petition_profile()` now requires a student profile, academic program, target year, and target semester. It no longer requires active curriculum status, admission cohort mapping, or curriculum assignment verification.
- Petitionable subjects are derived by program, target, active offering, verified enrollment, petition window, and existing petition restrictions. The existing server-side eligibility check still blocks unresolved identities, unverified prerequisite definitions, missing/failed/INC/pending prerequisite outcomes, and applicable unsatisfied requirements.
- Academic evidence can be associated with the exact program subject identity without requiring a verified curriculum assignment. Existing proof ownership, authorized reviewer, outcome verification, and transaction safeguards remain in use.
- Student registration and settings retain program, current year, target year, and target semester. Settings no longer render a curriculum subject preview or curriculum-specific target-period copy. The account save path preserves any existing internal assignment without allowing a student to set it.
- PAOS, Accounting, payment, and approval code was not changed. Accounting still requires verified units and lecture/lab inputs; mixed components remain blocked for institutional clarification.

## Files modified

- `app/curriculum_management.php` — program/target-only profile readiness, exact identity resolution, and prerequisite eligibility independent of active status or student assignment.
- `app/academic_evidence.php` — exact program-scoped evidence selection and review without curriculum-assignment gating.
- `app/apply_petition.php` — petition-side eligibility messaging and use of program/target profile.
- `app/register_student.php` — registration profile creation without a required curriculum assignment.
- `student/student_dashboard.php` — Academic Petition Profile presents program, current year, target year, and target semester.
- `student/student_register.php` — target semester label no longer refers to a curriculum period.
- `student/student_apply.php` — removed curriculum-centric eligibility copy.
- `app/student_account_view.php` — target semester wording, removed curriculum subject preview, and revised prerequisite evidence guidance.
- `student/student_settings.php` — removed student-facing curriculum preview and curriculum/cohort warning preparation.
- `app/student_settings.php` — settings keeps target preferences independent of curriculum assignment and uses petition-year wording.
- `superadmin/curriculum_management.php` — prerequisite-focused module title/navigation and persistent program filter after review actions.
- `superadmin/components/superadmin_sidebar.php` — module navigation label changed to Prerequisite Management.
- `tests/test_student_curriculum_eligibility.php`, `tests/test_phase543_prerequisite_admin.php`, `tests/test_phase5411_prerequisite_evidence.php` — regression expectations and synthetic fixtures for the new eligibility path.

No schema, migration, PAOS, Accounting, payment, or approval-workflow file was modified for this task.

## Database protection and production audit

Before implementation, a full active database backup was created at `/tmp/evsu_standalone_prerequisite_backup_20261201/evsu_petition_system_prechange.sql` with mode `0600`. Its SHA-256 is `7d988c810f80b348a594d575ea1fec3f1da2d8a03374ead517ba3354a6609a1c`.

The evidence regression ran on a new schema-only clone, `evsu_standalone_prereq_20261201e`, created from active DDL with zero production rows. The authenticated UI/HTTP test used the separate disposable schema `evsu_standalone_prereq_20261201d`. No production migration, curriculum activation, student-grade update, evidence verification, or petition write was made.

Final read-only counts in `evsu_petition_system` matched the pre-test baseline:

| Production check | Final result |
|---|---:|
| Schema | 24; MariaDB 10.11.19 |
| Students | 3 |
| Petitions | 7 |
| Petition groups | 5 |
| Academic proofs / proof links / subject records | 0 / 0 / 0 |
| Active BSIT curriculums | 0 |

### Current BSIT readiness (read-only)

- Curriculum ID 1 remains inactive; 52 subject identity rows are present.
- Subject document review states: 28 `EXTRACTED`, 24 `REVIEW_REQUIRED`.
- Prerequisite review state: all 52 rows are `UNVERIFIED`; there are zero stored prerequisite relationships.
- The two source notes about TOPCIT and DICT remain `REVIEW_REQUIRED`. Their scope and meaning were not inferred.
- Verified admission-cohort mappings: 0. The new student petition path does not require these mappings, but existing activation controls retain their safeguards.
- Production academic verifier allowlist: not configured. Student academic profiles: 1, with a target preference; 0 curriculum assignments. Curriculum assignment is no longer a student eligibility prerequisite.

The existing 52-row catalog makes a BSIT pilot possible without activating the curriculum, once an authorized academic reviewer resolves each exact identity and prerequisite definition and the institution establishes the required verifier authorization. The unresolved TOPCIT/DICT notes currently remain a fail-closed curriculum-level blocker because the schema does not say which subjects they apply to. No prerequisite relationship was inferred from the document.

## Actual regression and browser results

### Regression suites

| Test | Actual result |
|---|---|
| `tests/test_student_curriculum_eligibility.php` | **29 assertions passed** against `evsu_test_phase5411_20261130`; includes no curriculum assignment/activation requirement, prerequisite outcome checks, duplicate identities, and rollback preservation. |
| `tests/test_phase543_prerequisite_admin.php` | **14 assertions passed** against the isolated schema-24 test DB; add/remove, review reset, duplicate/self/circular/cross-curriculum rejection, explicit no-prerequisite decision, and audit record. |
| `tests/test_phase5411_prerequisite_evidence.php` | **30 assertions passed** on the fresh schema-only clone `evsu_standalone_prereq_20261201e`; includes pass/fail/INC/missing/pending/rejected, CACR evidence selection, reused codes, unauthorized/cross-student review, concurrent duplicate review, and transaction rollback. |
| `tests/test_paos_financial_computation.php` | Passed the database-free lecture/lab calculation, cent allocation, invalid-input, classification, snapshot, and synthetic PDF checks. |
| PHP syntax checks | No syntax errors in the 15 changed application/test PHP files checked. |

An initial evidence-suite retry on the previously used fixture DB was stopped by a duplicate synthetic department code. No rows were deleted. The successful 30-assertion run used the new empty schema-only clone.

### Authenticated Playwright MCP checks

Using the normal login pages and synthetic accounts in the isolated app:

- The Super Admin sidebar and page title say **Prerequisite Management**. The primary page provides program filtering, an exact identity-set selector where multiple historical sets exist, subject search, prerequisite status/relationships, and the existing editor. No document import, curriculum activation, cohort, or subject-mapping link appears in the normal module navigation.
- The synthetic admin added and removed an isolated prerequisite, observed its review reset to `UNVERIFIED`, and explicitly confirmed a no-prerequisite definition with a synthetic source reference. The program filter remained selected after save. These changes were limited to the disposable database.
- Student Dashboard showed Academic Program, Current Year Level, Target Academic Year Level, and Target Semester; no curriculum activation/assignment notice was displayed.
- Student Settings showed the preserved account fields and target preferences, and no curriculum assignment, admission year, activation, or subject-preview block. Saving unchanged synthetic profile values returned “Your profile changes have been saved.”
- Apply for Petition listed the eligible synthetic IT 200 no-prerequisite subject and gave exact blocked reasons for an INC prerequisite, a failed prerequisite, a missing verified prerequisite record, and an unverified prerequisite definition.
- An authenticated multipart POST using the valid browser session and CSRF token attempted to petition a synthetic subject whose required prerequisite was INC. The server returned the unavailable-subject validation response; no petition was created by that request.
- A valid synthetic no-prerequisite petition POST succeeded, produced one isolated petition/group/member/document, and appeared in the student’s My Petitions page. It did not touch production data.
- Student registration was inspected in source for its program/current-year/target-year/target-semester controls, but completing registration end-to-end was not tested because it requires the separate email verification/OTP flow.
- Evidence upload and authorized review were validated by the isolated service regression suite; this run did not repeat the browser OCR upload/reviewer workflow.
- The authenticated Apply page had zero console errors/warnings on its final reload and its application/static requests returned HTTP 200. Two session-wide errors were recorded during setup only: an unauthenticated Employee Login CSRF 419 and missing `/favicon.ico` 404. Neither occurred on the final functional page reload.

### Screenshots

All screenshots show synthetic data from the disposable test environment.

![Prerequisite Management page](./screenshots/standalone_prerequisite_management_final.png)

![Student Dashboard profile](./screenshots/standalone_student_dashboard.png)

![Student Settings](./screenshots/standalone_student_settings.png)

![Apply for Petition eligibility](./screenshots/standalone_apply_for_petition.png)

![Synthetic petition in My Petitions](./screenshots/standalone_student_my_petitions.png)

## Retained dependencies and remaining blockers

1. **Subject identity storage:** prerequisite edges remain keyed to `curriculum_id` and `curriculum_subject_id`; the UI filters existing exact identity sets. No standalone program-subject identity table exists. For programs without reviewed subject identity rows, the system cannot yet configure prerequisite rules without the legacy identity/mapping path. Do not automatically match by global subject code.
2. **Production BSIT review:** all 52 prerequisite definitions are unverified and no relationships are stored. Extracted rows must be checked against official sources by an authorized reviewer before they can authorize petitions.
3. **TOPCIT/DICT policy and scope:** the notes are unresolved and curriculum-wide in the existing schema. Removing this fail-closed check without determining the affected subjects would assume institutional policy; leaving it in place can block otherwise unrelated BSIT subjects. The institution must clarify the exact applicability, or the data model must be extended so the requirement is attached to the affected subjects.
4. **Reviewer authorization:** production verifier roles/allowlist are not configured. Obtain institutional authorization before configuration.
5. **Student registration:** source was inspected, but email/OTP registration was not exercised end-to-end.
6. **PAOS and approvals:** no PAOS, Accounting, payment, or employee approval flow was modified. Only the database-free financial computation regression ran; the complete multi-role workflow was not rerun in this task. The existing PAOS/Accounting data source still expects curriculum-specific verified financial inputs. This report does not claim a full PAOS regression pass.

## Recommended next actions

1. Have an authorized academic reviewer verify the 52 BSIT exact subject identities and confirm each prerequisite definition, including explicit no-prerequisite decisions from official sources.
2. Obtain institutional decisions on TOPCIT and DICT applicability and configure the authorized reviewer allowlist. Keep production fail-closed until then.
3. Decide whether the existing curriculum-subject identity rows are an acceptable retained BSIT identity anchor or authorize a separately reviewed schema/design phase for a program-subject identity model. Do not infer cross-version subject equivalence.
4. In a separate isolated acceptance phase, exercise student registration/OTP, reviewer UI, OCR evidence upload, and the complete PAOS/Accounting approval path before rollout.
5. Only after those decisions and tests, plan any production deployment or activation under a separate explicit authorization. This implementation did not activate BSIT or run migrations.

## Obsidian links

- [[Curriculum and Prerequisite Validation]]
- [[Implementation Status and Open Issues]]
- [[Schema and Relationships]]
- [[PHASE_5_4_PREREQUISITE_SIMPLIFICATION_AUDIT]]
- [[PHASE_5_4_2_SUBJECT_LEVEL_PREREQUISITE_ELIGIBILITY]]
- [[PHASE_5_4_3_SIMPLIFIED_PREREQUISITE_MANAGEMENT]]
