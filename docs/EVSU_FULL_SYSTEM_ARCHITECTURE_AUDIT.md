---
title: "EVSU Smart Petitioned Subject Management System — Full System Architecture Audit"
date: 2026-12-01
audit_type: "Read-only architecture, data, and security audit"
project: "EVSU Smart Petitioned Subject Management System (Ormoc Campus)"
repository: "/opt/lampp/htdocs/SMART-PETITION-BACKUP"
branch: "backup-before-format-20261128"
head_commit: "2f54e45 — Backup latest system before Windows format (2026-11-28 17:22:42 +0800)"
php_version: "8.3.37"
database: "MariaDB 10.11.19 — evsu_petition_system"
schema_version_recorded: 24
migrations_025_026_applied: false
production_records_modified: false
source_files_modified: false
---

# EVSU Smart Petitioned Subject Management System — Full System Architecture Audit

> **Audit status: PARTIAL — architecture is coherent and functional in its core paths, but the system is NOT deployment-ready.** Two approved-but-unapplied migrations (025, 026) are hard prerequisites for the financial/PAOS approval revision path, and the academic/curriculum foundation is filled with unresolved/unverified records. Details and blockers are in §10 and §11.

---

## 1. Executive summary

The system is a monolithic PHP 8.3 server-rendered web application (no framework, no SPA) backed by MariaDB. It manages student petitions for subjects that are not regularly offered, drives them through a five-stage institutional approval workflow, calculates/publishes instructor compensation assessments, records student payments, and emits **PAOS** (Petition and Agreement to Offer a Course or Subject, EVSU-ACA-F-012) documents as immutable, checksum-verified PDF revisions.

**What is healthy**

- Clean, consistent vanilla-PHP architecture: a small `app/` core library, one directory per role, shared bootstrap, PDO prepared statements throughout.
- Authentication, authorization (`require_role`), CSRF (enforced globally on every POST in `app/bootstrap.php`), session hardening, password hashing, and rate limiting are all present and consistently used.
- Core petition → approval → accounting → payment → PAOS flow is implemented and covered by executable tests; the PAOS financial formula and six-revision lifecycle pass their unit/integration tests.
- Protected document delivery: PAOS PDFs are streamed from outside the web root with SHA-256 integrity verification and audited access.
- The most recent repository docs (`PAOS_FINAL_REGRESSION_AND_DEPLOYMENT_READINESS.md`, `PAOS_FINAL_PREDEPLOYMENT_REPORT.md`) agree with independently verified runtime state: **NOT READY**.

**What blocks deployment (summary)**

1. **Migrations 025 and 026 are not applied.** `group_assessments` lacks the formula columns and `paos_document_versions` lacks `approval_stage`/`assessment_preview_id`. `assessment_computation_schema_ready()` therefore returns `false`, so `save_group_assessment()` / `publish_group_assessment()` reject all new formula assessments, and the Accounting approval-revision PAOS path cannot run.
2. **Schema ledger drift.** `schema_versions` records 1–17, 19–24 (missing 18, 25, 26). Migration 18's DDL (`students.is_deleted`) is present even though the ledger entry is missing.
3. **Academic foundation is incomplete.** All 52 curriculum subjects are `UNVERIFIED`; 24 are `REVIEW_REQUIRED`, 28 `EXTRACTED`; `subject_prerequisites` has 0 rows; the single student academic profile is `UNVERIFIED` with no curriculum assigned. Student eligibility cannot be authoritatively resolved.
4. **PAOS historical gap.** The only fully approved group (group 13) has **no** PAOS registry record; the only PAOS document belongs to a still-`under_review` group (group 21) and is at v1/stage 1, `in_progress`.
5. **Legacy financial rows bypass the confirmed formula** (two `teaching_hours`-based issued assessments), and **full payment gates approval stages 2–5**.

These are documented in depth below and in the companion reports:
- `docs/EVSU_PROJECT_CONTEXT_FOR_CHATGPT.md`
- `docs/EVSU_PAOS_DEPENDENCY_AND_INTEGRATION_MAP.md`

---

## 2. Scope and method

| Item | Detail |
|---|---|
| Scope | Whole repository, runtime configuration (non-secret), live database schema and aggregate data, PAOS subsystem in depth |
| Method | Static source reading, targeted `grep`, PHP lint of all 166 files, execution of existing read-only/isolated tests, direct PDO read-only inspection scripts, DB identity and privilege checks |
| Strictly avoided | Source edits, DB writes/DDL/migrations, PAOS document mutations, prerequisite-engine changes, destructive git operations, printing of credentials/tokens |
| Live DB identity | `evsu_petition_system` on MariaDB 10.11.19, app user `evsu_app_*@127.0.0.1`; server not in read-only mode, but every inspection was a `SELECT`/`information_schema` read |
| Sensitive data | Reports contain only aggregate counts and system-generated identifiers. No student names, student numbers, emails, credentials, or uploaded file contents are reproduced |

**Verification executed**

- `php -l` across all non-vendor PHP files → **0 syntax failures**.
- `tests/test_paos_financial_computation.php` → **PASS** (lecture/lab totals, cent allocation, PAOS financial text, synthetic PDF).
- `test_paos_pdf.php` (CLI) → **PASS**, generated a 139,804-byte PDF.
- Read-only DB inspection scripts under `/tmp/opencode/` (`.env` loaded in-process, never printed).

> Note: the audit environment's database changed between earlier phases and this pass (earlier notes referenced a 1-row PAOS registry; this pass confirmed exactly 1 document / 1 version — consistent, and re-verified live below).

---

## 3. System purpose and actors

The system exists so a group of students can petition the university to open a subject that is not regularly offered, with a governed institutional approval chain, transparent financial assessment of the instructor, tracked payments, and a formal, auditable "Petition and Agreement to Offer a Course or Subject" document.

### 3.1 Roles

| Role | Directory | Purpose in the system | Workflow stage |
|---|---|---|---|
| Student | `student/` | Register, verify EVSU email via OTP, apply to join/submit petitions, upload proof, view/pay assessments, download PAOS-linked assessment | — |
| Faculty | `faculty/` | Instructor dashboard; not an approver | — |
| Department Head | `department_head/` | Assign eligible instructor; **Stage 1** approver; manage department instructors/students/subjects | 1 |
| Accounting | `accounting/` | Set instructor rates, save/publish assessments, record payments, **Stage 2** approver | 2 |
| Campus Director | `campusdirector/` | **Stage 3** approver | 3 |
| VPAA | `vicepresident/` | **Stage 4** approver (`vpaa`) | 4 |
| University President | `president/` | **Stage 5** final approver | 5 |
| Super Admin | `superadmin/` | Administration, user/curriculum/settings management, PAOS registry oversight and correction *requests*. **Explicitly NOT an approval actor.** | — |

**Super Admin is deliberately excluded from `process_group_approval()`** (server-side block), even though Super Admin can view every PAOS document and request corrections (audit-only, no document edit). Faculty are read-limited and cannot be PAOS/approval actors.

### 3.2 Canonical approval workflow

Defined once in `app/petitions.php`:

```php
const PETITION_WORKFLOW = [
    1 => 'department_head',
    2 => 'accounting',
    3 => 'campus_director',
    4 => 'vpaa',
    5 => 'university_president',
];
```

Stages are sequential and fail-closed: `approved_workflow_prefix()` requires every earlier stage to be `approved`; a role may act only on its own stage; Accounting's stage additionally requires the group to be fully paid.

---

## 4. Repository structure

```
SMART-PETITION-BACKUP/
├── index.php                 # public entry / landing router
├── workflow.php              # shared approval queue (role-driven)
├── paos_document.php         # protected PAOS PDF streaming endpoint
├── paos_documents.php        # PAOS registry UI + retry + Super Admin correction request
├── document.php              # protected petition-document download
├── logout.php                # POST-only session termination
├── .htaccess                 # denies dotfiles/sql/md/log/json/etc., blocks app/tools/tests/vendor/storage
├── app/                      # ~42 core PHP libraries (see §5)
├── assets/
│   ├── css/ js/ icons/ image/ templates/
│   └── database/
│       ├── migrations/       # 002–026 (SQL)
│       ├── schema/current_schema.sql
│       └── documentation/MIGRATION_HISTORY.md
├── student/ faculty/ department_head/ accounting/
├── campusdirector/ vicepresident/ president/ superadmin/ employee/
├── tests/                    # 37 executable tests + fixtures
├── tools/                    # maintenance/CLI helpers
├── docs/                     # 73 audit/phase reports
└── vendor/                   # TCPDF and dependencies (denied by .htaccess)
```

`app/` core libraries (grouped):

| Area | Files |
|---|---|
| Bootstrap/config | `bootstrap.php`, `config.php`, `database_schema.php`, `mail.php` |
| Auth & accounts | `auth.php`, `login_student.php`, `login_employee.php`, `student_auth.php`, `register_student.php`, `change_password.php`, `student_password_reset.php`, `verify_student.php` |
| Academic foundation | `academic_setup.php`, `academic_evidence.php`, `curriculum_management.php`, `curriculum_document_import_service.php`, `curriculum_document_parser.php`, `curriculum_docx_parser.php`, `curriculum_pdf_parser.php` |
| Petitions | `petitions.php`, `apply_petition.php`, `petition_detail.php` |
| Accounting | `group_accounting.php`, `instructor_rates.php`, `accounting_table.php`, `accounting_assessment_view.php`, `accounting_instructor_rates_view.php` |
| PAOS | `paos.php`, `paos_pdf.php`, `paos_view.php` |
| Student data/settings | `student_data.php`, `student_records.php`, `student_settings.php`, `student_account_menu.php`, `student_account_view.php` |
| UI/reporting | `page.php`, `notifications.php`, `superadmin_reports.php`, `system_settings.php`, `department_instructors.php` |

---

## 5. Technology stack and runtime

| Layer | Choice |
|---|---|
| Language | PHP 8.3.37 (strict types in new modules) |
| Server | Apache (XAMPP) with `.htaccess` rules |
| Database | MariaDB 10.11.19, InnoDB, `utf8mb4_unicode_ci` |
| DB access | PDO, prepared statements, `ERRMODE_EXCEPTION`, `FETCH_ASSOC` |
| PDF | TCPDF (`vendor/`) — `paos_pdf.php` recreates EVSU-ACA-F-012 |
| Frontend | Server-rendered PHP + per-role CSS/JS; Font Awesome via CDN in some pages |
| Config | `.env` loaded by `app/config.php`; `env()` helper |
| Uploads | Stored **outside** web root via `UPLOAD_DIR` (e.g. `~/.local/share/evsu/uploads`) |

---

## 6. Request lifecycle and security architecture

### 6.1 Bootstrap path

1. Every entry point begins with `require app/bootstrap.php`.
2. `bootstrap.php` loads config, starts a hardened session (`use_only_cookies`, `httponly`, `samesite=Lax`, configurable `secure`), defines `db()`, `query()`, `e()`, `redirect()`, `flash()`, rate limiting, and **globally enforces CSRF on any POST** via `check_csrf()`.
3. `page.php` provides the authenticated shell (`$pageRole`, navigation, profile), calling `require_role()`.
4. Action endpoints (`*_action.php`, `process_payment.php`, etc.) call `require_role()` again before mutating data.

### 6.2 Security controls observed

| Control | Status | Evidence |
|---|---|---|
| SQL injection | **Strong** | All queries use `?` placeholders via `query()`; grep found no request-superglobal interpolation into SQL |
| CSRF | **Enforced globally** | `app/bootstrap.php:43` — `if POST → check_csrf()`; 45 templates render `csrf_field()` |
| XSS | **Mostly strong** | `e()` escaping used throughout; request-derived values are not echoed raw |
| AuthN | **Strong** | `password_hash`/`password_verify` + rehash; OTPs stored as HMAC+SHA-256 with 5-min expiry; rate limits on login/password reset |
| AuthZ | **Strong, explicit** | `require_role()` per page/action; role-scoped queries; Super Admin blocked from approvals |
| Session fixation | **Mitigated** | Login regenerates session state and rotates CSRF token |
| File access | **Strong** | Uploads outside web root; strict filename regex; PAOS streamed with `realpath` containment + SHA-256 |
| Security headers (PAOS) | **Present** | `Cache-Control: private, no-store`, `X-Content-Type-Options: nosniff`, `X-PAOS-SHA256` |
| Directory exposure | **Mitigated** | `.htaccess` denies dotfiles, sql/md/log/json/lock/zip/bak, and redirects `app|tools|tests|vendor|storage` to 404 |
| Logout | **POST-only** | `logout.php` returns 405 on GET |

### 6.3 Residual security observations (non-blocking)

- `SESSION_SECURE` is configured as `0` in the local `.env`; must be `1` behind HTTPS in production.
- Font Awesome is loaded from a CDN in several pages (availability/privacy dependency; optional to vendor locally).
- The generic password-migration fallback hash in `auth.php` is a bcrypt of a known string; it is only a timing/verify sentinel, but production accounts must never share it.

---

## 7. Database architecture

### 7.1 Domain table groups (43 tables)

| Group | Tables |
|---|---|
| Identity & access | `users`, `employees`, `students`, `student_otps`, `auth_rate_limits`, `role_migration_011_backup` |
| Organization | `departments`, `programs`, `semesters`, `subjects`, `subject_programs`, `subject_offerings` |
| Curriculum | `curriculums`, `curriculum_subjects`, `curriculum_subject_definitions`, `curriculum_subject_requirements`, `subject_prerequisites`, `curriculum_academic_notes`, `curriculum_applicable_cohorts`, `curriculum_document_imports` |
| Academic records | `student_academic_profiles`, `student_subject_records`, `student_term_enrollments`, `academic_proofs`, `academic_proof_records`, `academic_proof_verifications` |
| Petitions | `petitions`, `petition_groups`, `petition_group_members`, `petition_documents`, `petition_approvals`, `petition_administrative_actions` |
| Finance | `faculty_profiles`, `group_assessments`, `fee_assessments`, `payments` |
| PAOS | `paos_documents`, `paos_document_versions` |
| System | `notifications`, `audit_logs`, `system_settings`, `schema_versions` |

### 7.2 Schema ledger drift (verified)

`schema_versions` contains: **1, 2, 8, 10, 11, 12, 13, 15, 16, 17, 19, 20, 21, 22, 23, 24**.

- **Missing 18**: migration `018_student_soft_delete.sql` was not recorded, yet `students.is_deleted` **exists**. The DDL is effectively applied; only the ledger row is absent.
- **Missing 25 and 26**: both DDL sets are genuinely **absent** (verified by `information_schema`):
  - `paos_document_versions` has **0** of the columns `approval_stage`, `assessment_preview_id`.
  - `group_assessments` has **0** of the columns `curriculum_units`, `number_of_weeks`, `subject_type`, `subject_multiplier`, `unrounded_total`.
- The committed `assets/database/schema/current_schema.sql` **does** contain migrations 025/026 columns, so the snapshot file is ahead of the live database.

### 7.3 Consequence of the missing migrations

`assessment_computation_schema_ready()` (`app/group_accounting.php:45`) checks exactly those five `group_assessments` columns and returns **false** on the live DB. Therefore:

- `save_group_assessment()` throws `The financial computation schema migration is required…`
- `publish_group_assessment()` throws the same and never reaches its PAOS V2 trigger.
- The Accounting approval-revision path (`paos_refresh_accounting_approval()` → `paos_generate_stage(…, true)` with `approval_stage`/`assessment_preview_id`) cannot persist.

---

## 8. Core domain modules

### 8.1 Student onboarding and eligibility

- Registration (`student/student_register.php`, `app/register_student.php`, `app/student_auth.php`) enforces a 12+ character password with mixed classes and (by policy) an `@evsu.edu.ph` email.
- Email ownership is proven with a 6-digit OTP (`student_otps`, 5-minute expiry, HMAC+SHA-256, rate-limited).
- `app/academic_setup.php` resolves a student's petition profile; `app/curriculum_management.php` and `app/academic_evidence.php` evaluate subject identity, prerequisites, and verified academic records. Unverified data fails closed.
- `student/student_apply.php` + `app/apply_petition.php` + `save_petition()` enforce offering/term windows, duplicate protection, and document upload.

### 8.2 Petition grouping and approval

- `save_petition()` (in `app/petitions.php`) groups compatible petitions, creates `petition_groups`, links `petition_group_members`, stores documents, seeds `petition_approvals`.
- `process_group_approval()` enforces: actor role == stage role, exact sequence, prior-stage completeness, rejection requires reason, Accounting additionally requires `group_fully_paid()`, and **rejects Super Admin entirely**.
- Final stage flips group to `approved`; rejections/cancellations are recorded with reasons and audit entries.
- `workflow.php` renders the role-specific approval queue and PAOS notices.

### 8.3 Financial assessment

- `app/group_accounting.php` implements the confirmed formula (cents-based, deterministic):

  `total = hourly_rate × curriculum_units × number_of_weeks × subject_multiplier`, rounded to cents, with the multiplier `1.15` (LEC) / `1.20` (LAB). Mixed LEC/LAB or unknown classification is rejected pending Accounting clarification.
- `assessment_allocate_shares()` distributes cents with deterministic remainder handling.
- `publish_group_assessment()` writes immutable `fee_assessments` rows per student at publish time, then triggers PAOS stage 2.
- `record_assessment_payment()` records verified payments only, forbids overpayment and duplicate ORs, and **does not** create an approval (payment ≠ approval).

### 8.4 Curriculum and prerequisite foundation

- `app/curriculum_management.php` holds the prerequisite engine (verification states `UNVERIFIED` / `VERIFIED_NO_PREREQUISITES` / `VERIFIED_WITH_PREREQUISITES`), curriculum identity resolution, and eligibility evaluation.
- `app/curriculum_document_*` parse DOCX/PDF curriculum sources into `curriculum_subjects`, identities, and requirement rows with provenance.
- Live state is incomplete: see §9.

### 8.5 Notifications, audit, settings

- `app/notifications.php` + `notifications` table for user notices.
- `audit_logs` captures login/logout, approvals, assessments, payments, PAOS events, and administrative actions (~820 rows).
- `app/system_settings.php` stores policy toggles (e.g. `require_evsu_email`, default enabled).

---

## 9. Verified live data state (aggregates only)

| Fact | Verified value |
|---|---|
| Users | 16 total: 3 student, 2 department_head, 5 faculty, 1 superadmin, 2 accounting, 1 each campus_director/vpaa/university_president |
| Petition groups | 5: 2 `under_review`, 1 `approved`, 2 `cancelled` |
| Petitions | 7: 3 `under_review`, 2 `approved`, 2 `cancelled` |
| Approvals | 9 rows; **group 13** has all five stages `approved`; group 21 has stage 1 only |
| Group assessments | 2, both hourly/`issued`, legacy `teaching_hours` shape (54.00 and 36.00), totals PHP 39,960.00 and PHP 16,200.00 |
| Fee assessments | 3, all `issued` (PHP 39,960.00, PHP 8,100.00, PHP 8,100.00) |
| Payments | 3, all `paid` + verified (one per fee assessment) |
| Curriculum subjects | 52, **all `UNVERIFIED`**; document review: 24 `REVIEW_REQUIRED`, 28 `EXTRACTED` |
| Curriculum requirements | 52 rows, default `REVIEW_REQUIRED` |
| `subject_prerequisites` | 0 rows |
| Student academic profiles | 1, `UNVERIFIED`, `curriculum_id` NULL |
| Academic proofs | 0 |
| PAOS documents | **1**: group 21, `EVSU-PAOS-2026-000001`, v1, stage 1, `in_progress` |
| PAOS versions | **1**: v1/stage 1, approval_id 44, 139,803 bytes, SHA-256 stored |
| PAOS audit events | `paos_registered` ×1, `paos_version_generated` ×1, `paos_generation_failed` ×2, `paos_viewed` ×23 |
| Schema version | 24 recorded; 18/25/26 absent from ledger (18 DDL present; 25/26 DDL absent) |
| Audit log volume | 820 rows |

### 9.1 Historial PAOS gap

The only **fully approved** group (13) has **no** `paos_documents` row, even though its assessment/payment/approval history is complete. The only PAOS document (group 21) belongs to a group that is still `under_review` and stopped at stage 1. In practice this means the PAOS registry does not yet contain a fully approved document, and there is no backfill for the approved historical group.

---

## 10. Findings

### Critical

1. **Migrations 025/026 unapplied → financial + PAOS revision path dead on live DB.**
   `assessment_computation_schema_ready()` false; new assessments cannot be saved/published; Accounting approval revisions cannot persist. The code that depends on these migrations is already merged and expects them.

### High

2. **Schema ledger drift (missing 18/25/26).** Operational tracking understates/overstates applied state; risky for future migrations.
3. **Academic/curriculum foundation unresolved.** 52/52 `UNVERIFIED`, 0 prerequisite edges, 1 unverified student profile. Eligibility and subject-identity resolution fail closed — correct behavior, but the institution cannot yet onboard real petitions.
4. **PAOS historical gap for group 13.** A fully approved group has no PAOS record; there is no reconciliation/backfill procedure documented.
5. **Legacy assessments bypass the confirmed formula.** The 2 issued rows use `teaching_hours`; the application now only accepts formula assessments, so these are read-only artifacts. Any new assessment on those groups is blocked until migration + re-save.

### Medium

6. **Full payment gates stages 2–5.** `paos_can_view()` and approval eligibility require `group_fully_paid()`; operationally this couples academic approval to payment collection and can strand groups.
7. **Super Admin correction is audit-only.** The "correction request" records intent but does not (and must not silently) alter a PAOS document; there is no documented downstream resolution workflow/UI for the request.
8. **CDN dependency** (Font Awesome) in several views.
9. **`.env` local `SESSION_SECURE=0`**; fine locally, must be `1` in production.

### Low / informational

10. `role_migration_011_backup` table persists (empty/backup artifact).
11. `index.php` and legacy route shims (`petition.php`) remain as redirects — harmless but should be documented.
12. Documentation is voluminous (73 files) and occasionally overlaps; newest docs are accurate, older phase reports describe intermediate states.

---

## 11. Deployment readiness

**Verdict: NOT READY.**

| Gate | Status |
|---|---|
| PHP syntax (166 files) | PASS |
| Core unit tests (financial + PDF) | PASS |
| Migrations 025/026 applied to live DB | **FAIL (not applied)** |
| Schema ledger consistent | **FAIL (18/25/26 drift)** |
| Curriculum/prerequisite data verified | **FAIL (all unverified)** |
| PAOS registry complete for approved groups | **FAIL (group 13 missing)** |
| Browser/HTTP authenticated PAOS delivery verification | NOT PERFORMED this pass (no authorized session) |
| Secret handling / uploads outside web root | PASS |
| CSRF / authz / SQLi posture | PASS |

**Minimum path to ready**

1. Take a verified backup, then apply migration **025** followed by **026** in order; confirm the ledger records 25/26 and `assessment_computation_schema_ready()` becomes true.
2. Reconcile the ledger for migration 18 (insert the missing row) to match actual DDL.
3. Review/verify curriculum subjects and prerequisites, then assign/verify the student academic profile(s).
4. Decide and document the policy for legacy `teaching_hours` assessments and for the missing group-13 PAOS record (backfill vs. explicit exception).
5. Run an authenticated browser acceptance test for PAOS V1–V6 and protected PDF delivery.
6. Set `SESSION_SECURE=1` and serve over HTTPS.

---

## 12. Verification log (this pass)

| Check | Result |
|---|---|
| DB identity | `evsu_petition_system`, MariaDB 10.11.19, `evsu_app_*@127.0.0.1` |
| `php -l` all non-vendor PHP | 0 failures |
| `tests/test_paos_financial_computation.php` | PASS |
| `test_paos_pdf.php` (CLI) | PASS (139,804 bytes) |
| PAOS row/version/file | 1 doc, 1 version, 139,803 bytes, checksum verifier passes |
| 025 columns on `paos_document_versions` | 0 present |
| 026 columns on `group_assessments` | 0 present |
| `students.is_deleted` (migration 18 DDL) | present |
| `schema_versions` | 1–17,19–24 (14 rows) |
| Source/docs modifications by this audit | none |

---

## 13. Companion documents

- **`docs/EVSU_PROJECT_CONTEXT_FOR_CHATGPT.md`** — condensed context pack for re-establishing project state with another assistant.
- **`docs/EVSU_PAOS_DEPENDENCY_AND_INTEGRATION_MAP.md`** — PAOS-only deep dive: data model, lifecycle, dependency graph, access matrix, triggers, failure modes.
