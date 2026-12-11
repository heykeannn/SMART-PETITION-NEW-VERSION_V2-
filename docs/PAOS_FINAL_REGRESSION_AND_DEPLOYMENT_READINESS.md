# PAOS Final Regression and Migration 025–026 Deployment Readiness

**Verification date:** 2026-11-30  
**Final readiness:** **NOT READY**  
**Active database changes:** None. Both migrations remain unapplied to the active database.

## Executive result

The confirmed financial formula is preserved. A fresh protected backup of the active database was restored to a uniquely named disposable database; Migration 025 followed by Migration 026 succeeded there and advanced that clone to schema version 26. A fresh isolated approval/payment run generated all six PAOS revisions with the corrected LEC formula, immutable published obligations, one retained control number, and verified PDF checksums. Payment-only, partial-payment, unauthorized-actor, skipped-stage, and duplicate-approval attempts were blocked.

The active database remains `evsu_petition_system`, schema version 24. Three non-rejected groups have missing curriculum mappings, and the available BSIT source does not establish an exact usable mapping for them. Authenticated browser/HTTP tests were not available; a manual test checklist is included below. Deployment remains blocked by the pending active migrations, unresolved curriculum records, and browser verification.

## Active curriculum mapping audit

Read-only queries were run against active schema version 24. All three active non-rejected groups have a NULL `petition_groups.curriculum_subject_id`; no group ID pointed to an inconsistent `curriculum_subjects.subject_id`.

| Group | Status | Subject identity | Term | Current mapping | Authoritative curriculum findings |
|---|---|---|---|---|---|
| 12 | under_review | `IT 343A` — IT Electives | 2024–2025, 2nd Semester | NULL | No `curriculum_subjects` or curriculum definition with this code was found in the current BSIT curriculum. `subjects.units=3.0` is legacy/global data and cannot establish an applicable curriculum mapping. “IT Electives” does not identify a specific elective subject. |
| 13 | approved | `CCNA 323` — Connecting Networks | 2024–2025, 2nd Semester | NULL | No matching `curriculum_subjects` or authoritative curriculum definition for this code was found in the current BSIT curriculum. `subjects.units=3.0` is not an authoritative curriculum-specific match. |
| 21 | under_review | `IT 383A` — Systems Integration and Architecture 2 | 2024–2025, 2nd Semester | NULL | Candidate curriculum subject **46**, definition **46**, curriculum **1** exists, but is not a safe match. It belongs to the inactive 2025–2026 curriculum record (metadata version “Board Resolution No. 76, series of 2020”), is assigned to Year 3 / 2nd Semester, and its definition is titled “Mobile Application Development and Emerging Technologies.” It has 3.0 units, 2.0 lecture hours, and 3.0 laboratory hours, so the confirmed formula correctly blocks it as mixed LEC/LAB. The petition is from 2024–2025, and the corresponding student target is Year 2 / 2nd Semester. |

No proposed mapping correction is safe for these groups. Group 12 has an elective placeholder with no identified elective subject; Group 13 has no source definition; Group 21’s candidate differs by curriculum version, effective year, target year level, title, and mixed classification. **No mapping should be written without an authorized applicable-curriculum decision and a reviewed source definition.** The separate BSIT readiness report also records that curriculum 1 is inactive and has no verified admission cohort mapping; its stored version metadata needs authoritative review.

### Student curriculum assignments

The petition members’ `student_academic_profiles` records have no assigned `curriculum_id`:

- Group 12 member `223344`: curriculum, target year, and target semester are NULL.
- Group 13 member `223344`: all three are NULL; member `DEMO-STU-001` has a target of Year 2 / 2nd Semester but a NULL curriculum ID.
- Group 21 has the same two member assignment states as Group 13.

These missing assignments prevent establishing an eligible applicable curriculum source for a repair. Student numbers are shown only as stored identifiers; no profile or petition data was changed.

### New petition identity handling

Source review confirms `save_petition()` in `app/petitions.php` obtains `curriculum_subject_id` from the student’s eligible curriculum subject row, uses it to find/create the group, and writes the same ID to both `petition_groups` and `petitions`. The isolated workflow fixture verified that both records retained the same curriculum subject ID through all six approval revisions. That fixture inserted the petition rows directly to establish the lifecycle; it did not exercise the student upload HTTP route. No source-level mapping propagation defect was found, so no application repair was needed. The active NULL mappings are legacy/data-readiness issues, not evidence that new mapped petitions lose their identity.

## Financial compatibility and fixed assessments

The server-side formula remains:

```text
Total = assigned instructor hourly rate × curriculum academic units × Accounting-entered weeks × curriculum-derived type multiplier
LEC = 1.15; LAB = 1.20
```

Instructor rates remain controlled by Accounting’s existing rate management. Units come from `curriculum_subject_definitions.academic_units`; weeks are Accounting input and validated server-side; classification comes from curriculum lecture/laboratory component data. Mixed, unknown, or missing classifications fail closed. Published `fee_assessments` remain unchanged and are not recalculated after rate changes. PAOS uses the published group snapshot and issued shares.

The active database has two existing assessment rows; both are `hourly` and `issued` (group totals sum to PHP 56,160.00). No active fixed-basis assessment was found. The implementation rejects new fixed-amount assessment drafts because the newly confirmed rule requires the hourly rate, curriculum units, weeks, and subject multiplier. Migration 026 preserves legacy fixed rows by permitting the old teaching-hours snapshot shape, and the isolated migration check preserved the legacy row. Changing the new-assessment fixed-mode behavior or supporting a second formula would require an explicit Accounting decision and authorization; no such change was made.

## Combined Migration 025–026 and backup/restore

The combined verification used a fresh `mysqldump --single-transaction --routines --triggers --events --hex-blob` from the active database, mode `0600`, in a mode-`0700` temporary directory. The dump restored successfully into a uniquely named disposable database. The restored schema began at version 24; migrations ran strictly in this order:

1. `025_paos_accounting_approval_revisions.sql`
2. `026_accounting_paos_subject_formula.sql`

**Result: PASS.** The clone reached schema version 26. All 89 foreign keys were retained and orphan checks returned zero. Every source table’s row count was retained apart from the two schema-version ledger records. PAOS registry/control-number fingerprints and legacy assessment fingerprints matched before and after restore and after both migrations. The new financial snapshot fields and PAOS revision indexes were present. The clone was dropped after the workflow regression.

Latest protected backup evidence:

| Item | Result |
|---|---|
| Backup | `/tmp/vscode-agent-codex-sandbox-EEqWkN/paos-025-026-943f792c60e8/active-before-migrations.sql` |
| SHA-256 | `5853966b1f8488f1cd18c17a4fe1aab0232e2677126d8e1ed65d4792d808b9cb` |
| Mode / size | `0600` / 177,443 bytes |
| Restore | **PASS** into a unique disposable database |
| Migrated clone | **PASS** at schema version 26 |
| Active database after test | `evsu_petition_system`, schema version 24; version 25 and 26 absent |

The test verified the migrations preserve records and indexes and that legacy financial rows remain readable. Migration 026’s focused isolated test also accepted a valid formula snapshot and rejected a wrong multiplier and an incomplete snapshot. Migration 025’s existing isolated tests cover duplicate preview/approval revision rejection. No migrations were applied to the active database.

## Financial calculation regression

The focused calculation tests passed previously and were unaffected by later code changes. This final lifecycle regression also exercised the actual server calculation and PAOS V2 snapshot on eight eligible synthetic petitioners:

| Case | Raw amount | Published total | Allocation | Result |
|---|---:|---:|---|---|
| Requested LEC: PHP 200.44 × 3 × 6 × 1.15 / 8 | PHP 4,149.10800 | PHP 4,149.11 | 7 × PHP 518.64; 1 × PHP 518.63 | **PASS** |
| Requested LAB unit test: PHP 200.44 × 3 × 6 × 1.20 / 8 | PHP 4,329.50400 | PHP 4,329.50 | 6 × PHP 541.19; 2 × PHP 541.18 | **PASS** in `test_paos_financial_computation.php` |

The end-to-end PAOS V2 formula and all eight issued payment obligations matched the LEC result exactly. Neither the old sample’s extra ×3 nor any additional charge was introduced.

## Six-revision workflow regression

The test used a restored schema-v26 clone, eight synthetic students, an isolated curriculum definition and test instructor rate, and a separate `/tmp` PAOS storage directory. It did not issue notifications or email. It completed:

| Revision | Event | Result |
|---|---|---|
| V1 | Department Head assigns instructor and approves | **PASS**, actual approval flow generated the initial document |
| V2 | Accounting publishes confirmed assessment | **PASS**, actual formula and published shares rendered |
| V3 | Accounting explicitly approves after full payment | **PASS**, separate approval revision generated |
| V4 | Campus Director approves | **PASS** |
| V5 | VPAA approves | **PASS** |
| V6 | President final approval | **PASS**, document finalized |

One PAOS control number remained constant. All six PDFs existed and passed the stored SHA-256 integrity check. The final snapshot contained the financial formula, eight petitioners, and approval signatories. Payment verification alone created no approval; unpaid and partial-payment attempts were blocked. A role/employee mismatch, skipped President stage, and duplicate approval attempts were blocked. Department Head, Accounting-before-approval, Campus Director, VPAA, and President view eligibility checks passed through the role-scoped service.

The workflow fixture directly inserted the isolated petition/group records with the same curriculum subject ID. The student submission route and uploaded-document HTTP handling were not exercised in this run.

## Authenticated browser testing

Browser automation could not access the shared authenticated page/session during this run. No browser result is claimed. The isolated service regression verified role access policy and generated PDF files, but did not test browser cookies, PDF View/Download HTTP response headers, or interactive week-preview behavior.

Manual staging checklist for an authorized isolated environment:

1. Sign in as the isolated student, submit a petition for a verified curriculum subject with an uploaded test document, then confirm the same `curriculum_subject_id` is stored on its petition and group.
2. Sign in as Department Head; assign the test instructor, approve, open PAOS, and verify V1 and its control number.
3. Sign in as Accounting; before approval, open the V1 PAOS and assessment page. Confirm instructor, rate, type, units, multiplier, and eligible petitioner count. Change weeks and confirm the preview matches `assessment_total()` and the expected centavo allocations; publish and confirm V2.
4. Request PAOS View and Download; verify `Content-Type: application/pdf`, inline versus attachment `Content-Disposition`, `Content-Length`, `Cache-Control: private, no-store`, `X-Content-Type-Options: nosniff`, and successful SHA-256 validation.
5. Verify student/faculty denial and Department Head department scope. Verify Accounting can view before approval, and Campus Director, VPAA, and President see only their eligible latest revisions.
6. Record/verify all test payments; confirm payment alone does not forward. Approve explicitly as Accounting, then repeat View/Download at V3–V6 and verify the same control number, signatory names, final status, and file hashes.

## Files modified for this final regression

- `tests/test_paos_migrations_025_026_restore.php` — protected backup, restore, combined migration, preservation, and FK verification.
- `tests/test_paos_full_workflow_regression.php` — isolated full six-revision approval/payment/document lifecycle.
- `docs/PAOS_FINAL_REGRESSION_AND_DEPLOYMENT_READINESS.md` — this report.

Financial computation and application changes from the preceding implementation remain documented in `docs/PAOS_FINANCIAL_COMPUTATION_IMPLEMENTATION_REPORT.md`; no additional application, migration, employee-interface, or active database changes were made in this final regression.

## Remaining blockers

1. Active schema remains version 24. Migrations 025 and 026 are proven on a restored clone but remain pending active deployment authorization.
2. The three active groups have NULL curriculum mappings. Group 12 and 13 lack exact source definitions; Group 21’s only candidate is not applicable and is mixed LEC/LAB. Student curriculum assignments are incomplete. No mapping should be inferred or written until authoritative curriculum/cohort records and missing student assignments are resolved.
3. Authenticated browser/HTTP checks remain outstanding; use the manual checklist above in isolated staging.
4. The isolated lifecycle’s petition records were seeded directly rather than submitted through the student upload route. Exercise that route and verify uploaded-document handling in staging.
5. No active fixed-basis assessment exists, but the implementation no longer allows new fixed amounts. Obtain Accounting authorization before changing that behavior or adding an alternate calculation path.

## Exact deployment procedure

1. Resolve the three group mappings and student curriculum assignments from authoritative curriculum and cohort records; have the academic owner approve every applicable version and mixed/unknown classification. Do not use Group 21’s current candidate automatically.
2. Run the student submission route and the manual authenticated browser checklist on an isolated staging copy with notifications disabled and separate storage.
3. Schedule an authorized maintenance window. Take a new protected dump immediately before deployment and verify its SHA-256 and a restore into a fresh disposable database.
4. Confirm active schema version is exactly 24 and review historical PAOS approval data and legacy assessment counts. Ensure the migration runner records partial-DDL recovery steps.
5. Apply Migration 025, verify its schema ledger and PAOS indexes/foreign keys, then apply Migration 026. Do not rerun either migration after success.
6. Verify schema version 26, record counts, control numbers, assessment/payment fingerprints, foreign keys, and the required computation fields. Run the focused financial and six-revision workflow tests against staging.
7. Keep the active application disabled from new assessment publication until schema version 26 and curriculum data readiness are confirmed. Roll back only using the tested restore procedure if verification fails; never rewrite historical assessments, payments, approvals, PAOS files, or control numbers.

**Final deployment readiness: NOT READY.**
