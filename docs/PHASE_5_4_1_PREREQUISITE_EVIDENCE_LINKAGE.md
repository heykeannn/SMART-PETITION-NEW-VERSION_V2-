---
title: "Phase 5.4.1 — Prerequisite Academic Evidence Linkage"
date: 2026-11-30
phase: "5.4.1"
task: "Prerequisite academic evidence linkage"
status: "Implemented; syntax and live schema checks passed; isolated functional validation remains blocked"
pilot_program: "BSIT"
production_curriculum_activated: false
migrations_executed: false
---

# Phase 5.4.1 — Prerequisite Academic Evidence Linkage

## Completion status

The missing application connection has been implemented using the existing schema. PHP syntax checks passed, and a read-only query confirmed that the configured active XAMPP database is schema version 24 with the required evidence and curriculum-specific record structures. This is **not functionally validated**: no disposable schema-24 clone exists, the available Phase 5.2 test database is earlier than schema 24, and the authenticated browser workflow could not be reached. No simulated academic decision was written to the active database.

## Confirmed root cause

`subject_record` evidence upload previously created only an `academic_proofs` row. `academic_evidence_review()` only changed that proof’s status and wrote `academic_proof_verifications`; it did not identify a `curriculum_subject_id`, create/update `student_subject_records`, or use `academic_proof_records`. Prerequisite eligibility reads `student_subject_records` by exact curriculum subject ID, so evidence could be verified without ever becoming an academic completion decision used by eligibility.

## Implementation decisions

- No migration was needed. Existing schema version 24 provides `academic_proofs.evidence_purpose`, the `academic_proof_records(proof_id, record_id)` bridge, curriculum-specific `student_subject_records.curriculum_subject_id`, canonical completion and verification statuses, reviewer identity/timestamp, verification history, and audit logging.
- Subject-record uploads now require an exact prerequisite subject selected from the student’s verified curriculum assignment. The server independently verifies the student, program, assignment/cohort, exact curriculum identity, reviewed prerequisite edge, absence of an already verified pass, and absence of another pending record for that subject.
- Upload creates a pending subject record (`not_started`, no grade) and connects it to the pending proof in one transaction. Upload, OCR, and student-declared values do not set academic completion.
- The authorized verifier must choose `passed`, `failed`, or `incomplete` when verifying subject-record evidence. The decision updates the linked student record, reviewer and UTC timestamp, proof state, proof verification history, and audit log in one transaction. Rejection never sets a completion outcome. Any error rolls the transaction back.
- Verification requires exactly one proof-record link owned by the proof’s student, and the curriculum subject must still belong to the student’s verified assignment and academic program. Duplicate decisions and inconsistent/cross-student links are rejected.
- Existing empty `ACADEMIC_FOUNDATION_VERIFIER_ROLES` configuration remains fail-closed. No production role or policy was enabled. No grade threshold, equivalency, term, or retake precedence rule was added. Existing eligibility’s “any verified pass satisfies” behavior remains unchanged and still needs an institutional retake policy decision.
- Legacy pending subject-record proofs without a linked record may be rejected, but cannot be verified into a result until they have a valid exact-subject link.

## Files inspected

- `docs/PHASE_5_4_PREREQUISITE_SIMPLIFICATION_AUDIT.md`
- `docs/PHASE_5_3_1_CURRICULUM_FUNCTIONAL_VALIDATION.md`
- `app/academic_evidence.php`
- `app/curriculum_management.php`
- `employee/academic_verification.php`
- `app/student_account_view.php`
- `student/student_settings.php`
- `assets/database/migrations/019_academic_curriculum_prerequisite_foundation.sql`
- `assets/database/migrations/024_student_academic_foundation.sql`
- `assets/database/schema/current_schema.sql`
- `tests/test_phase52_academic_verification.php`
- `tests/test_student_curriculum_eligibility.php`
- `app/config.php`, `app/bootstrap.php`, and `app/auth.php` for runtime, transaction, and verifier behavior

## Files modified or added

- `app/academic_evidence.php` — exact-subject upload validation, pending record/proof linking, transactional verifier outcome application, audit detail, and subject-aware evidence listings.
- `student/student_settings.php` — passes the exact curriculum-subject selection to the evidence service.
- `app/student_account_view.php` — exact prerequisite selector, student-visible subject association, and submit control behavior.
- `employee/academic_verification.php` — displays linked curriculum subject and requires a reviewer-selected academic outcome for verified subject records.
- `docs/screenshots/phase541_employee_login_gate.png` — screenshot of the authentication gate only.
- This report.

## Database relationships and live schema check

Read-only runtime checks against the configured local database confirmed:

- Database: `evsu_petition_system`; MariaDB 10.11.19.
- `schema_versions` contains version 24.
- `academic_proofs`, `academic_proof_records`, `academic_proof_verifications`, `student_subject_records`, `student_academic_profiles`, and `curriculum_subjects` exist.
- `academic_proofs.evidence_purpose` supports `subject_record`.
- `student_subject_records` supports exact curriculum-subject identity, `passed`/`failed`/`incomplete`, `pending`/`verified`/`rejected`, `verified_by`, and `verified_at`.
- `academic_proof_records` contains proof and record IDs; existing foreign keys connect both rows.
- Production verifier role configuration is empty. The implementation therefore rejects verification until the existing authorization mechanism is configured through institutional approval.

No active database writes, migrations, curriculum activations, student-record changes, petition changes, or verifier-role changes were made. The active schema was inspected only.

## MCP browser observations

Playwright MCP was used to navigate to the local academic verification page, inspect its accessibility snapshot, collect console messages and network diagnostics, and capture a screenshot. The browser redirected to `/employee/employee_login.php`; no authenticated session was available. The login page showed its normal sign-in controls, with zero console errors or warnings. The reviewer controls and student upload flow therefore remain unobserved in the live authenticated UI. No credentials were handled.

Screenshot: [phase541_employee_login_gate.png](./screenshots/phase541_employee_login_gate.png). It records only the login gate, not evidence of the integration UI.

## Actual validation results

- `/opt/lampp/bin/php -v`: PHP 8.3.37 available through approved host access.
- PHP syntax lint: **passed** for `app/academic_evidence.php`, `employee/academic_verification.php`, `student/student_settings.php`, and `app/student_account_view.php`.
- Active XAMPP/MariaDB schema inspection: **passed, read-only**, with the version and structures listed above.
- Production verifier fail-closed check: **confirmed**; no verifier roles are configured.
- Browser route: **observed**, redirect to Employee Login; reviewer and student flows not functionally inspected.
- Database workflow scenarios (passed, failed, INC, missing, pending, rejected, forged IDs, duplicate review, rollback, and direct petition POST): **not run**. The available `evsu_test_phase_5_2_2_20261129_130000` test database is not schema 24, and no disposable schema-24 clone is available. The active database was not used as a test target.
- Active production data preservation: no writes were performed by this task; a before/after row comparison was not run.

## Security and academic-integrity checks in code

- Reviewer authorization continues to use `academic_foundation_verifier()` and the existing environment allowlist; empty configuration fails closed.
- Student ID comes from the authenticated profile, not a submitted student ID. Subject ID is checked against the student’s currently verified curriculum assignment and an explicitly verified prerequisite edge.
- The proof must belong to the student, and exactly one linked record must belong to that same student before approval. The record’s subject must remain in the same verified curriculum assignment and academic program.
- Only the reviewer supplies the canonical completion outcome. The student upload, OCR, and text extraction do not set grades or passing status.
- Proof, record, decision history, and audit writes are transactional. No production database workflow tests were run, so rollback behavior is source-reviewed but not runtime-verified.
- The existing eligibility service continues to require a verified passing record for every prerequisite. Failed, INC/incomplete, missing, pending, and rejected states do not become passing outcomes. Existing petition-side server validation was not changed.

## Remaining blockers

1. Create or provide a **disposable schema-24 test database clone with synthetic student and authorized reviewer fixtures**. Do not use `evsu_petition_system` for writes; do not migrate the existing schema-23 Phase 5.2 test database as part of this phase.
2. Run focused transaction tests against that clone for pass, failed, INC, missing/pending/rejected evidence, multiple prerequisites, unauthorized reviewer, forged student/subject IDs, same subject code across curriculum versions, duplicate verification, rollback, and direct petition submission bypass. Verify protected student/petition rows remain unchanged.
3. Sign in manually in the existing Playwright browser tab, then inspect the student submission and academic reviewer interfaces. The present screenshot is only of the login gate.
4. Obtain institutional authorization before configuring production verifier roles. Institutional rules are still needed for acceptable academic source evidence, reviewer authority, grade equivalencies, and retake precedence. Do not infer these rules.

## Exact next recommended task

**Phase 5.4.1.1 — Isolated prerequisite evidence linkage functional validation.** Provision a sanitized schema-24 clone with synthetic fixtures, manually sign in to the Playwright browser, run the required decision/identity/rollback/direct-submission scenarios, and record before/after protected-table checks. Keep the production verifier configuration empty and do not activate BSIT curriculum ID 1.

## Obsidian references

- [[Curriculum and Prerequisite Validation]]
- [[Implementation Status and Open Issues]]
- [[Schema and Relationships]]
- [[INDEX]]
- [[PHASE_5_4_PREREQUISITE_SIMPLIFICATION_AUDIT]]
- [[PHASE_5_3_1_CURRICULUM_FUNCTIONAL_VALIDATION]]
