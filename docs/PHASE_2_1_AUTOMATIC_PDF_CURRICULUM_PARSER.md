# Phase 2.1 — Unified DOCX and PDF Curriculum Document Extraction

**Project:** Smart Petitioned Subject Management System EVSU  
**Pilot format:** EVSU Curriculum Checklist / BSIT  
**Scope:** Extraction and validation engine only; no upload UI or database integration

## 1. Outcome

The extraction layer now supports local DOCX and PDF dispatch through a common facade. The existing DOCX parser remains intact. A new Poppler-backed PDF parser extracts text-based checklist PDFs in layout mode, preserves special requirements as review metadata, and rejects scanned/image-only PDFs with an OCR-required error instead of returning partial records.

No database tables, records, migrations, petition workflows, curriculum import commits, or Super Admin upload UI were changed.

## 2. Repository audit and source availability

The requested paths were not all present at implementation time:

- Existing DOCX implementation: [`app/curriculum_docx_parser.php`](../app/curriculum_docx_parser.php), not `app/curriculum_document_parser.php`.
- Existing DOCX harness: [`tests/test_curriculum_docx_parser.php`](../tests/test_curriculum_docx_parser.php).
- [`docs/PHASE_2_AUTOMATIC_CURRICULUM_DOCX_PARSER.md`](./PHASE_2_AUTOMATIC_CURRICULUM_DOCX_PARSER.md) was not present.
- `/opt/lampp/bin/php` was not present, and no `php` executable was available on `PATH`.
- The fixture directory contained one DOCX, [`BSIT-Curriculum-Revision-SY-2025-2026-Updated.docx`](../tests/fixtures/curriculum/BSIT-Curriculum-Revision-SY-2025-2026-Updated.docx), and no PDF copy.

The available DOCX was inspected as the pilot fixture. Its WordprocessingML contains 12 tables: a form/header table, nine academic-term tables, and elective/summary tables. Independent XML inspection found 52 subject rows and 155 units, with nine term groupings, CACR, Fourth Year Standing, elective lists, and policy notes. These are source observations for the available fixture; no `Updated(3).docx` or PDF copy was available to validate.

## 3. Modified files

### New extraction components

- [`app/curriculum_pdf_parser.php`](../app/curriculum_pdf_parser.php) — local Poppler PDF extractor.
- [`app/curriculum_document_parser.php`](../app/curriculum_document_parser.php) — DOCX/PDF format dispatcher and shared normalized-record validator.
- [`tests/test_curriculum_document_extraction.php`](../tests/test_curriculum_document_extraction.php) — comparison harness requiring both an actual DOCX and an actual PDF path.

The existing [`app/curriculum_docx_parser.php`](../app/curriculum_docx_parser.php) was preserved and is called by the new facade. The existing [`tests/test_curriculum_docx_parser.php`](../tests/test_curriculum_docx_parser.php) was not replaced.

## 4. Unified extraction architecture

```text
CurriculumDocumentParser::parse(path)
        |
        +-- signature + extension validation
        |
        +-- DOCX -> existing CurriculumDocxParser
        |
        +-- PDF  -> CurriculumPdfParser -> pdfinfo/pdftotext -layout
        |
        +-- CurriculumExtractionValidator
                |
                +-- normalized fields and required values
                +-- duplicates, numeric values, terms, and totals
                +-- requisite resolution against extracted subject codes
                +-- circular prerequisite candidate detection
                +-- review-required warnings for ambiguous source text
```

Both formats return:

- document metadata and source SHA-256;
- program code/name, curriculum version, and effective academic year when present;
- `year_level` and normalized semester;
- subject code/title, lecture hours, laboratory hours, and units;
- raw requisite text, subject-code candidates, requirement type, special requirements, and review flags;
- source location information (DOCX table/row or PDF page/line);
- common validation errors, warnings, review items, calculated subject count, unit total, and term-grouping count.

The engine is extraction-only. It has no `query()`, `db()`, `audit()`, or curriculum commit calls.

## 5. PDF parser implementation

### Runtime and command execution

The parser requires local Poppler executables:

- `/usr/bin/pdfinfo` for page count and encrypted-document detection;
- `/usr/bin/pdftotext` with `-layout -nopgbrk -enc UTF-8` for column-preserving text extraction.

The current environment has both executables. Commands are passed to `proc_open()` as an argument array with shell bypass enabled; user-controlled paths are not concatenated into a shell command. Output is capped, execution is limited to 15 seconds, stderr is bounded and sanitized, and the process is terminated on timeout or excessive output.

### Document validation

Before Poppler execution the parser checks:

- readable regular file;
- maximum file size of 20 MB;
- `%PDF-` signature;
- executable Poppler dependencies;
- encrypted PDF status;
- Poppler exit status and bounded output.

The dispatcher also requires a `.pdf` extension for PDF signatures and rejects unsupported content/extension combinations. A malformed or unreadable PDF returns an understandable exception. No document is uploaded externally.

### Checklist extraction

The parser reads layout-preserving lines and recognizes:

- BSIT and the full Bachelor of Science in Information Technology name;
- effective academic year and Board Resolution text when visible;
- first/second semester and Summer/Third Term headings across years 1–4;
- repeated table headers and student-information fields as non-subject content;
- course code, descriptive title, lecture hours, laboratory hours, units, and requisite text;
- multi-line titles by retaining a pending course row until numeric columns arrive;
- document summary unit totals when exposed as `TOTAL UNITS`;
- TOPCIT/DICT/CACR notes and Fourth Year Standing as policy/special-requirement metadata.

Subject-like rows that cannot be completed with three numeric academic columns are reported as incomplete/unsupported rows. The parser does not turn totals, elective suggestion lists, examination notes, grade fields, or student fields into subjects.

### Scanned PDFs

If Poppler returns no meaningful text layer, the parser throws a `scanned_pdf` error stating that OCR is required. No OCR fallback was added because the project has no established local OCR dependency and silently guessing from an image would violate the validation requirement.

## 6. Common validation

`CurriculumExtractionValidator` is shared by both formats and calculates values independently from each source. It checks:

- missing subject code/title/semester fields;
- non-numeric, non-finite, or negative lecture/laboratory/unit values;
- duplicate subject codes;
- calculated unit total versus a source-declared total when present;
- calculated term-grouping keys;
- unresolved ordinary requisite candidates;
- self/circular prerequisite candidates through a graph walk;
- source review flags for blank, ambiguous, or special requisite cells.

Special requirements remain outside the ordinary prerequisite graph. CACR and Fourth Year Standing are preserved in `special_requirements`; they are never converted into subject-code prerequisite edges. Ambiguous requisite text remains in `review_required` and is not interpreted as a prerequisite or co-requisite.

The engine does not hardcode 52 subjects, 155 units, or nine terms. Those values are calculated by the parser and asserted by the pilot test harness because they are expected properties of the official BSIT fixture.

## 7. Testing and actual results

### Tests that were actually executed

The repository’s available DOCX was independently inspected with ZIP/XML tooling before implementation. It produced:

| Check | Result |
|---|---:|
| DOCX package contains main document XML | Passed |
| Tables identified | 12 |
| Subject rows identified | 52 |
| Calculated units | 155 |
| CACR special requirement | 1 |
| Fourth Year Standing special requirement | 1 |

Editor diagnostics reported no errors for the new PHP files and test harness. No database command or migration was run.

### Tests not executed and why

The PHP runtime test could not execute because `/opt/lampp/bin/php` does not exist and no PHP CLI is installed on `PATH`. Therefore, this report does **not** claim successful PHP runtime execution of the DOCX or unified parser.

The PDF comparison test could not execute because `tests/fixtures/curriculum/` contains no PDF copy. A local LibreOffice conversion attempt was made, but the installed headless process exited with `ERROR: no valid pipe path found`; no generated PDF was retained or treated as a successful fixture. Therefore, this report does **not** claim successful PDF extraction or DOCX/PDF equivalence.

The comparison harness intentionally fails with a clear message when no PDF path is supplied:

```text
PDF fixture not supplied. Run with: php tests/test_curriculum_document_extraction.php <docx> <pdf>
```

Once PHP and the real PDF copy are available, run:

```bash
/opt/lampp/bin/php tests/test_curriculum_document_extraction.php \
  tests/fixtures/curriculum/BSIT-Curriculum-Revision-SY-2025-2026-Updated.docx \
  tests/fixtures/curriculum/BSIT-Curriculum-Revision-SY-2025-2026-Updated.pdf
```

The harness compares normalized subject code, title, hours, units, year, semester, and raw requisite text between DOCX and PDF. It also rejects malformed PDF input.

## 8. DOCX/PDF comparison status

| Dimension | DOCX | PDF |
|---|---|---|
| Parser path | Existing `CurriculumDocxParser` | New Poppler `CurriculumPdfParser` |
| Source fixture available | Yes, one DOCX | No PDF copy present |
| Runtime execution | Not run: required PHP binary absent | Not run: required PHP binary and PDF fixture absent |
| Expected normalized fields | Implemented | Implemented |
| Actual equivalence result | Pending PDF fixture/runtime | Pending PDF fixture/runtime |

## 9. Extraction limitations and remaining blockers

1. The exact requested authoritative DOCX/PDF pair is not present; only one older-named DOCX is available.
2. The required `/opt/lampp/bin/php` runtime is absent, preventing actual PHP runtime validation.
3. PDF extraction depends on Poppler text layout. PDFs with materially different column positions, rotated tables, embedded text boxes, or unusual line wrapping may require a coordinate-aware adapter.
4. Image-only PDFs are detected but require an approved local OCR implementation and separate accuracy tests.
5. Requisite wording remains review-only when it is blank, ambiguous, co-requisite-specific, or otherwise not an unambiguous comma-separated subject-code list.
6. No upload temporary-file lifecycle or MIME handling UI was added; those belong to the succeeding upload phase. The parser itself validates signature, size, extension, process limits, and safe executable invocation.
7. No database resolution or import commit is performed. The normalized candidate references are ready for a later preview/resolution layer.

## 10. Stop point

Phase 2.1 stops after the extraction and validation engine as requested. The next phase must provide the exact PDF copy and a working XAMPP PHP CLI, run the comparison harness, inspect any layout differences, and only then connect the unified result to the Super Admin upload/preview flow. CSV import remains untouched as a future optional fallback.
