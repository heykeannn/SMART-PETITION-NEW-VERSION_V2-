# EVSU Portal Desktop and Mobile OCR Implementation Report

**Date:** 2026-12-01  
**Status:** Source changes and synthetic parser tests are complete. Live OCR and authenticated application acceptance remain pending.

## Objective and scope

Enhance the existing petition grade-evidence check to understand EVSU portal screenshots, including desktop screenshots, mobile screenshots captured with Desktop site enabled, and long screenshots. Preserve the student's original upload and existing server-side petition eligibility, review, duplicate-prevention, authentication, and CSRF rules. OCR remains preliminary; staff review remains authoritative.

The supplied attachment contained the implementation prompt only. It did not include the three referenced portal screenshots as image files. No actual student screenshot was used or added to the repository.

## Confirmed root cause

The previous image OCR path ran Tesseract in TSV mode but immediately reduced its word boxes to plain sequential lines. `petition_record_match()` then accepted a single physical line only when it appeared as `subject code — subject title — grade`. EVSU's grade table uses the order **Grade | Comp. | Code | Sec. | Description**. The previous parser therefore missed the subject/grade relationship, could not use column alignment to distinguish adjacent rows, and could not associate repeated attempts with their table terms. It also had no account-name or program consistency result for screenshot evidence.

## Implementation changes

| File | Change |
|---|---|
| `app/petition_grade_record.php` | Added TSV bounding-box parsing; table header/column detection; position-based grade, code, section, and description reconstruction; title continuation handling; exact normalized code checks; multiple attempt and historical term extraction; profile-name and program consistency states; confidence metadata; private temporary image preprocessing; and explicit OCR-unavailable errors. Preserved the text-PDF matcher and `INC` interpretation. |
| `app/apply_petition.php` | Routes image evidence through the position-aware parser using the authenticated server-side profile. Refuses a screenshot grade check when the visible account name is mismatched or absent, while returning the extracted consistency state for display. Saves extraction metadata in the session-bound receipt. PDF checking keeps the prior text path. |
| `app/petitions.php` | Persists the preliminary OCR metadata with the existing audit log and marks the document OCR lifecycle `processed`. The document's academic review status remains `pending`; no OCR result is written as a verified academic record. |
| `student/student_apply.php` | Added concise desktop and mobile screenshot instructions and display fields for attempts, historical term, section, account name, name consistency, program, profile-picture review, confidence, and academic review status. |
| `assets/js/student_upload_progress.js` | Displays successful extraction metadata and identity rejection results while retaining the existing real-byte upload progress, ETA, cancel, retry, processing, and server-confirmed response behavior. |
| `tests/test_petition_portal_tsv.php` | Added anonymized synthetic TSV regression fixtures for positional table parsing and screenshot consistency states. |

## Recognition methodology

Image inputs are read through Tesseract TSV (`--psm 11`). TSV word boxes retain page, row, horizontal position, confidence, and text. The parser identifies table headers and divides each row using their measured centers, including an empty Comp. column, then assembles code, section, description, and the grade cell to the left of the code. A wrapped title may continue into a nearby line only when no next subject-code row or table header intervenes.

Subject-code comparison removes spacing and harmless punctuation/asterisk annotations while preserving alphanumeric suffixes. Thus `IT253` can match `IT 253`, while `IT 353` cannot match `IT 353A`. A matching code with an incomplete or conflicting description is rejected. A neighboring row's grade is not used as the selected subject's grade.

Term and year context is collected from headings in document order and attached separately to each detected attempt. The requested petition term remains sourced from the selected form fields and is not replaced by a historical grade term. Repeated exact subject rows are returned as separate attempts; the app does not choose one grade for the student.

Small images are upscaled when within the processing bounds, converted to grayscale, and contrast-adjusted on a copy inside a temporary directory with mode `0700`. The uploaded source is not altered and is stored through the existing private upload path. OCR confidence is informational and never treated as institutional verification. OCR is run on the whole screenshot because no stable portal crop coordinates could be established without the referenced screenshots.

## Identity and visual review

The authenticated student's first, middle, and last name and registered program are read server-side. Name matching normalizes case and whitespace and supports a partial visible name; partial matches require academic review. A detected different name blocks the screenshot check. A missing name is shown as **Account name not detected** and blocks the check until the student supplies a screenshot with that account context. The detected account-name text and consistency state are shown to the student and included in the protected audit detail on submission.

The portal interface and registered program are also checked against OCR text. The parser does not perform facial recognition, face embeddings, or biometric comparison. It cannot reliably determine that a profile picture is present from OCR alone; it therefore always reports **Visual review required**. This prevents a false claim that a profile image or identity has been verified.

## Persistence and database impact

No schema migration or database schema change was made. On submission, the existing `petition_documents.status` remains `pending`; only its existing `ocr_status` becomes `processed`. The existing `audit_logs.details` text stores the OCR result, detected name/state, attempt list, confidence, evidence document ID, SHA-256, and `pending_authorized_academic_review` lifecycle label. The original evidence remains in the configured private storage and keeps its SHA-256 reference.

No petition grade, prerequisite completion, enrollment state, or verified academic record is created or updated from OCR. The new submission still passes through existing server-side eligibility checks, duplicate prevention, private storage, transaction handling, and authorized staff review. Historical records are not changed.

## Security and policy safeguards

- Existing MIME, 5 MB, 24 megapixel, and PDF page-count limits are retained.
- Tesseract calls remain bounded by timeout and memory/file-size limits; the configured executable must exist or the app returns an explicit unavailable response.
- Temporary preprocessing files are private and removed after OCR. The submitted source file is preserved.
- The OCR receipt remains tied to the authenticated student, exact selected subject/curriculum identity, requested term, and source-file SHA-256.
- A mismatch or missing account name does not create a valid grade-check receipt.
- Multiple attempts, partial name matches, and ambiguous or absent historical terms require review. No grade is auto-selected for a repeated attempt.
- `INC` remains Incomplete and is never mapped to Failed. Other grade interpretations still use the existing configured policy and unknown grades remain awaiting academic interpretation.
- No eligibility rules, prerequisite rules, PAOS, Accounting, payment computations, or stakeholder approval workflows were changed by this implementation.

## Test results

| Check | Result |
|---|---|
| `php tests/test_petition_portal_tsv.php` | **Passed.** Synthetic fixtures cover grade-before-code, empty Comp., section association, wrapped description, case/whitespace name normalization, partial/full/mismatched/missing name states, program mismatch, exact/suffixed codes, conflicting/truncated titles, multiple attempts with distinct historical terms, missing term, and `INC`. |
| `php tests/test_petition_grade_record.php` | **Passed.** Legacy text-row behavior, configured/unmapped outcomes, ambiguity rejection, and `INC` handling. |
| PHP syntax checks for changed PHP files | **Passed.** |
| `node --check` for student petition and upload scripts | **Passed.** |
| `php tests/test_paos_financial_computation.php` | **Passed.** Financial arithmetic, PAOS text/snapshot, and synthetic PDF checks. |
| `php tests/test_curriculum_note_scope_rules.php` | **Passed.** Eleven isolated applicability rules. |
| `git diff --check` for changed source/test files | **Passed.** |
| Real Tesseract recognition against desktop/mobile/long screenshots | **Not run.** `/usr/bin/tesseract` is absent in this host, and the reference screenshot image files were not present in the supplied attachment. |
| Authenticated XAMPP browser, upload, persistence, submission, and mobile viewport checks | **Not run.** `http://localhost/SMART-PETITION-BACKUP/student/student_apply.php` could not connect because no local web server was listening. No authenticated disposable XAMPP database was available. |
| Full PAOS/accounting workflow and database regression suites | **Not run.** They require an isolated migrated database; none was configured. No PAOS or Accounting source file was changed for this task. |

The TSV tests exercise parser fixtures and do not claim that screenshots have been recognized by a live OCR engine. No screenshot or browser acceptance screenshots were generated.

## Remaining limitations

1. The code has not been exercised against the actual portal layouts because the referenced screenshots were not attached and local Tesseract is unavailable. Header labels, term typography, name placement, and program placement must be validated against authorized reference screenshots.
2. The app currently retains a 24 megapixel image safety ceiling, 5 MB upload limit, and three-page PDF limit. These are processing/security limits, not target screenshot dimensions.
3. OCR uses whole-image segmentation. Selective region OCR was not introduced because no verified screen coordinates or screenshot samples were supplied.
4. The name/program checks depend on OCR-visible text. Profile-picture presence is deliberately deferred to human visual review.
5. The protected audit log now contains OCR metadata, including detected account-name text. Retention and access continue to follow the existing audit-log access and institutional retention controls.
6. The PDF path still uses the prior text-based matching flow; the new grade-before-code positional parser currently applies to image uploads.

## Implementation status

**Partially implemented; awaiting live acceptance.** Source changes and anonymized parser tests are complete. Do not treat this report as evidence that desktop, mobile, long screenshot, live Tesseract, authenticated upload, database persistence, or full workflow acceptance has passed. Final acceptance requires an approved reference-image set, a host with configured Tesseract, and an authenticated disposable XAMPP/database environment. No production database migration or record write was performed during implementation.
