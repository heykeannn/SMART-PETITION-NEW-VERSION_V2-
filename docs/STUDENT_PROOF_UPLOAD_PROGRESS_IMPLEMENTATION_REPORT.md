# Student Proof Upload Progress — Implementation Report

**Date:** 2026-12-01
**Project:** SMART-PETITION (`/opt/lampp/htdocs/SMART-PETITION-BACKUP`)
**Scope:** Real-time upload progress for student academic proof / evidence uploads
**Status:** Implemented and verified (unit-level HTTP, database, and headless-browser tests: 23/23 checks passed)

---

## 1. Objective

Give students truthful, live feedback while their academic proof files upload, without changing any academic rule, approval workflow, eligibility decision, or institutional verification policy.

The feature reports **actual bytes transmitted**, a **smoothed remaining-time estimate**, and an explicit lifecycle (ready → uploading → processing → success/failed/cancelled). It never fabricates a percentage, never reports success before the server confirms storage, and never implies that academic verification has occurred.

---

## 2. Scope Boundaries (unchanged behaviour)

The following were deliberately **not** modified:

| Area | Status |
| --- | --- |
| Prerequisite Management rules (`app/curriculum_management.php`, `subject_prerequisites`) | untouched |
| PAOS document generation (`app/paos.php`, `app/paos_pdf.php`) | untouched |
| Accounting / payment assessment (`accounting/*`, `app/accounting_*`) | untouched |
| Approval workflow (`workflow.php`, `app/petitions.php` logic) | untouched |
| Eligibility engine (`app/academic_setup.php`, `curriculum_subjects.prerequisite_verification_status`) | untouched |
| Institutional verification policy / reviewer actions (`app/academic_evidence.php`, `employee/academic_verification.php`) | untouched |
| Upload endpoint surface | **no new endpoint added** |
| Third-party libraries | none added |

Only the *presentation* of an in-flight upload changed. The same form, the same POST target, the same validation, and the same database writes are used.

---

## 3. Files Changed

| File | Change |
| --- | --- |
| `assets/js/student_upload_progress.js` | **New** (491 lines). XHR upload-progress module: byte accounting, smoothed ETA, state machine, cancel/retry, indeterminate fallback, form interception. |
| `app/apply_petition.php` | Added a backward-compatible JSON response branch (lines 13–19, 37–42, 48–53, 55–57) that activates **only** for `X-Requested-With: XMLHttpRequest`. |
| `student/student_apply.php` | Added two progress host elements — `#prerequisite_upload_progress` (line 142) and `#reason_upload_progress` (line 162) — plus the script include at line 248. |
| `assets/css/student_apply.css` | Appended `.upload_progress*` styles: maroon theme, bar transition, indeterminate animation, success/failure tones, responsive rules. |

No database migration was required. No `.env` change was required.

---

## 4. How Progress Is Measured

### 4.1 Real byte events only

Progress comes exclusively from the browser's own transfer counters:

```js
xhr.upload.addEventListener("progress", (event) => {
    if (event.lengthComputable) this.updateProgress(event.loaded, event.total);
    else this.updateIndeterminate(event.loaded);
});
```

- `loaded` / `total` are supplied by the network stack; nothing is simulated.
- If `event.lengthComputable` is `false`, the panel switches to an **indeterminate** bar (animated stripe) and shows `"<bytes> uploaded"` instead of a fabricated percentage.

### 4.2 Percentage rules

- `percent = Math.floor((loaded / total) * 100)`, clamped to `0…100`.
- The bar is capped at **99 %** while `loaded < total`, so `100 %` can only appear when every byte has actually left the client.
- At `loaded >= total` the state moves to **processing** (see §5) rather than success.

### 4.3 Smoothed ETA

```
SPEED_WINDOW_MS = 6000      // rolling sample window
SPEED_SMOOTHING = 0.35      // new sample weight, 0.65 retained
```

- Instantaneous speed is measured across a rolling 6-second window (so a single stalled tick cannot collapse the estimate).
- The displayed speed is exponentially smoothed: `speed = 0.35 × instant + 0.65 × previous`.
- ETA = `(total − loaded) / smoothedSpeed`.
- Guards return the literal `"Calculating..."` when the speed is `0`, non-finite, or the remaining time is negative — so `NaN`, `Infinity`, and negative values are structurally impossible.
- Output formatting: seconds under a minute (`~41 seconds`), otherwise minutes and seconds (`~2 min 5 seconds`). At completion it reads `Complete`; during post-transfer wait it reads `Processing on server...`.

---

## 5. State Machine

| State | Trigger | Visible text |
| --- | --- | --- |
| `ready` | file selected / reset | filename, size, `0 %`, `0 B / <total>` |
| `uploading` | first byte event | `Uploading proof...` + live % / bytes / ETA |
| `processing` | `loaded >= total`, response not yet received | **`Upload complete. Processing your file...`** (exact) |
| `success` | HTTP 2xx **and** JSON `ok:true` | server-supplied confirmation, e.g. *“…received and remains pending authorized academic review.”* |
| `failed` | client validation, HTTP 4xx/5xx, network error, timeout | specific message + **Retry** |
| `cancelled` | user pressed Cancel | `Upload cancelled.` + guidance to re-check before re-uploading |

Key guarantees enforced in code and re-checked in tests:

1. `processing` text is exactly `"Upload complete. Processing your file..."`.
2. `success` is only reached inside the XHR `load` handler after parsing a JSON body with `ok === true`.
3. On success the browser then navigates to the server-provided `redirect` URL, so the existing flash message still renders on the destination page.
4. Success text uses “received / pending review” language and never asserts verification or approval.

---

## 6. Backend Integration (no new endpoint)

`app/apply_petition.php` already handled both form actions (`upload_prerequisite_evidence`, `submit_petition`). The only addition is a response-format switch:

```php
$asyncUpload = strcasecmp((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''), 'XMLHttpRequest') === 0;

$sendUploadResult = static function (array $payload, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
};
```

- **Success (200):** `{ok:true, message, redirect, proof_id | petition_id}`.
- **Domain rejection (422):** `{ok:false, message}` — the same `DomainException` text a normal post would flash.
- **Non-AJAX requests:** identical code path as before — `flash()` then `redirect()`. Nothing changes for browsers with JavaScript disabled.

CSRF failure is still raised by `check_csrf()` in `app/bootstrap.php` **before** the handler runs, so it returns HTTP 419 with its existing plain-text body; the client maps that to a “form expired” message and offers Retry.

### Preserved safeguards

- CSRF token validation (`check_csrf`, HTTP 419).
- Authentication + student ownership checks.
- `finfo` MIME allow-list (PDF / JPEG / PNG) plus extension check.
- 5 MB size ceiling.
- Randomized 24-byte storage keys; `move_uploaded_file` into the configured upload directory.
- Database transaction + rollback around proof/petition creation.
- Duplicate-submission prevention (one pending proof per prerequisite; one active petition per subject+term).

---

## 7. Test Environment

| Item | Value |
| --- | --- |
| Database | `evsu_upload_progress_test_20261201` (disposable clone; **production `evsu_petition_system` never written**) |
| Schema | Schema-only dump of production (43 tables, `schema_versions` = 24) |
| Reference data | Catalog tables copied: programs, semesters, subjects, offerings, curriculum definitions/requirements/notes, settings |
| Student | Synthetic: `Upload TestStudent`, program 1, year 2, target 2nd Semester, enrollment `semester_id 7` |
| Prerequisite edge | Seeded **in the clone only**: `IT 223 (cs 26) → IT 243 (cs 27)` so prerequisite-evidence controls render |
| Petition subject | `IT 223 (cs 28)` — verified, no prerequisites, submission-eligible |
| Web server | `php -S 127.0.0.1:8098` with `DB_DATABASE`, `UPLOAD_DIR`, `SESSION_SECURE=0`, isolated session dir |
| Upload storage | `/tmp/opencode/upload-progress-uploads` (isolated, `0700`) |
| Browser | Playwright 1.65.1 + Chromium 159 headless shell |
| Network shaping | Chrome DevTools Protocol `Network.emulateNetworkConditions` (real throttling, not timers) |

No production academic records were used. The synthetic password lives only in a `0600` file outside the repository and is not reproduced here.

---

## 8. Test Results

### 8.1 HTTP contract (curl against the isolated server)

| Scenario | Result |
| --- | --- |
| AJAX prerequisite evidence upload | `200`, `Content-Type: application/json`, `{"ok":true,…,"proof_id":1}` |
| AJAX duplicate prerequisite evidence | `422`, `{"ok":false,"message":"Subject evidence for this prerequisite is already awaiting review."}` |
| AJAX petition + reason file | `200`, `{"ok":true,…,"petition_id":22}` |
| AJAX duplicate petition | `422`, `{"ok":false,"message":"You already have an active petition for this subject and term."}` |
| Invalid CSRF token | `419`, original plain-text body preserved |
| Non-AJAX POST | unchanged redirect + flash (regression-checked by page navigation in the browser run) |

### 8.2 Database invariants after all attempts

| Table | Rows | Note |
| --- | --- | --- |
| `academic_proofs` | **1** | `proof-large-2_4mb.pdf`, 2 400 016 bytes, `pending`, purpose `subject_record` |
| `petitions` | **1** | `EVSU-P-094097B37313`, status `pending` |
| `petition_documents` | **1** | `proof-reason-1_2mb.pdf`, 1 200 016 bytes |
| Stored files | 2 | both under randomized 24-byte hex keys |

The single proof and single petition survive: an invalid-file attempt, a mid-upload cancellation, an injected network failure, a successful retry, a full petition upload, and a duplicate attempt that was rejected at 422. **No duplicate records were created by any retry or repeated submission.**

### 8.3 Browser acceptance — 23/23 checks passed

Throttled transfers: 2.3 MB at 160 KB/s (prerequisite) and 1.2 MB at 140 KB/s (petition reason).

| # | Check | Result |
| --- | --- | --- |
| 1 | Invalid file rejected before any network request | PASS |
| 2 | Cancel state reached mid-transfer | PASS |
| 3 | Network failure surfaced with Retry visible | PASS |
| 4 | Uploading state observed | PASS |
| 5 | Intermediate percentage observed | PASS |
| 6 | Processing state observed with “Processing” text | PASS |
| 7 | Success state observed | PASS |
| 8 | Success text mentions review, never “verified/approved” | PASS |
| 9 | ETA derived from measured speed | PASS |
| 10 | No `NaN` / `Infinity` / negative ETA | PASS |
| 11 | Percentage never exceeded 100 | PASS |
| 12 | `100 %` only when `loaded == total` | PASS |
| 13 | Processing precedes success | PASS |
| 14 | Success coincides with server confirmation (±1 s) | PASS |
| 15 | Resume flash rendered after server confirmation | PASS |
| 16 | Petition upload showed intermediate percentage | PASS |
| 17 | Petition processing state displayed | PASS |
| 18 | Petition success only after server response | PASS |
| 19 | Petition success does not claim verification | PASS |
| 20 | My Petition page reached with reference number | PASS |
| 21 | Server duplicate rejection surfaced with Retry | PASS |
| 22 | Mobile panel fits viewport (no horizontal overflow) | PASS |
| 23 | No uncaught browser errors | PASS |

**Observed live progression (prerequisite, 2.3 MB @ 160 KB/s):**

```
09:07:41.561Z  0 %    0 B / 2.3 MB       Calculating...               Uploading proof...
09:07:42–55Z   1…99 % (every integer)    ~41s → ~12s (monotonic)      Uploading proof...
09:07:56.257Z  100 %  2.3 MB / 2.3 MB   Processing on server...      Upload complete. Processing your file...
09:07:56.381Z  100 %  2.3 MB / 2.3 MB   Complete                     Upload successful. Prerequisite evidence was received and remains pending authorized academic review.
```

Percentages advanced through **all 101 integer values** with no gaps or jumps on the prerequisite path, and the ETA decreased monotonically (41→25→20→17→16→15→14→13→12 s). The petition path produced a coarser-but-monotonic 0→100 with ETA 20→6 s.

**Mobile layout (390 × 844):** panel 340 px wide, left 25 px, right 365 px, `scrollWidth === viewport`, i.e. no horizontal overflow.

Screenshots captured:
- `/tmp/opencode/upload-progress-desktop-mid-upload.png`
- `/tmp/opencode/upload-progress-desktop-success.png`
- `/tmp/opencode/upload-progress-mobile-ready.png`

Full machine-readable results: `/tmp/opencode/upload-progress-browser-results.json`.

---

## 9. Edge Cases Covered

| Situation | Behaviour |
| --- | --- |
| Unsupported extension/MIME | Rejected client-side before any request; panel shows `failed` with the reason. |
| File over 5 MB | Server rejects; 422 (or 419 on stale token) rendered with Retry. |
| Unknown total (`lengthComputable = false`) | Indeterminate bar + “<bytes> uploaded”; no invented percentage. |
| Slow network / throttling | ETA smooths over a 6 s window; decreases monotonically in tests. |
| Connection drop mid-transfer | XHR `error` → `failed`, explicit interruption message, Retry available. |
| User cancels | `abort()` → `cancelled`; message warns the server may still be finishing and to check before re-uploading. |
| Timeout | `failed` with timeout guidance. |
| Stale CSRF (419) | “Your form expired. Reload the page and sign in again, then retry.” |
| Session expiry (401/403) | “Your session is no longer authorized…” |
| Service unavailable (503) | Temporary-unavailability message. |
| Server-side domain rejection (422) | Displays the server’s own message verbatim (e.g. duplicate petition). |
| Unexpected HTML response (e.g. login redirect) | `failed` with “session may have expired” guidance. |
| New file selected | Panel fully reset to `ready` with fresh name/size/0 %. |
| Retry | Reuses the same `FormData` flow; no duplicate DB rows (verified). |
| Submission without a reason file | Native form submit is preserved; interception only engages when a file is attached. |
| Buttons during transfer | Submit controls are disabled while in-flight and stay disabled through redirect. |

---

## 10. What the Student Sees

- Filename (ellipsised) and human-readable size.
- Maroon (`#8b1210`) panel, 0–100 % numeral, animated fill bar.
- `transferred / total` byte counter with tabular numerals.
- ETA on the right (“Calculating…”, `~N seconds`, `~M min S seconds`, `Processing on server...`, `Complete`).
- Status line and, when relevant, an inline error box.
- Cancel button during transfer; Retry after failure.

The existing EVSU maroon palette, card/step layout, OCR preview, and responsive rules are preserved; the new styles only add a self-contained panel below each upload control.

---

## 11. Deployment Notes

1. Deploy the four files; no migration, no new route, no config change.
2. Cache busting is automatic — the script tag uses `filemtime()` like the neighbouring assets.
3. JavaScript remains optional: without it, the form posts normally and the server redirects/flashes exactly as before.
4. Verify after deploy:
   - `php -l app/apply_petition.php && php -l student/student_apply.php`
   - `node --check assets/js/student_upload_progress.js`
   - upload one small PDF and one ~2 MB PDF; confirm intermediate percentages, monotonic ETA, the exact processing string, and a single row in `academic_proofs`.

---

## 12. Verification Commands Used

```bash
php -l app/apply_petition.php
php -l student/student_apply.php
node --check assets/js/student_upload_progress.js
node upload_progress_browser_test.js      # 23/23 checks
mysql -e "SELECT COUNT(*) FROM academic_proofs;"   # 1
mysql -e "SELECT COUNT(*) FROM petitions;"          # 1
```

---

## 13. Cleanup

The isolated database `evsu_upload_progress_test_20261201`, its grant, the `php -S` instance on `127.0.0.1:8098`, the session directory, and the isolated upload directory are all disposable and can be dropped/stopped at any time. Production `evsu_petition_system` was never written to and retains its original schema version 24 and data.
