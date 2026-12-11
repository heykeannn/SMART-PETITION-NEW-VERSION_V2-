# Payment Phase 3 — Accounting and Cashier Implementation Report

Date: 2026-12-04 (Asia/Manila)  
Outcome: **Phase 3 implemented and acceptance-tested in private staging. Not deployed to the active application or database.**

## Executive result

The Phase 2.3 runtime gate was satisfied: Apache and MariaDB are running, the local site responds over HTTP, and the active database is `evsu_petition_system` at marker 34. The previously required non-mutating HTTP and authenticated-route checks passed, so Phase 3 proceeded in a separate mode-0700 staging copy and an isolated synthetic database.

Phase 3 adds Super Admin Cashier account management, Cashier authentication/dashboard and assessment queue, an Accounting-to-Cashier assessment handoff, Cashier publication of the unchanged assessment snapshot, and student visibility of published individual assessment obligations. Migration 035 and the end-to-end workflow passed in the isolated database. The existing manual approval chain and PAOS V1–V6 generation remained intact in the browser regression.

The only application defect found during testing was a call to an undefined schema-readiness function in the new handoff code. The staged implementation now calls the existing `cashier_schema_ready()` guard; no authorization check was weakened. The final latest browser run passed all 48 assertions, and the notification retry/security suite passed all 15 assertions.

## Phase 2.3 runtime and active-environment gate

The latest Phase 2.3 report was reviewed before testing. The active service and database checks were:

| Check | Result |
|---|---|
| Apache (`/opt/lampp/bin/httpd`) | Running |
| MariaDB (`/opt/lampp/sbin/mariadbd`) | Running |
| `http://localhost/SMART-PETITION-BACKUP/` | HTTP 200 |
| Active database identity | `evsu_petition_system` |
| Active schema marker | 34 |
| Migration 034 tables | Present |
| Application migration-034 readiness helpers | Both ready |
| Active application changes for Phase 3 | None |
| Active database changes for Phase 3 | None; migration 035 not applied |

Previously completed Phase 2.3 route checks recorded 16 PASS outcomes, including unauthenticated redirects for protected student and employee pages. This phase did not repeat those checks or the earlier 205-assertion Phase 2 acceptance suite.

## Private staging and test isolation

- Staging application: `/home/kean/.local/share/evsu/phase3_staging/phase3-ruJIxy` (private directory, mode 0700; outside Apache document root).
- Staging patch: `/home/kean/.local/share/evsu/phase3_staging/PAYMENT_PHASE_3_PRIVATE_STAGING.patch` (68 KB; 691 lines).
- Test database: `evsu_phase11_test_183451d57d`, created from the documented synthetic fixture, with marker 34 before applying migration 035.
- Test database runtime account had SELECT/INSERT/UPDATE/DELETE grants only on the isolated database; access to `evsu_petition_system` was denied.
- Uploads, sessions, temporary files, and generated PAOS documents were stored under the private test task directory. The HTTP environment used loopback-only ports 8111/8112, a local mail sink, and `sendmail_path=/bin/false`; port 8112 had final PAOS distribution disabled.
- Browser logins used synthetic student and employee identities only. No real mail, OTP, provider transaction, or production account was used.
- After testing, the existing safety helper verified every production table’s full-row fingerprint and removed only the database and runtime account created by this test execution. Evidence screenshots, browser results, and the generated synthetic PDF were retained under `/tmp/evsu-phase11-3jyfdX/evidence/`.

## Implementation delivered in staging

### Cashier account and access

Super Admin can create, edit, deactivate, and reactivate Cashier employee accounts through the existing User Management interface. New accounts follow the existing temporary-password and forced-change flow. The Cashier role is kept out of the official workflow approval role set and does not gain Super Admin or Accounting routes.

Cashier routes require the `cashier` role server-side and fail closed if migration 035 is unavailable. The Cashier dashboard summarizes forwarded assessments, published assessments, paid groups, and outstanding payment obligations. The queue supports searching by petition group reference or subject, displays the saved financial snapshot and individual allocation preview read-only, accepts publication only for forwarded assessments, and supports a controlled return to Accounting with a recorded reason.

### Accounting handoff and publication controls

Accounting continues to compute and save drafts with the existing financial calculation. A draft can be forwarded only after a transaction locks the group and assessment and revalidates instructor assignment and eligibility, authorized rate, subject identity/type/units, multiplier, week count, formula result, and eligible member count. Forwarding records an immutable workflow event and does not issue payable student assessments.

Cashier publication is a separate authorized operation. It requires the forwarded state, revalidates the same snapshot, allocates integer cents using the existing remainder-safe allocation, inserts one individual obligation per eligible member, marks the group assessment issued, and records the publisher and event. Cashier cannot submit an alternate financial amount. The existing Accounting payment verification page and official approval chain remain Accounting-controlled.

The role is not added to `petition_approvals`, `workflow.php` approval stakeholders, PAOS signatories, or PAOS access roles. Cashier publication does not itself approve a petition.

### Migration 035

Staged migration [035_cashier_role_and_assessment_forwarding.sql](../assets/database/migrations/035_cashier_role_and_assessment_forwarding.sql) adds `cashier` to `users.role`, creates the InnoDB `group_assessment_workflow_events` history table with restrictive foreign keys and the expected indexes, and records schema marker 35. It does not alter approval-role enums, assessment history, payments, or PAOS documents.

The migration was applied twice only to the isolated marker-34 clone. The pre-migration and post-migration fingerprints matched for eight historical tables: `group_assessments`, `fee_assessments`, `payments`, `petition_groups`, `petition_group_members`, `petition_approvals`, `paos_documents`, and `paos_document_versions`. Acceptance also verified marker 35, the Cashier role enum, Cashier exclusion from approval roles, InnoDB, the expected indexes, and both foreign keys. The test database later received synthetic workflow records for the browser tests; these are not part of the migration-preservation comparison.

## Actual acceptance results

### Authenticated browser workflow

The latest Chromium run executed 48 assertions and passed 48, with zero failures. The isolated browser flow verified:

- Super Admin login; Cashier account management and normal Cashier login; required temporary-password replacement; Cashier dashboard.
- Student petition submission, Department Head evidence review, instructor assignment and approval, and PAOS V1 creation.
- Accounting’s six-week synthetic LEC computation using the existing 1.15 multiplier, draft save, and forwarding. The displayed synthetic calculation was `₱201.71 × 3 units × 6 weeks × 1.15 = ₱4,175.40`.
- No individual fee assessment existed before Cashier publication; a forwarded assessment was visible in the Cashier queue as read-only.
- A forged amount field was rejected with HTTP 400 and caused no financial record change.
- Cashier publication created the payable assessment for the eligible member; the sum of individual centavo obligations equaled the group assessment.
- The authorized synthetic student saw the published assessment in Student Payment.
- Accounting, Student, and Cashier direct-route authorization boundaries; Cashier could not reach Accounting assessment/payment routes, Super Admin instructor-rate controls, or official approval actions.
- Existing Accounting manual payment verification and the unchanged manual sequence: Accounting → Campus Director → VPAA → University President.
- PAOS V1–V6, automatic signatory population, final inbox notification, authenticated notification link, preview and download, SHA-256 response-header match, stale-version rejection, cross-group and nonmember denial, distribution-disabled denial, faculty denial, and anonymous authentication requirement.

The browser evidence is retained at `/tmp/evsu-phase11-3jyfdX/evidence/`. The PDF artifact SHA-256 is `4ca4585f36492aa4d647fc4f19347a6ad184b44b994da788593b72e452d2cacb`. `pdftotext` verified the generated document contains the fixed form code `EVSU-ACA-F-012`, the synthetic subject, and existing signatory sections. The browser also verified the HTTP body hash against the server-provided stored SHA-256.

Representative screenshots:

![Super Admin Cashier account creation](../../../../../tmp/evsu-phase11-3jyfdX/evidence/phase3-cashier-account-created.png)

![Cashier dashboard](../../../../../tmp/evsu-phase11-3jyfdX/evidence/phase3-cashier-dashboard.png)

![Student final notification](../../../../../tmp/evsu-phase11-3jyfdX/evidence/03-final-notification.png)

![Authorized student PAOS view](../../../../../tmp/evsu-phase11-3jyfdX/evidence/02-member-final.png)

### Notification retry and PAOS release regression

The targeted PHP notification acceptance suite passed all 15 assertions on the final, fully paid synthetic browser group. It verified one final notification per eligible member, exact recipient matching, exclusion of unrelated group members, stable event keys, retry idempotency, recovery of one missing notification without duplication, and that disabled distribution, incomplete PAOS, invalid final status, or a bad stored hash prevent both notification and release. Negative mutations ran inside transactions and were rolled back.

The synthetic fixture available to this run had one eligible member in the browser-tested fully paid group; it did not contain the historical eight-member fixture assumed by an older test copy. That stale expectation was corrected in the private test copy to use the actual synthetic group and its exact eligible-member set. No production or application recipient rules were changed.

### Migration and syntax checks

| Test set | Result |
|---|---:|
| Latest authenticated browser acceptance | 48 PASS, 0 FAIL |
| Notification and PAOS release regression | 15 PASS, 0 FAIL |
| Migration 035 isolated acceptance bundle | PASS; 8 historical table fingerprints preserved |
| PHP syntax checks on changed PHP files | 13 PASS |
| Final synthetic browser PDF | Valid PDF; SHA-256 verified |
| Final active production table fingerprints | PASS; unchanged from test setup snapshot |

Final Phase 3 run classification: **77 PASS outcomes** (48 browser + 15 notification + 13 syntax + 1 grouped migration acceptance), **0 FAIL**, **0 BLOCKED**. The separate, previously completed Phase 2.3 HTTP checks add 16 historical PASS outcomes and are not included in the 77. Ancillary paths not separately exercised include Cashier-return-to-Accounting followed by re-forwarding and a multi-member payment-allocation browser case; the tested browser group had one eligible member. Neither was needed for the listed Phase 3 acceptance flow.

During test development, the first handoff attempt exposed an undefined function call (`assessment_workflow_schema_ready()`) in the new staged workflow. The correct existing schema guard is `cashier_schema_ready()`. After replacing those two erroneous calls, the Accounting handoff and Cashier publication passed through the authenticated browser workflow. An early test-only eligible-member SQL query also used a nonexistent membership-status column; it was corrected to mirror the application’s authoritative eligibility joins. These are resolved staging findings, not outstanding failures.

## Staged file inventory

The reviewable patch includes changes to:

- `app/auth.php`, `workflow.php`, `app/cashier_workflow.php`, `app/group_accounting.php`, `app/accounting_assessment_view.php`, and `app/accounting_table.php`.
- `accounting/accounting_assessments.php`.
- `superadmin/management.php` and `superadmin/management_action.php`.
- `cashier/cashier_dashboard.php`, `cashier/assessment_queue.php`, and `cashier/components/cashier_sidebar.php`.
- `assets/database/migrations/035_cashier_role_and_assessment_forwarding.sql` and `assets/database/schema/current_schema.sql`.
- Isolated migration and browser regression scripts in `tests/`.

The exact staged diff is `/home/kean/.local/share/evsu/phase3_staging/PAYMENT_PHASE_3_PRIVATE_STAGING.patch`. None of these application or migration edits were copied into the active project tree.

## Financial policy, approval, and scope preservation

The existing cent-based formula and multipliers were preserved: Lecture 1.15 and Laboratory 1.20. The six-week value above is a clearly synthetic browser fixture only. The institutional duration-factor conflict between 6 and 18 remains unresolved and was not changed. No new rate, formula, prerequisite, or PAOS policy was introduced.

The official approval chain remains Department Head → Accounting → Campus Director → VPAA → President. All approvals remained manual. The browser regression generated the existing PAOS V1–V6 lifecycle and verified the existing final release controls; no Cashier or Super Admin signatory was added. PayMongo, GCash, mock payments, Cashier reconciliation, Group Payment Certification, and new PAOS release behavior remain out of scope and unimplemented.

## Production and working-tree safety

- Active database rechecked after testing: `evsu_petition_system`, marker 34. Migration 035 was not applied there.
- A full-row production table fingerprint comparison passed before cleanup; the cleanup helper repeated the comparison before dropping only the test-created database and runtime account.
- Production PAOS distribution settings, student/employee data, instructor rates, assessments, payments, approval records, and PAOS records were not modified by Phase 3.
- Apache and MariaDB were left running; the production website continued to return HTTP 200.
- The existing Git status count before the new Phase 3 report was 388 entries, matching the previously observed dirty worktree. No reset, clean, checkout, revert, or active application edit was performed. The report is a new documentation deliverable; the implementation remains in the private staging directory.

## Deployment and recovery

This is a staging implementation, not a production release. Before any future deployment, review the patch, schedule a separate maintenance window, back up and rehearse restoration, verify the target schema and application revision, apply migration 035 to the authorized target only, and run a controlled post-deployment smoke test. Do not apply the migration to the active database as part of this report. If a future migration is partial, preserve evidence and existing data; do not drop the additive workflow table automatically. Restore from backup only under separately authorized recovery and reconciliation.

## Readiness assessment

| Area | Assessment |
|---|---|
| Phase 2.3 runtime prerequisite | **PASS** |
| Cashier and Accounting handoff implementation | **PASS in private staging** |
| Migration 035 | **PASS in isolated testing; NOT deployed to active database** |
| Existing PAOS and notifications | **PASS for tested synthetic workflow and release cases** |
| Active application / production data | **Unchanged by Phase 3** |
| Deployment readiness | **Requires patch review and a separately authorized deployment window** |
| Later payment-provider / reconciliation phases | **Not implemented** |

Phase 3 acceptance is complete in private staging. This report does not authorize production migration 035, production code deployment, or Phase 4 work.
