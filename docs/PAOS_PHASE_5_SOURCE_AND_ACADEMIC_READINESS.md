# PAOS Phase 5 — Source and Academic Readiness

**Date:** 2026-12-01  
**Environment:** `/opt/lampp/htdocs/SMART-PETITION-BACKUP` (Linux, XAMPP MariaDB 10.11.19)  
**Production database:** `evsu_petition_system`, schema version **24** — not migrated, not modified  
**Authoritative schema target:** disposable clone `paos_fin_fed75325a4`, schema version **26**, 43 tables  
**Final status:** **Partial** — Phase 5 source/schema/documentation work is complete and validated; production deployment remains blocked by unresolved institutional decisions and unverified academic data.

---

## 1. Executive summary

Phase 5 repaired the confirmed drift between the canonical schema file and the verified schema-26 database, refreshed the migration history, validated Migrations 025/026 in isolation, and documented the academic mapping and student-readiness gaps that still block production deployment.

Key results:

- `assets/database/schema/current_schema.sql` now contains **43 tables, 376 columns, 242 index-column entries, 89 foreign keys, 23 check constraints, and ledger rows 1–26**. It matches the schema-26 clone exactly across every compared object class (tables, columns, indexes, foreign keys, checks, table options).
- Four missing tables, **57 new columns**, **2 enum widenings**, **42 index-column entries / 25 distinct index names**, and **16 foreign keys** were added from Migration 023/024 definitions. No existing column, key, check, or data definition was weakened.
- `assets/database/documentation/MIGRATION_HISTORY.md` now covers Migrations 017–026, distinguishes applied vs. unverified vs. pending migrations, and records the actual active ledger.
- Migrations **025/026 remain unapplied to production** and remain **untracked by Git**. They passed a full disposable restore-and-apply test: schema 26 reached, 89 foreign keys retained, no orphans, PAOS/control-number and legacy assessment fingerprints preserved.
- Groups **12, 13, and 21** remain unmapped. Group 21 has a title-matching candidate (`curriculum_subject_id 46`), but it belongs to the inactive 2025–2026 curriculum, has an `EXTRACTED` identity, an unresolved ambiguous requirement, and mixed 2.0 LEC + 3.0 LAB hours. The classification function correctly refuses to choose a multiplier.
- Students **1** and **4** are not academically ready: one has an unverified profile with no curriculum assignment, the other has no profile. No automatic assignment was attempted.
- Production remains at schema **24**, with **7 petitions**, **2 group assessments**, **3 students**, and **1 PAOS document**. PAOS V1 file integrity passes (`139,803` bytes, SHA-256 `005c365c…002828d`).

---

## 2. Task overview and scope

### 2.1 Objective

Complete PAOS Phase 5 by:

1. Fixing only confirmed source/schema-documentation inconsistencies.
2. Verifying Migration 025/026 source readiness without applying them to production.
3. Preparing a decision matrix for legacy groups 12, 13, and 21.
4. Inspecting student academic readiness and implementing only safe, policy-independent presentation/validation fixes.
5. Validating everything in disposable databases.
6. Producing this report.

### 2.2 In scope

- Canonical schema reconciliation against the verified schema-26 clone.
- Migration inventory, checksums, dependency order, and Git-tracking review.
- Migration history documentation for 017–026.
- Read-only academic-data inspection for groups 12/13/21 and students 1/4.
- Policy-neutral student-facing message improvements.
- Isolated migration, schema, financial, eligibility, and PAOS integrity tests.
- Production preservation verification.

### 2.3 Explicitly out of scope / not performed

- No production migration.
- No change to production academic, financial, approval, PAOS, or student records.
- No legacy group remapping.
- No invented curriculum entries.
- No activation of the unverified curriculum.
- No selection of a LEC/LAB multiplier.
- No rewrite of Migrations 025/026.
- No commit, stage, push, or destructive Git operation.
- No credential exposure or private student-data publication.
- No new browser acceptance run (Playwright/Chromium unavailable in this environment; Phase 3 Firefox 146.0.1 WebDriver BiDi evidence remains authoritative).

---

## 3. Safeguards observed

| Safeguard | Evidence |
|---|---|
| Production not migrated | `evsu_petition_system.schema_versions` max = **24** before and after Phase 5 |
| Production data preserved | 43 tables, 7 petitions, 2 group assessments, 3 students, 1 PAOS document before and after |
| No production writes | All schema imports targeted disposable databases (`paos_phase5_schema_base`, `paos_phase5_schema_fixed2`) |
| No remapping | `petition_groups.curriculum_subject_id` for groups 12/13/21 remains `NULL` |
| No curriculum activation | `curriculums.curriculum_id=1` remains `is_active=0` |
| No student auto-assignment | `student_academic_profiles.curriculum_id` for student 1 remains `NULL`; student 4 still has no profile |
| Migrations 025/026 unchanged | SHA-256 values match Phase 4 exactly |
| No Git mutation | No `git add`, `commit`, `push`, reset, clean, or checkout was run |
| Disposable artifacts isolated | Database dumps, logs, and test backups kept under `/tmp/opencode`; test backups removed after use |
| Sensitive files not committed | No tracked `.env`, key, dump, upload, storage, or database backup files found |

---

## 4. Initial findings

### 4.1 Canonical schema drift

The working-tree `assets/database/schema/current_schema.sql` was a schema-26 dump with ledger rows 25/26, but it was missing the 023/024 objects that production and the clone already contain. Baseline comparison against clone `paos_fin_fed75325a4`:

| Object class | Baseline schema file | Schema-26 clone | Gap |
|---|---:|---:|---:|
| Base tables | 39 | 43 | **4 missing** |
| Columns | 319 | 376 | **59 clone-only column entries** (57 new columns + 2 enum redefinitions) |
| Index-column entries | 200 | 242 | **42 missing** |
| Foreign keys | 73 | 89 | **16 missing** |
| Check constraints | 23 | 23 | 0 |
| Table options | 39 | 43 | **4 missing** |
| Ledger rows | 16 (`1,2,8,10,11,12,13,15,16,17,19,20,21,22,25,26`) | 18 (adds `23,24`) | **2 missing** |

Missing tables:

- `curriculum_document_imports` (Migration 023)
- `curriculum_subject_requirements` (Migration 023)
- `curriculum_academic_notes` (Migration 023)
- `curriculum_applicable_cohorts` (Migration 024)

Missing 023 changes on `curriculum_subjects`:

- `document_review_status`
- `document_source_reference`
- `document_reviewed_by`
- `document_reviewed_at`
- `idx_curriculum_subject_document_review`
- `fk_curriculum_subject_document_reviewed_by`

Missing 024 changes:

- 12 columns on `student_academic_profiles` for admission cohort, curriculum assignment, and fourth-year standing
- `academic_proofs.evidence_purpose`
- `semesters.semester` enum value `Midyear`
- `student_academic_profiles.target_petition_semester` enum values `Summer`, `Midyear`
- `curriculums.uq_curriculum_program_identity`
- 4 foreign keys and 2 indexes on `student_academic_profiles`
- `idx_academic_proofs_purpose_status`

### 4.2 Migration documentation stale

`assets/database/documentation/MIGRATION_HISTORY.md` stopped at Migration 016. It did not describe 017–026 and still reported the old active ledger:

```text
1, 2, 8, 10, 11, 12, 13, 15, 16
```

The actual production ledger is:

```text
1, 2, 8, 10, 11, 12, 13, 15, 16, 17, 19, 20, 21, 22, 23, 24
```

Versions 3, 9, 14, and 18 are absent. Versions 9 and 14 are consistently absent with their objects. Versions 3 and 18 are “object present, ledger absent,” so they remain **unverified** rather than reconstructed.

### 4.3 Academic mapping gaps

| Group | Subject | Members | Instructor | Rate | Approvals | Assessment | Curriculum mapping |
|---|---|---:|---:|---:|---|---|---|
| 12 | IT 343A — IT Electives | 1 | 13 | ₱740/h | Department Head only | ID 1, issued, ₱39,960 | `NULL` |
| 13 | CCNA 323 — Connecting Networks | 2 | 10 | ₱450/h | All 5 approved | ID 6, issued, ₱16,200 | `NULL` |
| 21 | IT 383A — Systems Integration and Architecture 2 | 2 | 13 | ₱740/h | Department Head only | None | `NULL` |

There is only one curriculum in production:

| Curriculum | Program | Name | Version | Effective AY | Active |
|---:|---:|---|---|---|---|
| 1 | 1 | Bachelor of Science in Information Technology Curriculum | Board Resolution No. 76, series of 2020 | 2025–2026 | **No** |

There is **no 2024–2025 curriculum**. The only available source document is `BSIT-Curriculum-Revision-SY-2025-2026-Updated.docx`, imported as 52 subjects / 155 units. All 52 curriculum subjects remain unverified at the document level (`EXTRACTED` or `REVIEW_REQUIRED`).

### 4.4 Student readiness gaps

| Student | Program / Year | Profile | Curriculum | Assignment | Target | Standing | Resolution state |
|---:|---|---|---|---|---|---|---|
| 1 | 1 / 3 | ID 1 exists | `NULL` | `UNVERIFIED` | Year 2, 2nd Semester | `UNVERIFIED` | `profile_incomplete` |
| 4 | 1 / 1 | **No profile** | `NULL` | `NULL` | `NULL` | `NULL` | `profile_incomplete` |

Supporting data:

- `student_academic_profiles`: 1 row total.
- `curriculum_applicable_cohorts`: 0 rows.
- `academic_proofs`: 0 rows.
- `student_subject_records`: 0 rows.
- `ACADEMIC_FOUNDATION_VERIFIER_ROLES` is empty in the active environment, so the academic verification route is fail-closed and has no configured verifier role.

### 4.5 Source-control hygiene

Migrations 023, 024, 025, and 026 are all **untracked** (`??`) by Git. The canonical schema and many application files are modified from earlier phases. No `.env`, private key, SQL dump, uploaded document, or storage artifact is tracked. `.playwright-mcp/` (932 KB) and root-level review PNGs are untracked and must not be committed.

---

## 5. Implemented changes

### 5.1 `assets/database/schema/current_schema.sql`

Added only the confirmed 023/024 objects, using the schema-26 clone as the definition source:

| Area | Change |
|---|---|
| Tables | Added `curriculum_academic_notes`, `curriculum_applicable_cohorts`, `curriculum_document_imports`, `curriculum_subject_requirements` with the clone’s exact columns, keys, constraints, and engine options |
| `curriculum_subjects` | Added 4 document-review columns, `idx_curriculum_subject_document_review`, and `fk_curriculum_subject_document_reviewed_by` |
| `student_academic_profiles` | Added 12 admission/assignment/standing columns, 4 foreign keys, 2 indexes, and widened `target_petition_semester` to include `Summer`, `Midyear` |
| `academic_proofs` | Added `evidence_purpose` and `idx_academic_proofs_purpose_status` |
| `semesters` | Widened `semester` enum to include `Midyear` |
| `curriculums` | Added `uq_curriculum_program_identity (curriculum_id, program_id)` |
| Ledger | Added `INSERT IGNORE INTO schema_versions (version) VALUES (23)` and `(24)` |

No existing definitions were removed or narrowed. Table sections were kept in alphabetical order. No duplicate `CREATE TABLE` statement exists (43 unique tables).

### 5.2 `assets/database/documentation/MIGRATION_HISTORY.md`

- Added rows for Migrations 017–026 with purpose, affected tables, dependencies, status, and evidence.
- Added the **Pending authorization** status definition.
- Replaced the stale active-ledger evidence with the verified 2026-12-01 ledger through 24.
- Documented that 025/026 are intentionally absent from the active ledger and have only been tested on a disposable clone.
- Documented the 023→024 reviewed sequence and the 025→026 tested sequence.
- Added the verification date and schema-26 clone context.

### 5.3 Student academic presentation fixes

These changes are policy-neutral and only improve the accuracy of existing messages:

| File | Change |
|---|---|
| `app/curriculum_management.php` | Added `student_academic_resolution_message(string $state)` with state-specific explanations for `profile_missing`, `profile_incomplete`, `profile_mismatch`, `curriculum_not_applicable`, and `curriculum_assignment_unverified`. It explicitly states that curriculum assignments cannot be self-assigned. |
| `app/apply_petition.php` | Replaced the single generic “Configure your applicable curriculum…” message with the state-specific message. |
| `student/student_dashboard.php` | Replaced the generic “Complete your academic profile” notice with the state-specific message and changed the action label to “Review Academic Profile.” |

No eligibility rule, assignment rule, financial rule, or approval rule was changed.

### 5.4 Files deliberately not changed

- `assets/database/migrations/025_paos_accounting_approval_revisions.sql` — preserved byte-for-byte.
- `assets/database/migrations/026_accounting_paos_subject_formula.sql` — preserved byte-for-byte.
- `app/student_settings.php` — already blocks student curriculum self-assignment once the 024 foundation is present; no change needed.
- `app/student_account_view.php` — already presents the curriculum as read-only and shows assignment status; no change needed.
- `app/student_auth.php` — already creates an unverified profile without self-assigning a curriculum under the 024 schema; no change needed.
- Production data and schema — untouched.

### 5.5 Exact files modified in Phase 5

| File | SHA-256 |
|---|---|
| `assets/database/schema/current_schema.sql` | `c7e488cbc2027a29a50ff61edd98666ea403247e00826836ebeaf1814ae988dc` |
| `assets/database/documentation/MIGRATION_HISTORY.md` | `09decb19b86cb6496367f5973575e985125de0c3f16e91c85fc5d7b5ae258b5c` |
| `app/curriculum_management.php` | `50b3b62dec364aeef255787be615e9c155e06a35b83a41d4209bf321be01f160` |
| `app/apply_petition.php` | `47774aba83f4383b788a31c4be36d31ea310a7f8a5d89f529371aba6ee17e07c` |
| `student/student_dashboard.php` | `59aafbe0ce869a83e452d2a27b87416dea558ad77178320f4d46a61389517369` |

`docs/PAOS_PHASE_5_SOURCE_AND_ACADEMIC_READINESS.md` is the report created by this phase.

---

## 6. Schema consistency validation

### 6.1 Method

1. Imported the patched `current_schema.sql` into a fresh disposable database `paos_phase5_schema_fixed2` after substituting only the database name.
2. Compared `information_schema` metadata against clone `paos_fin_fed75325a4` for tables, columns, index-column entries, foreign keys, check constraints, and table options.
3. Verified table uniqueness, ledger contents, and import exit status.

### 6.2 Results

| Comparison | Result |
|---|---|
| Tables | 43 vs 43 — 0 only-base, 0 only-clone |
| Columns | 376 vs 376 — 0 only-base, 0 only-clone |
| Index-column entries | 242 vs 242 — 0 only-base, 0 only-clone |
| Foreign keys | 89 vs 89 — 0 only-base, 0 only-clone |
| Check constraints | 23 vs 23 — 0 only-base, 0 only-clone |
| Table options | 43 vs 43 — 0 only-base, 0 only-clone |
| Import errors | None |
| Duplicate `CREATE TABLE` names | None |
| Ledger after import | `1,2,8,10,11,12,13,15,16,17,19,20,21,22,23,24,25,26` |
| Schema version after import | 26 |

The schema file now matches the verified schema-26 clone exactly. The previous file SHA-256 was `9ed0bf4135a1fe53c17eb6a8d0378a19074db414cffc7070b28da8fccb693b40`; the corrected file is `c7e488cbc2027a29a50ff61edd98666ea403247e00826836ebeaf1814ae988dc` (59,856 bytes, 1,182 lines).

**Operational note:** the file retains its dump header `CREATE DATABASE evsu_petition_system` / `USE evsu_petition_system`. Imports must always substitute a disposable database name first. Phase 5 did this and never imported the file into production.

---

## 7. Migration readiness — 023, 024, 025, 026

### 7.1 Inventory

| Migration | Lines | SHA-256 | Production ledger | Git | Verdict |
|---|---:|---|---|---|---|
| `023_curriculum_document_import_provenance.sql` | 66 | `5ee60463cf88b8b2056b45b27d5b623e7b569935c1a2b8de8a36f5f562b76950` | Version 23 present | **untracked** | Applied; source file should be tracked |
| `024_student_academic_foundation.sql` | 53 | `7d210d4d174d280d26da0cc649d35001706c9bc765c7ed6b06a03b30ec865468` | Version 24 present | **untracked** | Applied; source file should be tracked |
| `025_paos_accounting_approval_revisions.sql` | 23 | `53fe4b38dec7f782d2589bf69dd2d0824e308c6d1a1a3b780f9b811c17427cae` | Version 25 absent | **untracked** | Pending authorization; tested only on disposable clone |
| `026_accounting_paos_subject_formula.sql` | 34 | `e9a438f203f4dfb06ef39ac06ae562519532a397c3da072f0d8d5453c72fe9ad` | Version 26 absent | **untracked** | Pending authorization; tested only on disposable clone |

Migrations 025/026 were not modified by Phase 5. Their checksums match Phase 4 exactly.

### 7.2 Dependency order

```text
017 (PAOS registry)
  └── 025 (append-only Accounting revision support)
        └── 026 (persisted curriculum-based formula)

007 / 008 (legacy group assessment foundation)
  └── 026
```

Migration 024 is technically independent of 023, but the reviewed sequence documents 023 first. Both depend on the 019–022 curriculum foundation. In production both are already recorded as applied.

### 7.3 Test evidence

`tests/test_paos_migrations_025_026_restore.php` passed against a fresh protected backup of the active schema-24 database:

```text
PASS: fresh protected backup restored to a disposable database;
Migrations 025 then 026 reached schema 26;
89 foreign keys retained with no orphans;
PAOS/control-number and legacy assessment fingerprints preserved;
source table row counts retained (except two schema-version records);
required snapshot fields and revision indexes exist.
BACKUP_SHA256=d5b73a7330a741ce538a49698bf9635f2607569e776b444bb90081700e50caf6
BACKUP_MODE=0600; BACKUP_BYTES=180398
LEGACY_ASSESSMENT_ROWS=2
ACTIVE_SCHEMA_VERSION=24
```

`tests/test_migration_026_isolated.php` also passed:

```text
PASS: isolated Migration 026 preserved legacy fixed data, accepted a valid LEC
snapshot, and rejected an invalid multiplier and partial snapshot.
```

The test-created database and backup were removed after validation. Production was not touched.

### 7.4 Production preconditions (read-only, from Phase 4 and rechecked)

| Precondition | State |
|---|---|
| `group_assessments.CONSTRAINT_1` exists | Yes — 026 can drop and replace it |
| `paos_document_versions.chk_paos_source` exists | Yes — 025 can drop and replace it |
| `uq_paos_stage`, `uq_paos_assessment` exist | Yes — 025 can drop them |
| Duplicate `(paos_id, approval_id)` | None |
| Duplicate `(paos_id, assessment_preview_id)` | None |
| Existing assessments satisfy the new check | Both legacy rows have `teaching_hours` and null formula fields |
| Existing PAOS rows satisfy the new source check | 1 row, stage 1, approval 44, no assessment |
| Foreign keys after restore/apply | 89 retained, no orphans |

### 7.5 Source-control blockers

1. **All four migration files 023–026 are untracked.** They exist on disk and are pinned by checksum, but an authorized reviewer must add them to Git. Phase 5 did not stage or commit them.
2. **Many pre-existing modifications and untracked files remain.** A deployment commit must isolate Phase 5 changes from unrelated work.
3. **025/026 are not authorized.** They must not be applied until the decisions in §11 and the deployment gates in §12 are resolved.
4. **No migration runner may rely on `MAX(version)` alone.** Production lacks ledger rows 3–7, 9, 14, and 18; ordered, idempotent execution remains mandatory.

---

## 8. Curriculum decision matrix

### 8.1 Confirmed group facts

| Field | Group 12 | Group 13 | Group 21 |
|---|---|---|---|
| Group reference | `EVSU-G-16031CE92A24` | `EVSU-G-CC81B00DDB03` | `EVSU-G-07F6604187CF` |
| Subject | IT 343A — IT Electives | CCNA 323 — Connecting Networks | IT 383A — Systems Integration and Architecture 2 |
| Subject ID | 9 | 12 | 14 |
| Members | 1 | 2 | 2 |
| Instructor | 13 @ ₱740/h | 10 @ ₱450/h | 13 @ ₱740/h |
| Approvals | Department Head approved | All 5 approved | Department Head approved |
| Assessment | ID 1, issued, ₱39,960 (740 × 54) | ID 6, issued, ₱16,200 (450 × 36) | None |
| PAOS | None | None | V1, control `EVSU-PAOS-2026-000001`, 139,803 bytes, hash verified |
| `curriculum_subject_id` | `NULL` | `NULL` | `NULL` |

### 8.2 Group 21 candidate inspection

The only title-matching curriculum row is:

| Field | Value |
|---|---|
| `curriculum_subject_id` | 46 |
| Subject code / title | IT 383A — Systems Integration and Architecture 2 |
| Curriculum | 1 — BSIT, effective 2025–2026, **inactive** |
| Classification | `required` |
| Year / semester | 3 / 2nd Semester |
| Academic units | 3.0 |
| Lecture hours | 2.0 |
| Laboratory hours | 3.0 |
| Document review | `EXTRACTED` |
| Prerequisite review | `UNVERIFIED` |
| Requirement row | `ambiguous` — “IT 383”, `REVIEW_REQUIRED` |

`assessment_subject_classification()` refuses this candidate:

```text
BLOCKED: This curriculum subject has both lecture and laboratory components.
Accounting clarification is required before choosing a multiplier.
```

Groups 12 and 13 have **no** `curriculum_subjects` row at all for their subjects under curriculum 1.

### 8.3 Decision matrix

> The matrix records **required decisions**, not decisions made. No mapping has been applied.

| ID | Decision required | Groups | Authority | Safe default until decided | Phase 5 outcome |
|---|---|---|---|---|---|
| D1 | Which curriculum governs AY 2024–2025 petitions? Provide the 2024–2025 BSIT curriculum or formally confirm retroactive use of 2025–2026. | 12, 13, 21 | Academic Head / Registrar / Dean with Dept Head | Keep all three unmapped | **Open** — no 2024–2025 curriculum exists |
| D2 | What is the authoritative identity, units, and hours of “IT 343A IT Electives”? | 12 | Dept Head + Academic | Keep unmapped; preserve issued obligation | **Open** — no curriculum subject row |
| D3 | Is CCNA 323 equivalent to an existing curriculum subject, and what units/hours apply? | 13 | Dept Head + Academic/Registrar | Keep unmapped; preserve issued obligation | **Open** — no curriculum subject row |
| D4 | Is IT 383A under the 2024–2025 curriculum “Systems Integration and Architecture 2” or another subject? | 21 | Dept Head + Academic | Keep unmapped | **Open** — only 2025–2026 candidate exists |
| D5 | What is the charging policy for mixed LEC/LAB subjects: split, single authoritative component, or legacy preservation? | 21 and future mixed subjects | Accounting + Academic | Do not compute mixed subjects | **Open** — function correctly refuses |
| D6 | Are the issued legacy assessments for groups 12 and 13 final historical obligations, or is a formal revision/cancellation authorized? | 12, 13 | Accounting + Campus Administration | Preserve; no recalculation | **Open** — no revision authorized |
| D7 | Who verifies/activates curriculum 1 and assigns/verifies student curriculum cohorts? | All | Academic/Registrar | Remain inactive/unverified | **Open** — no applicable cohort rows |
| D8 | Should the 52 curriculum subjects be reviewed to `VERIFIED`, and by whom? | Curriculum | Academic | Remain unverified | **Open** — 0 verified |

### 8.4 Mixed LEC/LAB options (no selection)

Migration 026 codifies `LEC = 1.15` and `LAB = 1.20` for single-classification subjects and rejects mixed subjects. Group 21’s candidate mixes 2.0 lecture and 3.0 laboratory hours. The institution must choose one of:

1. **Exclude until split policy exists** — safest; no computation for mixed subjects.
2. **Treat as LEC (1.15)** — simple, but ignores the laboratory component.
3. **Treat as LAB (1.20)** — simple, but ignores the lecture component.
4. **Split computation** — requires a new approved formula, a changed migration constraint, and Accounting sign-off.

Phase 5 did not choose any option and did not alter Migration 026.

### 8.5 Mapping state after Phase 5

All three groups still have `curriculum_subject_id = NULL`. No `petition_group` row was updated. No assessment or approval row was changed.

---

## 9. Student assignment findings

### 9.1 Current state

| Student | `student_academic_profiles` | Resolution | Reason |
|---:|---|---|---|
| 1 | Profile 1: `curriculum_id NULL`, admission year `NULL`, assignment `UNVERIFIED`, target Year 2 / 2nd Semester, standing `UNVERIFIED` | `profile_incomplete` | Missing verified curriculum assignment and cohort |
| 4 | No profile row | `profile_incomplete` | No verified curriculum assignment, target period, or profile |

Both students are correctly blocked from selecting petition subjects. No data was changed.

### 9.2 Why no automatic fix was made

- Assigning a curriculum requires an authorized academic decision and a verified admission cohort. The institution has not provided either for AY 2024–2025.
- Curriculum 1 is inactive, has no applicable cohort rows, and its 52 subjects are unverified.
- `app/student_settings.php` already prevents students from setting or changing curriculum assignments once the 024 foundation is present. Students may only set their target year and semester.
- Configuring `ACADEMIC_FOUNDATION_VERIFIER_ROLES` alone would not create cohort or assignment data; it would only make the verification route reachable.

### 9.3 Implemented presentation fix

The new `student_academic_resolution_message()` function now distinguishes:

- No profile.
- Incomplete profile / unverified assignment.
- Program mismatch.
- Inactive or inapplicable curriculum.
- Awaiting academic verification.

The message explicitly states that curriculum assignments cannot be self-assigned. This prevents students from being told to “configure” a value they are not authorized to set.

---

## 10. Tests and results

| Validation | Command / method | Result |
|---|---|---|
| Patched schema import | Fresh DB `paos_phase5_schema_fixed2` from corrected `current_schema.sql` | **PASS** — 43 tables, schema 26, no import errors |
| Schema consistency | Metadata diff vs clone `paos_fin_fed75325a4` | **PASS** — 0 differences in tables, columns, indexes, FKs, checks, table options |
| Duplicate definitions | Regex count of `CREATE TABLE` names | **PASS** — 43 unique names, 0 duplicates |
| Migration 025/026 restore | `php tests/test_paos_migrations_025_026_restore.php` | **PASS** — schema 26, 89 FKs, no orphans, fingerprints preserved |
| Migration 026 isolated | `php tests/test_migration_026_isolated.php` | **PASS** — legacy preserved; valid LEC accepted; invalid data rejected |
| Financial/PAOS/PDF regression | `php tests/test_paos_financial_computation.php` | **PASS** — lecture/lab totals, cent allocation, classification, snapshot/text, synthetic PDF |
| Student curriculum eligibility | `php tests/test_student_curriculum_eligibility.php` on approved isolated DB `evsu_test_phase5411_20261130` | **PASS** — 29 assertions, including CACR, prerequisites, standing, inactive curriculum, and rollback preservation |
| Student resolution diagnostic | Read-only call for students 1 and 4 | **PASS (expected block)** — both `profile_incomplete` |
| PHP syntax | `php -l` on the three modified PHP files | **PASS** — no syntax errors |
| Production invariants | Read-only counts | **PASS** — schema 24, 43 tables, 7 petitions, 2 assessments, 3 students, 1 PAOS document |
| PAOS V1 integrity | `paos_version_file()` hash check | **PASS** — 139,803 bytes, SHA-256 matches stored value |
| Sensitive-file scan | `git ls-files` and untracked-file review | **PASS** — no tracked `.env`, keys, dumps, uploads, storage, or backups |
| Browser acceptance | Playwright/Chromium | **Not run** — unavailable; Phase 3 Firefox 146.0.1 WebDriver BiDi evidence remains authoritative |

Notes:

- The eligibility test initially failed when pointed at a raw schema-24 production copy because that copy lacked the prepared fixture state. It passed against the approved isolated database and rolled back all fixture changes. This was a test-environment mismatch, not an application regression.
- No full six-revision PAOS workflow regression was re-run in Phase 5. Phase 3/4 evidence remains valid, and the financial/PAOS/PDF and migration tests re-validated the changed surfaces.
- MySQL CLI warnings about `/opt/lampp/lib/libncurses.so.6` are environmental and were filtered from results.

---

## 11. Remaining decisions

1. **D1 — 2024–2025 curriculum authority.** Supply the curriculum or authorize retroactive application.
2. **D2 — Group 12 subject identity and units/hours.**
3. **D3 — Group 13 CCNA 323 equivalence and units/hours.**
4. **D4 — Group 21 subject identity for 2024–2025.**
5. **D5 — Mixed LEC/LAB charging policy.**
6. **D6 — Finality/revision policy for issued legacy assessments 1 and 6.**
7. **D7 — Curriculum activation and student cohort verification authority.**
8. **D8 — Review and verification ownership for the 52 curriculum subjects.**
9. **Source control — track Migrations 023–026** and separate Phase 5 changes from unrelated work.
10. **Operations — configure `ACADEMIC_FOUNDATION_VERIFIER_ROLES`** before any academic verification workflow is used.
11. **Policy — resolve the imported TOPCIT and DICT Diagnostic notes.** Both are `REVIEW_REQUIRED` and currently have no approved eligibility handler.

Each decision record must include the authority, date, source document/reference, affected group/subject, old value, new value, and the person who applied it. Financial changes require Accounting sign-off.

---

## 12. Deployment blockers

| # | Blocker | Severity | Effect |
|---:|---|---|---|
| 1 | No 2024–2025 curriculum or D1 authorization | **Critical** | Groups 12/13/21 cannot be mapped or assessed |
| 2 | Groups 12/13 have no curriculum subject rows | **Critical** | No verified units/hours; no new assessment possible |
| 3 | Group 21 candidate is inactive, `EXTRACTED`, `UNVERIFIED`, and has an unresolved requirement | **Critical** | Cannot be used as a verified mapping |
| 4 | Group 21 mixes 2.0 LEC + 3.0 LAB; no approved multiplier policy | **Critical** | Computation correctly throws |
| 5 | Curriculum 1 inactive; 0 applicable cohorts; 0 verified subjects | **Critical** | Student eligibility remains blocked |
| 6 | Students 1 and 4 unverified | **High** | Petition eligibility and member counts remain unreliable |
| 7 | Issued assessments 1 and 6 have no finality/revision decision | **High** | Any recalculation or cancellation would be unauthorized |
| 8 | Migrations 025/026 untracked and unauthorized | **High** | Production schema cannot safely advance to 26 |
| 9 | `ACADEMIC_FOUNDATION_VERIFIER_ROLES` empty | **Medium** | Verification workflow is unreachable |
| 10 | TOPCIT/DICT notes unresolved | **Medium** | Some subjects may require unimplemented special requirements |
| 11 | No Phase 5 browser re-run | **Low** | UI changes are limited to message text; Phase 3 evidence remains |

Production deployment must not proceed while any Critical blocker is open.

---

## 13. Next phase

Recommended order:

1. **Record institutional decisions D1–D8** with named authorities and source references.
2. **Obtain and import the 2024–2025 BSIT curriculum**, or formally confirm retroactive application of 2025–2026.
3. **Review/activate the curriculum** and its 52 subject identities; create applicable cohort rows.
4. **Map groups 12, 13, and 21** one at a time, with an audit record of old/new values.
5. **Resolve the mixed LEC/LAB policy** and update the formula/migration only after Accounting approval.
6. **Verify student 1 and student 4** academic cohorts and standing evidence.
7. **Decide the finality of issued assessments 1 and 6**; preserve them unless revision is explicitly authorized.
8. **Configure verifier roles** and test the academic verification route.
9. **Track Migrations 023–026 in Git** and prepare a focused deployment commit.
10. **Authorize 025/026**, take a verified backup, apply in order, and re-run the full acceptance suite.
11. **Re-run browser acceptance** when a browser runtime is available.

---

## 14. Final status

**Partial.**

Phase 5 completed the source and documentation work it could complete safely:

- The canonical schema now matches the verified schema-26 clone exactly.
- Migration history covers 017–026 and records the real active ledger.
- Migrations 025/026 passed isolated restore/apply tests and remain unapplied.
- The group decision matrix and student-readiness findings are documented.
- Production remains at schema 24 with all records preserved.
- Only policy-neutral student-facing message improvements were made.

Production deployment remains **blocked** by the unresolved academic decisions, missing 2024–2025 curriculum data, unverified curriculum/student records, the mixed LEC/LAB policy gap, and the unauthorized/untracked migration state described in §11–§12.

---

**Report path:** `docs/PAOS_PHASE_5_SOURCE_AND_ACADEMIC_READINESS.md`
