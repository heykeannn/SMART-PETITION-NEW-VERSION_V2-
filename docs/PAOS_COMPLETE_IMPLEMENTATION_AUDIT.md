# PAOS Complete Implementation Audit

**Project:** Smart Petitioned Subject Management System (EVSU – Ormoc Campus)
**Scope:** Petition and Agreement to Offer A Course or Subject (PAOS / `EVSU-ACA-F-012`)
**Audit type:** Read-only diagnostic audit. No application file, database record, or dependency was modified.
**Audit date:** 27 November 2026
**Report file:** `docs/PAOS_COMPLETE_IMPLEMENTATION_AUDIT.md` (the only file created by this audit)

---

## 0. Environment verification (actually checked)

| Item | Verified value | Method |
|---|---|---|
| Project root | `C:\xampp\htdocs\Smart_Petitioned_Subject_Management_System_EVSU-main` | `git status`, directory listing |
| PHP | `8.2.12` (ZTS, Windows) at `C:\xampp\php\php.exe` | `php -v` |
| Database server | MariaDB `10.4.32` | `SELECT VERSION()` |
| Active database | `evsu_petition_system` | `SELECT DATABASE()` |
| DB tables | 33 tables present | `SHOW TABLES` |
| Git state | 1 commit (`51019ee Checkpoint before risky system changes`); **all PAOS work is uncommitted** | `git log`, `git status --short` |
| PDF library | `vendor/tcpdf/` – TCPDF **6.6.2** (`vendor/tcpdf/VERSION`) | file read |
| Private upload root | `UPLOAD_DIR=C:/xampp/evsu_uploads` (outside document root, enforced by `upload_directory()`) | `.env` + runtime check |
| PAOS storage | `C:/xampp/evsu_uploads/paos` → **does not exist** | filesystem check |
| Reference form | `PAOS.pdf` – 1 page, 612×1008 pt, **image/vector only, no extractable text** | pypdf inspection |
| Migration 017 | recorded in `schema_versions` at `2026-11-26 17:01:15` | SQL |
| Apache log | 2 PAOS generation failures recorded (see §17) | `C:\xampp\apache\logs\error.log` |

**Audit safety:** The only runtime executions were (a) read-only SQL, (b) `php -l`, and (c) an **in-memory** render of `app/paos_pdf.php` (source patched in memory only, output written to the OS temp folder, never to the project). No PAOS record, approval, payment, or file was created, changed, or deleted.

---

## A. Executive Summary

The PAOS **data model, registry, authorization model, and workflow wiring are largely in place**, but the **PDF generation pipeline is non-functional in the current environment**. As a result the feature has **never produced a single document in this installation**.

### The four blocking facts

1. **`app/paos_pdf.php:16` calls `$pdf->AliasNbPages()`.** TCPDF 6.6.2 (the version in `vendor/tcpdf/`) **removed** that method; only `getAliasNbPages()` exists (`vendor/tcpdf/tcpdf.php:13738`). Every call to `paos_render_pdf()` dies with `Error: Call to undefined method TCPDF::AliasNbPages()`.
2. **`app/paos_pdf.php:110/116/120`** – `paos_pdf_field()` is declared `: int` but `getStringHeight()` returns `float`, and `max(16, float)` stays `float`. Under `declare(strict_types=1)` this raises `TypeError: Return value must be of type int, float returned`.
3. **`app/paos_pdf.php:54/110`** – the running `$rowY` becomes a `float` after the first field, but the parameter is `int $y` → `TypeError: Argument #4 ($y) must be of type int, float given`.
4. The result is already persisted in production data: `paos_documents.paos_id=1` (`group_id=21`, control `EVSU-PAOS-2026-000001`) is stuck in `status='generation_failed'`, `current_version=0`, `pending_stage=1`, with **zero** rows in `paos_document_versions` and **no** file in storage. The audit log confirms two failed attempts (`paos_generation_failed`, 18:24:05 and 18:24:52 UTC).

### How it got here (evidence-based)

`docs/PAOS_IMPLEMENTATION_PROGRESS.md` §3 states that `AliasNbPages()` was **added** to “fix footer page totals”. `MEMORY.md` records the same change. `app/paos_pdf.php` was last written at `01:44` local; the last successful test PDF in `tmp/pdfs/` is dated `01:04` – i.e. **before** that edit. The change that the progress report claims as a fix is the change that broke rendering. The progress report’s “22 PASS / 0 FAIL” table is therefore **not an accurate statement of the current system state**.

### What is genuinely sound

- Registry schema, uniqueness constraints, and one-document-per-group rule (DB-enforced).
- Control-number format and uniqueness (`EVSU-PAOS-YYYY-NNNNNN`, `uq_paos_control`).
- Approval ordering: the workflow action commits **first**, then PAOS generation is attempted; a PAOS failure never blocks or repeats an approval.
- Sequential stage enforcement (`current_stage` must equal `step-1`), duplicate-stage suppression (`uq_paos_stage`), and fail-closed “previous snapshot required” rule.
- Private PDF storage outside the web root, SHA-256 verification, `hash_equals()` comparison, path-traversal-safe `file_key` regex, role/record-level authorization in `paos_document.php`.
- Rejection/cancellation closure with actor, reason and timestamp.
- Retry is idempotent by design and never repeats the approval.

### Bottom line

**The PAOS feature is NOT WORKING end-to-end.** It is approximately “backend-complete, renderer-broken, and un-deployed for fresh installs”. Three one-line-class fixes in `app/paos_pdf.php` would make rendering work (verified in memory, see §11), but they must not be applied until authorised.

---

## B. Complete File Inventory

### B.1 Newly created – core PAOS

| File Path | New/Modified/Existing | File Type | Purpose | Connected Files | Current Status | Issues |
|---|---|---|---|---|---|---|
| `app/paos.php` | New | PHP service | Registry, snapshots, stage generation, authorization, verification | `app/petitions.php`, `app/paos_pdf.php`, `app/group_accounting.php`, DB | Logic sound; no generation ever completed | PAOS-006, 009, 010, 012, 021, 023, 025 |
| `app/paos_pdf.php` | New | PHP / TCPDF renderer | Renders `EVSU-ACA-F-012` PDF from snapshot | `vendor/tcpdf/tcpdf.php`, `assets/icons/evsu_logo_paos.jpg` | **Fatal at runtime** | PAOS-001, 002, 003, 013, 028 |
| `app/paos_view.php` | New | PHP view helpers | Notice, actions, status badge, summary, version history | `app/paos.php`, `paos_documents.php`, `workflow.php` | Renders HTML correctly | PAOS-007, 008 |
| `paos_documents.php` | New | Page (dept head / accounting / superadmin) | Registry, exact search, verify, history, retry | `app/page.php`, `app/paos.php`, `app/paos_view.php`, `assets/css/paos.css`, `assets/js/paos.js` | Loads; availability fallback unreachable | PAOS-004, 006, 014, 015 |
| `paos_document.php` | New | Endpoint | Authorized PDF view/download with integrity check | `app/paos.php`, `UPLOAD_DIR/paos` | Correct authz + hash + safe headers | — |
| `assets/css/paos.css` | New | CSS | PAOS card/table/badge/notice styling (39 selectors) | PAOS pages | OK; only shares `status_badge`/`badge_dot` with existing CSS | — |
| `assets/js/paos.js` | New | JS | Uppercase control input, dismiss notices | `paos_documents.php` only | Works where loaded | PAOS-008 |
| `assets/icons/evsu_logo_paos.jpg` | New | Image | PDF header logo | `app/paos_pdf.php:169` | Valid JPEG 165×165 | — |
| `assets/database/migrations/017_paos_document_registry.sql` | New | SQL migration | Creates `paos_documents`, `paos_document_versions` | `tools/migrate_paos.php` | Applied; matches live DB | PAOS-005 |
| `tools/migrate_paos.php` | New | CLI migration | Idempotent, locked, verifies columns/indexes, records v17 | 017 SQL, `schema_versions` | Correct; requires explicit DB name | — |

### B.2 Newly created – supporting / workflow UI

| File Path | New/Modified/Existing | File Type | Purpose | Connected Files | Current Status | Issues |
|---|---|---|---|---|---|---|
| `campusdirector/view_petition.php` | New | Page | Campus Director review + PAOS notice + decision form | `app/petitions.php`, `app/paos.php`, `app/paos_view.php` | Works; department scoping caveat | PAOS-011 |
| `assets/css/approval_remarks.css` | New | CSS | Suggested-remarks chips, help text | `workflow.php`, `department_head/view_petition.php`, `campusdirector/view_petition.php` | OK | — |
| `assets/js/approval_remarks.js` | New | JS | Chips, reject confirmation, remark validation | Same pages | OK | — |
| `assets/css/workflow.css` | New | CSS | Approval queue layout/cards | `workflow.php` | OK | — |
| `tests/test_approval_remarks_workflow.php` | New | CLI test | Inserts fixture groups/approvals/fees | `app/petitions.php` | Never run by this audit; writes fixtures if run | Temp/test artifact |
| `docs/PAOS_IMPLEMENTATION_PROGRESS.md` | New | Documentation | Claims final completion | — | **Inaccurate** | PAOS-020 |
| `test_paos_pdf.php` | New | Debug script (project root) | Demo render | `vendor/autoload.php` (**missing**) | **Broken and web-exposed** | PAOS-016 |
| `MEMORY.md` | New | Notes | AI-session memory log | — | Untracked, not ignored | PAOS-026 |

### B.3 Newly created – temporary (git-ignored, present on disk)

| File Path | Purpose | Status |
|---|---|---|
| `tmp/paos_audit.php`, `tmp/paos_render_test.php`, `tmp/paos_schema.php`, `tmp/cols.php`, `tmp/fonttest.php`, `tmp/profiles.php` | Prior AI-session diagnostics | Debug residue; `tmp/` blocked by `.htaccess` and ignored by git |
| `tmp/pdfs/paos-render-test.pdf`, `paos-render-test.png`, `paos-render-test2.png`, `paos-browser.png`, `paos-browser-bottom.png`, `paos-logo-0-Image33.png` | Pre-fix render artifacts (01:04) | Useful only as historical evidence |

### B.4 Newly created – third-party dependency

| Path | Status |
|---|---|
| `vendor/tcpdf/` (10 files, TCPDF 6.6.2, DejaVu fonts) | Present, untracked, **not** ignored (intended to be committed). API level is newer than the renderer assumes. |

### B.5 Existing files modified for PAOS

| File Path | New/Modified/Existing | File Type | PAOS change | Current Status | Issues |
|---|---|---|---|---|---|
| `app/petitions.php` | Modified | PHP | `paos_after_decision()` hook, `approved_workflow_prefix()`, `executive_approval_dashboard()`, rejection-remark rules, membership freeze after DH approval | Works; approval never blocked by PAOS | PAOS-025 |
| `app/group_accounting.php` | Modified | PHP | `paos_after_stage($id,2)` after publication, `group_fully_paid()`, per-member payment logic | Works; trigger is correctly after commit | PAOS-010, 025 |
| `workflow.php` | Modified | Page | Full UI rewrite, PAOS notice, exec queue, remarks chips | Works | PAOS-008, 019 |
| `department_head/view_petition.php` | Modified | Page | PAOS notice + remarks UI | Notice **unstyled**; dismiss inert | PAOS-007, 008 |
| `accounting/accounting_assessments.php` | Modified | Page | PAOS notice + sidebar button | Works | — |
| `accounting/accounting_payment.php` | Modified | Page | PAOS nav; money formatting; JS amount input | Works (JS-dependent input) | Regression note K-1 |
| `accounting/accounting_dashboard.php` | Modified | Page | PAOS nav + skeleton loading | Works | — |
| `app/accounting_assessment_view.php` | Modified | View | `₱` literal + PAOS explanatory copy | Works | — |
| `app/accounting_table.php` | Modified | View | Money formatting | Works | — |
| `app/config.php` | Modified | Config | `asset_url()` cache-busting helper | Additive, safe | — |
| `assets/js/nextpage.js` | Modified | JS | `paosDocuments()` navigation | Works | — |
| `campusdirector/campusdirector_dashboard.php` | Modified | Page | `Open` button now links to `view_petition.php` + skeleton | Works | PAOS-011 |
| `department_head/departHead_dashboard.php` | Modified | Page | PAOS nav button | Works | PAOS-022 |
| `department_head/departHead_petition_groups.php` | Modified | Page | PAOS nav button | Works | PAOS-022 |
| `superadmin/admin.php` | Modified | Page | PAOS nav button | Works | PAOS-022 |
| `superadmin/admin_logs.php` | Modified | Page | PAOS nav button | Works | PAOS-022 |
| `superadmin/admin_workflow.php` | Modified | Page | PAOS nav button | Works | PAOS-022 |
| `vicepresident/vicepresident_dashboard.php` | Modified | Page | Live stats + `workflow.php?group_id=` links + skeleton | Works | PAOS-019 |
| `president/president_dashboard.php` | Modified | Page | Same as VPAA | Works | PAOS-019 |
| `.htaccess` | Modified | Config | Block `tmp/`, `PAOS.pdf` | Case-sensitive | PAOS-017 |
| `.gitignore` | Modified | Config | Ignore `tmp/`, `PAOS.pdf`, keep nested SQL | Works | PAOS-026 |

### B.6 Existing files connected but not PAOS-modified

| File Path | Role |
|---|---|
| `app/bootstrap.php` | Sessions, CSRF auto-check on every POST, error handler, security headers |
| `app/page.php` | Role gate + notifications for `paos_documents.php` |
| `app/auth.php` | `require_role()`, `DASHBOARDS`, `audit()` |
| `app/notifications.php` | Notification rendering on PAOS pages |
| `assets/database/schema/current_schema.sql` | Canonical fresh-install schema – **does not contain PAOS tables** (PAOS-005) |
| `tools/setup.php` | Installs `current_schema.sql`; does not run 017 (PAOS-005) |
| `document.php` | Generic petition-document endpoint (not PAOS; correct separate authz) |
| `PAOS.pdf` | Reference form (image-only) |

### B.7 Duplicated / orphaned / unused

| Item | Classification |
|---|---|
| `test_paos_pdf.php` | Orphaned broken debug script in web root |
| `tmp/*.php`, `tmp/pdfs/*` | Temporary AI-session diagnostics; not referenced by application |
| `MEMORY.md` | Orphaned session memory; not ignored by git |
| `paos_audit.php` etc. | Orphaned (no include/route references) |
| `docs/PAOS_IMPLEMENTATION_PROGRESS.md` | Superseded by this audit; contains incorrect status |
| No duplicated PHP function definitions | Verified by a full scan: only `tests/*` helper functions collide (expected, never loaded together) |

---

## C. File Dependency Map

### C.1 Include / require graph (actual)

```text
HTTP request
├── paos_documents.php
│     ├── app/bootstrap.php ── app/config.php ── app/auth.php
│     ├── app/page.php ── (require_role, profile, notifications)
│     ├── app/paos.php
│     │     ├── app/petitions.php
│     │     │     ├── app/auth.php
│     │     │     └── app/group_accounting.php ── app/auth.php
│     │     └── app/paos_pdf.php ── vendor/tcpdf/tcpdf.php
│     └── app/paos_view.php ── app/paos.php
├── paos_document.php
│     ├── app/bootstrap.php
│     └── app/paos.php  (→ paos_pdf.php, vendor/tcpdf)
├── workflow.php
│     ├── app/bootstrap.php, app/page.php, app/petitions.php
│     ├── app/paos.php  (→ app/paos_pdf.php → vendor/tcpdf/tcpdf.php)
│     └── app/paos_view.php
├── department_head/view_petition.php
│     ├── app/petitions.php, app/group_accounting.php
│     ├── app/paos.php, app/paos_view.php
│     └── assets/css/approval_remarks.css, assets/js/approval_remarks.js
├── campusdirector/view_petition.php
│     ├── app/petitions.php, app/group_accounting.php
│     ├── app/paos.php, app/paos_view.php
│     └── assets/css/paos.css, assets/css/approval_remarks.css
├── accounting/accounting_assessments.php
│     ├── app/group_accounting.php, app/paos.php, app/paos_view.php
│     └── assets/css/paos.css
└── accounting/accounting_payment.php
      └── assets/js/nextpage.js  (paosDocuments())
```

### C.2 Functional dependency chain (actual names)

```text
Department Head Approval
    department_head/view_petition.php  (form "decide_group")
        ↓ process_group_approval($id,'department_head',1,...)      [app/petitions.php:269]
        ↓ COMMIT (approval + group status)                         [app/petitions.php:348-349]
        ↓ paos_after_decision($id,1,'approved',$remarks)            [app/petitions.php:351]
        ↓ paos_after_stage($id,1)                                   [app/paos.php:264]
        ↓ paos_generate_stage($id,1)                                [app/paos.php:190]
            ├─ paos_create_registry()  → INSERT paos_documents, control_no   [:163-188]
            ├─ paos_source($id,1)      → petition_approvals JOIN employees    [:83-98]
            ├─ paos_initial_snapshot() → petition_groups/subjects/semesters/employees/eligible_group_members
            ├─ paos_render_pdf()       → vendor/tcpdf/tcpdf.php               [:223]  ← FATAL
            ├─ paos_storage_directory() → UPLOAD_DIR/paos (0700)
            ├─ INSERT paos_document_versions (file_key, sha256, snapshot)     [:234-239]
            └─ UPDATE paos_documents (current_version/stage/status)           [:240-241]
        ↓ audit('paos_version_generated')                          [app/paos.php:242]

Accounting Publication
    accounting/accounting_assessments.php (action=publish)
        ↓ publish_group_assessment($id)                            [app/group_accounting.php:110]
        ↓ COMMIT (group_assessments issued + fee_assessments issued) [app/group_accounting.php:130]
        ↓ paos_after_stage($id,2)                                  [app/group_accounting.php:135-140]
        ↓ paos_generate_stage(2): finance snapshot + paos_render_pdf()

Full Payment
    accounting/process_payment.php
        ↓ record_assessment_payment() → INSERT petition_approvals seq 2 (no PAOS call) [app/group_accounting.php:192-205]

Campus Director / VPAA / President
    campusdirector/view_petition.php or workflow.php
        ↓ process_group_approval($id,$role,$step,...)
        ↓ paos_after_decision($id,$step,'approved')
        ↓ paos_after_stage($id,$step) → v3 / v4 / v5(finalized)

View / Download
    paos_documents.php (link) / workflow.php (notice)
        ↓ paos_document.php?group_id=&version=&mode=
        ↓ paos_can_view() → 404 if unauthorized
        ↓ paos_version_file() → file_key regex + realpath containment + SHA-256 hash_equals
        ↓ readfile() with no-store / nosniff / X-PAOS-SHA256

Super Admin cancellation
    superadmin/* → administratively_cancel_petition_group()          [app/petitions.php:359]
        ↓ COMMIT, then paos_mark_closed($id,'cancelled',$reason)     [app/petitions.php:408-410]
```

### C.3 Broken / missing connections found

| Connection | State |
|---|---|
| `paos_render_pdf()` → TCPDF 6.6.2 | **Broken** (`AliasNbPages`, strict types) |
| `department_head/view_petition.php` → `assets/css/paos.css` | **Missing include** |
| `department_head/view_petition.php`, `campusdirector/view_petition.php`, `workflow.php` → `assets/js/paos.js` | **Missing include** (dismiss button inert) |
| `paos_documents.php` → graceful “migration not applied” state | **Unreachable** (registry query runs first) |
| `tools/setup.php` → migration 017 | **Missing** (fresh install has no PAOS tables) |
| Historical approved group → any PAOS generation path | **Missing** (no backfill; `paos.php:193` returns early) |
| Accounting registry row → viewable document | **Inconsistent** for groups without an issued assessment |
| `test_paos_pdf.php` → `vendor/autoload.php` | **Missing file** (no Composer autoloader in `vendor/`) |

Circular include (benign, `require_once`-guarded): `app/petitions.php` → `app/group_accounting.php` → (runtime) `app/paos.php` → `app/petitions.php`.

---

## D. Database Audit

### D.1 PAOS tables – actual live DDL (summarised)

**`paos_documents`** (1 row, AUTO_INCREMENT=2)

| Column | Type | Notes |
|---|---|---|
| `paos_id` | BIGINT UNSIGNED PK AI | |
| `group_id` | INT NOT NULL | `UNIQUE uq_paos_group`, FK → `petition_groups(group_id)` |
| `control_no` | VARCHAR(40) NULL | `UNIQUE uq_paos_control` |
| `form_id` | VARCHAR(30) DEFAULT `'EVSU-ACA-F-012'` | |
| `form_revision` | VARCHAR(10) DEFAULT `'0'` | |
| `current_version` | INT DEFAULT 0 | |
| `current_stage` | TINYINT UNSIGNED DEFAULT 0 | |
| `pending_stage` | TINYINT UNSIGNED NULL | retry target |
| `status` | ENUM(`in_progress`,`finalized`,`rejected`,`cancelled`,`generation_failed`) | |
| `last_error`, `closed_at`, `closed_by_user_id`, `closure_reason` | closure audit | FK `closed_by_user_id` → `users` |
| `created_at`, `updated_at`, `finalized_at` | timestamps | |
| `idx_paos_status(status,updated_at)` | index | |
| `chk_paos_version` | CHECK | version ≥ 0, stage ≤ 5, pending 1–5 |

**`paos_document_versions`** (0 rows)

| Constraint | Detail |
|---|---|
| `uq_paos_version (paos_id,version_no)` | one row per version |
| `uq_paos_stage (paos_id,workflow_stage)` | one row per stage (duplicate suppression) |
| `uq_paos_approval (approval_id)` | one approval → one version |
| `uq_paos_assessment (group_assessment_id)` | one assessment → one version |
| `uq_paos_file (file_key)` | unique stored file |
| FKs | `paos_id`→`paos_documents`, `approval_id`→`petition_approvals`, `group_assessment_id`→`group_assessments`, `actor_user_id`→`users` |
| `chk_paos_snapshot` | `JSON_VALID(data_snapshot)` |
| `chk_paos_stage` | 1–5 |
| `chk_paos_source` | stage 2 ⇒ assessment only; other stages ⇒ approval only |

**Migration ↔ live schema comparison:** migration 017 and the live tables match (all columns, 7 unique indexes, 6 FKs, 3 CHECKs). `tools/migrate_paos.php` verification list matches the live schema.

### D.2 Actual PAOS data

| paos_id | group_id | control_no | status | current_version | current_stage | pending_stage | last_error |
|---|---|---|---|---|---|---|---|
| 1 | 21 | `EVSU-PAOS-2026-000001` | `generation_failed` | 0 | 0 | 1 | “PDF generation failed. An authorized retry is available.” |

- `paos_document_versions`: **0 rows** → **no version, no snapshot, no file, no hash**.
- `C:/xampp/evsu_uploads/paos`: **directory not created** (failure occurs before storage).
- `audit_logs`: `paos_registered` (entity 21), `paos_generation_failed` ×2 (18:24:05, 18:24:52 UTC).
- `petition_groups` group 21: `under_review`, assigned instructor present, DH approval `sequence_no=1 status=approved` at `2026-11-26 18:24:05`.

### D.3 Integrity checks performed

| Check | Result |
|---|---|
| Duplicate control numbers | none (`uq_paos_control`) |
| Duplicate PAOS documents per group | none (`uq_paos_group`) |
| Duplicate versions / stages | none (0 rows) |
| Orphaned versions (no document) | none |
| Orphaned document (group missing) | none (group 21 exists) |
| Invalid status values | none |
| Missing document files | n/a (no versions) |
| Wrong version references (`current_version` > max version) | `current_version=0`, no versions → consistent |
| `current_stage` vs versions | 0 vs 0 → consistent, but `pending_stage=1` means the document is incomplete |
| `updated_at` changed on failure | **no** – failure update wrote identical values, so `ON UPDATE CURRENT_TIMESTAMP` did not fire (PAOS-024) |

### D.4 Relationship map

```text
petition_groups (group_id) ──1:1── paos_documents (group_id)         [uq_paos_group]
        │                                   │
        │                                   └──1:N── paos_document_versions (paos_id)
        │                                                   │
        ├──1:N── petitions ──1:1── fee_assessments ──1:N── payments
        │             │                 │
        │             │                 └──FK── group_assessments ──FK── paos_document_versions.group_assessment_id
        │             └──1:N── petition_group_members ──N:1── students ──1:N── student_term_enrollments
        ├──1:N── petition_approvals ──FK── paos_document_versions.approval_id
        ├──N:1── subjects ──N:1── departments
        ├──N:1── semesters
        └──N:1── employees (assigned_faculty_id / approvers / publisher)
paos_documents.closed_by_user_id ──FK── users
paos_document_versions.actor_user_id ──FK── users
audit_logs.entity_id ← group_id (PAOS audit events)
schema_versions.version=17 ← PAOS migration tracking
```

### D.5 Groups that should/could have a PAOS

| group_id | status | last approved step | PAOS docs | Versions | Observation |
|---|---|---|---|---|---|
| 4 | cancelled | 1 | 0 | 0 | pre-migration; closure only |
| 9 | cancelled | 1 | 0 | 0 | pre-migration |
| 12 | under_review | 1 | 0 | 0 | assessment published 2026-11-24 (pre-migration) → no PAOS |
| 13 | approved | 5 | 0 | 0 | **fully approved with no PAOS** (pre-migration) |
| 21 | under_review | 1 | 1 | 0 | only post-migration attempt → generation_failed |

### D.6 Database inconsistencies (environment-level)

1. **`assets/database/schema/current_schema.sql` has no PAOS tables** (grep: 0 matches) and `tools/setup.php:31` installs that file without running 017 → **fresh installs have no PAOS** (PAOS-005).
2. **`schema_versions` gaps:** recorded versions are `1,2,8,10,11,12,13,15,16,17`; **3,4,5,6,7,9,14 are absent** although later versions are applied. `students.middle_name` (migration 014) is genuinely absent; the application tolerates it via `student_middle_name_supported()` (`app/student_settings.php:5`). Pre-existing, not caused by PAOS (PAOS-018).
3. `assets/database/documentation/MIGRATION_HISTORY.md` does not mention 017.
4. A large **unrelated** database-file reorganisation is present in the working tree (schema/migration renames, `RM` status). It is not PAOS, but it raises deployment risk (see §K).

---

## E. Workflow Integration Matrix

| Role | Actual PHP File | Handler Function | PAOS Trigger | Expected Behaviour | Actual Behaviour | Status |
|---|---|---|---|---|---|---|
| Student | `student/student_apply.php` → `app/petitions.php:save_petition` | `save_petition()` | none | No PAOS at submission; group by subject+semester | No PAOS call; new submissions blocked after DH approval (`app/petitions.php:57`) | WORKING |
| Department Head | `department_head/view_petition.php`, `workflow.php` | `process_group_approval(...,1,...)` | `paos_after_decision` → `paos_after_stage(1)` | Requires approval **and** instructor; creates registry + v1 with petitioners, subject, instructor, DH; finance/later signatories blank | Registry + control number created; **v1 render fails**; status `generation_failed` | NOT WORKING |
| Accounting (draft) | `accounting/accounting_assessments.php` | `save_group_assessment()` | none | Draft must not touch PAOS | No PAOS call; flash message states fields unchanged | WORKING |
| Accounting (publish) | `accounting/accounting_assessments.php` | `publish_group_assessment()` | `paos_after_stage($id,2)` after commit | v2 with stored financial snapshot + publishing accountant | Logic present; **v2 render fails** | NOT WORKING |
| Accounting (payment) | `accounting/process_payment.php` | `record_assessment_payment()` | none (creates approval seq 2) | Full payment preserved; step 2 approval recorded | Works; no PAOS call needed | PARTIALLY WORKING (no PAOS evidence) |
| Campus Director | `campusdirector/view_petition.php`, `workflow.php` | `process_group_approval(...,3,...)` | `paos_after_decision` → `paos_after_stage(3)` | Only after prefix + full payment; v3 with CD name; control number preserved | Gates enforced; **v3 render fails** | NOT WORKING |
| VPAA | `workflow.php` | `process_group_approval(...,4,...)` | `paos_after_stage(4)` | Cannot precede CD; v4 | Gates enforced (`approved_workflow_prefix`); **v4 render fails** | NOT WORKING |
| University President | `workflow.php` | `process_group_approval(...,5,...)` | `paos_after_stage(5)` | Cannot precede VPAA; v5 → `finalized` | Gates enforced; **v5 render fails** | NOT WORKING |
| Super Admin | `superadmin/*` | `administratively_cancel_petition_group()` | `paos_mark_closed('cancelled')` | Monitoring only; no academic approval | No approval path (`workflow.php` excludes superadmin); closure works when a document exists | WORKING |
| Any approver (reject) | same as above | `process_group_approval(...,'rejected')` | `paos_mark_closed('rejected',$remarks)` | Status rejected, history preserved | Works when a document exists | WORKING |
| Any authorized role | `paos_document.php` | `paos_can_view()` | n/a | Authorized preview/download only | Correct (403/404, hash check) | WORKING |

**Accounting certification gap – determination:** the gap was **not** closed by adding a certification record. It was **re-defined**: `app/group_accounting.php:131-134` declares publication to be the single committed Accounting authorisation, and `017` encodes this in `chk_paos_source` (stage 2 ⇒ `group_assessment_id`, `approval_id IS NULL`). There is **no separate certification action, timestamp, or signature record**. Consequence: PAOS v2 can carry an accountant’s printed name before the workflow’s Accounting step (approval seq 2, created only on full payment) is committed. This is a business-rule decision, not a code defect — status **BLOCKED** pending an explicit policy decision (PAOS-010).

---

## F. Feature Status Matrix

| # | Feature | Status | Evidence |
|---|---|---|---|
| 1 | PAOS registry tables / migration 017 | WORKING | Live DDL matches 017; `schema_versions` v17 |
| 2 | One PAOS per petition group | WORKING | `uq_paos_group`; membership frozen after DH approval (`app/petitions.php:57`) |
| 3 | Permanent control number `EVSU-PAOS-YYYY-NNNNNN` | WORKING | `app/paos.php:172-175`, `uq_paos_control`; live row matches format |
| 4 | No PAOS at student submission | WORKING | `save_petition()` has no PAOS reference |
| 5 | DH approval **and** instructor required for v1 | WORKING | `app/petitions.php:321-325`, `app/paos.php:106,212` |
| 6 | v1 generation | NOT WORKING | `TCPDF::AliasNbPages()` fatal; DB `generation_failed` |
| 7 | Multiple petitioners in one document | PARTIALLY WORKING | In-memory render of the real group-21 snapshot produced 1 page with both petitioners; runtime blocked by #6 |
| 8 | Accounting draft does not update PAOS | WORKING | `save_group_assessment()` contains no PAOS call |
| 9 | v2 financial snapshot from stored assessment | NOT WORKING | Logic implemented (`app/paos.php:140-159`); render fatal |
| 10 | Full-payment requirement before CD/VPAA/President | WORKING | `app/paos.php:214`, `app/petitions.php:317`, `group_fully_paid()` |
| 11 | Campus Director v3 | NOT WORKING | Render fatal |
| 12 | VPAA v4 | NOT WORKING | Render fatal |
| 13 | President v5 finalisation | NOT WORKING | Render fatal; `finalized_at` logic present (`app/paos.php:240`) |
| 14 | Version uniqueness / history storage | WORKING | 5 unique keys + FK design; 0 rows exist |
| 15 | Control number preserved across versions | WORKING | Snapshot carries `control_no`; no regeneration in stage >1 |
| 16 | Rejection / cancellation closure with actor+reason | WORKING | `paos_mark_closed()`; `closed_at/closed_by_user_id/closure_reason` |
| 17 | Generation-failure retry | PARTIALLY WORKING | `paos_retry()` guards state and never repeats approval; retry itself fails at renderer |
| 18 | Registry UI (search, pagination, badges, history) | PARTIALLY WORKING | Page renders; broken migration fallback; dead links for accounting; `?&page=` |
| 19 | Authorized preview/download endpoint | WORKING | `paos_document.php` authz + SHA-256; no stored files exist yet |
| 20 | Role-based access control | WORKING | `paos_can_view()`, role gate, 404 on IDOR, students/faculty denied |
| 21 | Fresh-install support | NOT WORKING | `current_schema.sql` lacks PAOS; setup does not run 017 |
| 22 | Backfill for pre-migration approved groups | NOT IMPLEMENTED | `app/paos.php:193`; groups 12/13 have no PAOS |
| 23 | Accounting certification semantics | BLOCKED | Publication = certification (comment only); no certification record |
| 24 | Long petitioner lists / pagination | PARTIALLY WORKING | In-memory render with 40 petitioners → 2 pages, “Page 1 of 2”/“Page 2 of 2”, continuation header, no clipping |
| 25 | PDF visual fidelity vs `PAOS.pdf` | NOT TESTED | Reference is image-only; rasterisation blocked by host policy (see §J) |
| 26 | PAOS audit logging | WORKING | `audit_logs` shows `paos_registered`, `paos_generation_failed`, plus code paths for generated/viewed/closed |

---

## G. Complete Issue Register

| Issue ID | Severity | Finding Status | Affected File | Line/Function | Issue | Root Cause | Impact | Recommended Fix |
|---|---|---|---|---|---|---|---|---|
| PAOS-001 | CRITICAL | CONFIRMED | `app/paos_pdf.php` | `:16` `paos_render_pdf()` | `$pdf->AliasNbPages()` does not exist in TCPDF 6.6.2 | Code written for an older TCPDF API; method removed | **Every** PAOS generation throws `Error`; feature unusable; production record stuck `generation_failed` | Remove the call (use `getAliasNbPages()` only where the `{nb}` alias is consumed) |
| PAOS-002 | HIGH | CONFIRMED | `app/paos_pdf.php` | `:110`, `:116`, `:120` `paos_pdf_field()` | Declared `: int` but returns `float` | `getStringHeight()` returns float; `max(16,float)` is float; `strict_types=1` | Second fatal after PAOS-001; renderer never completes | Change return type to `float` (and callers accordingly) |
| PAOS-003 | HIGH | CONFIRMED | `app/paos_pdf.php` | `:54` call, `:110` signature | `$y` declared `int`, receives accumulated `float` | Arithmetic on `getStringHeight()` result | Third fatal in the same loop | Type the parameter `float` |
| PAOS-004 | HIGH | CONFIRMED | `paos_documents.php` | `:51` vs `:157` | Registry query executes before the `paos_available()` guard | Guard placed after data loading | If tables are missing, page returns 503 instead of the intended “run migration” message | Move `paos_available()` check (and search/verify calls) before `paos_registry()` |
| PAOS-005 | HIGH | CONFIRMED | `assets/database/schema/current_schema.sql`, `tools/setup.php` | `:31` | Fresh install schema has no `paos_documents`/`paos_document_versions`; setup never runs 017 | Migration not folded into canonical schema or installer | New deployments silently lack PAOS and hit PAOS-004 | Add 017 tables to canonical schema and/or invoke the migration in setup |
| PAOS-006 | MEDIUM | CONFIRMED | `paos_documents.php`, `app/paos.php` | `:223-228`, `:318-321` | Accounting registry renders View/Download links for documents `paos_can_view()` denies (no issued assessment) | Registry lists all docs; link rendering bypasses `paos_render_actions()`/`paos_can_view()` | Dead links → 404; confusing UX | Gate links with `paos_can_view()` or render `paos_render_actions()` |
| PAOS-007 | MEDIUM | CONFIRMED | `department_head/view_petition.php` | `:120-126`, `:386-390` | PAOS notice rendered without `assets/css/paos.css` | Stylesheet include omitted | Notice appears unstyled/broken on the primary DH screen | Add the stylesheet include |
| PAOS-008 | LOW | CONFIRMED | `department_head/view_petition.php`, `campusdirector/view_petition.php`, `workflow.php` | script blocks | `assets/js/paos.js` not loaded although dismiss buttons are rendered | Missing script includes | “Close” on PAOS notice does nothing | Include `paos.js` |
| PAOS-009 | MEDIUM | CONFIRMED | `app/paos.php` | `:193`, `:163-188` | Pre-migration approved groups can never receive a PAOS (groups 12 and 13; group 13 fully approved) | Registry only creatable through stage 1; no backfill entry point | Registry is permanently incomplete for historical petitions | Add an authorised, audited backfill tool/decision |
| PAOS-010 | MEDIUM | CONFIRMED | `app/group_accounting.php`, `017` | `:130-140`, `chk_paos_source` | PAOS v2 (accountant name) can exist before workflow step 2 is committed and before payment | Publication re-defined as certification | Document may appear Accounting-certified for a workflow-incomplete group | Add explicit certification action/record, or document the policy formally |
| PAOS-011 | MEDIUM | POTENTIAL | `campusdirector/view_petition.php`, `workflow.php`, `app/petitions.php` | `:27-28`, `:43`, `:34`, `:302-305` | CD view page scopes by `department_id`; workflow queue does not; `process_group_approval()` would reject cross-department CD approvals | Inconsistent scoping introduced with the new CD page | If a CD is assigned a department, other departments’ groups 404 in the page and fail approval | Decide campus-wide vs department scope; apply consistently |
| PAOS-012 | LOW | CONFIRMED | `app/paos.php` | `:36-45`, `:361-370` | Summary/registry show the **live** instructor name, not the stored snapshot | JOIN on `employees` instead of reading `data_snapshot` | Historical display can disagree with the PDF | Read instructor from the version snapshot |
| PAOS-013 | MEDIUM | CONFIRMED | `app/paos_pdf.php` | `:48-50` | TIME / DAYS / ROOM always blank | No such columns in `petition_groups`/`subject_offerings` | Incomplete form vs the paper original | Add scheduling fields (schema change) or accept formally |
| PAOS-014 | LOW | CONFIRMED | `paos_documents.php` | `:242` | Pagination URL becomes `?&page=N` when there is no search | `http_build_query([])` leaves `?` | Cosmetic URL defect | Build query conditionally |
| PAOS-015 | LOW | CONFIRMED | `paos_documents.php`, `app/paos.php` | `:38-40`, `:375-390` | Control-number verification reveals existence/status outside the actor’s scope | `paos_verify_control()` is unscoped | Minor information disclosure | Scope verification or reduce detail |
| PAOS-016 | MEDIUM | CONFIRMED | `test_paos_pdf.php` | `:2-4` | Root-level debug script requires non-existent `vendor/autoload.php`, has no auth/CLI guard, writes `tmp/` | Leftover test file | Unauthenticated fatal-error page in web root; would be committed | Delete or move under `tests/` with CLI guard |
| PAOS-017 | MEDIUM | CONFIRMED | `.htaccess` | `:6` | `RedirectMatch 404 /PAOS\.pdf$` is case-sensitive | PCRE case sensitivity vs case-insensitive Windows FS | `/paos.pdf` bypasses the block | Add `[NC]` / use `(?i)` |
| PAOS-018 | LOW | CONFIRMED | `schema_versions`, `assets/database/migrations/014...` | — | Tracking gaps (3–7, 9, 14) and `students.middle_name` absent | Pre-existing migration drift | Cannot trust `schema_versions` as a complete history | Reconcile tracking separately (out of PAOS scope) |
| PAOS-019 | LOW | CONFIRMED | `paos_documents.php`, `workflow.php`, dashboards | `:59-88`, `:95-110` | Navigation arrays duplicated in several files; `executive_approval_dashboard()` duplicates queue logic in `workflow.php` | Parallel implementations | Divergence risk on future changes | Centralise navigation/queue helpers |
| PAOS-020 | MEDIUM | CONFIRMED | `docs/PAOS_IMPLEMENTATION_PROGRESS.md` | §2, §3 | Claims “22 PASS / 0 FAIL” and presents `AliasNbPages()` as a fix | Report written without post-change runtime verification | Misleads operators/reviewers | Correct the report or supersede with this audit |
| PAOS-021 | LOW | CONFIRMED | `app/paos.php` | `:118` | `form_revision` hardcoded `'0'` instead of the registry column | Snapshot literal | Future revision changes ignored | Read from `paos_documents` |
| PAOS-022 | LOW | CONFIRMED | dept head / superadmin pages | — | PAOS nav missing on 4/8 DH pages and 4 superadmin pages; none for CD/VPAA/President | Partial rollout of the nav button | Inconsistent discoverability | Add consistently or centralise |
| PAOS-023 | MEDIUM | CONFIRMED | `app/paos.php` | `:332-339` | CD/VPAA/President cannot retry a generation failure they triggered | `paos_can_retry()` delegates to `paos_can_manage()` (DH/accounting/superadmin only) | Executive must escalate to another role to recover | Allow the stage actor to retry their own failed stage |
| PAOS-024 | LOW | CONFIRMED | `app/paos.php` | `:252-256` | Failure update does not change `updated_at` (identical values) | `ON UPDATE CURRENT_TIMESTAMP` requires a value change | “Last updated” misleading after failure | Set `updated_at=UTC_TIMESTAMP()` explicitly |
| PAOS-025 | MEDIUM | POTENTIAL | `app/group_accounting.php` | `:77-84`, `:160-175` | `group_fully_paid()` depends on **current** active/enrolled membership | Live joins on `users.is_active`/`student_term_enrollments` | Deactivation can make a group appear fully paid, or block stages | Snapshot eligibility or require historical membership |
| PAOS-026 | LOW | CONFIRMED | `MEMORY.md`, `tmp/*` | — | Session memory and debug artifacts left in the tree | AI-session residue | Accidental commit risk | Ignore/remove after authorisation |
| PAOS-027 | MEDIUM | NOT TESTED | `PAOS.pdf`, `app/paos_pdf.php` | whole renderer | Visual fidelity vs the original form | Reference is image-only; rasterisation blocked by host policy | Cannot certify pixel-level fidelity | Perform manual visual comparison on an authorised workstation |
| PAOS-028 | LOW | CONFIRMED | `app/paos_pdf.php` | `:141-149`, `:200-202`, `:216` | Generated form adds non-original lines (`PAOS Control Number`, disclaimer) and uses label `HEAD` | Deliberate traceability additions | Deviates from the paper form | Confirm with records office; align labels |

---

## H. Duplicate and Conflicting Implementations

| # | Conflict | Exact locations | Impact | Recommendation |
|---|---|---|---|---|
| H-1 | **Two implementations of the executive approval queue** | `app/petitions.php:192-229` (`executive_approval_dashboard()`) and `workflow.php:44-88` (inline SQL + filtering) | Dashboard counts and queue can diverge; duplicate maintenance | Retain one (recommend the shared helper) and have both call it |
| H-2 | **Two ways to render View/Download links** | `app/paos_view.php:22-44` (`paos_render_actions()`, permission-aware) and `paos_documents.php:220-230` (inline links, no permission check) | Produces PAOS-006 dead links | Retain `paos_render_actions()` everywhere |
| H-3 | **Navigation defined in three places** | `paos_documents.php:59-88`, `workflow.php:95-110`, each dashboard’s `sidebar_nav` | Divergent menus | Retain one shared nav definition |
| H-4 | **Two paths create the Accounting approval (seq 2)** | `app/group_accounting.php:196-200` (on full payment) and `workflow.php:22-41` → `process_group_approval()` | Only the payment path can succeed (full-payment gate); the other is effectively dead | Keep the payment path; document the queue behaviour |
| H-5 | **Status truth: progress document vs runtime** | `docs/PAOS_IMPLEMENTATION_PROGRESS.md` vs DB/logs | Operators believe the feature works | Retain this audit as authoritative |
| H-6 | **Duplicate `group_fully_paid` logic (resolved)** | Previously inline in `record_assessment_payment()`; now one function `app/group_accounting.php:160-175` | None now | Keep the single implementation |
| H-7 | **No duplicate PAOS PHP functions** | Full-tree scan | None | — |
| H-8 | **No duplicate PAOS CSS selectors** | `paos.css` vs other CSS: only `status_badge`, `badge_dot` shared | Intentional reuse | Keep |

---

## I. Security Findings

### I.1 Positive controls verified

- **Authentication/authorization:** `paos_documents.php` gated by `require_role(['department_head','accounting','superadmin'])`; `paos_document.php` allows six roles and re-checks `paos_can_view()` per record; unauthorized → 404 (IDOR-safe). Students and faculty are explicitly denied.
- **CSRF:** `app/bootstrap.php:43` validates CSRF on **every** POST, so the retry form is protected even though `paos_documents.php` does not call `check_csrf()` itself.
- **SQL injection:** all PAOS queries use prepared statements; the only interpolated values in `paos_registry()` are integers clamped by `max/min`.
- **Path traversal:** `file_key` must match `^[a-f0-9]{48}\.pdf$`; `realpath()` must remain inside the storage directory.
- **Integrity:** SHA-256 stored at generation and re-verified with `hash_equals()` before serving.
- **Private storage:** `UPLOAD_DIR` is enforced outside the document root (`app/petitions.php:15-26`); PAOS files use `0700` directory / `0600` file permissions.
- **Headers:** `Cache-Control: private, no-store`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: same-origin`.
- **Audit trail:** every registration, generation, view, download, closure and failure is logged.

### I.2 Vulnerabilities / weaknesses (PAOS and adjacent)

| ID | Severity | File | Finding |
|---|---|---|---|
| PAOS-016 | MEDIUM | `test_paos_pdf.php` | Unauthenticated web-reachable debug script; fatals on missing `vendor/autoload.php`; writes into `tmp/` |
| PAOS-017 | MEDIUM | `.htaccess:6` | Case-sensitive block of `PAOS.pdf`; `/paos.pdf` is served on Windows |
| PAOS-015 | LOW | `paos_documents.php`, `app/paos.php` | Control-number verification oracle across scopes |
| PAOS-023 | MEDIUM | `app/paos.php:332-339` | Executives cannot recover their own failed stage (availability, not confidentiality) |
| PRE-EXISTING-001 | **CRITICAL (pre-existing, not PAOS)** | `run_migration_web.php` | Unauthenticated, web-accessible script that executes `ALTER TABLE` on `programs`. It can mutate the same database that holds PAOS tables. Not introduced by PAOS, but it undermines every PAOS integrity control. Recommend immediate removal/protection. |
| PRE-EXISTING-002 | LOW | `paos_documents.php:104` etc. | External CDN (font-awesome) on authenticated pages; no CSP. Consistent with the rest of the app; not PAOS-specific. |

**Direct-URL exposure check:** `PAOS.pdf` is blocked (except the case bypass above); generated PDFs are outside the web root; `tmp/` and `app/`, `tools/`, `tests/`, `vendor/` are 404’d. **No PAOS PDF is directly reachable.**

**Super Admin:** has monitoring access to the registry (`paos_can_view` → true) and **no** academic approval route (`workflow.php` role set excludes `superadmin`; `process_group_approval` enforces role-step matching).

---

## J. PDF Layout Findings

### J.1 Renderer state

`paos_render_pdf()` **cannot complete** in the current environment (PAOS-001/002/003). Therefore no statement about “the current generated PDF” can be made from a real document. To separate the renderer’s layout quality from its type bugs, the audit rendered the **real group-21 snapshot** and a synthetic 40-petitioner snapshot using an **in-memory patched copy** (no file modified, output written only to the OS temp directory).

### J.2 Verified against the reference (structure)

| Requirement | Result |
|---|---|
| EVSU logo | Present (`assets/icons/evsu_logo_paos.jpg`, valid 165×165 JPEG) |
| University header + Ormoc Campus | Present, centred, boxed |
| Original form title | “Title of Form: Petition and Agreement to Offer A Course or Subject” |
| Form identifier `EVSU-ACA-F-012` | Present in the “Control No.” header cell (form id, not the PAOS number) |
| Revision number | “Revision No. 0” |
| Date | Header date = stage action date (`document_date`) |
| Agreement statements 1–3 | Present; item 2 interpolates the financial formula |
| Financial computation | v1 blank by design; v2/v3+ populated from the certified assessment |
| Subject / units / semester / school year | Populated from `subjects`/`semesters` |
| Time / days / room | **Always blank** (no schema columns) – PAOS-013 |
| Student names + numbers | “n. STUDENT-NO - Name”, one per line |
| Instructor | Uppercased snapshot name |
| Department Head / Accountant / CD / VPAA / President | Present with underlines and role labels |
| Copy Furnished | Present (HRMO, Internal Audit, Registrar, Head, Accounting, Cashiering, Dean, Instructor) |
| Footer | Slogan + disclaimer + control number + “Page X of Y” |
| Philippine peso | `₱` (U+20B1) present in extracted text (DejaVu Sans) |
| Multi-petitioner pagination | 40 petitioners → 2 pages; continuation header; correct page totals |

### J.3 Deviations / risks

1. **TIME / DAYS / ROOM always blank** (PAOS-013).
2. **Non-original lines added:** `PAOS Control Number: … | System Version N` under the header, and the disclaimer “Electronically populated names identify recorded actors…”. Intentional, but a fidelity deviation (PAOS-028).
3. **Department Head label is `HEAD`**, not “Department Head” (PAOS-028).
4. **Continuation pages have no signature block** — only the petitioner list and footer. Acceptable if the form is stapled; verify with the records office.
5. **Visual fidelity is NOT TESTED** (PAOS-027): `PAOS.pdf` is a single-page **image/vector** form with no extractable text, and PyMuPDF rasterisation is blocked by the host’s application-control policy. `pypdf` confirms 1 page at 612×1008 pt (same page size the renderer uses).
6. The historical browser screenshots in `tmp/pdfs/` (pre-fix build, 01:04) show a **garbled item-2 financial line** (“… X 3 X X 6 X 1.5 = …”). That build predates the current formula code; the current code composes `₱rate per hour × hours = ₱total (₱per student each)`. Re-test after PAOS-001..003 are fixed.

---

## K. Regression Findings

| ID | Area | Change | Risk | Status |
|---|---|---|---|---|
| K-1 | Accounting payments | `accounting/accounting_payment.php` replaced a `number` input with a hidden raw value + JS-formatted text input | Without JS the raw amount stays at the pre-filled balance; custom amounts may not submit correctly | POTENTIAL |
| K-2 | Payment → workflow advance | `record_assessment_payment()` now calls `group_fully_paid()` (per-member) instead of comparing group totals | Groups with a member lacking an issued assessment will no longer auto-advance to step 2 | POTENTIAL |
| K-3 | Approval gating | `process_group_approval()` now requires full payment for **every** step ≥ 2 and validates `approved_workflow_prefix()` | Stricter than before; existing in-flight groups may be blocked until fully paid | CONFIRMED (intended per spec) |
| K-4 | Rejection remarks | Suggested remarks are rejected as a rejection reason; remarks optional for approval | Behaviour change; covered by a new CLI test | CONFIRMED |
| K-5 | Executive dashboards | VPAA/President dashboards now read live counts and link to `workflow.php?group_id=` | If the query returns nothing, cards show 0 (expected) | NOT TESTED |
| K-6 | Campus Director dashboard | `Open` changed from a dead `<button>` to a real link | Improvement; but see PAOS-011 scoping | CONFIRMED |
| K-7 | Department Head review page | Reject confirmation moved from inline `onclick` to `data-confirm-reject` (JS) | Without JS there is no confirmation dialog | LOW |
| K-8 | Database file reorganisation (unrelated) | Migrations/schema renamed and moved; `tools/setup.php`, `run_migration.php`, `docs/SETUP.md`, migration tools updated | Any missed path breaks setup/migrations; `current_schema.sql` already lacks PAOS | CONFIRMED (see PAOS-005) |
| K-9 | `workflow.php` query rewrite | Status/stage filters and `approval_role` join added | Executive queues now include already-acted and closed groups (intended); needs end-to-end verification | NOT TESTED |
| K-10 | Student-facing | No PAOS UI for students; no notification changes | None observed | CONFIRMED |

---

## L. Recommended Repair Roadmap (do not implement yet)

### Phase 1 – Critical security and database issues
Files: `.htaccess`, `run_migration_web.php` (adjacent), `test_paos_pdf.php`, `assets/database/schema/current_schema.sql`, `tools/setup.php`, `tools/migrate_paos.php` (verification only)
1. Protect/remove `run_migration_web.php` (PRE-EXISTING-001).
2. Fix the `.htaccess` case bypass (`[NC]`).
3. Remove or relocate `test_paos_pdf.php` behind a CLI guard.
4. Fold the 017 tables into the canonical schema and make `tools/setup.php` apply them.
5. Reconcile `schema_versions` drift separately (PAOS-018).

### Phase 2 – Backend and workflow integration
Files: `app/paos.php`, `app/group_accounting.php`, `app/petitions.php`, `paos_documents.php`
1. Move the availability guard before any registry/verify query (PAOS-004).
2. Decide and implement the Accounting certification policy (PAOS-010).
3. Allow the stage actor to retry their own failed stage (PAOS-023).
4. Resolve CD department scoping consistently (PAOS-011).
5. Decide historical backfill policy and, if approved, add an audited tool (PAOS-009).
6. Make failure updates touch `updated_at` (PAOS-024).

### Phase 3 – PDF generation and document integrity
Files: `app/paos_pdf.php`
1. Remove `AliasNbPages()` (PAOS-001).
2. Change `paos_pdf_field()` return type to `float` (PAOS-002).
3. Change `$y` to `float` (PAOS-003).
4. Add scheduling fields or formally accept blanks (PAOS-013).
5. Align labels/extra lines with the records office (PAOS-028).
6. Perform the visual comparison (PAOS-027) and a 40+ petitioner test.

### Phase 4 – Registry, preview and UI
Files: `paos_documents.php`, `app/paos_view.php`, `department_head/view_petition.php`, `campusdirector/view_petition.php`, `workflow.php`, `assets/js/paos.js`, `assets/css/paos.css`
1. Use `paos_render_actions()` in the registry table (PAOS-006).
2. Add the missing `paos.css`/`paos.js` includes (PAOS-007/008).
3. Fix pagination URL (PAOS-014) and scope verification output (PAOS-015).
4. Read instructor from the snapshot in summaries (PAOS-012).
5. Complete the PAOS nav rollout (PAOS-022).

### Phase 5 – Duplicate code and unnecessary files
Files: `app/petitions.php`, `workflow.php`, `paos_documents.php`, `MEMORY.md`, `tmp/`
1. Consolidate the executive queue (H-1) and navigation (H-3).
2. Remove session/debug residue after authorisation (PAOS-026).
3. Correct or supersede the progress report (PAOS-020).

### Phase 6 – Functional and regression testing
1. End-to-end run on a **copy** of the database: DH approve → v1 → publish → v2 → pay → CD → v3 → VPAA → v4 → President → v5 (`finalized`).
2. Verify one control number across all five versions and immutable historical values after changing instructor rates/names.
3. Verify retry after a deliberately induced render failure.
4. Verify rejection at each stage and Super Admin cancellation (actor/reason/timestamp).
5. Re-test K-1, K-2, K-5, K-9.
6. Re-test access control for all eight roles, including direct URL attempts.

---

## M. Final Assessment

| Metric | Count | Basis |
|---|---|---|
| PAOS-related first-party files discovered | **38** | 17 new + 21 modified (excludes `vendor/tcpdf`, `tmp/`, `MEMORY.md`) |
| Newly created files identified | **17** | 10 core + 7 supporting |
| Modified existing files identified | **21** | §B.5 |
| Additional artefacts | **10 vendor TCPDF files, 6 `tmp/` scripts, 6 `tmp/` PDF/PNG artefacts, `MEMORY.md`** | §B.3/B.4 |
| Connected database tables | **18** | 2 PAOS + 16 existing |
| Confirmed working features | **13** | §F rows 1,2,3,4,5,8,10,14,15,16,19,20,26 |
| Partially working features | **4** | §F rows 7,17,18,24 |
| Broken features | **6** | §F rows 6,9,11,12,13,21 |
| Not implemented features | **1** | §F row 22 |
| Blocked features | **1** | §F row 23 |
| Untested features | **1** | §F row 25 |
| Confirmed CRITICAL issues | **1** | PAOS-001 |
| Confirmed HIGH issues | **4** | PAOS-002, 003, 004, 005 |
| Confirmed MEDIUM issues | **12** | PAOS-006, 007, 009, 010, 013, 016, 017, 020, 023, 025*, 027*, 011* (*status: POTENTIAL/NOT TESTED where noted) |
| Confirmed LOW issues | **11** | PAOS-008, 012, 014, 015, 018, 019, 021, 022, 024, 026, 028 |
| **Total registered issues** | **28** | §G |

### Overall verdict

| Dimension | Verdict |
|---|---|
| Database / registry design | **Sound** (constraints, uniqueness, foreign keys verified) |
| Workflow wiring | **Sound** (approval commits first; PAOS never blocks approval) |
| Authorization / storage security | **Sound** for PAOS-specific code |
| PDF generation | **Broken** (three independent fatal defects) |
| End-to-end feature | **NOT WORKING** – zero PAOS versions exist in this installation |
| Fresh deployment | **Broken** (canonical schema has no PAOS tables) |
| Documentation accuracy | **Unreliable** (claims 22 PASS / 0 FAIL) |

**No fix has been applied.** Authorisation is required before implementing any item in §L.

---

*End of report.*
