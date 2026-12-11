---
title: "PAOS Dependency and Integration Map"
date: 2026-12-01
subsystem: "PAOS — Petition and Agreement to Offer a Course or Subject (EVSU-ACA-F-012)"
project: "EVSU Smart Petitioned Subject Management System (Ormoc Campus)"
repository: "/opt/lampp/htdocs/SMART-PETITION-BACKUP"
audit_type: "Read-only dependency/integration audit"
schema_version_recorded: 24
migrations_025_026_applied: false
production_records_modified: false
---

# PAOS Dependency and Integration Map

> PAOS is the system's formal end-artifact: a checksum-verified PDF "Petition and Agreement to Offer a Course or Subject" (form **EVSU-ACA-F-012**, revision 0) generated as immutable revisions as the petition moves through institutional approval. This document maps every dependency, trigger, access rule, and failure mode. It reflects **verified live state masked for personal data**.

---

## 1. Purpose and form

- Reproduces the approved paper form EVSU-ACA-F-012 via TCPDF (`app/paos_pdf.php`).
- Contains: university header, control/revision fields, subject/term/schedule, petitioner list, financial terms, and signature blocks for Instructor, Department Head, Accounting, Campus Director, VPAA, and University President.
- Disclaimer printed in footer: names identify recorded actors; the document contains **no digital signatures**.
- The PAOS document is the authoritative institutional record that a subject was petitioned and approved.

---

## 2. Data model

### 2.1 `paos_documents` (registry — one row per petition group)

| Column | Type | Notes |
|---|---|---|
| `paos_id` | BIGINT UNSIGNED PK | |
| `group_id` | INT | **UNIQUE** (`uq_paos_group`) → one PAOS per group |
| `control_no` | VARCHAR(40) | **UNIQUE** (`uq_paos_control`), format `EVSU-PAOS-YYYY-NNNNNN` |
| `form_id` | VARCHAR(30) | default `EVSU-ACA-F-012` |
| `form_revision` | VARCHAR(10) | default `0` |
| `current_version` | INT | latest generated version (0 = none) |
| `current_stage` | TINYINT | 0–5 |
| `pending_stage` | TINYINT NULL | set when generation failed |
| `status` | ENUM | `in_progress`, `finalized`, `rejected`, `cancelled`, `generation_failed` |
| `last_error` | VARCHAR(255) NULL | operator-safe message |
| `closed_at`, `closed_by_user_id`, `closure_reason` | | rejection/cancellation audit |
| `created_at`, `updated_at`, `finalized_at` | DATETIME | |

Constraints: FK to `petition_groups`; `chk_paos_version` bounds version/stage.

### 2.2 `paos_document_versions` (append-only revisions)

| Column | Type | Notes |
|---|---|---|
| `paos_version_id` | BIGINT UNSIGNED PK | |
| `paos_id` | BIGINT UNSIGNED | FK → `paos_documents` |
| `version_no` | INT | **UNIQUE** (`paos_id, version_no`) |
| `workflow_stage` | TINYINT | 1–5 (see lifecycle) |
| `approval_id` | INT NULL | FK → `petition_approvals`; set for stages ≠ 2 |
| `group_assessment_id` | INT NULL | FK → `group_assessments`; set for stage 2 |
| `actor_user_id` | INT | FK → `users` |
| `actor_name` | VARCHAR(255) | denormalized actor label |
| `approved_at` | DATETIME | source approval/publication time |
| `data_snapshot` | LONGTEXT | JSON (`chk_paos_snapshot` = `JSON_VALID`) |
| `file_key` | VARCHAR(80) | `^[a-f0-9]{48}\.pdf$`; **UNIQUE** |
| `mime_type` | VARCHAR(80) | `application/pdf` |
| `file_size` | BIGINT UNSIGNED | |
| `sha256` | CHAR(64) | integrity anchor |
| `generated_at` | DATETIME | |

Baseline uniqueness (017): `uq_paos_stage` (paos_id, workflow_stage), `uq_paos_approval` (approval_id), `uq_paos_assessment` (group_assessment_id).

**Migration 025 changes** (NOT applied live): drops `uq_paos_stage`/`uq_paos_assessment`/`chk_paos_source`; adds generated columns `approval_stage`, `assessment_preview_id` with new unique keys, permitting an Accounting **approval revision** to reference the same assessment as its preview. Live DB currently has none of these columns → the Accounting approval revision path cannot persist.

---

## 3. Function map (`app/paos.php`)

| Function | Responsibility | Key dependencies |
|---|---|---|
| `paos_available()` | Both registry tables exist | `information_schema` |
| `paos_storage_directory()` | Resolve/ensure upload dir | `UPLOAD_DIR` |
| `paos_document($groupId)` | Fetch registry row | `paos_documents` |
| `paos_document_detail($groupId)` | Row + first-generated time | joins versions |
| `paos_document_by_control($c)` | Validate + fetch by control | regex `^EVSU-PAOS-\d{4}-\d{6}$` |
| `paos_versions($paosId)` / `paos_version(...)` | Revision history | `paos_document_versions` |
| `paos_stage_label($s)` / `paos_status_label/class` | UI labels | — |
| `paos_source($groupId,$step)` | Authoritative source record per stage | step 2 → `group_assessments` + `petition_approvals`; else approval row for role |
| `paos_initial_snapshot()` | Base JSON snapshot (subject/term/instructor/petitioners) | `academic_identity_sql()` |
| `paos_financial_snapshot()` | Financial JSON + human text from assessment | `assessment_*` helpers |
| `paos_snapshot_for_stage()` | Merge prior snapshot + stage source | stage 2 injects finance |
| `paos_create_registry()` | Insert doc, assign control, audit | transaction |
| `paos_generate_stage($g,$step,$revision=false)` | Render PDF, store version, update doc | `paos_render_pdf`, storage, SHA-256 |
| `paos_after_stage($g,$step)` | Auto-catch-up generation loop | calls `paos_generate_stage` |
| `paos_mark_closed()` | Rejected/cancelled closure | `paos_documents` |
| `paos_after_decision()` | Route approval decisions | stage 2 → refresh accounting; else after_stage |
| `paos_refresh_accounting_approval()` | Generate/refresh stage-2 revision | `paos_generate_stage(…,true)` |
| `paos_retry()` | Retry a `generation_failed` stage | validates pending stage |
| `paos_can_view()` | Role/department/stage access | `workflow_step_for_role`, `group_fully_paid` |
| `paos_can_manage()` / `paos_can_retry()` | Management gate | |
| `paos_registry()` | Paginated registry (role-scoped) | joins groups/subjects |
| `paos_verify_control()` | Public verification result | `paos_documents` |
| `paos_version_file()` | Resolve + integrity-check file | regex, `realpath` containment, `hash_equals` |

---

## 4. Lifecycle (V1–V6)

| Version | Stage | Trigger | Source record | Extra requirement |
|---|---|---|---|---|
| **V1** | 1 — Department Head | `process_group_approval` → `paos_after_decision` | `petition_approvals` (dept head, seq 1) | instructor assigned |
| **V2** | 2 — Accounting (publication) | `publish_group_assessment()` → `paos_after_stage(…,2)` | `group_assessments` (issued) | formula schema (026) |
| **V3** | 2 — Accounting (approval revision) | `process_group_approval` stage 2 → `paos_refresh_accounting_approval` | assessment + accounting approval | **migration 025** |
| **V4** | 3 — Campus Director | `paos_after_decision` | approval seq 3 | approved prefix + full payment |
| **V5** | 4 — VPAA | `paos_after_decision` | approval seq 4 | approved prefix + full payment |
| **V6** | 5 — University President | `paos_after_decision` | approval seq 5 | approved prefix + full payment; sets `status='finalized'`, `finalized_at` |

Rules:

- Control number is created once (`EVSU-PAOS-{year}-{6-digit paos_id}`) and **never changes** across revisions.
- One `workflow_stage` normally yields one version; stage 2 may yield two (preview V2 + approval V3) once 025 is applied.
- `paos_after_stage()` can generate intermediate versions if a stage was recorded without generation (catch-up), skipping none.
- Rejection/cancellation marks the document closed; it is not deleted.
- `paos_generate_stage()` is transactional for registry updates; PDF rendering is inside the same logical flow. On failure it sets `generation_failed` + `pending_stage` and audits `paos_generation_failed`.

---

## 5. Call graph / integration points

```
Student apply ─► save_petition (petitions.php)
        │  creates petition_groups / members / approvals / documents
        ▼
Department Head ─► workflow.php ─► process_group_approval('department_head', 1)
        │  └─► paos_after_decision(step=1) ─► paos_after_stage(1)
        │        └─► paos_generate_stage(1) ─► paos_create_registry + paos_render_pdf
        ▼
Accounting ─► accounting/accounting_assessments.php
        │  ├─ save_group_assessment  (needs 026 columns)
        │  └─ publish_group_assessment
        │        └─► paos_after_stage(2) ─► paos_generate_stage(2)  [V2 finance]
        │  └─ workflow.php / process_group_approval('accounting', 2)
        │        └─► paos_refresh_accounting_approval ─► paos_generate_stage(2, true) [V3, needs 025]
        ▼
Payments ─► record_assessment_payment (payment ≠ approval)
        ▼
Campus Director (3) ─► VPAA (4) ─► President (5)
        │  each via process_group_approval ─► paos_after_decision ─► paos_generate_stage
        ▼
paos_documents.status = finalized
```

**Entry endpoints**

| Endpoint | Role guard | Purpose |
|---|---|---|
| `workflow.php` | workflow role only (`workflow_step_for_role`) | Approval queue + PAOS notice |
| `paos_documents.php` | `['department_head','accounting','superadmin']` | Registry UI, retry, correction request |
| `paos_document.php` | explicit role list + `paos_can_view` | Protected PDF streaming |
| `student/download_assessment.php` | student (own assessments) | Assessment text (not PAOS PDF) |

**Cross-module dependencies**

| PAOS needs | From | Failure impact |
|---|---|---|
| Group/term/subject identity | `academic_identity_sql` (`app/academic_setup.php`) | snapshot identity blank/wrong |
| Petitioners | `petition_group_members` + eligible filter | incomplete petitioner list |
| Instructor | `assigned_faculty_id` + `faculty_profiles` | V1 blocked/incomplete |
| Financial formula | `group_accounting.php` + migration 026 | V2 blocked |
| Approval rows | `petition_approvals` | signatory/source missing |
| Full payment | `group_fully_paid()` | stages 3–5 access/approval blocked |
| Storage | `UPLOAD_DIR` | generation fails |
| Migration 025 | `paos_document_versions` | V3 (accounting revision) blocked |

---

## 6. Access control matrix

`paos_can_view($user,$groupId)`:

| Role | Can view PAOS? | Condition |
|---|---|---|
| Student | ❌ | always denied |
| Faculty | ❌ | always denied |
| Super Admin | ✅ | all groups |
| Accounting | ✅ | only after `current_version > 0` |
| Department Head | ✅ | own department only |
| Campus Director | ✅ | has seq-3 approval **or** complete approved prefix (1–2) **and** `group_fully_paid` |
| VPAA | ✅ | has seq-4 approval **or** prefix (1–3) **and** full payment |
| University President | ✅ | has seq-5 approval **or** prefix (1–4) **and** full payment |

`paos_can_manage()`: `department_head`, `accounting`, `superadmin`.
`paos_can_retry()`: manage role **and** `paos_can_view`.

Registry (`paos_registry`): Department Head scoped to own department; Accounting/Super Admin global; all others rejected.

Streaming (`paos_document.php`): role whitelist → `paos_available` (503 if absent) → document exists + `paos_can_view` (404 otherwise) → version validation → `paos_version_file()` (regex + containment + SHA-256) → `readfile`.

**Super Admin is non-approver:** `process_group_approval()` rejects the role; Super Admin's PAOS powers are viewing and *requesting* corrections (recorded in audit as `superadmin_paos_correction_requested`), not editing documents.

---

## 7. Financial snapshot (V2/V3 content)

- Source: the issued `group_assessments` row.
- Formula string: `{LEC|LAB}. PHP {rate} × {units} units × {weeks} weeks × {multiplier} / {students}`; fixed basis prints `Fixed instructor compensation PHP {rate}`.
- Allocation line enumerates per-student cent shares.
- Legacy `teaching_hours` rows render an hours-based sentence; the new formula path requires the 026 columns.
- Verified unit expectations (`tests/test_paos_financial_computation.php`): LEC `200.44 × 3 × 6 × 1.15 / 8 = 4,149.10800 → 4,149.11` (7 × 518.64 + 1 × 518.63); LAB uses `1.20`.

---

## 8. PDF rendering (`app/paos_pdf.php`)

- TCPDF, header/footer disabled; custom `paos_pdf_header/footer`.
- Signature blocks: Instructor, Department Head ("Verified"), Accounting ("Commutation Certified by"), Campus Director ("RECOMMENDING APPROVAL"), VPAA, University President ("APPROVED").
- Footer: copy-furnished list, tagline, electronic-actor disclaimer, control number + page X of Y.
- Output: raw PDF bytes `{file_key}.pdf` written under `paos_storage_directory()`; SHA-256 stored; size recorded.
- Test output: 139,804 bytes (synthetic), passes.
- Live document: 139,803 bytes, SHA-256 matches stored value (verified).

---

## 9. Storage and integrity

- Files written to `UPLOAD_DIR` (outside web root).
- `file_key` is 48 hex chars + `.pdf`; server-generated.
- `paos_version_file()`:
  1. regex-validate `file_key`;
  2. `realpath()` containment under storage dir;
  3. `is_file`;
  4. `hash_equals(stored_sha256, hash_file('sha256', real))`.
- Any failure → `RuntimeException`; endpoint returns 409 with operator-safe message.
- Response headers: `Content-Type: application/pdf`, `Content-Disposition: inline|attachment`, `Content-Length`, `Cache-Control: private, no-store, max-age=0`, `X-Content-Type-Options: nosniff`, `X-PAOS-Status`, `X-PAOS-SHA256`.
- `audit('paos_viewed', user, group, 'version N (mode)')` on every delivery.

---

## 10. Failure modes and recovery

| Failure | Detection | Behavior | Recovery |
|---|---|---|---|
| Registry tables absent | `paos_available()` false | PAOS UI shows unavailable; registry endpoint 503 | Apply migration 017 |
| PDF render/write error | exception in `paos_generate_stage` | `status=generation_failed`, `pending_stage` set, audited | `paos_retry()` (manage+view), or explicit version view |
| Stored file missing/tampered | `paos_version_file` throws | 409, audit log, no bytes served | Restore from backup; do not bypass |
| Duplicate stage generation | existing version check (non-revision) | returns current doc (idempotent) | — |
| Duplicate accounting revision | `approval_id` already linked | returns current doc | — |
| 026 columns absent | `assessment_computation_schema_ready()` false | assessment save/publish throw DomainException | Apply 026 |
| 025 columns absent | missing generated columns/keys | accounting revision insert fails | Apply 025 |
| Approval without payment | `group_fully_paid()` false | stage 2–5 approval/view blocked | Record/verify payments |
| Rejection | `paos_after_decision` | `paos_mark_closed('rejected')` | Document stays, closed |
| Cancellation | administrative action | `paos_mark_closed('cancelled')` | Document stays, closed |

---

## 11. Verified live state (this audit)

| Item | Value |
|---|---|
| Registry documents | 1 |
| Document | `paos_id=1`, group 21, control `EVSU-PAOS-2026-000001` |
| Current version/stage | 1 / 1 |
| Status | `in_progress` |
| Created | 2026-11-26 18:24:05 |
| Versions | 1 (v1, stage 1, approval_id 44) |
| File | 139,803 bytes, SHA-256 stored, integrity verifier passes |
| Generated | 2026-11-27 07:38:11 |
| Audit | `paos_registered` ×1, `paos_version_generated` ×1, `paos_generation_failed` ×2, `paos_viewed` ×23 |
| Fully approved group 13 | **no PAOS record** (historical gap) |
| 025 columns present | **no** (0 of `approval_stage`, `assessment_preview_id`) |
| 026 columns present | **no** (0 of the 5 formula columns) |

---

## 12. Gaps and risks

1. **V3 (Accounting approval revision) is architecturally designed but non-functional on live DB** until migration 025 is applied.
2. **V2 publication is blocked** until migration 026 is applied (no `curriculum_units`/`number_of_weeks`/`subject_type`/`subject_multiplier`/`unrounded_total`).
3. **No PAOS record for the only fully approved group (13).** No documented backfill; registry therefore does not demonstrate a finalized document.
4. **Historical legacy assessments** (`teaching_hours`) are not formula-reproducible; any re-generation on those groups is impossible without a decision.
5. **Full-payment coupling** means academic approvals (stages 3–5) can be blocked by unpaid balances; this is a policy coupling worth an explicit institutional decision.
6. **Super Admin correction is audit-only.** There is no downstream resolution UI/workflow; "correction" records intent but never changes the immutable document (by design) — the resolution path should be documented.
7. **Two `paos_generation_failed` events** exist in audit history with no surviving failed version rows (only v1 exists). This is consistent with transient failures followed by retry, but should be reconciled/documented.
8. **`paos_verify_control()` is the public verification surface**; ensure its result exposure (existence/status only) is acceptable for public deployment.

---

## 13. Recommended sequencing (when authorized)

1. Verified backup.
2. Apply **025** then **026**; confirm ledger 25/26 and `assessment_computation_schema_ready() === true`.
3. Re-generate/reconcile PAOS for the approved historical group (13) if policy requires, using a controlled backfill — or record an explicit exception.
4. Decide policy for legacy `teaching_hours` assessments.
5. Authenticated browser acceptance: V1→V6, PDF delivery, tamper test, unauthorized-role test.
6. Document Super Admin correction resolution and payment/approval coupling.

---

## 14. File/function quick reference

| Path | Responsibility |
|---|---|
| `app/paos.php` | Registry, snapshots, generation, access, integrity |
| `app/paos_pdf.php` | TCPDF rendering of EVSU-ACA-F-012 |
| `app/paos_view.php` | UI fragments (badges, actions, notice, history) |
| `paos_documents.php` | Registry page, retry, Super Admin correction request |
| `paos_document.php` | Protected PDF streaming |
| `assets/database/migrations/017_paos_document_registry.sql` | Base schema |
| `assets/database/migrations/025_paos_accounting_approval_revisions.sql` | Accounting revision support (unapplied) |
| `assets/database/migrations/026_accounting_paos_subject_formula.sql` | Formula columns (unapplied) |
| `tests/test_paos_financial_computation.php` | Formula + allocation + PAOS text/PDF |
| `tests/test_paos_full_workflow_regression.php` | Six-revision lifecycle (isolated) |
| `tests/test_paos_migrations_025_026_restore.php` | Backup/restore/migration preservation |
| `test_paos_pdf.php` | CLI synthetic PDF generation |
| `docs/PAOS_FINAL_REGRESSION_AND_DEPLOYMENT_READINESS.md` | Latest readiness verdict (accurate) |
