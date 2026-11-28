# Phase 5.3.1 — BSIT Curriculum CSV Compatibility Audit

Date: 2026-11-28  
Active database: `evsu_petition_system`  
Audit mode: read-only. No migrations, CSV import, application file, or database record changes were performed.

## 1. Scope and method

This audit examined the prepared EVSU Ormoc BSIT Revised Curriculum S.Y. 2025–2026 CSV for compatibility with the Phase 5.2 fifteen-column importer contract and independently verified its record counts, unit totals, prerequisite relationships, and special academic requirements. BSIT is the pilot program only; other degree programs are outside scope.

Reference files inspected:

- `assets/database/curriculum/BSIT_CURRICULUM_2025_2026.csv`
- `assets/database/curriculum/BSIT_CURRICULUM_VALIDATION_REPORT.md`
- `assets/templates/curriculum_import_template.csv`
- `app/curriculum_management.php`
- `superadmin/curriculum_management.php`
- `docs/PHASE_5_2_3_SUBJECT_IDENTITY_COMPATIBILITY.md`
- `docs/PHASE_5_2_4_FINAL_REGRESSION_MIGRATION_READINESS.md`
- `docs/PHASE_5_2_4_1_APPLICATION_COMPATIBILITY_REPAIR.md`

## 2. CSV format compatibility results

| Check | Result |
|---|---|
| Fifteen-column identity header exact match | PASS |
| UTF-8 encoding | PASS |
| BOM present | NO (read-only byte inspection: first bytes are not `EF BB BF`) |
| Data row count | 52 |
| All rows have exactly 15 columns | PASS |
| Blank rows | 0 |
| Duplicate curriculum subject mappings in CSV | 0 |
| Program code | `BSIT` for all 52 rows |
| Active BSIT program availability | PASS (`programs.program_id = 1`, `is_active = 1`) |
| Curriculum name | `EVSU Ormoc BSIT Revised Curriculum` |
| Curriculum version | `Revised SY 2025-2026 / BR 64 s.2018 / CMO 25 s.2015` |
| Effective academic year | `2025-2026` |
| Existing curriculum collision | None (active database has 0 curriculums) |
| Classification values | `required` or `elective` only |
| Semester values | `1st Semester`, `2nd Semester`, or `Summer` only |
| Year levels | 1–4 |
| Academic units range | 2–6; total 155.0 |
| Lecture/laboratory hours range | 0–3; no blank cells |
| Prerequisite separator | Semicolon (`;`) |
| Verification statuses | `UNVERIFIED` or `VERIFIED_WITH_PREREQUISITES` only |
| Source reference maximum length | 163 characters (limit 255) |

No BOM and exact header matching are important because the importer reads through PHP `fgetcsv`; a BOM would make the first header field fail the exact contract comparison.

## 3. Independent curriculum record counts

| Year | Semester | Subjects | Units |
|---|---|---:|---:|
| 1 | 1st Semester | 9 | 26 |
| 1 | 2nd Semester | 8 | 23 |
| 2 | 1st Semester | 8 | 23 |
| 2 | 2nd Semester | 8 | 23 |
| 3 | 1st Semester | 7 | 21 |
| 3 | 2nd Semester | 7 | 21 |
| 3 | Summer | 2 | 6 |
| 4 | 1st Semester | 2 | 6 |
| 4 | 2nd Semester | 1 | 6 |
| Total | | 52 | 155 |

Independent verification:

- 52 curriculum subject records.
- 155 total academic units.
- 47 first-to-third-year regular-semester subjects within petition scope.
- 5 Summer and Fourth Year reference-only subjects.
- 48 required classifications and 4 elective classifications (`GEN EL 001`, `GEN EL 002`, `GE EL 003`, `IT 393`).
- Zero duplicate curriculum subject codes.
- Zero missing referenced prerequisite subject codes.
- Zero circular prerequisite relationships.

## 4. Prerequisite relationship validation

- Rows with listed prerequisite codes: 26.
- Individual prerequisite relationships: 29.
- All listed codes resolve to subjects within the same CSV.
- No self-references and no cycles were detected.

Confirmed relationships:

| Target | Prerequisite codes |
|---|---|
| IT 123 | IT 133 |
| IT 143 | IT 133 |
| IT 263 | IT 143; IT 233 |
| IT 283 | IT 113; IT 153 |
| IT 333 | IT 243; IT 283 |
| IT 353 | IT 263 |
| IT 373 | IT 263 |

Multiple-prerequisite parsing:

- The importer splits `prerequisite_subject_codes` on semicolons and inserts one `subject_prerequisites` row per code.
- This implementation assumes **AND** semantics: every listed code must be satisfied as a direct prerequisite.
- There is no OR-group, co-requisite, or condition-group model. The combined source heading and comma-separated checklist wording do not define an OR relationship, so no OR semantics should be inferred.
- The existing prerequisite graph is acyclic.

Blank requisite cells:

- 26 rows have blank prerequisite cells and are marked `UNVERIFIED`.
- Blank cells are not proof that no prerequisites exist. They mean the prerequisite information has not been verified.
- When imported, these rows receive no `subject_prerequisites` rows and retain `UNVERIFIED` status.
- Effect on student eligibility: blank/UNVERIFIED subjects cannot be treated as having no prerequisites. Academic evidence remains unclear, so eligibility must require manual verification before a petition is approved. The current implementation displays these as prerequisite information not yet verified; it does not fabricate a prerequisite or silently clear the requirement.

## 5. Subject identity conflict analysis

Importing this CSV will not overwrite existing global subject titles, units, or historical petition records. The fifteen-column importer stores revised curriculum-specific code, title, units, hours, and source reference in `curriculum_subject_definitions` while retaining the stable global `subjects.subject_id`.

Important reused-code conflicts:

| Code | Legacy global title | Revised CSV title | Handling |
|---|---|---|---|
| IT 353 | Data Mining and Analytics | Systems Integration and Architecture | Global title remains legacy; revised title stored in definition |
| IT 163 | Computer Programming 2 | Statistics and Probability | Global title remains legacy; revised title stored in definition |
| IT 113 | Introduction to Computing | Information Technology Fundamentals | Global title remains legacy; revised title stored in definition |
| IT 143 | Discrete Mathematics | Computer Programming 2 | Global title remains legacy; revised title stored in definition |
| IT 263 | Integrative Programming and Technologies 1 | Event-Driven Programming | Global title remains legacy; revised title stored in definition |

Additional reused codes may also differ in title, units, or code spacing (for example `GEN ED 003` versus global `GEN. ED. 003`, and `IT 213` versus global `IT213`). For codes absent from the active global subject catalog, the identity importer creates a new global subject. For reused codes, it retains the existing global subject and stores the revised curriculum-specific identity separately.

Historical petitions and groups retain null `curriculum_subject_id` values and continue to resolve through `subject_id`, so historical meaning is preserved.

## 6. Importer compatibility issues

No blocking CSV-format issue was found. The following compatibility constraints and limitations apply:

1. The CSV header exactly matches `CURRICULUM_CSV_IDENTITY_HEADER`, so it will be detected as the `identity` format.
2. The active database is schema version 19 and lacks migration 020/021 objects. The importer's commit path updates `prerequisite_verification_status`, `prerequisite_source_reference`, and writes `curriculum_subject_definitions`, so isolated import testing requires an isolated database with migrations 020 and 021 applied.
3. `curriculum_name`, `curriculum_version`, and `effective_academic_year` are stored as supplied; the importer does not enforce a version or academic-year regex.
4. Curriculum identity is created or reused by program, name, and effective academic year. If a same-named curriculum already exists, rows map into it instead of creating a duplicate.
5. Prerequisite codes are resolved only within the same curriculum import. All 29 relationships in this CSV resolve correctly.
6. Multiple prerequisites are stored as separate direct relationships with AND semantics; no OR condition grouping exists.
7. The importer does not validate `subject_title` length during parse, but all titles are within 85 characters and the definition limit is 150.
8. Source references are within the 255-character limit.
9. No `VERIFIED_NO_PREREQUISITES` rows are present, which is consistent because 26 rows have listed prerequisites and 26 rows are unverified.

## 7. Special requirement limitations

- IT 303A retains its CACR requirement in the source reference: `CACR = Completed all course requirements from 1st year to 3rd year 2nd Semester`.
- IT 426 retains its Fourth Year Standing requirement in the source reference: `4th Year Standing`.
- Neither condition creates a fabricated prerequisite subject or prerequisite edge.
- IT 303A is a Summer, Year 3 subject and IT 426 is a Fourth Year subject, so both are outside the regular new petition application scope used by the student petition query (`curriculum_year_level BETWEEN 1 AND 3` and `curriculum_semester IN ('1st Semester','2nd Semester')`).
- Unimplemented special requirements remain explicitly unsupported: CACR evidence/approval, Fourth Year Standing enforcement, co-requisite relationship types, multiple prerequisite condition groups, unknown/needs-review conditions, and full academic progression enforcement. These require future schema and service work.

## 8. Verification status and academic policy concerns

- 26 rows are `VERIFIED_WITH_PREREQUISITES`.
- 26 rows are `UNVERIFIED` because their requisite cells are blank.
- Blank requisite cells are transcribed as `UNVERIFIED`, not as verified no-prerequisites.
- `VERIFIED_NO_PREREQUISITES` is not used in this CSV. A subject with relationships cannot be marked as having no prerequisites by the importer/verification rules.
- Unclear academic evidence requires manual verification. DRP and 4.00 require academic policy confirmation. No grade threshold, INC resolution rule beyond instructor coordination, or automatic prerequisite satisfaction rule is invented by this audit.
- Successfully completed retakes may satisfy prerequisites only subject to academic policy, which is not implemented in the current CSV or importer.

## 9. Required corrections

No CSV correction is required for format compatibility or for the independently verified counts and relationships.

Recommended follow-up before official import:

1. Confirm with the institution whether blank requisite cells truly mean no prerequisites or merely unverified prerequisites.
2. Confirm whether multiple listed prerequisites are all required (AND) or whether any are alternatives (OR).
3. Confirm CACR and Fourth Year Standing handling in a future requirement model.
4. Preview and commit the CSV only in an isolated migration-020/021-capable database first.
5. Do not apply migrations 020 or 021 to `evsu_petition_system` until an authorized maintenance window.

## 10. GO / NO-GO recommendation

Recommendation: **GO for isolated CSV import testing only; NO-GO for active database import.**

Isolated testing may proceed in a disposable database that already has migrations 020 and 021 applied, using preview followed by transactional commit and rollback verification. The active database must remain at schema version 19 with 56 subjects, 7 petitions, 0 curriculums, 0 curriculum subjects, and 0 prerequisite relationships until an authorized deployment window. No claim of successful import is made by this read-only audit.