# Phase 4.1 — Safe Migration 023 Validation and Import Activation

**Status:** Migration 023 applied to production under explicit authorization. UTC-normalized preservation comparison passes. Automatic Curriculum Document Import is enabled and runtime-verified.

**Inspection date:** 2026-11-30

## Executive result

Migration 023 was restored and applied successfully in a temporary MariaDB 10.11.19 instance using the XAMPP MariaDB 10.11.19 runtime. Under the later explicit authorization, it was also applied successfully to the active schema. The official BSIT DOCX fixture and a locally generated text-based PDF were each parsed and permanently imported into clean isolated restored copies. Duplicate protection and transactional rollback also passed.

The active `evsu_petition_system` database is at schema version 23 and `schemaReady()` returns true. The earlier petition hash discrepancy was caused by comparing `TIMESTAMP` values in sessions with different timezone settings: the active application sets its database session to UTC, while MariaDB defaults to system time (`PST`) for an unconfigured session. The SQL dump sets `TIME_ZONE='+00:00'` while loading and restores the prior session setting afterward. With both comparison sessions explicitly set to UTC, petitions and every other checked baseline table match by primary key and full original-column hash, including NULLs and timestamp precision. No petition data change was found. The feature remains disabled (`CURRICULUM_DOCUMENT_IMPORT_ENABLED=0`; `importEnabled()=false`) until final authorization.

No curriculum document was imported into the active database. The migration contains no petition changes. No student, PAOS, Accounting, payment, or reassignment workflow was changed.

## Authorized production migration outcome

- Immediately before migration, the active database was confirmed as `evsu_petition_system`, MariaDB `10.11.19-MariaDB`, version 22, with the feature flag resolving to `0`.
- The prior backup checksum matched, but live `audit_logs` had increased since that snapshot. A fresh pre-migration backup was therefore created at `/home/kean/secure_backups/phase4_1/evsu_petition_system_pre023_20261130.sql`, mode `0600` in an owner-only directory.
- Fresh backup SHA-256: `c293bbe99d1a988b0f1dbc330ce08c61eae8cedc3698e97fd27194d918e2e9e0`.
- The fresh backup was restored successfully into a newly initialized isolated MariaDB instance. It contained 39 tables, version 22, 3 students, 7 petitions, 56 subjects, 0 curriculums, 0 curriculum-subject mappings, and 750 audit rows.
- The authorized Migration 023 command completed with exit code 0 against the active database.
- Post-migration checks confirmed version 23, all three new tables, their columns and review-status enums/defaults, the document-review columns on `curriculum_subjects`, indexes, unique SHA-256 indexes, and foreign keys. All three new tables are empty. The application service reports `schemaReady()=true`.
- A comparison of every baseline table found no row-count changes except the expected `schema_versions` row (14 to 15). Active counts remain: students 3, petitions 7, subjects 56, curriculums 0, curriculum_subjects 0, and subject_prerequisites 0.
- The active application connection uses `SET time_zone = '+00:00'`; both MariaDB servers report system timezone `PST` and global timezone `SYSTEM`. Petition `created_at` and `updated_at` are `TIMESTAMP(0)`. The SQL dump contains `SET TIME_ZONE='+00:00'` while restoring, then restores the prior session setting. PHP’s runtime timezone is `UTC` (loaded `date.timezone` ini value: `Europe/Berlin`; application bootstrap explicitly sets PHP’s timezone to UTC).
- The isolated server’s default session was verified as `SYSTEM`, while the active application session is `+00:00`. For petition 3, the same stored timestamp displayed as `2026-11-10 01:20:48` in the isolated default session and `2026-11-09 17:20:48` in the active UTC session, exactly an eight-hour presentation shift; `UNIX_TIMESTAMP()` was `1794244848` in both. This directly confirms timezone conversion as the source of the original display/hash mismatch.
- Repeated comparisons set both MariaDB sessions to `+00:00`, selected the backup’s original columns, ordered by primary key, compared NULL-preserving values, and calculated normalized full-row SHA-256 hashes. All matched: students (3), petitions (7), petition groups (5), subjects (56), curriculums (0), curriculum-subject mappings (0), prerequisite mappings (0), curriculum subject definitions (0), and audit logs (750). For petition IDs 3, 7, 11, 12, 13, 20, and 21, displayed UTC timestamp values and `UNIX_TIMESTAMP()` results match exactly. The previous apparent discrepancy was timezone conversion in the comparison view, not record modification.
- A complete comparison of all 39 pre-migration base tables found 38 full-row matches. The sole difference is the expected `schema_versions` addition: 14 baseline rows versus 15 active rows, including version 23. No unexpected row or content differences were found.
- Migration-added structures were checked separately: schema version 23 is present; the three Phase 4 tables are present and empty; required columns, indexes, and foreign keys are present; and the active service reports `schemaReady()=true`. No migration was rerun. The import flag remains `0`, so `importEnabled()=false`.

The timestamp discrepancy is explained and the UTC-normalized preservation comparison passes. Migration 023 only alters `curriculum_subjects`, creates the three import tables, and inserts schema version 23; it contains no petition table operation. No actual differences remain in the checked baseline records.

## Backup and active database protection

- Active connection: `evsu_petition_system`, MariaDB `10.11.19-MariaDB`, through the application’s actual XAMPP PHP/PDO connection.
- Active schema versions: 1, 2, 8, 10–13, 15–17, 19–22; maximum version 22.
- A full logical dump of the 39 active base tables, rows, and triggers was created with `mariadb-dump --single-transaction --triggers --hex-blob`. The account could not inspect stored routines/events with `--routines --events`; separate read-only information-schema checks found zero routines, zero events, and zero triggers.
- Backup location: `/home/kean/secure_backups/phase4_1/evsu_petition_system_phase4_1_20261130.sql`, outside the public web root. Directory mode is `0700`; file mode is `0600`.
- SHA-256: `b18cbbf7cae105287de19ab843d6cc37501315bd6d78aba9b8551118fa43f84f`.
- The dump was restored to a newly initialized temporary MariaDB data directory and its tables and row counts were checked. Before migration, the isolated restore had the same 39 tables and version rows as the backup. After migration it had 42 tables, with the three new Phase 4 tables empty and version 23 added. No pre-existing table row count changed in the isolated copy.
- The backup’s baseline counts included 3 students, 7 petitions, 0 curriculums, 0 curriculum-subject mappings, 0 prerequisites, and 747 audit rows. A later read-only live check showed 3 students, 7 petitions, 0 curriculums, 0 mappings, 0 prerequisites, and 748 audit rows. The one audit-row difference occurred after the backup snapshot; no test wrote to the active database. The difference was not reproduced in either isolated test database.

The application database account did not have permission to inspect events/routines. The checks found none in the active schema, so the logical dump covered the active schema objects available and present. Before production change approval, keep this backup in the secured location and ensure the organization’s retention policy accepts a logical dump as the recovery artifact.

## Migration 023 review and isolated result

The reviewed SQL is [023_curriculum_document_import_provenance.sql](../assets/database/migrations/023_curriculum_document_import_provenance.sql). It is compatible with the actual MariaDB 10.11.19 server and applied successfully to the restored copy.

The migration is additive. It adds four document-review columns, an index, and a reviewer foreign key to `curriculum_subjects`; creates the import-provenance, special/ambiguous requirement, and academic-note tables; and inserts schema version 23. It contains no `DELETE`, `DROP`, or replacement of existing academic rows. The new `document_review_status` column defaults existing mappings to `REVIEW_REQUIRED` if any exist. The active snapshot currently contains no curriculum mappings, so no populated pre-existing mapping rows were available to test this default against.

Verified in the isolated schema:

- `curriculum_document_imports` stores unique 64-character source and curriculum-identity SHA-256 fingerprints, parser/source metadata, importer, subject count, and unit total. Unique indexes enforce duplicate protection for both hashes.
- `curriculum_subject_requirements` stores `special`, `ambiguous`, and `note` text with `REVIEW_REQUIRED`, `REVIEWED_UNRESOLVED`, or `VERIFIED` status and source/reviewer fields.
- `curriculum_academic_notes` stores note text, source references, and review status.
- Reviewer, program, user, curriculum, and curriculum-subject foreign keys resolve successfully. `ON DELETE RESTRICT` protects referenced records.
- Review/status indexes and primary keys were present. Required Phase 4 columns were present, including the curriculum-subject review fields.
- Schema version 23 was present; all other pre-existing table row counts matched the restored baseline.
- Foundation compatibility was confirmed against the restored state from migrations 019–022: curriculum and prerequisite foundation, prerequisite verification columns, curriculum-specific subject definitions, and 100-character curriculum version capacity.

Migration 023’s `ALTER TABLE` is not transactionally reversible in MariaDB and the initial `ALTER TABLE` is not idempotent if only part of the migration succeeds. If production execution fails after partial DDL, stop and inspect the actual schema. Restore from the verified backup or use an explicitly reviewed forward-repair plan; do not blindly rerun the whole file.

One integrity limitation remains: the requirement table has separate foreign keys to `curriculum_id` and `curriculum_subject_id`; it does not use a composite constraint to prove that the referenced subject mapping belongs to the same curriculum. The persistence service supplies matching IDs, and the isolated import passed, but a future schema hardening change could enforce that pairing at the database level.

## Isolated permanent-import tests

Tests used `/opt/lampp/bin/php`, the real XAMPP PHP runtime, with the feature flag enabled only inside the isolated CLI test process. A copied active Super Admin identity and the active BSIT program from the backup were used only in the restored database. Human-review fields were explicitly set in the test preview; ambiguous text was never converted into verified prerequisite edges by inference.

### Official DOCX fixture

Fixture: `tests/fixtures/curriculum/BSIT-Curriculum-Revision-SY-2025-2026-Updated.docx`.

- Extraction and revalidation: 52 subjects, 155 units, nine term groupings, zero blocking errors.
- Listed subject-code requisite references: 29.
- Persisted prerequisite edges: 29; 26 subject mappings marked verified with prerequisites; zero unresolved references.
- CACR and Fourth Year Standing persisted as two verified special requirement records.
- Two academic notes were persisted.
- Source fingerprint/provenance, subject count, unit total, and successful-import audit log were verified.
- Curriculum version `Board Resolution No. 76, series of 2020` and academic year `2025-2026` were stored. The imported curriculum remained inactive.
- The source fingerprint duplicate attempt was rejected; it did not create another curriculum or provenance row.

### Text-based PDF

No official PDF fixture was present in the repository. LibreOffice converted the official DOCX to a temporary text-layer PDF for a separate PDF parser and persistence-path test. It is useful coverage of the PDF path, but it is not an independently published official PDF and cannot establish fidelity to another PDF layout.

The PDF test found two implementation issues, which were fixed before rerunning:

1. The dispatcher read eight signature bytes but compared the result to the five-byte string `%PDF-`, rejecting valid PDFs. It now checks the signature prefix.
2. Summary-table category totals were interpreted as incomplete course rows, causing four blocking errors. They are now excluded as summary text, and the PDF’s BSIT header is recognized even when other header columns share the line.

After those fixes, PDF extraction produced 52 subjects, 155 units, nine terms, 29 requisite references, CACR, Fourth Year Standing, two notes, and zero blocking errors. Its separate permanent import created its own inactive curriculum and provenance record with a distinct version value. It persisted 29 prerequisite edges and no unresolved references.

### Duplicate, rollback, isolation, and preservation checks

- Duplicate DOCX import: rejected by source-fingerprint protection; no duplicate curriculum/provenance was created.
- Transaction rollback: a temporary trigger in the isolated database deliberately failed the academic-note insert after curriculum and subject writes had begun. The service reported rollback; the curriculum, mappings, requirements, and provenance from the failed attempt were absent afterward. The trigger existed only in the temporary database and was removed after the test.
- Version isolation: DOCX and PDF tests stored different curriculum versions in distinct inactive curricula; neither overwrote the other.
- Student and petition counts remained 3 and 7 in the isolated database before and after successful imports and the forced rollback.
- The successful imports appeared in curriculum, subject mapping/definition, prerequisite, requirement, note, provenance, and audit tables in the isolated database.

## Parser and UI changes made

- Fixed PDF signature-prefix detection in [curriculum_document_parser.php](../app/curriculum_document_parser.php).
- Fixed PDF summary-row filtering and BSIT header recognition in [curriculum_pdf_parser.php](../app/curriculum_pdf_parser.php).
- Added `importUnavailableReasons()` in [curriculum_document_import_service.php](../app/curriculum_document_import_service.php), reporting the disabled server flag and/or missing schema structures.
- Replaced the stale unconditional extraction flash in [curriculum_management.php](../superadmin/curriculum_management.php). When import is available it now says: “Document extracted successfully. Review the curriculum before confirming the import.” When disabled, it displays the current gate reasons. The button remains disabled when the service gate is false or validation has blocking errors.

## Production migration procedure (not executed)

Before running the migration, make and verify a fresh production backup and checksum immediately before the change, retain it outside the web root, and confirm the active schema is still version 22 with required 023 objects absent. Use a migration-capable database account through a protected client option file; do not put credentials in a shell command or output.

After explicit authorization, the execution shape is:

```sh
/opt/lampp/bin/mariadb --defaults-extra-file=/secure/path/mariadb-client.cnf evsu_petition_system < /opt/lampp/htdocs/SMART-PETITION-BACKUP/assets/database/migrations/023_curriculum_document_import_provenance.sql
```

Then verify version 23, all three tables, the four `curriculum_subjects` document-review columns, enums/defaults, indexes, and foreign keys. Compare table row counts with the immediately preceding backup, allowing only the schema-version row and newly created empty tables/columns. Run the application’s `schemaReady()` check. Do not activate the feature flag in the migration step.

After final authorization, set `CURRICULUM_DOCUMENT_IMPORT_ENABLED=1` in the actual environment, then verify `schemaReady() === true`, `importEnabled() === true`, and the Super Admin preview displays the enabled confirmation flow. Keep imported curricula inactive until academic review is complete. The feature flag has not been changed.

## Final readiness

**Isolated validation:** Passed for Migration 023, DOCX persistence, text-based PDF persistence, duplicate prevention, transaction rollback, version storage, inactive status, audit/provenance, and student/petition preservation.

**Production readiness:** Preservation verification passes after UTC normalization. Migration 023 is applied; schema version is 23; `schemaReady()=true`. The feature flag is `1`; `importEnabled()=true`. DOCX and supported text-based PDF extraction both pass against the available fixtures. An official independently supplied PDF remains unavailable for layout-specific validation.

## Final activation verification

- Reconfirmed the active connection as `evsu_petition_system` on MariaDB `10.11.19-MariaDB`, schema version 23. `curriculum_document_imports`, `curriculum_subject_requirements`, and `curriculum_academic_notes` are present. `schemaReady()` returned `true` before activation.
- Updated the existing `.env` with `CURRICULUM_DOCUMENT_IMPORT_ENABLED=1`; no database migration was run. A fresh `/opt/lampp/bin/php` process loaded the setting and reported `schemaReady()=true`, `importEnabled()=true`.
- The preview template renders “Confirm and Import Curriculum” and disables it only when the import gate is false or blocking validation errors exist. With the verified gate true and a preview with no blocking errors, its rendered `disabled` condition is false. The confirmation POST additionally requires the current user-bound preview token, explicit confirmation, valid CSRF, and no blocking validation errors; the persistence service rechecks the active Super Admin session and validation, rejects duplicate source/identity hashes, wraps writes in a transaction, and creates the curriculum with `is_active=0`.
- The existing parser dispatcher was exercised with the official DOCX fixture and the locally generated text-based PDF fixture. Both extracted 52 subjects, 9 terms, 155 units, and zero blocking errors. DOCX SHA-256: `da383707ae942dee376a83a88dafb68f166c1e79c330f99f61ad79b77dccf553`; PDF SHA-256: `278512299dcd8ee2d83d229adc1b2160704f0ede1a4ce178f81f7633f8801f99`. These were extraction-only checks; no actual import was submitted.
- No curriculum was imported into the active database. Existing student, petition, eligibility, and approval records were not modified. No petition workflow, Accounting, PAOS, or payment logic was changed.
- The authenticated browser flow was not exercised. Browser verification: sign in as Super Admin, open `/SMART-PETITION-BACKUP/superadmin/curriculum_management.php?tab=import`, upload the official DOCX or a supported text-based PDF, review/correct the preview and resolve all blocking validation errors, then confirm the import manually. Verify the new curriculum remains inactive and appears after refresh in Curriculums, Curriculum Subjects, and Prerequisites. Do not import until ready to conduct the first manual import.

## Browser verification instructions

The feature flag is enabled. The first actual curriculum import must be performed manually by the Super Admin:

1. Sign in as Super Admin and open `/SMART-PETITION-BACKUP/superadmin/curriculum_management.php?tab=import`.
2. Upload the official DOCX or a supported text-based PDF. Review and correct the extracted preview; resolve all blocking validation errors and review each prerequisite or leave it unresolved as required by the interface.
3. When the preview has no blocking errors, “Confirm and Import Curriculum” should be available. Open confirmation, accept the explicit confirmation, and manually submit the import.
4. Inspect Curriculums, Curriculum Subjects, Prerequisites, and import provenance. Confirm the curriculum remains inactive and can be retrieved after refresh.

The authenticated browser flow was not exercised against production. The application template and POST/service safeguards were inspected, and the parser fixtures were executed, but the first permanent import remains for the Super Admin to perform manually.
