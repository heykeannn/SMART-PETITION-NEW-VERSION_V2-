# Payment Phase 3.3.1 — Credential Security Remediation Report

**Date:** 2026-12-05 (Asia/Manila)  
**Project:** `/opt/lampp/htdocs/SMART-PETITION-BACKUP`  
**Current result:** **OCR credential verification PASS.** The privileged check confirmed app/service and app/process matches; active-token health is HTTP 200 and original-token health is HTTP 401. No repeat rotation was performed.
**Financial workflow:** `CASHIER_FINANCIAL_WORKFLOW_ENABLED=0`; Phase 3.3 is not activated.

## Scope

This was a targeted assessment of the credential-bearing Phase 3 staging patch, application `.env`, and the database, APP_KEY, SMTP and OCR consumers. It reuses the Phase 3.3 isolated acceptance evidence and does not repeat the application audit. No real email was sent, no OCR evidence was uploaded, and no student, employee, PAOS, or financial business record was changed.

## Exposure assessment

The old artifact `/home/kean/.local/share/evsu/phase3_staging/PAYMENT_PHASE_3_PRIVATE_STAGING.patch` contained a `.env` patch hunk whose credential settings matched the active configuration. Its former file mode was `664`; it is now `600` (`kean:kean`). The enclosing `~/.local/share/evsu` directory is mode `710`, and the `kean` group currently has no additional listed members. Therefore, mode `664` did **not** establish arbitrary-user or public access through that path. No evidence found confirms that another person read or received the patch. The confirmed fact is that the artifact contained active credential material and had permissive file mode bits; unauthorized acquisition remains **potential, not confirmed**. Root/privileged processes and other copies or backups are outside what local mode checks can rule out.

The artifact is outside the Git worktree. `.env` is ignored by `.gitignore`, is untracked, and has no `.env` history in this worktree. The secret-bearing patch is not tracked. The sanitized Phase 3.3 patch is separate, mode `600`, and contains no `.env` path or APP_KEY, DB password, SMTP password/username, or OCR-token setting. A web request for `/.env` returned HTTP 403. A bounded filename search of the project, EVSU staging directory, and Knowledge directory found only this one old patch copy. No public deployment copy was found in those locations. No Git upload or public publication was performed in this work.

## Credential consumers and rotation results

### Database application account — rotated and verified

Before rotation, the application used MariaDB account `evsu_app_e693015a` at host `127.0.0.1` for `evsu_petition_system`. A fresh account, `evsu_app_p331_f94abfb6a4` at the same host, was created with a newly generated password. Its complete grant set was compared to the previous account; the normalized grant-set SHA-256 was `ae170a5a73bd65b207f099ae1439354d0da76f7e7785640be302fffc368bcc95`. Existing grants were preserved exactly; no MariaDB root credential was changed. This includes the prior account's existing grants on test schemas.

The protected `.env` was atomically updated to the new account and password. The old account was then locked, and a fresh connection attempt using its prior credential was rejected. The new application credential connected successfully to `evsu_petition_system` and passed a database read. Schema marker remains 35. The rotation did not require a maintenance outage; it used a credential overlap (old account remained available until the new application connection succeeded), followed by locking the old principal.

`.env` remains mode `640`, owned by `kean:kean`, with an ACL granting the Apache `daemon` group read access. Employee Login and Student Login returned HTTP 200 after rotation, and Apache successfully served the application with the updated environment. The active encrypted rotated configuration backup is:

`/home/kean/.local/share/evsu/migration_backups/phase33_035_20261205_000420_f8aafd/phase331-rotated-config.env.gpg`

SHA-256: `38d6e5d3ef9227850112019cc850a963741b2a53ebab9f34c2b89e3ada6f72a7`

It was decrypted only to a pipe and compared byte-for-byte with `.env`; verification passed. The separate encryption key remains mode `600` in its protected key directory.

### APP_KEY — rotated after impact assessment

`app_key()` is consumed only by HMAC derivation for student login, registration and password-reset OTP verification in `app/auth.php` and `app/student_auth.php`. There are no APP_KEY consumers for encrypted persistent records, session-cookie encryption, signed URLs, PAOS documents, or private document authorization. PHP sessions are server-side and use the existing `auth_version` mechanism; changing APP_KEY does not invalidate those sessions.

The key was changed to a newly generated 64-character hexadecimal value. Before rotation, the active database had zero unexpired, unconsumed, unrevoked OTP challenges. Expired and consumed OTP history was preserved. Thus there were no live login/reset challenges to disrupt. A synthetic OTP HMAC plus password-hash round trip passed with the new key; no OTP was sent or stored. Existing session authentication state and PAOS records were not changed.

### SMTP — verified

The application uses Google Gmail SMTP AUTH at `smtp.gmail.com:587` over STARTTLS. The configured replacement credential authenticated successfully in a connection-only PHPMailer check. A separate check using the old credential recovered privately from the restricted patch was rejected by the SMTP AUTH exchange (provider rejection response 535). No email was sent. This confirms the previous credential is no longer accepted; the replacement remains usable. The available browser was not signed in to Google, so the App Password management page itself was not inspected.

### PaddleOCR — verified

The local PaddleOCR service is enabled and active at `127.0.0.1:8001`. The current configured bearer token returned HTTP 200 and a healthy service response. The prior token recovered privately from the restricted patch also returned HTTP 200 and was byte-for-byte equal to the configured token. Therefore the replacement was not installed and the exposed token remains active. No evidence image was uploaded.

## Focused verification results

- **Database:** PASS — fresh active application PDO connection resolved to `evsu_petition_system`; schema marker 35; feature flag reads disabled. New principal retained the previous grant set; old principal is locked.
- **Authentication entry points:** PASS — localhost Student Login and Employee Login both returned HTTP 200 after rotation. The reused Phase 3.3 isolated authenticated test evidence covers successful student and employee sign-in and role restrictions. This remediation did not use real account passwords or alter sessions.
- **APP_KEY-dependent OTP:** PASS — synthetic HMAC/hash verification round trip using the new key; zero live OTP challenges at rotation.
- **SMTP:** PASS — configured replacement authenticated over TLS; old credential from the private patch was rejected with SMTP response `535`. No email was sent.
- **OCR:** FAIL — current token returned HTTP 200, but the old patch token also returned HTTP 200 and matched the current token. No evidence upload.
- **PAOS:** PASS — Apache-side read-only verification checked all 7 active PAOS version files against their stored SHA-256 values; 0 mismatches.
- **Environment protection:** PASS — `.env` mode `640` with Apache read ACL; HTTP `/.env` returned 403; Git ignores and does not track `.env`.
- **Sanitized Phase 3.3 deployment patch:** unchanged SHA-256 `806b4734ecedb95c7443c87b64c953d5c413ddffa32411316c0a8a56bee34837`; mode `600`; no environment file or secret-setting references.
- **System rules:** workflow flag remains `0`; database schema marker remains 35. No migration, financial assessment, approval, payment, PAOS, prerequisite, or feature-flag change was made.

## Original security gate at initial remediation snapshot (superseded)

**GATE FAIL — do not deploy or enable Phase 3.3.** The deployment-resume check reconfirmed Gmail replacement authentication and rejection of the prior Gmail credential, and the local database, APP_KEY, environment-protection, and PAOS checks passed. The old PaddleOCR bearer token is still accepted: the current configured token and old patch token are equal, and both returned HTTP 200. Rotate the local OCR token with the protected helper, then verify new-token HTTP 200 and old-token HTTP 401 before deployment. No secret values were printed, no email was sent, and no evidence image was uploaded. `CASHIER_FINANCIAL_WORKFLOW_ENABLED` remains `0`.

## Prepared helper protection

Both helper files remain outside the Git worktree, mode `700`, owned by `kean:kean`. Their syntax checks passed. The SMTP helper should not be rerun; the Gmail replacement is verified. Run the OCR helper because the OCR rotation is not verified:

- `/home/kean/.local/share/evsu/phase3_staging/phase331/set-gmail-smtp-password.php`
- `/home/kean/.local/share/evsu/phase3_staging/phase331/rotate-local-ocr-token.py`

Their syntax checks passed. Neither helper contains an actual credential.


## Superseded interim helper diagnosis

The readiness-race note below was an interim hypothesis and is superseded by the later exact NUL-delimiter and interruption-handling diagnosis.

## 2026-12-05 final targeted helper diagnosis

**Current OCR status: pending privileged consistency check; no further rotation was performed.** A fresh secret-safe check found the active application token returns authenticated /health HTTP 200 with a healthy body. The sole original-token candidate parsed from the restricted secret-bearing patch returns HTTP 401 and does not match the active application token. The running PaddleOCR process contains one token entry and it matches the active application token. An unauthenticated health request returns HTTP 401, as expected. The service environment file at /etc/evsu/paddleocr.env is root-only and could not be compared in this session; sudo -n reported that a password is required.

### Exact root cause

The failed extended helper used data.split(b'\\0') for /proc/<pid>/environ. That delimiter is the two literal bytes backslash and zero, while Linux separates environment entries with NUL bytes. The parser therefore never found PETITION_OCR_TOKEN, so running_token_matches() returned false even when the running process had the correct active token. wait_ready() required both HTTP 200 and that process match, so it could never return success and continued until timeout or interruption.

The earlier helper caught Exception but not KeyboardInterrupt. Ctrl-C raises KeyboardInterrupt, which bypassed rollback. The observed present state—active app token differs from the old patch token, current app health is 200, old token is 401, and the process matches the app—is consistent with the interrupted run having installed the replacement but failed its process-token verifier. The old helper emitted no stage/status diagnostics, so its final wait result cannot be recovered. Token parsing from .env and the Authorization: Bearer header were correct; the defect was the /proc delimiter and interruption handling.

### Repair and tests

The protected helper at /home/kean/.local/share/evsu/phase3_staging/phase331/rotate-local-ocr-token.py now splits the process environment on the actual NUL byte. Its read-only --check mode reports only stage, HTTP status, elapsed milliseconds, error category and pass/fail; it compares active app, root-owned service-file and process values without displaying them, checks current HTTP 200 and original-token HTTP 401, and does not modify files.

Rotation mode now refuses to rotate again when the original token is already rejected. It catches Ctrl-C, SIGTERM and SIGHUP during its write/restart sequence, restores both exact pre-run configuration files, verifies byte-for-byte consistency, restarts the prior service configuration and checks its health. Rollback diagnostics are sanitized. SIGKILL and power loss cannot be handled by a Python signal handler.

Helper SHA-256: e4efe7921d6613723165bd838289fe84552741645446b08a468bab425bea105f
Isolated test SHA-256: 4166b59210a288fa1c132d9ba8b06e0bf4c41f7b9a467830c27e29fc0d3b7d44

Seven isolated helper tests passed: configuration parsing and duplicate rejection, NUL-delimited process parsing, bearer header construction, sanitized readiness diagnostics, read-only current/old-token checks, interrupted-write rollback of both configurations, and skipping a redundant rotation when the old token is already rejected. The helper is mode 700 and the synthetic-only test file is mode 600. No actual credential was rotated or changed in this turn.

### Required administrator action

Run this read-only check from an interactive terminal:

    sudo python3 /home/kean/.local/share/evsu/phase3_staging/phase331/rotate-local-ocr-token.py --check

It prints no credential values and performs no writes. If it reports PASS, the OCR token replacement is verified and no rotation is needed. Do not run rotation again unless this check reports the original token accepted. If it reports FAIL, share only its sanitized stage/status/error lines for diagnosis.

The financial workflow remains disabled: CASHIER_FINANCIAL_WORKFLOW_ENABLED=0.


## 2026-12-05 final original-token reference fix

The privileged check's only failure was reference resolution. Sudo changing HOME was not the cause: the helper uses a fixed absolute path, /home/kean/.local/share/evsu/phase3_staging/PAYMENT_PHASE_3_PRIVATE_STAGING.patch. The file exists, is owned by kean, and is mode 600; the prior privileged check had already read the app and service settings and confirmed process synchronization.

The patch is a unified diff. Its original credential is a removed setting in the active .env section, with a leading minus sign. The helper parser skipped all removed lines and therefore returned no reference candidates. The parser now extracts only removed PETITION_OCR_TOKEN assignments from .env diff sections, ignores added assignments and other files, and continues using the absolute path.

Fresh secret-safe verification found exactly one reference candidate. The current application token differs from it, returns healthy HTTP 200, and the original reference token returns HTTP 401. Combined with the previously returned privileged PASS results for app/service and running-process consistency, the OCR credential verification gate is **PASS**. No credential was changed or rotated in this repair.

Ten isolated helper tests passed, including removed .env hunk parsing, ignoring unrelated/addition-only settings, confirming the absolute path is unaffected by a changed HOME, and checking both no-repeat rotation and existing rollback behavior. Helper SHA-256: f392f3185137a8589654d3b33b234a68daf2a9a90af039b71c31b60683862350. Test SHA-256: 74d431e46a73526ab37e1fbbca3497a1e784067031b0841d5c207566ca9da81d.

For a consolidated privileged read-only transcript, run:

    sudo python3 /home/kean/.local/share/evsu/phase3_staging/phase331/rotate-local-ocr-token.py --check

The command only reads protected configuration, checks HTTP authentication, and prints sanitized statuses. It will not rotate the working token. CASHIER_FINANCIAL_WORKFLOW_ENABLED remains 0.


## 2026-12-05 deployment-resume confirmation

The latest OCR evidence remains current: active-token health HTTP 200, original restricted-patch token HTTP 401, and the last privileged helper output confirmed app/service plus app/process configuration matches. No credential was changed during deployment preparation. The OCR credential gate remains PASS. The financial workflow remains disabled.
