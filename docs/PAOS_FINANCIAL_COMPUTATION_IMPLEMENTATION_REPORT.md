# PAOS Financial Computation Implementation Report

**Date:** 2026-11-30  
**Deployment readiness:** **NOT READY**

## Summary

The authoritative Accounting assessment calculation now follows the confirmed rate × curriculum units × authorized weeks × subject multiplier formula. Monetary calculations use integer-scaled values and round half-up to cents; deterministic remainder cents are allocated across eligible petitioners so the published student amounts sum exactly to the group total. PAOS stage 2 reads the published assessment snapshot and the actual issued student shares.

The new assessment snapshot fields are represented by Migration 026. Migration 026 passed isolated compatibility checks but was not applied to the active database. The active database remains at schema version 24, with Migration 025 pending. Authenticated browser verification remains incomplete because the shared browser page could not be read by the browser tool during this session. Deployment readiness is therefore **NOT READY**.

## Previous and confirmed formulas

The previous sample expression was:

```text
LAB. PHP 200.44 × 3 × 3 × 6 × 1.15 = PHP 12,448.00 / 8 = PHP 1,556.00 each
```

It included an extra ×3 and produced PHP 12,447.324 before rounding, which does not equal the displayed PHP 12,448.00. The extra factor is excluded. The confirmed calculation is:

```text
Total = assigned instructor hourly rate × curriculum subject units × Accounting-authorized weeks × subject type multiplier
Individual amounts = rounded group total allocated across eligible approved petitioners
LEC multiplier = 1.15; LAB multiplier = 1.20
```

Units are used once. No second overhead is applied. Group totals are rounded half-up to the nearest centavo, preserving the system's centavo precision. Any remainder cents are assigned one at a time to the first eligible petition rows in stable petition order. No whole-peso rounding is used.

## Computation variable sources

| Variable | Server-side source and validation |
|---|---|
| Instructor hourly rate | `faculty_profiles.hourly_rate` for the petition group's assigned, eligible instructor. Only Accounting's existing rate-management path can change it. Zero, missing, malformed, or non-positive rates block saving. Posted rate overrides are ignored. |
| Units | `curriculum_subject_definitions.academic_units`, reached through the petition group's `curriculum_subject_id`. Subject units from a title or free-form request are not substituted. |
| Weeks | Whole-number Accounting input, validated on the server and stored in the assessment snapshot. Students and Department Heads do not supply or change it. |
| Subject type | Verified curriculum `lecture_hours` and `laboratory_hours`. Exactly one positive component determines LEC or LAB. Both positive, neither positive, or missing mapping/data are blocked for Accounting clarification. Subject titles are not used to infer type. |
| Multiplier | Server-selected from subject type: LEC 1.15 or LAB 1.20. The submitted/browser value is not authoritative. |
| Eligible petitioners | Current eligible approved group members with an active student account and enrolled term record, revalidated on publication. |
| Individual amounts | Integer-cent allocation of the saved group total over the eligible petitioners; each issued amount is persisted in `fee_assessments`. |

## Accounting interface and persistence

The existing assessment page now shows the assigned instructor, Accounting-managed rate, curriculum classification and units, eligible petitioner count, and the derived multiplier. Accounting supplies only the number of weeks. A browser-side BigInt preview updates on week changes, while the server repeats validation and calculation before save and publication. The interface warns that the revised computation schema is required and blocks saving when required source data is missing or ambiguous.

The old assessment schema stored `rate_basis`, `rate_amount`, `teaching_hours`, group total, and count. It cannot preserve the confirmed formula's units, weeks, subject classification, multiplier, and raw pre-rounding total. Migration 026 adds nullable, legacy-compatible snapshot columns and a constraint that accepts complete new formula snapshots or complete legacy rows. Existing fixed assessments remain preserved; new fixed-mode assessments are no longer accepted by the confirmed calculation path. No historical assessment, student obligation, payment, approval, or document was recalculated or changed.

Migration 026 depends on the prior PAOS schema work and was only run against a uniquely named isolated database, which was dropped after the test. The active database was not modified. Migration 025 and Migration 026 must be reviewed and applied in an authorized deployment window in the correct sequence.

## Expected computation tests

| Case | Raw result | Rounded group assessment | Allocation | Result |
|---|---:|---:|---|---|
| LEC: PHP 200.44 × 3 × 6 × 1.15; 8 petitioners | PHP 4,149.10800 | PHP 4,149.11 | 7 × PHP 518.64; 1 × PHP 518.63 | PASS |
| LAB: PHP 200.44 × 3 × 6 × 1.20; 8 petitioners | PHP 4,329.50400 | PHP 4,329.50 | 6 × PHP 541.19; 2 × PHP 541.18 | PASS |
| Variable inputs: PHP 150.25 × 2.5 × 4 × 1.15; 4 petitioners | PHP 1,727.87500 | PHP 1,727.88 | 4 × PHP 431.97 | PASS |

The focused calculation test also verified zero rate, zero units, zero weeks, unsupported classification, mixed and unknown curriculum classification, missing curriculum source, insufficient per-student cents, and exact sum of allocated cents. Invalid cases were rejected. The synthetic PAOS PDF was generated and checked for a `%PDF-` signature; its financial text contains the snapshot formula, total, petitioner count, and actual share allocation.

## Test and workflow results

- `tests/test_paos_financial_computation.php`: **PASS** — LEC/LAB and variable computations, currency allocations, invalid inputs, classification rules, financial snapshot and text, and synthetic PDF generation.
- `tests/test_instructor_rates.php`: **PASS, 35 checks** — Accounting rate authority and authorization, missing-rate blocking, confirmed formula integration, publication amounts, and preservation of published student obligations after a later instructor rate change.
- `tests/test_migration_026_isolated.php`: **PASS** — existing legacy fixed row preserved, valid LEC snapshot accepted, inconsistent multiplier rejected, and incomplete snapshot rejected. Isolated database was dropped.
- Native XAMPP `php -l`: **PASS** for all eight modified PHP implementation and test files.
- The earlier isolated six-revision approval lifecycle remains documented as passing in `PAOS_FINAL_INTEGRATION_VERIFICATION.md`. This turn did not repeat approvals or mutate historical workflow data. The focused publication test confirms issued payment amounts and PAOS financial snapshot code now share the published computation, but it is not a fresh six-role lifecycle run.
- Browser preview and authenticated HTTP delivery were not re-run. The browser tool could not read the shared browser page; no authenticated Accounting browser session was available. The app's browser preview uses BigInt arithmetic; syntax/interaction in a live browser is not claimed as verified.

## Files changed for this implementation

- `app/group_accounting.php` — authoritative calculation, classification, validation, persistence, and centavo allocation.
- `app/paos.php` — published financial snapshot and historical share handling.
- `app/paos_pdf.php` — condition 2 financial formula and share display.
- `accounting/accounting_assessments.php` — weeks-only Accounting input handling.
- `app/accounting_assessment_view.php` — focused computation details and preview.
- `assets/js/accounting_assessment.js` — BigInt preview.
- `assets/css/accounting_assessment.css` — focused preview and warning styles.
- `assets/database/migrations/026_accounting_paos_subject_formula.sql` — isolated-tested, unapplied schema change.
- `assets/database/schema/current_schema.sql` — fresh-schema representation of the new snapshot fields.
- `tests/test_paos_financial_computation.php` — focused calculation and synthetic PDF test.
- `tests/test_migration_026_isolated.php` — isolated migration compatibility test.
- `tests/test_instructor_rates.php` — updated affected rate/publication integration expectations.
- `docs/PAOS_FINANCIAL_COMPUTATION_IMPLEMENTATION_REPORT.md` — this report.

Other pre-existing uncommitted project changes were preserved.

## Remaining blockers and next action

1. Active schema is v24; Migration 025 and then Migration 026 have not been applied. The assessment save/publish path intentionally blocks until the required computation columns exist.
2. The active Accounting-eligible groups previously inspected have missing curriculum mappings. Their mappings, units, and lecture/laboratory classification must be completed from authorized curriculum records before assessments can be calculated.
3. Authenticated browser verification is outstanding for preview behavior, PAOS visibility before approval, view/download, PDF response headers, role denial, and revision visibility after each role action.
4. Run the full six-revision workflow regression against an isolated database rebuilt with Migrations 025 and 026 before deployment; it was not repeated during this formula change.

**Exact next action:** review Migration 026 together with the pending Migration 025 deployment plan, populate/verify the affected curriculum mappings from authoritative records, then execute the isolated six-revision lifecycle and authenticated browser smoke tests against the migrated isolated environment. Do not apply either migration to the active database without explicit authorization.

**Final deployment readiness: NOT READY.**
