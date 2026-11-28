# Phase 2.1: Academic Database Migration Report

## 1. Migration Execution Status

**Status: SUCCESS**

Migration file: `assets/database/migrations/019_academic_curriculum_prerequisite_foundation.sql`

Executed against active database: `evsu_petition_system`

Result: All statements completed without errors. Schema version updated from 17 to 19.

## 2. Backup Location and Verification

- Backup file: `C:\xampp\evsu_backups\evsu_petition_system_pre_019_20261127.sql`
- Size: 115,735 bytes
- Backup includes table structures and data, routines, triggers, and events.
- Backup was imported into an isolated verification database and produced 30 tables with schema version 17.
- Backup is stored outside the web root and must not be committed to Git.

## 3. Pre-Migration Database Structure

- Database: `evsu_petition_system`
- MariaDB version: 10.4.32
- Tables before migration: 30
- Schema version before migration: 17
- Baseline row counts were recorded and preserved.

## 4. Newly Created Tables and Relationships

Eight academic foundation tables were created:

- `curriculums`
- `curriculum_subjects`
- `subject_prerequisites`
- `student_academic_profiles`
- `student_subject_records`
- `academic_proofs`
- `academic_proof_records`
- `academic_proof_verifications`

Sixteen foreign keys were created across the new tables. All use `ON DELETE RESTRICT`.

## 5. Post-Migration Database Structure

- Tables after migration: 38
- Schema version after migration: 19
- New academic tables contain zero rows.
- No existing tables were altered or dropped.

## 6. Existing Record Preservation Results

Baseline and post-migration counts match for all checked tables:

| Table | Count |
|---|---:|
| students | 3 |
| programs | 35 |
| subjects | 56 |
| subject_offerings | 58 |
| petitions | 7 |
| petition_groups | 5 |
| petition_documents | 7 |
| fee_assessments | 3 |
| payments | 3 |
| paos_documents | 1 |
| notifications | 6 |
| audit_logs | 642 |
| student_term_enrollments | 13 |

## 7. Foreign Key and Index Validation

- New academic tables were created successfully with all defined foreign keys.
- Unique constraints and composite indexes were created successfully.
- Foreign key count in new academic tables: 16.
- No foreign key validation errors occurred during migration.

## 8. Regression Testing Results

No application source code was modified. Existing workflows remain structurally intact because the migration only added new tables.

Performed non-destructive checks:

- Database connection verified.
- Academic migration applied successfully.
- Existing row counts verified.
- Foreign keys and schema version verified.

Endpoint-level regression tests were not executed against the active database to avoid creating or modifying real student, petition, payment, or PAOS records. The migration was previously validated on an isolated test database with the same schema.

## 9. Errors, Warnings, and Limitations

- No migration errors or warnings occurred.
- Circular prerequisite prevention remains application-level.
- Campus is not explicitly modeled in the current schema.
- Passing-grade policies are not hardcoded.
- OCR remains client-side and cannot establish verified eligibility.
- No curriculum or prerequisite data was inserted.

## 10. Rollback and Recovery Instructions

If rollback is required before dependent features or data are introduced:

```sql
DROP TABLE IF EXISTS academic_proof_verifications;
DROP TABLE IF EXISTS academic_proof_records;
DROP TABLE IF EXISTS academic_proofs;
DROP TABLE IF EXISTS student_subject_records;
DROP TABLE IF EXISTS student_academic_profiles;
DROP TABLE IF EXISTS subject_prerequisites;
DROP TABLE IF EXISTS curriculum_subjects;
DROP TABLE IF EXISTS curriculums;
DELETE FROM schema_versions WHERE version = 19;
```

If curriculum or academic records have been entered, preserve the data instead of dropping tables. Restore from `C:\xampp\evsu_backups\evsu_petition_system_pre_019_20261127.sql` only if authorized.

## 11. Readiness Assessment for Phase 3

The active database now supports the normalized academic foundation. Phase 3 may proceed with application-level circular prerequisite validation, curriculum/target preference persistence, curriculum-based subject filtering, and prerequisite eligibility checks.

Phase 3 should not begin without further authorization.
