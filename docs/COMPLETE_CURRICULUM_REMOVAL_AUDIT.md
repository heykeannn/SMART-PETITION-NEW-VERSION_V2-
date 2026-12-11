# Complete Curriculum Removal Audit

**Date:** 2026-12-02  
**Project:** Smart Petitioned Subject Management System EVSU  
**Status:** Source audit complete; full curriculum-independent transition is blocked pending database backup and restore verification.

## Executive summary

Curriculum Management is not safe to remove from the data layer yet. It remains the exact subject identity namespace for student prerequisite evaluation, academic evidence, petition grouping, Accounting units/classification, and some PAOS labels. Removing its tables or dropping foreign keys now would break active and historical references. The durable solution must preserve distinct exact identities (including same-code/different-title variants), migrate only deterministically mappable rows, and retain uncertain prerequisite/evidence states as unverified.

This turn retired the Super Admin Curriculum Management page route and simplified the Accounting assessment presentation. It did not complete the required system-wide identity/data refactor. No curriculum tables, records, foreign keys, grades, or financial snapshots were modified.

## Findings

| Area | Current dependency | Safe disposition |
|---|---|---|
| Super Admin curriculum page | `superadmin/curriculum_management.php` exposed curriculum creation, activation, CSV/document import, curriculum subject setup, and prerequisite editing. | Page now redirects to Subject & Prerequisite Management. Import/parser/service files are retained because other code still references curriculum identity and historical import provenance. |
| Subject identity | `curriculum_subjects` and `curriculum_subject_definitions` hold exact program/curriculum-specific code, title, units, and lecture/lab hours. `subjects.subject_code` is globally unique, so `subjects` alone cannot represent duplicate-code title variants. | Replacement identity needs a program-scoped immutable exact identity key; code-only merging is unsafe. |
| Prerequisites | Migration 029 provides program-scoped prerequisite reviews/edges against global `subjects` IDs; the legacy eligibility implementation still evaluates curriculum-scoped edges and verification. | Integrate the standalone review workflow with exact identity variants before retiring legacy prerequisite data. Do not promote unknown records to verified. |
| Student academic records and evidence | `student_subject_records` and proof links refer to `curriculum_subject_id`; petition eligibility reads verified completion against that ID. | Add replacement identity links and deterministic backfill while preserving record IDs, review state, proof links, and source provenance. |
| Petition identity | `petitions` and `petition_groups` keep nullable curriculum subject IDs; `app/petitions.php` validates/group-locks by those IDs and checks grade-upload receipts against the exact code/title. | Refactor submit, duplicate checks, group keys, OCR receipts, and downstream reads together. |
| Academic-term offering | `subject_offerings` is keyed by global `subject_id + semester_id`, not exact program-specific identity. | Exact identity variants require a safe identity-aware offering or a proven unambiguous mapping. Preserve existing offerings. |
| Accounting | `app/group_accounting.php` requires curriculum identity plus curriculum units and lecture/lab hours; mixed classification intentionally requires clarification. | Use verified exact subject metadata, retain current formula and financial snapshots, and never infer a mixed-subject multiplier. |
| PAOS and approvals | PAOS snapshot code reads stored assessment fields and resolves exact identity through shared identity helpers; approvals use existing group/workflow keys. | Preserve immutable published financial/document snapshots and approval sequence. Refactor read-side identity only after exact mapping is available. |
| Registration/settings | Current registration and settings views have already been simplified in prior work, but student profiles/evidence data still carry academic/curriculum references. | Remove only user-facing fields that are no longer needed; keep historical academic/profile information until migration is verified. |

## Database and backup gate

The configured MariaDB connection probe failed with error 2002. The application database is not reachable in this environment. Therefore no fresh database backup could be taken, no isolated restore could be verified, and no live schema version, foreign key, row count, duplicate identity, orphan, or migration state could be confirmed. No migration or academic data/schema change was attempted. The repository schema dump and migration files are design evidence only; they do not establish the live database state.

## Risks and transition constraints

- Do not drop curriculum tables or constraints while the active service paths listed above still query them.
- Preserve historical curriculum/identity records and their primary keys.
- Keep equal-code identities separate when title, units, program, or source differs.
- Preserve verification status and evidence provenance; no synthetic grades, proof, or verified state.
- Continue excluding NSTP, Practicum, and Capstone 1/2 from the specified batch configuration without deleting existing catalog rows.
- Do not alter PAOS form layout, formula, approval chain, payment history, or stakeholder workflow.
- The Accounting presentation change is not a backend decoupling and must not be described as one.

## Verification

See [POST_CURRICULUM_REMOVAL_REGRESSION_REPORT.md](POST_CURRICULUM_REMOVAL_REGRESSION_REPORT.md) for checks run and unavailable acceptance tests.

## Implementation status

**Not complete.** A narrow UI/route slice is implemented. Full acceptance requires an accessible database, a fresh backup and isolated restore, a reviewed additive exact-identity migration, end-to-end service refactoring, and authenticated browser tests against that isolated environment.
