# Student OCR Manual Review UI Removal

## Changes

| File | Change |
| --- | --- |
| `student/student_apply.php` | Removed the manual correction panel, evidence preview and link, and all manual transcription fields. Kept the petition term selectors. The detected-information section and its table start hidden. |
| `assets/js/student_apply.js` | Removed the manual-transcription readiness branch. The submit button still requires both the server-provided subject eligibility flag and a successful grade check. |
| `assets/js/student_upload_progress.js` | Replaced the old transcription prompt with guidance to upload a clearer screenshot or contact the academic office for authorized review. Displays extracted rows only when returned, preserves summary-only results, and keeps submission locked for incomplete, ambiguous, or rejected checks. Existing XHR upload progress and processing feedback remain in place. |
| `assets/css/student_apply.css` | Removed the panel, preview, and manual input layout styles. |

This was a student frontend change. No OCR engine, endpoint contract, storage, database, existing evidence or manual-review records, prerequisite policy, PAOS, Accounting, payment, or approval workflow was changed.

## Test results

| Check | Actual result |
| --- | --- |
| PHP lint (`php -l student/student_apply.php`) and isolated template render with `E_ALL` | Passed; no PHP diagnostics. |
| JavaScript syntax (`node --check` for both changed scripts) | Passed. |
| Browser: page loads before evidence is selected | Passed. No manual correction markup, preview, fields, or empty table headers; submission disabled. |
| Browser: PNG and PDF sent via the existing multipart XHR | Passed. The browser displayed processing at 100% uploaded and kept submission disabled while awaiting the response. No manual transcription fields were sent. |
| Browser: successful extraction | Passed. The result row showed the detected subject and grade; the status indicated pending authorized review. A PDF-style summary without rows displayed its fields without an empty table. |
| Browser: incomplete and ambiguous extraction | Passed. The legacy transcription instruction was not shown. With no records, the results section stayed hidden; with ambiguous records, the rows remained visible for reference but submission stayed disabled. |
| Browser: rejected identity check and unmet prerequisite | Passed. An identity rejection kept submission disabled; successful extraction did not enable submission for a subject flagged ineligible. |
| Browser: change of subject or removal of evidence | Passed. Old results cleared and submission was disabled. No uncaught JavaScript exceptions across the browser checks. |

## Screenshots

These captures use fictional student evidence and fixture responses, not live academic records.

**Successful extraction — detected row visible; verification still pending.**

![Successful extraction](screenshots/student-ocr-extracted.png)

**Incomplete extraction — short guidance, no manual panel or empty table headers.**

![Incomplete extraction](screenshots/student-ocr-incomplete.png)

## Limitations

The Chromium checks used the PHP page template with fixture data, the project JavaScript and CSS, and a loopback endpoint that returned representative OCR responses. They did not run either OCR engine, require a live student account, write to the database, submit a real petition, or re-test private storage and staff review. Ongoing PaddleOCR acceptance testing was not touched.

The grade check does not permanently file unreadable evidence for review. The guidance directs the student to the academic office rather than claiming that a review request was created. The separate prerequisite evidence submission path was left in place.

## SHA-256 verification

The report was copied byte-for-byte to `/home/kean/Documents/EVSU_Knowledge/04 - Development/`. A companion `STUDENT_OCR_MANUAL_REVIEW_UI_REMOVAL_REPORT.sha256` manifest in each directory records the SHA-256 of this report and both screenshots so the copies can be verified without embedding the report's own digest in its contents. Run `sha256sum -c STUDENT_OCR_MANUAL_REVIEW_UI_REMOVAL_REPORT.sha256` from either directory.
