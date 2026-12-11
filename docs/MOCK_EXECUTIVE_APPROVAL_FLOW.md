# Mock Executive Approval Flow — Isolated Test Implementation

**Project:** EVSU Smart Petitioned Subject Management System  
**Project path:** `/opt/lampp/htdocs/SMART-PETITION-BACKUP`  
**Document date:** 2026-12-08  
**Status:** Implemented in the working tree; isolated/test-only; source-verified; not accepted by a current report; not production.  
**Scope of this document:** a flow and implementation description. It is not an acceptance report and does not claim that a test, migration, browser run, or database change was executed.

## 1. Bottom line

The current source contains an isolated mock executive approval flow. A manual Accounting approval on an otherwise ready petition group can trigger automated Campus Director, VPAA, and University President decisions only in a guarded isolated test environment.

The flow:

- writes explicit `mock_test` approvals with null approver employee IDs and a non-institutional actor label;
- records each stage in a `mock_executive_approval_runs` ledger;
- generates the next PAOS revisions, including final V6;
- sends test-only inbox notifications;
- does **not** create genuine executive signatures;
- does **not** authorize institutional student release, because the PAOS release guard still requires five genuine manual approvals;
- is hard-coded to one isolated demonstration database and account, not to the institutional database.

The newest report in `docs/`, `CAMPUS_DIRECTOR_VPAA_PRESIDENT_MOCK_AUTO_APPROVAL_IMPLEMENTATION_REPORT.md` dated 2026-12-08 09:13, says the flow was BLOCKED and that no application source was edited. That report is stale. The working tree contains `app/mock_executive_approvals.php`, migration `045_isolated_mock_executive_approvals.sql`, `tools/migrate_045_mock_approval.php`, and integration edits to `app/petitions.php` and `app/paos.php`, all timestamped around 09:27–09:33. There is no later acceptance report. The correct current status is therefore **implemented but unverified and uncommitted**, not blocked.

## 2. What this flow is and is not

It is:

- an isolated test harness for exercising the existing five-stage petition/PAOS pipeline;
- a way to exercise PAOS V4–V6, mock provenance, and the student-release denial path without five real executives;
- a demonstration flow for academic software testing.

It is not:

- a production approval automation;
- an electronic signature or institutional authorization;
- a substitute for real Campus Director, VPAA, or President decisions;
- a public admin action or a route that any executive can trigger;
- a feature that should be enabled on `evsu_petition_system` or any production database.

## 3. Trigger and guard conditions

The trigger is a **manual Accounting approval at sequence 2**, not a button on the executive dashboards. `workflow.php` calls `process_group_approval()` for the authenticated Accounting user. After the Accounting approval transaction commits, `app/petitions.php:646-653` calls `mock_exec_after_accounting_approval()` only when the following initial guard conditions are true:

- `APP_ENV === 'test'`;
- `EVSU_MOCK_EXECUTIVE_APPROVAL_ENABLED` is `1`;
- the runtime is the exact isolated demonstration database `evsu_phase9_3_demo_a73a36f127`;
- the runtime user is `maya_demo_a73a36f127`;
- the database connection is loopback-only;
- the schema is at marker 45 with the mock provenance columns and run table;
- the runtime account cannot read `evsu_petition_system`;
- the Accounting approval is a genuine `manual` approval by the same authenticated Accounting employee.

Each mock stage then runs the additional stage preconditions in section 5.3: group `under_review`, valid assigned instructor, complete preceding approvals, full payment, and the GPC certification gate when `GPC_ACCOUNTING_APPROVAL_REQUIRED` is enabled.

Before the Accounting approval, `app/petitions.php:519-522` blocks manual executive decisions at stages 3–5 while the mock flow is enabled. This prevents a real executive from also acting on the same group while automation is supposed to handle the remaining stages.

`app/mock_executive_approvals.php:55` verifies the actor, the trigger approval, and the isolation guard again before running stages 3–5. `app/mock_executive_approvals.php:67` runs stage preconditions. `app/mock_executive_approvals.php:102` is the per-stage transaction runner.

## 4. Flow diagram

```mermaid
flowchart LR
    A[Department Head approved] --> B[Accounting assessment published]
    B --> C[Full payment + valid GPC when required]
    C --> D[Accounting manual approval, sequence 2]
    D --> E[PAOS V3: Accounting approval revision]
    E --> F[Mock stage 3: Campus Director]
    F --> G[PAOS V4]
    G --> H[Mock stage 4: VPAA]
    H --> I[PAOS V5]
    I --> J[Mock stage 5: University President]
    J --> K[PAOS V6: finalized]
    K --> L[Student release still blocked: five genuine manual approvals required]
```

## 5. Step-by-step flow

### 5.1 Prerequisites before the Accounting approval

The group must already have:

1. Department Head approval at sequence 1.
2. An issued Accounting assessment.
3. Full payment of every issued student assessment.
4. A valid current Cashier Group Payment Certification when `GPC_ACCOUNTING_APPROVAL_REQUIRED=1`.
5. A valid assigned instructor and an `under_review` group status.
6. The required preceding approval records for the next stage.

The Accounting approval itself must be a genuine `manual` decision. The mock service does not create the Accounting approval and does not create the GPC certification.

### 5.2 Accounting approval and handoff

1. Accounting submits the decision through the normal workflow page. `workflow.php` calls `process_group_approval()` with role `accounting`, sequence `2`, and the authenticated employee ID.
2. `process_group_approval()` validates the role, sequence, employee identity, prior approvals, payment completeness, GPC gate when enabled, and the isolated mock environment.
3. Inside its transaction, it inserts the `manual` Accounting approval, marks the current GPC certification as `accounting_approved` when a certification is present, updates group/petition status, writes audit entries, and commits.
4. After commit, `paos_after_decision()` generates the Accounting approval revision. In the normal PAOS sequence this is **V3**: V1 is Department Head, V2 is Accounting publication, V3 is the Accounting approval revision.
5. The same committed Accounting approval then triggers `mock_exec_after_accounting_approval()`.

### 5.3 Mock stages 3, 4, and 5

`mock_exec_after_accounting_approval()` verifies the trigger and loops through stages 3, 4, and 5. Each stage is independent in the run ledger: a stage that already succeeded is skipped, and a failed stage can be retried through the CLI recovery path.

For each stage:

1. `mock_exec_assert_isolated()` repeats the environment, database identity, schema, and institutional-database denial checks.
2. `mock_exec_preconditions()` verifies:
   - the group is `under_review`;
   - the assigned instructor is valid for the subject;
   - the preceding approvals are complete and the current step matches;
   - every eligible issued assessment is fully paid;
   - the GPC flag is enabled and the current certification is valid, matches the currently issued group assessment, and totals agree;
   - for stage 3, there is a committed manual Accounting approval and an `accounting_approved` certification event;
   - for stages 4–5, the preceding approval is a `mock_test` approval and its run is `succeeded`.
3. `mock_exec_stage()` begins a transaction, locks the group and the run row, verifies the trigger approval, inserts or loads the run, increments the attempt count, and applies the optional President fault injection.
4. It inserts a `mock_test` approval with:
   - `approver_id = NULL`;
   - `status = 'approved'`;
   - `decision_source = 'mock_test'`;
   - `actor_label = 'TEST MOCK SYSTEM — NOT AN INSTITUTIONAL APPROVAL'`.
5. It updates `petition_groups` and `petitions` to `under_review` for stages 3–4, and to `approved` at stage 5.
6. It stores the evidence snapshot and SHA-256 in the run ledger, marks the run `succeeded`, writes an audit entry, and inserts one test-only inbox notification per eligible student per stage.
7. It commits the approval and run ledger.
8. After commit, it calls `paos_after_decision()` to generate the next PAOS revision: V4 for Campus Director, V5 for VPAA, and V6 for University President.
9. It then checks that the PAOS document has at least `sequenceNo + 1` versions and that the current stage is at least the stage just committed. If not, it throws after the approval has already been committed; this is a recovery case, not a rollback case.

The final stage sets the group and petitions to `approved`. The PAOS document becomes `finalized` at V6. However, the student release guard still requires five genuine manual approvals, so the mock flow cannot produce a genuinely releasable PAOS.

## 6. What each stage writes

| Object | Effect |
|---|---|
| `petition_approvals` | Three additional rows for sequences 3, 4, and 5, all with `decision_source='mock_test'`, null `approver_id`, and the test actor label. |
| `mock_executive_approval_runs` | One row per mock stage, with state `running`, `succeeded`, or `failed`, attempt count, trigger approval ID, evidence snapshot, evidence SHA-256, and timestamps. |
| `paos_document_versions` | New immutable revisions V4, V5, and V6, each with a PDF, file key, size, and SHA-256. V3 already exists from the Accounting approval. |
| `notifications` | One test-only inbox event per eligible student per mock stage, with event keys of the form `mock-exec:<approval_id>:<user_id>`. These are inbox records, not external emails. |
| `audit_logs` | Mock approval success/failure, PAOS version generation, and the underlying petition approval audit entries. |
| `petition_groups` / `petitions` | Status advances to `under_review` at stages 3–4 and `approved` at stage 5. |
| `group_payment_certifications` | The Accounting approval records an `accounting_approved` event when a certification is present. The mock stages do not create or modify certification totals. |

The flow does not change fees, payments, academic records, subject identities, or prerequisite evidence. It does not fabricate a signature. The PDF for a mock revision carries the red “TEST ONLY — SIMULATED EXECUTIVE APPROVAL — NOT AN INSTITUTIONAL APPROVAL — NO SIGNATURE” banner and does not populate a genuine signatory name for the mock stage.

## 7. Student and executive UI behavior

- `app/petitions.php:368` (`petition_approval_tracker`) marks a stage as `mock` when its approval is `mock_test` and approved.
- `app/petition_detail_fragment.php:27` and `student/student_myPetition.php:81` detect three mock executive stages and display “Approved (Demo Only)” / “APPROVED (DEMO ONLY)” rather than a normal fully approved state.
- The detail tracker appends “(Mock — Demo Only)” to each mock stage.
- `president/president_dashboard.php:122` shows a notice that automatic mock executive approval is enabled for the academic demonstration when the test environment, flag, and demo database match.
- `app/paos.php:396` (`paos_genuine_approval_chain`) rejects any group whose five approvals are not all manual, so `paos_student_final_document()` returns null for a mock-only group even if V6 exists.
- `app/paos.php:414` and `:448` therefore cannot release a mock-only PAOS to a student. The student UI may show a demo-only approval label, but the official final document remains unavailable through the normal release path.

## 8. Failure and recovery

Per-stage failure:

- the stage transaction is rolled back;
- the run ledger is marked `failed` with a failure code;
- earlier successful mock stages remain committed;
- the outer `process_group_approval()` catch logs the error and returns normal control flow. The user sees the Accounting approval, not the failed mock stage.

Post-commit PAOS failure:

- the mock approval may already be committed;
- the run may be marked `succeeded` while the PAOS revision is missing;
- `mock_exec_stage()` throws after the commit;
- `mock_exec_record_failure()` does not mark an already-succeeded run as failed;
- the error is logged by the outer catch.

Recovery:

- `mock_exec_resume_cli()` is CLI-only and requires the same isolated guards.
- It finds the committed manual Accounting trigger and iterates stages 3–5.
- For a succeeded run, it checks whether the PAOS document has the required next version; if the document is in `generation_failed`, it calls `paos_retry()`; otherwise it calls `paos_after_stage()` to advance the missing revision.
- For a failed or missing run, it calls `mock_exec_stage()` to continue.
- There is no public UI route to force an executive decision or resume automation.

This design keeps the approval as the source of truth and makes PAOS retryable, but the lack of a visible retry/status surface is a usability and operational risk if the flow is used beyond a scripted test.

## 9. Schema and migration 045

The current source expects these objects from migration `045_isolated_mock_executive_approvals.sql`:

- `petition_approvals.decision_source` (`manual` or `mock_test`, default `manual`);
- `petition_approvals.actor_label` (nullable, 120 characters);
- `petition_approvals.approver_id` nullable for mock actors;
- `paos_document_versions.actor_user_id` nullable for mock actors;
- a provenance check constraint requiring manual approvals to have an employee actor and no actor label, and mock approvals to have a null employee actor and the exact test label;
- `mock_executive_approval_runs` with a unique group/stage key, a unique trigger/stage key, state, attempt count, failure code, evidence snapshot, evidence SHA-256, and foreign keys to the group and trigger approval;
- `schema_versions` marker 45.

The migration was numbered 045 because 040 is already used for subject identity deduplication. The migration comment explicitly says 040 must not be replayed. The tool `tools/migrate_045_mock_approval.php` supports:

- `--check`: verifies the target isolation, the pinned private pre-migration backup and its hash, the schema completeness, and whether marker 45 is already present;
- `--apply`: applies the DDL only after the isolation and backup checks pass, verifies that the expected existing row counts did not change, verifies the resulting schema, and inserts marker 45 only after success.

The tool refuses to run against the institutional database or any account that can read it. It also requires the runtime account to have no non-database privileges outside the demo schema.

The migration uses `ADD COLUMN IF NOT EXISTS`, `DROP CONSTRAINT IF EXISTS CONSTRAINT_1`, and `ADD CONSTRAINT IF NOT EXISTS`. Those syntax choices should be validated on the actual MariaDB version with a disposable clone before any apply. Dropping `CONSTRAINT_1` is a schema-level assumption; it should be reviewed to confirm that the constraint is the intended provenance constraint and not an unrelated constraint. The migration history and `current_schema.sql` currently stop at schema 42 and do not document 043, 044, or 045.

Whether marker 45 has actually been applied to the intended demo database was not verified during this inspection. The tool and migration exist; that is not proof that the runtime schema is ready.

## 10. Current status versus reports

| Report / artifact | Date | Status |
|---|---|---|
| `docs/PAOS_MOCK_APPROVAL_AND_FINALIZATION_AUDIT.md` | 2026-12-04 | Said mock VPAA/President automation was NOT IMPLEMENTED. Stale; the current source now has the service. |
| `docs/PAYMENT_PHASE_7_EXECUTIVE_MOCK_APPROVAL_IMPLEMENTATION_REPORT.md` | 2026-12-06 | Private staging tree only. Reported isolated staging acceptance passed for the private implementation. It is not evidence for the current working tree. |
| `docs/CAMPUS_DIRECTOR_VPAA_PRESIDENT_MOCK_AUTO_APPROVAL_IMPLEMENTATION_REPORT.md` | 2026-12-08 09:13 | Reported BLOCKED and “no application source edited.” Stale by about 14–20 minutes: the 045 migration, migration tool, mock service, and integration edits appear at 09:27–09:33. No later report exists. |
| Current working tree | 2026-12-08 09:27–09:33 | Implemented, source-verified only. New service and migration are untracked; `app/petitions.php`, `app/paos.php`, `app/paos_pdf.php`, `app/petition_detail_fragment.php`, `president/president_dashboard.php`, and `student/student_myPetition.php` have modifications, some staged and some unstaged. No current acceptance report. |

Important distinction:

- The private Phase 7 report says the private staging implementation passed 60 workflow assertions, 16 concurrency/guard assertions, 9 migration/schema checks, and 6 authenticated browser checks.
- The current source is a separate implementation. It has not been accepted by a current report in this inspection.
- No dedicated current-source test file exercising `mock_exec_*` was found in `tests/` or `tools/`; the only `tools/` reference found is the 045 migration validator.

## 11. Verification performed and not performed

Performed in this inspection:

- read-only source inspection of the approval service, mock service, PAOS service, PDF renderer, UI fragments, migration, and migration tool;
- review of the relevant reports and their dates;
- confirmation that the 09:13 report is older than the 09:27–09:33 implementation files;
- confirmation of the call path from `process_group_approval()` to `mock_exec_after_accounting_approval()` and from each mock stage to `paos_after_decision()`.

Not performed:

- no database connection or migration;
- no marker 45 or schema verification;
- no PHP syntax lint of the changed files;
- no isolated end-to-end mock run;
- no PAOS V1–V6 or hash test;
- no concurrency, retry, or failure-injection test;
- no browser test;
- no student release denial test;
- no production or institutional database access.

The status of the new flow is therefore **source-verified, runtime-unverified**. The private Phase 7 result is historical evidence for a different implementation and must not be copied into this flow’s acceptance record.

## 12. Recommended next verification

Before using the flow beyond a static review:

1. Run PHP syntax checks on the changed PHP files.
2. On the exact isolated demo database the tool is hard-coded to (or a clone whose identity/allowlist has been reviewed and adjusted), run `php tools/migrate_045_mock_approval.php --check`. Do not run `--apply` against `evsu_petition_system`.
3. If the schema is not present, apply 045 only on the isolated demo database after a verified backup, using the tool’s guarded `--apply` path.
4. Run an isolated end-to-end acceptance covering:
   - Accounting manual approval followed by stages 3, 4, and 5;
   - exactly three `mock_test` approvals and three run-ledger rows;
   - PAOS V1–V6, V6 finalized, file hashes matching;
   - student final-document denial and dashboard “Demo Only” labels;
   - duplicate/concurrent Accounting trigger idempotency;
   - stage failure rollback and run failure;
   - President fault injection and CLI recovery;
   - no genuine final-release notification.
5. Add a current-source acceptance test or report, because none exists in the repository for this flow.
6. Keep the mock flag, exact demo database/user allowlist, and institutional-database denial in place. Do not generalize the hardcoded demo identity without a separate security review.

## 13. Files in this flow

| File | Role |
|---|---|
| `app/petitions.php:495` | `process_group_approval()`: role/sequence/evidence/payment/GPC validation, manual approval insert, commit, PAOS handoff, mock trigger. |
| `app/petitions.php:519-522` | Blocks manual executive decisions when the isolated mock flow is enabled. |
| `app/petitions.php:566-570` | Asserts the isolated mock environment before the Accounting approval. |
| `app/petitions.php:646-653` | Calls `mock_exec_after_accounting_approval()` after the Accounting commit. |
| `app/mock_executive_approvals.php:55` | `mock_exec_after_accounting_approval()`: trigger verification and stages 3–5 loop. |
| `app/mock_executive_approvals.php:67` | `mock_exec_preconditions()`: payment, instructor, prior approvals, GPC, stage-specific state. |
| `app/mock_executive_approvals.php:102` | `mock_exec_stage()`: transaction, run ledger, mock approval, status updates, notifications, audit, PAOS handoff. |
| `app/mock_executive_approvals.php:168` | `mock_exec_record_failure()`: records failed runs without rolling back a committed earlier stage. |
| `app/mock_executive_approvals.php:183` | `mock_exec_resume_cli()`: CLI-only recovery and PAOS repair. |
| `app/paos.php:274` | `paos_generate_stage()`: immutable PDF/version creation. |
| `app/paos.php:360` | `paos_after_stage()`: advances missing PAOS stages. |
| `app/paos.php:385` | `paos_final_v6_verified()`: final V6, stage, payment, status, and file-hash predicate. |
| `app/paos.php:396` | `paos_genuine_approval_chain()`: requires five manual approvals; blocks mock release. |
| `app/paos.php:414` | `paos_notify_finalized_students()`: distribution-gated official notifications. |
| `app/paos.php:448` | `paos_student_final_document()`: student release gate. |
| `app/paos_pdf.php:172` | Mock PDF banner and classification. |
| `app/petition_detail_fragment.php:27` | “Approved (Demo Only)” detail modal label. |
| `student/student_myPetition.php:81` | “APPROVED (DEMO ONLY)” list label. |
| `president/president_dashboard.php:122` | Demo-environment notice on the President dashboard. |
| `assets/database/migrations/045_isolated_mock_executive_approvals.sql` | Provenance columns, nullable mock actor, check constraint, run ledger, marker 45. |
| `tools/migrate_045_mock_approval.php` | Isolated `--check` / `--apply` migration guard and verification. |

## 14. Document status

This is a flow description and implementation map, not an acceptance report. It does not assert that the 045 schema is installed, that the isolated demo database matches the hard-coded identity, or that the flow has passed a current end-to-end test. Those must be verified in the intended isolated environment before the flow is described as accepted.

If the flow changes, update this document and the corresponding 045/migration record together. The 2026-12-08 09:13 blocked report should not be used as the current status while these 09:27–09:33 implementation artifacts exist.
