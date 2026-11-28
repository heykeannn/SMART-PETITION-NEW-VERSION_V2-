# Phase 5.2: Academic Integration Repairs

## 1. Confirmed root causes

Read-only queries against `evsu_petition_system` on 2026-11-28 returned:

| Table | Rows |
|---|---:|
| `curriculums` | 0 |
| `curriculum_subjects` | 0 |
| `subject_prerequisites` | 0 |
| `student_academic_profiles` | 0 |

Schema version 19 is recorded. The importer accepted a ninth CSV field but discarded it. `curriculum_subjects` had no persistent verification status, actor, timestamp, or source-reference columns. Existing students had no exact dashboard setup notice. Campus is not represented in the verified program, department, student, curriculum, or employee relationships.

## 2. Implemented repairs

- Added migration 020 for curriculum-subject prerequisite verification state:
  - `UNVERIFIED`
  - `VERIFIED_NO_PREREQUISITES`
  - `VERIFIED_WITH_PREREQUISITES`
  - verifier employee, verification timestamp, and source reference
- Added Super Admin-only verification-state management with audit logging.
- Changed prerequisite edits to clear verification state when relationships change, requiring reconfirmation.
- Added contradictory-state validation: verified-no-prerequisites cannot have mappings; verified-with-prerequisites requires at least one mapping.
- Repaired CSV parsing, validation, preview, and transactional persistence.
- Changed import processing to create all mappings before resolving prerequisite codes, allowing references to later CSV rows while remaining curriculum-local.
- Circular, self-referencing, cross-curriculum, and unresolved prerequisite relationships are rejected and the transaction rolls back.
- Added the exact dashboard notice: “Complete your academic profile to view available petition subjects.” with a “Complete Academic Profile” button.
- Added clear no-curriculum notices to student registration/settings and Super Admin curriculum management.
- Preserved existing petition, declared-grade, OCR, approval, accounting, payment, PAOS, notification, and audit workflows.

## 3. Created and modified files

Created:

- `assets/database/migrations/020_prerequisite_verification_status.sql`
- `tools/migrate_academic_verification.php`
- `docs/PHASE_5_2_ACADEMIC_INTEGRATION_REPAIRS.md`

Modified:

- `app/curriculum_management.php`
- `superadmin/curriculum_management.php`
- `student/student_dashboard.php`
- `student/student_register.php`
- `student/student_settings.php`
- `app/student_account_view.php`
- `assets/templates/curriculum_import_template.csv`
- `assets/css/student_settings.css`

## 4. Migration details, backup, and rollback

Migration 020 is additive and has not been applied to the active database. It depends on migration 019, the existing `curriculum_subjects` table, `employees`, and `schema_versions`.

Apply only after review and backup:

```text
php tools/migrate_academic_verification.php evsu_petition_system
```

Before applying, create a database backup with the site’s approved MariaDB backup procedure. Verify the backup by restoring it to a disposable database. The migration runner uses a database lock, checks the target database name, verifies required columns, and records schema version 20. Because the migration is additive, rollback should be performed from the verified backup rather than by dropping columns in production. If a controlled rollback is required before any data is written to the new columns, remove only migration-020 columns and its schema-version row in an approved maintenance window after checking foreign-key metadata.

No migration was applied to the active database during this phase.

## 5. CSV import contract

Exact header:

```text
program_code,curriculum_name,effective_academic_year,subject_code,curriculum_year_level,curriculum_semester,classification,prerequisite_subject_codes,prerequisite_verification_status
```

Required fields are program code, curriculum name, subject code, year level, semester, classification, and verification status. `effective_academic_year` may be blank only when the existing curriculum uniqueness rule permits it. `prerequisite_subject_codes` is optional and uses semicolon-separated subject codes, for example `IT 101;IT 102`. `curriculum_semester` accepts `1st Semester`, `2nd Semester`, `Summer`, or `Midyear`. `classification` accepts `required` or `elective`. Verification status accepts only `UNVERIFIED`, `VERIFIED_NO_PREREQUISITES`, or `VERIFIED_WITH_PREREQUISITES`.

Contradictory rows are rejected. `VERIFIED_NO_PREREQUISITES` requires an empty prerequisite-code field. `VERIFIED_WITH_PREREQUISITES` requires one or more codes. `UNVERIFIED` may have zero or multiple codes. All rows are previewed before confirmation; any validation error blocks confirmation, and any persistence failure rolls back the full transaction.

Updated template: `assets/templates/curriculum_import_template.csv`.

## 6. Curriculum-version compatibility assessment

The current `subjects` table has a global unique constraint on `subject_code`, while `curriculum_subjects` identifies a mapping by `(curriculum_id, subject_id)`. Therefore, two curriculum versions cannot currently store different subject titles or requirements under the same subject code as separate subject records. Automatically merging by code would risk corrupting historical petitions and prerequisites.

This phase does not introduce a major subject-identity redesign. The safe current rule is to create distinct subject records only with distinct approved codes/identifiers and never overwrite or merge historical records. A future backward-compatible extension should add a version-aware subject identity or an immutable subject-offering identity before importing same-code/different-title revisions.

## 7. Special academic requirement assessment

The current foundation represents direct subject-to-subject prerequisites only. It cannot safely represent CACR, Fourth Year Standing, co-requisites, or undocumented AND/OR conditions as first-class requirements. No fake subjects were created. These requirements remain unverified/manual-review data and need a future requirement-type table, condition model, and progression rules. Full academic progression enforcement is intentionally not implemented in Phase 5.2.

## 8. Campus compatibility assessment

The verified schema has department relationships and employee department assignments, but no campus entity or reliable campus foreign key on programs, students, curriculums, or academic profiles. Campus Director is an approval role, not a curriculum-campus identifier. Campus filtering is therefore not implemented and must not be inferred from department or approval role. The Ormoc BSIT reference remains a data-preparation constraint for Phase 5.3, not an automatic database assignment.

## 9. Declared-grade dependency inventory

The following dependencies remain intentionally unchanged for Phase 6 planning:

| Path and line | Function/UI | Dependency | Future change | Risk |
|---|---|---|---|---|
| `student/student_apply.php:96-111` | Grade radio UI | Required `grade` POST value | Replace with Phase 6 reason/proof model | Students may submit without legacy proof if validation is incomplete |
| `student/student_apply.php:123-125` | Proof upload UI | `grade_proof` multipart upload | Retain/rework as academic proof | Upload and review regressions |
| `assets/js/student_apply.js:166-172` | OCR grade extraction | Selected subject and grade matching | Repurpose only after Phase 6 design | Client-side checks are bypassable |
| `app/petitions.php:21-28` | `save_petition()` | Allowed grades `5.00`, `4.00`, `INC`, `DRP` and proof | Replace backend contract in Phase 6 | Database `NOT NULL` and historical compatibility |
| `app/petitions.php:51` | Petition insert | `petitions.declared_grade` | Preserve historical values; add replacement field/model | Existing workflow and reports depend on it |
| `app/petition_detail.php:7,12` | Student detail | Displays declared grade | Add new proof/reason details later | Historical display must remain stable |
| `department_head/view_petition.php:495` | Department Head view | Displays declared grade | Replace/augment after verification design | Review workflow regression |
| `campusdirector/view_petition.php:231` | Campus Director view | Displays declared grade | Replace/augment after verification design | Approval context regression |

## 10. Testing results

PHP syntax checks passed for all created or modified PHP files in this phase, including `app/curriculum_management.php`, `superadmin/curriculum_management.php`, student registration/settings/dashboard files, `app/student_account_view.php`, and `tools/migrate_academic_verification.php`.

Source inspection confirmed prepared statements, CSRF reuse, Super Admin authorization for verification changes, same-curriculum prerequisite validation, circular/self-reference protection, transactional import rollback, and unchanged declared-grade paths.

Database testing was read-only against the active database. Migration 020 was not applied. No official or synthetic curriculum records were inserted. An isolated database migration execution and full browser/integration matrix remain pending.

## 11. Remaining limitations and Phase 5.3 readiness

- Official BSIT 2025–2026 data has not been imported.
- Migration 020 must be applied before persistent verification fields and verification UI actions can operate.
- Same-code/different-title curriculum revisions require a future subject-identity decision.
- Campus filtering and special progression requirements remain future architecture work.
- Browser, isolated-database, and employee-workflow regression tests were not run in this phase.

The system is ready for Phase 5.3 data preparation and import review, not for importing the official dataset yet. Phase 5.3 should first apply migration 020 to an isolated database, validate the prepared CSV against the exact contract above, inspect the preview, and only then request authorization for any production import.
