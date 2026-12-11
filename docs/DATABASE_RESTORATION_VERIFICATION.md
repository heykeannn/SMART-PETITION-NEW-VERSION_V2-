# Database Restoration Verification

**Database:** `evsu_petition_system`
**Server:** MariaDB 10.11.19 (XAMPP)
**Verification date:** 2026-11-29 (PST)
**Method:** isolated restore databases; active DB read-only

---

## 1. Objective

Verify that the original Windows SQL dump restores correctly and is identical to
the current active database — without dropping, truncating, replacing or
re-importing the active database.

---

## 2. Artifacts

| Artifact | SHA-256 |
|----------|---------|
| Original HDD dump `evsu_petition_system_20261128_144127.sql` | `e07e71087ce7febaa875d0a65d4b6344250b0ba24b45731b93c203119b8ac65b` |
| Current active export `evsu_petition_system_current_20261129_040612.sql` | `f8f6ff98219a6fe3c6c1d83552e932710c1f41dc58bb3080722e03891e24f0bf` |

- Original dump: `/home/kean/Documents/EVSU_SYSTEM_BACKUP/02_DATABASE_EXPORT/`
- Current export: `/home/kean/.local/share/evsu/recovery/20261129_035610/database/`

---

## 3. Isolated databases used

| Database | Purpose | Source |
|----------|---------|--------|
| `evsu_petition_system` | Active (read-only during verification) | live |
| `evsu_current_verify` | Restore of the current active export | current export |
| `evsu_restore_verify` | Restore of the original HDD dump | original dump |

Both scratch databases were created with
`CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`. `CREATE DATABASE`/`USE`/
`DROP DATABASE` statements were stripped from the dumps before import; each
import completed with exit code 0 and no errors.

---

## 4. Structural comparison

Comparison covered tables, columns (type, nullability, default, extra, key),
indexes, and foreign keys (referenced table, update/delete rules), plus schema
version.

### Active vs current-export restore

```
DB_A=evsu_petition_system   TABLES=38
DB_B=evsu_current_verify    TABLES=38
ONLY_A=-   ONLY_B=-
STRUCT_DIFFS=0
TOTAL_ROWS_A=1065   TOTAL_ROWS_B=1065
ROW_DIFFS=-
SCHEMA_MAX_A=19   SCHEMA_MAX_B=19
```

### Active vs original-HDD-dump restore

```
DB_A=evsu_petition_system   TABLES=38
DB_B=evsu_restore_verify    TABLES=38
ONLY_A=-   ONLY_B=-
STRUCT_DIFFS=0
TOTAL_ROWS_A=1065   TOTAL_ROWS_B=1065
ROW_DIFFS=-
SCHEMA_MAX_A=19   SCHEMA_MAX_B=19
```

---

## 5. Constraint and object inventory

| Object | Active | Restored |
|--------|--------|----------|
| Base tables | 38 | 38 |
| Views | 0 | 0 |
| Triggers | 0 | 0 |
| Routines | 0 | 0 |
| Foreign keys | 62 | 62 |
| CHECK constraints | 23 | 23 |

---

## 6. Referential integrity (orphan scan)

Every one of the 62 foreign keys was checked with a `LEFT JOIN … IS NULL`
anti-join, skipping nullable child columns.

```
=== ACTIVE DB ===
DB=evsu_petition_system FKS_CHECKED=62 FKS_WITH_ORPHANS=0
=== RESTORE-VERIFY DB ===
DB=evsu_restore_verify FKS_CHECKED=62 FKS_WITH_ORPHANS=0
```

**Result: zero orphaned rows in both databases.**

---

## 7. Duplicate natural-key scan

| Key | Duplicate groups |
|-----|------------------|
| `users.email` | 0 |
| `students.student_number` | 0 |
| `subjects.subject_code` | 0 |

---

## 8. Business data snapshot (active DB)

| Table | Rows | Table | Rows |
|-------|------|-------|------|
| users | 16 | students | 3 |
| subjects | 56 | petitions | 7 |
| petition_groups | 5 | petition_documents | 7 |
| petition_approvals | 9 | petition_group_members | 7 |
| petition_administrative_actions | 2 | payments | 3 |
| fee_assessments | 3 | group_assessments | 2 |
| paos_documents | 1 | paos_document_versions | 1 |
| audit_logs | 655 | notifications | 6 |
| employees | 13 | departments | 7 |
| programs | 35 | semesters | 10 |
| subject_offerings | 58 | subject_programs | 56 |
| faculty_profiles | 5 | student_term_enrollments | 13 |
| student_otps | 23 | auth_rate_limits | 49 |
| system_settings | 1 | schema_versions | 11 |
| role_migration_011_backup | 1 | curriculums | 0 |
| curriculum_subjects | 0 | subject_prerequisites | 0 |
| academic_proofs | 0 | academic_proof_records | 0 |
| academic_proof_verifications | 0 | student_academic_profiles | 0 |
| student_subject_records | 0 | student_academic_profiles | 0 |

**Total rows: 1,065** — identical in active and restored databases.

---

## 9. Workflow and accounting consistency

### Approvals (9 rows)

- `group_id=13` has the complete chain: department head → accounting → campus
  director → VPAA → university president, all `approved`.
- Groups 4, 9, 12, 21 each have the department-head step `approved` (in progress).

### Fees vs payments

| assessment | petition | assessed | paid | status |
|-----------|----------|----------|------|--------|
| 3 | 11 | 39,960.00 | 39,960.00 | issued |
| 4 | 12 | 8,100.00 | 8,100.00 | issued |
| 5 | 13 | 8,100.00 | 8,100.00 | issued |

- No overpayment (all `paid <= assessed`).
- Group assessments: 2 `issued` (groups 12 and 13).

### Petition/group status consistency

All 7 petitions match their group status (cancelled/under_review/approved) —
**7/7 consistent**.

---

## 10. Uploaded files vs database references

| Type | ID | storage key | DB size | FS size | hash match |
|------|----|-------------|---------|---------|------------|
| petition | 3 | `15071e…pdf` | 2,048 | 51 | **no (demo placeholder)** |
| petition | 7 | `d44877…png` | 281,069 | 281,069 | yes |
| petition | 8 | `4eb013…png` | 271,962 | 271,962 | yes |
| petition | 9 | `a42f2f…png` | 271,962 | 271,962 | yes |
| petition | 10 | `03957f…png` | 288,022 | 288,022 | yes |
| petition | 11 | `33c771…png` | 275,537 | 275,537 | yes |
| petition | 12 | `c5bfa1…png` | 275,537 | 275,537 | yes |
| PAOS | 1 | `paos/c5e23b…pdf` | 139,803 | 139,803 | yes |

- Referenced files: 8, present: 8, missing: 0, extra unreferenced: 0.
- `document_id=3` is a pre-existing demo row with a literal placeholder hash
  (`sample-sha256-hash`) and a stale size; the file is a 51-byte demo PDF.
  The application does not enforce the stored hash for petition downloads, so
  functionality is unaffected. The record was left unchanged.

---

## 11. Migration / schema state

`schema_versions` contains versions: 1, 2, 8, 10, 11, 12, 13, 15, 16, 17, 19
(max = **19**).

Migration files `020`, `021`, `022` exist but are **not applied**:

| Migration | Expected change | Present in live DB? |
|-----------|-----------------|---------------------|
| 020 | `curriculum_subjects.prerequisite_verification_status` etc. | No |
| 021 | `curriculum_subject_definitions`, `*.curriculum_subject_id` | No |
| 022 | `curriculums.curriculum_version VARCHAR(100)` | No (still `VARCHAR(50)`) |

This drift is **pre-existing** (the restored HDD dump has the same state) and is
not caused by the restoration. See `FULL_SYSTEM_RESTORATION_AUDIT.md` §9.

---

## 12. Conclusion

- The original HDD dump restores cleanly and is **structurally identical** to
  the active database.
- Row counts, constraints, indexes, foreign keys and schema version all match.
- There are **no orphans** and **no duplicate natural keys**.
- The active database was not modified.
- Restoration via the SQL dump is verified and safe.
