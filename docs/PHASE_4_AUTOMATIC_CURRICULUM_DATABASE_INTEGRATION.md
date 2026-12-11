# Phase 4 — Automatic Curriculum Database Integration

**Project:** Smart Petitioned Subject Management System EVSU
**Scope:** Reviewed DOCX/PDF curriculum preview persistence, provenance, and inactive curriculum creation
**Migration execution:** None. Migration 023 is a proposal only.

## 1. Implementation summary

Added a dedicated transactional persistence service in [`app/curriculum_document_import_service.php`](../app/curriculum_document_import_service.php). It creates a new inactive curriculum, resolves global subject rows without overwriting their names or units, associates subjects with the selected program, writes version-specific definitions and placements, saves only explicitly confirmed prerequisite edges, and stores unresolved review items and academic requirements with source references.

The service is gated by both schema capability checks and `CURRICULUM_DOCUMENT_IMPORT_ENABLED=1`. The feature flag defaults to disabled. The live schema could not be reached in this environment and no migration or import was run, so production importing remains disabled.

The upload preview remains session-bound and expiring. **Save Preview Corrections** remains a preview-only action. **Confirm and Import Curriculum** opens a separate confirmation modal and submits only after explicit confirmation. A successful commit clears the session preview and redirects to the new curriculum’s Subjects tab. Failures roll back the transaction, retain the preview, and display a clear rollback message.

## 2. Confirmed parser fixes

Using the available fixture `BSIT-Curriculum-Revision-SY-2025-2026-Updated.docx`, the unified parser now reports:

| Check | Result |
|---|---:|
| Extracted subject records | 52 |
| Calculated academic units | 155 |
| Official document total | 155 |
| Academic term groupings | 9 |
| Listed subject-code requisite references | 29 |
| CACR on IT 303A | Detected |
| Fourth Year Standing on IT 426 | Detected |
| Curriculum version | Board Resolution No. 76, series of 2020 |
| Blocking extraction errors | 0 |

The DOCX package-path validation regex was corrected. The parser now reads summary totals split across table cells, gathers Board Resolution and CHED references from table text, preserves TOPCIT and DICT notes, distinguishes ambiguous AND/OR and co-requisite text, deduplicates repeated warnings, and supplies the requisite key expected by the common validator. Blank requisite cells remain unverified until a reviewer explicitly confirms source review.

The DOCX fixture reports Board Resolution No. 64, series of 2018 and No. 76, series of 2020; the parser selects the latter because it appears in the approval statement. Subject title inputs now have a wider fixed table column. Numeric columns use less space, and the table scrolls inside its own wrapper.

## 3. Modified files

- [`app/curriculum_document_parser.php`](../app/curriculum_document_parser.php) — common requisite normalization, ambiguity handling, schema-bound validation, and warning deduplication.
- [`app/curriculum_docx_parser.php`](../app/curriculum_docx_parser.php) — DOCX package path fix, official total extraction, document reference and academic note extraction.
- [`app/curriculum_pdf_parser.php`](../app/curriculum_pdf_parser.php) — Board Resolution/CHED metadata and curriculum note extraction.
- [`app/curriculum_document_import_service.php`](../app/curriculum_document_import_service.php) — schema-gated, transactional importer, provenance and duplicate safeguards, reviewer attribution, and rollback handling.
- [`app/curriculum_management.php`](../app/curriculum_management.php) — activation guard for imported curricula with unresolved subject or academic review.
- [`superadmin/curriculum_management.php`](../superadmin/curriculum_management.php) — editable curriculum metadata, review controls, confirmation modal, feature gating, and post-import redirect.
- [`assets/js/curriculum_document_import.js`](../assets/js/curriculum_document_import.js) — bulk review actions, modal behavior, and import loading state.
- [`assets/css/superadmin_curriculum_management.css`](../assets/css/superadmin_curriculum_management.css) — wider title column, compact numeric columns, review controls, and maroon confirmation modal.
- [`assets/database/migrations/023_curriculum_document_import_provenance.sql`](../assets/database/migrations/023_curriculum_document_import_provenance.sql) — additive persistence proposal; not applied.
- This report.

The requested `docs/PHASE_2_AUTOMATIC_CURRICULUM_DOCX_PARSER.md` was not present in the checkout. The available Phase 1, Phase 2.1, and Phase 3 reports, the parser/UI code, migrations 019–022, and checked-in schema snapshot were inspected.

## 4. Tables and relationships

The importer uses these existing tables:

- `curriculums` — a new, inactive program curriculum identity.
- `subjects` — a global subject row is reused by code, or created if absent. Existing global title, units, and active status are never overwritten.
- `subject_programs` — associates each mapped subject with the selected program.
- `curriculum_subjects` — stores curriculum-specific term placement and review/verification state.
- `curriculum_subject_definitions` — stores official code, title, units, lecture/lab hours, and source reference for this curriculum version.
- `subject_prerequisites` — stores only reviewed, unambiguous, in-curriculum prerequisite edges.
- `audit_logs` — records successful import in the same transaction and a failed attempt after rollback when the database is available.

Migration 023 adds per-record document review state and reviewer attribution, a unique import provenance record with source and curriculum identity SHA-256 fingerprints plus the parser version, a subject-level requirement table for CACR/standing/ambiguous requirements, and a separate curriculum-level notes table for TOPCIT/DICT and other document notes. These additions are necessary because the existing schema cannot safely persist source-document duplicate keys, special requirements, or document review status.

Migration 023 depends on the existing curriculum foundation and migrations 020–022. No SQL migration was executed. The schema capability check also requires a 100-character `curriculum_version` field and the prerequisite verification and curriculum-specific definition capabilities.

## 5. Review and activation behavior

The preview distinguishes extracted subject data from reviewer-verified subject data. Reviewers can bulk confirm eligible extracted subject details and the straightforward subject-code requisite list. Ambiguous logical/co-requisite text stays unresolved unless corrected from the source; it is never converted to a prerequisite edge by extraction. Blank requisite cells have a separate source-review confirmation action.

Subject-level special requirements are stored separately from curriculum-level academic notes. Review state, source evidence, reviewer, and review time are retained. Import may preserve unresolved noncritical requirements, but the resulting curriculum always remains inactive. The existing curriculum activation path now blocks imported curricula until subject data, prerequisite verification, special requirements, and academic notes are all verified.

The importer does not assign curricula to students or modify petition/student records. The CSV importer and petition approval workflows were not changed.

## 6. Transaction and duplicate safeguards

Before and during import, the service checks the current Super Admin identity, selected active program, document program match, source SHA-256, source format, normalized fields, duplicate subject codes, curriculum identity, and existing curriculum identity. Import writes run in a single PDO transaction. Database unique keys on source fingerprint and normalized curriculum identity prevent repeated or concurrent duplicate imports; a conflict rolls back all new curriculum, subject, definition, mapping, prerequisite, requirement, provenance, and success-audit writes.

The service checks prerequisite candidates against only the new curriculum mapping, rejects self-references, rejects circular reviewed relationships, and leaves unresolved references unverified with their source text retained. Existing student, petition, payment, and approval rows are not updated or deleted.

## 7. Actual test results

Executed with `/opt/lampp/bin/php`:

- PHP syntax checks passed for the DOCX parser, PDF parser, shared parser, import service, and Super Admin curriculum page.
- `tests/test_curriculum_docx_parser.php` passed against the fixture available in this checkout: 52 subjects and 155 units.
- Unified DOCX extraction confirmed 52 records, 155 extracted and official units, nine term groupings, 29 requisite references, CACR, Fourth Year Standing, Board Resolution No. 76, and zero blocking errors.
- A direct classifier check confirmed `IT 101 or IT 102` remains ambiguous and exposes both candidate codes without creating a prerequisite relationship.
- `git diff --check` on the Phase 4 files reported no whitespace errors. A full-repository `git diff --check` also flags a trailing space at line 1 of the already-modified `assets/database/schema/current_schema.sql`; that snapshot was not changed for Phase 4.

Not executed:

- The unified DOCX/PDF comparison requires a real PDF fixture; none is present.
- The requested test default path references `Updated(3).docx`, which is absent; the available fixture was passed explicitly.
- A read-only connection to the local MariaDB server failed with connection error 2002. Therefore the actual current database schema could not be queried.
- No isolated MariaDB test database was available. Transaction commit, rollback injection, duplicate race behavior, expired preview rejection, unauthorized request rejection, data-preservation checks, logout/login persistence, browser modal behavior, and CSV compatibility were not integration-tested.
- No migration was applied, and no database import was attempted.

The checked-in `assets/database/schema/current_schema.sql` snapshot contains the expected tables and post-019–022 structures, but it is not evidence of the running MariaDB schema.

## 8. Remaining blockers

1. Start or provide an approved isolated MariaDB test environment, confirm the live schema, apply migrations 019–023 only to that isolated database, and run transactional import tests.
2. Obtain a real PDF copy of the same official curriculum and run the DOCX/PDF extraction comparison harness.
3. Complete browser-level review, confirmation, refresh, and logout/login persistence checks.
4. Verify the CSV importer against the isolated database after migration 023.
5. Keep `CURRICULUM_DOCUMENT_IMPORT_ENABLED` unset or `0` until those checks pass. No production import was enabled by this implementation.

## 9. Phase 5 recommendations

- Finalize how curriculum-specific prerequisites, co-requisites, alternatives, and standing rules affect student eligibility. Keep this separate from Phase 4 persistence and do not infer eligibility from extracted text.
- Add a controlled post-import review screen for `REVIEWED_UNRESOLVED` requirements so unresolved curricula can be corrected without re-uploading the source document.
- Define activation policy and approvals for fully reviewed curricula, including an audit trail for activation and student assignment.
- Test eligibility against historical student records and petitions before enabling any automatic curriculum assignment.
