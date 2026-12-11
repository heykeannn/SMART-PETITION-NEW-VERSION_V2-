# Curriculum Removal Backend Completion Report

**Date:** 2026-12-02  
**Database:** `evsu_petition_system`  
**Implementation status:** **Backend deployed; operational student acceptance remains pending source-backed academic review.**

## Summary

The active database is reachable, Apache serves the application with HTTP 200, and the curriculum-independent Accounting/PAOS backend and student eligibility paths are deployed. Additive migrations 025, 026, 030, and 031 are recorded in the active ledger. Migration 006a was not rerun.

The standalone runtime uses exact program/subject identities, copied term offerings, verified prerequisite graphs, subject units and verified lecture/laboratory hours. It retains curriculum history and maps exact historical identities to the new IDs. Petition groups, petitions, student evidence records, and assessment snapshots can reference the standalone identity directly. Accounting uses the approved lecture/laboratory formula and centavo allocation, and PAOS uses saved assessment data and the same identity.

No uncertain academic data was verified during this work. All 80 active standalone identities remain `UNVERIFIED`, and all 52 migrated subject-specific requirements remain unresolved. The active student resolver therefore returns 56 preparation candidates but zero submit-eligible subjects; academic evidence options are also zero. This is fail-closed behavior, not a successful active-student petition test. The implementation is not declared fully complete until source-authorized review produces eligible real identities and the actual authenticated student workflow passes.

## Root cause

The application had two prerequisite stores and tied key runtime paths to curriculum placements:

- Student availability, petition grouping, prerequisite evidence, and OCR receipts carried `curriculum_subject_id` as the required identity key. Curriculum year/version/placement and curriculum review state consequently remained part of a student petition’s runtime path.
- Migration 029 added program-scoped prerequisite review and edges, but the student path still read curriculum-scoped edges and evidence.
- Accounting read academic units and lecture/laboratory classification from curriculum definitions. The active database also lacked migrations 025 and 026 even though the deployed PAOS/Accounting code depended on their revision and formula snapshot fields. Isolated testing exposed this: the first full workflow published an assessment but failed at PAOS V3 because the PAOS revision schema was absent.
- Exact subject identity could not safely be reduced to `subjects.subject_code`: historical/revised code variants can have different titles, units, or class hours.
- Existing requirement text included 50 ambiguous prerequisite records and two special requirements. Treating them as verified or silently dropping them would weaken academic safeguards.

## Code and migration changes

### Runtime changes

- `app/config.php` resolves names, units, lecture/laboratory hours, review state, and exact ID through `program_subject_identities` first, with a legacy mapping for retained curriculum records.
- `app/group_accounting.php` reads units and class hours from the exact standalone identity. It requires an identity verified by an authorized source review, accepts only LEC or LAB, and keeps the approved formula: hourly rate × subject units × weeks × 1.15 for LEC or 1.20 for LAB. It keeps centavo rounding, remainder allocation, and assessment snapshots.
- `app/paos.php` resolves the same exact identity and requires its authorized identity review for new PAOS generation. Existing PAOS snapshots and documents remain preserved.
- `app/curriculum_management.php` now routes student subject resolution through standalone identities when available. It checks program, active term, verified enrollment, active petition window, offering, identity review, prerequisite review and verified completion. It does not require curriculum activation, placement, version, or cohort assignment. Unresolved copied subject-specific requirements still block submission.
- `app/petitions.php` binds the submitted group and petition to `program_subject_identity_id`, and checks the exact identity/term against the upload receipt. Its legacy key alias is retained only for compatibility with the existing form payload.
- `app/academic_evidence.php` supports exact standalone prerequisite options, pending records, and authorized outcome review. It rejects cross-program, unverified, unrelated, or already-passed subjects. OCR continues to match exact code and title; OCR output remains preliminary and cannot verify a grade.
- `app/standalone_subject_prerequisites.php` adds source-backed identity review, standalone prerequisite updates, exact offering management, standalone identity creation that defaults to `UNVERIFIED`, and reviewed interpretations for preserved requirements. Verified prerequisite requirement interpretations must match the target’s verified prerequisite graph. Only the existing Fourth Year Standing rule is implemented as a special requirement; unsupported rules remain blocked.
- `superadmin/subject_prerequisite_management.php` and `assets/js/subject_prerequisite_management.js` expose standalone identities, exact prerequisite configuration, source-backed identity review, offerings, and requirement review. New identities are never marked verified by creation.
- `app/accounting_assessment_view.php` reads standalone subject units for the existing simplified Accounting view.

### Migrations applied to the active database

- **025** adds the existing append-only PAOS revision indexes and constraints needed by the deployed approval workflow. It does not rewrite approval history.
- **026** adds the existing financial formula snapshot fields and constraints. Existing assessment amounts and rows were preserved.
- **030** adds standalone exact identities, exact legacy maps, term offerings, prerequisite review/edge tables, subject requirement copies, and optional standalone identity references on groups, petitions, student records, and assessments. It preserves `curriculum_units` snapshots for legacy assessments and introduces `subject_units` for new calculations.
- **031** adds explicit review interpretation fields for migrated subject requirements. Every existing requirement remains `UNRESOLVED` by default.

Migration 029 was already present and was verified before deployment. Versions 27 and 28 remain absent; their reviewed migrations are independent of the tables and columns used by 030/031. They were not marked applied. No migration 006a execution occurred.

## Backup, isolated restore, and active database impact

### Backup and restore evidence

Two private backups were retained under the configured migration backup directory. Both were created with mode `0600`; no credentials were printed.

| Backup | Captured state | Bytes | SHA-256 | Restore/use |
|---|---|---:|---|---|
| `evsu_petition_system_pre_standalone_backend_20261202.sql` | Active schema 29, before 025/026/030 | 198,580 | `9960c98eed4597361f2cae6ea092fd667a493e188d45346e92a2f67f22c9f98f` | Restored into a disposable schema; migrations 025, 026, and 030 applied before full workflow regression. |
| `evsu_petition_system_pre_requirement_review_20261202.sql` | Active schema 30, before 031 | 248,329 | `873a1e9723106459541059ceb0d49f4e379ccd766e81b2c2699ec77a860f59f0` | Restored into a disposable schema; 031 applied and all 52 requirements confirmed unresolved. |

The migration 025/026 restore regression compared PAOS/control-number and assessment fingerprints, checked 93 retained foreign keys for orphans, and compared table counts. It passed. The migration 030 restore retained the historical rows and produced the exact mappings below. Disposable workflow schemas and their test uploads were dropped after the tests.

### Active row counts after deployment

| Data | Count |
|---|---:|
| Catalog subjects / program associations / legacy offerings | 80 / 80 / 59 |
| Historical curriculum subject rows | 52 |
| Standalone exact identities / exact historical identity maps | 80 / 52 |
| Preserved requirement rows / unresolved requirement rows | 52 / 52 |
| Legacy curriculum prerequisite edges / standalone prerequisite edges | 27 / 30 |
| Existing groups / petitions / assessments | 5 / 7 / 2 |
| Existing payments / PAOS documents / PAOS versions | 3 / 1 / 1 |
| Student subject completion records / academic proofs | 0 / 0 |

The 30 standalone prerequisite edges include the 27 preserved legacy edges and 3 edges already present in migration 029. Existing petition IDs, group IDs, subject IDs, payments, assessments, PAOS IDs, and approval history were not reset or deleted. All 5 groups, 7 petitions, and 2 assessments received exact standalone identity links. Historical curriculum rows and foreign-key references remain in place. No cascading deletes were introduced.

Active review-state counts:

- Standalone identities: **80 UNVERIFIED**.
- Standalone prerequisite reviews: 24 `UNVERIFIED`, 28 `PENDING_CONFIRMATION`, 26 `PROPOSED_WITH_PREREQUISITES`, 1 `VERIFIED_NO_PREREQUISITES`, and 1 `VERIFIED_WITH_PREREQUISITES`.
- Migration 029 reviews: 1 `PENDING_CONFIRMATION` and 3 `PROPOSED_WITH_PREREQUISITES`.
- Requirements: **52 UNRESOLVED**.

The two verified prerequisite states were carried forward only from exact matching legacy records; no unverified state was promoted. The pending CCNA review was retained as pending.

## Tests and verification

| Test/check | Result |
|---|---|
| Active PHP PDO connection | PASS — database identity returned `evsu_petition_system`; active migration ledger contains 25, 26, 29, 30, and 31. |
| Active application HTTP check | PASS — `http://localhost/SMART-PETITION-BACKUP/` returned HTTP 200. |
| Fresh backup restore and migrations 025/026 | PASS — protected restore, PAOS and assessment fingerprints, row counts, and foreign-key integrity verified. |
| Migration 030 on isolated restore | PASS — 80 identities, 52 exact legacy maps, 52 requirements, 30 combined prerequisite edges, and exact links for all existing petition groups, petitions, and assessments. |
| Migration 031 on isolated restore | PASS — all 52 requirements retained with applicability `UNRESOLVED`; active database remained version 30 during this check. |
| `tests/test_paos_full_workflow_regression.php` on a fresh restored schema through migration 031 | PASS — new identity defaults to unverified; Super Admin source review, verified prerequisite configuration, and term offering persist; standalone student eligibility works without curriculum placement; assessment publication; eight obligations; partial-payment gates; all five approval stages; six PAOS revisions under one control number; six PDF SHA-256 checks; protected role access. Synthetic fixtures and the test schema were removed afterward. |
| `tests/test_paos_migrations_025_026_restore.php` | PASS — migrations applied to an isolated restored database; 93 foreign keys and historical PAOS/assessment fingerprints preserved; active database unchanged during test. |
| `tests/test_migration_026_isolated.php` | PASS — historical fixed assessment retained; valid LEC accepted; incorrect multiplier and partial formula rejected. |
| `tests/test_paos_financial_computation.php` | PASS — LEC/LAB totals, approved multipliers, centavo rounding, remainder allocation, invalid/mixed inputs, standalone classification, PAOS formula text, and PDF generation. |
| `tests/test_petition_grade_record.php` | PASS — exact subject-row, term, grade-policy, incomplete, unmapped, and ambiguous OCR cases. OCR remains preliminary. |
| PHP lint for modified runtime, admin, and regression files | PASS — no syntax errors. |
| Active student resolver | PASS as a safety check — 56 preparation candidates, 0 eligible rows; no eligible identity or completion evidence was fabricated. |
| Active standalone evidence options | PASS as a safety check — 0 options because the current prerequisites and identities are not source-verified. |
| Authenticated browser acceptance / screenshots | NOT RUN — no authenticated session was established for this implementation pass. The HTTP response was checked without logging in. |

The isolated workflow uses explicitly synthetic test-only identities, enrollments, students, and financial fixtures; the regression drops its isolated database and upload directory. No synthetic academic completion or evidence records were written to the active database.

## Remaining limitations and completion gate

The code and additive schema are deployed, and isolated Accounting/PAOS integration passes. The live academic data is not ready for student submissions: all identities remain unverified, all 52 requirements remain unresolved, and no academic subject completion evidence exists. No official academic source was supplied for changing those states. As required, the implementation did not invent, infer, or automatically verify them.

An authorized academic reviewer must verify the exact code, title, units, class hours, prerequisite graph, and applicability of each preserved requirement against official sources. Then the actual authenticated student workflow must be exercised for subject search, prerequisite evidence review, OCR receipt binding, petition submission, Accounting publication, and PAOS generation. Until those checks pass on the active application, status remains **backend deployed / operational acceptance pending**, not complete.

No authenticated screenshots were captured. Financial formulas, existing PAOS documents, payments, and stakeholder approval ordering were preserved. The existing upload progress, cancel, and retry feature was not changed.
