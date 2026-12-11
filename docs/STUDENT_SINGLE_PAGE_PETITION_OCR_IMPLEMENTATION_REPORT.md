# Student Single-Page Petition and OCR Implementation Report

**Status: tested in isolation; production activation pending.**

## Implementation Summary

The student application is presented as one vertically arranged form with five grouped sections: Petition Information, Academic Grade Evidence, Detected Academic Information, Prerequisite Requirements, and Final Submission. The page has one final Submit Petition action. The five-step navigation, progress indicator, back/continue controls, and student-entered petition reason fields are absent from the page and its application JavaScript.

The selected subject and petition term drive the prerequisite summary and eligibility state. Grade evidence is checked against the exact selected subject before submission. Successful OCR matching is shown as pending authorized review; it does not mark the record institutionally verified.

## Modified and added files

- `assets/css/student_apply.css` — single-column section styles and responsive card.
- `.env.example` — OCR executable and optional official grade map configuration.
- `tests/test_petition_grade_record.php` — exact-row matching and grade interpretation regression tests.
- [student/student_apply.php](../student/student_apply.php) — single-page application sections, grade upload, detected fields, prerequisite evidence controls, and final submit action.
- [assets/js/student_apply.js](../assets/js/student_apply.js) — subject and term selection, prerequisite display, eligibility messaging, and form state.
- [assets/js/student_upload_progress.js](../assets/js/student_upload_progress.js) — XHR progress, file name and size display, cancel, retry, grade-record check, and final submission upload.
- [app/apply_petition.php](../app/apply_petition.php) — authenticated upload/check and submission request handling.
- [app/petition_grade_record.php](../app/petition_grade_record.php) — upload validation, server-side text extraction, exact subject-row matching, and configured grade interpretation.
- [app/petitions.php](../app/petitions.php) — server-side eligibility, checked-file receipt validation, duplicate prevention, transactional petition/document persistence, and audit logging.

## Previous and Updated Workflows

The previous workflow was a five-step wizard with classification, a reason dropdown, explanation and conditional self-declared grade. The current flow keeps all required fields on one page: choose the academic year and semester, select an eligible subject, upload a grade record, review the detected information and applicable prerequisite status, then submit when the server-derived requirements are satisfied.

The prerequisite evidence controls remain part of the same page and are shown only when a prerequisite needs evidence. Existing verified evidence is considered by the eligibility service; submitted evidence remains pending until an authorized reviewer records an outcome.

## OCR Integration

The server validates uploaded files by detected MIME type and size, allowing PDF, JPEG, and PNG. PDFs are limited to three pages; server text extraction uses PDF text extraction first and OCR for scanned pages or images. The matcher requires a unique row containing the exact selected subject code, title, and a grade on that row. It rejects missing or ambiguous matches and asks the student to upload a clearer record or contact the academic office.

Grade interpretation uses the configured `PETITION_GRADE_OUTCOMES` mapping. `INC` maps to **Incomplete**, not Failed. Unmapped grades remain **Awaiting academic interpretation**. A successful match creates a session-bound receipt tied to the student, selected subject identity, term, and file SHA-256. Final submission verifies that receipt and the same uploaded file. The displayed review status remains pending authorized review.

## Database Impact and Security

No new migration or production schema change was made. Historical petition reasons and records are preserved. New submissions pass `NULL` for the existing optional reason and declared-grade fields; no reason or academic result is fabricated.

The existing backend flow retains authentication, CSRF form protection, server-side file checks, authenticated-program subject eligibility, exact subject/term matching, prerequisite eligibility enforcement, duplicate petition checks, transaction handling, private document storage, and audit logging. A manipulated client-side eligibility state does not bypass `save_petition()` validation. No PAOS, accounting, payment, or approval code was changed for this task.

## Validation and test results

Authenticated Chromium and HTTP tests ran against a disposable clone of the subject-search fixture with migration 027 applied. A separate disposable schema-26 clone was used for the approval workflow suite. No production records were changed.

| Check | Observed result |
|---|---|
| Single page and responsive layout | Five sections visible together; no reason or navigation controls. No horizontal overflow at 390 × 844 or 1280 × 800. |
| Grade extraction | Text PDF, scanned PDF, JPEG and PNG returned IT 200, its title, 1.50 and the term. The adjacent subject’s 5.00 was ignored. |
| Invalid evidence | Wrong subject, unreadable blank image and invalid PNG rejected. Parser tests also rejected duplicate matches, missing grades, multiple grades and partial codes. |
| Grade policy | `php tests/test_petition_grade_record.php` passed with an isolated test mapping for passing/failing grades; INC remained incomplete even with a conflicting mapping. Unmapped numeric grades required interpretation. |
| Upload UX | Throttled Chromium upload showed intermediate byte progress; Cancel interrupted transfer, Retry completed it and enabled submission. |
| Server controls | Missing CSRF returned 419. Substituting file bytes after preview failed. A direct POST with matching evidence for a prerequisite-blocked subject was refused. |
| Eligible and duplicate submissions | Eligible submission redirected to My Petition and stored the private file. Re-checking and submitting again returned the active-petition duplicate message. The new pending row had NULL reason and NULL declared grade. |
| Integration | `test_paos_financial_computation.php` passed. `test_paos_full_workflow_regression.php` passed all 42 checks including five approval records and six PDF revisions. |
| Syntax | PHP lint for the changed page/services and Node syntax checks for both application scripts passed. |

## Deployment requirements and limitations

- The inspected active database allows NULL reason but still requires a declared grade. Apply the repository’s existing **migration 027** through the authorized deployment process before enabling submission. The test migration was run only on a disposable copy.
- PDF support uses local Poppler utilities. Screenshots and scanned PDFs require a server-side Tesseract executable with English data (`PETITION_TESSERACT`). Tests used a privately unpacked Tesseract 5.3.4; no system-wide installation or production configuration change was made. The command wrapper uses Linux `timeout` and `prlimit`.
- No official numeric grade map was present. `PETITION_GRADE_OUTCOMES` accepts the academic office’s exact grade mappings; unknown grades remain pending interpretation. The test map is not a deployment policy. A grade interpretation alone does not determine petition eligibility.
- The matcher expects a unique code/title/grade row. Wrapped rows, extra numeric columns, uncertain OCR words or mixed PDF layouts may require a clearer excerpt or authorized review. The grade file is uploaded once for preview and again at submission, where its bytes must match. Preliminary academic information is shown to the student; the original document is retained for review.

**Final status:** implemented and acceptance-tested in isolation. Production activation requires migration 027 and host OCR configuration.
