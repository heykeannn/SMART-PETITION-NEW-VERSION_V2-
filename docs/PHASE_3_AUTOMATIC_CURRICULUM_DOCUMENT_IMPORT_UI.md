# Phase 3 — Automatic Curriculum Document Import UI

**Project:** Smart Petitioned Subject Management System EVSU  
**Scope:** Super Admin upload, extraction, validation, and editable preview only  
**Database writes:** None for the DOCX/PDF workflow

## 1. Executive result

The Import tab now makes automatic curriculum document extraction the primary workflow. Super Admins can select a valid academic program, upload an official DOCX or text-based PDF by browsing or drag-and-drop, and review normalized curriculum records before any future database import step.

The document route calls [`CurriculumDocumentParser`](../app/curriculum_document_parser.php), which dispatches by file signature and extension to the existing DOCX parser or the local Poppler PDF parser. DOCX and PDF uploads never enter the CSV parser. Extracted records are stored only in an authenticated, expiring session preview. The page has no document-import commit action; transactional persistence remains a Phase 4 task.

## 2. Confirmed root cause of the CSV error

Before this change, the Import tab exposed only an `upload_curriculum_csv` form with `csv_file`, and the POST handler always called `import_curriculum_csv_parse()`. A DOCX or PDF submitted through that view was therefore processed as CSV data, producing the CSV header validation error.

The corrected document form posts `upload_curriculum_document` with `curriculum_document`. Its server-side handler validates the upload and calls [`CurriculumDocumentParser::parse()`](../app/curriculum_document_parser.php), so the CSV handler is reached only from the separate **Advanced CSV Import** section.

## 3. Modified files

- [`superadmin/curriculum_management.php`](../superadmin/curriculum_management.php) — unified document upload action, program validation, safe temporary-file lifecycle, session-bound preview, editable preview update action, expiration handling, and Import tab UI.
- [`app/curriculum_document_parser.php`](../app/curriculum_document_parser.php) — exposed shared requisite classification for preview corrections and preserved blank/ambiguous requirement review flags.
- [`assets/js/curriculum_document_import.js`](../assets/js/curriculum_document_import.js) — drag-and-drop, file selection/removal, loading state, and review filtering.
- [`assets/css/superadmin_curriculum_management.css`](../assets/css/superadmin_curriculum_management.css) — scoped document-import cards, metadata, upload area, editable table, alerts, responsive layout, and scrollbar-safe table wrapping.
- [`docs/PHASE_3_AUTOMATIC_CURRICULUM_DOCUMENT_IMPORT_UI.md`](./PHASE_3_AUTOMATIC_CURRICULUM_DOCUMENT_IMPORT_UI.md) — this implementation report.

The existing [`app/curriculum_docx_parser.php`](../app/curriculum_docx_parser.php), [`app/curriculum_pdf_parser.php`](../app/curriculum_pdf_parser.php), CSV importer, database schema, and petition workflows were not rewritten.

## 4. DOCX and PDF integration

The upload action:

1. Requires a valid existing program ID from the database-backed program list.
2. Requires a successful upload no larger than 20 MB.
3. Accepts only `.docx` and `.pdf` extensions and checks the detected MIME when `fileinfo` is available.
4. Moves the upload to a randomly named temporary file outside the web root.
5. Calls the unified parser, which verifies the actual DOCX/PDF signature and dispatches to the appropriate parser.
6. Removes the temporary file in a `finally` block.
7. Rejects a detected program code that conflicts with the selected program.
8. Stores normalized metadata, records, validation output, source format, user ID, random preview token, and a 30-minute expiration in the session.

The existing PDF parser uses local `pdfinfo` and `pdftotext` with layout-preserving extraction. Scanned or image-only PDFs are rejected with an OCR-required parser error rather than being displayed as incomplete data.

## 5. Import UI improvements

The Import tab now includes:

- a searchable database-driven program selector using the existing autocomplete component;
- inline bold program code followed by normal-weight program name;
- DOCX/PDF drag-and-drop and file-browser upload;
- selected filename, file size, remove action, and extraction loading state;
- detected source format, curriculum version, effective academic year, subject count, unit total, and term count;
- warning/error panels for parser validation results;
- separate display of special requirements such as CACR and Fourth Year Standing;
- grouped editable records by year level and semester, including Summer/Third Term when extracted;
- editable code, title, lecture, laboratory, units, and raw requisite fields;
- source evidence containing source location and review flags;
- a filter for all records, records requiring review, or records without review flags;
- explicit language stating that preview correction does not write database records;
- collapsible **Advanced CSV Import** retaining the existing template, CSV parser, preview, and legacy CSV confirmation flow.

All new CSS selectors are scoped below `.curriculum-import-module`. The table is horizontally contained within its own wrapper so technical CSV or source text cannot create page-wide overflow.

## 6. Preview and requisite handling

The preview uses the normalized output already produced by the extraction layer. It does not infer new academic records from the UI. On correction save, the shared validator recalculates:

- required fields and numeric values;
- duplicate subject codes;
- total units;
- academic term groupings;
- unresolved requisite references;
- circular prerequisite candidates;
- review flags for blank, ambiguous, mixed, or unsupported requirement text.

Special requirements remain outside ordinary subject-code prerequisite candidates. The UI displays them separately and does not silently convert them into verified prerequisite edges.

## 7. Security behavior

- Existing Super Admin role enforcement remains in [`app/page.php`](../app/page.php).
- Existing CSRF fields are present on upload, preview correction, discard, and CSV forms.
- Program selection is checked against the server-side program list; arbitrary typed text cannot become a valid program ID.
- File size, extension, MIME, and parser signature checks are performed server-side.
- Temporary files use `tempnam(sys_get_temp_dir(), ...)`, are not placed below the public document root, and are deleted in all parser paths.
- Parser exceptions are converted into user-facing validation messages; unexpected exceptions remain generic and are logged by the existing page handler.
- Preview data is bound to the authenticated user, protected by a random token, and expires after 30 minutes.
- Extracted values are escaped before HTML rendering.
- No shell command is built by the page; local PDF process safety remains inside [`app/curriculum_pdf_parser.php`](../app/curriculum_pdf_parser.php).
- The existing [`tests/fixtures/.htaccess`](../tests/fixtures/.htaccess) uses `Require all denied`, so the fixture directory is not publicly served by Apache.
- No database insert, update, delete, migration, prerequisite write, or audit-log commit is performed by the document workflow.

## 8. Actual fixture and test results

The fixture directory was inspected. It currently contains only:

[`tests/fixtures/curriculum/BSIT-Curriculum-Revision-SY-2025-2026-Updated.docx`](../tests/fixtures/curriculum/BSIT-Curriculum-Revision-SY-2025-2026-Updated.docx)

The requested `Updated(3).docx` filename and a PDF copy are not present in this checkout. Independent ZIP/XML inspection of the available DOCX confirmed:

| Source check | Result |
|---|---:|
| WordprocessingML tables | 12 |
| Subject rows | 52 |
| Academic units | 155 |
| Expected term groupings in the pilot parser | 9 |
| CACR / Fourth Year Standing present in source notes | Yes |

The required runtime command was attempted:

```text
/opt/lampp/bin/php -l superadmin/curriculum_management.php
/opt/lampp/bin/php tests/test_curriculum_document_extraction.php tests/fixtures/curriculum/BSIT-Curriculum-Revision-SY-2025-2026-Updated.docx
```

Both could not run because `/opt/lampp/bin/php` does not exist, and no PHP CLI executable is available on `PATH`. The repository also has no PDF fixture, so a DOCX/PDF comparison cannot be claimed. No browser upload test could be completed without a runnable PHP application endpoint.

Static checks completed:

- verified the document route calls `CurriculumDocumentParser`;
- verified the CSV actions remain only in the Advanced CSV section and their existing handler;
- verified the available DOCX independently contains 12 tables, 52 subject rows, and 155 units;
- ran `git diff --check` on the files changed for this phase; no new whitespace errors were reported.

The missing runtime and missing PDF fixture are blockers to claiming PHP syntax success, actual DOCX/PDF parser execution, or browser-level acceptance success. The implementation report deliberately does not claim those tests passed.

## 9. Remaining limitations

1. The exact `Updated(3).docx` source named in the phase request is not present in this checkout; the available DOCX was used only for independent source inspection.
2. PHP runtime verification must be completed after `/opt/lampp/bin/php` is restored or another approved PHP 8 runtime is supplied.
3. PDF equivalence requires a real PDF copy of the same BSIT checklist and the Poppler-backed comparison harness.
4. OCR is not provided. Scanned PDFs are intentionally rejected with an OCR-required message.
5. Preview corrections update only the session preview. There is no final import button for DOCX/PDF in this phase.
6. Existing CSV confirmation still follows its historical database-writing path because CSV remains an explicitly preserved alternative. Phase 4 should decide whether and how that legacy path is governed separately from document import.

## 10. Phase 4 integration requirements

Phase 4 should add a dedicated transactional persistence service that consumes only an unexpired, validated preview and:

- revalidates the session token, user, selected program, source hash, and normalized records server-side;
- isolates curriculum versions rather than overwriting subjects by code alone;
- resolves subject identities with explicit conflict handling;
- persists ordinary prerequisites and co-requisites only when unambiguous;
- stores CACR and Fourth Year Standing in a supported special-requirement representation;
- detects and rejects duplicate, self-referencing, and circular dependencies immediately before commit;
- writes audit-log entries for upload, correction, validation, confirmation, success, and rollback;
- uses one database transaction with rollback on every failure;
- preserves existing student academic profiles, historical curriculum versions, CSV fallback behavior, and petition validation workflows;
- provides a final confirmation step that clearly lists all records and unresolved review items before enabling persistence.
