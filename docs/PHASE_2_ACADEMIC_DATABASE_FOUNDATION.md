# Phase 2: Academic Curriculum and Prerequisite Database Foundation

## 1. Summary

Phase 2 prepares a normalized, backward-compatible database foundation for curriculum-based and prerequisite-driven student petitions. A versioned, non-destructive migration was created and validated on an isolated test database. **The migration was not executed against the active `evsu_petition_system` database.**

### Created/modified files

- `assets/database/migrations/019_academic_curriculum_prerequisite_foundation.sql`
- `docs/PHASE_2_ACADEMIC_DATABASE_FOUNDATION.md`

No existing application source code was modified. No existing petition, approval, accounting, payment, PAOS, notification, or audit workflow was modified.

## 2. Migration Safety

- Active database inspected: `evsu_petition_system` (MariaDB 10.4.32).
- Git working tree contains many unrelated uncommitted changes; they were preserved.
- Migration uses `CREATE TABLE IF NOT EXISTS` and `INSERT IGNORE INTO schema_versions`.
- No `ALTER`, `DROP`, `UPDATE`, or `DELETE` statements are included.
- `petitions.declared_grade` remains unchanged.
- No curriculum, prerequisite, grade, or academic-policy data was inserted.

### Backup procedure before future execution

1. Back up the active database:
   `mysqldump --single-transaction --routines --triggers evsu_petition_system > backup_before_019.sql`
2. Store the backup outside the web root.
3. Review the migration and rollback procedure.
4. Execute only after explicit authorization.
5. Record schema version 19 after successful execution.

## 3. Created Tables

| Table | Purpose |
|---|---|
| `curriculums` | Curriculum versions per program |
| `curriculum_subjects` | Subject mapping to curriculum with year level and semester |
| `subject_prerequisites` | Curriculum-specific prerequisite relationships |
| `student_academic_profiles` | Student curriculum and target petition preferences |
| `student_subject_records` | Verified/unverified academic subject attempts |
| `academic_proofs` | Secure academic document metadata |
| `academic_proof_records` | Many-to-many proof to subject record linkage |
| `academic_proof_verifications` | OCR/manual verification results |

## 4. Relationship Documentation

- `curriculums.program_id -> programs.program_id`
- `curriculum_subjects.curriculum_id -> curriculums.curriculum_id`
- `curriculum_subjects.subject_id -> subjects.subject_id`
- `subject_prerequisites.curriculum_id -> curriculums.curriculum_id`
- `subject_prerequisites.target_curriculum_subject_id -> curriculum_subjects.curriculum_subject_id`
- `subject_prerequisites.prerequisite_curriculum_subject_id -> curriculum_subjects.curriculum_subject_id`
- `student_academic_profiles.student_id -> students.student_id`
- `student_academic_profiles.curriculum_id -> curriculums.curriculum_id`
- `student_subject_records.student_id -> students.student_id`
- `student_subject_records.curriculum_subject_id -> curriculum_subjects.curriculum_subject_id`
- `student_subject_records.verified_by -> employees.employee_id`
- `academic_proofs.student_id -> students.student_id`
- `academic_proof_records.proof_id -> academic_proofs.proof_id`
- `academic_proof_records.record_id -> student_subject_records.record_id`
- `academic_proof_verifications.proof_id -> academic_proofs.proof_id`
- `academic_proof_verifications.verified_by -> employees.employee_id`

All foreign keys use `ON DELETE RESTRICT` to protect historical academic evidence.

## 5. Mermaid ER Diagram

```mermaid
erDiagram
    programs ||--o{ curriculums : has
    subjects ||--o{ curriculum_subjects : mapped
    curriculums ||--o{ curriculum_subjects : contains
    curriculum_subjects ||--o{ subject_prerequisites : target
    curriculum_subjects ||--o{ subject_prerequisites : prerequisite
    students ||--|| student_academic_profiles : profile
    curriculums ||--o{ student_academic_profiles : applies
    students ||--o{ student_subject_records : records
    curriculum_subjects ||--o{ student_subject_records : subject
    students ||--o{ academic_proofs : uploads
    academic_proofs ||--o{ academic_proof_records : links
    student_subject_records ||--o{ academic_proof_records : evidence
    academic_proofs ||--o{ academic_proof_verifications : verification
```

## 6. Backward Compatibility

- Existing students are not assigned a curriculum automatically.
- `student_academic_profiles.curriculum_id`, `target_petition_year_level`, and `target_petition_semester` are nullable.
- Existing petition records remain unchanged.
- `petitions.declared_grade` remains mandatory and untouched.
- Existing employee approval workflow remains unchanged.

## 7. Integrity Rules Implemented

- Unique curriculum-subject mapping prevents duplicates.
- Unique prerequisite pair prevents duplicate prerequisites.
- `CHECK (target_curriculum_subject_id <> prerequisite_curriculum_subject_id)` prevents self-reference.
- Circular dependency prevention is application-level and must be implemented before data entry.
- Multiple subject attempts are preserved by allowing multiple `student_subject_records`.
- OCR results are stored separately from verified academic records.
- Academic proofs can support multiple subject records through `academic_proof_records`.

## 8. Isolated Test Validation

An isolated database `evsu_petition_phase2_test` was created from a no-data schema dump of the active database. The migration executed successfully and created all eight foundation tables. Schema version 19 was recorded in the test database.

Verified:

- Migration syntax accepted by MariaDB 10.4.32.
- All expected tables created.
- Foreign keys and indexes created without errors.
- Existing tables were not altered.

No test data was inserted into the active database.

## 9. Rollback Procedure

MariaDB DDL is not reliably transactional. Rollback must be performed manually in reverse dependency order.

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

Rollback should only be used before dependent application features or data are introduced. If curriculum data has been entered, preserve it instead of dropping tables.

## 10. Identified Risks and Limitations

- Circular prerequisite prevention is not enforced by the database; application code must validate it.
- Campus is not explicitly modeled in the current schema; campus filtering may require a future campus entity or mapping.
- Passing-grade policies are not hardcoded; they must be defined by official academic policy.
- OCR remains client-side in this phase and cannot establish verified eligibility.
- No upload interface or verification workflow was implemented in this phase.

## 11. Official Curriculum Data Requirements

The following must be supplied by the university before data entry:

- Official curriculum versions by program.
- Subject-to-curriculum mappings with year level and semester.
- Official prerequisite relationships.
- Whether midyear subjects belong in curriculum records.
- Passing-grade thresholds and grade scale.
- Academic progression policy before Fourth Year.
- Campus scope and mapping to programs/departments.

## 12. Recommended Next Phase

Phase 3 should implement application-level services and validation for:

1. Circular prerequisite detection.
2. Curriculum/target preference persistence in student registration and settings.
3. Curriculum-based subject filtering.
4. Petition reason categories.
5. Prerequisite eligibility checks using verified academic records.

Do not proceed to UI or eligibility implementation without further authorization.
