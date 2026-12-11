# PaddleOCR Integration for Student Academic Evidence

**Date:** 2026-12-02  
**Project:** SMART-PETITION  
**Status:** Service and code integration implemented; authenticated end-to-end acceptance is outstanding. PaddleOCR is not enabled as the production primary until that acceptance passes.

## Summary

The project now has a loopback-only FastAPI service using the already-installed PaddleOCR PP-OCRv5 Mobile models. PHP can call it for grade screenshots and scanned PDF pages, parse structured rows, and use the existing Tesseract OCR as a configurable local fallback. The original upload, progress UI, session-bound file hash, pending authorized review, and server-side eligibility checks remain in place.

The app's current/default engine remains Tesseract. Set `PETITION_OCR_ENGINE=paddle` only after the authenticated workflow checks in §8 pass. No private grade screenshot, OCR text, credentials, or student data was copied into this repository or the report.

## Existing workflow and Obsidian audit

The Obsidian workflow, system architecture, academic verification, upload progress, and recent OCR notes agree with the project code:

- `app/apply_petition.php` handles the existing `check_grade_record` and `upload_prerequisite_evidence` actions and returns JSON only for XHR requests.
- `app/petition_grade_record.php` validates PDF/JPEG/PNG uploads and a 5 MiB limit. Existing image extraction uses local Tesseract TSV; text PDFs use Poppler text extraction, and scanned PDFs use local OCR.
- `assets/js/student_upload_progress.js` reports actual transferred bytes and a separate post-upload processing state. It retains the selected file for final submission, displays detected rows, and supports manual transcription when extraction is incomplete.
- `app/petitions.php` binds the checked record to the student, exact subject identity, term, and uploaded-file SHA-256. It stores the original evidence privately and records extraction or manual transcription as unverified, pending review. Submission rechecks enrollment, offering, prerequisite, and eligibility rules.
- Authorized staff continue to decide academic outcomes through the existing evidence review workflow. OCR does not create a verified subject record or make a petition eligible.

The notes also state that the latest isolated screenshot OCR repair had not completed authenticated Playwright acceptance. No Obsidian-specific connector was available; the local `EVSU_Knowledge` vault notes were reviewed directly.

## Architecture

```text
Student browser
  └─ existing XHR upload + real byte progress
      └─ app/apply_petition.php
          ├─ JPEG/PNG → authenticated loopback FastAPI /ocr → PaddleOCR PP-OCRv5 Mobile
          ├─ scanned PDF → local Poppler render → authenticated loopback /ocr per page
          ├─ text PDF → existing local pdftotext parser
          └─ configured fallback → existing local Tesseract path
      └─ exact selected-subject validation + session-bound file hash
          └─ existing petition submission + original private evidence + pending review
```

The service binds to `127.0.0.1:8001`, loads the CPU detection and recognition models once per process, uses up to four CPU threads, and accepts only authenticated JPEG/PNG requests. It rejects unsupported media, files over 5 MiB, and images above 24 megapixels. One OCR request is admitted at a time by default; inference has a 120-second service timeout and the PHP client has a 150-second HTTP timeout. Academic documents remain on the host and are not sent to external services.

The parser groups text boxes by vertical position, derives column boundaries from visible Grade/Comp./Code/Section/Description headings, normalizes subject-code spacing, preserves blank completion grades, and carries only explicitly detected semester/year context. Each row includes confidence and an ambiguity/review status. Missing term information stays blank. Exact code and description are required for a selected-subject match; duplicate or incomplete matches require manual review.

## Modified and added files

- `ocr_service/app.py` — FastAPI service, auth, validation, model lifecycle, geometry-based table parser.
- `ocr_service/__init__.py` — service package marker.
- `ocr_service/requirements-service.txt` — small HTTP-layer dependencies; the existing Paddle stack was not reinstalled.
- `ocr_service/README.md` — local setup, startup, configuration, and rollback.
- `.env.example` — engine, endpoint, auth token, timeout, and fallback settings. Default remains Tesseract.
- `app/petition_grade_record.php` — loopback client, Paddle row matching, scanned-PDF rendering, completion-grade handling; old path retained.
- `app/apply_petition.php` — selects Paddle only when configured and applies the existing local fallback.
- `app/petitions.php` — records an optional manual completion-grade correction in the existing unverified audit entry; no schema change.
- `student/student_apply.php` and `assets/js/student_upload_progress.js` — display year, semester, grade, completion grade, subject code, section, description, confidence, and review status; clear stale manual values.
- `tests/test_paddle_parser.py` — synthetic layout tests for multiple semesters, blank completion grades, spaced codes, and missing term context.
- `tools/paddle_ocr_api_smoke.py` — local authenticated API benchmark and aggregate-only safety checks.

No database migration was created or run. No prerequisite policy, Curriculum Management, PAOS, accounting, payment, or stakeholder approval code was changed.

## Setup and startup

Use the existing OCR virtual environment at `/home/kean/evsu-ocr/.venv`. It already contains PaddlePaddle 3.2.0, PaddleOCR 3.3.1, PaddleX 3.3.13, NumPy, Pillow, and psutil. During this work only the missing FastAPI, Uvicorn, and `python-multipart` service packages were installed; the Paddle packages and model weights were left untouched.

From the project root, set a random 64-character hex token as `PETITION_OCR_TOKEN` in the PHP `.env` and the service environment. Keep the value out of Git and logs. Start one worker:

```bash
cd /opt/lampp/htdocs/SMART-PETITION-BACKUP
export PETITION_OCR_TOKEN='(same random token as PHP .env)'
export DISABLE_MODEL_SOURCE_CHECK=True
/home/kean/evsu-ocr/.venv/bin/python -m uvicorn ocr_service.app:app --host 127.0.0.1 --port 8001 --workers 1 --no-access-log
```

PHP configuration:

```dotenv
PETITION_OCR_ENGINE=tesseract
PETITION_OCR_FALLBACK=1
PETITION_OCR_URL=http://127.0.0.1:8001
PETITION_OCR_TOKEN=(same random token)
PETITION_OCR_HTTP_TIMEOUT=150
```

After end-to-end acceptance, change `PETITION_OCR_ENGINE=paddle`. The service API is `GET /health` and `POST /ocr` with multipart field `file` and `Authorization: Bearer <token>`. See [ocr_service/README.md](../ocr_service/README.md) for further limits and setup.

## Benchmark results

The same private `grades.png` fixture was processed locally by the existing PHP/Tesseract path and the authenticated FastAPI/Paddle path. Only aggregate values are recorded here; row text and grades were not emitted.

| Measure | Existing Tesseract | PaddleOCR service |
|---|---:|---:|
| OCR regions/words reported | 218 | 110 (the standalone run previously reported 111) |
| Processing time | 10.228 s | first inference 30.970 s; warm inference 31.317 s |
| Service/model cold start | n/a | 8.85 s to authenticated health readiness |
| Candidate table rows | Existing repair report: 18 readable grade/code rows | 20 candidates; 18 rows had a readable grade; 19 had code and description |
| Explicit year + semester context | Not separately counted in this direct baseline | 12 candidate rows |
| CPU | Not sampled in this direct baseline | 392.1% of one core across two requests; service capped at four threads |
| RSS | Not sampled in this direct baseline | 443.9 MiB before first request; 589.5 MiB after both inferences |

The 18 rows with readable grades match the fixture's reported 18 visible grade rows by count. This is **coverage, not value accuracy**: this run did not adjudicate each grade against a separately transcribed ground-truth table. Subject-code accuracy, grade-to-subject association accuracy, completion-grade accuracy, and semester-header accuracy remain unscored. The 12 rows with explicit term context confirm term propagation for those rows but do not independently prove every visible header was recognized correctly. Tesseract's larger region count reflects different segmentation and is not an accuracy comparison.

Paddle was roughly three times slower than Tesseract on this image and raised service RSS by about 146 MiB after inference. Its tested configuration used the light Mobile models and four threads on CPU. The existing i5-8365U/16 GiB target has sufficient memory for this observed service footprint; throughput is one request at a time by default.

### API and parser checks

- Authenticated `/health`: HTTP 200.
- Incorrect bearer token: HTTP 401.
- Unsupported media: HTTP 415.
- File above 5 MiB: HTTP 413.
- Existing `tests/test_petition_grade_record.php`: passed.
- Existing `tests/test_petition_portal_tsv.php`: passed.
- New synthetic parser tests: 2 passed.
- PHP lint: all four modified PHP files passed.

## Screenshots and functional acceptance

No authenticated workflow screenshot was captured. The available Playwright context was signed out at the isolated application landing page. The following requested Phase 6 checks therefore remain **unverified**: browser screenshot upload and progress, manual correction submission, evidence persistence after reload, authorized reviewer display/action, service downtime through the student page, and petition eligibility behavior after the complete integrated transaction. API rejection checks and code-level eligibility protections are not a substitute for this workflow test.

The OCR response, selected match, and manual claims remain preliminary. No automatic grade verification or eligibility grant was added. Production activation is pending the isolated authenticated workflow checks and row-by-row accuracy adjudication.

## Rollback

1. Set `PETITION_OCR_ENGINE=tesseract` in `.env` (or unset it; Tesseract is the default).
2. Keep `PETITION_OCR_FALLBACK=1` if Paddle remains configured during investigation.
3. Stop the Uvicorn service. The app continues using its existing Tesseract and PDF text paths.
4. If the PHP changes themselves must be reverted, restore the listed PHP/JS/template files from the project backup. No database rollback is needed because no migration or schema update was made.

## SHA-256 hashes

These hashes identify the implemented source files and should be used when reviewing or transferring the matching report copies.

| File | SHA-256 |
|---|---|
| `ocr_service/app.py` | `93bb1e0158b80478c4a8312eb1a517c52e26cebae2bd2b57da59813a4ce866ab` |
| `ocr_service/requirements-service.txt` | `86cf644c3def8067d6fdd4469e5ada9e90f40b2a9bae0f2440dc4d85b9c167d4` |
| `app/petition_grade_record.php` | `31581b5c1de287a6985c73d4e0248268624c361492d51ec84d412fee6ce8c17a` |
| `app/apply_petition.php` | `bb2c1951deefda1700330ea918bfa2449032c80468db7bbfeb23df25d02f7a55` |
| `app/petitions.php` | `3816952fa830151dcf0f86c1a3e71058f93a2c089cd994815ff92670950d0d27` |
| `student/student_apply.php` | `216b3147d40f5bc8f72d7bee489f843e5924e0ccf5459b6a5150d468a4960df0` |
| `assets/js/student_upload_progress.js` | `d4dd2dd107376ae01a47f82dd42cd701072ee68d28c7941a87c64499798709b6` |
| `.env.example` | `1513e2a6e65d884f1991211574ca479e9599e2289f67fe6c254d34224dc05899` |
| `tests/test_paddle_parser.py` | `4163959a37126dc43bd1bf918d9183c8be4548e41bf1dd64ee689ed09f2b9911` |
| `tools/paddle_ocr_api_smoke.py` | `e22b21d905530de7875f722e7daba61e67d3d66c688400b29dc3c22933303aca` |

The repository report and the requested Documents copy must be identical; their final SHA-256 is recorded in the completion message after the copy is verified.
