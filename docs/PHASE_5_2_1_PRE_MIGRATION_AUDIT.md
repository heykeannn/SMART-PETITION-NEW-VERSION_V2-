# Phase 5.2.1: Pre-Migration Verification Audit

## 1. Executive Summary

Migration 020 is not applied in `evsu_petition_system` (schema max version remains 19; verification column absent). The migration is additive and compatible with the installed MariaDB version based on syntax inspection, but the runner executes DDL statements individually and cannot rely on transaction rollback. The implementation is structurally ready, but functional verification is blocked until migration 020 is applied to an isolated database.

## 2. Confirmed Implementation Status

- Phase 5.2 files exist and PHP syntax checks are reported as passed.
- Verification states `UNVERIFIED`, `VERIFIED_NO_PREREQUISITES`, and `VERIFIED_WITH_PREREQUISITES` are implemented in `app/curriculum_management.php`.
- Contradictory-state validation is implemented in `set_prerequisites()` and the CSV parser.
- Prerequisite edits invalidate verification only when the relationship set changes.
- Dashboard notice and Complete Academic Profile button exist in `student/student_dashboard.php` line 129.

## 3. Migration Safety Assessment

- Migration 020 adds four columns and one foreign key to `curriculum_subjects`; no destructive operations.
- It does not modify migration 019.
- Defaults: `prerequisite_verification_status` defaults to `UNVERIFIED`.
- Foreign key `prerequisite_verified_by` references `employees(employee_id)` with `ON DELETE RESTRICT`.
- Runner detects existing columns and records version 20 if needed.
- Risk: the runner splits SQL on semicolons and executes statements sequentially; MariaDB DDL implicit commits mean partial failure can leave the schema partially changed. The runner warns of this.
- Recommendation: GO for isolated testing only; NO-GO for production until backup and isolated execution are completed.

## 4. Database Compatibility Assessment

- `subjects.subject_code` has a global unique constraint (`Non_unique=0`).
- Existing 56 subject records use unique codes.
- Importing the revised BSIT curriculum by existing subject code will reuse the existing subject record and title; it cannot create a curriculum-specific variant with the same code.
- Historical petitions are not directly modified, but subject title changes would affect all curriculums using that subject record.
- No additional migration is included in Phase 5.2; a future version-aware subject identity design is required for same-code/different-title revisions.

## 5. Exact CSV Import Format

Header:

`program_code,curriculum_name,effective_academic_year,subject_code,curriculum_year_level,curriculum_semester,classification,prerequisite_subject_codes,prerequisite_verification_status`

Requirements:

- Exactly 9 columns.
- Prerequisite codes are semicolon-separated.
- Verification status must be one of `UNVERIFIED`, `VERIFIED_NO_PREREQUISITES`, or `VERIFIED_WITH_PREREQUISITES`.
- `VERIFIED_NO_PREREQUISITES` requires an empty prerequisite field.
- `VERIFIED_WITH_PREREQUISITES` requires at least one code.
- Duplicate mappings and circular dependencies are rejected.
- All rows are validated before confirmation; persistence is transactional.

## 6. Confirmed Bugs and Unresolved Issues

- Migration 020 not applied; runtime verification fields unavailable.
- Prerequisite verification status cannot be persisted until migration 020 is applied.
- Same-code/different-title curriculum revisions are unsupported due to global subject-code uniqueness.
- CACR, Fourth Year Standing, co-requisites, and undocumented AND/OR conditions are not first-class requirement types.
- Campus filtering is not implemented because no campus entity exists.

## 7. Curriculum Version Compatibility Assessment

- Current schema supports multiple curriculum versions per program.
- It does not support multiple subject titles for the same subject code.
- Safe rule: do not overwrite or merge existing subject records.

## 8. Special Academic Requirement Limitations

- Only direct subject-to-subject prerequisites are supported.
- Co-requisites, standing requirements, CACR, and condition groups are not supported.
- Unverified prerequisite information is explicitly distinguished from confirmed absence.

## 9. Regression Risks

- No changes to declared-grade, OCR, petition submission, approvals, accounting, payment, PAOS, notifications, or reports were identified in the Phase 5.2 modified-file list.
- Main risk is database schema drift if migration 020 is partially applied.

## 10. Verified and Unverified Test Results

Verified by source inspection:

- Contradictory-state validation.
- Verification invalidation on prerequisite changes.
- CSV validation and preview logic.
- Dashboard notice text.

Not tested:

- Migration 020 execution.
- Full browser/integration flows.
- Importing official BSIT data.

## 11. Required Repairs Before Migration

- Apply migration 020 only to an isolated database first.
- Verify backup and rollback procedure.
- Validate prepared CSV against the exact 9-column contract.
- Confirm no partial DDL failure.

## 12. Final Migration Readiness Verdict

Verdict: PARTIAL

Final migration recommendation: NO-GO — Critical repairs are required before migration. Migration 020 must first be applied and verified in an isolated database, with a verified backup, before any production or official-data import.