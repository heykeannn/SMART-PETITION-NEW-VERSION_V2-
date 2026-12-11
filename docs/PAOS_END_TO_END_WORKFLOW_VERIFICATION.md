# PAOS End-to-End Workflow Verification

**Project:** Smart Petitioned Subject Management System EVSU  
**Audit date:** 2026-11-30  
**Scope:** Approval ordering, Accounting/payment gate, PAOS snapshot lifecycle, signatures, PDF details, access, and recovery.  
**Database/migration safety:** No database connection, write, migration, or production document operation was performed for this audit.

## Executive result

The repository already contains the five-role sequential approval workflow, PAOS registry, renderer, private-file storage, authorization, hash verification, and retry path. The audit found one material approval defect and one schema limitation:

1. **Payment verification automatically inserted an approved Accounting-stage record.** This let payment verification impersonate the distinct Accounting approval decision. That insertion was removed. Receipt verification now records payment only; an authenticated Accounting approver must separately use the stage-2 workflow action, which enforces full payment.
2. **The PAOS schema allowed only one version per workflow stage and one version per assessment.** An assessment publication creates the reviewable financial PAOS, but the schema then prevented a later append-only revision recording the actual Accounting approver. The application and fresh-install schema now support a post-approval stage-2 revision, and migration 025 was added. **Migration 025 was not run. Until an authorized deployment applies it, this part of the repair is not operational against a database retaining the old unique indexes.**

Existing stage-2 approvals written by the former automatic-payment path were not inspected or rewritten. They may need an authorized records review to establish whether they correspond to a separate Accounting approval; this audit does not infer or fabricate approval intent.

The code changes were inspected and editor diagnostics found no reported problems. A complete workflow run, PDF generation run, SHA-256 check, or database fixture test could not be performed: PHP CLI is unavailable in this environment and no isolated/authorized test database was available. Do not treat this report as end-to-end runtime verification.

## Requirement classification

Statuses below distinguish source-level evidence from runtime verification. “Implemented and verified” means the source path was inspected; it does not imply that the corresponding live workflow was exercised during this audit.

| Requirement | Classification | Evidence / limitation |
|---|---|---|
| Mandatory sequence: Department Head → Accounting → Campus Director → VPAA → President; Super Admin excluded | **IMPLEMENTED AND VERIFIED** | Server-owned `PETITION_WORKFLOW`, actor-role/step check, locked group row, and ordered prefix check in [app/petitions.php](../app/petitions.php). Workflow role queue in [workflow.php](../workflow.php). Super Admin approval is explicitly denied. |
| Queue visibility moves to the next authorized role after approval | **IMPLEMENTED AND VERIFIED** | The shared workflow query selects the actor's next sequence after the maximum approved sequence. Accounting is stage 2; executive queues also require the preceding approved prefix and full payment. No separate notification delivery was tested. |
| Department Head approval, assignment requirement, one PAOS registry/control per group, initial student/instructor/approver snapshot | **IMPLEMENTED BUT NOT VERIFIED** | Department Head approval requires a valid assigned instructor and eligible petitioners; committed stage-1 approval invokes PAOS generation. Registry has one row per group and a generated unique control number; the snapshot stores the assigned instructor, deduplicated petitioner list, and actual approver from the approval row. See [app/petitions.php](../app/petitions.php), [app/group_accounting.php](../app/group_accounting.php), and [app/paos.php](../app/paos.php). No runtime generation was possible. |
| Accounting formula and substituted financial values | **REPAIRED AND VERIFIED (source-level)** | The PAOS uses the existing `assessment_total()` calculation and published `group_assessments`/`fee_assessments`. The rendered statement now includes rate × applicable hours (or the authorized fixed amount), total payable, petitioner count, and each petitioner's issued share beside their name. Share count and sum are checked against the published assessment before rendering. See [app/group_accounting.php](../app/group_accounting.php), [app/paos.php](../app/paos.php), and [app/paos_pdf.php](../app/paos_pdf.php). PDF runtime output could not be exercised. |
| Payment verification does not approve; Accounting approval requires fully verified payment | **REPAIRED AND VERIFIED (source-level)** | Removed the automatic stage-2 approval insert from `record_assessment_payment()`. `process_group_approval()` independently checks `group_fully_paid()` for stage 2 and records the authenticated employee/time only on the explicit decision. No database fixture was run. |
| Accounting approval identity/time and PAOS refresh retaining control number/history | **IMPLEMENTED BUT BROKEN pending migration 025** | Accounting approval now triggers an append-only stage-2 PAOS revision from the real approved record. Its employee name/time are recorded in the snapshot and version metadata. Migration 025 removes the unique-per-stage and unique-per-assessment restrictions while retaining version, file, and approval uniqueness. Until that migration is applied, an existing schema can reject the new revision. |
| Campus Director, VPAA, and President approval names/times and next-stage handoff | **IMPLEMENTED BUT NOT VERIFIED** | Existing `process_group_approval()` commits the approval actor/time and invokes the corresponding stage PAOS generation; snapshots preserve earlier signatories. The role queue is sequence-driven. No end-to-end role run was available. |
| No premature/hardcoded approver names; historical names preserved | **IMPLEMENTED AND VERIFIED (source-level)** | Signatory names come from the employee linked to the successful approval. Stage-2 assessment publication leaves the Accounting signatory blank; the name is added only by the approval revision. Snapshot JSON stores the name so later employee profile changes do not rewrite prior PDF history. Printed names are not digital signatures. |
| PAOS valid PDF, private storage, checksum, authorization, no overwrite, retry | **IMPLEMENTED BUT NOT VERIFIED** | Existing code writes to a private Linux-compatible `UPLOAD_DIR/paos` using temporary file + rename, validates the `%PDF-` prefix, stores SHA-256 and version metadata, and verifies hash/path/authorization on view/download. Generation errors are marked retryable without repeating the committed approval. No filesystem/PDF runtime, endpoint, or failure-injection test ran. |
| End-to-end verification and final PAOS completeness | **NOT VERIFIED** | No isolated database or PHP CLI was available. See scenario matrix below. |

## Root causes and repairs

### Payment verification bypassed the Accounting approval action

Before repair, `record_assessment_payment()` in [app/group_accounting.php](../app/group_accounting.php) inserted sequence 2 with `status='approved'` and the employee who recorded the final receipt whenever `group_fully_paid()` became true. That conflated two separate events and could move the queue to Campus Director without a distinct Accounting approval.

**Repair:** receipt verification only inserts the verified payment and audit event. The Accounting actor must separately approve through [workflow.php](../workflow.php). The shared approval service validates the actor role, sequence, employee identity, expected stage, and full-payment condition.

### Duplicate approval rows could be rewritten

Before repair, if a row already existed for a group/stage, `process_group_approval()` updated its approver, decision, remarks, and action time. That allowed an existing decision to be replaced.

**Repair:** the service now rejects a decision if the stage already has an approval row. The group row lock and database unique `(group_id, sequence_no)` constraint continue to serialize competing decisions.

### PAOS needed an append-only Accounting approval revision

Stage 2 is first generated on assessment publication so Accounting can review the published computation. The prior schema had `uq_paos_stage` and `uq_paos_assessment`, so it could not retain both that financial preview and a later version containing the actual Accounting approval.

**Repair:** stage 2 can now have an initial published-assessment version and a later append-only approval revision. Version numbers remain unique and increasing; the control number remains tied to the one-per-group registry. The revision includes both the approved assessment and actual Accounting approval provenance. Failure recovery recognizes a failed stage-2 revision and retries it without repeating approval. These code changes require migration 025 before use on an existing database.

### Financial information was too condensed

The previous financial statement displayed a generic fixed-compensation label or an hourly product and only a generic message for varying student shares.

**Repair:** the PAOS statement now describes the substituted authorized rate/hours and total amount payable, while each petitioner's line displays that petitioner's issued amount. The generated snapshot validates that published student shares sum exactly to the group assessment total. No rates, hours, or charges were added or changed.

## End-to-end scenario matrix

| Scenario | Classification | Evidence / result |
|---|---|---|
| Initial PAOS generation after Department Head approval | **NOT VERIFIED** | Hook and snapshot path exist; PDF runtime unavailable. |
| Actual Department Head name and assigned instructor appear | **IMPLEMENTED BUT NOT VERIFIED** | Snapshot queries approval actor and assigned instructor; no generated PDF inspected. |
| Accounting financial computation matches published assessment | **IMPLEMENTED BUT NOT VERIFIED** | Existing published amounts feed PAOS and the code checks count/sum; renderer/database execution unavailable. |
| Incomplete payment blocks Accounting approval | **IMPLEMENTED AND VERIFIED (source-level)** | `process_group_approval()` checks `group_fully_paid()` before stage 2. |
| Full payment with no Accounting approval does not forward | **REPAIRED AND VERIFIED (source-level)** | Payment service no longer creates approval rows; stage-3 prefix requires an approved stage 2. |
| Accounting approval records actor/time and updates PAOS | **IMPLEMENTED BUT BROKEN pending migration 025** | Code path is implemented; the migration was intentionally not executed. |
| Campus Director approval and forwarding | **IMPLEMENTED BUT NOT VERIFIED** | Sequence/role guards and stage-3 PAOS hook exist; no runtime run. |
| VPAA approval and forwarding | **IMPLEMENTED BUT NOT VERIFIED** | Sequence/role guards and stage-4 PAOS hook exist; no runtime run. |
| President approval finalizes petition and PAOS | **IMPLEMENTED BUT NOT VERIFIED** | Stage 5 sets petition/group approved and PAOS finalized after document generation; no runtime run. |
| Duplicate and unauthorized approval prevention | **REPAIRED AND VERIFIED (source-level)** | Existing-row rejection added; actor role/employee/sequence checks and locked group remain. No concurrency test run. |
| Authorized view/download and checksum validation | **IMPLEMENTED BUT NOT VERIFIED** | Existing endpoint checks role/scope, safe path, and SHA-256; no HTTP/file check run. |
| PDF generation failure and recovery without duplicate approval | **IMPLEMENTED BUT NOT VERIFIED** | Retry path reuses committed approval and now distinguishes a stage-2 revision; failure-injection test unavailable. |
| Appropriate revision available before each approval | **IMPLEMENTED BUT NOT VERIFIED** | Accounting can view the published-assessment revision; executive view rules check prior stage/payment. Full browser role access not exercised. |
| Final document completeness and checksum | **NOT VERIFIED** | No final PDF was generated or inspected in this environment. |

## Files changed

- [app/group_accounting.php](../app/group_accounting.php) — removed implicit Accounting approval from receipt verification.
- [app/petitions.php](../app/petitions.php) — reject duplicate stage decisions instead of overwriting them.
- [app/paos.php](../app/paos.php) — distinguish published assessment from actual Accounting approval, generate append-only stage-2 approval revision, retain identity/time, validate published shares, and recover the revision without repeating approval.
- [app/paos_pdf.php](../app/paos_pdf.php) — expose the substituted formula, amount payable, petitioner count, and per-student issued amounts in the existing form output.
- [assets/database/schema/current_schema.sql](../assets/database/schema/current_schema.sql) — align fresh-install PAOS version constraints with append-only same-stage revisions.
- [assets/database/migrations/025_paos_accounting_approval_revisions.sql](../assets/database/migrations/025_paos_accounting_approval_revisions.sql) — add the required upgrade; **not executed**.

## Verification performed and not performed

**Performed:** inspected approval, payment, queue, PAOS generation, renderer, access/integrity code, canonical schema, and prior PAOS audit/repair reports. VS Code problem diagnostics reported “No errors found” for the four changed PHP files.

**Not performed:** PHP `-l` (neither `php` nor `/opt/lampp/bin/php` is present), synthetic PDF execution, DB-backed tests, authenticated browser workflow, isolated database setup, migration execution, active database read/write, file checksum runtime check, or failure-injection test. Existing [tests/test_approval_remarks_workflow.php](../tests/test_approval_remarks_workflow.php) writes fixture rows and was not run without a confirmed isolated database.

No existing PAOS record, control number, employee permission, database, migration state, Petition Activity, or unrelated UI component was changed.

## Required next steps

1. Review migration 025, take the authorized target-database backup, and apply it only during the approved maintenance procedure. Do not assume the active schema has it.
2. In a disposable restored database, run the approval/payment integration fixture and extend it to execute the full five-stage path, including stage-2 preview plus Accounting approval revision.
3. Render and inspect each revision using the installed Linux TCPDF runtime; verify the original control number is constant, financial totals/shares match issued records, actor names/times match approval rows, version hashes verify, and final status is finalized.
4. Exercise incomplete payment, payment-without-approval, duplicate/unauthorized decisions, concurrent retry, storage/render failure, recovery, and role-scoped view/download in the isolated environment.
5. Reconcile the active schema version with the most recent authorized deployment record before any production claim.
6. Review any historical stage-2 approval rows that may have been auto-created on final payment. Preserve the audit trail and correct records only through an authorized, documented process.
