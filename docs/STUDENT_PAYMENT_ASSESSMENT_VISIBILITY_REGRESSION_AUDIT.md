# Student Payment Assessment Visibility Regression Audit

**Audit date:** 2026-12-07  
**Scope:** Read-only review of assessment retrieval, Cashier publication, payment integration changes, and the currently shared authenticated browser runtime.  
**Outcome:** No payment-integration regression that excludes published assessments was found in the current project implementation. The active database’s CCNA 223 assessment is returned by the real student query for its owner. The currently shared browser is a different synthetic student in the separate private demo database, where that student has no CCNA 223 petition. The owner of the separately described student screenshot cannot be verified from the current browser session.

No source, JavaScript, CSS, SQL, environment, schema, or database records were changed during this audit. Only this report and its Obsidian copy were written.

## Documentation consulted

- [Cashier Published Assessment Student Visibility investigation](./CASHIER_PUBLISHED_ASSESSMENT_STUDENT_VISIBILITY_FIX_REPORT.md)
- [Phase 9.2 clean deployment candidate report](./PAYMENT_PHASE_9_2_CLEAN_DEPLOYMENT_CANDIDATE_REPORT.md)
- [Phase 9.3.2 Maya Sandbox final acceptance report](./PAYMENT_PHASE_9_3_2_FINAL_MAYA_SANDBOX_ACCEPTANCE_REPORT.md)
- [Phase 3 Accounting and Cashier implementation report](./PAYMENT_PHASE_3_ACCOUNTING_AND_CASHIER_IMPLEMENTATION_REPORT.md)
- [Phase 4 Student Payment implementation report](./PAYMENT_PHASE_4_STUDENT_PAYMENT_AND_MOCK_PROVIDER_IMPLEMENTATION_REPORT.md)

Phase 9.2 explicitly keeps its clean candidate separate from the Maya demonstration and retains provider-neutral student visibility of authorized published assessments. Phase 9.3.2 documents the isolated presentation runtime and its synthetic accounts. These reports establish different deployment scopes; they do not show that the Phase 9.2 candidate was deployed to the active XAMPP runtime.

## Before/after payment-update comparison

The Git working tree contains uncommitted payment integration changes. The current `HEAD` is `2f54e45`; `git log --follow` shows the older tracked Payment Assessment implementation at `51019ee` and no separate commit recording the current Maya-button addition. I compared the tracked baseline (`git show HEAD:<path>`) with the current working tree and the private presentation snapshot. Existing working-tree modifications were preserved.

| Area | Tracked baseline before Maya UI | Current project working tree | Visibility effect |
|---|---|---|---|
| Student assessment query | [`app/petitions.php` at baseline lines 148–160](../app/petitions.php) joined issued fee rows to petitions and filtered by `p.student_id=? AND a.status='issued'`. | [`app/petitions.php` lines 300–314](../app/petitions.php) retains the student ID predicate. The status condition is parameterized: issued-only by default, or issued plus cancelled when explicitly requested. | No new unpaid exclusion. The Student Payment page sets `$includeCancelledAssessments=true`; issued rows still qualify. |
| Student data preparation | Existing paid amount and balance calculation operated on the returned assessment list. | [`app/student_data.php` lines 11–25](../app/student_data.php) calls `student_assessments()` for the authenticated profile ID, computes balance/status for each returned row, then identifies petitions lacking an issued assessment. | No provider dependency and no filtering of returned issued rows by paid state. |
| Payment integration | [`student/student_payment.php` at baseline lines 84–119](../student/student_payment.php) rendered every returned assessment with a View Slip link; no Maya action existed. | [`student/student_payment.php` lines 5–22](../student/student_payment.php) checks Maya availability and looks up an attempt per already-loaded assessment. [`student/student_payment.php` lines 77–78, 92–119](../student/student_payment.php) renders notices and loops over the same assessment array. | Attempt failure sets the Maya flag false and nulls the attempt; it does not unset, skip, or filter an assessment. The gateway flag controls notices/actions only. |
| Maya configuration and attempt lookup | Not present in the tracked baseline. | [`app/maya.php` lines 5–21](../app/maya.php) returns sandbox availability only after environment, feature flag, database-name, and loopback-service checks. [`app/maya.php` lines 102–115](../app/maya.php) returns a found attempt or null for “no attempt”; transport/other errors propagate to the page’s local catch. | Disabled Maya, missing attempt, or service failure does not alter the assessment SQL result. |
| Browser JavaScript | No Maya dialog or button handler. | [`assets/js/student_maya.js` lines 1–21](../assets/js/student_maya.js) binds click/submit behavior to existing `.btn_pay` buttons. | It does not retrieve, hide, or remove assessment rows. |
| Cashier publication | The baseline Cashier publication path already created individual issued assessment rows. | [`app/group_accounting.php` lines 246–266](../app/group_accounting.php) validates the forwarded snapshot and eligible members, inserts an issued `fee_assessments` row for each member, marks the group assessment issued, and commits. [`app/cashier_workflow.php` lines 74–77](../app/cashier_workflow.php) delegates to publication. | An issued individual row exists for PET-2026-0006; publication did not leave a group-only assessment. |

The student query’s core joins to `fee_assessments`, `petitions`, `subjects`, `petition_groups`, and `semesters` were not changed by the payment-button integration. Current optional curriculum/standalone identity joins in [`app/config.php` lines 103–140](../app/config.php) are `LEFT JOIN`s, so absent optional identity-map rows do not eliminate the base fee row. The current query adds useful fields such as latest verified payment and group status; it still filters by the authenticated student and issued assessment status.

The private presentation snapshot differs from the project application. Its [`student/student_payment.php` lines 1–41](</home/kean/.local/share/evsu/payment_phase_9_3/presentation-app-20261207/student/student_payment.php>) loads assessment rows first, then looks up Maya attempts; a caught lookup failure clears the Maya state and disables Maya availability. Its payment-action section is at lines 132–148. Its [`app/petitions.php` lines 301–313](</home/kean/.local/share/evsu/payment_phase_9_3/presentation-app-20261207/app/petitions.php>) uses the same student-owned issued-assessment query shape. The private snapshot is a separate schema-39 dataset/runtime, not the active project database or Phase 9.2 candidate.

## Data trace: all matching CCNA 223 petitions

The following were read-only database checks against the active project database (`evsu_petition_system`, schema marker 42) and the separate private presentation database (`evsu_phase9_3_demo_a73a36f127`, schema marker 39). The `student_assessments()` function was also called in each runtime with a read-only `SELECT` path.

### Active project database

A search across master subject codes and standalone subject identities found one active CCNA 223 petition:

| Relationship | Value |
|---|---|
| Canonical standalone subject identity / subject | 22 / CCNA 223 — Routing and Switching Essentials |
| Petition | 23, status `approved` |
| Owner and group-member student ID | 13 (`TEST.12333`, TEST Student) |
| Group / reference | 28 / `PET-2026-0006` |
| Group assessment | 8, status `issued`, PHP 27,216.00, published `2026-12-06 17:26:59` |
| Individual fee assessment | 13, status `issued`, PHP 27,216.00, issued `2026-12-06 17:26:59` |
| Verified payments | PHP 0.00 |

Calling the current `student_assessments(13, true)` returned **both** assessment 13 (PET-2026-0006, CCNA 223, PHP 27,216.00, issued, PHP 0 paid) and assessment 12 (CCNA 323, PHP 13,392.00, issued, PHP 13,392 paid). Thus a page authenticated as student ID 13 in the active project runtime should show both rows, regardless of Maya being off.

### Currently shared private presentation page

The currently shared browser page is `http://127.0.0.1:8120/student/student_payment.php` and displays **Other Petitioner** in the private presentation runtime. The matching private account is student ID 16 (`SYN-ACTUAL-3c9e039d`). The private database has six CCNA 223 petitions overall, owned by student IDs 13, 18, 19, 20, 53, and 84; none belongs to student ID 16. Its fee rows remain visible only to their respective owners. Calling that runtime’s `student_assessments(16)` returns only student 16’s own issued SYN 106 assessment 124 and no CCNA 223 row.

This explains where the expected row is excluded for the currently shared browser: it has no CCNA 223 petition/assessment for that authenticated student in its own database, before the student assessment renderer runs. It must not receive student ID 13’s PET-2026-0006 row.

The reported description says the student sees only a paid CCNA 323 assessment, but the actual currently shared page displays paid SYN 106. No separate screenshot or student reference for the described CCNA 323 page was available in this audit. The owner of that specific screenshot therefore remains unverified. In the active project database, CCNA 323 assessment 12 is paid and belongs to TEST.12333; other paid CCNA 323 rows belong to other students. Subject code alone cannot identify the authenticated owner.

## Data retrieval and rendering path

1. [`student/student_payment.php` line 4](../student/student_payment.php) enforces the student page role. It sets cancelled-assessment inclusion and requires `app/student_data.php` before checking Maya.
2. [`app/student_data.php` line 11](../app/student_data.php) passes `(int)$accountProfile['student_id']` to `student_assessments()`.
3. [`app/petitions.php` lines 300–313](../app/petitions.php) returns that student’s issued individual assessments. The paid subquery only aggregates verified paid rows; it is not an eligibility filter.
4. [`app/student_data.php` lines 13–25](../app/student_data.php) derives Paid / Partially Paid / Unpaid display state and pending petition rows. It does not remove an issued fee assessment based on payment state.
5. [`student/student_payment.php` lines 9–22](../student/student_payment.php) optionally enriches each existing row with Maya attempt status. The error path sets `$attempt=null` and `$mayaEnabled=false`; no row is removed.
6. [`student/student_payment.php` lines 92–119](../student/student_payment.php) iterates the returned list. Unpaid, partial, failed, and expired states control the Maya button or unavailable-action message. The row itself remains in the table. The paid branch shows the receipt instead.

The current Maya-enabled check is intentionally false for the active database name and project environment. That makes the unavailable-payment notice appear and suppresses the Pay with Maya button, but does not suppress a fee assessment row. Laravel availability, API credentials, internet access, and per-assessment attempt existence are not used by `student_assessments()`.

Cashier’s published queue reads issued individual obligations through [`app/group_accounting.php` lines 294–300](../app/group_accounting.php). Its base rows join the fee row to the petition and student and filter `a.status='issued'`. That is consistent with the issued row traced above.

## Regression assessment

**Evidence of payment-integration visibility regression: none found.** The baseline query already required the same student ID and an issued fee assessment. The current query retains that ownership rule and still returns the issued row for student ID 13. Payment integration changed assessment enrichment and action rendering, not the retrieval source or owner identity. Missing or failed Maya attempts do not exclude rows. Fully paid rows remain included.

**Confirmed exclusion for the currently shared browser:** student ID 16 is in the private demonstration database and has no matching CCNA 223 petition there. The expected assessment belongs to student ID 13 in a different database. This is correct isolation/ownership behavior, not a query regression.

**Uncertainty:** because the student number/account for the separately described CCNA 323-only screenshot was not provided and differs from the currently shared page, this audit cannot establish whether that screenshot was taken as student ID 13 in the active project runtime. If it was, the current read-only function result contradicts the screenshot and a same-runtime authenticated reproduction is needed.

## Recommended next step (no fix implemented)

No code fix is recommended from the current evidence. First confirm that the Cashier and Student tabs use the same application base URL/database and compare the authenticated student ID to the petition owner (13 for the traced PET-2026-0006). Do not weaken student ownership filtering or expose another student’s assessment.

If the owner confirms they are student ID 13 in the active project runtime but still sees only CCNA 323, capture the exact base URL, database/schema marker, authenticated student ID, rendered page, and a read-only result of `student_assessments(13, true)` from that same runtime. Only if that same-runtime reproduction returns the issued row but the HTML omits it should a minimal renderer correction be considered. If the query omits it, inspect the actual row’s status/join fields and schema used by that runtime before changing code.

## Suggested manual test procedure

Use an isolated database clone and two authorized synthetic students; do not alter active accounts or financial records.

1. In one browser profile, authenticate as the synthetic owner of a published, unpaid individual assessment. Confirm the page base URL/database and owner ID match the Cashier record. Verify reference, subject, amount, balance, and unpaid state are visible.
2. Repeat with Maya disabled, with the Laravel service stopped, with sandbox credentials absent in the clone, and with no attempt row. The assessment should remain visible; only the payment action should change.
3. Add a partial verified synthetic payment and confirm the assessment remains visible with its reduced balance. Add a fully paid fixture and confirm it remains visible with receipt/history access and no new Pay Now action.
4. In a second browser profile, authenticate as another synthetic student and request the first student’s assessment page/slip directly. Verify the row is absent and direct access is denied.
5. Create a separate unpublished assessment fixture and verify it does not appear as an issued payable assessment.
6. Compare Cashier publication, individual fee assessment, and student results by numeric student/petition/assessment IDs, not names or subject codes alone.

No implementation, database write, gateway configuration change, or external payment was performed during this audit. Further correction should wait for user authorization.

## Obsidian copy

Matching report: `/home/kean/Documents/EVSU_Knowledge/STUDENT_PAYMENT_ASSESSMENT_VISIBILITY_REGRESSION_AUDIT.md`.
