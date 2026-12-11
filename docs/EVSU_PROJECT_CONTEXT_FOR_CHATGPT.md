---
title: "EVSU Smart Petition System — Project Context Pack for ChatGPT"
date: 2026-12-01
purpose: "Self-contained briefing to re-establish accurate project context with another AI assistant"
project: "EVSU Smart Petitioned Subject Management System (Ormoc Campus)"
repository: "/opt/lampp/htdocs/SMART-PETITION-BACKUP"
audit_status: "Partial — core flows functional, NOT deployment-ready"
schema_version_recorded: 24
---

# EVSU Smart Petition System — Project Context Pack for ChatGPT

> Paste this file as context when resuming work with another assistant. It is written to be **factually current** and to correct common assumptions that are wrong for this repository. It contains no credentials and no personal student records.

---

## 1. What the project is

A PHP 8.3 / MariaDB web system for **Eastern Visayas State University — Ormoc Campus** that lets students petition for subjects not regularly offered, routes the petition through a five-stage approval chain, computes and publishes instructor compensation, records payments, and generates **PAOS** documents — the "Petition and Agreement to Offer a Course or Subject" (EVSU-ACA-F-012) — as immutable, checksum-verified PDF revisions.

- No framework. Vanilla PHP, server-rendered views, PDO + prepared statements.
- Repository root: `/opt/lampp/htdocs/SMART-PETITION-BACKUP`.
- Branch: `backup-before-format-20261128`; HEAD `2f54e45` ("Backup latest system before Windows format").
- Working tree is **heavily dirty** (many modified + untracked files). Treat untracked/modified files as potentially the user's active work; do not delete or overwrite blindly.

---

## 2. Hard facts (verified 2026-12-01)

| Fact | Value |
|---|---|
| PHP | 8.3.37 |
| Database | MariaDB 10.11.19, `evsu_petition_system` |
| DB user | `evsu_app_*@127.0.0.1` (app-specific) |
| Recorded schema version | **24** |
| Migrations 025 / 026 | **NOT applied** (DDL absent) |
| Migration 018 | DDL present (`students.is_deleted`), **ledger row missing** |
| `schema_versions` rows | 1,2,8,10,11,12,13,15,16,17,19,20,21,22,23,24 |
| PHP lint (166 files) | 0 failures |
| PAOS financial unit test | PASS |
| PAOS PDF generation | PASS (139,804 bytes test output) |
| PAOS documents | 1 (group 21, `EVSU-PAOS-2026-000001`, v1/stage 1, `in_progress`) |
| Fully approved groups | 1 (group 13) — **has no PAOS record** |
| Users | 16 (3 student, 5 faculty, 2 dept head, 2 accounting, 1 each superadmin/campus director/VPAA/president) |
| Curriculum subjects | 52 — **all `UNVERIFIED`** |
| `subject_prerequisites` | 0 rows |
| Student academic profiles | 1, `UNVERIFIED`, no curriculum |
| Deployment readiness | **NOT READY** |

**Do not trust** older docs that claim migrations 025/026 are applied, that PAOS is fully live, or that the curriculum is verified. The newest reports (`PAOS_FINAL_REGRESSION_AND_DEPLOYMENT_READINESS.md`, `PAOS_FINAL_PREDEPLOYMENT_REPORT.md`) are accurate: schema 24, migrations unapplied, NOT READY.

---

## 3. Roles and the one workflow that matters

```php
// app/petitions.php
const PETITION_WORKFLOW = [
    1 => 'department_head',
    2 => 'accounting',
    3 => 'campus_director',
    4 => 'vpaa',
    5 => 'university_president',
];
```

- Stages are **sequential and fail-closed**. A role acts only on its own stage; earlier stages must all be `approved`.
- **Accounting (stage 2) additionally requires `group_fully_paid()`** before it can approve.
- **Faculty are not approvers.** They only have a dashboard.
- **Super Admin is NOT an approver.** `process_group_approval()` explicitly rejects the `superadmin` role. Super Admin can administer users/curriculum/settings, view all PAOS documents, and *request* PAOS corrections (audit-only; does not edit the document).
- Document a feature for Faculty and for Super Admin **separately** — never imply they participate in approvals.

---

## 4. Directory map (what lives where)

```
app/                 core libraries (auth, petitions, accounting, PAOS, curriculum, etc.)
student/             student portal (apply, my petitions, payment, settings, OTP)
faculty/             faculty dashboard (read-only; not an approver)
department_head/     stage-1 approver + instructor/subject/student management
accounting/          stage-2 approver + rates, assessments, payments
campusdirector/      stage-3 approver
vicepresident/       stage-4 approver (role name: vpaa)
president/           stage-5 final approver
superadmin/          administration (NOT approvals)
employee/            employee login + shared employee endpoints (academic evidence file)
assets/database/     migrations 002–026, current_schema.sql, MIGRATION_HISTORY.md
tests/               37 executable tests + fixtures
docs/                73 phase/audit reports
vendor/              TCPDF etc. (denied by .htaccess)
```

Key entry files: `index.php`, `workflow.php` (approval queue), `paos_documents.php` (registry), `paos_document.php` (PDF streaming), `document.php` (petition document download), `logout.php`.

---

## 5. Security invariants (do not regress)

- **CSRF is global**: `app/bootstrap.php` calls `check_csrf()` on *every* POST. Any new POST form must render `csrf_field()`.
- **All SQL uses `?` placeholders** via the `query()` helper. Never interpolate request data.
- **All output uses `e()`** for escaping.
- **Uploads live outside the web root** (`UPLOAD_DIR`); filenames must match `^[a-f0-9]{48}\.(pdf|png|jpg)$` (PAOS PDFs use `^[a-f0-9]{48}\.pdf$`).
- **PAOS PDFs are streamed** through `paos_document.php` with `realpath` containment, SHA-256 verification (`hash_equals`), and `Cache-Control: no-store` + `nosniff`.
- **`require_role()`** must guard every page and every mutating action.
- **Logout is POST-only.**
- `.htaccess` blocks dotfiles, sql/md/log/json/lock/zip/bak/old/dump, and redirects `app|tools|tests|vendor|storage|tmp` to 404.
- Local `.env` has `SESSION_SECURE=0`; production must be `1` behind HTTPS.

---

## 6. The financial formula (locked policy)

In `app/group_accounting.php`:

```
total = hourly_rate × curriculum_units × number_of_weeks × subject_multiplier
```

- Multiplier: **LEC = 1.15**, **LAB = 1.20**.
- Mixed lecture+laboratory or unknown classification → **rejected** pending Accounting clarification.
- Computed in integer cents; student shares allocated deterministically; totals rounded to cents.
- Requires migration **026** columns on `group_assessments`. On the live DB these are missing, so `assessment_computation_schema_ready()` is `false` and assessment save/publish are **blocked**.
- Legacy `teaching_hours`-based rows still exist and are read-only under the new rule.

---

## 7. PAOS in one page

- Registry tables: `paos_documents` (one per group, stable control number `EVSU-PAOS-YYYY-NNNNNN`) and `paos_document_versions` (immutable version per workflow stage, stores `data_snapshot`, `file_key`, `mime_type`, `file_size`, `sha256`).
- Lifecycle: **V1** after Department Head approval, **V2** after Accounting publishes the assessment, **V3** after Accounting approval (needs migration 025), **V4** Campus Director, **V5** VPAA, **V6** President (finalizes the document).
- Trigger points: `process_group_approval()` → `paos_after_decision()`; `publish_group_assessment()` → `paos_after_stage(…,2)`; registration happens lazily inside `paos_generate_stage()`.
- Access: `paos_can_view()` — students/faculty denied; Super Admin sees all; Accounting sees after `current_version>0`; Department Head scoped to own department; stages 3–5 need their approval row or a complete approved prefix **and full payment**.
- Streaming: `paos_document.php` validates role, `paos_can_view`, version, filename regex, containment, and SHA-256 before `readfile()`.
- Corrections: `paos_documents.php` lets Super Admin record a correction *request* in the audit log; it does not edit the PDF.

> Deep detail: see `docs/EVSU_PAOS_DEPENDENCY_AND_INTEGRATION_MAP.md`.

---

## 8. Known blockers and their exact causes

| Blocker | Cause | Where |
|---|---|---|
| New assessments can't be saved/published | Migration 026 columns absent → `assessment_computation_schema_ready()` false | `app/group_accounting.php:45,186,207` |
| Accounting approval PAOS revision cannot persist | Migration 025 columns absent (`approval_stage`, `assessment_preview_id`) | `app/paos.php`, `assets/database/migrations/025_*` |
| Schema ledger unreliable | 18/25/26 missing from `schema_versions` | `schema_versions` table |
| Student eligibility unresolved | All curriculum subjects `UNVERIFIED`, 0 prerequisites, unverified student profile | `curriculum_subjects`, `subject_prerequisites`, `student_academic_profiles` |
| Approved group has no PAOS | Historical gap for group 13 | `paos_documents` |
| Approval coupled to payment | `group_fully_paid()` gate on stages 2–5 | `app/petitions.php`, `app/paos.php` |

---

## 9. Safe working rules for the next assistant

1. **Read-only by default.** Do not modify source, DB, migrations, or PAOS documents unless explicitly asked.
2. **Never print or commit secrets** — `.env`, DB passwords, tokens. Load `.env` in-process if you need DB access (see `/tmp/opencode/*.php` pattern in the audit).
3. **Use aggregate data only** in written output; never expose student names/numbers, uploads, or personal records.
4. **Prefer current source + live DB facts** over documents in `docs/`. Many are historical snapshots.
5. **Do not apply migrations 025/026 casually** — they are approved but deliberately unapplied; applying them is a material, user-authorized action.
6. **Respect dirty git state.** Never run destructive git commands; never overwrite uncommitted work.
7. **When changing PAOS/accounting**, run `tests/test_paos_financial_computation.php` and `test_paos_pdf.php` at minimum, and `php -l` the touched files.

---

## 10. Handy commands (read-only / safe)

```bash
# Syntax check everything
find . -name '*.php' -not -path './vendor/*' -not -path './.git/*' -exec php -l {} \;

# PAOS unit checks
php tests/test_paos_financial_computation.php
php test_paos_pdf.php

# Read-only DB inspection pattern
php /tmp/opencode/db_audit.php      # identity, tables, ledger, counts
php /tmp/opencode/db_final2.php     # assessments, payments, approvals, curriculum

# Git state
git status --porcelain
git log -1 --stat
```

---

## 11. Glossary

| Term | Meaning |
|---|---|
| Petition group | A set of compatible student petitions aggregated so one subject offering can be assessed/approved |
| PAOS | Petition and Agreement to Offer a Course or Subject; the official form + generated PDF |
| Control number | Stable `EVSU-PAOS-YYYY-NNNNNN` identifier per group |
| Revision / version | Immutable PAOS snapshot per workflow stage (V1–V6) |
| Assessment | Instructor compensation record (`group_assessments`) derived from the locked formula |
| Fee assessment | Per-student obligation (`fee_assessments`) created at publish time |
| Prefix approval | Requirement that all earlier workflow stages are approved before a later stage acts |
| Fail closed | Unverified/incomplete data blocks the action rather than guessing |

---

## 12. Current one-line status

**Core application is structurally sound and secure, but deployment is blocked by unapplied migrations 025/026, schema-ledger drift, and an unverified curriculum/academic foundation; PAOS works for its isolated v1 document but has no fully approved historical counterpart.**
