# Phase 5.2.3 — Subject Identity Compatibility Repairs

Date: 2026-11-28  
Active database: `evsu_petition_system`  
Retained isolated test database: `evsu_test_phase_5_2_3_20261128_011900`

## Readiness outcome

An additive curriculum-specific subject definition architecture was implemented and tested only in isolated databases. Migration 021 was not applied to the active database. The active database remains at schema version 19 with no version 20 or 21 record.

The architecture supports same-code/different-title revisions such as legacy IT 353 “Data Mining and Analytics” and revised IT 353 “Systems Integration and Architecture” without changing the global `subjects.subject_code` constraint or overwriting the legacy subject row.

Official EVSU Ormoc BSIT Revised S.Y. 2025–2026 data was not imported.

## Active database integrity verification

Fresh backup:

[evsu_petition_system_phase_5_2_3_20261128_011636.sql](C:/xampp/evsu_backups/evsu_petition_system_phase_5_2_3_20261128_011636.sql)

The backup is persistent and outside the public web directory. It was created with `mysqldump --single-transaction --routines --triggers --skip-events --hex-blob`; the application account lacks event-inspection permission, so event definitions were excluded and inspected separately.

The dump was inspected before restoration and contained no executable `CREATE DATABASE` or `USE` statement. It was restored into an isolated database, never into the active database.

Active read-only verification after development:

| Check | Result |
|---|---:|
| maximum schema version | 19 |
| migration 020 present | no |
| migration 021 present | no |
| `curriculums` | 0 |
| `curriculum_subjects` | 0 |
| `subject_prerequisites` | 0 |
| `subjects` | 56 |
| `petitions` | 7 |

The restored pre-test database had matching row counts and an identical data-only `mysqldump` comparison across all base tables. `CHECKSUM TABLE` values matched for the tables; the `notifications` checksum differed at the table-metadata level, so it was separately compared with row-level `--skip-extended-insert` dumps and was identical.

Primary keys, foreign keys, table auto-increment metadata, triggers, routines, and event metadata were inspected. No triggers or stored routines were present; no active events were returned. A complete normalized metadata diff for every index option and every auto-increment property was not generated, so the verification is strong for row contents and referential structure but not a formal byte-for-byte server metadata certificate.

The Phase 5.2.2 report’s accidental restore incident remains disclosed there. No automatic restore or active-database write was performed during this phase.

## Confirmed root cause and dependency assessment

The current `subjects` table has:

- stable `subject_id` referenced by petitions, petition groups, faculty assignments, offerings, subject-program links, assessments, payments, and reports;
- globally unique `subject_code`;
- globally stored `subject_name` and `units`.

`curriculum_subjects` currently maps a curriculum to a global `subject_id`, so it cannot store two titles or unit definitions for the same code in different curriculum versions. Existing petition and PAOS paths resolve through `subject_id`, which is why changing the global title would corrupt historical meaning.

The safe split is:

- historical and operational identity: existing `subjects.subject_id`;
- curriculum display/academic identity: new `curriculum_subject_definitions` row keyed to a curriculum mapping;
- new petition identity: nullable `curriculum_subject_id` on new petition groups and petitions;
- historical compatibility: existing group and petition rows retain null variant references and continue resolving through `subject_id`.

This preserves stable relationships while allowing the revised curriculum to present its own title, code, units, hours, and source reference.

## Created and modified files

Created:

- [assets/database/migrations/021_curriculum_subject_identity_variants.sql](C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/assets/database/migrations/021_curriculum_subject_identity_variants.sql)
- [tools/migrate_subject_identity.php](C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/tools/migrate_subject_identity.php)
- [docs/PHASE_5_2_3_SUBJECT_IDENTITY_COMPATIBILITY.md](C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/docs/PHASE_5_2_3_SUBJECT_IDENTITY_COMPATIBILITY.md)

Modified:

- [app/curriculum_management.php](C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/app/curriculum_management.php)
- [app/petitions.php](C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/app/petitions.php)
- [app/group_accounting.php](C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/app/group_accounting.php)
- [app/paos.php](C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/app/paos.php)
- [app/superadmin_reports.php](C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/app/superadmin_reports.php)
- [workflow.php](C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/workflow.php)
- [superadmin/curriculum_management.php](C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/superadmin/curriculum_management.php)
- [superadmin/view_petition.php](C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/superadmin/view_petition.php)
- [department_head/view_petition.php](C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/department_head/view_petition.php)
- [campusdirector/view_petition.php](C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/campusdirector/view_petition.php)
- [student/view_petition.php](C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/student/view_petition.php)
- [assets/templates/curriculum_import_template.csv](C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/assets/templates/curriculum_import_template.csv)

The final template link above is intentionally the workspace file; its filesystem target is `C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/assets/templates/curriculum_import_template.csv`.

## Migration 021

Migration 021 adds:

### `curriculum_subject_definitions`

- `curriculum_id`
- `curriculum_subject_id`
- curriculum-specific `subject_code`
- curriculum-specific `subject_title`
- `academic_units`
- `lecture_hours`
- `laboratory_hours`
- `source_reference`
- unique mapping and `(curriculum_id, subject_code)` constraints
- foreign keys to `curriculums` and `curriculum_subjects`

### New nullable references

- `petition_groups.curriculum_subject_id`
- `petitions.curriculum_subject_id`

The old unique `(subject_id, semester_id)` group constraint is replaced by a unique `(curriculum_subject_id, semester_id)` constraint. A supporting non-unique `(subject_id, semester_id)` index preserves the existing subject-offering foreign key. Historical groups remain null in the new column and are not rewritten; new variant-aware groups are separated by curriculum mapping.

The runner:

- accepts only `evsu_test_phase_5_2_3_YYYYMMDD_HHMMSS` targets;
- verifies `SELECT DATABASE()` before DDL;
- requires migration 020;
- checks dependency tables and every column, index, and foreign key;
- repairs individually missing objects after a partial DDL state;
- refuses a database that already records version 21 while its objects are incomplete;
- records version 21 only after complete post-migration validation;
- does not depend on MariaDB transaction rollback for DDL.

## Curriculum management integration

The Super Admin curriculum interface now supports:

- viewing the effective curriculum-specific code/title/units;
- editing code, official title, units, lecture hours, laboratory hours, and source reference for one curriculum mapping;
- clearly preserving the global subject record and historical records;
- displaying same-code variants separately by curriculum;
- using curriculum-specific identities for prerequisite display and resolution.

The existing prerequisite verification state remains on `curriculum_subjects`; relationship changes still invalidate verification.

## CSV specification

The original nine-column contract remains accepted:

`program_code,curriculum_name,effective_academic_year,subject_code,curriculum_year_level,curriculum_semester,classification,prerequisite_subject_codes,prerequisite_verification_status`

The new fifteen-column identity contract is:

`program_code,curriculum_name,curriculum_version,effective_academic_year,subject_code,subject_title,academic_units,lecture_hours,laboratory_hours,curriculum_year_level,curriculum_semester,classification,prerequisite_subject_codes,prerequisite_verification_status,prerequisite_source_reference`

Rules:

- the header must match one contract exactly;
- legacy rows reuse an existing active global subject;
- identity rows may reuse an existing subject ID while storing curriculum-specific data in the definition table;
- identity rows may create a new global subject only when the code does not already exist;
- an existing global subject is never overwritten;
- duplicate mappings within one curriculum are rejected;
- prerequisites resolve only to mappings in the same curriculum;
- verification values remain `UNVERIFIED`, `VERIFIED_NO_PREREQUISITES`, or `VERIFIED_WITH_PREREQUISITES`;
- `VERIFIED_NO_PREREQUISITES` cannot contain codes;
- `VERIFIED_WITH_PREREQUISITES` requires at least one code;
- source references are limited to 255 characters;
- preview and confirmation remain separate, and commit is transactional.

The updated template is [curriculum_import_template.csv](C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/assets/templates/curriculum_import_template.csv). It uses the fifteen-column identity format. No official BSIT record was imported.

## Isolated migration and functional results

Migration sequence on isolated database `evsu_test_phase_5_2_3_20261128_011900`:

1. Restored the fresh active backup into a disposable `5_2_2` database.
2. Applied and validated migration 020 with the hardened Phase 5.2.2 runner.
3. Restored that post-020 state into the uniquely named `5_2_3` database.
4. Applied migration 021 successfully.
5. Repeated migration 021 successfully; no duplicate objects were created.

Recovery testing also passed on a disposable partial state containing the new table/columns without its indexes and foreign keys. The runner repaired the missing objects and registered version 21. A separate premature-version test recorded version 21 while deliberately removing a required foreign key; the runner stopped safely and refused to continue or re-record it.

Synthetic same-code test results:

| Test | Result |
|---|---|
| Same global code in two curriculum versions | PASS |
| Different curriculum-specific titles | PASS |
| Historical global subject title unchanged | PASS |
| Same-curriculum prerequisite resolution | PASS |
| Cross-curriculum prerequisite rejection | PASS |
| Two petition groups for same code/term but different curriculum mappings | PASS; groups remained separate after the uniqueness repair |
| Identity CSV import with same-code revised title | PASS; definition stored revised title while global subject retained legacy title |
| Identity CSV circular-import rollback | PASS; curriculum count unchanged after failure |
| Verification persistence/invalidation | PASS via Phase 5.2.2 isolated tests and retained implementation |
| Unauthorized modification prevention | PASS via Phase 5.2.2 isolated tests and retained authorization |
| Student petition filtering | PASS; returned only the target 1st/2nd-semester scope |
| Summer exclusion | PASS |
| Fourth-year exclusion from new petitions | PASS |

The student filter test exposed and fixed a real issue: offering joins now require the offering semester to match the curriculum semester, preventing a Summer offering from appearing for a first- or second-semester target. Fourth-year mappings remain available in curriculum reference views but are excluded by the existing new-petition scope.

## Regression and workflow protection

The following were source-inspected for stable `subject_id`/historical compatibility and updated only where curriculum-based display needs variant resolution:

- curriculum mappings and prerequisites;
- student academic profiles and dashboard filtering;
- petition submission/group formation;
- petition history and detail pages;
- Department Head and Campus Director petition views;
- Accounting assessment and payment display paths;
- approval workflow summary;
- PAOS snapshot/detail/registry display;
- Super Admin reports.

The approval order remains Department Head → Accounting → Full Payment Verification → Campus Director → VPAA → President. Super Admin remains outside the approval chain.

PHP syntax checks passed for all modified PHP files, including the new migration runner. Browser-level interaction, full approval/payment end-to-end execution, OCR, notification delivery, and PAOS PDF rendering were not run in this phase and are not claimed as passing.

## Deferred academic requirements

No fake subjects or invented conditions were added. The new definition layer does not yet implement:

- CACR evidence and approval requirements;
- Fourth Year Standing enforcement;
- co-requisite relationship types;
- multiple prerequisite condition groups with AND/OR semantics;
- explicit unknown/needs-review requirement conditions;
- full academic progression enforcement.

These require a future requirement model and progression service. Direct prerequisite relationships and explicit unverified status remain supported.

## Remaining blockers and readiness

Remaining blockers:

- Migration 020 and 021 still require an authorized production maintenance window; neither was applied to `evsu_petition_system`.
- Full browser and end-to-end workflow regression remains outstanding.
- The official EVSU Ormoc BSIT Revised S.Y. 2025–2026 CSV still requires validation and an approved import window.
- Historical petition/group rows remain global-subject records by design; only new curriculum-aware rows carry `curriculum_subject_id`.
- Special academic requirements need future schema/service work.

Active migration readiness: **conditionally ready for isolated review and a separately authorized production migration; not approved for active execution**.

Official BSIT import readiness: **not ready for official import until the prepared fifteen-column CSV is independently reviewed, previewed in the isolated environment, and approved**.
