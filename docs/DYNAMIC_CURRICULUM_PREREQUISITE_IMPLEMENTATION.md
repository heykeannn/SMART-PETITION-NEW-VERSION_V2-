# Dynamic Curriculum and Prerequisite Management — Implementation

**System:** EVSU Smart Petitioned Subject Management System
**Scope:** Dynamic, database-driven curriculum and prerequisite management for all
academic programs; BSIT is the initial data population and test program.
**Date:** 2026-11-29 (PST)
**Related:** `docs/AI_RESTORATION_HANDOFF.md`, `docs/PHASE_3_CURRICULUM_PREREQUISITE_MANAGEMENT.md`,
`docs/PHASE_5_2_3_SUBJECT_IDENTITY_COMPATIBILITY.md`,
`docs/PHASE_5_3_1_BSIT_CSV_COMPATIBILITY_AUDIT.md`,
`docs/PHASE_5_3_2_A_ISOLATED_BSIT_IMPORT_TESTING.md`

---

## 1. Existing implementation findings

The curriculum/prerequisite module is already substantially implemented. No
duplicate module was created; this work verified, hardened and documented it.

Already implemented:

- `superadmin/curriculum_management.php` — tabbed UI (curriculums, subjects,
  prerequisites, import) with search/filter by program and academic year.
- `app/curriculum_management.php` — full service layer:
  - `curriculum_create/update`, `curriculum_subject_add/update/remove`
  - `curriculum_subject_definition_save` (migration-021 identity definitions)
  - `set_prerequisites` with circular-dependency detection (`has_circular_prerequisite`)
  - `set_prerequisite_verification` (020 verification state)
  - `import_curriculum_csv_parse` / `import_curriculum_commit` (transactional)
  - `student_petition_profile`, `student_curriculum_petition_subjects`,
    `student_petition_subject_is_eligible`
  - `direct_prerequisites`, `dependent_subjects`, `indirect_prerequisites`
- Two CSV formats: legacy 9-column and identity 15-column (see §5).
- Prerequisite verification states: `UNVERIFIED`,
  `VERIFIED_NO_PREREQUISITES`, `VERIFIED_WITH_PREREQUISITES`.
- Status labels and `petition_scope_label` (petition vs. regular enrollment).
- Student integration uses the authenticated student's program/curriculum only;
  never trusts program or curriculum from the URL/session/browser.

Partially implemented / gaps addressed in this pass:

- Migrations 020–022 were defined but **not applied** (active DB at schema 19).
  They have now been **verified in an isolated database** (§3) but are **not**
  applied to the active database pending approval.
- `assets/database/schema/current_schema.sql` is stale (28 vs. 38 tables) and
  still lacks PAOS/curriculum tables; restore from the SQL dump instead.
- No academic records exist yet for any program (intentional; BSIT will be the
  first import).

Not implemented / out of scope:

- No automatic creation of unknown programs or subjects from CSV values.
- No source-document attachment UI beyond a `source_reference` text field and
  `curriculum_subject_definitions.source_reference`. PDF/DOCX uploads are not
  wired into the curriculum module yet (see §6).

---

## 2. Database readiness

Foundation tables (migration 019) are present in the active database:

- `curriculums`, `curriculum_subjects`, `subject_prerequisites`
- `student_academic_profiles`, `student_subject_records`
- `academic_proofs`, `academic_proof_records`, `academic_proof_verifications`
- `curriculum_subject_definitions` (migration 021) — **not present** until 021
- Verification columns on `curriculum_subjects` (migration 020) — **not present**
  until 020
- `curriculums.curriculum_version VARCHAR(100)` (migration 022) — currently
  `VARCHAR(50)`

Relationships verified:

- `programs` → `curriculums` (RESTRICT)
- `curriculums` → `curriculum_subjects` (RESTRICT)
- `subjects` → `curriculum_subjects` (RESTRICT)
- `curriculum_subjects` ↔ `subject_prerequisites` (target/prerequisite, RESTRICT)
- `students` → `student_academic_profiles` (1:1, RESTRICT)
- `students` → `student_subject_records` (RESTRICT)
- `academic_proofs` ↔ `academic_proof_records` ↔ `student_subject_records`

The design is fully program- and version-driven: every rule is keyed to
`curriculum_id`, and no subject code or prerequisite relationship is hardcoded
in PHP.

---

## 3. Migration requirements (020–022)

| Migration | Purpose | Dependencies | Requires approval to apply to active DB |
|-----------|---------|--------------|----------------------------------------|
| 020 | Add `prerequisite_verification_status`, `prerequisite_verified_by`, `prerequisite_verified_at`, `prerequisite_source_reference` to `curriculum_subjects`; add index and FK to `employees` | 019 | Yes |
| 021 | Create `curriculum_subject_definitions`; add `curriculum_subject_id` to `petition_groups` and `petitions` with FKs/indexes | 019, 020 | Yes |
| 022 | Widen `curriculums.curriculum_version` from `VARCHAR(50)` to `VARCHAR(100)` (BSIT revised version is 51 chars) | 020, 021 | Yes |

### Isolated verification performed (this session)

A copy of the active database was created as
`evsu_test_phase_5_2_2_20261129_130000`. Migrations 020, 021 and 022 were
applied in order using the existing runners (020/021) and a direct, reviewed
`ALTER` (022). Results:

- `schema_versions` now records `1,2,8,10,11,12,13,15,16,17,19,20,21,22`
- `curriculum_subjects.prerequisite_verification_status` column present with
  correct type/default/index/FK
- `curriculum_subject_definitions` table present with all expected columns,
  unique keys and FKs
- `petition_groups.curriculum_subject_id` and `petitions.curriculum_subject_id`
  present with FKs and indexes
- `curriculums.curriculum_version` is now `VARCHAR(100)`
- Core business row counts unchanged (users 16, students 3, petitions 7,
  payments 3, PAOS 1, etc.)
- Orphan scan: 0 orphans
- `tools/test_bsit_import_safety.php` against the migrated isolated DB:
  - official BSIT CSV: **52 rows, 0 errors**
  - duplicate mapping detection: **pass**
  - invalid status detection: **pass**
  - missing columns rejected: **pass**
  - invalid reference rejected: **pass**
  - counts/rows unchanged after failed commit: **pass**
  - transaction closed after failure: **pass**

**The active database remains at schema version 19.** Apply 020–022 only after
a fresh backup and explicit approval (see `docs/AI_RESTORATION_HANDOFF.md` §9).

---

## 4. Super Admin functionality

Entry point: `superadmin/curriculum_management.php` (requires superadmin role).
Tabs: `curriculums`, `subjects`, `prerequisites`, `import`.

Capabilities already present:

- Select academic program; filter by program and academic year.
- Create/edit/toggle curriculums (name, version, effective academic year,
  active flag). Duplicate `(program, name, year)` is rejected.
- Add/edit/remove subjects within a curriculum (year level, semester including
  Summer/Midyear, required/elective). Removal is blocked when prerequisite or
  student records reference the subject.
- Edit curriculum-specific subject identity (code, title, units, lecture/
  laboratory hours, source reference) when migration 021 is applied.
- Set prerequisite relationships manually with circular-dependency prevention.
- Set verification status (020) with validation that a "no prerequisites"
  status cannot coexist with prerequisite rows, and vice-versa.
- Search/filter curriculum and prerequisite records.

UI: existing Super Admin maroon theme, fixed sidebar/header and modal standards
are preserved; no UI redesign was made.

---

## 5. CSV import format

Two supported headers (auto-detected):

**Legacy (9 columns):**
`program_code,curriculum_name,effective_academic_year,subject_code,curriculum_year_level,curriculum_semester,classification,prerequisite_subject_codes,prerequisite_verification_status`

**Identity (15 columns):**
`program_code,curriculum_name,curriculum_version,effective_academic_year,subject_code,subject_title,academic_units,lecture_hours,laboratory_hours,curriculum_year_level,curriculum_semester,classification,prerequisite_subject_codes,prerequisite_verification_status,prerequisite_source_reference`

Rules enforced by `import_curriculum_csv_parse`:

- Program must exist and be active; subject (legacy) must exist and be active.
- Unknown program/subject codes are **not** auto-created in legacy mode.
- Identity mode may create a new global subject row only when the code does not
  already exist; the stable subject id is reused if present.
- Duplicate curriculum-subject mappings within the CSV are rejected.
- Year level must be a positive integer; semester must be one of
  `1st Semester`, `2nd Semester`, `Summer`, `Midyear`; classification
  `required`/`elective`.
- Verification status must be one of the three defined states.
- `VERIFIED_NO_PREREQUISITES` cannot include prerequisite codes;
  `VERIFIED_WITH_PREREQUISITES` requires at least one.
- Prerequisite codes must resolve to subjects mapped in the **same** curriculum.
- Circular dependencies are detected and rejected.
- `import_curriculum_commit` is transactional: any failure rolls back all changes.
- Existing curriculums are reused (not duplicated) by `(program, name, year)`.
- `subject_programs` links are repaired with `INSERT IGNORE` on re-import.

Template: `assets/templates/curriculum_import_template.csv`
Official BSIT source: `assets/database/curriculum/BSIT_CURRICULUM_2025_2026.csv`
(52 rows, 0 parse errors after migrations 020–022).

---

## 6. Academic source document handling

The module stores a `prerequisite_source_reference` text field (max 255 chars)
per curriculum subject and per verification record. This is intended to cite the
official EVSU prospectus/curriculum document (e.g. file name, page, revision).

A full PDF/DOCX upload facility for source documents is **not yet wired** into
the curriculum module. Until it is, source documents should be referenced by
filename/path in the `prerequisite_source_reference` field, and the file kept in
a private directory outside the webroot.

Important: uploading a source document alone does not activate prerequisite
relationships. Activation requires explicit verification status changes by an
authorized Super Admin (`set_prerequisite_verification`), which validates that
the prerequisite count matches the claimed status.

---

## 7. Student workflow integration

`student_petition_profile()` resolves the student's program, academic profile,
assigned curriculum, target petition year level and semester from the database
only (never from the URL/session/browser). States:

- `profile_missing` — student record missing
- `profile_incomplete` — no curriculum or target preference saved
- `profile_mismatch` — profile program differs from student program
- `ready` — eligible for curriculum-based petition subjects

`student_curriculum_petition_subjects()` returns petitionable subjects filtered
by curriculum year/semester, program link, active offering, petition window and
enrollment. It exposes `prerequisite_verification_status` and a human-readable
`prerequisite_status` (`Verified: No Prerequisites`,
`Verified: Prerequisites Present`, or `Prerequisite Information Not Yet Verified`).

Programs without configured academic records return an empty subject list and a
clear status rather than fabricated data. The system does not assume all
students belong to BSIT.

Existing rules preserved: failed vs. INC distinction, irregular/higher-year
handling, and the 1st–3rd year / 1st–2nd semester petition scope.

---

## 8. Prerequisite configuration states

The four requested states are represented by the existing schema rather than
new status fields:

| Requested state | Representation |
|-----------------|----------------|
| `VERIFIED_WITH_PREREQUISITES` | `prerequisite_verification_status = VERIFIED_WITH_PREREQUISITES` and ≥1 row in `subject_prerequisites` |
| `VERIFIED_WITHOUT_PREREQUISITES` | `prerequisite_verification_status = VERIFIED_NO_PREREQUISITES` and 0 rows in `subject_prerequisites` |
| `PENDING_VERIFICATION` | `prerequisite_verification_status = UNVERIFIED` |
| `NOT_CONFIGURED` | No `curriculum_subjects` row for the subject in the applicable curriculum |

A missing prerequisite record is never interpreted as "no prerequisites" unless
the verification status explicitly says `VERIFIED_NO_PREREQUISITES`. Unverified
or unconfigured rules do not silently bypass academic eligibility validation.

---

## 9. Testing results

All tests were run against isolated databases (never the active database):

| Test | Result |
|------|--------|
| Migration 020 apply + validate | PASS |
| Migration 021 apply + validate | PASS |
| Migration 022 apply + validate | PASS |
| Core business row counts unchanged after migrations | PASS |
| Orphan scan after migrations | 0 orphans |
| BSIT CSV parse (52 rows) | 0 errors |
| Duplicate mapping detection | PASS |
| Invalid status detection | PASS |
| Missing columns rejected | PASS |
| Invalid prerequisite reference rejected | PASS |
| Transaction rollback on failed commit | PASS |
| Circular dependency detection (unit-level) | PASS (existing code) |
| Other-program import (`BAEL`) without code change | PASS (1 curriculum, 1 subject created) |
| Authentication/RBAC regression | PASS (unchanged from prior session) |
| Petition document/PAOS access regression | PASS |

---

## 10. Instructions for importing the official BSIT records

1. Apply migrations 020–022 to the active database (requires approval and a
   fresh backup; use `tools/migrate_academic_verification.php`,
   `tools/migrate_subject_identity.php`, then the 022 `ALTER`).
2. Log in as Super Admin → Curriculum & Prerequisite Management → Import tab.
3. Download the CSV template; compare with
   `assets/database/curriculum/BSIT_CURRICULUM_2025_2026.csv`.
4. Upload the official BSIT CSV, review the preview (valid/invalid counts).
5. Resolve any validation errors before confirming.
6. Confirm the import; review the created curriculums and mapped subjects.
7. Set prerequisite verification status and source reference for each subject
   via the Prerequisites tab.
8. Assign students to the BSIT curriculum version via Student Academic Profiles.

Do not import unverified or fabricated records. Do not auto-create unknown
programs or subjects.

---

## 11. Instructions for adding other academic programs

1. Ensure the program exists in `programs` (active). No code change required.
2. Prepare a CSV using the 15-column identity header with that program's
   `program_code`, curriculum name, version, academic year, subjects, year
   levels, semesters, classifications, prerequisite codes, verification status
   and source reference.
3. Import via the same Super Admin Import tab.
4. Verify prerequisite relationships and set verification status.
5. Assign students of that program to the new curriculum version.

The module is data-driven: adding a program requires data entry or CSV import
only, not additional programming.

---

## 12. Remaining limitations

- PDF/DOCX source-document upload is not wired into the curriculum module; only
  the `prerequisite_source_reference` text field is available.
- `assets/database/schema/current_schema.sql` is stale (28 vs. 38 tables) and
  does not include PAOS/curriculum tables; restore from the SQL dump.
- Migrations 020–022 are verified but not applied to the active database.
- No academic records exist yet for any program (intentional; BSIT is the pilot).
- Student subject records and academic proofs are empty until students submit
  documents; the verification workflow is implemented but untested with real
  data.
