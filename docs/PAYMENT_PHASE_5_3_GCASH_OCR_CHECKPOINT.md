# Payment Phase 5.3 — GCash Receipt Upload and Local OCR Validation Checkpoint

Date: 2026-12-09 (Asia/Manila)
Scope: Phase 5.3 only (student GCash receipt upload + server-side OCR reference validation)
Status: **COMPLETE / VERIFIED**

## Summary

Phase 5.3 extends the existing Phase 5.2 student GCash modal with a secure receipt
upload and strict server-side OCR validation. The receipt is processed locally with
Tesseract; nothing is sent to an external OCR service. The server extracts the GCash
transaction reference from the receipt, preserves leading zeros, and compares it with
the reference the student typed.

`Submit Payment` is enabled only after a successful server validation, and only for the
exact receipt/reference pair that was validated. Changing the reference or choosing a
different receipt immediately clears the validation result and disables submission.
Pressing `Submit Payment` in Phase 5.3 repeats the server checks and returns
`persisted: false`; **no payment record is created**. Final persistence and the
Pending Verification status remain Phase 5.4 work.

PayMongo and Maya remain disabled. Cashier and Accounting were not modified.

## Requirements and results

| Requirement | Result |
|---|---|
| Reuse the existing Student GCash modal | Pass (Phase 5.2 modal retained, fields enabled after settings load) |
| Secure receipt upload | Pass (type/size/dimension checks, decode + re-encode, private temp dir 0700, cleaned in `finally`) |
| Local receipt processing only | Pass (Tesseract `eng`, poppler for PDF; no network OCR call) |
| Server extracts the GCash reference from the receipt | Pass (label-anchored TSV extraction, confidence gated) |
| Compares with the manually entered reference | Pass (exact string compare; mismatch returns the OCR value for the student) |
| Leading zeros preserved | Pass (references handled as strings end to end; test uses `0001234567890`) |
| Validation result displayed in the modal | Pass (inline status with neutral/valid/error styles, `aria-live`) |
| Submit disabled without receipt/reference | Pass (client + server) |
| Submit disabled on invalid/unreadable/ambiguous/mismatched receipt | Pass (server returns a specific status for each) |
| Submit disabled when the reference was already used | Pass (checked against payment/attempt ledgers before OCR) |
| Server repeats every check | Pass (each POST re-validates auth, ownership, CSRF, format, duplicate, OCR, token) |
| Changing receipt or reference invalidates prior validation | Pass (input/change handlers abort in-flight request and clear token) |
| Matching only validates details, not payment receipt | Pass (explicit message and `persisted: false`) |
| GCash only; PayMongo/Maya untouched | Pass (no provider code changed) |
| No Cashier/Accounting changes | Pass (no files touched) |
| No payment record created | Pass (no writes to `payments`; `persisted: false`) |

## Implementation

### Local OCR pipeline (`app/gcash_receipt.php`)

1. `gcash_receipt_upload()` rejects non-uploads, empty files, files over 5 MB,
   non-PNG/JPEG/PDF MIME types (detected from content), multi-page PDFs, and images
   outside 200–6000 px / 24 MP.
2. `gcash_receipt_prepare_image()` converts PDFs to a single 200-DPI page, decodes with
   GD, re-encodes to a normalized grayscale PNG, and enforces pixel limits again after
   rendering. The upload is never stored publicly or executed.
3. `gcash_receipt_ocr_lines()` runs Tesseract with `--psm 6 tsv` and groups words into
   visual lines with per-word confidence.
4. `gcash_receipt_extract_reference()` looks for a reference label
   (`Reference No.`, `Transaction Reference`, `Ref No.`, `GCash Ref`, ...), reads the
   digits on that line (or the next line), normalizes spaces/hyphens, and requires
   exactly 13 digits. Multiple different candidates → `ocr_ambiguous`; low confidence →
   `ocr_low_confidence`; no label → a single high-confidence exactly-13-digit fallback
   is accepted. Wrong/partial digit counts are rejected rather than trimmed.
5. All local processes are wrapped with `timeout` and `prlimit` (20 s, 768 MB address
   space, 32 MB output file) and read a bounded amount of stdout.

### Validation endpoint (`student/gcash_validate_payment.php`)

- `require_role('student')`, POST-only, CSRF enforced globally, JSON responses.
- Resolves the assessment through `student_assessments($studentId)`, so another
  student's assessment is not reachable; cancelled assessments and zero balances are
  rejected.
- Normalizes the reference, requires exactly 13 digits, and rejects duplicates found in
  `payments.provider_transaction_id` / `payments.receipt_reference` plus, when present,
  `hitpay_payment_attempts` and `payment_confirmations`.
- OCR validation is rate-limited to 30 attempts per 15 minutes per student using the
  existing `auth_rate_limits` table.
- Success issues a stateless HMAC-SHA256 token (15-minute TTL) binding student,
  assessment, reference, and receipt SHA-256. `action=revalidate` verifies the token and
  re-checks assessment ownership, balance, settings, reference format, and duplicate
  use before returning `persisted: false`.
- No receipt bytes are persisted; the private temp directory is removed in `finally`.

### Client (`assets/js/student_gcash.js`, modal, CSS)

- Added `Validate Receipt`, inline validation status, and a note that reference matching
  does not confirm money was received.
- `Validate` requires both a reference and a receipt; `Submit` is enabled only from a
  successful validation response.
- Editing the reference or selecting another receipt invalidates the token, aborts the
  in-flight request, clears the result, and disables `Submit`.
- `Submit` performs a server revalidation (`action=revalidate`) and reports that no
  payment has been recorded.

## API statuses returned to the modal

| Status | HTTP | Meaning |
|---|---|---|
| `reference_required` | 422 | Reference field empty |
| `invalid_reference` | 422 | Not exactly 13 digits |
| `reference_used` | 409 | Reference already present in a ledger |
| `receipt_required` | 422 | No upload |
| `invalid_receipt` | 422 | Bad type/size/dimensions/page count/decode |
| `ocr_unreadable` | 422 | OCR produced no usable text |
| `reference_not_found` | 422 | No readable 13-digit reference |
| `ocr_ambiguous` | 422 | More than one candidate reference |
| `ocr_low_confidence` | 422 | Candidate below confidence threshold |
| `reference_mismatch` | 422 | Receipt reference ≠ typed reference |
| `invalid_validation` | 422 | Missing/forged/expired token or changed reference |
| `rate_limited` | 429 | Too many OCR attempts |
| `ocr_unavailable` / `storage_unavailable` | 503 | Local tooling/storage failure |
| `assessment_not_found` | 404 | Not the student's assessment |
| `nothing_due` | 409 | Nothing left to pay |
| `gcash_unavailable` | 409 | Settings missing |

## Files added / modified

Added:
- `app/gcash_receipt.php` — upload hardening, PDF rendering, Tesseract TSV OCR, reference extraction, duplicate lookup, validation token helpers
- `student/gcash_validate_payment.php` — student-scoped validation/revalidation JSON endpoint
- `tests/test_gcash_phase53.php` — end-to-end HTTP regression suite with synthetic receipts

Modified:
- `student/student_payment.php` — CSRF meta tag; receipt/validate UI replaced the Phase 5.2 placeholder text; validation result and disclaimer
- `assets/js/student_gcash.js` — validation lifecycle, invalidation, server revalidation on submit
- `assets/css/student_payment.css` — validate button, result states, submit styling preserved

No Cashier, Accounting, PayMongo, Maya, auth, or schema files were changed.

## Database changes

**None.** No migration was added and no application table was altered. Duplicate
references are detected by reading existing ledger columns. The only database write is
the transient `auth_rate_limits` bucket used by the endpoint.

## OCR dependencies (local)

| Dependency | Status |
|---|---|
| Tesseract | 5.3.4 at `/usr/bin/tesseract`, `eng` + `osd` traineddata |
| Poppler | `pdfinfo`, `pdftoppm` present (one-page PDF receipts) |
| PHP GD + FreeType | Available (image decode/re-encode) |
| `timeout`, `prlimit` | Present (`/usr/bin`) |
| PaddleOCR service | Present for grade evidence, **not used** for GCash receipts |
| Optional override | `PETITION_TESSERACT` env var; defaults to `/usr/bin/tesseract` |

No system-wide packages were installed. `ps2pdf` (Ghostscript) was used only by the
test to synthesize a demo PDF receipt.

## Tests executed

1. Syntax: `php -l` on `app/gcash_receipt.php`, `student/gcash_validate_payment.php`,
   `student/student_payment.php`, `tests/test_gcash_phase53.php`; `node --check
   assets/js/student_gcash.js` — all pass.
2. Phase 5.3 server suite (`php tests/test_gcash_phase53.php`): **20/20 pass**
   - missing reference, missing receipt, invalid image upload
   - mismatched receipt reference (echoes OCR value)
   - unreadable receipt
   - invalid reference format
   - matching reference with leading zeros `0001234567890`
   - non-persisted token issued on success
   - server-side revalidation succeeds; forged token rejected
   - one-page PDF receipt processed locally
   - changing the receipt file breaks the match
   - already-used reference rejected (temporary demo payment row, removed afterwards)
   - another student's assessment denied (404)
   - missing CSRF rejected (419); unauthenticated POST without CSRF 419; anonymous GET redirects to login
3. Phase 5.2/5.1 regression (`php tests/test_gcash_phase51.php`): **17/17 pass**
4. Phase 5.3 modal, headless Chromium: **19/19 pass**, including:
   - Validate/Submit start disabled; Validate stays disabled without a receipt
   - mismatch shows an error and keeps Submit disabled
   - editing the reference invalidates the result
   - matching receipt enables Submit; message says money receipt is not confirmed
   - changing the receipt disables Submit and the new file's OCR result replaces the old one
   - unreadable receipt keeps Submit disabled
   - Submit revalidates server-side and reports no payment recorded
   - clearing the reference disables both actions
   - mobile layout keeps the validated state
5. Cleanup verified: `gcash_payment_settings` 0 rows, `payments` 8 rows (unchanged),
   assessment 17 has 0 payments, no OCR temp dirs, test server and session removed.
   The Phase 5.3 rate-limit bucket is deleted by the suite.

## Known limitations / Phase 5.4 handoff

- OCR is layout-dependent. Receipts that are blurry, cropped, or contain multiple
  reference-like numbers are rejected by design; there is no manual override yet.
- The validation token is stateless and expires after 15 minutes. It proves only that
  the reference matched at that time, not that money was received.
- Duplicate detection is a read check. Phase 5.4 must re-check uniqueness inside the
  same transaction that inserts the payment (the existing unique
  `(provider, provider_transaction_id)` key supports this) and store the receipt under
  the private upload directory.
- Phase 5.4 still owns: payment row creation, Pending Verification status, receipt
  retention, and Cashier/Accounting updates.

## Checkpoint decision

Phase 5.3 is implemented and verified for the student GCash flow only. Stop here as
requested; no further phases were started.
