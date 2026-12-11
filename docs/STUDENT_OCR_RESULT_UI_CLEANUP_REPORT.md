# Student OCR Result UI Cleanup Report

**Date:** 2026-12-02  
**Status:** Implemented and verified with authenticated Playwright in the isolated test application.

## Summary

The student-facing **Detected Academic Information** section now shows only information for the selected petition subject: subject code and title, grade, academic year, semester, section, academic program, OCR confidence, and academic review status. Matching attempts are summarized only when the OCR result contains more than one attempt for that selected subject.

The full OCR row table and student-facing parser, identity, and profile diagnostics were removed from the rendered page. OCR records remain in the response and existing secure processing and authorized-review workflow. The separate **Prerequisite Requirements** section and its eligibility behavior remain intact. No OCR, parsing, matching, confidence, database, or academic policy code was changed.

## Modified files

- `student/student_apply.php` — reduced the result fields to the requested academic information and removed the full OCR table markup.
- `assets/js/student_upload_progress.js` — renders the selected-subject summary, presents multiple matching attempts when needed, and uses readable review messages. It does not discard `detected_rows` from the server response or alter submission eligibility.
- `assets/css/student_apply.css` — added spaced, maroon-accented summary cards and a single-column layout for narrow screens.
- `docs/STUDENT_OCR_RESULT_UI_CLEANUP_REPORT.md` and its Obsidian copy — this report.
- Before and after screenshots are listed below. Identical copies are in the Obsidian development directory's `screenshots/` folder.

## Before and after

- [Before: full extracted rows and internal review labels](./screenshots/student-ocr-result-ui-before.png)
- [After: selected-subject information only](./screenshots/student-ocr-result-ui-after.png)

Both screenshots contain synthetic test data only. The before screenshot shows the previous table rendering, including unrelated rows and internal row statuses. The after screenshot shows the selected subject summary.

## Authenticated Playwright acceptance results

Tests used the isolated application `SMART-PETITION-BACKUP-TEST` and database `evsu_petition_e2e_test_20261202`. The synthetic student authenticated through the actual application login and password-recovery screens. The test application's files and temporary SMTP configuration were restored after testing; no main-system academic records were written.

| Check | Actual result |
|---|---|
| Screenshot upload and engine | Passed. The student upload returned HTTP 200 and identified `PaddleOCR PP-OCRv5 Mobile`; it did not use the Tesseract fallback. |
| Selected-subject extraction | Passed for synthetic target `SYN-OCR200`: grade `2.00`, academic year `2025-2026`, semester `Second Semester`, and confidence `98.6%` (estimate). The section was not identified in the fixture and is displayed as “Not identified.” |
| Backend records retained | Passed. The PaddleOCR response still contained all three extracted candidate rows. The student interface rendered only the matching target subject. |
| Hidden diagnostics | Passed. No full OCR table, raw statuses such as `incomplete_or_ambiguous`, profile-picture review, subject-match diagnostics, or manual correction panel appeared in the student result section. |
| Prerequisite section | Passed. The separate prerequisite list remained visible and showed the synthetic prerequisite `SYN-0CR100` as verified passed. |
| Upload and processing states | Passed. Playwright observed transfer progress reaching 100%, followed by the separate “Upload complete. Processing your file...” state and then extraction completion. |
| Academic validation | Passed. With the selected subject eligible, its prerequisite verified, and a matching grade result, the existing submit control became enabled. Clearing the selected subject disabled submission again. No eligibility code or rules were changed. |
| Responsive layout | Passed at 390px viewport width: the summary changed to one column and the document had no horizontal overflow. |

The uploaded image was an explicitly labeled synthetic portal screenshot, processed locally. It was not an institutional transcript or a real student's grade record. The selected-subject extraction response contained three rows, while the visible summary contained only the target row. The original evidence and internal row data remain available to the existing authorized academic-review workflow.

## Remaining limitations

- The test fixture intentionally left its section value unreadable to the existing parser; the UI correctly showed “Not identified.” OCR and parser behavior were not changed to fill it in.
- This browser run contained one matching attempt for the selected subject. The UI retains the existing `attempts` array and renders all matching attempts when more than one is returned, but a multiple-attempt result was not part of this acceptance image.
- The displayed OCR confidence remains an estimate, not an academic verification. Verification and eligibility continue to depend on the existing authorized academic workflow.

## Hash verification

The project and Obsidian report copies were written identically. Their matching SHA-256 value is recorded for both paths in [the checksum manifest](./STUDENT_OCR_RESULT_UI_CLEANUP_REPORT.sha256). The screenshot hashes are:

- Before: `94a5976289f0c1e68a9d2d44661220fc011393c834aa7244781fd7c7c5419e59`
- After: `fb876f60cb718d8a409bdca29576495d0e808336463e321dcc48a9511b195b28`

The manifest is generated after the report is finalized because a report cannot contain a stable hash of its own bytes.
