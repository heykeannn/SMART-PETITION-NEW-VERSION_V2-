# Phase 5.2.2 — Migration Safety and Isolated Testing

Date: 2026-11-28  
Active database: `evsu_petition_system`  
Isolated database: `evsu_test_phase_5_2_2_20261128_010316`

## Outcome

Migration 020 was applied only to the isolated database and was fully validated. The active database was not intentionally migrated, and its post-test schema version remained 19 with no version-20 record. The migration runner now refuses active-database targets, checks its dependency and partial-schema state, validates every required object, and records version 20 only after validation succeeds.

The isolated functional tests passed for verification states, prerequisite mutation safety, circular/self/cross-curriculum rejection, authorization, CSV validation, and import rollback. Browser-level workflows and full end-to-end approval/payment regression were not run in this phase; they are reported as untested rather than inferred to pass.

## Files created or modified for this phase

- [tools/migrate_academic_verification.php](C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/tools/migrate_academic_verification.php) — replaced the unsafe one-shot DDL runner with target validation, dependency checks, object-by-object DDL, partial-state recovery, and post-migration validation.
- [assets/database/migrations/020_prerequisite_verification_status.sql](C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/assets/database/migrations/020_prerequisite_verification_status.sql) — migration definition used for comparison; no production execution was performed.
- [app/curriculum_management.php](C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/app/curriculum_management.php) — prerequisite verification, invalidation, CSV parsing/import, same-curriculum resolution, and cycle protections.
- [superadmin/curriculum_management.php](C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/superadmin/curriculum_management.php) — verification controls, import preview/confirmation UI, and status display.
- [assets/templates/curriculum_import_template.csv](C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/assets/templates/curriculum_import_template.csv) — nine-column CSV contract with canonical verification values.

Existing unrelated worktree changes were preserved.

## Active database protection and backup

The active database was inspected before testing:

| Item | Baseline | Post-test check |
|---|---:|---:|
| `curriculums` | 0 | 0 |
| `curriculum_subjects` | 0 | 0 |
| `subject_prerequisites` | 0 | 0 |
| `student_academic_profiles` | 0 | 0 |
| `subjects` | 56 | 56 |
| `petitions` | 7 | 7 |
| maximum schema version | 19 | 19 |
| version 20 record | absent | absent |

Backup location, outside the public web directory:

`C:\Users\magla\AppData\Local\Temp\vscode-agent-codex-sandbox-cr4FIO\evsu_phase_5_2_2_backup_20261128_010316\evsu_petition_system_clean.sql`

The final backup was created with `mysqldump --single-transaction --routines --triggers --skip-events`. It was readable by the MariaDB client and restored successfully into the isolated database. The `--skip-events` option was required because the application database user did not have permission to inspect event definitions.

Important incident disclosure: an initial restore attempt used a dump containing an internal `USE evsu_petition_system` statement. That attempt was stopped from the isolated-test workflow, but the dump replayed the unchanged backup against the active database. Immediate post-checks showed the active counts and schema version exactly matched the recorded baseline. The final backup was recreated without an internal database-selection statement and all subsequent restore and writes used isolated databases only. No migration 020 DDL or synthetic academic records were applied to the active database.

No database credentials are included in this report.

## Isolated restore and migration result

The isolated database name was verified before restore, before each migration runner invocation, and before synthetic writes. Its baseline matched the active backup:

- migration 019 present;
- migration 020 absent before execution;
- 56 subjects and 7 petitions;
- zero curriculum, mapping, prerequisite, and academic-profile rows.

After migration 020:

- `prerequisite_verification_status` exists as the expected non-null enum with default `UNVERIFIED`;
- `prerequisite_verified_by` exists as nullable `INT`;
- `prerequisite_verified_at` exists as nullable `DATETIME`;
- `prerequisite_source_reference` exists as nullable `VARCHAR(255)`;
- index `idx_curriculum_subject_prereq_verification` covers `(curriculum_id, prerequisite_verification_status)`;
- foreign key `fk_curriculum_subject_prereq_verified_by` references `employees(employee_id)` with `RESTRICT` delete behavior;
- schema version 20 is recorded only after all checks pass;
- existing subject and petition counts remained 56 and 7.

The first isolated runner attempt intentionally exposed a validation defect: MariaDB reported the enum default as quoted `'UNVERIFIED'`, so DDL completed but version 20 was not recorded. The runner was corrected to normalize the metadata representation, then rerun successfully. This supplied an actual partial-application recovery test: all four columns, the index, and the foreign key were present while version 20 was absent; the retry validated the objects and recorded version 20.

## Migration runner safety improvements

The runner now:

- accepts only a uniquely named `evsu_test_phase_5_2_2_YYYYMMDD_HHMMSS` target;
- compares `SELECT DATABASE()` with the requested target;
- refuses to run against `evsu_petition_system` before any DDL;
- checks for `schema_versions`, `curriculum_subjects`, and `employees`;
- requires migration 019 before migration 020;
- serializes concurrent attempts with a database advisory lock;
- checks each column independently before adding it;
- rejects incompatible existing column definitions;
- checks and repairs a missing index or foreign key after partial DDL;
- detects a recorded version 20 with incomplete objects and refuses to re-record it;
- validates all column metadata, index metadata, and foreign-key metadata after DDL;
- records version 20 only after complete validation;
- reports a safe-stop error and explicitly warns that MariaDB DDL cannot be rolled back transactionally.

The implementation does not rely on transaction rollback for schema changes.

## Recovery and repeatability matrix

| Scenario | Result | Evidence |
|---|---|---|
| Clean migration | PASS | Isolated database migrated and validated. |
| Repeated migration | PASS | Second invocation reported fully validated migration 020 and made no duplicate objects. |
| Partial columns/index/FK, no version 20 | PASS | Disposable database `evsu_test_phase_5_2_2_20261128_011000`; runner completed the missing objects and registered version 20. |
| Existing verification columns with missing FK | PASS | Covered by the disposable partial-schema recovery case. |
| Existing schema changes without version 20 | PASS | First isolated attempt left DDL applied and version 20 absent; corrected retry recovered and registered it. |
| Failure before completion | PARTIAL | Validation failure before version registration was reproduced. A pre-DDL privilege-denial run was not separately reproduced because the runner account was granted the required isolated privileges. |
| Prevention of premature version registration | PASS | First validation failure left version 20 absent; the runner registers only after final schema validation. |
| Backup restoration | PASS | Clean dump restored into the isolated database and matched baseline counts/version. |

## Prerequisite verification functional tests

All synthetic rows were written only to `evsu_test_phase_5_2_2_20261128_010316`. Existing catalog subjects were used as test fixtures; no official curriculum was imported.

| Test | Result |
|---|---|
| Default `UNVERIFIED` | PASS; new mappings retained the migration default. |
| `VERIFIED_NO_PREREQUISITES` | PASS; persisted with actor, UTC timestamp, and source reference. |
| `VERIFIED_WITH_PREREQUISITES` | PASS; persisted after a prerequisite relationship existed. |
| Contradictory “verified no prerequisites” with an edge | PASS; rejected. |
| Single prerequisite | PASS. |
| Multiple prerequisite handling | PASS for the implemented relationship/status path; no official multi-group model exists yet. |
| Verification actor/timestamp persistence | PASS; actor foreign key and timestamp were observed. |
| Invalidation after adding prerequisites | PASS; status and verification metadata reset to `UNVERIFIED`/null. |
| Invalidation after removing prerequisites | PASS. |
| Self-reference | PASS; rejected. |
| Circular relationship | PASS; rejected. |
| Cross-curriculum prerequisite | PASS; rejected. |
| Unauthorized verification modification | PASS; non-Super Admin attempt rejected. |
| Unverified state treated as confirmed absence | PASS by code path and direct state assertions; `UNVERIFIED` remains distinct from `VERIFIED_NO_PREREQUISITES`. |

## CSV import functional tests

The parser accepted the exact nine-column contract:

`program_code,curriculum_name,effective_academic_year,subject_code,curriculum_year_level,curriculum_semester,classification,prerequisite_subject_codes,prerequisite_verification_status`

| Test | Result |
|---|---|
| Valid import | PASS; one synthetic curriculum and two mappings created. |
| Semicolon-separated prerequisite codes | Parser/commit path supports multiple codes; the executed fixture used a valid prerequisite code and relationship resolution. |
| Invalid verification status | PASS; row error reported. |
| Missing required columns | PASS; header rejected. |
| Duplicate curriculum mapping | PASS; duplicate row error reported. |
| Invalid subject code | PASS; row error reported. |
| Circular prerequisite import | PASS; commit rejected. |
| Contradictory prerequisite state | PASS; row error reported. |
| Rollback after import failure | PASS; circular import left curriculum count unchanged. |
| Verification status persistence | PASS; valid import stored both canonical statuses. |
| Preview behavior | Source inspection confirms preview data includes status/errors before confirmation. Browser interaction was not executed. |
| Confirmation behavior | Source inspection confirms commit occurs only through the confirmation POST path. Browser interaction was not executed. |

## BSIT subject identity compatibility assessment

`subjects.subject_code` is globally unique. That constraint cannot represent two curriculum-specific meanings for the same code, such as legacy IT 353 “Data Mining and Analytics” and revised IT 353 “Systems Integration and Architecture”. The safest backward-compatible design is:

1. Keep the existing `subjects` row and global code unique for legacy records and historical joins.
2. Add a future subject-identity/version layer, for example `subject_variants` or `curriculum_subject_definitions`, keyed by `(curriculum_id, subject_code)` and storing the curriculum-specific title, units, and catalog metadata.
3. Keep `curriculum_subjects` pointing to the stable legacy subject row for compatibility, while adding a nullable variant/reference key for new curriculum-specific identity.
4. Preserve historical petition, faculty assignment, accounting assessment, academic record, report, and PAOS joins against their existing subject IDs/titles. New reports can resolve the effective title through the variant relation without rewriting historical rows.
5. Introduce the new layer with backfill/audit tooling and compatibility views before any change to uniqueness rules.

This phase did not remove the global unique constraint and did not implement the redesign. A future migration must first inventory dependencies across petitions, faculty assignments, accounting assessments, academic records, reports, and PAOS documents, then provide explicit historical-title resolution.

## Special academic requirements assessment

The current schema has no first-class representation for these concepts:

- CACR: add a curriculum/program requirement definition and evidence/approval state, rather than a fake subject.
- Fourth Year Standing: add a normalized standing/eligibility requirement tied to academic year level and effective curriculum.
- Co-requisites: add a relationship type separate from prerequisite edges, with the same-curriculum and cycle/validation rules where applicable.
- Multiple prerequisite condition groups: add condition groups with group-level AND/OR semantics and membership rows; the current single-edge model is insufficient.
- Unknown prerequisite conditions: add an explicit unknown/needs-review state and source/evidence fields. Do not collapse it into verified absence.

These require additional migrations and progression-service rules. They were assessed only; no fake subject records and no full academic progression enforcement were introduced.

## Regression checks

Actual checks completed:

- PHP syntax checks passed for all modified Phase 5.2 PHP files, including [tools/migrate_academic_verification.php](C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/tools/migrate_academic_verification.php), [app/curriculum_management.php](C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/app/curriculum_management.php), [superadmin/curriculum_management.php](C:/xampp/htdocs/Smart_Petitioned_Subject_Management_System_EVSU-main/superadmin/curriculum_management.php), student dashboard/registration/settings files, and student account/settings helpers.
- Isolated database record-count and foreign-key checks passed.
- Prerequisite and CSV PHP functional harnesses passed as recorded above.

Not run as full functional workflows in this phase:

- student authentication and browser registration;
- academic profile UI and student dashboard browser behavior;
- historical petitions and manual declared-grade UI;
- OCR;
- Department Head, Accounting/payment, Campus Director, VPAA, and President approval workflows;
- PAOS generation;
- notifications;
- reports/analytics;
- browser preview/confirmation interaction for CSV import.

These are not claimed as passing. The source changes are narrowly scoped and PHP syntax-clean, but browser and end-to-end regression evidence remains a blocker for production rollout.

## Remaining blockers and readiness verdict

Remaining blockers:

- The active database still requires an authorized maintenance window and explicit authorization before migration 020 can be applied.
- Full browser and end-to-end regression coverage remains outstanding.
- The approved revised BSIT curriculum has not been imported.
- Curriculum-specific subject identity has not been redesigned; the global subject-code uniqueness constraint remains.
- CACR, Fourth Year Standing, co-requisite groups, multi-condition prerequisites, and unknown conditions need future schema/service work.

Readiness verdict: **conditionally ready for a separately authorized migration window, not approved for active execution yet**. The isolated migration and recovery evidence is satisfactory, the active database remains at schema version 19, and migration 020 was not applied to it. Do not run migration 020 against `evsu_petition_system` without explicit authorization.
