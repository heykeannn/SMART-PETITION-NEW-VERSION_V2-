# PAOS Phase 6 — Academic Mapping Resolution Preparation and Accounting Readiness

**Date:** 2026-12-01  
**Environment:** `/opt/lampp/htdocs/SMART-PETITION-BACKUP` (Linux, XAMPP MariaDB 10.11.19)  
**Production database:** `evsu_petition_system`, schema version **24** — not migrated, not modified  
**Comparison database:** `paos_fin_fed75325a4`, verified schema version **26** clone  
**Final status:** **Partial** — the decision package and technical verification are complete; production Accounting enablement remains blocked by unresolved institutional decisions and unverified academic data.

---

## 1. Executive summary

Phase 6 prepared the academic mapping and Accounting readiness decision package. It did not resolve any mapping, apply any migration, or modify any production record.

Key results:

- **No production changes.** Pre/post `CHECKSUM TABLE` fingerprints are identical for 15 academic, financial, approval, PAOS, and student tables. Production remains at schema **24**, with 7 petitions, 5 groups, 2 group assessments, 3 fee assessments, 9 approvals, 3 students, 1 PAOS document, and 1 PAOS version.
- **Accounting is still closed on production** for every new formula assessment. `assessment_computation_schema_ready()` returns `false` because `group_assessments` lacks `curriculum_units`, `number_of_weeks`, `subject_type`, `subject_multiplier`, and `unrounded_total`. Existing issued assessments remain readable.
- **Migrations 025 and 026 match the Phase 5 validated checksums exactly** and remain untracked (`??`). They are not recorded in the active schema ledger. The schema-26 clone has the 025 and 026 ledger rows; production does not.
- **Groups 12, 13, and 21 still have `curriculum_subject_id = NULL`.** No mapping was assigned. Group 21 has one code-matching candidate, but there is a **direct title conflict** between the operational catalog (`Systems Integration and Architecture 2`) and the only available curriculum source (`Mobile Application Development and Emerging Technologies`), plus a term mismatch, an unresolved `IT 383` requisite, unverified prerequisite data, and mixed 2.0 LEC + 3.0 LAB hours.
- **Even on the schema-26 clone, all three groups remain blocked**: the mapping gate rejects groups 12 and 13, the mixed LEC/LAB gate rejects candidate 46 for group 21, and the instructor-eligibility gate rejects group 21's assigned instructor once qualification data exists.
- **The two issued assessments are immutable under the current lifecycle.** `save_group_assessment()` refuses to change an `issued` assessment, and `publish_group_assessment()` refuses to issue a new one when the petitioners already hold issued fee assessments. Groups 12 and 13 therefore cannot be recalculated without an authorized revision policy that does not exist today.
- **Students 1 and 4 are not academically ready.** Student 1 has a profile row with `curriculum_id = NULL`, `admission_academic_year = NULL`, and `curriculum_assignment_status = UNVERIFIED`. Student 4 has no profile row. Student 1's target term is set (Year 2, 2nd Semester); student 4 has no target term.
- **The verification workflow exists but is unusable in this environment** because `ACADEMIC_FOUNDATION_VERIFIER_ROLES` is empty, no applicable cohort is verified, the only curriculum is inactive, and there are 0 academic proofs and 0 student subject records.
- **Validation passed** for the financial/PAOS/PDF regression, the isolated 026 constraint test, the 025→026 restore test, and the 29-assertion student eligibility test. PHP lint passed for all inspected PHP files.

The decision package is complete, but Accounting cannot be enabled for these groups until the institutional decisions in Section 10 are made and the prerequisite data is verified and recorded.

---

## 2. Task overview and scope

### 2.1 Objective

Continue from Phase 5 by:

1. Reusing the Phase 4 and Phase 5 findings instead of repeating completed schema comparisons.
2. Auditing Groups 12, 13, and 21 against all available authoritative academic evidence.
3. Producing a structured academic mapping decision matrix, with every candidate explicitly marked **unapproved**.
4. Documenting the mixed lecture/laboratory multiplier conflict without implementing a combined rule.
5. Determining the exact student academic verification steps required before eligibility can be trusted.
6. Verifying Migration 025/026 integrity, Git state, and the eventual reviewed source-control file set.
7. Performing read-only and isolated validation.
8. Producing this report.

### 2.2 In scope

- Read-only inspection of production academic, petition, approval, assessment, PAOS, and student data.
- Review of `docs/PAOS_PHASE_4_CURRICULUM_MAPPING_READINESS.md`, `docs/PAOS_PHASE_5_SOURCE_AND_ACADEMIC_READINESS.md`, and `docs/PAOS_FINANCIAL_COMPUTATION_READINESS_REPORT.md`.
- Review of the only curriculum source artifact in the repository (`BSIT_CURRICULUM_2025_2026.csv` and its DOCX fixture).
- Read-only Accounting gate checks against production and the schema-26 clone.
- Isolated regression tests in disposable databases.
- Checksums, Git status, and release-file inventory.
- This report.

### 2.3 Explicitly out of scope / not performed

- No production migration, DDL, or data change.
- No `curriculum_subject_id` assignment, directly or by script.
- No invented curriculum subject, title, unit, hour, or prerequisite.
- No curriculum activation, cohort verification, or student assignment.
- No change to any issued assessment, fee assessment, approval, PAOS document, or PDF.
- No PAOS regeneration and no control-number change.
- No implementation of a mixed LEC/LAB multiplier.
- No edit to Migrations 025 or 026.
- No `git add`, `commit`, `push`, reset, clean, or other destructive Git operation.
- No credential, backup, upload, screenshot, or private student-data publication.

---

## 3. Safeguards observed

| Safeguard | Evidence |
|---|---|
| Production schema unchanged | `schema_versions` maximum remains **24**; 025/026 rows absent |
| Production data unchanged | `CHECKSUM TABLE` pre/post identical for `petition_groups`, `petitions`, `group_assessments`, `fee_assessments`, `petition_approvals`, `payments`, `paos_documents`, `paos_document_versions`, `student_academic_profiles`, `students`, `curriculum_subjects`, `curriculums`, `academic_proofs`, `student_subject_records`, `curriculum_applicable_cohorts` |
| No audit-producing writes | Production access was read-only (`SELECT` only). The one write attempt was a deliberate, rejected `save_group_assessment()` call against the disposable schema-26 clone; it rolled back, and the clone's Group 21 assessment count stayed 0 |
| Migration sources unchanged | 025 SHA-256 `53fe4b38…c17427cae`, 026 `e9a438f2…72fe9ad`, both identical to Phase 5 |
| No mapping performed | All three `petition_groups.curriculum_subject_id` values re-read as `NULL` |
| Issued assessments preserved | Assessment 1 total `39,960.00` and assessment 6 total `16,200.00` unchanged; status remains `issued` |
| PAOS preserved | Version 1 file still `139,803` bytes, SHA-256 `005c365c…002828d`, control `EVSU-PAOS-2026-000001` |
| Disposable work only | Tests ran in fresh databases; the restore-test database was dropped by the test; the temporary dump produced by the test was deleted after its hash was recorded |
| No destructive Git action | `git status` reviewed only; nothing staged or committed |

---

## 4. Current system state

### 4.1 Production totals

| Item | Value |
|---|---:|
| Schema version | 24 |
| Tables | 43 |
| Active ledger versions | `1,2,8,10,11,12,13,15,16,17,19,20,21,22,23,24` |
| Petitions | 7 |
| Petition groups | 5 |
| Group assessments | 2 (both `issued`) |
| Fee assessments | 3 (all `issued`) |
| Petition approvals | 9 |
| Students | 3 |
| PAOS documents | 1 |
| PAOS versions | 1 |

Versions 3, 9, 14, and 18 are absent from the ledger. Versions 3 and 18 were previously identified as object-present/ledger-absent and remain unverified; Phase 6 did not attempt to resolve them because doing so requires a maintenance decision, not an inspection.

### 4.2 Schema-26 comparison

The clone `paos_fin_fed75325a4` is the authoritative schema-26 target established in Phase 5. Its final diff against the corrected canonical schema was zero. Phase 6 confirmed the specific deltas that 025/026 introduce:

| Object | Production (schema 24) | Schema-26 clone |
|---|---|---|
| `group_assessments` | 13 columns; no formula snapshot fields | 18 columns; adds `curriculum_units`, `number_of_weeks`, `subject_type`, `subject_multiplier`, `unrounded_total` |
| `paos_document_versions` | 15 columns; no revision indexes | 17 columns; adds generated `approval_stage` and `assessment_preview_id` |
| Ledger | maximum 24 | includes 25 and 26 |
| `assessment_computation_schema_ready()` | `false` | `true` |

The production table/column counts for 023/024 objects already match the clone because ledger versions 23 and 24 are applied. Only the 025/026 deltas remain.

### 4.3 Academic data state

| Item | Value |
|---|---|
| Curriculums | 1 — ID 1, program 1, “Bachelor of Science in Information Technology Curriculum”, Board Resolution No. 76 s. 2020, effective 2025–2026, `is_active = 0` |
| Curriculum subjects | 52 — 28 `EXTRACTED`, 24 `REVIEW_REQUIRED`; 52/52 prerequisite verification `UNVERIFIED` |
| Curriculum requirements | 52 `REVIEW_REQUIRED` — 50 `ambiguous`, 2 `special` |
| Prerequisite edges | 0 |
| Document imports | 1 — `BSIT-Curriculum-Revision-SY-2025-2026-Updated.docx`, 52 subjects, 155 units, SHA-256 `da383707…dccf553` |
| Academic notes | 2 unresolved — TOPCIT Proficiency Exam, DICT Diagnostic Exam |
| Applicable cohorts | 0 |
| Academic proofs | 0 |
| Student subject records | 0 |
| Student academic profiles | 1 — student 1 only |
| Verifier roles | `ACADEMIC_FOUNDATION_VERIFIER_ROLES` empty |

### 4.4 Authoritative curriculum evidence available

| Evidence | Scope | Status |
|---|---|---|
| `BSIT_CURRICULUM_2025_2026.csv` | SY 2025–2026 BSIT checklist, 52 subjects, 155 units | User-supplied source; not independently authenticated; curriculum **inactive** |
| `BSIT-Curriculum-Revision-SY-2025-2026-Updated.docx` | Same source document | SHA-256 `da383707…dccf553`; matches the recorded import hash |
| `subjects` table | Operational subject catalog | Not a curriculum authority; used by petitions and groups |
| `subject_offerings` | Petition-open term flags | Operational, not academic authority; confirms only that the subjects were open for petitions in AY 2024–2025 |
| AY 2024–2025 curriculum document | None | **Not present** in the repository or database |

There is **no AY 2024–2025 curriculum source** in the project. The only curriculum is effective SY 2025–2026 and inactive, while all three groups belong to AY 2024–2025, 2nd Semester (`semester_id 5`).

### 4.5 Offering evidence for the affected subjects

| Subject | Code | AY / Semester offered | Mode |
|---|---|---|---|
| 9 | IT 343A | 2024–2025, 2nd Semester | Petition-open, not regular |
| 10 | IT 343 | 2024–2025, 2nd Semester | Petition-open, not regular |
| 12 | CCNA 323 | 2024–2025, 2nd Semester | Petition-open, not regular |
| 13 | IT 383 | 2024–2025, 2nd Semester | Petition-open, not regular |
| 14 | IT 383A | 2024–2025, 2nd Semester | Petition-open, not regular |
| 21 | IT 393 | 2024–2025, **1st** Semester | Petition-open, not regular |

The offering table proves the subjects were petition-open in the group term. It does **not** prove curriculum identity, unit weight, lecture/laboratory split, or curriculum version. In particular, IT 343 and IT 343A were both offered in the same term, which weighs against treating them as the same subject without an explicit academic decision.

---

## 5. Academic mapping decision matrix

All candidates below are **unapproved**. “Candidate” means “a record that could be proposed to academic authority”, not “a likely answer”.

### 5.1 Summary matrix

| Group | Confirmed academic information | Missing or conflicting information | Available authoritative evidence | Unapproved candidate(s) | Required decision | Effect on existing PAOS records | Accounting readiness |
|---|---|---|---|---|---|---|---|
| **12** — IT 343A “IT Electives” | Subject 9, 3.0 units, dept 1, AY 2024–2025 2nd Sem, petition-open; curriculum ID `NULL`; instructor 13 at ₱740.00/h; DH approval only; assessment 1 issued ₱39,960.00; fee assessment 3 issued | No `curriculum_subjects` row for subject 9 or code IT 343A. Title “IT Electives” matches IT 393 but code differs. Code prefix matches IT 343 but title differs. No 2024–2025 curriculum. | Operational catalog + offering only. The 2025–2026 source has IT 343 (Multimedia Systems, 2 LEC + 3 LAB, `REVIEW_REQUIRED`) and IT 393 (IT Electives, 3 LEC + 0 LAB, `REVIEW_REQUIRED`). | CS 42 (IT 343) — code-prefix match, title conflict, mixed hours. CS 47 (IT 393) — title match, code conflict, offered 1st Sem. **Neither approved.** | Confirm whether IT 343A is a distinct legacy subject; if so, supply its authoritative 2024–2025 definition, or authorize a documented equivalence to IT 343 or IT 393. | None today (no PAOS). Assessment 1 is issued and cannot be recalculated or re-published under the current lifecycle. | **Blocked** — no mapping; production schema gate; issued assessment lock. |
| **13** — CCNA 323 “Connecting Networks” | Subject 12, 3.0 units, dept 1, AY 2024–2025 2nd Sem, petition-open; curriculum ID `NULL`; instructor 10 at ₱450.00/h; all five approvals; assessment 6 issued ₱16,200.00; fee assessments 4 and 5 issued ₱8,100.00 each | No code or title match anywhere in the 2025–2026 curriculum or DB. No 2024–2025 curriculum. NET 01/02/03 are related networking subjects but distinct codes and titles. | Operational catalog + offering only. | **None identified.** Forcing NET 01, NET 02, NET 03, or any other row would invent identity. | Provide the authoritative 2024–2025 CCNA 323 definition, or an authorized equivalence decision with units and LEC/LAB hours. | None today (no PAOS). Assessment 6 is issued; fee obligations are issued and immutable under current rules. | **Blocked** — no mapping; production schema gate; issued assessment lock. |
| **21** — IT 383A “Systems Integration and Architecture 2” | Subject 14, 3.0 units, dept 1, AY 2024–2025 2nd Sem, petition-open; curriculum ID `NULL`; instructor 13 at ₱740.00/h; DH approval; PAOS V1 `EVSU-PAOS-2026-000001`; no assessment | Code matches CS 46, but CS 46's definition title is “Mobile Application Development and Emerging Technologies”. The catalog title is “Systems Integration and Architecture 2”. Curriculum is 2025–2026, inactive. Requirement `IT 383` is `ambiguous` / `REVIEW_REQUIRED`. Prerequisites unverified. Mixed 2.0 LEC + 3.0 LAB. | 2025–2026 CSV row IT 383A — title “Mobile Application Development and Emerging Technologies”, 3 units, 2 LEC + 3 LAB, prerequisite IT 383, `VERIFIED_WITH_PREREQUISITES` in the CSV, but DB review state is `EXTRACTED` / `UNVERIFIED`. | CS 46 only — code match, **title conflict**, term mismatch, unverified, mixed hours. **Not approved.** | Determine which title/version is authoritative for IT 383A in AY 2024–2025; confirm whether CS 46 is the same subject; approve or reject CS 46; resolve the `IT 383` requisite; confirm mixed-hour treatment. | PAOS V1 snapshot has `finance: null` and no assessment. Mapping or assessment later must append a new PAOS version; V1 PDF must not be regenerated or altered. | **Blocked** — mapping unresolved; mixed LEC/LAB gate; instructor-qualification gate on a data-complete environment. |

### 5.2 Decision matrix fields explained

The seven required dimensions are represented in the summary table as follows:

1. **Existing academic information** — confirmed operational facts from `subjects`, `subject_offerings`, `petition_groups`, `semesters`, `faculty_profiles`.
2. **Missing or conflicting information** — exact absent rows and code/title/term conflicts.
3. **Available authoritative evidence** — the only curriculum artifact and its verification state.
4. **Proposed mapping candidates** — every candidate is labelled **unapproved**; no candidate was written to the database.
5. **Required decisions** — the institutional question that must be answered before any mapping.
6. **Possible effects on existing PAOS records** — whether an issued artifact exists and what must be preserved.
7. **Accounting assessment readiness** — the gate that currently blocks the group.

---

## 6. Group-specific issues

### 6.1 Group 12 — IT 343A “IT Electives”

**Confirmed**

| Field | Value |
|---|---|
| Group | 12, `EVSU-G-16031CE92A24` |
| Subject | 9 — IT 343A, “IT Electives”, 3.0 units, department 1 |
| Term | AY 2024–2025, 2nd Semester (`semester_id 5`) |
| Status | `under_review` |
| Curriculum subject | `NULL` |
| Members | 1 — petition 11, student 4 (`223344`), enrolled, declared grade 5.00 |
| Instructor | Employee 13, “Apas Miro Pol”, ₱740.00/h |
| Approvals | Department Head only, 2026-11-24 18:49:48 |
| Assessment | ID 1, hourly, 740.00 × 54.00 hours = ₱39,960.00, 1 student, `issued` |
| Fee assessment | ID 3, petition 11, revision 1, ₱39,960.00, `issued` |
| PAOS | None |

**Academic conflict**

- There is no `curriculum_subjects` row whose `subject_id` is 9 and no row whose definition code is `IT 343A`.
- CS 42 is `IT 343` “Multimedia Systems” — shares the numeric prefix but not the code or title, has 2.0 LEC + 3.0 LAB, `REVIEW_REQUIRED`.
- CS 47 is `IT 393` “IT Electives” — matches the *title* exactly, but the code differs and the subject was offered in AY 2024–2025 **1st** Semester, not 2nd.
- IT 343 and IT 343A were both petition-open in the same term, so the `A` suffix appears to be a distinct catalog identifier rather than a typo.

**Why no mapping was made**

Choosing CS 42 would silently change the subject title to “Multimedia Systems”. Choosing CS 47 would silently change the code to IT 393 and move the term. Both are identity changes that only academic authority can approve.

### 6.2 Group 13 — CCNA 323 “Connecting Networks”

**Confirmed**

| Field | Value |
|---|---|
| Group | 13, `EVSU-G-CC81B00DDB03` |
| Subject | 12 — CCNA 323, “Connecting Networks”, 3.0 units, department 1 |
| Term | AY 2024–2025, 2nd Semester |
| Status | `approved` |
| Curriculum subject | `NULL` |
| Members | 2 — petitions 12 and 13, students 1 and 4, both enrolled |
| Instructor | Employee 10, “Edward Bertulfo”, ₱450.00/h |
| Approvals | All five: DH, Accounting, Campus Director, VPAA, University President |
| Assessment | ID 6, hourly, 450.00 × 36.00 hours = ₱16,200.00, 2 students, `issued` |
| Fee assessments | IDs 4 and 5, ₱8,100.00 each, `issued` |
| PAOS | None |

**Academic conflict**

- No code or title match exists in the 2025–2026 curriculum.
- NET 01, NET 02, and NET 03 are the nearest networking subjects, but each has a different code, title, year level, and semester. Substituting any of them would fabricate identity.
- No 2024–2025 curriculum source exists.

**Why no mapping was made**

There is no evidence-backed candidate at all. The only honest output is “no candidate identified”.

### 6.3 Group 21 — IT 383A and the candidate title conflict

**Confirmed**

| Field | Value |
|---|---|
| Group | 21, `EVSU-G-07F6604187CF` |
| Subject | 14 — IT 383A, “Systems Integration and Architecture 2”, 3.0 units, department 1 |
| Term | AY 2024–2025, 2nd Semester |
| Status | `under_review` |
| Curriculum subject | `NULL` |
| Members | 2 — petitions 20 and 21, students 1 and 4, both enrolled |
| Instructor | Employee 13, “Apas Miro Pol”, ₱740.00/h |
| Approvals | Department Head only, 2026-11-26 18:24:05 |
| Assessment | None |
| PAOS | Document 1, control `EVSU-PAOS-2026-000001`, current version 1, `in_progress` |
| PAOS version 1 | Workflow stage 1, approval 44, actor “Demo Department Head”, `finance: null`, 139,803 bytes, SHA-256 `005c365c…002828d` |

**The conflict**

The only code-matching curriculum row is `curriculum_subject_id 46`:

| Attribute | Operational catalog | Curriculum definition (CS 46) | Assessment |
|---|---|---|---|
| Code | IT 383A | IT 383A | Match |
| Title | Systems Integration and Architecture 2 | **Mobile Application Development and Emerging Technologies** | **Direct conflict** |
| Units | 3.0 | 3.0 | Match |
| Hours | Not recorded in `subjects` | 2.0 LEC + 3.0 LAB | Mixed |
| Year / semester | — | 3rd Year, 2nd Semester | Compatible with term |
| Curriculum | — | ID 1, effective 2025–2026, **inactive** | Term mismatch (group is 2024–2025) |
| Document review | — | `EXTRACTED` | Not reviewed |
| Prerequisite verification | — | `UNVERIFIED` | Not verified |
| Requirement | — | “IT 383”, kind `ambiguous`, `REVIEW_REQUIRED` | Unresolved |
| Source | — | `DOCX: table 6, row 7` | Single user-supplied source |

The 2025–2026 CSV row for IT 383A reads: `IT 383A, Mobile Application Development and Emerging Technologies, 3, 2, 3, 3, 2nd Semester, required, IT 383`. The operational catalog instead calls subject 14 “Systems Integration and Architecture 2”.

This is not a formatting difference. The two names describe different courses. Resolving it requires academic authority to state which title applies to the 2024–2025 offering and whether CS 46 is the same subject or a later curriculum replacement.

**Additional blockers for CS 46**

1. **Curriculum inactive** — `curriculums.is_active = 0`; `curriculum_is_applicable_for_program(1, 1)` is `false`.
2. **No applicable cohort** — `curriculum_applicable_cohorts` has 0 rows, so no student admission year is mapped.
3. **Activation issues** — `curriculum_activation_issues(1)` returns 2: “No verified admission cohort is mapped to this curriculum” and “Curriculum level academic notes still require review.”
4. **Unreviewed identity** — `document_review_status = EXTRACTED`, not reviewed; `prerequisite_verification_status = UNVERIFIED`.
5. **Ambiguous requisite** — the only requirement text is “IT 383”, marked ambiguous, with no verified prerequisite edge.
6. **Mixed hours** — 2.0 LEC + 3.0 LAB, which the classification function refuses by design.

**PAOS effect**

Group 21's PAOS V1 contains **no financial snapshot** (`finance: null`) and no `group_assessment_id`. That is consistent with the absence of an Accounting assessment. Any future assessment would create a new PAOS version under the 025 revision model; V1 must remain byte-identical and its control number must not change.

---

## 7. Mixed LEC/LAB policy questions

### 7.1 Current enforced contract

`app/group_accounting.php` implements:

```text
assessment_subject_multiplier('LEC') = 115 hundredths = 1.15
assessment_subject_multiplier('LAB') = 120 hundredths = 1.20
assessment_subject_classification():
  lecture > 0 and laboratory = 0  -> LEC
  laboratory > 0 and lecture = 0  -> LAB
  lecture > 0 and laboratory > 0  -> throw "This curriculum subject has both
                                          lecture and laboratory components.
                                          Accounting clarification is required
                                          before choosing a multiplier."
  otherwise                       -> throw "classification is unknown"
```

`assessment_total()` then computes exactly:

```text
total = rate × units × weeks × multiplier
```

with integer-scaled arithmetic and half-up rounding to the cent. `number_of_weeks` is a per-assessment input validated as a positive whole number; **no institutional default week count exists** in code, configuration, or documentation.

### 7.2 Migration 026 hard-codes the same rule

Migration 026's `chk_group_assessment_computation` check permits a formula row only when:

```sql
subject_type IN ('LEC','LAB')
AND subject_multiplier = CASE subject_type WHEN 'LEC' THEN 1.15 WHEN 'LAB' THEN 1.20 END
```

Consequences:

- A blended multiplier (for example 1.18) **cannot be stored** under the validated 026 constraint.
- A new `subject_type` such as `MIXED` **cannot be stored**.
- Any policy change therefore requires a **new reviewed migration (for example 027)** plus re-validation. Migration 026 must not be edited in place, because it has already been validated and its checksum is part of the release evidence.

### 7.3 Alternative approaches requiring an authorized decision

None of these is implemented. Amounts use 18 weeks and the confirmed group rate only to show arithmetic scale; they are **illustrations, not proposals or approved amounts**.

| Option | Rule | Group 12 / 21 arithmetic (₱740 × 3 units × 18 weeks) | Group 13 arithmetic (₱450 × 3 × 18) | Requires |
|---|---|---:|---:|---|
| **A. Hour-weighted blend** | `(LEC_h × 1.15 + LAB_h × 1.20) / (LEC_h + LAB_h)` | 2/3 split → 1.18 → ₱47,152.80 | same rule → ₱28,674.00 | Accounting formula decision + migration 027 |
| **B. Dominant component** | Use the multiplier of the component with more hours | LAB (3 > 2) → 1.20 → ₱47,952.00 | LAB → 1.20 → ₱29,160.00 | Accounting rule defining “dominant” and ties |
| **C. Separate component bases** | Compute lecture and laboratory portions separately, then sum | Depends on unit split; proportional split reproduces Option A | Same dependency | Unit-split rule + migration 027 |
| **D. Fixed mixed multiplier** | Institution sets one value for all mixed subjects | Depends on value | Depends on value | Explicit Accounting value + migration 027 |
| **E. Presence rule** | Treat any subject with laboratory hours as LAB | LAB → 1.20 → ₱47,952.00 | LAB → 1.20 → ₱29,160.00 | Explicit rule that laboratory presence dominates |

**Arithmetic check for Option A:** `(2 × 1.15 + 3 × 1.20) / 5 = (2.30 + 3.60) / 5 = 1.18`. Group 12/21 base `39,960 × 1.18 = 47,152.80`. Group 13 base `24,300 × 1.18 = 28,674.00`.

### 7.4 Policy questions for Accounting and Academic Affairs

1. Is a mixed LEC/LAB subject assessed as one subject or as two components?
2. If blended, is the blend weighted by contact hours, by units, or by a fixed factor?
3. If component-based, how are the 3.0 units split between lecture and laboratory?
4. Does the multiplier apply to the full unit weight or only to the contact-hour portion?
5. What is the authoritative number of weeks for a 2nd-semester assessment?
6. Does the answer differ for legacy AY 2024–2025 groups versus new terms?
7. If the rule changes, is a new migration acceptable, or must the formula remain LEC/LAB only and mixed subjects be excluded from Accounting?

Until questions 1–3 are answered, no mixed subject can be classified, and no blended value may be encoded.

---

## 8. Student academic verification requirements

### 8.1 Current student state

| Student | Program / Year | Profile row | Curriculum | Admission AY | Assignment status | Target term | Standing |
|---|---|---|---|---|---|---|---|
| 1 (`DEMO-STU-001`) | BSIT, Year 3 | Exists | `NULL` | `NULL` | `UNVERIFIED` | Year 2, 2nd Semester | `UNVERIFIED` |
| 4 (`223344`) | BSIT, Year 1 | **None** | — | — | — | — | — |

`student_petition_profile()` returns `profile_incomplete` for both. Student 1 also has `student_curriculum_assignment_is_verified(profile, 1) = false`.

### 8.2 Required workflow (existing code, not modified)

The following steps are implemented and were inspected. None was executed.

| Step | Function | Preconditions enforced by code | Current blocker |
|---|---|---|---|
| 1. Configure verifier | `academic_foundation_verifier()` | `ACADEMIC_FOUNDATION_VERIFIER_ROLES` must contain the actor's role; actor must have an employee record | Role list is **empty** |
| 2. Verify curriculum applicability | `curriculum_cohort_verify()` | Schema 024 ready; valid admission year; source reference; authorized verifier | No cohort exists; verifier unavailable |
| 3. Activate curriculum | `curriculum_is_applicable_for_program()` | `is_active = 1`; verified cohort; activation issues empty | Curriculum inactive; 2 activation issues |
| 4. Review subject identity | `curriculum_subject_identity_is_reviewed()` | Imported curriculum requires reviewed document status and definition | 24 subjects `REVIEW_REQUIRED`; CS 46 still `EXTRACTED` |
| 5. Verify academic evidence | `academic_evidence_review()` | Pending proof, decision, remarks, authorized verifier | 0 proofs; verifier unavailable |
| 6. Verify assignment | `student_curriculum_assignment_verify()` | Verified cohort for program/year + verified proof purpose `admission_cohort` or `curriculum_assignment` + authorized verifier | No cohort, no proof, no verifier |
| 7. Set target term | `student_petition_profile()` / profile update | `target_petition_year_level` and `target_petition_semester` required | Student 1 has both; student 4 has neither |
| 8. Record results | `student_subject_records` + verified evidence | Verified grade records create eligibility history | 0 records |
| 9. Resolve subject identity | Group `curriculum_subject_id` | Mapping decision | All three groups `NULL` |

### 8.3 Verification requirements before any assignment

1. **Authoritative curriculum selection** — choose the curriculum version that actually governed the student's admission year. The only curriculum is 2025–2026 and inactive, so it cannot authorize an AY 2024–2025 student.
2. **Cohort mapping** — a verified `curriculum_applicable_cohorts` row for program 1 and the relevant admission year.
3. **Evidence** — a verified `academic_proofs` row with purpose `admission_cohort` or `curriculum_assignment`, belonging to the student.
4. **Verifier authorization** — a configured verifier role held by an employee account.
5. **Term target** — explicit target year level and semester.
6. **Subject identity** — a reviewed, non-conflicting curriculum subject for the subject being petitioned.
7. **Prior results** — verified `student_subject_records` where prerequisites apply.

### 8.4 What was deliberately not done

- No profile row was created for student 4.
- No `curriculum_id`, admission year, target term, or assignment status was written for student 1.
- No cohort, proof, subject record, or verifier role was created.
- No student-facing message change was made in Phase 6; the Phase 5 policy-neutral messages remain as validated.

### 8.5 Gaps in the current verification model

1. **No term-version validation.** `curriculum_is_applicable_for_program()` checks program, active state, verified cohort, and activation issues, but it does not compare `curriculums.effective_academic_year` against the petition group's academic year. A student could therefore be assigned to a curriculum that does not cover the group's term unless a human checks it.
2. **Cohort scope is admission year only.** `curriculum_applicable_cohorts` records `(curriculum, program, admission_academic_year)`; it does not record an effective term range.
3. **No application path maps an existing group.** `create_petition()` is the only code that writes `petition_groups.curriculum_subject_id`, and it does so only when the group is created. There is no UI or service that updates an existing group's mapping. Legacy groups 12, 13, and 21 therefore require a reviewed administrative correction procedure, not a UI action.
4. **Prior results are absent.** With 0 `student_subject_records` and 0 `subject_prerequisites` edges, prerequisite eligibility cannot be evaluated for any student even after profile verification.
5. **Verification is blocked at the role gate.** All review functions call `academic_foundation_verifier()`, which throws while `ACADEMIC_FOUNDATION_VERIFIER_ROLES` is empty.

---

## 9. Accounting readiness assessment

### 9.1 Gate-by-gate results

Commands were run through the application bootstrap so the real gates, not hand-written SQL, produced the verdicts.

| Gate | Production (schema 24) | Schema-26 clone |
|---|---|---|
| Formula columns present | **Fail** — 5 columns missing | Pass |
| `assessment_computation_schema_ready()` | `false` | `true` |
| Group 12 mapping | `NULL` | `NULL` |
| Group 13 mapping | `NULL` | `NULL` |
| Group 21 mapping | `NULL` | `NULL` |
| Group 12 classification | Blocked — units/hours required | Blocked — mapping `NULL` |
| Group 13 classification | Blocked — units/hours required | Blocked — mapping `NULL` |
| Group 21 classification | Blocked — units/hours required | Blocked — mapping `NULL` |
| Candidate 46 classification (simulated from clone definition) | — | Blocked — mixed LEC/LAB |
| Group 21 save attempt (clone) | — | Blocked — “An eligible assigned instructor is required.” |
| Group 21 assessment count before/after | 0 / 0 | 0 / 0 |
| Department Head approval gate | Pass (all three groups) | Pass |
| Hourly rate present | Pass (740, 450, 740) | Pass |
| Eligible petitioners | 1, 2, 2 | 1, 2, 2 |

### 9.2 Instructor-qualification interaction

`group_instructor_valid()` applies a subject-qualification filter only when the department has at least one `faculty_subjects` row:

- **Production:** `faculty_subjects` has **0** rows, so `department_has_subject_qualifications(1)` is `false` and the filter is skipped. Accounting is blocked earlier by the schema gate.
- **Schema-26 clone:** the department has 3 qualification rows (test subjects only). The filter becomes active, and instructor 13 has no qualification row for IT 383A. The save is rejected with “An eligible assigned instructor is required.”

This is a **latent readiness gap**, not a current production failure: as soon as real qualification data is loaded, assigned instructors must be qualified for the mapped subject or Accounting will reject the group even after schema and mapping issues are fixed.

### 9.3 Issued-assessment immutability

| Rule | Code | Consequence |
|---|---|---|
| Issued assessments cannot be changed | `save_group_assessment()` checks `status === 'issued'` and throws “Published assessments cannot be changed.” | Groups 12 and 13 cannot be recalculated or overwritten |
| One assessment per group | Unique key on `group_assessments.group_id` | A second assessment would collide with the issued row |
| Published obligations cannot be duplicated | `publish_group_assessment()` rejects any petitioner with an `issued` fee assessment | Groups 12 and 13 cannot receive new obligations through the normal path |
| Legacy rows preserved | 026 check allows the `teaching_hours`-only shape | The two existing assessed rows remain valid after migration |

Therefore enabling 026 would **not** make Groups 12 and 13 assessable. Only an approved revision/void policy with new audit behavior could change that, and none exists.

### 9.4 Illustrative amount differences (not approved)

The legacy assessments used straight hourly totals:

| Group | Legacy | Formula at 18 weeks, LEC 1.15 | Difference |
|---|---:|---:|---:|
| 12 | ₱39,960.00 (740 × 54 h) | ₱45,954.00 | +₱5,994.00 |
| 13 | ₱16,200.00 (450 × 36 h) | ₱27,945.00 | +₱11,745.00 |
| 21 | none | ₱45,954.00 | new obligation |

These figures exist only to show that the formula is materially different from the legacy hourly basis. They are not proposed amounts; the week count and multiplier for mixed subjects are still undecided.

### 9.5 Readiness verdict

**Not ready.** The minimum conditions for a formula-based Accounting assessment are:

1. Schema 26 applied under authorization.
2. Group mapped to an active, reviewed curriculum subject.
3. That subject has verified units and a single classification (LEC or LAB) — or an approved mixed rule plus a new migration.
4. Assigned instructor passes the qualification gate in the target environment.
5. An approved number of weeks.
6. No conflicting issued assessment/fee obligation, or an approved revision path.

Groups 12 and 13 fail conditions 2–6. Group 21 fails conditions 2, 3, 4, and 5.

---

## 10. Remaining institutional decisions

| ID | Decision | Owner | Blocks |
|---|---|---|---|
| D1 | Is IT 343A a distinct AY 2024–2025 subject, or an alias of IT 343 or IT 393? | Academic Affairs / Program Chair | Group 12 mapping |
| D2 | Provide the authoritative IT 343A title, units, LEC/LAB hours, and curriculum version. | Academic Affairs | Group 12 mapping and classification |
| D3 | Provide the authoritative CCNA 323 definition or an approved equivalence. | Academic Affairs | Group 13 mapping |
| D4 | Which title is authoritative for IT 383A in AY 2024–2025: “Systems Integration and Architecture 2” or “Mobile Application Development and Emerging Technologies”? | Academic Affairs | Group 21 mapping |
| D5 | Is CS 46 the same subject as the group's IT 383A, and may it be approved for the older term? | Academic Affairs / Registrar | Group 21 mapping |
| D6 | What is the correct prerequisite for IT 383A — is “IT 383” required, optional, or a typo? | Academic Affairs | Group 21 verification |
| D7 | Approve a mixed LEC/LAB multiplier rule, or exclude mixed subjects from Accounting. | Accounting + Academic Affairs | All mixed subjects |
| D8 | Approve the number of weeks for an assessment and whether it varies by term. | Accounting | Every formula assessment |
| D9 | Approve a revision/void path for issued assessments 1 and 6, or confirm they remain final. | Accounting + Administration | Groups 12 and 13 |
| D10 | Configure verifier roles and approve 2024–2025 curriculum data for student assignment. | Registrar / Academic Affairs | Student 1 and 4 readiness |

No decision above was assumed or implemented.

---

## 11. Files inspected or modified

### 11.1 Created in Phase 6

| File | Change |
|---|---|
| `docs/PAOS_PHASE_6_ACADEMIC_MAPPING_DECISION_READINESS.md` | New report (this file) |

### 11.2 Inspected, not modified

| File | Purpose |
|---|---|
| `docs/PAOS_PHASE_4_CURRICULUM_MAPPING_READINESS.md` | Prior mapping findings and decisions D1–D8 |
| `docs/PAOS_PHASE_5_SOURCE_AND_ACADEMIC_READINESS.md` | Schema repair and migration validation |
| `docs/PAOS_FINANCIAL_COMPUTATION_READINESS_REPORT.md` | Formula, schema gate, and test evidence |
| `docs/PAOS_DATA_MAPPING_AND_BACKFILL_READINESS.md` | Prior blocked-mapping findings |
| `docs/PHASE_5_3_BSIT_CURRICULUM_ACTIVATION_READINESS.md` | Curriculum activation constraints |
| `app/group_accounting.php` | Formula, classification, save/publish, instructor gates |
| `app/config.php` | `academic_identity_sql()` identity resolution |
| `app/curriculum_management.php` | Foundation readiness, cohort, assignment, profile state |
| `app/academic_evidence.php` | Evidence review workflow |
| `assets/database/schema/current_schema.sql` | Canonical schema, SHA-256 `c7e488cb…ae988dc` |
| `assets/database/documentation/MIGRATION_HISTORY.md` | Ledger documentation, SHA-256 `09decb19…58b5c` |
| `assets/database/migrations/023_curriculum_document_import_provenance.sql` | Untracked; SHA-256 `5ee60463…b76950` |
| `assets/database/migrations/024_student_academic_foundation.sql` | Untracked; SHA-256 `7d210d4d…65468` |
| `assets/database/migrations/025_paos_accounting_approval_revisions.sql` | Untracked; SHA-256 `53fe4b38…27cae` |
| `assets/database/migrations/026_accounting_paos_subject_formula.sql` | Untracked; SHA-256 `e9a438f2…9ad` |
| `assets/database/curriculum/BSIT_CURRICULUM_2025_2026.csv` | Only curriculum source |
| `assets/database/curriculum/BSIT_CURRICULUM_VALIDATION_REPORT.md` | Source extraction report |
| `tests/fixtures/curriculum/BSIT-Curriculum-Revision-SY-2025-2026-Updated.docx` | Source document, SHA-256 `da383707…cf553` |
| `tests/test_paos_financial_computation.php` | Formula/PAOS regression |
| `tests/test_migration_026_isolated.php` | Constraint test |
| `tests/test_paos_migrations_025_026_restore.php` | Restore/apply test |
| `tests/test_student_curriculum_eligibility.php` | Eligibility test |

### 11.3 Source-control readiness

Migrations 025 and 026 are **present and unchanged**:

| File | SHA-256 | Git |
|---|---|---|
| `025_paos_accounting_approval_revisions.sql` | `53fe4b38dec7f782d2589bf69dd2d0824e308c6d1a1a3b780f9b811c17427cae` | `??` untracked |
| `026_accounting_paos_subject_formula.sql` | `e9a438f203f4dfb06ef39ac06ae562519532a397c3da072f0d8d5453c72fe9ad` | `??` untracked |

Migrations 023 and 024 are also untracked, and their ledger rows **are** present in production. A reviewed change must therefore treat 023→024 as an already-applied pair and 025→026 as pending, not re-run 023/024 blindly.

**Minimum file set for a reviewed PAOS Accounting change** (not staged, not committed):

1. `assets/database/migrations/023_curriculum_document_import_provenance.sql`
2. `assets/database/migrations/024_student_academic_foundation.sql`
3. `assets/database/migrations/025_paos_accounting_approval_revisions.sql`
4. `assets/database/migrations/026_accounting_paos_subject_formula.sql`
5. `assets/database/schema/current_schema.sql`
6. `assets/database/documentation/MIGRATION_HISTORY.md`
7. `app/group_accounting.php`
8. `app/accounting_assessment_view.php`
9. `app/paos.php`
10. `app/paos_pdf.php`
11. `app/petitions.php`
12. `app/curriculum_management.php`
13. `app/apply_petition.php`
14. `student/student_dashboard.php`
15. Supporting untracked academic files: `app/academic_evidence.php`, `app/curriculum_document_import_service.php`, `app/curriculum_document_parser.php`, `app/curriculum_docx_parser.php`, `app/curriculum_pdf_parser.php`, `employee/academic_evidence_file.php`, `employee/academic_verification.php`
16. Supporting tests: `tests/test_phase5_1_academic_foundation.php`, `tests/test_phase52_academic_verification.php`, `tests/test_student_curriculum_eligibility.php`, `tests/test_paos_migrations_025_026_restore.php`, `tests/test_migration_026_isolated.php`, `tests/test_paos_financial_computation.php`

The working tree contains many unrelated entries: **96 untracked and 70 modified** at the final check, including this report, unrelated user documents/screenshots, and earlier-phase artifacts. Most are unrelated to this scope. A release must stage the reviewed files explicitly; a blanket `git add -A` would sweep unrelated work and must not be used.

Excluded from any change: `.env` files, keys/certificates, database dumps, backups, uploads, storage, student screenshots, and clone data. The Phase 6 sensitive-file scan found none of these in the candidate set.

---

## 12. Tests and results

### 12.1 Read-only gate probes

| Probe | Result |
|---|---|
| Production `assessment_computation_schema_ready()` | `false` |
| Clone `assessment_computation_schema_ready()` | `true` |
| Production Groups 12/13/21 classification | All blocked — verified units/hours required |
| Clone candidate 46 classification | Blocked — mixed lecture/laboratory |
| Clone Group 21 save | Blocked — eligible assigned instructor required |
| Group 21 assessment rows before/after | 0 / 0 |

### 12.2 Regression suites

| Test | Command | Result |
|---|---|---|
| Financial/PAOS/PDF regression | `php tests/test_paos_financial_computation.php` | **PASS** — LEC/LAB totals, cent allocation, invalid inputs, classification, PAOS snapshot/text, synthetic PDF |
| Migration 026 isolated | `PAOS_TEST_DB_USER=root php tests/test_migration_026_isolated.php` | **PASS** — legacy fixed data preserved; valid LEC accepted; invalid multiplier and partial snapshot rejected |
| 025→026 restore | `php tests/test_paos_migrations_025_026_restore.php` | **PASS** — schema 26, 89 FKs, no orphans, PAOS/control-number and legacy assessment fingerprints preserved; disposable DB dropped |
| Student eligibility | `DB_DATABASE=evsu_test_phase5411_20261130 PHASE5_ISOLATED_TEST=1 … php tests/test_student_curriculum_eligibility.php` | **PASS** — 29 assertions, including rollback preservation |

The restore test reported: backup SHA-256 `17a2509409dff52d9c3a5fba0f69fa39f1f11ca9a580bdc9bcbb209bc9f9e2ed`, 180,580 bytes, mode 0600; legacy assessment rows 2; active schema version 24. The temporary dump was deleted after the hash was recorded.

### 12.3 Static and preservation checks

| Check | Result |
|---|---|
| PHP lint — `app/group_accounting.php` | PASS |
| PHP lint — `app/curriculum_management.php` | PASS |
| PHP lint — `app/apply_petition.php` | PASS |
| PHP lint — `student/student_dashboard.php` | PASS |
| Production schema | 24 |
| Production table count | 43 |
| Production petitions / groups / assessments | 7 / 5 / 2 |
| Production fee assessments / approvals | 3 / 9 |
| Production PAOS documents / versions | 1 / 1 |
| PAOS V1 file | 139,803 bytes, SHA-256 `005c365c4d03433f33d0aaabc4b05fa8032778322f5a2d7d2a932b250002828d` |
| Pre/post production checksums | Identical |
| Migration 025/026 checksums vs Phase 5 | Identical |

### 12.4 Test environment notes

- Playwright/Chromium was unavailable in earlier phases; Phase 3 Firefox 146.0.1 WebDriver BiDi evidence remains the authoritative browser evidence. Phase 6 added no browser test because no UI path can enable Accounting while the schema gate is closed.
- MySQL CLI emits harmless `/opt/lampp/lib/libncurses.so.6` warnings; they were filtered.
- All disposable databases and files were kept under `/tmp/opencode` or dropped by their own tests.

---

## 13. Production deployment blockers

| # | Blocker | Evidence | Required action |
|---|---|---|---|
| 1 | Migrations 025/026 unapplied | Production ledger max 24 | Authorized maintenance window with verified backup |
| 2 | Migrations 023–026 untracked | `??` for all four files | Review and stage explicitly |
| 3 | Contract hidden file set | 96 untracked / 70 modified entries | Stage only reviewed files |
| 4 | Groups 12/13/21 unmapped | `curriculum_subject_id = NULL` | Decisions D1–D6 |
| 5 | No 2024–2025 curriculum | Only 2025–2026 source exists | Authoritative source document |
| 6 | Curriculum inactive | `is_active = 0` | Approved activation |
| 7 | No verified cohort | 0 `curriculum_applicable_cohorts` | Verified cohort mapping |
| 8 | Subject identity unreviewed | 24 `REVIEW_REQUIRED`; CS 46 `EXTRACTED` | Academic review |
| 9 | Prerequisites unverified | 52/52 `UNVERIFIED`; 0 prerequisite edges | Prerequisite verification |
| 10 | Academic notes unresolved | TOPCIT, DICT Diagnostic | Academic decision |
| 11 | Mixed LEC/LAB unresolved | Classification throws; 026 check hard-codes 1.15/1.20 | Decisions D7 and, if needed, migration 027 |
| 12 | No approved week count | Per-assessment input only | Decision D8 |
| 13 | Issued assessments immutable | Save/publish guards | Decision D9 |
| 14 | Verifier roles empty | `ACADEMIC_FOUNDATION_VERIFIER_ROLES` empty | Configure authorized roles |
| 15 | Students unverified | Student 1 `profile_incomplete`; student 4 no profile | Decisions D10 and evidence |
| 16 | Instructor qualification latent gap | Clone rejects instructor 13 for IT 383A | Qualification data or approved instructor assignment |
| 17 | No mapping path for existing groups | `petition_groups.curriculum_subject_id` is written only by `create_petition()` at group creation | Build and review an authorized mapping procedure with validation and audit |

---

## 14. Recommended next phase

**Phase 7 — Authorized academic data entry and controlled Accounting enablement**

1. **Collect decisions.** Obtain written answers to D1–D10 from Academic Affairs, the Registrar, and Accounting. Record each as an approval reference with signatory and date.
2. **Obtain the 2024–2025 curriculum source.** Ingest it through the existing document-import workflow, review the 52-subject identity set, resolve the ambiguous requisites, and leave the curriculum inactive until all activation issues clear.
3. **Resolve the three groups.** Build or authorize a reviewed mapping procedure, because no application path updates an existing group's `curriculum_subject_id`. Apply only approved mappings, with a source reference and audit record. Do not map any group whose decision is still open.
4. **Configure verification.** Set `ACADEMIC_FOUNDATION_VERIFIER_ROLES`, create or confirm employee verifier accounts, verify cohorts, review evidence, and verify student assignments.
5. **Decide the mixed-hour rule.** If the approved rule needs a new multiplier or type, write Migration 027, validate it in a disposable database, and re-run the full regression set. Do not edit 026.
6. **Stage the release.** Add the reviewed file set explicitly, exclude unrelated changes, and run the release checklist.
7. **Apply 025→026 in a maintenance window.** Take a verified backup, apply in order, confirm schema 26, 89 foreign keys, intact PAOS/control numbers, and unchanged legacy assessment rows.
8. **Run Accounting acceptance.** Use a disposable or staging database to prove LEC and LAB calculations, mixed-subject rejection, issued-assessment immutability, and PAOS version behavior before enabling production users.
9. **Only then** enable Accounting for groups that pass every gate, and preserve all existing PDFs and control numbers.

**Exit criteria for Phase 7:** every group has an approved mapping or a documented exclusion; the curriculum is active and reviewed; students are verified; the mixed-hour rule is approved and implemented safely; 025/026 are tracked and authorized; and a staging acceptance test shows the expected calculation and immutable artifacts.

---

## 15. Final status

**Partial.**

Completed in Phase 6:

- Reused prior documentation and avoided redundant schema comparison.
- Audited all three groups against every available academic source.
- Produced the full decision matrix with unapproved candidates and explicit conflicts.
- Documented the mixed LEC/LAB policy alternatives without implementing any.
- Documented the exact student verification workflow and current blockers.
- Verified Migration 025/026 presence, checksums, and Git state.
- Ran the full regression set and production-preservation checks.
- Confirmed no production academic, financial, approval, PAOS, or student records changed.

Not complete, by design:

- No academic mapping is resolved.
- No 2024–2025 curriculum exists or was invented.
- No mixed multiplier was chosen.
- No student was assigned or verified.
- No migration was applied or tracked.
- No commit or push was performed.

The decision package is ready for institutional review. Production Accounting remains blocked until the decisions in Section 10 are made and the data in Section 13 is corrected.

---

## Appendix A — Verification commands used

Read-only and disposable checks, abbreviated:

```text
mysql -uroot -N -e "SELECT MAX(version) FROM evsu_petition_system.schema_versions;"
mysql -uroot evsu_petition_system -e "SELECT ... FROM petition_groups ... WHERE group_id IN (12,13,21);"
mysql -uroot evsu_petition_system -e "SELECT ... FROM curriculum_subjects ... WHERE ... IN (42,46,47);"
mysql -uroot evsu_petition_system -e "CHECKSUM TABLE ...;"          # before and after
php -r 'require "app/bootstrap.php"; require "app/group_accounting.php"; ...'
sha256sum assets/database/migrations/025_*.sql assets/database/migrations/026_*.sql
git status --porcelain <reviewed paths>
php tests/test_paos_financial_computation.php
php tests/test_migration_026_isolated.php
php tests/test_paos_migrations_025_026_restore.php
DB_DATABASE=evsu_test_phase5411_20261130 PHASE5_ISOLATED_TEST=1 php tests/test_student_curriculum_eligibility.php
```

## Appendix B — Evidence fingerprints

| Artifact | SHA-256 |
|---|---|
| `assets/database/schema/current_schema.sql` | `c7e488cbc2027a29a50ff61edd98666ea403247e00826836ebeaf1814ae988dc` |
| `assets/database/documentation/MIGRATION_HISTORY.md` | `09decb19b86cb6496367f5973575e985125de0c3f16e91c85fc5d7b5ae258b5c` |
| Migration 023 | `5ee60463cf88b8b2056b45b27d5b623e7b569935c1a2b8de8a36f5f562b76950` |
| Migration 024 | `7d210d4d174d280d26da0cc649d35001706c9bc765c7ed6b06a03b30ec865468` |
| Migration 025 | `53fe4b38dec7f782d2589bf69dd2d0824e308c6d1a1a3b780f9b811c17427cae` |
| Migration 026 | `e9a438f203f4dfb06ef39ac06ae562519532a397c3da072f0d8d5453c72fe9ad` |
| Curriculum source DOCX | `da383707ae942dee376a83a88dafb68f166c1e79c330f99f61ad79b77dccf553` |
| PAOS V1 PDF | `005c365c4d03433f33d0aaabc4b05fa8032778322f5a2d7d2a932b250002828d` |
| `app/group_accounting.php` | `f94120459980ec06e8cfeb528299ed32200767fe627e7040ef0693ba54c655e4` |
| `app/curriculum_management.php` | `50b3b62dec364aeef255787be615e9c155e06a35b83a41d4209bf321be01f160` |
| `app/apply_petition.php` | `47774aba83f4383b788a31c4be36d31ea310a7f8a5d89f529371aba6ee17e07c` |
| `student/student_dashboard.php` | `59aafbe0ce869a83e452d2a27b87416dea558ad77178320f4d46a61389517369` |
