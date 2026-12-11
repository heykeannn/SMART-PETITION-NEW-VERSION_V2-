# Academic Migration 020–022 Execution Report

**System:** EVSU Smart Petitioned Subject Management System
**Execution date:** 2026-11-29 (PST)
**Authorized by:** user (see Phase Next prompt)
**Active database:** `evsu_petition_system` (MariaDB 10.11.19)
**Result:** SUCCESS — schema version 19 → 22

---

## 1. Pre-migration protection

- Active DB verified: schema version **19**, 38 base tables, 62 FKs, 23 CHECKs,
  1,147 total rows.
- Migrations 020–022 confirmed not applied (columns/tables absent; `curriculums.curriculum_version` was `VARCHAR(50)`).
- Migration files verified present and hashed:
  - `020_prerequisite_verification_status.sql` — `7f5b2a9b…`
  - `021_curriculum_subject_identity_variants.sql` — `7e8a492d…`
  - `022_bsit_curriculum_version_capacity.sql` — `dce91ce0…`
- Fresh pre-migration backup:
  `/home/kean/.local/share/evsu/migration_backups/evsu_petition_system_premigration_20261129_124347.sql`
  (SHA-256 `f9b1ff6a…`, 136 KB, 29 INSERT tables).
- Backup restored into `evsu_premigration_verify`: 38 tables, identical row
  counts for all business tables, **0 structural differences**.
- Row-count snapshot saved to
  `/home/kean/.local/share/evsu/migration_backups/premigration_rowcounts_20261129_124347.txt`.
- Rollback procedure: MariaDB DDL implicitly commits, so per-migration rollback
  is not transactional. To roll back, restore the active database from the
  pre-migration backup (destructive — requires approval and
  `REPLACE_DB=I_UNDERSTAND`), then reset `schema_versions` to the pre-migration
  set. Do not attempt partial column drops.

---

## 2. Applied migrations

| Order | Migration | Status | Validation |
|-------|-----------|--------|------------|
| 1 | 020 `prerequisite_verification_status` | APPLIED | 4 columns, index, FK to `employees` all present with correct types/defaults |
| 2 | 021 `curriculum_subject_identity_variants` | APPLIED | `curriculum_subject_definitions` table + 2 FKs; `petition_groups.curriculum_subject_id`; `petitions.curriculum_subject_id`; indexes |
| 3 | 022 `bsit_curriculum_version_capacity` | APPLIED | `curriculums.curriculum_version` now `VARCHAR(100)`; schema version 22 recorded |

Each migration was executed only after the previous one validated. `INSERT IGNORE INTO schema_versions` was used so already-recorded versions were not duplicated.

---

## 3. Database integrity results

- Schema version: **19 → 22** (now `1,2,8,10,11,12,13,15,16,17,19,20,21,22`).
- Base tables: 38 → **39** (added `curriculum_subject_definitions`).
- Foreign keys: 62 → **67**.
- CHECK constraints: 23 (unchanged).
- Orphan scan: **0 orphans** across all FKs.
- Business-table row counts: **unchanged** (users 16, students 3, petitions 7,
  petition_groups 5, approvals 9, payments 3, fee_assessments 3,
  paos_documents 1, audit_logs 726).
- BSIT CSV parse against the migrated active DB: **52 rows, 0 errors**.

---

## 4. Installation schema synchronization

- `assets/database/schema/current_schema.sql` regenerated from the migrated
  active database (schema only, no data, no credentials).
- Now contains 39 tables and `INSERT IGNORE` statements for schema versions
  through 22.
- Fresh-install test in `evsu_schema_install_test`: 39 tables created, schema
  max 22, `curriculum_subjects.prerequisite_verification_status` and
  `curriculum_subject_definitions` present, `curriculums.curriculum_version`
  `VARCHAR(100)`. `tools/setup.php check` passed.
- The previous version of `current_schema.sql` is preserved at
  `/home/kean/.local/share/evsu/recovery/20261129_124347/current_schema.sql.pre-migration-020-022`.

---

## 5. Super Admin curriculum module readiness

Verified by live HTTP test as Super Admin (login 303, dashboard 200):

- Program selection / filter: available
- Curriculum version create/select: available
- CSV template download: `assets/templates/curriculum_import_template.csv` (200)
- CSV upload and validation: available (import tab 200)
- Import preview and confirmation: available
- Prerequisite verification states: available
- Manual record creation/editing: available
- Duplicate prevention and circular-dependency prevention: implemented
- Search and filtering: available
- Student eligibility integration: implemented (`student_petition_profile`,
  `student_curriculum_petition_subjects`)

No UI redesign or duplicate module was created.

---

## 6. BSIT data import boundary

- The official 52-row BSIT CSV was **not** imported into the active database.
- Exact file path:
  `/opt/lampp/htdocs/SMART-PETITION-BACKUP/assets/database/curriculum/BSIT_CURRICULUM_2025_2026.csv`
- SHA-256: `fea8bb17d39bdb680b767b5647b2e872e2e151a2a6486a234c33ae2ad0b7af59`
- 53 lines (1 header + 52 data rows), 15-column identity header, program code
  `BSIT`, 0 parse errors against the migrated schema.

### Manual import instructions

1. Log in as Super Admin.
2. Open Curriculum & Prerequisite Management → Import tab.
3. Upload `assets/database/curriculum/BSIT_CURRICULUM_2025_2026.csv`.
4. Review the preview (valid/invalid row counts and any per-row errors).
5. Resolve all validation errors before confirming.
6. Confirm the import.
7. Review created curriculums and mapped subjects.
8. Set prerequisite verification status and source reference per subject on
   the Prerequisites tab.
9. Assign BSIT students to the new curriculum version via Student Academic
   Profiles.

Do not import unverified or fabricated records. Other programs remain supported
but may intentionally have empty curriculum configurations.

---

## 7. Regression testing

Post-migration smoke tests:

- Super Admin login (303) + dashboard (200) + curriculum tabs (200): PASS
- Student login (303) + dashboard (200): PASS
- Invalid CSRF → 419: PASS
- Session/CSRF protection: intact
- Petition document and PAOS access: unchanged from prior verification
- No existing business records were modified by testing

---

## 8. Rollback instructions

1. Restore the active database from the pre-migration backup:
   `/home/kean/.local/share/evsu/migration_backups/evsu_petition_system_premigration_20261129_124347.sql`
   (use `REPLACE_DB=I_UNDERSTAND` with `restore-linux.sh`, or manual import
   into a fresh database).
2. Restore `assets/database/schema/current_schema.sql` from
   `/home/kean/.local/share/evsu/recovery/20261129_124347/current_schema.sql.pre-migration-020-022`.
3. Revert `schema_versions` to the pre-migration set (1,2,8,10,11,12,13,15,16,17,19).
4. Do not attempt partial column drops; MariaDB DDL auto-commits.

---

## 9. Remaining limitations

- PDF/DOCX source-document upload is not wired into the curriculum module; only
  the `prerequisite_source_reference` text field is available.
- No academic records exist for any program yet (intentional; BSIT is the pilot).
- Student subject records and academic proofs are empty until students submit
  documents.
- The new verification/isolated databases (`evsu_final_verify`,
  `evsu_premigration_verify`, `evsu_schema_install_test`,
  `evsu_test_phase_5_2_2_20261129_130000`, `evsu_test_bsit_parse`) are
  retained as evidence; do not drop without approval.
