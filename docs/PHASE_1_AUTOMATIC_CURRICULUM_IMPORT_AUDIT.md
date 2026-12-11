# Phase 1 Automatic Curriculum Import: System Compatibility Audit

**Project:** Smart Petitioned Subject Management System EVSU  
**Pilot:** BSIT  
**Audit date:** 2026-11-29  
**Scope:** Read-only inspection, except for this report

## 1. Executive summary

The current module is a suitable foundation for a local, review-first DOCX importer. It already has Super Admin authorization, CSRF-protected POST handling, curriculum/version entities, curriculum-specific subject identity overrides, prerequisite verification states, prerequisite cycle detection, audit logging, and a transactional CSV commit path. The existing CSV importer is therefore reusable as the commit-layer model, but its parser and preview are not sufficient for official DOCX ingestion.

The database can represent the normal BSIT records without a new migration if migrations 019–022 are deployed consistently. `curriculums` isolates versions, `curriculum_subjects` maps subjects into a version, `curriculum_subject_definitions` preserves curriculum-specific code/title/units/hours, and `subject_prerequisites` stores version-scoped subject-code relationships. Existing students and petition records point at curriculum mappings through foreign keys, so historical data should remain intact when a new curriculum is inserted.

There are important gaps before implementation:

- The requested `BSIT-Curriculum-Revision-SY-2025-2026-Updated(2).docx` was not found in the project, `/opt/lampp/htdocs`, `/tmp`, or the inspected user workspace. Direct inspection of its tables, merged cells, headings, and notes was therefore not possible.
- The repository contains a prior report for `Updated(1).docx` and a derived 52-subject/155-unit CSV. Those are useful secondary evidence only; they do not prove that `Updated(2).docx` has the same structure or totals.
- The current importer has no DOCX path, no editable preview, no persisted import batch/staging record, no duplicate-import fingerprint, and no first-class representation for CACR, Fourth Year Standing, co-requisites, AND/OR logic, or other special requirements.
- The current schema stores only one `prerequisite_type` (`required`), and the UI/API assumes ordinary required edges. Ambiguous or combined requisite cells must remain review flags rather than being converted into edges automatically.
- The current schema does not record the source document hash, original filename, parser version, or import batch. Audit logs can record an event, but they do not provide a durable import manifest or an easy duplicate check.

**Recommendation:** implement a local ZIP/XML parser using PHP `ZipArchive` plus a hardened XML reader based on `DOMDocument`/`XMLReader`, with a document-specific extraction adapter for the BSIT layout. Reuse the existing normalized row validation and transactional commit concepts, but add a non-persistent preview/staging model, explicit special-requirement flags, source metadata, and human confirmation gates before enabling writes.

## 2. Existing implementation findings

### 2.1 Super Admin page and workflow

[`superadmin/curriculum_management.php`](../superadmin/curriculum_management.php) sets `$pageRole = 'superadmin'`, loads the shared bootstrap/page layer, and exposes four tabs: Curriculums, Curriculum Subjects, Prerequisites, and Import. It supports creating/updating/activating curricula, mapping subjects, editing curriculum-specific subject definitions, editing prerequisite edges, setting prerequisite verification, and importing CSV.

The existing CSV flow is explicitly two-stage:

1. Upload is checked for successful upload and a 2 MB limit.
2. `import_curriculum_csv_parse()` parses and validates rows, then stores the preview in `$_SESSION['curriculum_import_preview']`.
3. The page displays a preview and posts a separate confirmation action.
4. `import_curriculum_commit()` starts an InnoDB transaction and rolls back on failure.

This satisfies the core “no database writes during extraction/preview” pattern for CSV, but it is not an editable preview: the preview is rendered as a table without form controls for correcting fields. It also has no document-level validation summary, no grouped year/semester view, no source-cell evidence, no special-requirement panel, and no duplicate-document check. The same page already loads the required header/sidebar/layout styles and can host a DOCX tab extension without redesigning unrelated modules.

### 2.2 Reusable application functions

[`app/curriculum_management.php`](../app/curriculum_management.php) provides these reusable boundaries:

- `curriculum_programs()`, `curriculum_list()`, `curriculum_create()`, `curriculum_update()`, `curriculum_get()` for version and program management.
- `curriculum_subjects_list()`, `curriculum_subject_add()`, `curriculum_subject_update()`, `curriculum_subject_definition_save()`, `curriculum_subject_get()` for mappings and curriculum-specific identity.
- `prerequisites_for_curriculum()`, `prerequisites_list_by_target()`, `set_prerequisites()`, `direct_prerequisites()`, `dependent_subjects()`, and `indirect_prerequisites()` for prerequisite relationships.
- `has_circular_prerequisite()` for in-memory DFS cycle detection before replacing a target’s edges.
- `import_curriculum_csv_parse()` for row validation and code collection.
- `import_curriculum_commit()` for transaction-scoped curriculum creation, subject reuse/creation, curriculum mappings, definitions, prerequisite resolution, verification status, audit logging, commit, and rollback.
- `student_academic_profile_get()`, `student_petition_profile()`, `student_curriculum_petition_subjects()`, and `student_petition_subject_is_eligible()` for downstream student/petition behavior.

The CSV commit already resolves prerequisite codes only within the current curriculum and refuses a missing mapping. It also uses existing subject rows when a global code exists, while putting imported title/units/hours in `curriculum_subject_definitions` for identity-format imports. This is the correct general direction for preserving historical identities, but it needs a deliberate conflict-review branch rather than silent reuse when the code, title, units, or department disagree.

### 2.3 Current limitations and integration conflicts

- `subjects.subject_code` is globally unique. A code collision cannot represent two different global subjects in `subjects`; the variant table can preserve curriculum-specific details, but the importer must never assume that equal codes mean equal subjects.
- `curriculum_subjects` has a unique `(curriculum_id, subject_id)` key. A curriculum cannot map the same global subject twice, even if the source document presents distinct requirements under the same code.
- The current prerequisite representation is a directed edge from target to prerequisite and only supports `required`. It cannot express co-requisite, alternatives, grouped AND/OR rules, text-only conditions, or standing requirements.
- The current parser validates `VERIFIED_WITH_PREREQUISITES` versus `VERIFIED_NO_PREREQUISITES`, but a blank requisite cell is represented as `UNVERIFIED`; that is appropriate for uncertain source interpretation and should be retained for DOCX extraction.
- The current preview confirmation trusts the session array created by the parser and does not include a source hash, expiry, user binding, or server-side revalidation against changes made between preview and confirmation.
- The CSV import key used for finding a curriculum is program/name/effective year, while `curriculum_version` is not part of that lookup. An import with the same name and year but a different version can reuse an existing curriculum instead of being rejected as a possible duplicate.
- `curriculum_subject_definition_save()` stores a `source_reference`, but the current CSV commit passes the prerequisite source reference into the definition’s `source_reference` field. That is semantically overloaded and should be separated for a DOCX importer.
- The student petition query intentionally limits petition subjects to year levels 1–3 and first/second semester. Summer and fourth-year records can be stored as curriculum data, but they are outside the current petition scope.

## 3. Relevant files and database tables

### Application and UI

- [`superadmin/curriculum_management.php`](../superadmin/curriculum_management.php): Super Admin CRUD, CSV upload/preview/confirmation, page shell.
- [`app/curriculum_management.php`](../app/curriculum_management.php): curriculum domain functions, CSV parser/commit, prerequisite and student eligibility logic.
- [`app/auth.php`](../app/auth.php), [`app/page.php`](../app/page.php), and [`app/bootstrap.php`](../app/bootstrap.php): role enforcement, session/authentication, CSRF, POST checking, audit helper integration.
- [`superadmin/admin.php`](../superadmin/admin.php): authoritative fixed-header/sidebar/content layout reference.
- [`assets/css/superadmin_dashboard.css`](../assets/css/superadmin_dashboard.css), [`assets/css/superadmin_layout.css`](../assets/css/superadmin_layout.css), and [`assets/css/superadmin_curriculum_management.css`](../assets/css/superadmin_curriculum_management.css): shared and curriculum-specific presentation styles.
- [`assets/templates/curriculum_import_template.csv`](../assets/templates/curriculum_import_template.csv): fifteen-column identity import contract.
- [`assets/database/curriculum/BSIT_CURRICULUM_2025_2026.csv`](../assets/database/curriculum/BSIT_CURRICULUM_2025_2026.csv): derived BSIT import candidate, not the requested DOCX.
- [`assets/database/curriculum/BSIT_CURRICULUM_VALIDATION_REPORT.md`](../assets/database/curriculum/BSIT_CURRICULUM_VALIDATION_REPORT.md): prior validation report for `Updated(1).docx`.

### Migrations and schema

- [`019_academic_curriculum_prerequisite_foundation.sql`](../assets/database/migrations/019_academic_curriculum_prerequisite_foundation.sql): creates curriculum, mapping, prerequisite, student academic profile/records, and academic proof foundations.
- [`020_prerequisite_verification_status.sql`](../assets/database/migrations/020_prerequisite_verification_status.sql): adds verification state, verifier, timestamp, and source reference to curriculum mappings.
- [`021_curriculum_subject_identity_variants.sql`](../assets/database/migrations/021_curriculum_subject_identity_variants.sql): adds curriculum-specific identity definitions and curriculum subject links to petition groups/petitions.
- [`022_bsit_curriculum_version_capacity.sql`](../assets/database/migrations/022_bsit_curriculum_version_capacity.sql): widens `curriculums.curriculum_version` from 50 to 100 characters.
- [`current_schema.sql`](../assets/database/schema/current_schema.sql): inspected schema snapshot. It includes the post-019–022 tables/columns described below.

### Tables and compatibility

| Table | Relevant role | Compatibility finding |
|---|---|---|
| `programs` | Program identity | `program_code` is unique; importer can select active BSIT by code, but must reject missing or ambiguous configuration. |
| `subjects` | Global subject catalog | `subject_code` is globally unique and `units` is required/positive; do not overwrite by code alone. |
| `subject_programs` | Program-to-subject association | Existing CSV commit uses `INSERT IGNORE`; preserve this relationship for accepted mappings. |
| `curriculums` | Version container | Unique `(program_id, curriculum_name, effective_academic_year)`; version is not part of the unique key. |
| `curriculum_subjects` | Version-specific placement | Stores year, semester (`1st`, `2nd`, `Summer`, `Midyear`), required/elective class, and verification state; unique `(curriculum_id, subject_id)`. |
| `curriculum_subject_definitions` | Version-specific code/title/units/hours | Preserves identity variants and has unique code per curriculum; does not store co-requisites or special requirements. |
| `subject_prerequisites` | Prerequisite edges | Curriculum-scoped foreign keys and self-edge check; only `required` type. No explicit same-curriculum foreign-key constraint on both mapping IDs beyond application validation. |
| `student_academic_profiles` | Student curriculum assignment | One profile per student; references a curriculum and petition target year/semester. New curriculum rows can be assigned without rewriting student history. |
| `student_subject_records` | Student academic records | References `curriculum_subject_id` and has status/source/verification fields; existing records are protected by `ON DELETE RESTRICT`. |
| `petition_groups`, `petitions` | Downstream petition identity | Both have nullable `curriculum_subject_id`; existing subject/semester foreign-key paths remain, so importer must not change petition rows. |
| `audit_logs` | Audit events | Stores actor, action, entity, details, IP, timestamp. It can record confirmation but is not a complete import manifest. |

**Schema conclusion:** normal subject rows, placements, direct prerequisites, verification states, and version isolation are supported. Additional migration(s) are recommended—not strictly required for a first controlled prototype—to store import batch metadata, source hash, special requirements, co-requisites, prerequisite condition groups, and source evidence.

## 4. Official DOCX structure analysis

### Availability and evidence status

The requested file `BSIT-Curriculum-Revision-SY-2025-2026-Updated(2).docx` was not present in the project or the inspected local search locations. Consequently, this audit cannot honestly confirm its actual XML structure, table count, merged-cell layout, heading hierarchy, column order, page breaks, or note placement.

The repository does contain [`BSIT_CURRICULUM_VALIDATION_REPORT.md`](../assets/database/curriculum/BSIT_CURRICULUM_VALIDATION_REPORT.md), which identifies a different source, `Updated(1).docx`, and reports the following derived checks:

| Year/term | Subjects | Units |
|---|---:|---:|
| Year 1, 1st | 9 | 26 |
| Year 1, 2nd | 8 | 23 |
| Year 2, 1st | 8 | 23 |
| Year 2, 2nd | 8 | 23 |
| Year 3, 1st | 7 | 21 |
| Year 3, 2nd | 7 | 21 |
| Year 3, Summer | 2 | 6 |
| Year 4, 1st | 2 | 6 |
| Year 4, 2nd | 1 | 6 |
| **Total** | **52** | **155** |

The derived CSV has 52 data rows and reports 52 unique course codes. It preserves blank requisite cells as `UNVERIFIED`, records 26 rows with listed subject codes and 29 individual relationships, and treats CACR for `IT 303A` and Fourth Year Standing for `IT 426` as text/source conditions rather than prerequisite edges. It also notes that elective option lists, TOPCIT/DICT examination notes, headings, totals, and student information fields were not treated as regular subjects.

These findings are **confirmed for the repository’s derived artifact and prior report only**, not for `Updated(2).docx`. Before implementation, obtain the named DOCX and perform an independent XML/table audit. The extraction adapter should specifically verify:

- document metadata/title, program, campus/college, revision/version, effective academic year, and policy citations;
- heading and row transitions for year level and semester, including Summer/third-term labels;
- column headers and whether lecture/laboratory values are separate columns or combined strings;
- merged cells and repeated headers across page/table breaks;
- subject rows versus elective option lists, totals, notes, exam references, and student-information fields;
- requisite wording, including whether a cell means prerequisite, co-requisite, alternative choice, combined AND/OR condition, CACR, standing, or an unresolved policy note;
- the 52-subject and 155-unit totals directly from the source, if those totals are actually present in `Updated(2).docx`.

## 5. Recommended parsing architecture

### Approach comparison

| Approach | Advantages | Limitations | Assessment |
|---|---|---|---|
| PHPWord | High-level WordprocessingML model; easier paragraph/table traversal and future document variants. | Not present in the repository; would require dependency installation; merged-cell and malformed-document behavior still needs testing; adds a package surface for a focused parser. | Viable if dependency policy permits, but not the simplest current deployment path. |
| `ZipArchive` + `DOMDocument`/`XMLReader` | DOCX is a ZIP package; works locally with PHP core extensions; direct access to `word/document.xml`, relationships, styles, and numbering; no external service or API key. | Requires careful WordprocessingML handling, namespace/XPath code, merged-cell interpretation, and bounded ZIP/XML defenses. | **Recommended** for this project, with a narrow adapter and robust tests. |
| Existing installed libraries | `TCPDF` and `PHPMailer` are present under `vendor`, but neither parses DOCX. No Composer manifest was found. | No confirmed reusable DOCX parser is installed. | No suitable existing library identified. |

The recommended design is a two-layer parser:

1. **Package validation layer:** verify upload metadata and size, open the ZIP, reject path traversal and suspicious entry counts/sizes, require `word/document.xml`, cap decompressed XML/text size, and parse only expected WordprocessingML parts.
2. **BSIT extraction adapter:** normalize paragraphs/cell text while retaining table coordinates, vertical/horizontal merge information, style/heading context, source table/row/cell references, and raw requisite text. Convert only high-confidence subject rows into a neutral `ExtractedCurriculumRecord`; emit warnings/flags for every ambiguous row.

The neutral model should include program/version/year, year level, semester, code, title, lecture/laboratory hours, units, classification, raw requisite text, resolved ordinary prerequisite codes, co-requisite candidates, special requirements, notes, source evidence, and validation flags. It should remain in memory or a short-lived, user-bound staging token during preview. No curriculum, subject, prerequisite, student, petition, or audit row should be written until confirmation.

Subject-code resolution should be a separate pass after all rows are collected. Normalize only formatting that is demonstrably cosmetic, preserve the source code, resolve within the proposed curriculum first, and display exact-match/normalized-match/conflict/unresolved outcomes. A normalized match must never silently replace a conflicting existing identity.

## 6. Database compatibility assessment

### Can the current schema support the first import?

**Yes, with controlled limitations and migrations 019–022 available.** A standard BSIT import can create one new curriculum, map 52 curriculum subjects, store curriculum-specific details, attach ordinary prerequisite edges, and mark unresolved requisites as unverified. The existing transaction pattern provides rollback for the database writes.

### What can be reused

- `curriculums` provides program/version/effective-year isolation.
- `curriculum_subjects` provides year/semester/classification placement and verification status.
- `curriculum_subject_definitions` preserves titles, units, lecture hours, laboratory hours, and source reference without rewriting global subject rows.
- `subject_prerequisites` provides direct, curriculum-scoped required edges.
- `audit_logs` records an import confirmation event.
- Existing student profiles and student subject records reference curriculum rows and are protected from accidental deletion by foreign keys.

### Conflicts and required policy decisions

- Do not overwrite `subjects.subject_name` or `subjects.units` based only on subject code. If an existing code differs, show a conflict and require Super Admin resolution; prefer a curriculum-specific definition when the mapping is safe.
- Do not reuse an existing curriculum solely by program/name/year when the source version or source hash differs. The current unique key does not fully identify a source document.
- Co-requisites and special requirements cannot be represented faithfully in `subject_prerequisites`. Store them as review-only data initially or introduce explicit tables/columns before enforcing them.
- Current student petition eligibility only considers first/second-semester year 1–3 subjects. Importing Summer and fourth-year rows is safe as curriculum data but does not make them petitionable.
- A prerequisite edge does not encode AND/OR semantics or whether “requisite” means prerequisite versus co-requisite. Preserve ambiguity and do not create speculative edges.
- The existing commit may update existing curriculum mappings’ prerequisite state and definitions. A new DOCX workflow should default to creating an isolated version and reject/review any attempted overwrite of an existing source.

### Rollback and historical preservation

The existing commit uses a transaction and rolls back on thrown exceptions. That protects a single commit, but it does not provide a user-facing “undo import” or batch-level deletion. For historical preservation, the implementation should create a new inactive curriculum first, import only after confirmation, and retain an import batch manifest. Any later correction should create a new version or a controlled revision, not mutate rows referenced by student records or petitions.

## 7. Reusable functions and components

The following should be reused or adapted rather than duplicated:

- role gate and page shell from [`app/page.php`](../app/page.php) and [`app/auth.php`](../app/auth.php);
- `csrf_field()`, global POST CSRF checking, escaping, flash messages, and redirect helpers from [`app/bootstrap.php`](../app/bootstrap.php);
- `query()`, `db()`, and `audit()` data-access/audit boundaries;
- program and curriculum lookup functions;
- curriculum identity resolution through `academic_identity_sql()`;
- CSV row validation concepts and the two-pass mapping/prerequisite resolution in `import_curriculum_commit()`;
- `has_circular_prerequisite()` after adapting it to validate the complete proposed edge set before commit;
- the existing CSS/layout and import tab in [`superadmin/curriculum_management.php`](../superadmin/curriculum_management.php);
- audit log schema, with an import batch detail payload or new batch table recommended for full traceability.

## 8. Required changes by implementation phase

### Phase 1A — source fixture and parser contract

- Obtain and checksum the exact `Updated(2).docx`.
- Record a human-reviewed structure map: tables, header rows, merge patterns, row classifications, and note locations.
- Define the neutral extracted-record schema and a source-evidence format.
- Add fixture tests for the exact document and malformed/minimal DOCX files.

### Phase 1B — local extraction and validation

- Add a ZIP/XML parser service without external APIs.
- Enforce bounded decompression/XML processing and safe temporary-file cleanup.
- Extract all candidate rows without database writes.
- Validate totals, duplicate codes, numeric ranges, semesters, hours/units, and source completeness.
- Keep CACR, Fourth Year Standing, co-requisites, ambiguous cells, and policy notes as explicit flags.

### Phase 1C — editable preview

- Add DOCX upload to the existing Import tab while preserving CSV.
- Bind a preview to the authenticated Super Admin, source hash, parser version, and expiry.
- Group records by year and semester and make every extracted field editable.
- Show raw source text/evidence and separate errors, warnings, conflicts, unresolved references, and special requirements.
- Revalidate all edited rows server-side on confirmation.

### Phase 1D — safe commit and audit

- Require all blocking errors to be resolved and an explicit confirmation.
- Create a new isolated curriculum by default; reject duplicate source hash/version unless the operator intentionally selects a documented revision path.
- Resolve ordinary prerequisites only within the new curriculum and run cycle/self-reference checks before writes.
- Commit curriculum, mappings, definitions, ordinary edges, verification states, and import manifest in one transaction.
- Record actor, source filename/hash, parser version, counts, warnings, conflicts, and outcome in audit data.

### Phase 1E — hardening and expansion

- Decide whether to add import-batch, special-requirement, co-requisite, and prerequisite-condition tables.
- Add program-specific adapters only after the generic package/neutral model is stable.
- Pilot BSIT in an isolated database or inactive curriculum, then regression-test student profiles, petitions, reports, and historical records.

## 9. Security considerations

- Keep the existing Super Admin role gate and verify authorization again at the POST/commit boundary.
- Retain CSRF tokens for upload, edit, and confirm actions; bind preview state to the user/session and expire it.
- Validate extension, MIME signature, upload error, maximum compressed size, maximum decompressed package size, entry count, compression ratio, and required DOCX parts. Do not trust the browser’s `accept` attribute.
- Use a random temporary filename outside web root, restrictive permissions, and guaranteed cleanup in `finally` paths. Never extract a ZIP directly into a web-served directory.
- Reject ZIP entries with absolute paths, `..` traversal, symlinks, unexpected huge entries, or excessive nesting. Do not needlessly extract all package parts.
- Disable external entity resolution and network access during XML parsing; use secure libxml flags and bounded input. Reject malformed XML with a reviewable error.
- Normalize and bound all text fields; validate decimal values as finite, non-negative values within database precision; reject invalid year/semester/classification values.
- Detect duplicate source hashes and duplicate curriculum identity candidates before commit. Treat changed source documents as separate revisions requiring review.
- Resolve prerequisite codes only against the proposed curriculum; reject unresolved ordinary references, self references, cross-curriculum references, and cycles.
- Never turn CACR, standing, exam, elective-option, or ambiguous text into a normal subject/prerequisite edge without explicit human classification.
- Use a transaction for every commit and rollback on any error. Do not report success until commit succeeds.
- Audit upload/preview/confirmation outcomes without storing sensitive document content unnecessarily. Include actor, IP if permitted by policy, hash, counts, and warnings.
- Avoid logging raw document contents or untrusted exception text. Escape all preview values on output.

## 10. Identified risks and limitations

1. **Missing primary source:** the exact `Updated(2).docx` cannot currently be validated. The prior `Updated(1)` evidence may differ.
2. **WordprocessingML variability:** repeated headers, merged cells, manual line breaks, nested tables, and formatting-only paragraphs can break positional assumptions.
3. **Semantic ambiguity:** “requisite” does not establish prerequisite/co-requisite or AND/OR behavior.
4. **Global subject identity:** the globally unique subject code may collide across programs or curriculum revisions.
5. **Schema expressiveness:** no native special-requirement, co-requisite, condition-group, source-document, or import-batch model exists.
6. **Session preview limitations:** large previews may exceed session storage; previews can become stale or be lost. A bounded server-side staging mechanism may be preferable.
7. **Environment uncertainty:** no `composer.json`/`composer.lock` was found, and the PHP CLI is unavailable in the audit environment. Web-server PHP extension availability remains to be checked on the actual XAMPP runtime.
8. **Downstream scope:** current petition eligibility excludes Summer and fourth-year subjects by design.
9. **No import undo:** transaction rollback covers failures during a commit, not a later operator-requested reversal.

## 11. Testing and acceptance criteria

### Parser and document tests

- The exact supplied DOCX is accepted only after package and XML validation; its extracted program/version/effective year match reviewed metadata.
- The parser produces the reviewed 52-subject/155-unit result only if those totals are confirmed in `Updated(2).docx`; otherwise it reports the actual totals and blocks automatic acceptance.
- Year/semester grouping matches the source, including Summer/third term and fourth year.
- No heading, total, elective option, student field, exam note, or curriculum note is emitted as a regular subject.
- Lecture/laboratory hours, units, titles, and codes preserve source values and reject invalid numeric data.
- CACR and Fourth Year Standing are separate special-requirement flags; no speculative prerequisite edges are generated.
- Blank/combined/ambiguous requisite text is visible for review and is not silently interpreted.
- Malformed DOCX, missing `document.xml`, oversized ZIP, suspicious paths, XML entity payloads, duplicate rows, and invalid values fail safely.

### Preview and security tests

- Upload creates no database rows; preview edits also create no database rows.
- Preview is grouped by year/semester, editable, escaped, user-bound, expiring, and displays source evidence and all blocking/non-blocking flags.
- CSRF, role, file-size/type, stale-preview, duplicate-hash, and unauthorized-confirmation tests pass.
- Existing CSV import remains available and its current contract/regression tests continue to pass.

### Commit and integration tests

- Confirmation is blocked while any blocking error or unresolved ordinary prerequisite remains.
- A successful import creates one isolated curriculum and expected mappings/definitions/edges in one transaction.
- Any failure rolls back all rows from that import, including a newly created curriculum.
- Existing subjects are never overwritten solely by code; conflicts are surfaced.
- Self/circular/cross-curriculum prerequisites are blocked.
- Audit data identifies actor, document hash, parser version, counts, and outcome.
- Existing student academic profiles, student subject records, petitions, petition groups, offerings, and historical curricula remain unchanged.
- A second confirmation of the same source is rejected or produces an explicit, reviewed no-op—not a duplicate or silent overwrite.

## 12. Recommended next implementation step

First, place the exact `BSIT-Curriculum-Revision-SY-2025-2026-Updated(2).docx` in the project’s approved fixture location and independently document its WordprocessingML structure and totals. Then implement only the non-writing extraction/validation service and a CLI or test harness that outputs the neutral records, source evidence, and flags. Compare its result to a human-reviewed checklist before connecting it to the existing Super Admin preview. This resolves the current evidence gap and allows the importer contract to be tested without changing application code or database records.

## Evidence and audit boundary

Confirmed evidence came from the files linked above, the current schema snapshot, the 019–022 migration SQL, the existing application functions/UI, the repository CSV/template, and the prior validation report. The named `Updated(2).docx` was not available for direct inspection. No dependencies were installed, no migrations were executed, no database records were written, and no application source files were modified as part of this audit.
