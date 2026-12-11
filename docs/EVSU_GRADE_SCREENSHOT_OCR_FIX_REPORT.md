# EVSU Grade Screenshot OCR Fix — Implementation and Verification Report

**Date:** 2026-12-02  
**Project:** `/opt/lampp/htdocs/SMART-PETITION-BACKUP`  
**Test application:** `http://127.0.0.1:8081/` using the isolated test database and private storage  
**Status:** Code and OCR fixture verification passed. Authenticated browser acceptance is **not verified**, so this task is not declared complete.

## Confirmed failure stage

The supplied portal screenshot was associated with POST requests to `student/student_apply.php` that returned HTTP 422 after the browser reported 100% transfer. The 124-byte response matched the application’s “screenshot could not be read” domain error from `petition_image_tsv()`. The request therefore passed file upload and server file validation and failed during server-side OCR, after transfer. It was not a network upload failure.

The former OCR process wrapper sent stderr to `/dev/null` and retained no subprocess diagnostics, so the historical low-level reason (for example, timeout versus process exit) was not recorded and cannot be reconstructed. The wrapper now emits only a safe stage name and exit status for OCR process failures; it never logs image contents, OCR text, filenames, credentials, or student details.

A separate parser defect was reproduced with the same image: Tesseract split header cells across adjacent TSV rows, while the parser expected a single line. The first table is also cropped above its visible header. A second issue was duplicated OCR grade tokens. These caused readable rows to be rejected even when the OCR engine returned TSV output.

## Changes made

- `app/petition_grade_record.php`: bounded image preprocessing now scales up to the 40-megapixel work limit, converts to grayscale and adjusts contrast; Tesseract uses table-friendly PSM 6. TSV words are clustered by vertical geometry, headers can span nearby OCR lines, cropped first tables reuse the visible column template, duplicated grade tokens use confidence only when the margin is decisive, and rows are extracted independently. Numeric semester labels are accepted only when explicitly introduced by “Sem”; missing academic year or semester stays blank. Code and title are both required to match the selected identity; OCR results remain pending review.
- `app/apply_petition.php`: a valid image whose extraction fails returns an upload-complete/manual-review state instead of an upload-failed response. A detected program conflict still fails closed. This path does not mark academic records verified.
- `student/student_apply.php`, `assets/js/student_upload_progress.js`, `assets/js/student_apply.js`, and `assets/css/student_apply.css`: separate transfer, reading/extraction, extraction-completed, and manual-review states; show extracted rows; provide editable transcription fields beside a local preview/link to the original file; revoke temporary browser object URLs when the file changes.
- `app/petitions.php`: manual transcription is bound to the exact selected subject identity and validated code/title/grade. Final submission still rechecks the existing server-side offering, verified enrollment, prerequisites, and eligibility. Documents remain pending; manual OCR lifecycle is recorded as failed, with an audit event explicitly labeling the transcription unverified. It does not write student subject completion or prerequisite verification.
- `department_head/view_petition.php`: shows the unverified transcription beside the document to the already-authorized Department Head reviewer, with an explicit instruction to verify against the original evidence.
- `tests/test_petition_portal_tsv.php`: regression coverage for split headers, blank Comp. cells, cropped first-table rows, explicit numeric semester labels, missing-term preservation, multiple attempts, decimal grades, and same-code/different-title identity protection.

The original uploaded evidence is never modified. Temporary OCR derivatives are private, short-lived files and are deleted after processing. No migration or database schema change was made. No changes were made to Curriculum Management, PAOS, Accounting, payments, or approval decisions.

## OCR results on the supplied image

The image was processed locally and again through the isolated test application’s copy of the updated OCR code. Aggregate results only are recorded here to avoid reproducing private student academic details.

- **18 of 18** readable grade/code rows were extracted across the three visible semester tables.
- The top eight rows are above their table’s visible heading. Their academic year and semester remained blank; no term was inferred.
- Rows with visible term headers received context only from OCR text explicitly present in the screenshot.
- Decimal grades, including 5.0, were retained as text. Unmapped grade interpretation remains “Awaiting academic interpretation.”
- Every extracted row and the selected subject match remain pending authorized academic review. OCR does not establish completion or petition eligibility.
- The selected row matched the requested subject by code and title. A code-only match is rejected, including a same-code/different-title case.

## Verification results

**Passed:**

- PHP syntax checks for all changed PHP files.
- JavaScript syntax checks for `student_apply.js` and `student_upload_progress.js`.
- `php tests/test_petition_grade_record.php`.
- `php tests/test_petition_portal_tsv.php`, including the new split-header/cropped-table fixture.
- Real-image OCR replay in the isolated test app copy: 18 readable rows, no invented term for the cropped top table, and review-required status.
- SHA-256 comparisons for the OCR parser, upload controller, and progress script between the project and isolated test copy matched exactly:

| File | SHA-256 (project and isolated copy) |
|---|---|
| `app/petition_grade_record.php` | `b4d1759baf3ba7cbb04c3a75640dc5ba138fe4930617b65d928a1bc9b68e7ee4` |
| `app/apply_petition.php` | `a77bc0762447210ac166fe62b93ca1d819d3f22a11456417ba86283946132df1` |
| `assets/js/student_upload_progress.js` | `cffc97d78079aa50ac5e81b0c8e70faa05234a542fbee11a9e96de72c8c04c3c` |
| `app/petitions.php` | `31155e1099d048694cc000f5e7512a54e331595ea7b1b02c33b50cef9e884c02` |
| `student/student_apply.php` | `5e143b3466f1bd3d355f734bd427368ce8825aa20031743fade69b55abbdbd7d` |
| `assets/js/student_apply.js` | `ee23d48fdf38892e39ec9ac9642c37778b6f5b106c2b710b02fed79ff230e227` |
| `assets/css/student_apply.css` | `65dde47c615216d6952d016a7f6e2a6fd5eeeb4e886474da1cf0079ee470013d` |
| `department_head/view_petition.php` | `0f48aa2dd4b289b3e748e5beea65e194b14db77b9545d9751f6ab6efe3d84c10` |

**Not verified:**

- Authenticated Playwright workflow, including actual upload progress, editing/submitting a manual transcription, persisted pending evidence after reload, and reviewer display. The available isolated Playwright context still showed the Signup page after the user replied “signed in”; no authenticated session was present to test. Credentials were not requested or used.
- No authenticated workflow screenshot could be captured. The only screenshot included is a sanitized view of the isolated Signup page, which records the authentication blocker and contains no student information: [EVSU_OCR_isolated_signup_sanitized.png](screenshots/EVSU_OCR_isolated_signup_sanitized.png).
- Database persistence and no-eligibility side effects could not be confirmed through the authenticated application because that browser prerequisite was unmet. Code inspection confirms the manual path leaves the document pending and the existing server eligibility check remains required, but this is not a substitute for a live transaction test.

## Privacy, limitations, and completion state

The supplied screenshot contains student-identifying information and grades. It was used only for local OCR validation and was not copied into this repository, report, logs, screenshots, or Obsidian. The report and screenshot are sanitized.

Live authenticated acceptance remains outstanding. In particular, manual transcription persistence, evidence reload, and Department Head display still require authenticated Playwright verification in the isolated application. The user should sign in in the same isolated Playwright tab at the test URL above; no credential should be sent through chat. Until those checks pass, this report records an incomplete verification state.
