# PAOS Financial Computation Readiness Report

**Project:** Smart Petitioned Subject Management System (EVSU Ormoc Campus)  
**Report date:** 2026-12-01  
**Verification environment:** Isolated MariaDB schema-26 clone restored from the active database backup  
**Active database:** `evsu_petition_system`, schema version **24**, unchanged  
**Final deployment readiness:** **NOT READY FOR PRODUCTION DEPLOYMENT**

---

## 1. Executive summary

The Accounting financial-computation path and the automatic PAOS revision flow were exercised end to end on a disposable schema-26 clone. The clone was restored from a protected dump of the active database, then upgraded strictly in the order Migration 025 followed by Migration 026. All 28 browser acceptance checks passed, the LEC calculation matched the confirmed formula exactly, the published student shares summed to the group total, and the downloaded PAOS V2 PDF hash matched the registry hash.

The active database was **not** migrated. It remains `evsu_petition_system` at schema version 24 with its original PAOS, approval, assessment, and payment records. No historical PAOS document was generated.

Production deployment remains blocked by four independent conditions:

1. Migrations 025 and 026 are still unapplied to the active database and are currently untracked in Git.
2. Active groups 12, 13, and 21 have no safe `curriculum_subject_id` mapping; the available curriculum data cannot authorize one.
3. Student curriculum assignments are missing, so an applicable curriculum cannot be established for the affected petitioners.
4. Group 21's only candidate curriculum definition is mixed lecture/laboratory, which the confirmed policy intentionally blocks until Accounting resolves the multiplier.

**Browser tool disclosure:** Playwright MCP, Playwright, and Chromium were not available in this environment. The functional checks and screenshots in this report were produced with **Mozilla Firefox 146.0.1 WebDriver BiDi**, using `browsingContext.navigate`, `script.evaluate`, and `browsingContext.captureScreenshot`. No Playwright MCP screenshot or Playwright result is claimed.

---

## 2. Scope, constraints, and what was not done

### 2.1 In scope

- Build a protected backup of the active schema-24 database.
- Restore it to a uniquely named disposable database and verify its identity.
- Apply Migration 025, then Migration 026, and verify schema 26.
- Seed synthetic Department Head, Accounting, faculty, student, curriculum, and petition-group fixtures.
- Drive the Department Head instructor-assignment and approval flow to PAOS V1.
- Drive the Accounting retrieval, week preview, draft save, and publication flow to PAOS V2.
- Verify the PAOS V2 financial snapshot, issued student shares, PDF hash, registry, version history, and mobile layout.
- Verify blocking behavior for missing curriculum mappings and invalid week input.
- Produce this report and an identical copy in the EVSU Knowledge directory.

### 2.2 Explicitly out of scope / not performed

- No migration was applied to `evsu_petition_system`.
- No production financial, approval, PAOS, assessment, or payment row was inserted, updated, or deleted.
- No historical PAOS document was generated for a pre-deployment event.
- No curriculum mapping, unit, lecture/laboratory classification, or multiplier was invented.
- Groups 12, 13, and 21 were not remapped.
- No production user was created, changed, or impersonated.
- The full six-revision V1–V6 lifecycle was **not** re-run in this clone. This run covered Department Head V1 and Accounting V2 only. A prior isolated regression covered V1–V6; that prior result is cited as historical context, not as a result of this run.
- Playwright MCP was unavailable, so no Playwright MCP test or screenshot is claimed.

---

## 3. Root causes

### 3.1 The schema gate blocks the entire formula path on schema 24

`assessment_computation_schema_ready()` in `app/group_accounting.php` checks for five columns on `group_assessments`:

```text
curriculum_units, number_of_weeks, subject_type, subject_multiplier, unrounded_total
```

Schema 24 does not have those columns. The function therefore returns `false`, and the application deliberately fails closed:

- `app/accounting_assessment_view.php` renders:  
  **"The financial computation migration is not installed. Existing assessments remain available, but new formula-based assessments cannot be saved or published yet."**
- The weeks input and the **Calculate & Save Draft** button are disabled.
- `save_group_assessment()` throws:  
  **"The financial computation schema migration is required before saving this assessment."**
- `publish_group_assessment()` throws:  
  **"The financial computation schema migration is required before publishing this assessment."**

This is the direct reason the active Accounting page cannot compute a new assessment even when the instructor rate and curriculum data are otherwise present.

### 3.2 The curriculum identity gate blocks groups with no mapping

`assessment_subject_classification()` requires a non-empty `curriculum_subject_id` and non-null curriculum units, lecture hours, and laboratory hours. If any is missing it throws:

> **"Verified curriculum units and lecture/laboratory hours are required before Accounting can assess this subject."**

Groups 12, 13, and 21 all have `petition_groups.curriculum_subject_id = NULL` on the active database. The application does not fall back to `subjects.units` or infer a classification from the subject title. This is intentional: the formula must use verified curriculum data, not legacy global subject data.

### 3.3 Mixed lecture/laboratory data blocks multiplier selection

Even if group 21 were mapped to its only candidate curriculum subject, that definition has:

- `academic_units = 3.0`
- `lecture_hours = 2.0`
- `laboratory_hours = 3.0`

`assessment_subject_classification()` returns neither LEC nor LAB for a mixed subject. It throws:

> **"This curriculum subject has both lecture and laboratory components. Accounting clarification is required before choosing a multiplier."**

No multiplier was chosen and no mixed-subject rule was invented.

### 3.4 Student curriculum assignments are missing

The affected petitioners do not have a usable curriculum assignment in `student_academic_profiles`:

- Only one profile row exists in the active database.
- That row (`DEMO-STU-001`) has `curriculum_id = NULL`, `curriculum_assignment_status = UNVERIFIED`, and a target of Year 2 / 2nd Semester.
- Student `223344` has no usable curriculum or target assignment.

Without an authorized applicable curriculum, a curriculum mapping cannot be safely derived for groups 12, 13, or 21.

### 3.5 Migration packaging and ledger risks

- Migrations 025 and 026 are untracked (`??`) in Git.
- There is no generic migration runner that applies 025/026 as a reviewed pair; `tools/migrate_database.php` targets the old canonical version-2 to version-3 path.
- Both migrations are one-time, non-idempotent DDL upgrades. Rerunning them after success will fail because the old indexes/constraints are already gone.
- Migration 025 and the `schema_versions` insert are separate statements. A failure after DDL but before the ledger insert requires operator inspection and recovery.
- There is no down migration. Recovery is restore-from-backup, not rollback-by-script.

---

## 4. Schema readiness and isolated migration evidence

### 4.1 Protected backup

| Item | Value |
|---|---|
| Backup path | `/tmp/opencode/paos-fin-Q3UNBqe2/active-before-migrations.sql` |
| Directory mode | `0700` |
| File mode | `0600` |
| Size | **180,070 bytes** |
| SHA-256 | `a76e09fb5dadded1f2b50282e86484e5fd4ed304bea61450ab64cfa965863921` |
| Dump command | `mysqldump --single-transaction --routines --triggers --events --hex-blob` |
| Restore target | `paos_fin_fed75325a4` |
| Version before migration | **24** |
| Version after Migration 025 + 026 | **26** |

The clone used a scoped database user with only `SELECT, INSERT, UPDATE, DELETE` on the clone. The application ran against the clone with an isolated upload directory at `/tmp/opencode/paos-fin-Q3UNBqe2/uploads` and a local PHP server at `http://127.0.0.1:18767`.

### 4.2 Migration 025

`assets/database/migrations/025_paos_accounting_approval_revisions.sql`:

- Adds `idx_paos_version_assessment(group_assessment_id)` so the assessment foreign key survives the index replacement.
- Adds generated column `approval_stage` and unique key `uq_paos_approval_stage(paos_id, approval_stage)`.
- Adds generated column `assessment_preview_id` and unique key `uq_paos_assessment_preview(paos_id, assessment_preview_id)`.
- Drops the old blanket `uq_paos_stage` and `uq_paos_assessment` keys.
- Replaces `chk_paos_source` so stage 2 may reference an issued assessment, while non-stage-2 revisions require an approval and prohibit an assessment reference.
- Inserts schema version 25.

Result on the clone: **applied successfully**.

### 4.3 Migration 026

`assets/database/migrations/026_accounting_paos_subject_formula.sql`:

- Adds nullable formula snapshot columns: `curriculum_units`, `number_of_weeks`, `subject_type`, `subject_multiplier`, `unrounded_total`.
- Makes `teaching_hours` nullable for legacy compatibility.
- Replaces the old check with `chk_group_assessment_computation`, which accepts either:
  - a complete legacy fixed/hourly shape with `teaching_hours` and no formula columns, or
  - a complete formula shape with `rate_basis = 'hourly'`, all formula columns present, positive units/weeks, `subject_type IN ('LEC','LAB')`, the correct multiplier (LEC 1.15, LAB 1.20), and a positive unrounded total.
- Inserts schema version 26.

Result on the clone: **applied successfully**.

### 4.4 Schema verification on the clone

| Check | Result |
|---|---|
| `SELECT MAX(version) FROM schema_versions` | **26** |
| Formula columns on `group_assessments` | All five present |
| PAOS indexes | `idx_paos_version_assessment`, `uq_paos_approval`, `uq_paos_approval_stage`, `uq_paos_assessment_preview`, `uq_paos_file`, `uq_paos_version` present |
| Check constraints | `chk_group_assessment_computation`, `chk_paos_snapshot`, `chk_paos_source`, `chk_paos_stage` present |
| Foreign keys | **82** referential constraints present |
| Migration DML | No `UPDATE`, `DELETE`, or `REPLACE` statements; only DDL and `schema_versions` inserts |
| Active database after all tests | Still schema **24**; 1 PAOS document, 1 PAOS version, 9 approvals, 2 group assessments, 3 fee assessments |

### 4.5 Preservation statement

The clone started as a faithful restore of the active database. Migrations 025/026 contain no data-changing DML. Synthetic fixtures were added only after migration, inside the disposable clone. The active database was queried read-only throughout and its counts and schema version were rechecked after the browser run.

---

## 5. Files inspected

| Area | Files |
|---|---|
| Authoritative calculation and workflow | `app/group_accounting.php` |
| Accounting assessment UI | `app/accounting_assessment_view.php`, `accounting/accounting_assessments.php` |
| Browser preview | `assets/js/accounting_assessment.js`, `assets/css/accounting_assessment.css` |
| PAOS generation and snapshot | `app/paos.php` |
| PAOS PDF rendering | `app/paos_pdf.php` |
| Petition identity and grouping | `app/petitions.php` |
| Instructor rate authority | `app/instructor_rates.php` |
| Configuration, schema capability, and CSRF | `app/config.php`, `app/bootstrap.php` |
| Department Head approval page | `department_head/view_petition.php` |
| PAOS registry and document delivery | `paos_documents.php`, `paos_document.php` |
| Authentication | `employee/employee_login.php` |
| Migrations | `assets/database/migrations/025_paos_accounting_approval_revisions.sql`, `assets/database/migrations/026_accounting_paos_subject_formula.sql` |
| Fresh-install schema | `assets/database/schema/current_schema.sql` |
| Tests | `tests/test_paos_financial_computation.php`, `tests/test_paos_full_workflow_regression.php`, `tests/test_instructor_rates.php` |
| Prior context | `docs/PAOS_FINANCIAL_COMPUTATION_IMPLEMENTATION_REPORT.md`, `docs/PAOS_MIGRATION_025_READINESS_REPORT.md`, `docs/PAOS_FINAL_REGRESSION_AND_DEPLOYMENT_READINESS.md`, `docs/PAOS_STAGING_ACCEPTANCE_TEST_GUIDE.md` |

---

## 6. Isolated fixture

All records below are synthetic and exist only in the disposable clone.

| Fixture item | Value |
|---|---|
| Fixture token | `3720700d` |
| Synthetic Department Head | `paos_dh_3720700d` / Synthetic Department Head, employee 14 |
| Synthetic Accounting | `paos_acct_3720700d` / Synthetic Accounting |
| Synthetic instructor | Employee 16, Synthetic Instructor, rate **PHP 200.44/hour** |
| Synthetic curriculum | `PAOS finance readiness 3720700d`, active, effective 2099–2100 |
| Synthetic subject | `TEST-PAOS-FIN-3720700d`, 3.0 units, 3.0 lecture hours, 0.0 laboratory hours |
| Mapped group | Group 22, 8 eligible petitioners, verified single-LEC mapping |
| Unmapped negative control | Group 23, 2 eligible petitioners, `curriculum_subject_id = NULL` |
| Browser approval group | Group 26, 8 eligible petitioners, separate verified single-LEC subject |
| Live preview group | Group 27, 8 eligible petitioners, separate verified single-LEC subject |
| PAOS V1 for group 26 | `EVSU-PAOS-2026-000006`, version 1 |
| PAOS V2 for group 26 | `EVSU-PAOS-2026-000006`, version 2, stage 2 |
| PAOS V1 for group 27 | `EVSU-PAOS-2026-000007`, version 1 |

The synthetic curriculum was explicitly marked verified for the fixture. It is not a claim that any real EVSU curriculum record is complete or correctly mapped.

---

## 7. Actual test results

### 7.1 Focused financial regression test

Command:

```bash
source /tmp/opencode/paos_fin_env
/opt/lampp/bin/php tests/test_paos_financial_computation.php
```

Result:

```text
PASS: lecture and laboratory totals, integer-cent allocations, invalid inputs, curriculum classification, PAOS financial snapshot/text, and synthetic PDF generation.
```

Exit code: **0**.

This test covers LEC and LAB totals, integer-cent allocation, invalid inputs, mixed/unknown classification blocking, PAOS financial snapshot/text, and synthetic PDF generation. It was run against the migrated clone, not the active database.

### 7.2 Authenticated browser acceptance

Method: Firefox 146.0.1 WebDriver BiDi, synthetic Department Head and Accounting accounts, local isolated server. Playwright MCP was unavailable.

**Result: 28 of 28 checks passed.**

| # | Check | Result |
|---:|---|---|
| 1 | Department Head login accepted | PASS |
| 2 | Department Head opened the pending group | PASS |
| 3 | Pending group initially had no assigned instructor | PASS |
| 4 | Instructor assignment control submitted | PASS |
| 5 | Assigned instructor and PHP 200.44 rate visible | PASS |
| 6 | Department Head approval submitted | PASS |
| 7 | Department Head approval committed | PASS |
| 8 | PAOS V1 control number generated and shown | PASS |
| 9 | Accounting login accepted | PASS |
| 10 | Unmapped group blocked with the curriculum-data message | PASS |
| 11 | Unmapped group could not enter weeks or save a draft | PASS |
| 12 | Accounting retrieved rate, LEC type, 1.15 multiplier, 3.0 units, 8 petitioners | PASS |
| 13 | Weeks input enabled on the migrated clone | PASS |
| 14 | Migration warning absent on the migrated clone | PASS |
| 15 | Preview formula matched the confirmed LEC computation | PASS |
| 16 | Preview raw total was PHP 4,149.10800 | PASS |
| 17 | Preview rounded total was PHP 4,149.11 | PASS |
| 18 | Preview allocation was 7 × PHP 518.64 and 1 × PHP 518.63 | PASS |
| 19 | Invalid zero weeks rejected by the server | PASS |
| 20 | Calculate & Save Draft persisted the formula draft | PASS |
| 21 | Draft exposed the Publish Assessment action | PASS |
| 22 | Assessment publication succeeded | PASS |
| 23 | PAOS notice present after publication | PASS |
| 24 | Control number unchanged through publication | PASS |
| 25 | PAOS V2 opened as a PDF in the browser | PASS |
| 26 | Registry showed the same control number | PASS |
| 27 | Registry exposed version history for both revisions | PASS |
| 28 | Accounting page had no horizontal overflow at 390 px | PASS |

A supplementary live-preview capture on group 27, before saving, returned:

```text
Formula:    LEC. ₱200.44 × 3 units × 6 weeks × 1.15 = ₱4,149.11
Raw total:  ₱4,149.10800
Rounded:    ₱4,149.11
Allocation: ₱518.64 × 7; ₱518.63 × 1
Save button enabled: true
```

This confirms the browser-side BigInt preview matches the confirmed formula and the server-side values observed for group 26.

### 7.3 Negative controls

| Scenario | Observed behavior | Result |
|---|---|---|
| Group 23 with `curriculum_subject_id = NULL` | Warning: "Verified curriculum units and lecture/laboratory hours are required before Accounting can assess this subject." Weeks input disabled; Calculate & Save Draft disabled. | PASS |
| Posted `weeks=0` to group 26 | Server rejected with "Enter a positive whole number of weeks" and did not save. | PASS |
| Group 21 candidate curriculum subject 46 (mixed 2.0 lecture + 3.0 laboratory) | Not used. The application's mixed-subject branch would throw the clarification error; no multiplier was selected. | PASS (source/readiness check) |

### 7.4 Published financial snapshot and student shares

Group 26, `group_assessment_id = 8`:

| Field | Stored value |
|---|---|
| Rate | PHP 200.44 |
| Curriculum units | 3.0 |
| Weeks | 6 |
| Subject type | LEC |
| Multiplier | 1.15 |
| Unrounded total | PHP 4,149.10800 |
| Total amount | PHP 4,149.11 |
| Student count | 8 |
| Status | `issued` |

Issued `fee_assessments` for group 26:

| Amount | Count |
|---:|---:|
| PHP 518.64 | 7 |
| PHP 518.63 | 1 |

The allocation sums exactly to PHP 4,149.11.

### 7.5 PAOS V2 PDF and registry

| Check | Result |
|---|---|
| Registry control number | `EVSU-PAOS-2026-000006` |
| Registry current version | Version 2, stage Accounting |
| V1 file | 139,942 bytes; SHA-256 `67fdd908f5c8a93287995219d2735f3643682424cb5e9fa3be4e877464d804cc` |
| V2 file | 140,248 bytes; SHA-256 `bf8f79a176e0d052128714131ad29cc3a3a020f1fc02a10e9b1edbd7b62de7a9` |
| Downloaded V2 hash | Matches the registry hash exactly |
| PDF text | `LEC. PHP 200.44 × 3 × 6 × 1.15 = ₱4,149.11; 8 petitioners; Individual payable amounts: PHP 518.64 × 7; PHP 518.63 × 1.` |
| Browser PDF view | Firefox built-in PDF viewer displayed the PDF with the formula and petitioner list |

The PDF text was extracted with `pdftotext` from the downloaded file. The copied evidence PDF in this repository has the same SHA-256 as the registry row.

### 7.6 Console and network observations

- The only failed network request was `GET /favicon.ico` (404), which is not an application workflow failure.
- Four console messages came from Firefox's built-in PDF viewer: `Content-Security-Policy: ... blocked an event handler (script-src-attr) ... script-src resource: chrome:`. These are generated by the browser's internal PDF viewer, not by the application pages. The application itself does not emit a CSP header in this environment.
- No application JavaScript exception, failed form submission, or unexpected 4xx/5xx response occurred during the 28 checks.

---

## 8. Screenshot evidence

**Capture method:** Firefox 146.0.1 WebDriver BiDi `browsingContext.captureScreenshot`. Playwright MCP was unavailable, so these are not Playwright MCP screenshots. The PNG files were copied from the disposable run directory into `docs/screenshots/paos_financial_readiness/`.

### 8.1 Key screenshots

**Department Head approval and PAOS V1**

![Department Head approval and PAOS V1](</opt/lampp/htdocs/SMART-PETITION-BACKUP/docs/screenshots/paos_financial_readiness/03_dh_approved.png>)

**Unmapped group blocked before calculation**

![Unmapped group blocked](</opt/lampp/htdocs/SMART-PETITION-BACKUP/docs/screenshots/paos_financial_readiness/04b_accounting_unmapped_blocked_financials.png>)

**Live Accounting preview before saving**

![Live Accounting preview](</opt/lampp/htdocs/SMART-PETITION-BACKUP/docs/screenshots/paos_financial_readiness/05c_accounting_live_preview_full.png>)

**Published PAOS financial snapshot**

![Published PAOS financial snapshot](</opt/lampp/htdocs/SMART-PETITION-BACKUP/docs/screenshots/paos_financial_readiness/05b_accounting_published_financials.png>)

**PAOS V2 PDF in the browser**

![PAOS V2 PDF](</opt/lampp/htdocs/SMART-PETITION-BACKUP/docs/screenshots/paos_financial_readiness/08_paos_v2_view.png>)

**Registry and version history**

![Registry and version history](</opt/lampp/htdocs/SMART-PETITION-BACKUP/docs/screenshots/paos_financial_readiness/09b_registry_versions_full.png>)

**Mobile Accounting layout at 390 px**

![Mobile Accounting layout](</opt/lampp/htdocs/SMART-PETITION-BACKUP/docs/screenshots/paos_financial_readiness/10_accounting_mobile.png>)

### 8.2 Full evidence index

| File | What it shows | SHA-256 |
|---|---|---|
| `01_dh_pending.png` | Department Head opens the pending group with no instructor assigned | `43bb8c4895d1e4ac3f77c210eabe746395781d01b1cbcb2eb60427eb47a85868` |
| `02_dh_assigned.png` | Synthetic instructor and PHP 200.44 rate assigned | `52dce61ae908a7fd4d62e7dcbf83c87010e551a143ba8cf9a6ab0abb3cdb7c11` |
| `03_dh_approved.png` | Approval committed and PAOS V1 control number shown | `510c24a9c691d655e3ffa035f4498a3226a4ab767676ac3f9dfec0a4aec7b0f0` |
| `04_accounting_unmapped_blocked.png` | Unmapped group warning at the top of the Accounting page | `931f2d7abec7a83ad7d2519e9b2c3f004df9fe262f8bd933b59d734f431172b9` |
| `04b_accounting_unmapped_blocked_financials.png` | Full blocked financial section with disabled input and save button | `3d8b9e614991599c5799cfaeec37a7875bfdbd59c58dd741a2f0d5360a72cec5` |
| `05_accounting_preview.png` | Accounting page after entering six weeks (top of page) | `c0cef26f50247f480c2b71a832d16f3328bf1ddbe5d9e922976d14a331c939f5` |
| `05b_accounting_published_financials.png` | Published snapshot: 4,149.11 and 7 × 518.64 + 1 × 518.63 | `bf9edcbba30d5cc83b75a87f5f1970cee1897f4fef1a1d16e2089ab2aafee28c` |
| `05c_accounting_live_preview_full.png` | Live preview before save: formula, raw total, rounded total, allocation | `8aed0bbd093da539201cd230da67eaf62e3d2cb7829d31f8c8a98254e9c89052` |
| `06_accounting_draft.png` | Draft saved and Publish action exposed | `2a54e11fcb9a6dfe4f50c74960319911641bbe0de120a63463ff301d13fe4329` |
| `07_accounting_published.png` | Assessment published and PAOS V2 fields updated | `4582c178e7e4d62b6529d25d7358df1d83d8b1de60f7ee6d2d39bc54def39546` |
| `08_paos_v2_view.png` | PAOS V2 PDF with the confirmed formula and shares | `1b5c437f5d4bee2042f03b190404c8534c0f04e2f335c4f887df7cb92817d17f` |
| `09_registry_versions.png` | Registry search result for the control number | `c2e2e59e4d0b7ec529567c0ee5c6ebcebd813b8beac8d53913352664f0e04970` |
| `09b_registry_versions_full.png` | Registry record and V1/V2 history table | `d5444863c7acc950605c19d24fcffa16d71917e80f2c7ef4a43b5a8a72a75ab1` |
| `10_accounting_mobile.png` | Accounting page at 390 px with no horizontal overflow | `f0f3a5860917d45d8c8bd625895b1378903bff8915219dd9d9262ee98155c343` |
| `PAOS-EVSU-PAOS-2026-000006-v2.pdf` | Downloaded PAOS V2 evidence PDF | `bf8f79a176e0d052128714131ad29cc3a3a020f1fc02a10e9b1edbd7b62de7a9` |

---

## 9. Remaining blockers

### 9.1 Production authorization and maintenance window

No written authorization was given to migrate the active database. Deployment must stop before this point.

### 9.2 Migrations 025 and 026 are unapplied and untracked

- Active schema: **24**.
- Required versions: **25**, then **26**.
- Git status: both migration files are untracked (`??`).
- The migration pair must be reviewed, committed, and applied through an authorized maintenance procedure.

### 9.3 Groups 12, 13, and 21 have no safe curriculum mapping

| Group | Subject | Members | Instructor / rate | Workflow state | Assessment | Curriculum finding |
|---|---|---:|---|---|---|---|
| 12 | `IT 343A`, subject 9 | 1 | Employee 13, PHP 740.00 | Department Head approved only | Assessment 1, issued, PHP 39,960.00 | No matching `curriculum_subjects` or definition for this code in the current BSIT curriculum. "IT Electives" does not identify a specific elective. |
| 13 | `CCNA 323`, subject 12 | 2 | Employee 10, PHP 450.00 | Fully approved through President | Assessment 6, issued, PHP 16,200.00 | No matching curriculum subject or authoritative definition. |
| 21 | `IT 383A`, subject 14 | 2 | Employee 13, PHP 740.00 | Department Head approved | None | Only candidate is curriculum subject 46, curriculum 1: inactive, effective 2025–2026, title "Mobile Application Development and Emerging Technologies", 3.0 units, 2.0 lecture + 3.0 laboratory. Title, version, year level, and mixed classification do not match the petition. |

No mapping should be written for these groups without an authorized applicable-curriculum decision and a reviewed source definition.

### 9.4 Student curriculum assignments are incomplete

- The active database has only one `student_academic_profiles` row.
- That row has `curriculum_id = NULL`, `curriculum_assignment_status = UNVERIFIED`, and target Year 2 / 2nd Semester.
- Student `223344` has no usable curriculum or target assignment.
- Without a curriculum assignment, the applicable curriculum for the affected petitioners cannot be established.

### 9.5 Mixed lecture/laboratory policy is unresolved

Group 21's only candidate has both lecture and laboratory hours. The application correctly refuses to choose a multiplier. Accounting must provide an authorized rule or a corrected curriculum definition before this subject can be assessed.

### 9.6 Full lifecycle was not re-run in this clone

This run verified Department Head V1 and Accounting V2. The prior isolated regression verified V1–V6, but that is not a result of this run. If deployment sign-off requires the complete six-revision lifecycle on this exact clone, it must be re-run after the data blockers are resolved.

### 9.7 Browser automation substitution

Playwright MCP is not available. Firefox WebDriver BiDi was used successfully, but the deployment acceptance record must state that substitution.

### 9.8 Legacy assessments and historical PAOS

- Groups 12 and 13 already have issued assessments under legacy data.
- Those rows were not recalculated or changed.
- No historical PAOS was generated.
- Deployment must not retroactively rewrite issued obligations or create PAOS documents for pre-deployment events.

---

## 10. Exact deployment steps (do not execute without authorization)

### Step 0 — Preconditions

1. Obtain written authorization and a maintenance window.
2. Confirm the target is `evsu_petition_system` and `SELECT MAX(version) FROM schema_versions` returns **24**.
3. Confirm Migrations 025 and 026 are reviewed, committed, and checksummed.
4. Confirm the curriculum-mapping and student-assignment blockers are either resolved or explicitly deferred. Do not invent data to clear them.
5. Freeze writes to the application during the DDL window.

### Step 1 — Protected backup

```bash
umask 077
work=$(mktemp -d /tmp/opencode/paos-deploy-XXXXXXXX)
/opt/lampp/bin/mysqldump --protocol=socket --socket=/opt/lampp/var/mysql/mysql.sock -uroot \
  --single-transaction --routines --triggers --events --hex-blob \
  evsu_petition_system > "$work/active-before-025-026.sql"
chmod 600 "$work/active-before-025-026.sql"
sha256sum "$work/active-before-025-026.sql"
stat -c '%s bytes' "$work/active-before-025-026.sql"
```

Record the path, size, and SHA-256. Restore the dump into a disposable database and verify it before touching production.

### Step 2 — Apply Migration 025

```bash
/opt/lampp/bin/mysql --protocol=socket --socket=/opt/lampp/var/mysql/mysql.sock -uroot \
  evsu_petition_system < assets/database/migrations/025_paos_accounting_approval_revisions.sql
```

Verify immediately:

```sql
SELECT MAX(version) FROM schema_versions; -- must be 25
SHOW INDEX FROM paos_document_versions;
SHOW CREATE TABLE paos_document_versions;
```

Confirm the replacement assessment index exists, the generated columns and unique keys exist, and the four PAOS foreign keys are intact.

### Step 3 — Apply Migration 026

```bash
/opt/lampp/bin/mysql --protocol=socket --socket=/opt/lampp/var/mysql/mysql.sock -uroot \
  evsu_petition_system < assets/database/migrations/026_accounting_paos_subject_formula.sql
```

Verify immediately:

```sql
SELECT MAX(version) FROM schema_versions; -- must be 26
SHOW COLUMNS FROM group_assessments;
SHOW CREATE TABLE group_assessments;
```

Confirm the five formula columns, the nullable `teaching_hours`, and `chk_group_assessment_computation` are present. Confirm existing assessment rows are still readable and unchanged.

### Step 4 — Post-migration verification

1. Confirm the PAOS document count, version count, approval count, assessment count, and fee-assessment count match the pre-migration baseline, excluding the two schema-version ledger rows.
2. Confirm the existing PAOS file hash is unchanged:
   `005c365c4d03433f33d0aaabc4b05fa8032778322f5a2d7d2a932b250002828d` for the active group 21 V1 PDF.
3. Run the focused financial test against a disposable clone, not production:
   `php tests/test_paos_financial_computation.php`.
4. Run the full workflow regression against a disposable clone if a six-revision sign-off is required.
5. On staging, perform the browser smoke test:
   - Department Head assigns an instructor and approves; PAOS V1 appears.
   - Accounting sees rate, LEC/LAB type, units, multiplier, and petitioners.
   - Weeks preview matches the server calculation.
   - Draft saves; publication creates the issued shares and PAOS V2.
   - PDF view/download hash matches the registry.
   - Registry version history shows V1 and V2 under one control number.
6. Confirm role denials and department scoping with real authorized test accounts.

### Step 5 — Data remediation (separate from schema deployment)

Do not attempt to clear blockers by editing production rows during the migration window. Use an authorized data-remediation procedure:

1. Identify the applicable curriculum for groups 12, 13, and 21 from authoritative records.
2. Assign `student_academic_profiles.curriculum_id` and verify the assignment through the existing workflow.
3. Correct or confirm the curriculum definition for group 21, including the LEC/LAB split.
4. Only then map `petition_groups.curriculum_subject_id` and `petitions.curriculum_subject_id`.
5. Do not backfill historical PAOS. New assessments and new approval events only.

### Step 6 — Recovery

- There is no down migration. If a migration fails after DDL but before the ledger insert, stop the application and inspect the actual schema before retrying.
- If the schema is inconsistent, restore the protected backup and repeat the verified procedure.
- Do not rerun Migration 025 or 026 after success; the old indexes/constraints are already gone.

---

## 11. Accurate status statement

| Area | Status |
|---|---|
| Formula implementation | **VERIFIED** on isolated schema 26 |
| Migration 025 | **VERIFIED** on isolated clone |
| Migration 026 | **VERIFIED** on isolated clone |
| LEC calculation | **VERIFIED**: PHP 200.44 × 3 × 6 × 1.15 = PHP 4,149.10800 → PHP 4,149.11 |
| Student allocation | **VERIFIED**: 7 × PHP 518.64 + 1 × PHP 518.63 |
| Department Head → PAOS V1 | **VERIFIED** in browser on the clone |
| Accounting preview → draft → publish → PAOS V2 | **VERIFIED** in browser on the clone |
| PAOS V2 PDF hash and registry | **VERIFIED**; downloaded hash matches registry |
| Missing-mapping block | **VERIFIED** in browser |
| Invalid weeks block | **VERIFIED** server-side |
| Mobile layout | **VERIFIED** at 390 px |
| Full V1–V6 lifecycle in this clone | **NOT RE-RUN** in this run |
| Production schema | **24**, unchanged |
| Production data | **Unchanged** |
| Production deployment | **NOT READY / NOT AUTHORIZED** |
| Data readiness for groups 12/13/21 | **NOT READY** |
| Playwright MCP evidence | **NOT AVAILABLE**; Firefox BiDi used |

**Final status: NOT READY FOR PRODUCTION DEPLOYMENT.**

The implementation and migrations are ready for an authorized staging/production deployment procedure, but the active database must not be migrated until authorization, curriculum mapping, student assignment, and the mixed-subject policy are resolved.

---

## Appendix A — Evidence locations

- Backup: `/tmp/opencode/paos-fin-Q3UNBqe2/active-before-migrations.sql`
- Clone: `paos_fin_fed75325a4`
- Isolated uploads: `/tmp/opencode/paos-fin-Q3UNBqe2/uploads`
- Browser result JSON: `/tmp/opencode/paos_fin_browser_result.json`
- Supplement result JSON: `/tmp/opencode/paos_fin_supplement.json`
- Live preview result JSON: `/tmp/opencode/paos_fin_preview_shot.json`
- Screenshots and PDF: `docs/screenshots/paos_financial_readiness/`
- Identical report copy: `/home/kean/Documents/EVSU_Knowledge/04 - Development/PAOS_FINANCIAL_COMPUTATION_READINESS_REPORT.md`

## Appendix B — Exact command results

```text
PHP:      PHP 8.3.37 (cli)
MariaDB:  10.11.19-MariaDB
Firefox:  Mozilla Firefox 146.0.1
Node:     v24.22.3
```

```text
Financial test: PASS (exit 0)
Browser checks: 28/28 PASS
Production schema after tests: 24
Production PAOS documents: 1
Production PAOS versions: 1
Production approvals: 9
Production group assessments: 2
Production fee assessments: 3
```

```text
Group 26 assessment:
rate_amount=200.44, curriculum_units=3.0, number_of_weeks=6,
subject_type=LEC, subject_multiplier=1.15,
unrounded_total=4149.10800, total_amount=4149.11,
student_count=8, status=issued

Group 26 issued shares:
518.64 x 7
518.63 x 1

PAOS V2:
control_no=EVSU-PAOS-2026-000006, version=2, stage=2,
file_size=140248,
sha256=bf8f79a176e0d052128714131ad29cc3a3a020f1fc02a10e9b1edbd7b62de7a9
```
