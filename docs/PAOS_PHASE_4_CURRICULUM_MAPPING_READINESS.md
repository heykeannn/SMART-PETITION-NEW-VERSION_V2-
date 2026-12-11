# PAOS Phase 4 — Curriculum Mapping and Financial Computation Readiness

**Project:** Smart Petitioned Subject Management System (EVSU Ormoc Campus)
**Report date:** 2026-12-01
**Audit type:** Read-only production audit plus disposable schema-26 clone review
**Active database:** `evsu_petition_system` — schema version **24**, unchanged by this audit
**Audited groups:** 12, 13, 21 (all AY 2024–2025, 2nd Semester)
**Phase 4 audit status:** **Complete**
**Production mapping / deployment status:** **BLOCKED**

> This report prepares decisions. It does **not** assign curriculum mappings, change
> student curriculum assignments, alter subject titles or classifications, modify
> approval/financial records, or apply Migrations 025/026 to production.

---

## 1. Executive summary

The PAOS/Accounting formula is implemented and regression-tested, and Migrations
025/026 are present and technically applicable to the production schema. However,
**none of the three audited groups can receive a formula-based assessment** in the
current data state:

| Group | Subject | Primary blocker |
|---:|---|---|
| 12 | IT 343A — IT Electives | No curriculum mapping; generic elective identity unresolved; legacy issued assessment locked |
| 13 | CCNA 323 — Connecting Networks | No curriculum mapping; no CCNA row in the only available curriculum; legacy issued assessment locked |
| 21 | IT 383A — Systems Integration and Architecture 2 | No group mapping; the only candidate definition has a conflicting title and both LEC and LAB hours; source curriculum is inactive/2025–2026 |

Additional cross-cutting gaps:

- Only one `curriculums` row exists: BSIT curriculum 1, **inactive**, effective
  **2025–2026**. There is **no 2024–2025 curriculum definition**, although all three
  groups belong to AY 2024–2025.
- All 52 curriculum subjects are **document-review unverified** (28 `EXTRACTED`,
  24 `REVIEW_REQUIRED`) and all 52 prerequisite statuses are `UNVERIFIED`.
- Only one `student_academic_profiles` row exists (student 1), and its
  `curriculum_id` is `NULL` with `curriculum_assignment_status = 'UNVERIFIED'`.
  Student 4 has no profile at all. No member of groups 12/13/21 therefore has a
  verified curriculum assignment.
- Groups 12 and 13 already have **issued legacy assessments**. Migration 026 preserves
  them (legacy branch of the new check constraint), and the application forbids
  changing an issued assessment. A new formula assessment requires an authorized
  revision/cancellation decision, not an automatic recalculation.
- `assets/database/schema/current_schema.sql` is **not a faithful snapshot of the
  active database**: it contains the 025/026 objects but omits four production tables
  and the 023/024 ledger rows. This must be reconciled before source-control review.

The formula itself is ready: `rate × units × weeks × multiplier`, LEC `1.15`,
LAB `1.20`, half-up centavo rounding, deterministic cent allocation. The missing
input is authoritative academic data and a policy for mixed LEC/LAB subjects.

---

## 2. Scope, method, and safeguards

### In scope

- Read-only inspection of production tables for groups 12, 13, 21.
- Read-only inspection of subject, curriculum, definition, student-profile,
  approval, assessment, fee, and PAOS records.
- Inspection of Migrations 025/026 against production table constraints and the
  schema-26 clone.
- Preparation of an institutional decision register.
- Verification of the financial formula and its gates through the existing test.
- A written deployment checklist and risk register.

### Explicitly out of scope / not performed

- No production migration, DDL, DML, backfill, or mapping assignment.
- No change to existing student curriculum assignments.
- No change to subject titles, codes, units, or `required`/`elective` classification.
- No regeneration of PAOS documents or assessment records.
- No commit of database dumps, credentials, or student screenshots.
- No browser acceptance run in this phase. Phase 3 browser evidence remains valid
  and is referenced, not re-executed. Playwright/Chromium remained unavailable;
  Phase 3 used Firefox 146.0.1 WebDriver BiDi as the disclosed substitute.

### Evidence sources

- Phase 3 report: `docs/PAOS_FINANCIAL_COMPUTATION_READINESS_REPORT.md`.
- Mapping/backfill report: `docs/PAOS_DATA_MAPPING_AND_BACKFILL_READINESS.md`.
- Prior deployment audit: `docs/PAOS_FINAL_REGRESSION_AND_DEPLOYMENT_READINESS.md`.
- Migration audit: `docs/PAOS_MIGRATION_025_READINESS_REPORT.md`.
- Implementation report: `docs/PAOS_FINANCIAL_COMPUTATION_IMPLEMENTATION_REPORT.md`.
- Production database `evsu_petition_system` (read-only queries).
- Disposable clone `paos_fin_fed75325a4` (schema 26).
- Protected pre-migration backup:
  `/tmp/opencode/paos-fin-Q3UNBqe2/active-before-migrations.sql`
  — SHA-256 `a76e09fb5dadded1f2b50282e86484e5fd4ed304bea61450ab64cfa965863921`,
  180,070 bytes.

---

## 3. Environment and preservation evidence

| Item | Value |
|---|---|
| Active database | `evsu_petition_system` |
| Active schema version | **24** (confirmed before and after audit) |
| Active PAOS documents / versions | 1 / 1 |
| Active approvals | 9 |
| Active group assessments | 2 |
| Active fee assessments | 3 |
| Production base tables | 43 |
| Clone | `paos_fin_fed75325a4`, schema **26** |
| Clone base tables / foreign keys | 43 / 82 |
| Clone PAOS docs / versions | 5 / 6 (synthetic fixtures) |
| Clone group assessments | 3 (synthetic fixtures) |
| Backup checksum | `a76e09fb…863921` |
| Working tree | Many pre-existing uncommitted changes; no destructive Git operation used |

The clone was restored from the protected production dump and upgraded in the order
025 → 026 during Phase 3. Phase 4 re-verified that the clone has schema 26, the five
formula columns, and 82 foreign keys.

---

## 4. Per-group findings

### 4.1 Group 12 — IT 343A, “IT Electives”

| Field | Value |
|---|---|
| Group reference | `EVSU-G-16031CE92A24` |
| Subject | `subject_id` 9 — IT 343A, “IT Electives”, 3.0 units, department 1 |
| Term | `semester_id` 5 — AY 2024–2025, 2nd Semester |
| Group status | `under_review` |
| Group `curriculum_subject_id` | **NULL** |
| Members | 1: petition 11, student 4 (`223344`, BSIT, year 1, `under_review`, enrolled) |
| Assigned instructor | employee 13, hourly rate **₱740.00** |
| Approvals | Department Head approved, 2026-11-24 18:49:48 only |
| Assessment | `group_assessment_id` 1, hourly, 740.00 × 54.00 hours = **₱39,960.00**, 1 student, `issued` |
| Fee assessment | `assessment_id` 3, petition 11, revision 1, **₱39,960.00**, `issued` |
| PAOS | None |
| Student curriculum profile | Student 4 has **no** `student_academic_profiles` row |

**Curriculum search result:** no `curriculum_subjects` row exists for subject 9.
The only curriculum has two potentially related rows:

- `curriculum_subject_id` 42 — IT 343 “Multimedia Systems”, 3.0 units, 2.0 LEC + 3.0 LAB, `REVIEW_REQUIRED`.
- `curriculum_subject_id` 47 — IT 393 “IT Electives”, 3.0 units, 3.0 LEC + 0.0 LAB, `REVIEW_REQUIRED`.

Neither row is mapped to subject 9, neither is verified, and “IT Electives” is a
generic elective label rather than a unique subject identity. The specific elective
taken by the student is not recorded anywhere in the available data.

**Why Accounting cannot assess:** `accounting_group()` would expose
`curriculum_subject_id = NULL` and null definition hours, so
`assessment_subject_classification()` throws the verified-curriculum-data exception.
In addition, assessment 1 is already `issued`, so `save_group_assessment()` throws
“Published assessments cannot be changed.”

**Institutional decision needed:** identify the authoritative elective subject,
curriculum version, units, and LEC/LAB split; then decide whether the existing
issued obligation is preserved or formally revised.

---

### 4.2 Group 13 — CCNA 323, “Connecting Networks”

| Field | Value |
|---|---|
| Group reference | `EVSU-G-CC81B00DDB03` |
| Subject | `subject_id` 12 — CCNA 323, “Connecting Networks”, 3.0 units, department 1 |
| Term | `semester_id` 5 — AY 2024–2025, 2nd Semester |
| Group status | `approved` |
| Group `curriculum_subject_id` | **NULL** |
| Members | 2: student 1 (`DEMO-STU-001`, year 3) and student 4 (`223344`, year 1); both petitions `approved` and enrolled |
| Assigned instructor | employee 10, hourly rate **₱450.00** |
| Approvals | Department Head, Accounting, Campus Director, VPAA, University President — all 5 approved (2026-11-26) |
| Assessment | `group_assessment_id` 6, hourly, 450.00 × 36.00 hours = **₱16,200.00**, 2 students, `issued` |
| Fee assessments | `assessment_id` 4 (petition 12) **₱8,100.00**; `assessment_id` 5 (petition 13) **₱8,100.00**; both `issued` |
| PAOS | None |
| Student curriculum profiles | Student 1: profile exists but `curriculum_id = NULL`, `UNVERIFIED`. Student 4: no profile |

**Curriculum search result:** no `curriculum_subjects` row exists for subject 12,
and no CCNA row exists anywhere in the only curriculum. The 2025–2026 BSIT
curriculum replaces the CCNA sequence with:

- `curriculum_subject_id` 21 — NET 01, 3.0 units, 2.0 LEC + 3.0 LAB
- `curriculum_subject_id` 30 — NET 02, 3.0 units, 2.0 LEC + 3.0 LAB
- `curriculum_subject_id` 40 — NET 03, 3.0 units, 2.0 LEC + 3.0 LAB

Whether CCNA 323 is equivalent to any of these, or to a legacy offering, is not
recorded. There is no 2024–2025 curriculum definition.

**Why Accounting cannot assess:** no group mapping and no definition hours.
Additionally, assessment 6 is `issued` and fee obligations 4/5 are `issued`; those
obligations are preserved and cannot be silently replaced.

**Institutional decision needed:** confirm CCNA 323’s curriculum identity/equivalency
for AY 2024–2025, or confirm that it is a legacy/non-curriculum subject whose issued
obligation must be preserved without a new formula assessment.

---

### 4.3 Group 21 — IT 383A, “Systems Integration and Architecture 2”

| Field | Value |
|---|---|
| Group reference | `EVSU-G-07F6604187CF` |
| Subject | `subject_id` 14 — IT 383A, “Systems Integration and Architecture 2”, 3.0 units, department 1 |
| Term | `semester_id` 5 — AY 2024–2025, 2nd Semester |
| Group status | `under_review` |
| Group `curriculum_subject_id` | **NULL** |
| Members | 2: student 1 (`DEMO-STU-001`, year 3) and student 4 (`223344`, year 1); both petitions `under_review`, both enrolled |
| Assigned instructor | employee 13, hourly rate **₱740.00** |
| Approvals | Department Head approved, 2026-11-26 18:24:05 only |
| Assessment | **None** |
| PAOS | `paos_id` 1, control `EVSU-PAOS-2026-000001`, version 1, workflow stage 1, `in_progress`, file size 139,803 bytes, SHA-256 `005c365c…002828d` |
| Student curriculum profiles | Student 1: `curriculum_id = NULL`, `UNVERIFIED`. Student 4: no profile |

**Only candidate mapping:**

| Field | Candidate `curriculum_subject_id` 46 |
|---|---|
| Curriculum | 1 — BSIT, **inactive**, effective **2025–2026**, version “Board Resolution No. 76, series of 2020” |
| Catalog subject | 14 — IT 383A “Systems Integration and Architecture 2” |
| Definition code/title | IT 383A — **“Mobile Application Development and Emerging Technologies”** |
| Units | 3.0 |
| Hours | **2.0 lecture + 3.0 laboratory** |
| Document review | `EXTRACTED` (not `VERIFIED`) |
| Prerequisite review | `UNVERIFIED` |
| Source reference | `DOCX: table 6, row 7` |

**Conflicts:**

1. **Title conflict** — catalog says “Systems Integration and Architecture 2”;
   the imported curriculum definition says “Mobile Application Development and
   Emerging Technologies”. These are different subjects.
2. **Version/term conflict** — group term is AY 2024–2025; candidate curriculum is
   effective AY 2025–2026 and is inactive.
3. **Mixed components** — the candidate has both lecture and laboratory hours.
   `assessment_subject_classification()` deliberately throws for mixed components
   because the current formula accepts a single multiplier (`LEC 1.15` or `LAB 1.20`),
   not a split calculation.
4. **Unverified source** — the definition is only `EXTRACTED`, not `VERIFIED`.

**Why Accounting cannot assess:** the group mapping is NULL, and even if it were set
to 46, classification would fail on mixed LEC/LAB. PAOS V1 already exists at the
Department Head stage, but no financial assessment exists.

**Institutional decision needed:** confirm the correct 2024–2025 identity of IT 383A,
resolve the catalog/curriculum title conflict, and decide the mixed LEC/LAB policy
before any mapping or computation.

---

## 5. Confirmed vs missing data

### Confirmed (authoritative operational facts)

- Groups 12, 13, 21 exist in semester 5 (AY 2024–2025, 2nd Semester).
- All group `curriculum_subject_id` values are `NULL`.
- Group 12 and 13 have issued legacy assessments and issued fee obligations.
- Group 21 has a Department-Head-approved PAOS V1 but no assessment.
- Instructor rates are present: employee 13 = ₱740.00, employee 10 = ₱450.00.
- All members are enrolled and have active student users.
- Approvals are recorded exactly as listed above; no approval was modified.
- Migration 026 preserves the two existing assessment rows through its legacy branch.

### Missing

- A curriculum definition for AY 2024–2025.
- A curriculum row for IT 343A (subject 9) and CCNA 323 (subject 12).
- A verified, title-consistent definition for IT 383A (subject 14) in the correct term.
- Group-level curriculum mappings for all three groups.
- Verified student curriculum assignments for students 1 and 4.
- Verified curriculum-document status for any of the 52 curriculum subjects.
- A policy for mixed LEC/LAB subjects.
- An authorized revision path for issued assessments 1 and 6.

### Conflicting

| Conflict | Evidence | Consequence |
|---|---|---|
| IT 383A title | Catalog “Systems Integration and Architecture 2” vs definition “Mobile Application Development and Emerging Technologies” | Cannot choose an authoritative identity |
| IT 343A identity | Catalog “IT Electives” vs curriculum “IT 343 Multimedia Systems” and “IT 393 IT Electives” | Cannot choose a curriculum row |
| CCNA 323 identity | Catalog CCNA 323 vs curriculum NET 01/02/03 only | No defensible mapping |
| Term/version | Groups AY 2024–2025 vs curriculum effective 2025–2026 | Wrong version for the audited term |
| Mixed components | The candidate definitions for IT 343 and IT 383A carry 2.0 LEC + 3.0 LAB | Formula cannot classify without a policy decision |
| Source verification | 0 of 52 curriculum subjects verified | Mapping would rely on unverified data |

---

## 6. Curriculum source audit

| Item | Finding |
|---|---|
| Curriculums | 1 row only: `curriculum_id` 1, BSIT, inactive, AY 2025–2026 |
| Curriculum subjects | 52 rows, 52 definitions |
| Document review | 28 `EXTRACTED`, 24 `REVIEW_REQUIRED`, **0 `VERIFIED`** |
| Prerequisite review | **52 `UNVERIFIED`**, 0 verified |
| Applicable cohorts | 0 |
| Academic notes | 2, both `REVIEW_REQUIRED` (TOPCIT and DICT Diagnostic Exam notes) |
| Import provenance | 1 DOCX import, `BSIT-Curriculum-Revision-SY-2025-2026-Updated.docx`, parser 1.0.0, imported by employee 3 on 2026-11-30 |
| Import totals | 52 subjects, 155.0 units |
| 2024–2025 curriculum | **Absent** |

The import is traceable by source hash and identity hash, which is good provenance.
It is not, however, an approved 2024–2025 curriculum, and its review state does not
support using it as the basis for 2024–2025 financial obligations.

---

## 7. Student curriculum readiness

| Student | Profile | `curriculum_id` | Assignment status | Target | Notes |
|---|---|---:|---|---|---|
| 1 (`DEMO-STU-001`) | Exists | **NULL** | `UNVERIFIED` | Year 2, 2nd Semester | No admission AY, no evidence, standing `UNVERIFIED` |
| 4 (`223344`) | **Missing** | — | — | — | No profile row |

`student_subject_records` contains **0 rows**. There is therefore no verified
curriculum assignment or subject history with which to validate these petitioners
against a curriculum. The financial gate does not currently require a verified
student profile, but the academic workflow does, and an unverified assignment makes
any future eligibility or prerequisite check unreliable.

---

## 8. Financial computation readiness

### 8.1 Formula and safeguards (confirmed)

- Authoritative formula: `hourly rate × curriculum units × number of weeks × subject multiplier`.
- Multipliers: `LEC = 1.15`, `LAB = 1.20`.
- Integer-cent arithmetic with half-up rounding to the centavo.
- Deterministic remainder allocation: earlier students receive the extra centavo.
- `assessment_subject_classification()` requires a non-null `curriculum_subject_id`,
  non-null units, and non-null LEC/LAB hours.
- Empty, mixed, or unknown classification throws a domain exception.
- `save_group_assessment()` requires schema 26, a valid instructor, a positive rate,
  eligible members, and classification.
- `publish_group_assessment()` recalculates and requires an exact match with the
  saved draft, an unchanged rate/type/units, the same eligible-member count, and no
  existing issued fee assessment for any member.

### 8.2 Per-group computation readiness

| Group | Mapping | Definition hours | Classification | Issued assessment lock | Formula-ready now? |
|---|---|---|---|---|---|
| 12 | Missing | Missing | Cannot classify | Yes (assessment 1) | **No** |
| 13 | Missing | Missing | Cannot classify | Yes (assessment 6) | **No** |
| 21 | Missing; candidate 46 only | Candidate mixed 2 LEC + 3 LAB | Mixed → throws | No | **No** |

### 8.3 Production schema gate

Production is schema 24. `group_assessments` has no formula columns, and
`paos_document_versions` has no `approval_stage`/`assessment_preview_id`. The
Accounting view therefore displays:

> “The financial computation migration is not installed. Existing assessments
> remain available, but new formula-based assessments cannot be saved or published
> yet.”

This is the correct, safe behavior. It must not be “fixed” by inserting columns
manually; only the reviewed migrations may change the schema.

### 8.4 Legacy assessment preservation

| Group | Assessment | Rate basis | Amount | Status | Fee rows |
|---:|---|---|---:|---|---|
| 12 | 1 | hourly, 54.00 hrs | ₱39,960.00 | issued | 1 × ₱39,960.00 |
| 13 | 6 | hourly, 36.00 hrs | ₱16,200.00 | issued | 2 × ₱8,100.00 |

Migration 026’s check constraint has two branches. These rows satisfy the legacy
branch (`teaching_hours IS NOT NULL`, all new columns `NULL`), so the migration will
not fail on them and will not recalculate them. That is the intended preservation
behavior, but it also means these groups cannot be transitioned to the formula
without a separate authorized business decision.

### 8.5 Mixed LEC/LAB policy gap

The current formula stores **one** `subject_type` and **one** `subject_multiplier`
per assessment. A subject with both lecture and laboratory hours cannot be
represented. Four of the seven 3rd-year, 2nd-semester subjects in the imported
curriculum (IT 343, IT 353A, IT 373A, IT 383A) carry 2.0 LEC + 3.0 LAB, so this is
not a corner case: it is a normal shape of the curriculum. The policy options are
institutional, not technical:

1. Compute separate LEC and LAB components and sum them (requires a schema/UI
   change, e.g. component rows or a split calculation).
2. Declare one component authoritative for petitioned-subject charging (requires an
   explicit academic/Accounting rule and a recorded rationale).
3. Treat mixed subjects as out of scope for formula-based assessment (preserve
   legacy behavior).

No option is implemented in this phase.

---

## 9. Institutional decision register (pending authorized approval)

> These are **proposals for decision**, not decisions. No mapping below has been
> applied. The “proposed default” column records the safest non-destructive option
> and must be approved by the named authority before any data change.

| ID | Decision required | Affected | Authority | Proposed default if no decision |
|---|---|---|---|---|
| D1 | Which curriculum version governs AY 2024–2025 petitions? Provide the 2024–2025 BSIT curriculum or formally confirm that the 2025–2026 version applies retroactively. | 12, 13, 21 | Academic Head / Registrar / Dean, with Dept Head | Keep all three unmapped |
| D2 | What is the authoritative identity of “IT 343A IT Electives” for group 12, and which curriculum subject/units/hours apply? | 12 | Dept Head + Academic | Keep unmapped; preserve issued obligation |
| D3 | Is CCNA 323 equivalent to NET 01/02/03 or a legacy subject? Which units/hours apply? | 13 | Dept Head + Academic/Registrar | Keep unmapped; preserve issued obligation |
| D4 | Is IT 383A (2024–2025) “Systems Integration and Architecture 2” or “Mobile Application Development and Emerging Technologies”? | 21 | Dept Head + Academic | Keep unmapped |
| D5 | What is the charging policy for mixed LEC/LAB subjects: split computation, single authoritative component, or legacy preservation? | All future mixed subjects | Accounting + Academic | Do not compute mixed subjects |
| D6 | For groups 12 and 13, are the issued legacy assessments final historical obligations, or is a formal revision/cancellation authorized? | 12, 13 | Accounting + Campus Administration | Preserve; no recalculation |
| D7 | Who verifies and activates curriculum 1, and who assigns/verifies student curriculum assignments? | All | Academic/Registrar | Remain inactive/unverified |
| D8 | Should the 52 curriculum subjects be reviewed to `VERIFIED`, and by whom? | Curriculum | Academic | Remain unverified |

**Decision-record requirements:** each decision must name the authority, date, source
document/reference, affected group/subject, old value, new value, and the person who
applied it. Financial decisions additionally require Accounting sign-off.

---

## 10. Migration 025/026 readiness

### 10.1 Presence and versioning

| Migration | Lines | SHA-256 | Git status | Ledger insert |
|---|---:|---|---|---|
| `025_paos_accounting_approval_revisions.sql` | 23 | `53fe4b38dec7f782d2589bf69dd2d0824e308c6d1a1a3b780f9b811c17427cae` | **untracked** (`??`) | `schema_versions (25)` |
| `026_accounting_paos_subject_formula.sql` | 34 | `e9a438f203f4dfb06ef39ac06ae562519532a397c3da072f0d8d5453c72fe9ad` | **untracked** (`??`) | `schema_versions (26)` |

Both files carry review/maintenance warnings and contain no credentials or data
dumps. Both were applied successfully to the disposable clone in Phase 3 and the
clone remains at schema 26.

### 10.2 Production precondition checks (read-only)

| Precondition | Production state | Result |
|---|---|---|
| `group_assessments.CONSTRAINT_1` exists (legacy check) | Yes, `rate_amount > 0 AND teaching_hours > 0 …` | 026 can drop and replace it |
| `paos_document_versions.chk_paos_source` exists | Yes | 025 can drop and replace it |
| `uq_paos_stage`, `uq_paos_assessment` exist | Yes | 025 can drop them |
| Duplicate `(paos_id, approval_id)` for new unique index | None | 025 unique index is safe |
| Duplicate `(paos_id, assessment_preview_id)` | None | 025 unique index is safe |
| Existing assessment rows satisfy new constraint | Both have `teaching_hours` and null formula fields | 026 legacy branch passes |
| Existing PAOS version rows satisfy new source check | 1 row, stage 1, approval 44, no assessment | Passes |
| Foreign keys preserved | 82 in clone | No FK loss observed |

### 10.3 Source-control blockers

1. **Migrations 025/026 are not tracked by Git.** They are present on disk and
   versioned by filename/ledger, but they are not in the repository index. An
   authorized reviewer must add them. This audit did not stage or commit them.
2. **`current_schema.sql` drift.** The working-tree file includes the 025/026 objects
   and ledger rows 25/26, but it omits four production tables:
   `curriculum_document_imports`, `curriculum_applicable_cohorts`,
   `curriculum_academic_notes`, and `curriculum_subject_requirements`.
   It also omits ledger rows 23 and 24. The file has 39 `CREATE TABLE` statements
   versus 43 base tables in production and in the schema-26 clone.
   SHA-256: `9ed0bf4135a1fe53c17eb6a8d0378a19074db414cffc7070b28da8fccb693b40`.
3. **`MIGRATION_HISTORY.md` does not describe 025/026.** The migration history should
   be updated as part of source-control review.
4. **Ledger gaps are historical, not new.** Production and clone both lack ledger
   rows 3–7, 9, 14, and 18; this predates Phase 4 and is not a 025/026 defect, but it
   makes a “max(version)” check insufficient on its own. The migration runner must
   remain idempotent/ordered by filename.

**Do not use `current_schema.sql` as the sole provisioning source until it is
regenerated from a verified schema-26 database with data excluded and the ledger
rows reconciled.**

---

## 11. Risk register

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| Applying a mapping based on the wrong curriculum version | High without D1 | Incorrect financial obligation | Block mapping until D1/D2–D4 approved |
| Recalculating an issued assessment | Medium | Changes student obligations; legal/financial exposure | Preserve legacy rows; require D6 before any revision |
| Mixed LEC/LAB misclassification | High | Wrong multiplier/total | Implement D5 policy before any mixed-subject computation |
| Migration 025/026 applied without backup | Low if checklist followed | Irreversible DDL loss | Verified backup + clone rehearsal + maintenance window |
| `current_schema.sql` used to provision a new environment | Medium | Missing tables/ledger | Regenerate/reconcile before source-control review |
| Unverified curriculum used as authority | High if expedited | Academic/financial inconsistency | Require document review to `VERIFIED` (D8) |
| Student profile gaps hide eligibility problems | High | Wrong member counts/shares | Assign/verify profiles (D7) before publishing |
| Partial migration leaves schema inconsistent | Low | Broken Accounting view | Apply 025 then 026 atomically per maintenance runbook; verify schema 26 |
| PAOS revision collision on unique indexes | Low | Generation failure | Pre-check duplicates (none found); keep append-only revision flow |

---

## 12. Production deployment checklist (not executed)

### Prerequisites

- [ ] D1–D8 decided and recorded by the named authorities.
- [ ] 2024–2025 curriculum (or retroactivity decision) available and document-reviewed.
- [ ] Groups 12/13/21 mapped only after approval, or explicitly left unmapped.
- [ ] Mixed LEC/LAB policy implemented or explicitly deferred.
- [ ] Issued-assessment preservation/revision decision recorded.
- [ ] Student curriculum assignments completed and verified.
- [ ] `current_schema.sql` reconciled and Migrations 025/026 tracked in Git.
- [ ] Fresh verified backup with checksum recorded.
- [ ] Maintenance window and rollback owner assigned.

### Ordered steps (only after approval)

1. Put the application in maintenance/read-only mode.
2. Take a full backup; record SHA-256 and size; restore-test it.
3. Apply Migration **025** only; verify ledger 25, indexes, generated columns, and
   `chk_paos_source`.
4. Apply Migration **026** only; verify ledger 26, five formula columns, modified
   `teaching_hours`, and `chk_group_assessment_computation`.
5. Verify existing assessment 1 and 6 rows are unchanged (amounts, counts, status).
6. Verify existing PAOS version 1 and approvals 1–9 are unchanged.
7. Run `tests/test_paos_financial_computation.php`.
8. Run the isolated full-workflow regression and browser acceptance suite.
9. Confirm Accounting shows the formula UI (not the migration warning) and that
   unmapped/mixed subjects still show the correct blocker.
10. Exit maintenance mode; monitor audit logs and PAOS/assessment counts.

### Rollback

- Restore the verified backup if either migration fails or any existing row changes.
- Do not attempt ad-hoc column drops on production; the backup is the rollback.

---

## 13. Files inspected

**Documentation**

- `docs/PAOS_FINANCIAL_COMPUTATION_READINESS_REPORT.md`
- `docs/PAOS_DATA_MAPPING_AND_BACKFILL_READINESS.md`
- `docs/PAOS_FINAL_IMPLEMENTATION_STATUS.md`
- `docs/PAOS_FINAL_REGRESSION_AND_DEPLOYMENT_READINESS.md`
- `docs/PAOS_MIGRATION_025_READINESS_REPORT.md`
- `docs/PAOS_FINANCIAL_COMPUTATION_IMPLEMENTATION_REPORT.md`
- `docs/PAOS_ACCOUNTING_LIVE_BROWSER_REVIEW.md`
- `docs/PHASE_5_3_BSIT_CURRICULUM_ACTIVATION_READINESS.md`
- `assets/database/curriculum/BSIT_CURRICULUM_2025_2026.csv`
- `assets/database/curriculum/BSIT_CURRICULUM_VALIDATION_REPORT.md`

**Application**

- `app/group_accounting.php`
- `app/accounting_assessment_view.php`
- `app/paos.php`
- `app/paos_pdf.php`
- `app/config.php`
- `app/curriculum_management.php`
- `app/curriculum_document_import_service.php`
- `app/petitions.php`

**Database**

- `assets/database/migrations/019` through `026` (inspection)
- `assets/database/schema/current_schema.sql`
- `assets/database/documentation/MIGRATION_HISTORY.md`
- Production tables: `petition_groups`, `petition_group_members`, `petitions`,
  `students`, `users`, `student_academic_profiles`, `student_term_enrollments`,
  `subjects`, `subject_programs`, `subject_offerings`, `semesters`, `curriculums`,
  `curriculum_subjects`, `curriculum_subject_definitions`,
  `curriculum_subject_requirements`, `curriculum_document_imports`,
  `curriculum_applicable_cohorts`, `curriculum_academic_notes`,
  `petition_approvals`, `group_assessments`, `fee_assessments`,
  `paos_documents`, `paos_document_versions`, `faculty_profiles`, `employees`,
  `schema_versions`

**Tests / evidence**

- `tests/test_paos_financial_computation.php`
- `tests/test_paos_full_workflow_regression.php`
- `docs/screenshots/paos_financial_readiness/` (Phase 3 evidence, referenced only)

---

## 14. Files modified

| File | Change |
|---|---|
| `docs/PAOS_PHASE_4_CURRICULUM_MAPPING_READINESS.md` | **New** — this report |

No application code, migration, schema, curriculum, student, approval, assessment,
fee, or PAOS record was modified. Migrations 025/026 were not applied to production.

---

## 15. Tests and results

| Check | Command / method | Result |
|---|---|---|
| Formula regression | `/opt/lampp/bin/php tests/test_paos_financial_computation.php` | **PASS**, exit 0 |
| PHP syntax — accounting | `php -l app/group_accounting.php` | No syntax errors |
| PHP syntax — view | `php -l app/accounting_assessment_view.php` | No syntax errors |
| PHP syntax — PAOS | `php -l app/paos.php` | No syntax errors |
| PHP syntax — PDF | `php -l app/paos_pdf.php` | No syntax errors |
| Production schema | `SELECT MAX(version) FROM schema_versions` | **24** |
| Production record counts | PAOS/approvals/assessments query | 1 doc, 1 version, 9 approvals, 2 group assessments, 3 fee assessments — unchanged |
| Clone schema | `SELECT MAX(version)` on `paos_fin_fed75325a4` | **26** |
| Clone formula columns | `information_schema.columns` | All five present |
| Clone foreign keys | `information_schema.referential_constraints` | **82** |
| Migration checksums | `sha256sum` | Recorded in §10.1 |
| Backup integrity | `sha256sum` | `a76e09fb…863921` |

The formula test covers LEC/LAB totals, half-up rounding, deterministic cent
allocation, zero/invalid inputs, classification guards (missing, mixed, unknown),
PAOS financial snapshot/text, and synthetic PDF generation.

No browser test was run in Phase 4. Phase 3’s 28/28 Firefox BiDi acceptance checks
and identical PDF hashes remain the latest browser evidence.

---

## 16. Blockers

1. **No authoritative 2024–2025 curriculum.** Only an inactive 2025–2026 BSIT
   curriculum exists.
2. **Groups 12/13/21 have no group curriculum mapping**, and the only subject-level
   candidate (group 21) conflicts in title and mixes LEC/LAB.
3. **No verified student curriculum assignments.** One profile is unverified/NULL;
   one student has no profile; zero subject records exist.
4. **Issued assessments 1 and 6 are locked.** A formula transition needs an
   authorized revision/preservation decision.
5. **Mixed LEC/LAB policy is undefined** and the formula cannot represent it.
6. **Migrations 025/026 are untracked**, and `current_schema.sql` is not a faithful
   schema-26 snapshot.
7. **Curriculum document review is incomplete** (0/52 verified).

---

## 17. Next implementation steps

1. **Academic decision meeting (D1–D4, D8).** Produce a signed mapping decision per
   group with source references. Do not edit data during the meeting.
2. **Accounting decision (D5, D6).** Choose the mixed LEC/LAB policy and the
   issued-assessment treatment. Document it in the financial policy record.
3. **Registrar/Academic action (D7).** Create/verify `student_academic_profiles` and
   any `student_subject_records` needed for eligibility.
4. **Data-entry implementation (after approval only).** Apply approved mappings,
   curriculum identity corrections, and classifications through audited application
   paths — never by direct SQL on production.
5. **Mixed LEC/LAB implementation (if option 1 chosen).** Add component-level
   calculation and UI, with a new reviewed migration; do not overload
   `subject_type`.
6. **Source-control hygiene.** Add 025/026, regenerate/reconcile
   `current_schema.sql` from a verified schema-26 database, and update
   `MIGRATION_HISTORY.md`.
7. **Rehearse on a fresh clone** from a new production backup, run the full test and
   browser suites, then execute the deployment checklist in §12.
8. **Post-deployment verification.** Confirm schema 26, unchanged legacy
   assessments/PAOS/approvals, correct blocker messages for unmapped groups, and
   correct formula results only for approved, verified subjects.

---

## 18. Final status

| Dimension | Status |
|---|---|
| Phase 4 audit | **Complete** — all three groups and migration state audited |
| Curriculum mapping | **Blocked** — pending D1–D4 and verified source data |
| Student curriculum assignment | **Blocked** — pending D7 |
| Mixed LEC/LAB computation | **Blocked** — pending D5 |
| Legacy assessment transition | **Blocked** — pending D6 |
| Migration 025/026 technical readiness | **Ready on clone; not source-controlled** |
| Production deployment | **BLOCKED — NOT READY** |

**Final status: Partial (audit complete; production mapping and deployment blocked).**

Production remains at schema **24** with its original PAOS, approval, assessment,
and fee records. No academic or financial data was changed.

---

*Prepared from read-only production queries and the disposable schema-26 clone on
2026-12-01. All proposed mappings and defaults in §9 are pending authorized
institutional approval and are not authoritative.*
