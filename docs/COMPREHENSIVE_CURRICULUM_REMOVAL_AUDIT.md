# Comprehensive Curriculum Removal Audit

**Audit date:** 2026-12-01  
**Project:** Smart Petitioned Subject Management System EVSU  
**Scope:** Read-only audit of curriculum implementation dependencies and safe future removal.  
**Status:** Audit complete; no implementation or data changes made.

## 1. Executive summary

The system has already moved its *student-facing operational workflow* toward standalone Subject & Prerequisite Management: the student picker and petition submit handler use program-scoped subjects, exact subject identities, prerequisite readiness, target period, verified enrollment, active offering, and server-side revalidation. It does not currently require curriculum activation, admission-cohort mapping, or verified curriculum assignment at the subject picker boundary. This is confirmed in the current source (`app/curriculum_management.php:1042-1105`, `app/petitions.php:6-8,72-90`) and in dated isolated tests in Phase 5.5.

The implementation is not yet curriculum-removable. The current “standalone” workflow still uses `curriculums` and `curriculum_subjects` as its canonical exact subject identity, prerequisite graph namespace, student academic record key, evidence link, and petition/group subject variant key. Accounting reads curriculum definitions for units and lecture/laboratory hours; PAOS resolves subject code, title, and units through the same identity helper. Removing these structures now would break legitimate prerequisites, exact subject disambiguation, pending evidence, petition history, PAOS labels, and formula-based accounting.

**Verdict: NOT READY FOR REMOVAL.** Operational curriculum administration and document import are candidates to retire after a replacement identity model and migration are designed and validated. Shared prerequisite, subject identity, student academic evidence, petition, PAOS, and Accounting records must remain or be refactored with lossless compatibility. The active database could not be queried in this audit (MySQL connection error 2002); the report therefore distinguishes current source/schema files from dated production observations and does not assert current active row counts, constraints, or applied migration state.

No application, SQL, data, existing documentation, PAOS, Accounting, approval workflow, or upload-progress code was changed. Only this new report was created in the project, followed by its identical requested Obsidian copy.

## 2. Audit scope, environment, and limitations

### Environment and Git

- Project path verified: `/opt/lampp/htdocs/SMART-PETITION-BACKUP`.
- Obsidian vault and development directory verified: `/home/kean/Documents/EVSU_Knowledge/` and `/home/kean/Documents/EVSU_Knowledge/04 - Development/`.
- Project `docs/` exists. Inventory found **84 top-level Markdown documents**; recursive Obsidian inventory found **36 Markdown documents**.
- Relevant report review covered **30 unique relevant Markdown reports/notes** across project and vault (some are identical copies); the project and vault inventories were both checked. Twenty-one same-named project/development reports were compared by SHA-256; all 21 were identical at audit time. The other documents are not duplicated in both locations or have different paths.
- Branch: `backup-before-format-20261128`; HEAD `2f54e451cd2bbfed01a693e70feab05905312936` (`Backup latest system before Windows format`). The only visible history is this snapshot and `51019ee` (`Checkpoint before risky system changes`). There is no identifiable pre-curriculum commit or granular curriculum history in the available Git log; the earliest evidence is a checkpoint snapshot, not a clean baseline.
- Working tree was already heavily dirty at audit start: **75 modified/staged entries and 118 untracked entries (193 total)**. The existing changes span application, tests, migrations, reports, and UI. They were treated as user work and not reverted, staged, or altered. The new audit report is the only project deliverable created for this task.

### Database availability and evidence grading

The configured database name was read from application configuration as `evsu_petition_system` (no credentials were displayed). The application PDO probe failed with MariaDB/MySQL connection error **2002**. No database service was started. Consequently this audit could not verify live `DATABASE()`, server version, `schema_versions`, tables/columns/indexes/FKs/views/triggers, row counts, duplicates, or orphan records. No writes, migrations, or SQL mutations were attempted.

The repository's `MIGRATION_HISTORY.md` reports versions 19–24 applied, 25–27 pending authorization; it does not list 028. The source tree contains migration 028 and the canonical schema appears to include it. A dated Phase 5.5 report records a read-only production check at schema 24 on 2026-12-01, while later working-tree files add 028 and other changes. These are documentary observations, **not a substitute for live database verification**. Migration filename presence and a schema dump do not prove deployment.

The report distinguishes (a) directly inspected source and migration definitions, (b) prior dated test/live observations quoted as historical, and (c) unavailable current live state. Existing historical test claims are not represented as tests rerun during this audit.

## 3. Obsidian inventory and documentation findings

The vault was inventoried recursively before source conclusions. Its relevant architecture and workflow notes include `System Architecture.md`, `Roles and Permissions.md`, `Schema and Relationships.md`, `Curriculum and Prerequisite Validation.md`, `Petition Approval.md`, `Accounting and Payment.md`, and `PAOS Generation.md`. Relevant development history includes Phase 2 academic foundation; Phase 3 curriculum/prerequisite management; Phase 4 registration/settings and import; Phase 5 academic foundation, migration, identity, curriculum, eligibility, prerequisite simplification, evidence, and integration reports; standalone prerequisite management; direct prerequisite assignment; searchable selection; adaptive petition implementation/completion; and PAOS/Accounting reports.

### Documentation reconciliation

- Earlier Phase 5.2 documents describe migrations 020/021 as unapplied at schema 19. Later Phase 5.5 describes a disposable schema-24 test and a read-only production schema-24 observation. This is chronological evolution rather than proof of current production state.
- Phase 5.4 correctly found that curriculum-wide activation/applicability could block an unrelated subject; its proposed safe boundary retained applicability and per-subject safeguards. Later standalone reports document relaxing student prerequisites for curriculum activation/cohort/assignment, while continuing to use curriculum subject IDs internally.
- Phase 5.5 reports 71 assertions across three isolated suites and a synthetic authenticated browser workflow on disposable schema 24. It records 52 BSIT subject identities still requiring authorized review, all 52 prerequisite definitions unverified, no verified prerequisite edges, unresolved notes/policies, and no production activation. Those facts are dated historical evidence, not a present live query.
- The standalone prerequisite report explicitly states curriculum subject rows remain internal exact identity anchors. The direct assignment report likewise says it edits existing exact identities and does not create replacement identity anchors or infer cross-version equivalence.
- The adaptive petition reports state PAOS, Accounting, approvals, and upload behavior were outside those application changes. The current source confirms PAOS and Accounting continue consuming shared subject identity data.
- Same-named reports in `docs/` and `04 - Development/` were SHA-256 compared: **21/21 matched**. This establishes copy integrity only, not truth or deployment.
- Obsidian backlinks are included at the end of this report.

## 4. Chronological implementation history

The Git repository does not preserve per-phase source commits. The chronology below is reconstructed from dated phase reports, migration files, and present source. Exact phase file references are included; reported test results are historical.

| Phase | Objective and additions | Database changes / dependencies | Current assessment |
|---|---|---|---|
| Phase 2 | Introduce normalized academic curriculum, subject mappings, prerequisite edges, student records, evidence and verification foundation. See `docs/PHASE_2_ACADEMIC_DATABASE_FOUNDATION.md`; migration 019. | Creates `curriculums`, `curriculum_subjects`, `subject_prerequisites`, `student_academic_profiles`, `student_subject_records`, `academic_proofs`, `academic_proof_records`, `academic_proof_verifications`. | Curriculum metadata is potentially retireable; exact identity, prerequisites, student records and proofs remain operational and need replacement before schema removal. |
| Phase 2.1 / Phase 3 | Parser/import and admin tools for curriculum setup and prerequisite configuration. See `PHASE_2_1_AUTOMATIC_PDF_CURRICULUM_PARSER.md`, `PHASE_3_AUTOMATIC_CURRICULUM_DATABASE_INTEGRATION.md`, `PHASE_3_CURRICULUM_PREREQUISITE_MANAGEMENT.md`. | Curriculum document parsing, import/review, subject mapping, graph editing. | Document import and broad curriculum setup are candidates for operational retirement; prerequisite editing is retained but should be identity-model refactored. |
| Phase 4 | Registration and academic settings; curriculum assignment/cohort and student target selection; activation/readiness. See `PHASE_4_STUDENT_REGISTRATION_ACADEMIC_SETTINGS.md`. | No curriculum migration beyond foundation in phase description; later 024 adds cohort/standing fields. | Student target year/term are operational; curriculum assignment/cohort should not gate ordinary prerequisite eligibility in current workflow. Cohort/standing records need policy disposition and preservation. |
| Phase 5.1–5.2 | Integrate academic records into petition eligibility; resolve compatibility and identity collisions, add subject-specific definitions and exact petition/group identity references. See `PHASE_5_1_ACADEMIC_FOUNDATION_COMPLETION.md`, `PHASE_5_1_ACADEMIC_INTEGRATION_AUDIT.md`, `PHASE_5_2_*`. | 020 explicit prereq state; 021 `curriculum_subject_definitions` and nullable `curriculum_subject_id` on petitions/groups; 022 version capacity. | Foundational review state and exact identity are important; current names/schema couple those responsibilities to curricula and require refactor. |
| Phase 5.3 | Import/review curriculum documents and validate BSIT mapping/activation. See `PHASE_5_3_1_CURRICULUM_FUNCTIONAL_VALIDATION.md`, `PHASE_5_3_BSIT_CURRICULUM_ACTIVATION_READINESS.md`. | 023 adds document provenance, requirement and academic-note data; 024 adds cohort/assignment/fourth-year-standing structures. | Import pipeline and cohort activation are not necessary prerequisites for petitioning but data/policy cannot be erased without analysis. Prior reports list production readiness blockers. |
| Phase 5.4 | Audit overbroad curriculum-wide gate, then implement subject-level prerequisite eligibility and evidence workflow. See `PHASE_5_4_PREREQUISITE_SIMPLIFICATION_AUDIT.md`, `PHASE_5_4_2_SUBJECT_LEVEL_PREREQUISITE_ELIGIBILITY.md`, `PHASE_5_4_3_SIMPLIFIED_PREREQUISITE_MANAGEMENT.md`. | Uses 019–024 data; no removal of underlying curriculum identities. | Standalone operator path does not equal a curriculum-independent data model. Preserve fail-closed verification, exact IDs, all-prerequisites logic, and server checks. |
| Phase 5.5 | Final isolated integration validation of admin editing, evidence verification, and petition submission. See `PHASE_5_5_FINAL_PREREQUISITE_INTEGRATION_REPORT.md`. | Disposable schema 24, not a production migration. | Historical report: 28 + 14 + 29 = 71 assertions and synthetic browser checks passed; production was documented as not ready. Not rerun here. |
| Adaptive / standalone / direct assignment | Searchable program subject list, adaptive form, prerequisite-focused UI, direct relationship editor, student proof upload/progress. See corresponding implementation/completion reports and `STUDENT_PROOF_UPLOAD_PROGRESS_IMPLEMENTATION_REPORT.md`. | Uses current prerequisite/identity and evidence tables; upload progress is frontend/runtime behavior. | Preserve latest adaptive flow and real-time upload progress. New curriculum-independent identity design must retain exact identity and review states. |
| Current working-tree changes | A later student petition integration report describes filtering diagnostics to relevant targets and enforcing note applicability via migration 028. | Migration 028 adds note scope and curriculum-subject association. | Prepared, not live-verified; current tree is dirty. Do not treat it as deployed or remove it during this audit. |

The earliest identifiable curriculum-related work is Phase 2/migration 019, but the Git history cannot establish a pre-curriculum code baseline or precisely attribute files to commits. Reports contain file inventories for each phase and remain the best available historical evidence.

## 5. Current architecture and dependency boundaries

```mermaid
flowchart LR
  P[Program] --> S[Global subjects + subject_programs]
  C[Curriculums] --> CS[Curriculum subject identities]
  S --> CS
  CS --> PR[Prerequisite edges + review status]
  CS --> AR[Student subject records]
  AP[Academic proofs] --> AR
  CS --> PE[Petitions / petition groups]
  PE --> PAOS[PAOS snapshots and documents]
  CS --> DEF[Subject code/title/units/hours/classification]
  DEF --> ACC[Accounting assessment]
  PE --> ACC
  PE --> WF[Payments and approval workflow]
  P --> SP[Program-subject associations]
```

Current core path:

1. Student profile is resolved from `students` and `student_academic_profiles`; target year/term is required (`app/curriculum_management.php:767-776`).
2. Candidate subjects join curriculum subject identity, program association, active offering, active semester, enrolled student term and petition window (`app/curriculum_management.php:1050-1090`). Curriculum activation and cohort assignment are deliberately not checked by this current list implementation.
3. `student_curriculum_subject_eligibility()` checks exact program identity, identity review/ambiguity, unresolved scoped notes, explicit prerequisite definition state, graph structure/cycles, exact prerequisite completion, applicable verified CACR/standing requirements (`app/curriculum_management.php:898-1009`).
4. `save_petition()` runs inside a transaction and refetches eligible candidates; it matches subject+term and exact identity when supplied, checks duplicate/closed group state, then inserts group, petition, membership and optional document (`app/petitions.php:21-129`).
5. Academic proof submission is pending until authorized review; subject evidence is tied to exact curriculum subject identity (`app/academic_evidence.php:80-132`).
6. PAOS uses `academic_identity_sql()` to resolve group subject code/title/units (`app/paos.php:127-155`). Accounting requires exact subject identity and verified units/hours/classification, then stores immutable assessment inputs and computed totals (`app/group_accounting.php:31-43,100-125,186-224`).

### Legitimate safeguards versus obsolete setup coupling

Keep: program scoping; exact identity; explicit `UNVERIFIED` / `VERIFIED_NO_PREREQUISITES` / `VERIFIED_WITH_PREREQUISITES`; source/reviewer attribution; cycle/self/cross-program controls; completion must be verified and passed; pending/rejected/failed/INC cannot satisfy; applicable subject-specific requirements; server-side petition recheck; offering/window/enrollment/duplicate checks; evidence ownership, private upload, audit log; historical snapshot integrity.

Candidate to retire after replacement: curriculum create/import/version/activation user journey, document upload parser and import provenance operations, broad curriculum-wide review gate for ordinary petition release, cohort assignment as a student prerequisite where current standalone workflow no longer uses it. The historical data and unresolved policy records still need preservation and explicit archival/migration decisions.

## 6. Affected-file inventory and source dependency matrix

This is a dependency-focused inventory of affected files, not a claim that every file should be deleted. “Operational” identifies runtime code; “historical” identifies reports/fixtures. Line references are to this audited tree and may change with later work.

| File(s) | Responsibility / dependency evidence | Status and disposition | Risk / replacement |
|---|---|---|---|
| `app/curriculum_management.php:611-713,716-776,898-1105` | Schema readiness, curriculum/profile identity, eligibility, completion, target review, subject list; principal coupled service. | Operational; **REFACTOR**. | Re-home reviewed identity, prerequisites, applicability and requirements into independent services/tables. Preserve eligibility semantics and server checks. |
| `app/petitions.php:3-8,21-129,130-143` | Loads curriculum service; calls eligible offerings; transactional server recheck; stores exact identity via nullable curriculum ID. | Operational/shared; **REFACTOR**. | Replace identity FK only after backfill mapping and dual-read/write compatibility; retain workflow/group semantics. |
| `app/config.php:78-117` | `academic_schema_capabilities()` and `academic_identity_sql()` discover curriculum definition tables/IDs and fallback global catalog. | Operational/shared; **REFACTOR**. | Introduce stable program-subject identity resolver with legacy fallback. |
| `app/academic_evidence.php:11-78,80-132` | Maps subject identity to program; evidence selection/link to curriculum subject; creates pending proof/record. | Operational/shared; **REFACTOR**. | Preserve ownership, pending status, linkage, verifier controls, and proof history. |
| `app/apply_petition.php`; `student/student_apply.php` | Adaptive form, picker and submit dispatch; picker uses shared service. | Operational; **RETAIN + REFACTOR**. | Preserve classifications/reasons/evidence and real-time upload progress; route through replacement service. |
| `student/student_settings.php`, `student/student_dashboard.php` | Target petition period and student profile presentation; curriculum previews were removed by newer changes. | Operational; **RETAIN**, remove only stale curriculum-specific presentation if found. | Target-year/semester cannot be lost. |
| `employee/academic_verification.php`, `app/academic_verification.php` | Academic reviewer workflows for proof, cohort, assignment, standing, subject review. | Operational/mixed; **REFACTOR/BLOCKED**. | Keep authorized evidence and subject review; retire cohort/assignment forms only after policy decision and data archive. |
| `superadmin/subject_prerequisite_management.php` | Standalone prerequisite-focused interface; exact existing curriculum subject anchors. | Operational; **RETAIN + REFACTOR**. | Migrate editor to program-subject identity. Preserve direct multi-prerequisite and explicit no-prerequisite review. |
| `superadmin/curriculum_management.php` | Legacy curriculum CRUD/activation/import/subject mapping routes. | Operational but candidate; **REMOVE UI/ROUTE after replacement**. | Hidden navigation is insufficient; direct routes/actions must be disabled only after dependencies/data are migrated. |
| `app/curriculum_document_import_service.php`, parser/preview services and `app/curriculum_document_*` | DOCX/PDF parsing, import provenance, curriculum activation blockers. | Operational; **REMOVE/ARCHIVE after source review**. | May contain source provenance used to audit academic decisions; archive files, hashes, mapping and decision history before operational retirement. |
| `app/group_accounting.php:31-43,100-125,186-224`; `app/accounting_assessment_view.php` | Reads identity definition units, lecture/lab hours and curriculum subject classification; formula calculation. | Operational and protected; **REFACTOR dependency only**. | Must have a verified replacement source first. Do not change formula, rates, weeks, multipliers, mixed LEC/LAB rule, assessments, payments or approvals. |
| `app/paos.php:127-155,158-200`; `app/paos_pdf.php`; PAOS controllers/documents | PAOS subject identity labels/units and financial snapshot/document history. | Operational and protected; **REFACTOR dependency only**. | Replacement subject identity must be resolvable for old and new groups; preserve control numbers, PDFs, revisions, snapshots and signatures. No PAOS code changes in this audit. |
| `assets/database/migrations/019`–`028`, `assets/database/current_schema.sql`, `assets/database/documentation/MIGRATION_HISTORY.md` | Define current/pending normalized and shared structures. | Schema artifacts; **RETAIN / future migration plan**. | Do not drop; migration ledger and live schema need reconciliation before any DDL. |
| `tests/test_student_curriculum_eligibility.php`, `tests/test_phase543_prerequisite_admin.php`, `tests/test_phase5411_prerequisite_evidence.php`; adaptive, PAOS, accounting and payment suites | Regression coverage; some fixtures directly depend on curriculum IDs/schema 24. | Tests; **REFACTOR FIXTURES + RETAIN ASSERTIONS**. | Do not delete assertions with legacy schema. Add migrated and compatibility fixtures. |
| `docs/*` curriculum/prerequisite/PAOS/accounting reports and Obsidian equivalents | Historical design, decisions, validation and source provenance. | Historical; **ARCHIVE/RETAIN**. | Keep reports; annotate superseded state in later documentation rather than deleting history. |
| `assets/js/*` upload/adaptive scripts, styles and templates | Search, selection, asynchronous upload progress and adaptive steps. | Operational; **RETAIN**. | Preserve upload progress feature and its UI feedback. Do not couple frontend filtering to authorization. |

Additional source surfaces found by repository-wide search include student registration, subject/offerings management, student petition history, department petition views, faculty/group workflows, reviewer tools, accounting views, PAOS generation/download routes, and their fixtures. These surfaces use `academic_identity_sql()` or curriculum IDs indirectly. Full route removal must include direct URL and POST/AJAX handler audit, not just sidebar/navigation changes.

The repository-wide PHP dependency search identified **26 affected runtime PHP files** across `app/`, `student/`, `superadmin/`, `employee/`, `accounting/`, and top-level PAOS endpoints. The paths are the 26 listed by the same identifier search (including the files grouped above); 17 primary database tables are analyzed below, in addition to shared columns, constraints, indexes, and dependent catalog/offering/workflow tables.

## 7. Database and migration audit

### Structures and disposition

| Structures (source-defined) | Purpose and dependencies | Disposition |
|---|---|---|
| `curriculums`, `curriculum_applicable_cohorts` | Version/effective year, active state, cohort applicability. `student_academic_profiles.curriculum_id` and FKs reference curriculum. | **ARCHIVE/BLOCKED**. Operational activation/cohort gate can be retired only by approved policy; retain historical assignment/cohort facts. |
| `curriculum_subjects` | Mapping from global subject to curriculum with year/term/classification; exact ID referenced throughout runtime. | **BLOCKED, not removable now**. Replace with stable `program_subjects`/identity table, backfill losslessly, retain legacy map. |
| `curriculum_subject_definitions` | Per-identity code/title/units/hours variant. Used by identity helper, PAOS and Accounting. | **REFACTOR/BLOCKED**. Essential attributes must transfer to replacement verified subject identity. |
| `subject_prerequisites` | Exact target/prerequisite edges scoped to curriculum identity; source of standalone prerequisite editor and eligibility. | **RETAIN semantics; REFACTOR keys**. Preserve verified state, source, reviewer, timestamps and history. |
| `student_academic_profiles` | Target period plus curriculum assignment/cohort/standing fields. | **REFACTOR**. Keep target period and any policy-authorized standing/evidence; retire unnecessary curriculum assignment only after archived values and approved policy. |
| `student_subject_records` | Exact subject completion, grade, verification status/source and verifier; prerequisite eligibility reads this. | **RETAIN and REKEY** to durable program-subject identity. Never synthesize passes or verification. |
| `academic_proofs`, `academic_proof_records`, `academic_proof_verifications` | Private proof, evidence purpose, links, OCR/manual decisions. Evidence/petition uses these. | **RETAIN**. Preserve file integrity/hash, state, reviewer and historical links. |
| `curriculum_document_imports`, import rows/provenance; `curriculum_subject_requirements`, `curriculum_academic_notes`, `curriculum_academic_note_subjects` (028) | Import/source trail, extracted rules and notes, scope decisions. | Import pipeline can be retired; source/policy records should be **ARCHIVED/BLOCKED** until applicable requirement decisions are mapped. |
| `petitions.curriculum_subject_id`, `petition_groups.curriculum_subject_id` | Nullable FKs added in 021; exact identity for petition, grouping, duplicate checks, labels and finance. | **REFACTOR/BLOCKED**. Preserve historical rows and map each to stable new identity; legacy NULL groups remain supported. |
| `group_assessments` formula fields (`curriculum_units`, `number_of_weeks`, `subject_type`, `subject_multiplier`, `unrounded_total`) | Migration 026 records formula inputs and immutable financial calculation provenance. | **RETAIN**; column name may remain for historical schema compatibility. Never recalculate old assessments from new catalog data. |
| PAOS document/version/revision, approval, payments, enrollment, offerings | Shared operational workflow and financial history. | **RETAIN**; do not alter in curriculum removal. |

### Migration range 019 onward

| Migration | Source-defined change | Audit disposition / deployment evidence |
|---|---|---|
| 019 | Curriculum, identity mapping, prerequisite graph, profile, student record, proof and verification tables. | Mixed/shared foundation; live status unavailable. |
| 020 | Explicit prerequisite definition status and reviewer/source fields. | Essential integrity semantics; keep and rekey. |
| 021 | Subject variant definition table and nullable exact identity FKs on petition/group. | Demonstrates critical shared dependency; keep history, refactor safely. |
| 022 | Curriculum version capacity. | Curriculum metadata only; candidate retire after archive. |
| 023 | Document review fields, import provenance, extracted requirements/notes. | Import-specific parts retireable; policy/source provenance may be relied on. |
| 024 | Admission cohort, assignment verification, fourth-year standing/evidence; semester and proof purpose extensions. | Mixed. Standing/evidence and proof purpose are shared academic controls; cohort/assignment scope requires approved policy. |
| 025 | PAOS document revision/approval stage changes. | PAOS-specific and pending in documented ledger; outside curriculum-removal scope. |
| 026 | Accounting formula snapshot fields and constraints using curriculum-derived values. | Accounting-specific; documented pending, tested in disposable DB. Preserve. |
| 027 | Nullable declared grade for non-failed petition reasons. | Petition workflow; documented pending authorization, separate dependency. Preserve and reconcile separately. |
| 028 | Academic-note applicability/scope and curriculum-subject mapping. | Present in working tree; not listed in MIGRATION_HISTORY and live status unknown. Do not apply/remove as part of audit. |

Migration history and canonical schema are not authoritative evidence of active schema without a live query. Static migration inspection found strict `ON DELETE RESTRICT` constraints around many academic and identity objects; removal would require dependency-ordered migration and retained archival mappings, not casual table drops. Actual row counts, FK metadata and orphan status are **unknown** until read-only DB access is restored.

## 8. Feature disposition matrix

| Feature | Classification | Basis |
|---|---|---|
| Curriculum create/edit/version/activate UI and direct routes | **REMOVE** after migration and route coverage | Not required by current student eligibility service; standalone interface is current operational path. Existing cohort/standing policy records remain archived. |
| DOCX/PDF curriculum parser and import UI | **REMOVE operationally / ARCHIVE provenance** | Optional setup workflow, not needed for direct prerequisite editing; extracted data is not self-verifying. |
| Exact program-scoped subject identity | **RETAIN + REFACTOR** | Needed for reused codes, program isolation, evidence, petition grouping, PAOS and Accounting. |
| Direct prerequisites, explicit no-prerequisite review, unknown state | **RETAIN + REFACTOR** | Needed for eligibility and currently bound to curriculum IDs. |
| Eligibility and completion evaluator | **RETAIN + REFACTOR** | Preserve checks and server-side re-evaluation; replace underlying keys. |
| Student proof upload, authorization, verification and audit | **RETAIN** | Shared academic evidence; pending proof is not a pass. Preserve existing upload progress. |
| CACR / fourth-year-standing handlers and extracted requirements | **BLOCKED** | Source provides subject-specific controls but scope/policy must be institutionally confirmed and transferred. |
| Admission cohort / curriculum assignment | **BLOCKED / ARCHIVE** | No longer a prerequisite in current standalone subject list, but historical records and policy ownership need decision. |
| Petition, groups, documents, approvals, payments | **RETAIN** | Core application and historical records; identity FKs require staged replacement. |
| PAOS and Accounting | **RETAIN unchanged; REFACTOR identity source only** | Must receive verified subject data without depending on removed tables; protect calculations/revisions. |
| Reports, migration history, audit records | **ARCHIVE/RETAIN** | Historical evidence; not operational curriculum setup. |
| Legacy curriculum routes/actions still directly accessible | **REMOVE only after handler audit** | Hiding navigation leaves an access path; enforce authorization/retirement at route and POST/AJAX level. |

## 9. Prerequisite management impact

The independent behavior worth preserving is the graph and review contract, not the current schema naming. Present graph endpoints are `curriculum_subjects` IDs plus `curriculum_id`; eligibility validates same-curriculum graph edges, self-reference and cycles, requires explicit no-prerequisite or with-prerequisites state, and requires every listed prerequisite to have an exact verified passing record. Existing review flows capture source/reviewer attribution and invalidate prerequisite confirmation when edges change (documented in `PHASE_5_4_3` and `PHASE_5_5`).

Direct assignment can become curriculum-independent only after a stable identity is chosen, likely `program_subject_id`, and codes are never auto-merged. Multiple prerequisites are currently conjunctive (AND); OR/co-requisite semantics, grade threshold/equivalency and retake precedence are not settled. A blank source cell does not prove no prerequisites. No unverified requirement may be automatically marked verified. Preserve pending/rejected/unconfigured distinctions and the reviewer allowlist.

Recommended minimal replacement entities: `program_subjects(program_subject_id, program_id, subject_id, subject_code, subject_title, units, lecture_hours, laboratory_hours, classification, review_status, source_reference, reviewed_by, reviewed_at, active)` and `subject_prerequisites(prerequisite_id, target_program_subject_id, prerequisite_program_subject_id, verification_status, source_reference, verified_by, verified_at)`. Keep display/catalog fields separate from a global `subjects` record when codes/titles vary by program. This is a design proposal only and requires duplicate-code/data analysis before schema selection.

## 10. Student workflow impact

Student registration/login can continue to authenticate against user/student identity and `program_id`; audit found no reason to make full curriculum creation or import a registration prerequisite. The current application asks for saved petition target year and term, and requires program association, active offering, enrolled active term, petition window, and verified prerequisite eligibility. These are legitimate and distinct from curriculum setup. The server repeats eligibility in `save_petition()`; preserve that independent boundary.

Student Apply, adaptive classifications and reason-specific evidence must remain. Failed-subject target grade/evidence validation is separate from prerequisite pass verification. Student academic evidence for a prerequisite enters pending status and requires authorized review; do not infer a passed record based on OCR or upload. The current academic evidence path ties the record to exact curriculum subject IDs. `My Petitions`, assessment/payment, and PAOS labels also resolve exact subject identity indirectly. Retain all history while transitioning IDs.

The latest student proof upload progress report is identical between project docs and Obsidian. This audit did not edit that implementation or its assets. Regression must explicitly confirm real-time progress remains visible through the adaptive upload workflow.

## 11. Super Admin workflow impact

The prerequisite-focused interface (`superadmin/subject_prerequisite_management.php`) is the operational starting point for the intended future admin workflow. Preserve program filtering, search, identity-set selection for historical collision cases, direct prerequisite edit, explicit no-prerequisite decision, source reference, review status and audit history. It should eventually manage stable program-subject records and offerings without curriculum activation/import.

`superadmin/curriculum_management.php` and linked services include curriculum CRUD, activation, mapping, imported-document review, cohort and subject controls. A hidden navigation link is not removal: direct URL, POST actions, AJAX endpoints, permissions, CSRF, and generated links must be inventoried. Keep legacy read-only access or archive where necessary until backfill and proof of replacement. Do not weaken academic verifier authorization to make the new UI work.

## 12. PAOS and Accounting impact (critical)

`academic_identity_sql()` in `app/config.php:100-117` uses `curriculum_subject_definitions` when a `curriculum_subject_id` is available and otherwise falls back to `subjects` fields. This helper is used by petition/group queries and `paos_initial_snapshot()` (`app/paos.php:127-155`). Thus removing a curriculum subject identity may silently change the displayed code/title/units for old groups unless historical identity is snapshotted or mapped.

`app/group_accounting.php:31-43,100-125` requires a curriculum identity plus verified `academic_units`, `lecture_hours`, `laboratory_hours`, and classification. The computed total is the approved instructor rate × subject units × number of weeks × multiplier, with lecture 1.15 and laboratory 1.20. Mixed or ambiguous lecture/lab values throw for clarification; no policy should be invented. Formula inputs and results are persisted as assessment snapshots (`:186-224`) and PAOS reads the issued assessment snapshot (`app/paos.php:93-116,158-200`). Published assessment/payment and PAOS records must not be recalculated from a new subject catalog.

Before retiring any identity/definition table, Accounting must have an approved, verified replacement source for units/hours/classification; old records need immutable snapshots or an exact legacy link. PAOS document control numbers, PDF versions, approval signatures, revision provenance, financial snapshots, payments, and sequence of approvals remain untouched. This report recommends **no PAOS/Accounting changes** as part of future removal except separately tested input-source refactoring.

## 13. Academic policy dependencies

| Rule/data | Current implementation evidence | Status / safe treatment |
|---|---|---|
| Prerequisites / explicit none | `curriculum_subjects.prerequisite_verification_status`, `subject_prerequisites`; eligibility lines 909-957. | Keep review state, source and exact subject graph. No automatic inference from blank cells. |
| CACR | Verified special requirement text invokes all required subjects through Year 3/2nd semester (`curriculum_management.php:960-997`). | Preserve only where authorized; scope must be confirmed against source. |
| Fourth Year Standing | Verified standing/proof required when a verified special requirement identifies it (`:998-1005`). | Preserve evidence/reviewer decision; policy and affected subjects must be confirmed. |
| TOPCIT / DICT notes | Import/acad-note provenance and applicability; historical Phase 5.5 says unresolved. | Do not discard. Decide global vs targeted vs informational with academic office; transfer scope to replacement model. |
| Failed/INC/passing/retake | Completion requires verified pass; verified failure/INC do not satisfy unless another verified pass exists (`:1013-1025`). | Preserve. Retake precedence/grade thresholds require institutional policy. |
| Transferee equivalency | Application has transferee classification and reason; no evidence supports automatic course equivalence from matching code. | Preserve classification and reviewed evidence; equivalency requires authorized mapping, never code-only auto-match. |

## 14. Data integrity, security, and historical risks

1. **Identity collision:** repeated codes (reported examples IT 143, IT 323, IT 353, IT 383A) cannot be merged on code alone. Live values are unavailable to verify in this audit.
2. **Orphan/FK loss:** migrations use `ON DELETE RESTRICT` across identities, records, profiles, petitions and evidence. Table deletion may be blocked or, if constraints are removed, strand exact records.
3. **False eligibility:** treating missing/unverified prerequisites as none, or a pending proof as verified/pass, weakens academic validation. Keep fail-closed state transitions and server-side recalculation.
4. **Historical drift:** old petition labels and accounting values can change if identity helper falls back to global subject code/title/units after legacy data removal. Snapshot old identity values or preserve link.
5. **Financial integrity:** never recompute historical published assessments, paid balances or PAOS documents from replacement values.
6. **Scope regression:** removing only curriculum activation may be safe in latest standalone path, but must not remove active program association, enrollment, open window, offering or target period checks.
7. **Endpoint exposure:** removing menus only leaves direct URLs/actions and potential import handlers. Retire via route-level authorization and tests.
8. **Evidence/privacy:** preserve private storage constraints, ownership checks, hashes, reviewer IDs, audit logs, and pending status; do not expose uploads publicly.
9. **Dirty tree:** 193 pre-existing status entries complicate attribution and regression review. Future work must isolate the change and preserve these modifications.
10. **Runtime unavailable:** no current schema/row/FK/duplicate count or application-level live test can be claimed.

## 15. Proposed future architecture

```mermaid
erDiagram
  PROGRAM ||--o{ PROGRAM_SUBJECT : offers
  SUBJECT_CATALOG ||--o{ PROGRAM_SUBJECT : catalog_reference
  PROGRAM_SUBJECT ||--o{ SUBJECT_PREREQUISITE : target
  PROGRAM_SUBJECT ||--o{ SUBJECT_PREREQUISITE : prerequisite
  STUDENT ||--o{ STUDENT_SUBJECT_RECORD : has
  PROGRAM_SUBJECT ||--o{ STUDENT_SUBJECT_RECORD : identifies
  ACADEMIC_PROOF ||--o{ PROOF_RECORD_LINK : supports
  STUDENT_SUBJECT_RECORD ||--o{ PROOF_RECORD_LINK : evidence
  PROGRAM_SUBJECT ||--o{ SUBJECT_OFFERING : scheduled_as
  SUBJECT_OFFERING ||--o{ PETITION_GROUP : petitioned
  PETITION_GROUP ||--o{ PETITION : contains
  PETITION ||--o{ PETITION_DOCUMENT : supported_by
  PETITION_GROUP ||--o{ ASSESSMENT : assessed
  ASSESSMENT ||--o{ PAYMENT : paid
  PETITION_GROUP ||--o{ APPROVAL : reviewed
  PETITION_GROUP ||--o{ PAOS_DOCUMENT : snapshots
```

The future data model should use durable program-scoped identities independent of versioned curriculum setup. Keep global catalog IDs where they accurately identify a stable subject, but allow a reviewed program-specific identity to preserve variant code/title/units. Offerings should reference the stable identity (or a globally stable subject plus program mapping with explicit constraints). Prerequisite edges should reference stable identities and include verification status, evidence/source, reviewer and audit history. Student records/proofs, petition/group history, assessments, approvals and documents retain immutable references or snapshots.

### Current versus target

| Concern | Current | Proposed |
|---|---|---|
| Subject identity | `curriculum_subject_id` with optional curriculum definition override | `program_subject_id` stable across curriculum versions or explicitly versioned identity with preserved legacy aliases |
| Prerequisite relation | Curriculum-scoped graph | Program-subject graph with same-program constraints and explicit review state |
| Eligibility | Subject evaluator + current identity/records | Same evaluator contract against stable IDs; server-side re-evaluation unchanged |
| Import/activation | Curriculum setup and broad review controls | Optional archived import evidence; no activation prerequisite for petition workflow |
| Academic proof | Proof linked to exact curriculum subject record | Proof linked to stable program-subject record; all verification states retained |
| PAOS/Accounting | Identity helper reads curriculum definitions | Verified subject master values plus immutable historical snapshots |

Do not create a second curriculum product under another name. Limit the new model to program subject identity, petition availability, reviewed prerequisite relationships, academic evidence/records, and existing petition operations.

## 16. Dependency replacement and compatibility strategy

1. Restore read-only database access and capture schema, constraints, row counts, duplicate code/title inventory, and reference graph; export and hash backups.
2. Approve the identity policy and subject variant cases with academic owners. Define source precedence for code/title/units/hours/classification and mappings for IT 143/323/353/383A using authoritative evidence.
3. Design a new stable identity table and prerequisite/record keys. Avoid destructive operations; create new nullable FKs and unique constraints after duplicate analysis.
4. Backfill each legacy `curriculum_subject_id` to exactly one new identity using documented reviewed mapping. Unresolved/ambiguous rows remain unmapped and ineligible; never guess or mark verified.
5. Dual-read/dual-write through a compatibility service; retain legacy IDs and read path for historical petitions/PAOS. Test rollback by disabling new writes while retaining old schema.
6. Refactor prerequisite admin, student picker, evidence/reviewer service, petitions and Accounting/PAOS identity lookup in bounded stages. Preserve server checks and previous ID references.
7. Archive curriculum metadata/import files, source hashes, review notes and cohort/standing decisions. Route retirement follows data and API replacement, with explicit authorization checks for old endpoints.
8. Only after independent sign-off and backup verification should a separate authorized phase consider dropping dead columns/tables. DDL cleanup is not part of operational retirement.

## 17. Safe removal roadmap (proposed only)

| Stage | Objective and components | Data protection / tests | Rollback and completion criteria |
|---|---|---|---|
| 0. Baseline | Reconnect DB; inspect live schema, migration ledger, rows, FKs, triggers/views, duplicates, file stores; inspect routes and dirty diff. | Read-only exports; backup checksums; no writes. Test current baseline in isolated clone. | No code change; stop if DB backup or mapping unavailable. |
| 1. Policy + identity design | Academic decisions for multiple prereqs, blank cells, grade/pass/retakes, transferee equivalence, CACR/TOPCIT/DICT/standing, verifier roles. | Preserve unresolved statuses. Test representative duplicate-code and historical variants. | Roll back design documents only; exit criteria: signed rules and mapping criteria. |
| 2. Replacement schema | Add program subject identity and prerequisite linkage, source/review audit; keep legacy schema intact. | Additive migration in clone; row and FK reconciliation; synthetic tests. | Disable new tables/feature flag; no destructive DDL. |
| 3. Backfill + dual compatibility | Map every legacy identity to stable ID, retain unmapped state, dual-read/write, test academic records/evidence/petitions. | Before/after hashes and counts; no auto-verification. | Toggle back to legacy read path; preserve mappings and backup. Completion requires zero unexplained loss and explicit unresolved list. |
| 4. Prerequisite admin + student flow | Move admin editor, student search/picker, adaptive application and evidence decisions to new service. | Regression: program isolation, all/none/unconfigured, cycles, failed/INC/pending, authorized verify, HTTP bypass, upload progress. | Feature flag reverts to old service; no weakening of server gate. |
| 5. PAOS/Accounting input adapter | Read verified subject master fields for new records; preserve snapshots and fallback for historical records. | Compare calculations at cents/precision against known fixtures; LEC 1.15, LAB 1.20, mixed unresolved; PAOS PDFs/signatures/payments immutable. | Revert read adapter; do not recalculate. Completion requires finance and PAOS acceptance. |
| 6. Retire curriculum setup routes | Disable import/create/activate/cohort UI and POST/AJAX routes after replacement passes. Keep historical reports/import artifacts read-only. | Route/auth/CSRF tests, role/navigation tests, active student/petition workflows. | Restore routes in read-only/compat mode; no data deletion. |
| 7. Optional schema cleanup | Separately assess removal of only proven-unused metadata after retention and legal/academic approval. | Fresh verified backup, dependency query, orphan checks, maintenance plan. | Tested restore and forward recovery. Explicit separate authorization required; do not bundle with workflow retirement. |

Every stage is proposed only; this audit does not authorize any implementation, migration, route retirement, activation, or data operation.

## 18. Regression testing plan

The following existing suites must be located, reviewed for curriculum-specific fixtures, and run only against verified disposable databases after implementation. Phase 5.5 historical results are not fresh results from this audit.

- Authentication, registration/OTP, student-program binding, role permissions and soft deletion.
- Searchable subject selection and program isolation, subject identity collisions, target year/term, offering/enrollment/window rules.
- Direct prerequisite add/edit/remove; multiple conjunctive prerequisites; explicit verified-none; unconfigured, invalid, cross-program, self and circular edges.
- Academic evidence upload progress (real-time updates), private storage, MIME/size/hash, ownership, pending/rejected/verified outcomes, reviewer authorization and audit records.
- Failed, incomplete/INC, missing, pending, unverified and verified-pass records; retake behavior per approved policy; CACR, standing, notes and transferee-reviewed equivalency.
- Adaptive existing-student and transferee application; reason-based target grade and required document; no unintended proof/record fabrication.
- Direct authenticated HTTP POST bypass with valid CSRF and tampered subject, program, term, identity, eligibility and forged evidence links; assert no writes on rejection.
- Petition duplicate/group concurrency, close-after-approval, document lifecycle, My Petitions and payment assessment.
- Accounting formula precision, rates, units, weeks, lecture 1.15, laboratory 1.20, ambiguous mixed classification rejection, count allocation and immutable issued assessment/payment history.
- PAOS generation, control number, old/new identity display, revisions, PDFs, snapshots, approval signatures and unchanged workflow sequence.
- Migration upgrade, repeat safety where supported, downgrade/rollback restore rehearsal, FK/orphan reconciliation and historical identity rendering.
- Direct old curriculum route and POST/AJAX access tests after operational retirement.

Never run write-capable tests against `evsu_petition_system`. Use isolated schema clones, synthetic identities, synthetic evidence, and segregated upload directories; assert production database and file hashes remain unchanged.

## 19. Rollback and recovery strategy

Use a verified physical/logical backup and file-store snapshot before any future migration. Keep additive schema, legacy IDs and compatibility reads until acceptance. Rollback should switch application reads/writes back to legacy tables and retain new mapping rows for diagnosis; avoid destructive reverse migrations. For failed backfill, restore the pre-migration snapshot and leave unresolved rows blocked. For application regressions, disable the new identity adapter/feature flag without changing financial snapshots or approval records. DDL cleanup, if ever authorized, must have a separately rehearsed restore plan and a reconciliation report for every identity, proof, petition, group, PAOS document, assessment and payment.

## 20. Remaining blockers and required decisions

- Active MariaDB is unavailable from this audit environment (connection error 2002): no current live schema, table rows, FK graph or duplicate-code verification.
- No replacement stable subject identity schema/backfill has been designed or tested; subject codes cannot safely serve as identity.
- Institutional decisions remain necessary for prerequisite AND/OR/co-requisite semantics, pass/grade equivalency, retake precedence, blank source cells, verifier authorization, transferee equivalency, CACR scope, TOPCIT/DICT applicability and Fourth Year Standing.
- Curriculum import/provenance, academic notes, cohort assignment and verified standing may contain source/policy history that must be retained and mapped.
- Production migration state is not reconciled: repository history, schema dump, untracked migrations and dated reports differ in coverage; live ledger unavailable.
- Accounting's exact verified units/hours/classification source is curriculum-dependent and critical. Replacement input must pass financial regression before curriculum identity removal.
- PAOS historical snapshots/documents and existing petitions/groups reference shared identity fields; no data counts are available.
- Dirty worktree and lack of granular Git history make change attribution difficult; future implementation needs a clean isolated worktree or equivalent without discarding current changes.

## 21. Final readiness verdict

### **NOT READY FOR REMOVAL**

Curriculum management can be retired as an administrative workflow in a staged change, but the curriculum-named data structures currently provide shared identity and verified academic facts required by prerequisites, evidence, petitions, PAOS and Accounting. A curriculum-independent program-subject identity and migration bridge are prerequisites. Live database state and duplicate identities must be inspected, academic policies resolved, and replacement behavior comprehensively tested before any destructive cleanup. Until then preserve all tables, columns, historical records, imported evidence and user changes.

**Audit-only completion:** no code or database change; no migration or curriculum activation; no PAOS, Accounting, approval workflow or upload-progress modification; no test execution against production. Existing reports were left unchanged.

## Obsidian backlinks

- [[System Architecture]]
- [[Roles and Permissions]]
- [[Schema and Relationships]]
- [[Curriculum and Prerequisite Validation]]
- [[Petition Approval]]
- [[Accounting and Payment]]
- [[PAOS Generation]]
- [[PHASE_5_4_PREREQUISITE_SIMPLIFICATION_AUDIT]]
- [[PHASE_5_4_2_SUBJECT_LEVEL_PREREQUISITE_ELIGIBILITY]]
- [[PHASE_5_4_3_SIMPLIFIED_PREREQUISITE_MANAGEMENT]]
- [[PHASE_5_5_FINAL_PREREQUISITE_INTEGRATION_REPORT]]
- [[STANDALONE_PREREQUISITE_MANAGEMENT_IMPLEMENTATION_REPORT]]
- [[DIRECT_SUBJECT_PREREQUISITE_ASSIGNMENT_REPORT]]
- [[SEARCHABLE_SUBJECT_SELECTION_AND_PREREQUISITE_DETECTION]]
- [[ADAPTIVE_PETITION_APPLICATION_IMPLEMENTATION_REPORT]]
- [[STUDENT_PROOF_UPLOAD_PROGRESS_IMPLEMENTATION_REPORT]]
