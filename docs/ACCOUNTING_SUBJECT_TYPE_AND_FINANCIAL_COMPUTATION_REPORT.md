# Accounting Subject Type and Financial Computation

Date: 2026-12-03, Asia/Manila

## Result and exact root cause

**Implemented; actual calculation, draft persistence, refresh, publication, and PAOS delivery passed on isolated synthetic data.** No production financial records or schemas were changed.

Three connected defects caused the blocker:

1. `assessment_subject_classification()` required `identity_review_status=VERIFIED` and derived the multiplier only from lecture/laboratory component hours. Structurally valid, unverified identities with zero/unknown component hours had no Accounting confirmation route.
2. The Accounting detail view omitted the preview elements and the page did not load its existing calculation script. The script therefore could not update preview/readiness.
3. Initial PAOS generation retained the same redundant manual identity-status dependency. This prevented a structurally valid new group's financial document from progressing. That flag was replaced with the existing exact identity/program validation; approval order and document revision rules were preserved.

Read-only confirmation on the active XAMPP database found **group 22, CCNA 323**, identity 12: **3.0 units, 0.0 lecture hours, 0.0 laboratory hours, UNVERIFIED identity status, eligible assigned instructor 9, rate PHP 620.00, one eligible petitioner, and no assessment**. The PAOS registry is at version/stage 0. Both classification selections now pass read-only financial validation for this group; nothing was saved or published to production. Historical groups 12 and 13 already have issued assessments and remain protected.

## Files changed

- [Accounting controller](../accounting/accounting_assessments.php): accepts explicit subject type, retrieves saved selection, and loads the versioned preview script.
- [Assessment service](../app/group_accounting.php): structural identity checks; source classification versus explicit Accounting choice; server-selected multiplier; saved classification reuse on publication; classification audit; clears the obsolete curriculum-units field when replacing an editable legacy draft.
- [Assessment view](../app/accounting_assessment_view.php): no-default selector for unresolved non-mixed types, existing-theme preview, visible Calculate button, one actionable validation message.
- [Preview script](../assets/js/accounting_assessment.js): dynamic type/multiplier, integer arithmetic, weeks validation, allocations and button readiness.
- [PAOS integration](../app/paos.php): initial document generation validates exact identity/program association instead of manual identity status. PDF templates, control numbers, signatories and revision history are unchanged.
- [Formula regression test](../tests/test_paos_financial_computation.php), [isolated service/DB tests](../tests/test_accounting_subject_type.php), and [Playwright MCP scenario](../tests/test_accounting_subject_type_browser.js).

Existing styles/components were reused; no CSS, Student Application, OCR, prerequisite, rate-authority, payment or approval-routing source was changed by this task. All unrelated working-tree changes were retained.

## Persistence and integrity

**Database changes: none. No migrations or production DDL were needed or run.** The deployed schema already supports the complete snapshot.

Classification is stored per group assessment in `group_assessments.subject_type` and `subject_multiplier`, alongside exact identity, `rate_amount`, `subject_units`, `number_of_weeks`, `student_count`, `unrounded_total`, `total_amount`, `prepared_by`, and `prepared_at`. `assessment_subject_type_confirmed` audit entries record Accounting's user/employee, previous/new type, multiplier, source, exact identity, and existing audit timestamp. Publication retains `published_by`/`published_at` and saves individual cent allocations in `fee_assessments`.

The server accepts only LEC/LAB and derives **1.15/1.20** itself. Posted rates, units, counts, multipliers and totals are ignored. Existing component-derived classifications reject conflicting selections. Saved draft choices may be changed explicitly by Accounting, with old/new values audited. Missing selection on a new unresolved assessment remains blocked. Mixed positive lecture/laboratory components remain blocked until applicable financial policy is clarified; no multiplier or component hours are invented.

Save and publication retain group/assessment locking, transactions, eligibility checks, recalculation, duplicate-obligation prevention, and immutable issued assessments. A saved classification is reused only for the same exact identity with its matching multiplier. Global subject/identity records are never updated by financial selection.

## Actual calculation and persistence results

Formula remains **rate × academic units × weeks × subject multiplier**, with units included once and no additional overhead factor. Existing integer arithmetic, half-up cent rounding and stable remainder allocation are preserved.

| Synthetic group | Inputs | Persisted total | Issued allocations |
|---|---|---:|---|
| 100, Lecture | 620.00 × 3 × 6 × 1.15 | PHP 12,834.00 | PHP 12,834.00 × 1 |
| 101, Laboratory | 620.00 × 3 × 6 × 1.20 | PHP 13,392.00 | PHP 13,392.00 × 1 |
| 102, Lecture | 200.44 × 3 × 6 × 1.15 | PHP 4,149.11 | PHP 518.64 × 7; PHP 518.63 × 1 |

Test database: `evsu_accounting_type_20261203`, built from an active schema-only dump and populated exclusively with synthetic users/records. Authenticated Playwright MCP exercised the same application files through XAMPP PHP and MariaDB at `http://127.0.0.1:8094`. Test sessions and uploads were isolated from production. These are **isolated authenticated browser results**, not production Accounting browser acceptance.

**34 browser checks and 49 service/database checks passed**, plus the focused formula/PDF regression. [Browser results](./screenshots/accounting_subject_type/browser-results.json) and [service results](./screenshots/accounting_subject_type/service-results.json) contain the individual assertions.

| Required behavior | Actual result |
|---|---|
| Unresolved selector, no default, explicit choice | PASS; blank selection blocks saving |
| Lecture/Laboratory multiplier and preview changes | PASS; both requested examples match |
| Missing/invalid weeks | PASS; blank, 0, negative, fractional, >65535 rejected |
| Missing rate, invalid units, zero petitioners | PASS; browser/server checks as applicable; invalid units rejected directly by the service |
| Valid inputs enable actual Calculate button | PASS; actual click returns HTTP 303 and committed success message |
| Draft save and refresh persistence | PASS; exact classification, rate, units, weeks, count and amounts verified in DB |
| Explicit draft classification change and legacy draft conversion | PASS; old/new audit and compatible snapshot fields verified |
| Publication | PASS; actual clicks return HTTP 303, issued obligations persist |
| Multiple petitioner cents | PASS; allocations sum exactly to rounded group total |
| Unauthorized classification confirmation | PASS; authenticated Department Head page access returns HTTP 403; Department Head/Super Admin service calls rejected |
| Client multiplier/total/rate/units/count tampering | PASS; posted overrides do not change persisted server calculation |
| Missing program association and mixed subjects | PASS; blocked with actionable messages |
| Rejected saves/duplicate publication | PASS; no partial assessment/open transaction; issued records cannot be overwritten or republished |
| Published snapshot after future instructor-rate change | PASS; issued assessment and historical PAOS remain unchanged |
| PAOS integration | PASS; independent V1/V2, retained control number, saved financial snapshots, valid PDF bytes, verified stored hashes |

## PAOS and production preservation

Actual View PAOS clicks opened the authenticated document route; authenticated view/download returned **HTTP 200, application/pdf, valid `%PDF-` bytes**. Downloaded PDF text contains `LEC. PHP 620.00 × 3 × 6 × 1.15 = ₱12,834.00` and its single-petitioner allocation. Database PAOS snapshots for Laboratory and eight-petitioner Lecture also match their saved assessment fields. No PDF-generation template or financial formula was changed.

The headless Chromium PDF-viewer screenshot was blank. **On-screen PDF rendering is not claimed as verified.** The downloaded authenticated PDF was inspected using `pdftotext` and separately rendered using Poppler; that rendered image is labeled below and is not a browser screenshot.

Production before/after full-row fingerprints match for `group_assessments`, `fee_assessments`, `payments`, `paos_documents`, `paos_document_versions`, and `petition_approvals`. Synthetic historical assessment/obligation rows, PAOS registry/revisions, and PDF hashes also match their pre-test baseline. No historical production PDF generation, assessment rewrite, payment or approval action was performed. The entire downstream approval suite was not repeated.

## Screenshot evidence

- [Authenticated desktop financial section](./screenshots/accounting_subject_type/09_financial_section_desktop.png)
- [Authenticated mobile preview and enabled Calculate button](./screenshots/accounting_subject_type/11_mobile_preview_and_submit.png)
- [Authenticated saved draft](./screenshots/accounting_subject_type/03_saved_draft.png)
- [Authenticated published assessment](./screenshots/accounting_subject_type/04_published_lecture.png)
- [Authenticated Laboratory preview](./screenshots/accounting_subject_type/06_laboratory_preview.png)
- [Downloaded authenticated PAOS PDF](./screenshots/accounting_subject_type/07_lecture_paos.pdf)
- [Rendered downloaded PAOS page — Poppler, not browser screenshot](./screenshots/accounting_subject_type/08_downloaded_paos_rendered.png)

## Remaining limitations and manual testing

No outstanding calculation or persistence failure was observed in the focused tests. Mixed subjects still require an applicable financial-policy decision. Invalid exact identities, missing rates/units, and ineligible groups remain intentionally blocked. Active XAMPP Accounting browser acceptance and visual PDF-viewer acceptance remain manual; no authenticated production Accounting session was available or used.

1. Sign in normally as Accounting on localhost and open **Assessments → group 22 (CCNA 323)**: `http://localhost/SMART-PETITION-BACKUP/accounting/accounting_assessments.php?id=22`.
2. Confirm instructor, saved PHP 620.00 rate, 3 units, and one eligible petitioner. Explicitly select the actual policy-supported Lecture or Laboratory classification; the initial selection must be blank.
3. Enter the authorized weeks. With six weeks, confirm Lecture PHP 12,834.00 or Laboratory PHP 13,392.00. Click **Calculate & Save Draft**, refresh, and verify the saved selection/amounts.
4. Review before clicking **Publish Assessment to Students**. Verify issued allocations and use **View PAOS / Download PDF** to inspect the existing financial document workflow. Publication creates real obligations; no production publication was performed during testing.

## Rollback

Protected source snapshot and task-only patch: `/home/kean/evsu-accounting-type-20261203-HRignP/`. The patch excludes all pre-existing edits. Reverse applicability was checked successfully.

From the project root, after reviewing any later changes:

```bash
git apply --reverse --check /home/kean/evsu-accounting-type-20261203-HRignP/changes.patch
git apply --reverse /home/kean/evsu-accounting-type-20261203-HRignP/changes.patch
```

No schema rollback is needed. Preserve any real assessments already issued after deployment; do not delete or recalculate them. Reverting the old classifier may block assessments that rely on Accounting's new saved selection. Newly added tests/evidence/report may be retained for audit. The isolated test server is stopped after verification; its synthetic database and protected evidence are retained for reproducibility.

Report copy: `/home/kean/Documents/EVSU_Knowledge/ACCOUNTING_SUBJECT_TYPE_AND_FINANCIAL_COMPUTATION_REPORT.md` (identical contents).
