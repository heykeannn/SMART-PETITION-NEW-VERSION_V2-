---
title: Adaptive Petition Application Completion Report
date: 2026-12-01
status: Isolated workflow validated; production adoption blocked pending authorized schema change
phase: Adaptive Petition Application Completion
project: Smart Petitioned Subject Management System EVSU
---

# Adaptive Petition Application Completion Report

## Status

The requested application behavior was implemented and validated against a disposable schema-only database with synthetic students, evidence, and reviewers. The isolated student and reviewer workflow succeeded, the prerequisite regression suites passed, and the full synthetic approval workflow completed.

Production rollout is not ready. The active database remains schema version 24 and defines `petitions.declared_grade` as `NOT NULL`. Non-failed petition reasons must not invent a target-subject grade, so the server correctly fails closed for those reasons against that production schema. Migration 027 is prepared but was not executed. No production academic record, petition, verifier configuration, or curriculum status was changed.

## Implementation

The petition flow now distinguishes the reason for petition from prerequisite completion evidence. A failed-subject reason requires the student's declared legacy grade and a reason-supporting academic document. Other reasons do not require or persist a target-subject grade; their supporting document is optional. The existing schema field is retained for backward compatibility, and new non-failed reasons store NULL after the database is migrated.

Students can select applicable subjects for application preparation while a prerequisite is missing or awaiting review. The interface shows exact prerequisite code/title, completion status, missing or pending evidence, and classification-specific instructions. It offers the existing academic evidence service in the guided form. Upload creates pending evidence linked to the exact curriculum-specific subject; only an authorized reviewer can verify an outcome. Application fields are preserved in the student's session during review. Preparation does not permit final submission: the server rechecks offering, verified enrollment/program applicability, prerequisite identity and status, petition term, duplicate submission, and other existing eligibility conditions.

Verified no-prerequisite subjects skip prerequisite evidence controls. EVSU students receive Student Portal grade retrieval instructions and can submit screenshots or official records. Transferees can submit previous-school records; matching codes, titles, and OCR output do not establish equivalency. OCR remains preliminary and cannot grant academic credit or eligibility.

## Files Inspected and Modified

Implementation files changed for this task:

- `app/apply_petition.php`
- `app/petitions.php`
- `app/academic_evidence.php`
- `app/curriculum_management.php`
- `student/student_apply.php`
- `assets/js/student_apply.js`
- `assets/css/student_apply.css`
- `assets/database/schema/current_schema.sql`
- `assets/database/documentation/MIGRATION_HISTORY.md`
- `assets/database/migrations/027_optional_petition_declared_grade.sql` (prepared only; not run in production)
- `department_head/view_petition.php`
- `campusdirector/view_petition.php`
- `app/petition_detail.php`
- `tests/test_individual_petitions.php`

The test fixture change adds synthetic assessment, issued fee assessment, and paid/verified payment rows required by the real Accounting approval gate. Assertions and payment requirements were not weakened. The full approval chain was exercised, including PAOS generation.

The checkout already contained uncommitted work from earlier tasks. Those pre-existing changes were preserved; this report does not attribute unrelated changes to this task.

## Database Protection

Testing used disposable database `evsu_adaptive_test_20261201`, built from the repository schema with synthetic fixtures and a separate PHP session directory, private upload directory, temporary upload directory, application key, and verifier allowlist. No production rows were copied into it. The migration was applied only to this disposable database for testing no-grade petition submission.

Read-only production observations after testing:

- Schema marker: 24.
- Students: 3.
- Petitions: 7.
- Petition groups: 5.
- Academic proofs, proof links, and student subject records: 0 each.
- BSIT curricula: 1; active curricula: 0.
- `declared_grade` nullable: NO.
- Schema version 27 recorded: no.

The test database contained two successful synthetic petition cases: a transferee transfer-deficiency petition with NULL target grade and a failed-subject petition with declared grade 5.00 and a linked reason document. An authenticated request for an unverified target subject was rejected; no petition for that target/term was created. These test records were confined to the disposable database.

## Actual Test Results

### Isolated service and regression tests

- `tests/test_student_curriculum_eligibility.php`: **29 assertions passed**; changes rolled back.
- `tests/test_phase543_prerequisite_admin.php`: **14 assertions passed**; test relationships/review state restored.
- `tests/test_phase5411_prerequisite_evidence.php`: **30 assertions passed** on the fresh schema-only clone, including pass/fail/INC, missing/pending/rejected evidence, resubmission, cross-student/curriculum protection, duplicate/concurrent verification, unauthorized reviewer, and rollback cases.
- `tests/test_individual_petitions.php`: **164 checks passed**. Synthetic assessments and valid paid/verified payment records satisfied the unchanged Accounting gate; the complete approval workflow and PAOS generation completed. The fixture cleaned up its own isolated database and files.
- PHP syntax checks passed for the changed PHP handlers/views and Node syntax validation passed for `assets/js/student_apply.js`.

### Authenticated Playwright MCP workflow

The browser used the isolated PHP runtime and synthetic student/reviewer accounts. It exercised:

1. A transferee selected a subject with one previously verified prerequisite and one incomplete prerequisite. The application listed the exact unmet prerequisite and its status.
2. The student uploaded a synthetic multipart academic record from the guided application. The interface returned to the saved application with evidence pending and submission disabled.
3. An authorized synthetic academic reviewer reviewed the evidence and recorded a verified passing outcome.
4. The exact curriculum-specific student subject record was updated and linked to the proof; reviewer identity, timestamp, and verification history were present.
5. Reloading the application showed all prerequisites as verified passed. The dependent subject became eligible and the transferee submitted without a fabricated target grade. Classification and petition reason persisted.
6. An authenticated direct HTTP submission for a subject with unverified prerequisite definition was rejected by the server. The corresponding petition count remained zero.
7. An existing EVSU student selected an explicitly no-prerequisite subject and a failed-subject reason. The interface showed EVSU Student Portal instructions, required a declared grade and reason evidence, and submitted the synthetic case with the reported grade and linked document.
8. The no-prerequisite subject displayed no prerequisite evidence controls. After final reload, the student page had zero console errors or warnings.

The isolated academic reviewer page produced no application errors; the browser reported an unrelated missing favicon request during the test setup. Browser interactions used synthetic data only.

### Screenshots

All screenshots contain synthetic application data:

- [Wizard start](./screenshots/adaptive_petition_completion_step1.png)
- [Prerequisite preparation and pending evidence](./screenshots/adaptive_petition_completion_prerequisite_pending.png)
- [Reviewer pending evidence view](./screenshots/adaptive_petition_completion_reviewer_pending.png)
- [Verified prerequisites and submission](./screenshots/adaptive_petition_completion_verified_submission.png)
- [Failed-subject reason evidence](./screenshots/adaptive_petition_completion_failed_reason.png)
- [Verified no-prerequisite state](./screenshots/adaptive_petition_completion_no_prereq.png)

## Remaining Limitations and Blockers

1. **Production schema blocker:** active schema 24 requires `declared_grade`. Until a separate migration approval is granted and migration 027 is applied through the approved backup/change process, non-failed reasons cannot be accepted by production. The handler returns an explicit fail-closed message rather than storing a placeholder grade.
2. **Production academic readiness:** the existing BSIT curriculum is inactive. Its prerequisite definitions, student applicability assignments, and reviewer authority still require institutional review and authorization. This task did not alter them.
3. **OCR and equivalency:** OCR extraction is only a preliminary aid. No automated authenticity, grade, or transfer-credit decision is made. Equivalency requires authorized manual review under institutional policy.
4. **Coverage boundary:** authenticated end-to-end browser scenarios were run in the isolated synthetic environment. No production browser submission or real student evidence was used.

## Exact Next Action

Review migration 027 together with any other pending schema changes, obtain explicit authorization, take and verify a fresh production backup, then apply the approved schema change in a controlled maintenance window. Confirm the schema marker and `declared_grade` nullability, and run a production-safe smoke test before enabling non-failed petition reasons. Separately obtain institutional approval for reviewer authorization and BSIT prerequisite/applicability review. Do not activate the production curriculum as part of this report.

## Obsidian Links

- [[ADAPTIVE_PETITION_APPLICATION_IMPLEMENTATION_REPORT]]
- [[STANDALONE_PREREQUISITE_MANAGEMENT_IMPLEMENTATION_REPORT]]
- [[PHASE_5_5_FINAL_PREREQUISITE_INTEGRATION_REPORT]]
- [[EVSU_FULL_SYSTEM_ARCHITECTURE_AUDIT]]

## Documentation Integrity

An identical copy of this report is stored in the Obsidian project development folder. Both reports and the six screenshots are SHA-256 checked after copying.
