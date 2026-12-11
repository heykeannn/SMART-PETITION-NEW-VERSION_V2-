# Payment Phase 3.3.2 — Final Blocker Resolution Report

**Date:** 2026-12-05 (Asia/Manila)  
**Project:** `/opt/lampp/htdocs/SMART-PETITION-BACKUP`  
**Current result:** **NOT DEPLOYED — OCR credential verification is PASS; deployment was outside this focused helper repair.** The queue integration and competing-writer blockers are resolved for preparation.
**Financial workflow:** `CASHIER_FINANCIAL_WORKFLOW_ENABLED=0`; schema marker 35.

## Executive result

The latest 2026-12-05 deployment-resume addendum supersedes the earlier attempt snapshot below: the OCR credential gate is PASS, the queue merge has passed its focused isolated acceptance, and no competing writer was detected. Deployment remains stopped because interactive administrator access is required for the Phase 2.3 maintenance controls, fresh encrypted backups, and restore rehearsal. No active patch, migration, or financial data change was made.

## 1. OCR persistence root cause

### Findings

- Active `.env` mtime: **2026-12-05 01:03:23 Asia/Manila**. Its token matches the restricted old patch.
- The running PaddleOCR service's effective process environment contains the same token as active `.env` and the old patch.
- The service was started at **2026-12-05 01:03:23 Asia/Manila**, matching the active `.env` modification time. New and old credentials both return HTTP 200.
- The encrypted `phase331-rotated-config.env.gpg` also contains the old token. It was created before the 01:03 restoration and is not a valid post-rotation configuration backup.
- Recorded shell history contains a copy from `/opt/lampp/htdocs/SMART-PETITION/.env` to `/opt/lampp/htdocs/SMART-PETITION-BACKUP/.env`. It also records installation of a PaddleOCR service environment file followed by service restarts. A helper invocation for `rotate-local-ocr-token.py` was not found in the recorded shell history.
- The active application reads `.env` through `app/config.php`; the OCR consumer reads `PETITION_OCR_TOKEN` through `env()`. The targeted Apache configuration search found no OCR token override. The systemd unit uses `/etc/evsu/paddleocr.env` and has no token-specific unit override. The running process environment confirms that the service loaded the old token.
- The Phase 3 staging candidate directories checked do not contain `.env` files. The old token was restored from the sibling project configuration, not from the Phase 3.3 source patch.

### Root cause conclusion

The rotation did not persist because the active project configuration was overwritten from the older sibling project's `.env` after the rotation attempt. The service was restarted against the restored value. A prior Phase 3.3.1 PASS was a verification/reporting error: it was published without a successful old-token rejection result. There is no evidence that the prepared rotation helper completed successfully.

### Required administrator action

The helper was read and reviewed. It checks that application and service values agree, generates a new token, updates both protected files atomically, restarts the service, then requires the new token to return HTTP 200 and the previous token to return HTTP 401. It rolls the files back if verification fails. This environment cannot satisfy `sudo -n`; no elevated command was run. From an interactive terminal, run:

```bash
sudo python3 /home/kean/.local/share/evsu/phase3_staging/phase331/rotate-local-ocr-token.py
```

Do not copy `.env` from `/opt/lampp/htdocs/SMART-PETITION/` into the active project after rotation. Do not restore `.env` or `/etc/evsu/paddleocr.env` from pre-rotation backups. After the helper reports PASS, verify the active project configuration and running service still return new-token HTTP 200 and old-token HTTP 401. Then create a new encrypted configuration backup that contains the current rotated credentials.

Database, APP_KEY, and Gmail credentials were not rotated again. Their previous verification remains unchanged.

## 2. Concurrent development status

At inspection, PID `39839` (`opencode`) was live, attached to `pts/0`, and had current directory `/opt/lampp/htdocs/SMART-PETITION-BACKUP`. Its activity cannot be safely assumed idle. It was not terminated.

The exact overlap is `cashier/assessment_queue.php`: it is untracked, has a newer preview-only implementation, and is the only failed hunk in the reviewed deployment patch. Other existing uncommitted Cashier UI files remain present and untouched.

**Required user action:** allow the OpenCode session to finish and close normally, preserving its uncommitted changes; then tell the deployment session that it is finished. Do not reset, clean, or discard those files. Once the session ends, recheck file hashes/status and reconcile the queue against the latest source.

## 3. Cashier queue conflict and deployment patch

Current active queue SHA-256: `39abffec23fce027abfcbb0bbbc5a475a8afbed71c86493b62c47e21a1ab50d7`  
Accepted staged queue SHA-256: `5fdfdafd2463b81a75b6afb8cf31639d2baa62fa47979bfc2d119274526a25eb`  
Existing patch SHA-256: `806b4734ecedb95c7443c87b64c953d5c413ddffa32411316c0a8a56bee34837`

The active file preserves the newer redesigned header, group-reference heading, status treatment, detail layout, and existing-payment table, but currently filters only `DRAFT`/`PUBLISHED` preview rows and rejects every POST. The old patch expects a different integrated queue structure. A dry-run passed for seven files and failed the queue hunk. It was not applied, and the active queue was not overwritten.

After the OpenCode session is resolved, merge the workflow controller into the current markup. Disabled mode must retain its read-only preview and reject financial POSTs; enabled mode must list forwarded assessments and expose only the authorized review, return, and publish actions with CSRF, role, state, immutable-amount, and duplicate-publication checks. Preserve the latest UI structure. Regenerate the sanitized patch and test both feature-flag states in isolated browser/service fixtures before deployment.

Prior unchanged acceptance evidence remains **149 PASS** (`67 + 27 + 9 + 6 + 40`). It does not cover the newer queue file and is not represented as a test of that merge. No new queue regression test was run because the active coding session and unresolved merge make a stable baseline unavailable.

## 4. Deployment safety status

- Database connection resolves to `evsu_petition_system`, schema marker 35. Migrations 034 and 035 were not replayed.
- The old DB account remains locked; current DB connectivity passed.
- APP_KEY HMAC check remains functional; Gmail replacement authentication passed and the old Gmail credential remains rejected.
- OCR security gate is **FAIL** until a replacement is installed and the old token is rejected.
- Cashier patch dry-run is **FAIL** at the queue hunk.
- Feature flag remains `0`.
- Existing active financial records remain: one `under_review`, two `approved`, three `cancelled` groups; three issued group assessments; four issued fee assessments; four paid payments; zero workflow events. No draft or forwarded assessment was found in the last read-only compatibility check.
- No fresh pre-deployment application/database backup or restore rehearsal was performed for this attempt. Earlier backup archives predate the restored OCR token and must not be used to restore `.env`.
- Maintenance mode was not enabled. The site remains available; MariaDB `read_only` remains `OFF`.
- No integration patch, migration, or feature-flag change was applied. No business data changed.

## 5. Status and next safe sequence

Deployment and activation are blocked. First run the reviewed OCR rotation helper from an interactive terminal and confirm new-token HTTP 200 plus old-token HTTP 401. Next, wait for the live OpenCode session to end normally and preserve its changes. Then reconcile the current queue, regenerate and review the patch, run focused isolated tests, verify the updated patch hash/dry-run, and only then create fresh encrypted backups and complete the restore rehearsal. Keep `.env` and the service token file on their post-rotation values throughout deployment; do not copy old environment files from sibling projects or prior backups.

No Cashier workflow activation, migration replay, PayMongo/GCash work, mock payments, Group Payment Certification, executive approvals, or Phase 4 work occurred.


## Latest resume verification

On the latest resume check, the active application token and running PaddleOCR service token still match the old patch token. The current token returned HTTP 200 and the old token also returned HTTP 200. No credential value was displayed and no rotation was repeated. The database remains `evsu_petition_system` at schema marker 35 with the workflow flag disabled.

OpenCode PID `39839` remains live on `pts/0` with working directory `/opt/lampp/htdocs/SMART-PETITION-BACKUP`. The queue conflict remains unresolved. No application files, backups, maintenance controls, or database settings were changed. The required manual actions remain: run the reviewed OCR helper with `sudo` in an interactive terminal, and allow the OpenCode session to finish normally before queue reconciliation.


## Superseded interim recovery note

The earlier readiness-timing diagnosis and active-writer blocker status were superseded by the final targeted helper repair and queue integration updates already recorded above.

## 2026-12-05 final targeted OCR helper repair

This update supersedes the earlier hypothesis that the remaining helper failure was startup timing alone.

### Actual credential checks

Without printing tokens, the active application credential returned HTTP 200 from authenticated /health and the response body indicated healthy. The original credential candidate recovered from the restricted patch returned HTTP 401 and differs from the current active application credential. The process environment contains exactly one OCR-token entry and matches the active app credential. Unauthenticated /health returns HTTP 401. The service file /etc/evsu/paddleocr.env is not readable by the development user; sudo -n could not proceed because an interactive password is required. No claim is made yet that the protected systemd file matches the app.

These results indicate the previous interrupted run likely completed both configuration updates and restarted the service, but failed to report success. No second rotation was attempted.

### Exact cause of the helper failure

The extended helper parsed /proc/<pid>/environ with data.split(b'\\0'), which searches for backslash-plus-zero rather than Linux's NUL-byte separator. It consequently never found the process token and running_token_matches() always returned false. wait_ready() required that match in addition to authenticated health HTTP 200, so it could not pass even when the process was healthy and correctly configured. The prior catch clause handled Exception only; Ctrl-C raises KeyboardInterrupt, a BaseException, and therefore skipped rollback. The current app/process match, new app token health HTTP 200, and old-token HTTP 401 are consistent with this failure sequence.

The .env token parser and Bearer Authorization header were correct. The original verification path also lacked per-stage diagnostics, so the exact final status before interruption was not recorded.

### Helper repair and isolated tests

The protected helper now parses NUL-delimited process environments correctly and has a read-only --check mode. It emits sanitized stage, status, elapsed-time and error-category diagnostics. The read-only mode checks app/service/process consistency, current token HTTP 200, and original token HTTP 401. Rotation mode now skips a new rotation when the old token is already rejected. Ctrl-C, SIGTERM and SIGHUP are handled; if interrupted after a write, both complete prior config files are atomically restored, compared byte-for-byte, and the prior service configuration is restarted and health-checked.

Helper SHA-256: e4efe7921d6613723165bd838289fe84552741645446b08a468bab425bea105f
Isolated test SHA-256: 4166b59210a288fa1c132d9ba8b06e0bf4c41f7b9a467830c27e29fc0d3b7d44

Seven isolated tests passed, including process environment parsing, request header construction, sanitized diagnostics, read-only gate checks, interruption rollback of both files, and redundant-rotation avoidance. The helper syntax check passed. The isolated tests used synthetic credentials only.

### Remaining manual check

Run this read-only command in an interactive terminal:

    sudo python3 /home/kean/.local/share/evsu/phase3_staging/phase331/rotate-local-ocr-token.py --check

It requires root only to read /etc/evsu/paddleocr.env and prints no credentials. Do not run a second rotation: the original token already returns HTTP 401. If --check reports PASS, the credential gate can be marked PASS. If it reports FAIL, provide only the sanitized diagnostic lines. CASHIER_FINANCIAL_WORKFLOW_ENABLED remains 0; no Cashier work or deployment was performed in this targeted repair.


## 2026-12-05 final original-token reference resolution

The privileged read-only check passed active app/service configuration matching and running-process matching, and confirmed active-token HTTP 200. It then reported reference_missing. Sudo HOME resolution was investigated and ruled out: the helper uses an absolute OLD_PATCH path, and the reference file exists at that path with owner kean and mode 600.

The exact parser defect was that the restricted unified patch stores the original token as a removed line in its .env section. The helper discarded lines beginning with minus, so it found zero candidates. The helper now reads removed PETITION_OCR_TOKEN assignments from .env diff sections only and ignores added assignments and other file sections.

After the parser fix, the absolute reference was found once; the current app token returned healthy HTTP 200, and the original token returned HTTP 401. Together with the user-provided privileged PASS results for app/service and process synchronization, the OCR credential gate is PASS. No credentials were changed and no rotation was repeated.

Ten isolated helper tests passed, covering removed-line parsing, scope to .env patch sections, absolute-path behavior when HOME changes, sanitized health checks, and rotation avoidance when the old token is rejected. Helper SHA-256: f392f3185137a8589654d3b33b234a68daf2a9a90af039b71c31b60683862350. Test SHA-256: 74d431e46a73526ab37e1fbbca3497a1e784067031b0841d5c207566ca9da81d.

Final consolidated command, read-only and safe to run under sudo:

    sudo python3 /home/kean/.local/share/evsu/phase3_staging/phase331/rotate-local-ocr-token.py --check

The financial workflow remains disabled. This task did not activate Phase 3.3 or perform Cashier testing.


## 2026-12-05 deployment-resume gate

The prior OCR, queue, and source-writer blockers are resolved for this attempt. The latest patch hash and zero-fuzz dry-run pass; active database marker is 35; compatibility counts remain one under_review, two approved, three cancelled groups, three issued group assessments, four issued fee assessments, four paid payments, and zero workflow events. The flag remains 0. The final deployment report records these checks and the exact remaining root-only maintenance/backup/restore gate.

Apache remains running and MariaDB read_only is OFF. This execution cannot run interactive sudo, so fresh encrypted backups and restore rehearsal have not yet been performed. No patch was deployed, no migration replayed, and no active financial records changed. The user must execute the Phase 2.3 maintenance controls in an interactive administrator terminal before deployment resumes.
