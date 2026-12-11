# PaddleOCR Final Acceptance and Activation Report

**Date:** 2026-12-02  
**Project:** SMART-PETITION  
**Authenticated isolated acceptance:** **PASSED for the required synthetic workflow and negative controls.**  
**Development engine selection:** **Activated in the main development `.env`** (`PETITION_OCR_ENGINE=paddle`, `PETITION_OCR_FALLBACK=1`).  
**Persistent systemd startup:** **PENDING interactive sudo.** The unit and protected matching environment file are prepared; they could not be installed because `sudo -n` returned “a password is required.”  
**Production activation:** Not authorized or performed.

## Executive status

The isolated student and authorized academic reviewer workflows passed using the normal application login and reviewer interfaces. I established a clearly synthetic prerequisite/target program fixture in `SMART-PETITION-BACKUP-TEST` and database `evsu_petition_e2e_test_20261202`. The reviewer verified the synthetic prerequisite as passed based on its visible 1.75 evidence; the student’s target then became eligible under the existing checks. A separate synthetic negative-control student submitted a visible 5.00 prerequisite record; the authorized reviewer recorded a failed outcome, and the target remained blocked. The successful student manually corrected the target row supported by the image and submitted a petition through the normal final server-side eligibility recheck. Its original image and petition remained pending authorized academic review.

The main development environment now selects PaddleOCR and retains Tesseract fallback. An authenticated loopback health request and a real call through the main PHP PaddleOCR integration helper successfully processed the synthetic screenshot and returned `PaddleOCR PP-OCRv5 Mobile`, the expected synthetic target code, grade 2.00, year 2025–2026, and Second Semester. This check created no main-system records. The temporary manually launched API was stopped after the check. Systemd is not installed or enabled yet; it requires the user to run the exact sudo commands below. Until that step is done, the application will try Paddle first and gracefully fall back to Tesseract when no local OCR service is running.

No model was reinstalled or downloaded. No migration was run. The main active database was not modified. Production, prerequisite policy, Curriculum Management, PAOS, Accounting, payments, and approval workflows were not changed.

## Ground-truth benchmark

The completed benchmark used the existing private screenshot and a manual transcription of the 18 visible grade rows. Exact subject-code comparison normalized spaces/punctuation while preserving letters and digits. Exact grade accuracy and correct grade-to-subject association were measured against the manually transcribed row pairs. Row coverage is separate from accuracy. The partially cropped first term header was not guessed and was excluded from year/semester scoring.

| Measure | Tesseract | PaddleOCR PP-OCRv5 Mobile |
|---|---:|---:|
| Exact subject-code accuracy | 18/18 (100%) | 18/18 (100%) |
| Exact grade accuracy | 16/18 (88.9%) | 18/18 (100%) |
| Correct grade-to-subject association | 16/18 (88.9%) | 18/18 (100%) |
| Expected rows missed | 0 | 0 |
| Candidate rows before metadata filter | 18 grade rows | 20 candidates |
| False-positive candidates before filter | 0 | 2 portal metadata lines |
| Paddle rows after safe metadata filter | n/a | 18 |
| Paddle false positives after filter | n/a | 0 |
| Visible term-bound rows correct | 10/10 | 10/10 |
| Visible academic year/semester headers correct | 2/2 | 2/2 |

The two extra candidates were ungraded course/year/semester portal banners, not subject rows. The conservative filter excludes those ungraded metadata lines while retaining incomplete subject rows for review. The existing regression case confirms a valid row without a grade remains available for manual review.

## Performance and optimization

Measurements below were completed earlier on the same private 1912×999 source image. The source screenshot was preserved. CPU figures are percent of one logical CPU core; RSS is process/child-process observation.

| Configuration | Cold start / first request | Warm inference | CPU use | RSS observation | Accuracy |
|---|---:|---:|---:|---:|---|
| Existing Tesseract PHP path | n/a | 5.36 s | 140% | 341.7 MiB max | 18/18 codes, 16/18 grades and pairs |
| Paddle, four-thread API run | 8.85 s ready | 30.970 s | 392.1% across two requests | 443.9 MiB before, 589.5 MiB after two | 18 grades among 20 candidates |
| Paddle, two-thread API with network blocked | 3.31 s ready; 15.17 s first inference | 18.88 s warm | 201.4% | 440.8 MiB before, 679.6 MiB after two | 18/18 codes, grades and pairs; 2 metadata false positives |
| Paddle, two-thread API after metadata filter | n/a | 15.95 s | not separately sampled | not separately sampled | 18 expected rows retained; 0 metadata candidates |

A direct thread sweep measured one thread at 35.10 s / 101.0% CPU, two at 33.14 s / 197.3%, and four at 33.93 s / 413.8%; each retained all 18 code-grade pairs. Two threads remain the service default for the i5-8365U / 16 GB environment. An in-memory crop of the portal rail reduced four-thread time from 33.93 s to 26.61 s; an 80% resize after cropping reached 25.80 s with the same 18/18 pairs. Those transforms were not retained because the crop is layout-specific and the resize gain was under one second. The stored evidence image is never altered. No detection threshold change was retained.

## Synthetic fixture and isolation

Before changes, the test application configuration identified database `evsu_petition_e2e_test_20261202` and evidence storage `/tmp/evsu-petition-e2e-20261202/uploads`. The main application uses a different database and upload root. The setup and all synthetic evidence remained isolated from main records.

| Fixture | Test-only definition |
|---|---|
| Synthetic program | Program `PADDLE-8F90BDA3`, ID 67, synthetic department ID 9 |
| Prerequisite | Catalog subject ID 83 `SYN-OCR100`; exact identity ID 132 uses OCR-disambiguating code `SYN-0CR100` (zero) and is explicitly labeled synthetic, not an EVSU source record |
| Target petition subject | Catalog subject ID 84 `SYN-OCR200`; exact target identity ID 131, explicitly synthetic |
| Relationship | Target identity 131 requires prerequisite identity 132; verified through the supported prerequisite management UI and explicitly synthetic, not institutional policy |
| Passing test student | Synthetic student ID 14; registered, term enrollment verified through the test academic setup UI |
| Negative-control student | Synthetic student ID 15; registered and term enrollment verified through the same test UI |
| Reviewer | Dedicated synthetic department-head account assigned to the synthetic department; authenticated through employee login and completed forced password change |
| Passing evidence | Synthetic target grade 2.00 and prerequisite grade 1.75, 2025–2026 Second Semester |
| Failing evidence | Separate synthetic prerequisite row with grade 5.00, 2025–2026 Second Semester |

Supporting catalog offering rows for synthetic subject IDs 83 and 84 were recorded via the existing Academic Setup > Subject Offerings UI because the legacy petition-group foreign key also requires a catalog subject offering. Their legacy petition-acceptance flags remain off; the exact standalone target identity offering controls the synthetic test target. No BSIT identity was marked academically verified.

The normal UI showed an incorrect blank subject title for a prerequisite option because the query returned `subject_title` while the client read `subject_name`. A narrow alias was added to the standalone prerequisite query in both app copies. The isolated test database lacks the nullable optional `declared_grade` schema from migration 027, so a test-copy-only compatibility path uses the already entered evidence transcription as the declared, still-unverified claim for the petition insert. No migration or main application petition-storage code change was made for this compatibility issue. The submitted petition and evidence remain pending review; the claim is not used to verify academic completion.

## Authenticated acceptance results

Every row below was exercised against the actual test website at `http://127.0.0.1:8081/` using Playwright MCP and the real login pages. No fabricated session or direct database write was used to create a review result.

| Acceptance check | Actual result |
|---|---|
| Student account, login and subject selection | Passed. Both synthetic students authenticated through the student login form; target `SYN-OCR200` and its exact prerequisite were selectable in the expected term. |
| Student screenshot upload | Passed. The 1800×980 synthetic screenshot uploaded through the actual grade-record file input. The PHP XHR returned HTTP 200 and explicitly reported `ocr_engine: PaddleOCR PP-OCRv5 Mobile`. |
| Structured OCR extraction | Passed. The grade-record response included target `SYN-OCR200`, 2.00, section E2E-01, 2025–2026 Second Semester, and the prerequisite candidate `SYN-0CR100`, 1.75, same term and section. Portal metadata produced no graded record. OCR remained preliminary. |
| Upload vs processing progress | Passed. The UI showed transfer at 100% and “Upload complete. Processing your file…” separately from extraction status. A low-confidence/incomplete run displayed “manual review required.” |
| Prerequisite proof persistence | Passed. Test DB proof ID 2 persisted as a private file under the isolated upload root, pending before review. After logout/login, the student still saw the prerequisite as pending. |
| Authorized subject-completion review | Passed. A department-head reviewer authenticated and recorded the normal review form result “passed” for proof ID 2, based on the synthetic 1.75 row. Test DB shows proof verified and linked subject completion passed. |
| Eligibility recheck after pass | Passed. After a fresh student login, Apply showed “Verified: Prerequisites Present” and “Verified as passed.” The target became eligible under existing program, term, enrollment, offering, prerequisite and petition-window checks. |
| Manual correction | Passed. A separate intentionally ambiguous synthetic target screenshot opened the manual-review panel. The student transcribed the visibly supported target code/title, grade 2.00, year and semester. The form marked the correction as pending authorized review. |
| Evidence and petition persistence | Passed. The normal submit handler created test petition ID 22 and stored the original synthetic screenshot as a pending petition document in private test storage (72,009 bytes; storage file exists). Manual transcription was retained in the review audit, `ocr_status=failed` correctly indicating OCR was incomplete, and document status remained pending. No reviewer grade verification was implied. |
| Successful petition | Passed. With enrollment verified and the prerequisite verified passed, the server-side final eligibility recheck accepted the synthetic petition. The actual My Petitions page displayed the new pending petition. |
| Scanned PDF | Passed in the previously completed authenticated run. A synthetic image-only PDF returned structured rows with `PaddleOCR PP-OCRv5 Mobile`; no dependency/model reinstall was done in this continuation. |
| Service outage and fallback | Passed in the prior authenticated test. Stopping the isolated local service returned the explicit `Tesseract fallback` engine result; service restart and health recovery restored PaddleOCR. |
| Invalid files | Passed in the prior authenticated test: browser validation rejected a `.txt` file and the server returned HTTP 422 for text renamed as PNG. |
| Pending/unverified evidence control | Passed. Before proof ID 2 was reviewed, the target Submit button was disabled and the prerequisite appeared missing/pending. No OCR response itself verified the record. |
| Failed prerequisite control | Passed using student ID 15 and a separate synthetic grade 5.00 image. The reviewer recorded completion status “failed” through the normal review UI. After fresh login, the target page showed “Verified failed; does not satisfy this prerequisite,” explained that an academic record reports failure, and kept final petition submission disabled. No petition was created for student 15. |
| Rejection and prerequisite enforcement | Passed. The passing student’s petition succeeded only after a normal authorized prerequisite outcome. The failed-control student remained blocked. No prerequisite or eligibility rule was weakened. |
| Main-system OCR helper request | Passed. With the main environment values and a temporarily launched loopback service, the main PHP `petition_paddle_ocr` and row matcher processed a synthetic screenshot. Sanitized output identified `PaddleOCR PP-OCRv5 Mobile`, target code `SYN-OCR200`, grade 2.00, and the correct year/semester. No main DB write or permanent student record was created. |
| Main-system web upload | Not run. The check used the actual main PHP OCR integration helper from CLI, not an authenticated main-system browser upload. |
| Systemd automatic startup | Pending user terminal authorization. The systemd unit validates, but `sudo -n` requires an interactive password, so it remains uninstalled, disabled, and not running. The staging env file and main `.env` token match. |

Sanitized browser screenshots (synthetic identities and synthetic grades only):

- [Successful synthetic petition submission](./paddleocr-acceptance-synthetic-petition-submitted.png)
- [Failed prerequisite remains blocked](./paddleocr-acceptance-synthetic-failed-prerequisite-blocked.png)
- [Pending prerequisite evidence screen](./paddleocr-synthetic-prerequisite-pending.png)
- [Prior reviewer confirmation](./paddleocr-acceptance-review-sanitized.png)

## Architecture and modified files

Architecture remains: authenticated student upload → original evidence stored privately → PHP validation and transfer progress → authenticated loopback PaddleOCR request → spatially structured candidate rows → exact selected-subject match → session-bound evidence hash → existing submission/academic reviewer and eligibility paths. The Paddle service loads PP-OCRv5 Mobile once per process, uses CPU inference, thread/concurrency limits, file/media/image bounds and request timeout. No academic image or text is transmitted externally. Tesseract remains the local fallback when configured and service errors do not create eligibility.

Relevant changed files:

- `ocr_service/app.py` — local FastAPI service, model lifecycle, offline model-source-check setting, constraints, parser output and safe metadata filtering.
- `app/petition_grade_record.php`, `app/apply_petition.php`, `app/petitions.php` — PHP Paddle request, engine selection/fallback and evidence lifecycle from the completed integration.
- `app/curriculum_management.php` in main and test copies — expose prerequisite identity title under the field name consumed by the selector.
- `SMART-PETITION-BACKUP-TEST/app/petitions.php` — test-only compatibility for the isolated schema’s non-null declared-grade field; records an unverified claim from the manual/OCR receipt.
- `student/student_apply.php`, `assets/js/student_upload_progress.js` — structured rows/manual correction and separate byte-transfer/OCR statuses from the completed integration.
- `tests/test_paddle_parser.py` — parser regression for metadata filtering.
- `deploy/paddleocr/evsu-paddleocr.service` and `deploy/paddleocr/paddleocr.env.example` — hardened loopback service unit and empty-secret template.
- Main `.env` — now configured with engine `paddle`, fallback `1`, loopback URL, 150-second PHP HTTP timeout and a fresh token. The token value is not recorded here.
- The isolated test `.env` and its local SMTP settings were restored after the test. No test or model files have been added to Git.

No curriculum module was activated. No prerequisite policies or approval routing logic changed. No main database schema, academic records, PAOS, Accounting, payments, or production environment was changed.

## Service startup and remaining privileged commands

Current facts:

- The prepared unit passes `systemd-analyze verify`.
- The temporary manual main API process is stopped and port 8001 is free.
- The isolated PHP server and local SMTP sink are stopped; the test `.env` was restored with mode 0600, and temporary test credential/OTP files and raw synthetic evidence inputs were removed.
- `/tmp/paddle-main-service.env` is mode 0600 and contains the matching service token; the application `.env` remains mode 0640 and has matching token.
- The attempted `sudo -n install` stopped at “a password is required”; no privileged installation command succeeded.
- The main `.env` engine selection is already Paddle with Tesseract fallback enabled. Until the following commands run, requests will attempt Paddle and fall back if the service is unavailable.

Run these exact commands in a terminal from the project root, entering your sudo password at the prompts:

```bash
cd /opt/lampp/htdocs/SMART-PETITION-BACKUP
sudo install -d -o root -g root -m 0750 /etc/evsu
sudo install -o root -g root -m 0600 /tmp/paddle-main-service.env /etc/evsu/paddleocr.env
sudo install -o root -g root -m 0644 deploy/paddleocr/evsu-paddleocr.service /etc/systemd/system/evsu-paddleocr.service
sudo systemd-analyze verify /etc/systemd/system/evsu-paddleocr.service
sudo systemctl daemon-reload
sudo systemctl enable --now evsu-paddleocr.service
sudo systemctl is-enabled evsu-paddleocr.service
sudo systemctl is-active evsu-paddleocr.service
sudo systemctl status --no-pager --full evsu-paddleocr.service
sudo bash -c 'set -a; . /etc/evsu/paddleocr.env; set +a; curl -fsS -H "Authorization: Bearer $PETITION_OCR_TOKEN" http://127.0.0.1:8001/health | python3 -c "import json,sys; x=json.load(sys.stdin); print({k:x.get(k) for k in (\"ok\",\"engine\",\"device\",\"concurrency\")})"'
```

Expected authenticated health values are `ok=true`, `engine=PP-OCRv5_mobile`, `device=cpu`, and concurrency 1. The systemd manager reads the root-owned mode-0600 file before starting the service as non-root user `kean`. The service binds only to `127.0.0.1:8001`, restarts after unexpected failure, suppresses stdout/stderr and Uvicorn access logs, and uses the existing cached model files. Do not paste or echo the token.

## Rollback, limitations, and status

To roll back the main development OCR selection, set `PETITION_OCR_ENGINE=tesseract` in the main `.env`; keep the old Tesseract integration. To stop/disable the installed service, run `sudo systemctl disable --now evsu-paddleocr.service`. Remove `/etc/systemd/system/evsu-paddleocr.service` and run `sudo systemctl daemon-reload` only if removing the unit. Retire the protected service env and rotate the token if the service will not be reused. Rollback does not delete evidence or alter database records. A protected pre-activation .env copy is at `/tmp/paddle-main-env.backup`.

Remaining limitation: the main systemd unit cannot be enabled by this session because sudo requires interactive authentication. The exact root commands above are the only outstanding service-installation step. An authenticated main web upload was not attempted; the actual main PHP OCR helper request was verified without a database write. Until the systemd commands complete, automatic startup after reboot is not established. Do not claim fully completed systemd activation until service status and authenticated health match the expected values.

No production activation was performed. No private grade screenshot or raw OCR response was added to Git. The acceptance screenshots contain only synthetic fixture data.

## Matching SHA-256 hashes

The report copy in the project and its Obsidian copy are byte-identical. Their matching digest is recorded in the detached [checksum file](./PADDLEOCR_FINAL_ACCEPTANCE_AND_ACTIVATION_REPORT.sha256), because putting the report’s own digest inside the report would change that digest. The same sanitized screenshot files accompany both report copies.

