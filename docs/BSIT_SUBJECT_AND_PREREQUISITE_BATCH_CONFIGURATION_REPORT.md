# BSIT Subject and Prerequisite Batch Configuration Report

**Date:** 2026-12-01  
**Status:** Batch source and preview/confirmation workflow implemented. Active database configuration and browser acceptance are pending because the configured database and web server are unavailable in this environment.

## Executive summary

The existing Super Admin **Subject & Prerequisite Management** page now includes a preview-first batch path for the 47 BSIT subject entries supplied in the request. The batch matches only existing exact code/title identities under an existing BSIT identity set effective 2025–2026. It does not create duplicate catalog subjects or curriculum identities, activate a curriculum, or create or change term offerings. Code/title and historical identity conflicts are skipped and shown for targeted review.

The batch dataset is taken from the complete tabular data in the user-provided prompt. The specifically named source file `BSIT-Curriculum-Revision-SY-2025-2026-Updated(6).docx` was not present in the workspace, attachment directory, Documents, or Downloads. A different earlier `Updated.docx` exists in the repository and an earlier 52-row CSV exists, but neither was silently substituted for the specified source. The report and interface identify the source as the user-supplied 47-row dataset; an authorized administrator must compare it with the actual official document before confirming.

No database connection could be opened (`SQLSTATE` driver error code 2002), and `localhost:80` did not accept a connection. Therefore no active database backup was created, no data was read or changed during this run, and the batch has not been committed. The included backup utility must be run successfully before the UI permits a batch confirmation.

## Pre-implementation audit

Reviewed these project implementation materials:

- `docs/STANDALONE_PREREQUISITE_MANAGEMENT_IMPLEMENTATION_REPORT.md`
- `docs/DIRECT_SUBJECT_PREREQUISITE_ASSIGNMENT_REPORT.md`
- `docs/STUDENT_PETITION_PREREQUISITE_INTEGRATION_IMPLEMENTATION_REPORT.md`
- `docs/PHASE_5_5_FINAL_PREREQUISITE_INTEGRATION_REPORT.md`
- `assets/database/curriculum/BSIT_CURRICULUM_VALIDATION_REPORT.md`
- Obsidian copies of the standalone prerequisite and direct subject assignment reports, plus prerequisite validation notes in `/home/kean/Documents/EVSU_Knowledge/04 - Development/`.

The existing architecture stores prerequisite edges against exact `curriculum_subjects` IDs and provides Super Admin confirmation through the standalone manager. Existing reports document 52 BSIT identity rows in curriculum ID 1 at the time of the previous read-only audit, all prerequisite states `UNVERIFIED`, no prerequisite edges, and historical code/title conflicts. That is historical audit information, not a fresh active-database observation for this run.

The repository's older curriculum CSV/docx has 52 entries and includes NSTP, Capstone, and Practicum records outside this batch. The new 47-entry dataset is separate and leaves those files and existing records untouched.

## Files changed

| File | Change |
|---|---|
| `assets/database/curriculum/BSIT_SUBJECT_BATCH_2025_2026.csv` | Added the exact 47 included entries from the request, with contact hours, units, semester/year placement, classification, and listed prerequisite codes. |
| `app/bsit_subject_batch.php` | Added dataset integrity checks, read-only exact-identity preview, conflict/program/relationship resolution, stale-preview protection, graph validation, backup verification, and one-transaction idempotent confirmation for eligible existing identities. |
| `superadmin/subject_prerequisite_management.php` | Integrated the preview and confirmation workflow into the existing standalone manager, with current/proposed values, prerequisite status, existing offerings, skipped conflicts, and excluded-subject display. |
| `assets/css/subject_prerequisite_management.css` | Added responsive styles for the batch preview and confirmation form. |
| `tools/backup_bsit_subject_batch.php` | Added a CLI full-database backup utility that keeps credentials out of command arguments, writes mode-0600 dump/temporary credential files, verifies the dump header and SHA-256, and prints the path/hash required by the confirmation form. |
| `tests/test_bsit_subject_batch_dataset.php` | Added database-free checks for dataset counts, exclusions, prerequisite references, self-edges, and cycles. |

No schema or migration file was changed. No PAOS, Accounting, payment, petition approval, or student OCR source file was changed for this batch task.

## Dataset accounting

The 47 included rows are distributed as follows:

| Scheduled year/term | Entries |
|---|---:|
| Year 1 — First Semester | 8 |
| Year 1 — Second Semester | 7 |
| Year 2 — First Semester | 8 |
| Year 2 — Second Semester | 8 |
| Year 3 — First Semester | 7 |
| Year 3 — Second Semester | 7 |
| Year 3 — Summer | 1 |
| Year 4 — First Semester | 1 |
| **Total** | **47** |

The source contains 24 subjects with at least one listed prerequisite and 27 proposed edges. Twenty-three entries have no prerequisite code listed; they appear in the preview as proposed no-prerequisite configurations and are only marked verified after the administrator explicitly confirms the source. No minimum grade is specified or inferred.

### Complete prerequisite relationship matrix

| Target subject | Listed prerequisite(s) |
|---|---|
| IT 123 — Human Computer Interaction | IT 133 |
| IT 143 — Computer Programming 2 | IT 133 |
| IT 213 — Data Structures and Algorithms | IT 133 |
| IT 233 — Object Oriented Programming | IT 143 |
| IT 253 — Platform Technologies | IT 143 |
| NET 01 — Introduction to Networking and Network Protocols: Fundamental, Concepts, and Services | IT 113 |
| IT 223 — Fundamental of Information Management | IT 213 |
| IT 243 — Quantitative Methods | IT 163 |
| IT 263 — Event-Driven Programming | IT 143 AND IT 233 |
| IT 283 — Fundamentals of Artificial Intelligence | IT 113 AND IT 153 |
| NET 02 — Routing, Switching, and Wireless Networks: Concept Configuration and Management | NET 01 |
| IT 313 — Advanced Database Systems | IT 223 |
| IT 333 — Data Mining and Analytics | IT 243 AND IT 283 |
| IT 353 — Systems Integration and Architecture | IT 263 |
| IT 363 — Information Assurance and Security | IT 253 |
| IT 373 — Web Systems and Technology | IT 263 |
| IT 383 — Integrative Programming and Technologies | IT 233 |
| NET 03 — Enterprise Networking Security and Automation | NET 02 |
| IT 323 — Project Management for IT | IT 313 |
| IT 353A — Virtualization and Cloud Platforms | IT 353 |
| IT 363A — Information Technology Strategy | IT 363 |
| IT 373A — Innovation and Technopreneurship | IT 373 |
| IT 383A — Mobile Application Development and Emerging Technologies | IT 383 |
| IT 413 — System Administration and Maintenance | NET 03 |

The confirmation form requires the administrator to verify that multiple listed subjects are AND prerequisites, not co-requisites. The relationship is not written from the batch unless that confirmation is checked.

### Excluded subjects

The dataset and batch update set exclude NSTP 113, NSTP 123, IT 303A, IT 433, and IT 426. The preview labels them as excluded and preserves any existing records, relationships, offerings, and academic records.

## Identity conflicts and update rules

The preview matches by normalized exact **code and title**, within the selected existing BSIT identity set. It also requires the prerequisite identities to resolve inside that same set and checks the subject-to-program mapping. No global `subjects` title is overwritten, and no catalog or curriculum subject is inserted. Only a curriculum with effective academic year `2025-2026` can be selected.

An identity is held for targeted review if the code exists with a different title, the exact identity is duplicated, the code is ambiguous across BSIT identity sets, a program mapping is missing, or a listed prerequisite identity cannot be resolved. Known historical title conflicts remain distinguishable, including IT 323, IT 333, IT 353, IT 353A, IT 363A, IT 373A, IT 383A, IT 393, and IT 303. The actual current row-by-row conflict status was not observed because the database was unavailable.

On confirmation, only conflict-free rows are updated in one transaction. The code updates curriculum-scoped source values, year/semester/classification, exact prerequisite edges, identity review state, and prerequisite verification state. It preserves the curriculum activation state. The batch only reads term offerings; it does not create or change offerings, enrollment records, petitions, or student grades. The preview hash and database row locks prevent applying a stale preview. Re-running an unchanged batch produces the same definitions and edge set without duplicates.

## Database backup and impact

The new CLI utility is:

```text
php tools/backup_bsit_subject_batch.php
```

It creates an uncompressed SQL dump in the system temporary directory and prints its SHA-256. The confirmation handler checks the file is fresh, private to `/tmp`, has the expected filename, matches the submitted digest, and includes the configured database marker, curriculum/prerequisite table definitions, and user data. The administrator enters that exact path and digest in the preview form. No confirmation proceeds without it.

**Backup result in this run:** not created or verified because the database connection is unavailable.  
**Database result in this run:** no records inserted, updated, skipped by execution, or committed; the batch is not configured in the active database.  
**Schema impact:** none; no migration is required by this implementation.

## Petition, OCR, PAOS, and Accounting compatibility

The existing petition flow continues to consume the same exact subject identity and prerequisite tables. The batch does not write petition offerings, so student search availability remains governed by existing term offerings, enrollment, petition windows, regular-offering rules, and eligibility checks. Historical OCR evidence stays attached to its existing identity; no OCR result is verified by this feature.

The batch code does not modify PAOS or Accounting. It stores source lecture/lab/unit values in the existing curriculum-specific subject definition table and deliberately leaves actual term offering and financial formula inputs unchanged. No mixed lecture/lab multiplier is inferred.

No actual student subject search, prerequisite UI, OCR upload, or petition submission could be exercised because the XAMPP web server and configured database were unavailable. No Super Admin screenshots were captured.

## Test results

| Check | Result |
|---|---|
| `php tests/test_bsit_subject_batch_dataset.php` | **Passed:** 47 entries, 24 prerequisite-bearing subjects, 27 edges, 23 no-listed-prerequisite rows, excluded subjects, valid references, no self-edges, and an acyclic source graph. |
| `php -l` on batch service, Super Admin page, and backup utility | **Passed.** |
| Existing petition grade/OCR unit tests | **Passed** in the current worktree; these cover parser behavior only, not actual screenshots or live server OCR. |
| `php tests/test_paos_financial_computation.php` | **Passed** for the existing database-free financial calculation, snapshot/text, and synthetic PDF checks. |
| `php tests/test_curriculum_note_scope_rules.php` | **Passed:** 11 applicability scope rules. |
| Authenticated Super Admin preview/confirmation, database idempotency, student petition, OCR, and offering checks | **Not run:** no database connection and no local web server. |
| Full PAOS/Accounting database workflow regression | **Not run:** requires an isolated migrated database. No PAOS/Accounting source was changed. |
| Backup generation/hash verification | **Not run:** database unavailable. |
| Before/after Super Admin screenshots | **Not captured:** application could not be opened. |

## Remaining requirements and status

1. Supply the specifically referenced `Updated(6).docx` or confirm that the complete user-provided 47-row table is the authorized source of record. The prompt dataset is encoded, but the file-level source comparison and page references remain unverified.
2. Start/configure the intended XAMPP/MariaDB environment and confirm the database name/schema. The current read-only connection check failed with error code 2002.
3. Run `php tools/backup_bsit_subject_batch.php`, verify its output, review the Super Admin preview, resolve identity conflicts, then have an authorized academic administrator confirm the source, no-prerequisite rows, and prerequisite AND semantics.
4. Run the isolated database and authenticated browser acceptance suite, including repeated batch execution, exact conflict skips, historical record preservation, petition search/eligibility, OCR, and PAOS/Accounting regression.

**Final status: implementation prepared; active data configuration is incomplete and must not be described as passed.** The batch feature is guarded for explicit Super Admin confirmation and a verified pre-change backup, but no production or test-database records were changed in this run.
