---
title: "Phase 5.4.1.2 — Final Prerequisite Browser and HTTP Validation"
date: 2026-12-01
phase: "5.4.1.2"
task: "Final prerequisite browser and HTTP validation"
status: "Completed: isolated browser and HTTP workflows passed with targeted fixes"
pilot_program: "BSIT"
test_database: "evsu_test_phase5411_20261130"
production_curriculum_activated: false
migrations_executed: false
---

# Phase 5.4.1.2 — Final Prerequisite Browser and HTTP Validation

## Completion status

The remaining isolated browser and HTTP validation is complete. The synthetic student uploaded evidence through the real multipart route, an authorized synthetic reviewer recorded a decision, and the verified pass made a dependent subject available. Authenticated HTTP requests confirmed that a subject with an unmet prerequisite was rejected, a cross-curriculum subject ID was rejected, and a valid petition for a verified no-prerequisite subject succeeded. An injected audit failure rolled back the academic-evidence upload and removed its moved file.

Two targeted application defects were fixed: the upload service now includes the student's program ID when it locks the academic profile, and the Apply for Petition view now receives the resolved academic profile and target-year labels needed to render target context. No migration was run. Production curriculum ID 1 remains inactive.

## Isolated environment and protection

- Project: `/opt/lampp/htdocs/SMART-PETITION-BACKUP`.
- Disposable database: `evsu_test_phase5411_20261130`; database identity was checked before synthetic writes. No migration was run, and the existing Phase 5.2 test database was left untouched.
- Temporary application: `http://127.0.0.1:8054`, bound to loopback with a test-only database configuration, session directory, upload staging directory, synthetic application key, and synthetic reviewer-role allowlist.
- Test fixtures and academic files were synthetic. The student and reviewer authenticated through their normal login forms; no production credentials or student records were used.
- A disposable database trigger was used only to inject a transaction failure, then removed and verified absent.
- The final read-only production check returned: 3 students, 7 petitions, 0 academic proofs, 0 student subject records, curriculum ID 1 inactive, and no production verifier role allowlist configured. These match the pre-test baseline recorded in [Phase 5.4.1.1](./PHASE_5_4_1_1_PREREQUISITE_FUNCTIONAL_VALIDATION.md). No production write, verifier change, activation, or migration occurred.
- Final disposable schema counts: 9 proofs, 9 proof-record links, 7 verification-history rows, 9 subject records, and 1 synthetic petition. The injected trigger was absent.

## Browser observations

Playwright MCP inspected the isolated student and reviewer interfaces. Normal synthetic account authentication reached both pages. The student prerequisite selector included the exact curriculum-specific CACR requirement (IT 104, curriculum subject ID 56); after upload the student saw pending evidence. The reviewer queue displayed the same subject identity and offered explicit verified academic outcome options. After a verified passing outcome, the student interface showed the dependent subject IT 205 as available. A separate valid petition page displayed the submitted synthetic petition.

Screenshots captured from the isolated browser:

- [Student evidence pending](./screenshots/phase5412_student_evidence_status.png)
- [Reviewer outcome queue](./screenshots/phase5412_reviewer_outcome_queue.png)
- [Verified student record](./screenshots/phase5412_verified_student_record.png)
- [Eligibility after verified pass](./screenshots/phase5412_student_eligibility_after_pass.png)
- [Valid synthetic petition saved](./screenshots/phase5412_valid_petition_saved.png)

The reviewer page reported one console error: the temporary application returned 404 for `/favicon.ico`. This is a missing static icon only; no workflow request failed because of it. The student browser workflow had no failed workflow requests. The actual upload, decision, and petition results below were also checked directly in the isolated database.

## Actual HTTP and transaction results

| Scenario | Result |
|---|---|
| Multipart evidence upload for the exact CACR-required curriculum subject | **Passed.** HTTP request created proof 9 and subject record 9; `academic_proof_records` linked them. Proof and record were pending, verification history was empty for the new proof, and one submission audit event was recorded. |
| Authorized reviewer outcome | **Passed.** Normal reviewer UI submission recorded `verified` / `passed`, reviewer identity, timestamp, verification history, linked record outcome, and audit entry. |
| Dependent-subject availability after verified pass | **Passed.** Student view showed synthetic dependent subject IT 205 after IT 104 was verified passed. |
| Cross-curriculum / forged subject ID | **Passed.** Authenticated multipart request for curriculum subject ID 70 (same-code subject in a different curriculum version) was rejected with the exact prerequisite/CACR requirement validation message. No proof, record, audit, or petition was added. |
| Direct authenticated HTTP petition POST with unmet prerequisite | **Passed.** Valid student session and CSRF token were used. POST for IT 203 with unmet IT 102 returned an unavailable-subject validation message and created no petition. Rejection was attributable to server-side enrollment/program eligibility, not login or CSRF failure. |
| Valid petition with all tested conditions satisfied | **Passed.** Authenticated POST for synthetic subject IT 200, whose prerequisite definition was verified as none, and a valid synthetic petition proof resulted in one pending petition and document row. No petition was created for blocked IT 203. |
| Injected upload transaction failure | **Passed.** A test-only audit trigger raised an error during evidence submission. Proof, linked record, verification, and submission-audit counts remained unchanged; the newly moved file was removed. The trigger was dropped afterward. |
| Failed, INC, missing, pending, rejected, multiple-prerequisite, unverified-definition, unauthorized reviewer, duplicate/concurrent verification, cross-student linkage, and curriculum-version identity cases | **Passed in the prior isolated service suite:** 29 synthetic assertions, as documented in [Phase 5.4.1.1](./PHASE_5_4_1_1_PREREQUISITE_FUNCTIONAL_VALIDATION.md). Browser/HTTP execution in this phase additionally covered pending upload, authorized verification, forged curriculum ID, blocked direct petition POST, valid petition POST, and injected upload rollback. |

No grade thresholds, retake precedence, or academic equivalencies were inferred. A verified pass refers only to the synthetic reviewer decision in the disposable environment.

## Confirmed defects and fixes

1. **Evidence upload failed for an otherwise verified curriculum assignment.** The locked `student_academic_profiles` query omitted `program_id`, while `student_curriculum_assignment_is_verified()` requires it. The upload route therefore rejected a valid CACR-required subject. The query now joins `students` and retrieves the program ID. The actual multipart request passed afterward.
2. **Petition target context was blank.** The Apply for Petition controller did not assign the resolved academic profile or year labels consumed by the view. Those values are now assigned, and the rendered page displayed the synthetic student's target year, term, and curriculum.

Both fixes were validated in the isolated runtime. No schema or migration changes were made.

## Files inspected and modified

Inspected the Phase 5.4.1.1 report and its prerequisite evidence linkage context, relevant evidence service, petition eligibility and submission routes, student settings and application pages, academic reviewer page, and the synthetic test harness.

Files modified in this phase:

- `app/academic_evidence.php` — include `program_id` in the locked student curriculum profile query so the verified assignment check can complete.
- `app/apply_petition.php` — supply resolved academic profile and year labels to the existing view.
- `tests/test_phase5411_prerequisite_evidence.php` — mark the synthetic fixture email as verified so the fixture can use the normal student authentication flow.

PHP syntax checks passed for these three files. No unrelated workflows were changed by this phase.

## MCP and runtime results

- Playwright MCP opened the actual isolated student and reviewer pages, authenticated using synthetic accounts, inspected the prerequisite selector, pending evidence, reviewer outcome controls, verified record, eligibility display, and valid petition result, and captured the screenshots listed above.
- XAMPP PHP and MariaDB were used for the isolated and read-only production database checks. The application server used a separate test configuration and temporary storage locations.
- Production before/after checks matched: schema version 24 present; students 3; petitions 7; academic proofs 0; subject records 0; synthetic users absent; curriculum ID 1 inactive; production verifier roles empty.
- No active-database writes, migrations, curriculum activation, or production academic decisions occurred.

## Remaining blockers and exact next action

The required prerequisite service and HTTP validation passes, so the next recommended task is **Phase 5.4.2 — subject-level prerequisite readiness and curriculum-wide activation gate review**, scoped to determining whether a subject with verified identity and prerequisite status can safely be petitionable without unrelated curriculum-wide blockers. Preserve the current fail-closed behavior until an equally safe rule is demonstrated. Production verifier authorization and any institution-dependent grade, retake, standing, or evidence policies still require institutional approval; this phase made no such decisions.

## Obsidian links

- [[Curriculum and Prerequisite Validation]]
- [[Implementation Status and Open Issues]]
- [[Schema and Relationships]]
- [[INDEX]]
- [[PHASE_5_4_1_1_PREREQUISITE_FUNCTIONAL_VALIDATION]]
- [[PHASE_5_4_1_PREREQUISITE_EVIDENCE_LINKAGE]]
- [[PHASE_5_4_PREREQUISITE_SIMPLIFICATION_AUDIT]]
