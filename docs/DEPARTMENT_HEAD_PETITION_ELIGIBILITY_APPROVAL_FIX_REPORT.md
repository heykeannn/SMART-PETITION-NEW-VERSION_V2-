# Department Head Petition Eligibility and Approval Fix

**Date:** 2026-12-07 (Asia/Manila)  
**Scope:** Department Head approval eligibility, explicit Evaluation decision, and its PAOS/student notifications. Corrected on 2026-12-07 so individual petitions become `approved` only after the existing Approve Petition Group button is submitted. This task's tests did not submit or edit a live petition.

## Confirmed root cause

`department_head/view_petition.php` calls `process_group_approval()`. Before any document checks or transaction writes, that service called `eligible_group_members()`, which joined `student_term_enrollments` on **the petition's exact semester**. Current student submission and offering eligibility require a verified `enrolled` row for the student, but allow a petition offering from another academic term. The mismatch made PET-2026-0006's one member disappear from the approval query and raised “There are no eligible petitioners to approve.” The group transaction rolled back before an approval, status update, PAOS, or notification was inserted.

The shared member query now uses an `EXISTS` check for an enrolled student term, matching submission without multiplying members who have several enrollment rows. It also requires the membership's exact petition/student/group, an active student account, and a nondeleted student. `pending` petitions are explicitly included in this query. Department Head approval refuses a mixed group if any active petition is not in that eligible set; it does not silently approve an ineligible student or automatically reject one. This preserves the group-level decision and financial/PAOS membership snapshot.

## Read-only findings for PET-2026-0006 before the correction

| Check | Observed |
| --- | --- |
| Group / petition | Group 28, petition 23; both `pending`; one member; zero approval, PAOS, or notification rows |
| Term / enrollment | Petition term 7 (2023–2024, 2nd Semester); student's sole verified `enrolled` row is term 5. Old query: **0** members; corrected policy query: **1** |
| Target | CCNA 223; target document 14 `verified`; stored OCR claim and original image show grade **5.0** |
| Prerequisite | Saved configuration 12 has CCNA 213 identity 33 as its one edge. Proof 2 and its academic record are both `verified`; official review outcome is `passed`. The original image visibly shows **2.4** for CCNA 213. `student_subject_records.recorded_grade` is NULL; the application stores the reviewer's passed outcome separately from the numeric grade. |
| Instructor / identities | Assigned faculty 12 is active in the Computer Department with PHP 420.00/hour. Exact target and prerequisite identities are `VERIFIED`. |
| Offering / files | The exact term offering is active and accepting petitions. Both original evidence files exist and their SHA-256 hashes match the database. |

At the initial inspection, the active Apache log had no group-28 approval or PAOS failure entry; it contained an older, unrelated group-22 PAOS notice. The initial live read-only query found group and petition `pending`, with no approval or PAOS. This task issued no production DML, migration, or live approval request.

**Subsequent live-state change observed read-only:** While this correction was being tested in the isolated database, group 28 changed externally. The later query found individual petition 23 `approved`, group 28 `under_review`, Department Head approval row 50 (employee 1, acted at 2026-12-06 17:24:04 UTC), one `petition_department_approved` notification, and PAOS V1. A further read found an issued group assessment and PAOS V2; no Accounting approval decision row was present at that read. The application recorded an approval audit row for actor user 2. These persisted records establish the current state, but a database read alone cannot establish which browser control was used. No duplicate live approval was submitted by this task.

## Changes

- `app/group_accounting.php`: align `eligible_group_members()` with the verified-enrollment policy used by student submission. This same list feeds Department Head approval, Accounting, and PAOS.
- `app/petitions.php`: keep the authorized, locked transaction; reject mixed eligible/ineligible groups; change each eligible active individual petition from `pending`/`under_review` to `approved` only after the explicit Department Head decision; move the group to `under_review` for Accounting; insert one student approval notification per eligible petition within the transaction. A row-count check rolls back if membership changes. The existing duplicate-stage guard and PAOS post-commit generator remain in use.
- `app/paos.php`: align final PAOS notification and student authorization enrollment checks with the same policy, while retaining final V6, membership, active-account, payment, integrity, and distribution gates.
- `app/notifications.php`: link the Department Head approval notification to that student's petition detail through the existing inbox renderer.
- `department_head/view_petition.php`: show a specific Accounting/PAOS success message only when V1 exists; show a retry-pending message if generation did not complete.
- `workflow.php`: remove Department Head access to the shared approval queue, including its POST route. The existing Department Head Evaluation form is now the only authorized interface for Department Head approve/reject decisions; other approval roles retain their queue access.
- `tests/test_department_head_eligibility_approval_isolated.php`: synthetic regression covering the affected cross-term pattern and approval safeguards.

The existing Evaluation form and `assets/js/approval_remarks.js` were inspected and left unchanged. Suggested chips are `type="button"` and only populate the remarks field. Typing remarks also only updates that field. The existing Approve and Reject submitters remain the sole Department Head decision controls. Evidence review and instructor assignment call separate handlers and never invoke group approval. An authenticated Department Head received HTTP 403 for both GET and a valid-CSRF POST to the former shared queue; the targeted synthetic group stayed `pending` with zero approval rows. An authenticated Accounting user still received HTTP 200 on that shared queue.

No UI redesign, financial formula, payment integration, schema, PAOS document format, prerequisite configuration service, or Student All Available Subjects acceptance file was changed.

## Isolated verification

The test database `evsu_dept_eligibility_test_20261207` was cloned from an existing **synthetic** fixture, with separate private uploads and sessions. The corrected test run passed **35 checks**:

| Scenario | Result |
| --- | --- |
| Target verification, prerequisite review, instructor assignment | Each leaves the individual petition and group `pending`, with no approval decision |
| Suggested remarks and typed remarks in rendered Evaluation form | Populate the field only; petition remains `PENDING` until Approve button click |
| Verified target 5.0 and verified passing prerequisite; PET-2026-0006 cross-term pattern; one eligible petitioner | Individual petition `approved`; group `under_review` for Accounting; instructor retained |
| Verified target with no configured prerequisites | Approved; PAOS V1 generated |
| Failed prerequisite, missing configured evidence link, pending prerequisite review | Each blocked; no approval |
| Unverified target evidence | Blocked |
| Missing instructor | Blocked |
| Two eligible petitioners | Both advanced and each received one notification |
| Mixed eligible and ineligible petitioners | Entire group stayed pending; no ineligible petition was advanced |
| Duplicate approval submission | Blocked; approval and PAOS counts stayed at one |
| Reject button with empty or suggested-only remarks | Blocked in browser and service; valid substantive remarks recorded one rejection |
| PAOS generation and Accounting handoff | V1 stored, group available to Accounting |
| Student/Department Head synchronization | Authenticated browser showed the individual petition `APPROVED` on both sides while the group was `under_review`; student inbox showed the linked approval notification |
| Grade boundaries and authorization | Target 5.0 and prerequisite 1.0–3.0 preliminary rules retained; out-of-range/failed grades rejected; Super Admin approval denied; Department Head shared-queue GET/POST denied (403) |

An authenticated Department Head browser test clicked a suggested remark and typed remarks without submitting; both left the petition pending. The existing Approve Petition Group button returned the PAOS success message, produced exactly one approval and PAOS V1, set the individual petition `approved`, and moved the group to `under_review`. An authenticated synthetic student saw `APPROVED` and the linked inbox notification. The Reject Petition Group button blocked empty and suggested-only remarks, then recorded a valid rejection. PHP syntax checks passed for the touched PHP files; scoped `git diff --check` passed. Browser screenshot: `/home/kean/.local/share/evsu/dept_eligibility_20261207/correction-approved.png`. Detailed results are in `correction-test-results.txt` in the same private directory.

## Remaining action and reproduction

PET-2026-0006 has since received its Department Head approval. **Do not submit another decision for group 28.** The exact historical reproduction was: with the old member query, open `/department_head/view_petition.php?id=28` as the scoped Department Head, review CCNA 223 grade 5.0 and CCNA 213 passing evidence, and click the existing **Approve Petition Group** button; the old query returned zero because the student was enrolled in term 5 while the petition used term 7. The corrected behavior was reproduced on an isolated synthetic group with the same cross-term relationship: the explicit button set the individual petition to `approved`, moved the group to `under_review` for Accounting, recorded the approval, generated PAOS V1, and notified the student. If PAOS storage fails after a committed approval, the page reports that generation needs retry; it must not submit a second approval. Rejection requires the existing **Reject Petition Group** button and substantive remarks.

The database does not retain the prerequisite's numeric reviewed grade in `recorded_grade`; it retains the official `passed` outcome and verified original. This task did not reinterpret or rewrite that academic review. No additional curriculum activation or legacy identity confirmation was introduced.
