# Payment Workflow Project Continuation and Recovery Audit

Audit date: 2026-12-04 (Asia/Manila)  
Scope: documentation-led current-state recovery; read-only live DB/schema inspection; targeted source, Git and test-artifact inspection. No feature implementation or tests were run.

## Executive summary

The current source tree has advanced beyond the last Codex Phase 1.2 state. Payment Workflow Phase 2 (Super Admin rate authority and PET group references, migration 034) is implemented in the working tree and has historical isolated-test evidence. It is **not deployed to the live production database**. Live schema marker is 33; both migration-034 tables are absent. The rate-management service checks for its history table and fails closed, but new petition batch/reference creation directly uses the absent sequence table. That new operation will fail against the current production schema until deployment or a guarded compatibility path is supplied.

The most recent reports also document a Phase 2.1 acceptance pass with eight additional focused assertions, while an earlier Phase 2 report records 160 assertions. These are historical reports, not a fresh run in this audit. Their counts should not be added together and presented as one run. The Phase 2.1 report itself says full visual browser acceptance of the new Super Admin page remains pending. No Phase 3 Cashier/payment-provider implementation was found in relevant application paths, migrations or test files.

No implementation was started in this recovery audit. The exact next task is to complete Phase 2 deployment-readiness verification in isolated staging: harden the destructive legacy test wrapper, perform real browser acceptance of the rate UI against a disposable marker-33 clone after applying migration 034, then prepare a separately authorized production migration decision. Do not begin the Cashier boundary until Phase 2 acceptance/deployment policy is resolved.

## Documentation consulted and recency

Reports are ordered by filesystem modification time in the current project tree; timestamps are local host times. Later reports were treated as more authoritative where scope matched, while contradictions are retained below.

| Report | Modified | How used |
|---|---|---|
| [Payment Phase 2.1 final acceptance](PAYMENT_PHASE_2_1_FINAL_ACCEPTANCE_REPORT.md) | 2026-12-04 05:12 | Newest payment-workflow result; records eight added focused PASS assertions, historical 160 PASS, browser limitation, production marker 33 |
| [Payment Phase 2.1 interrupted audit](PAYMENT_PHASE_2_1_INTERRUPTED_IMPLEMENTATION_AUDIT.md) | 2026-12-04 04:59 | Recovery claims, missing browser acceptance, migration/deployment gap, earlier assertion summary |
| [Phase 2 implementation report](PHASE_2_INSTRUCTOR_RATE_MANAGEMENT_AND_GROUP_REFERENCE_IMPLEMENTATION_REPORT.md) | 2026-12-04 04:28 | Detailed source design, 160 isolated assertions, files changed and deployment limitation |
| [Phase 2.1 interrupted audit](PHASE_2_1_INTERRUPTED_IMPLEMENTATION_AUDIT.md) | 2026-12-04 04:59:03 | Repeated earlier recovery conclusion; treated as superseded by later payment report |
| [Phase 1.2 PAOS baseline](PHASE_1_2_PAOS_NOTIFICATION_FIX_AND_BASELINE_COMPLETION_REPORT.md) | 2026-12-04 | Historical 169-PASS PAOS/notification/browser baseline |
| [Cashier workflow readiness audit](PAYMENT_CASHIER_WORKFLOW_READINESS_AUDIT.md) | 2026-12-04 | Existing payment/Cashier feature boundary |
| [Full system architecture audit](FULL_SYSTEM_ARCHITECTURE_AND_FUNCTION_AUDIT.md) | 2026-12-04 | Targeted role/schema context only; not repeated |
| [Payment workflow roadmap](NEW_PAYMENT_WORKFLOW_IMPLEMENTATION_ROADMAP.md) | 2026-12-04 | Intended phase sequence and policy dependencies |
| [PayMongo accounting audit](PAYMONGO_ACCOUNTING_AUDIT.md) | 2026-11-25 | Provider status; historical source audit, checked against current relevant source paths |

The newest final report calls its eight assertions newly executed and the 160 PASS from the earlier implementation report historical. The detailed Phase 2 report calls 160 PASS across five suites. Treat these as separate evidence sets (8 reported direct checks; 160 historical isolated checks), not a 168-assertion single run. This audit did not validate their old terminal logs or rerun the suites.

## Current project and latest development phase

| Question | Finding |
|---|---|
| Latest completed payment-workflow implementation | Phase 2: Super Admin-controlled instructor rates plus PET group references, implemented in source and tested in isolated databases per reports |
| Exact point development stopped | After Phase 2 / Phase 2.1 acceptance documentation; before Phase 3 Accounting-to-Cashier boundary |
| Production deployment | Migration 034 pending; production remains at marker 33; no production deployment evidence found |
| Browser acceptance | New Super Admin rate page had not received full browser visual acceptance in the latest final report |
| Current audit changes | No application/source code changes; only this audit report is being added |
| Agent attribution | Cannot reliably attribute individual file changes to Codex or OpenCode from current uncommitted Git state; reports and filesystem timestamps establish state, not authorship |

The new reports and implementation files postdate the Phase 1.2 report and supersede its “Phase 2 not started” stopping point. Earlier audits claiming no Phase 2 work are stale for current-state purposes.

## Current implementation state and feature status matrix

Status terms are used as requested. “Completed and verified” below may rely on historical, isolated report evidence; it does not mean production-deployed or re-executed during this audit.

| Feature | Current classification | Evidence and limitation |
|---|---|---|
| Super Admin instructor-rate UI and authority | **IMPLEMENTED BUT NOT DEPLOYED** | [superadmin/instructor_rates.php](../superadmin/instructor_rates.php), [save_instructor_rate()](../app/instructor_rates.php:20), read-only Accounting view. Isolated tests documented; rate UI visual browser run remains pending; production lacks migration 034 table and page fails closed |
| Rate history and audit | **IMPLEMENTED BUT NOT DEPLOYED** | Migration 034 defines `instructor_rate_history`; service writes update/history/audit transactionally. Table absent live |
| Accounting rate consumption | **COMPLETED AND VERIFIED** (historical isolated) | Accounting assessment reads assigned instructor profile rate; POST mutation denied and UI read-only in documented 46-assertion suite. Current live migration gate remains |
| PET group reference generation | **IMPLEMENTED BUT NOT DEPLOYED** | `next_petition_group_reference()` uses annual sequence; `manage_petition_batch()` calls it. Migration 034 sequence table absent in live DB, and reference creation has no schema-readiness guard |
| Existing group reference display | **COMPLETED AND VERIFIED** (historical isolated) | Student My Petition and Student Payment show group reference separately from petition reference; department/accounting/PAOS reads already use group reference within their scopes |
| Migration 034 | **IMPLEMENTED BUT NOT DEPLOYED** | File exists; additive history/sequence tables and marker 34. No evidence of production execution; current live schema contradicts source schema marker 34 |
| Migration 035 / newer payment migrations | **NOT IMPLEMENTED** | No migration 035 or later migration file exists in current migration directory |
| Cashier account/auth role | **NOT IMPLEMENTED** | Live `users.role` enum omits cashier; relevant source routes/role files have no Cashier module |
| Cashier dashboard | **NOT IMPLEMENTED** | Only a static Cashier step in Super Admin demo workflow markup; no database-driven Cashier page |
| Accounting-to-Cashier forwarding | **NOT IMPLEMENTED** | Assessment status remains draft/issued; no forwarding state or queue field |
| Cashier assessment publication | **NOT IMPLEMENTED** | Existing Accounting `publish_group_assessment()` issues assessments directly |
| Student Payment module | **PARTIALLY IMPLEMENTED** | `student/student_payment.php` displays assessments/balances and slips; no online checkout or provider confirmation |
| Manual payment | **COMPLETED AND VERIFIED** (historical) | `record_assessment_payment()` records `manual_or` receipts and verified payment; this is not online provider integration |
| Mock payment provider | **NOT IMPLEMENTED** | No test-only provider implementation found |
| PayMongo | **NOT IMPLEMENTED** | No current application SDK/client/config/checkout endpoint/webhook; existing `payments.provider` column is not integration evidence |
| GCash checkout/verification | **NOT IMPLEMENTED** | No hosted checkout or GCash transaction path |
| Payment webhook authentication/idempotency | **NOT IMPLEMENTED** | No webhook endpoint, signature verifier, or provider event ledger |
| Group payment tracker | **PARTIALLY IMPLEMENTED** | `group_fully_paid()` is a backend gate and students see own assessments; no group completion progress tracker UI/API |
| System payment confirmation | **PARTIALLY IMPLEMENTED** | Manual OR reference and assessment slip exist; no separate provider-neutral downloadable payment confirmation |
| Group Payment Certification | **NOT IMPLEMENTED** | No GPC table/service/route |
| Accounting final approval | **PARTIALLY IMPLEMENTED** | Existing manual sequence-2 approval and full-payment gate are in place; no GPC linkage or certification verification |
| Campus Director approval | **COMPLETED AND VERIFIED** (historical isolated) | Existing manual sequence-3 approval and campus scope; Phase 1.2/Phase 2 PAOS regression evidence |
| VPAA approval | **COMPLETED AND VERIFIED** (manual only, historical isolated) | Existing sequence-4 manual approval; mock automation is not implemented |
| President approval | **COMPLETED AND VERIFIED** (manual only, historical isolated) | Existing sequence-5 manual finalization; mock automation is not implemented |
| VPAA mock approval | **NOT IMPLEMENTED** | No test-only automation found |
| President mock approval | **NOT IMPLEMENTED** | No sequential mock service found |
| Dynamic PAOS autofill | **PARTIALLY IMPLEMENTED** | Versioned snapshot/PDF and actor names exist; previous tests validate financial/signatory snapshots. Some schedule fields were blank in the tested fixture; no complete all-field autofill acceptance established |
| PAOS V1–V6 | **COMPLETED AND VERIFIED** (historical isolated) | Phase 1.2 baseline 169 assertions; Phase 2 regression reports 55 assertions. Not rerun in this audit |
| Final PAOS notifications | **COMPLETED AND VERIFIED** (historical isolated) | Phase 1.2 22 notification assertions; Phase 2 report repeats notification acceptance. Current audit did not rerun |
| PAOS download controls | **COMPLETED AND VERIFIED** (historical isolated) | Phase 1.2 browser/security evidence: authorized member succeeds, outsider/cross-group/disabled cases denied. Not rerun |
| Ready for Signature | **NOT IMPLEMENTED** | Existing final status is not this distinct release state |

## Existing functions and architecture reused

- [save_instructor_rate()](../app/instructor_rates.php:20): Super Admin-only actor, exact cents parsing, lock/update, history row and audit event in one transaction; refuses if migration-034 history storage is unavailable.
- [instructor_rate_schema_ready()](../app/instructor_rates.php:5): checks `instructor_rate_history` and makes rate mutation fail closed until migration 034.
- [next_petition_group_reference()](../app/petition_batches.php:43): annual reference sequence; allocates through an upserted sequence row inside the caller transaction.
- [manage_petition_batch()](../app/petition_batches.php:65): Super Admin batch creation/cancellation; serializes offering/batch creation and inserts numeric `group_id` with human-readable `reference_no`.
- [assessment_total()](../app/group_accounting.php:185), [save_group_assessment()](../app/group_accounting.php:212), and [publish_group_assessment()](../app/group_accounting.php:242): existing exact cents computation, profile-rate retrieval, draft snapshots, stale-rate guard, immutable issued assessment and fee allocation.
- [process_group_approval()](../app/petitions.php:462) and [paos_after_stage()](../app/paos.php:350): existing manual approval chain and PAOS versioning; no new Cashier stakeholder.
- [paos_notify_finalized_students()](../app/paos.php:387): repaired distinct SQL aliases, final-version checks, member filtering, distribution gate and idempotent event keys, as historically verified in Phase 1.2.

Current formula remains `rate × subject units × weeks × type multiplier`; source uses LEC 1.15 and LAB 1.20 with integer-cent rounding/allocation. Six versus eighteen weeks remains unresolved. No financial formula change is present in this recovery scope.

## Git changes and interrupted implementation recovery

At audit start, `git status --porcelain` counted **93 modified tracked paths and 287 untracked paths**. The repository is on `backup-before-format-20261128`, and recent history shows only the two November checkpoint commits; relevant Phase 2 files are uncommitted/untracked. Therefore neither status nor authorship can be attributed to a particular AI session. No Git reset, cleanup, checkout, revert, stash or commit was performed.

Current Phase 2 source files exist and align with the later implementation report. The two same-named-looking instructor rate paths are not duplicate endpoints: `app/instructor_rates.php` is the shared service; `superadmin/instructor_rates.php` is the authenticated UI endpoint. `next_petition_group_reference()` has one definition. Migration 034 is the only matching payment-workflow migration in the migration directory. No relevant duplicate role module, route, reference generator or Cashier endpoint was found.

No current feature implementation file for PayMongo, GCash, webhook, Cashier, GPC or mock payment was found under the relevant application, employee, student, Accounting, Super Admin or migration paths. `superadmin/admin_workflow.php` contains only a static demo Cashier box and is not operational functionality. The PayMongo audit report is proposal/history, not code.

No project PHP built-in HTTP servers or phase test server process was running during the audit. A read-only schema-name check found no databases matching the documented `evsu_rates_test_*`, `evsu_phase2_groupref_*`, `evsu_phase11_test_*`, or `evsu_phase2_1*` patterns. Other `/tmp/evsu-*` paths were not removed because their ownership/current relevance is not established. This audit's own empty temporary directory was removed after identification.

### Test-artifact safety issue

Do not blindly rerun [phase2_1_final_test.php](../tests/phase2_1_final_test.php): it defaults to the fixed database name `evsu_phase21_final_test` and executes `DROP DATABASE IF EXISTS` before creating it, using a root DB connection. This can erase an existing database of that name. [phase2_1_group_ref_test.php](../tests/phase2_1_group_ref_test.php) uses a random DB name but also performs root-level DROP/CREATE and broad grants. [phase2_1_root_wrapper.php](../tests/phase2_1_root_wrapper.php) creates/drops a random DB as root. These are test provisioning scripts, not production application features; none was executed here. Before reusing them, replace/harden the runner to require a fresh explicit allowlisted disposable DB identity and never drop an unverified target.

## Live database and migration status (read-only)

The current application PDO connection returned:

```text
DATABASE=evsu_petition_system
MariaDB=10.11.19-MariaDB
Applied markers=1,2,8,10,11,12,13,15,16,17,19,20,21,22,23,24,25,26,27,29,30,31,32,33
MAX marker=33
```

Observed live capabilities:

| Capability | Live result |
|---|---|
| `faculty_profiles.hourly_rate` | present, DECIMAL(12,2) |
| `petition_groups.reference_no` | present, VARCHAR(50), separate from numeric group ID |
| `payments` | present; provider string, provider transaction ID and legacy payment status columns exist |
| `group_assessments`, `fee_assessments`, `notifications` | present |
| `instructor_rate_history` | absent |
| `petition_group_reference_sequences` | absent |
| Live role enum | student, department_head, faculty, superadmin, accounting, campus_director, vpaa, university_president; no cashier |
| Migration 034 | pending in production |
| Migration 035 | no file present |

The live marker sequence is non-contiguous. A maximum of 33 is not proof that every historical migration was applied. No migration was replayed or applied. The source [current schema](../assets/database/schema/current_schema.sql) contains the migration-034 schema/marker; the live database does not.

### Application dependencies on pending schema

Rate changes check the history table and return a deliberate migration-034 error before mutation. By contrast, `manage_petition_batch()` calls `next_petition_group_reference()`, which inserts into `petition_group_reference_sequences` without first checking table availability. The unique `petition_groups.reference_no` index is a second uniqueness barrier but does not substitute for the missing sequence table. In production marker-33 state, batch creation is therefore expected to fail with a missing-table DB error. This is a concrete source/schema mismatch to resolve before using the new group-creation path.

## Testing evidence and limitations

| Evidence | Result and provenance |
|---|---|
| Phase 1.2 PAOS | Historical 169 PASS, 0 FAIL, 0 BLOCKED; isolated full workflow/browser/security/notification/PDF suites |
| Phase 2 implementation report | Historical 160 PASS, 0 FAIL over 46 + 23 + 14 + 55 + 22 assertions; isolated tests, including 12 concurrent reference workers |
| Newer Phase 2.1 final report | Reports eight additional PASS checks (four rate and four references), distinct from historical 160; describes direct PHP execution |
| Browser rate UI | Not fully visually tested according to newest final report; prior attempt blocked due Playwright module availability in that test run |
| Production migration | Not applied; no post-migration production verification |
| This audit | No tests run; targeted eight-file PHP syntax lint passed; live schema and markers queried read-only |

No percentages are inferred. Historical reports are not relabeled as tests executed today. The new report's 160/168 terminology differs by whether the eight later checks are included; use the underlying five-suite 160 count and separately label the eight checks until logs establish a single consolidated execution.

## Payment and PAOS risks/blockers

1. Migration 034 is pending; rate changes fail closed, but group reference creation currently lacks a comparable schema guard.
2. Super Admin rate page has no full browser visual acceptance in the newest acceptance report.
3. Several Phase 2.1 convenience test runners use root privileges and DROP DATABASE; one uses a fixed default name. Do not run them before hardening the target guard.
4. No Payment Phase 3 operational code was found. Existing Accounting still owns assessment calculation/publication and manual OR verification.
5. No provider checkout/webhook/reconciliation, mock provider, GPC, Cashier account, or payment confirmation feature exists.
6. Institutional six-vs-eighteen-week and mixed LEC/LAB policies remain undecided.
7. Migration 034 deployment must be treated as a separate production operation, with verified backup/restore, maintenance approval, compatibility test, and an authorized execution decision.

## Updated roadmap and exact stopping point

1. **Phase 2 deployment readiness (next task):** harden the dangerous disposable test wrappers; provision an isolated marker-33 clone; apply migration 034 only to that clone; verify migration idempotency, rate UI in authenticated browser, rate history/audit, group reference creation/search, stale assessment and historical PAOS/payment preservation.
2. **Production deployment decision (not authorized by this audit):** prepare backup/restore evidence and a migration window; only execute after explicit deployment authorization; verify marker 34 and both tables afterward. Do not assume source marker 34 is live.
3. **Phase 3 Accounting/Cashier boundary:** only after Phase 2 is accepted/deployed or isolated staging is explicitly chosen. Add separate Cashier role, assessment-forward/publication state, role provisioning/authorization and tests; Cashier stays outside `PETITION_WORKFLOW` and PAOS signatories.
4. **Later payment phases:** student checkout abstraction and isolated test provider; verified provider events/idempotency; group progress and privacy; system payment confirmation; GPC; Accounting verification; future PayMongo test mode, GCash method, reconciliation/refunds.
5. **Later executive/PAOS release:** only isolated sequential mock VPAA then President after manual Campus Director; preserve final V1–V6 snapshots/form and authenticated release; consider Ready for Signature policy; no electronic signature.
6. **Final E2E/deployment:** full isolated UI/security/reconciliation regression; then separately authorized production deployment review.

### Exact continuation prompt

> Continue the EVSU payment-workflow recovery from `PAYMENT_WORKFLOW_PROJECT_CONTINUATION_AND_RECOVERY_AUDIT.md`. Do not repeat the architecture audit. First harden the Phase 2.1 test runners so they can only create/drop a newly generated, explicitly allowlisted disposable database and cannot use a fixed default DB. Then run Super Admin instructor-rate and PET group-reference acceptance, including browser UI, against a fresh isolated marker-33 clone with migration 034 applied only there. Verify role authorization, history/audit atomicity, concurrency, historical financial/PAOS preservation, and the existing 169-assertion PAOS/notification baseline as applicable. Do not change the financial formula, do not apply migration 034 to production, and do not begin Phase 3. Report exact executed counts and remaining deployment blockers.

## Production and Git safety

Production DB identity was confirmed as `evsu_petition_system`; only SELECT/information-schema reads were issued. No migration, DDL, production row write, real payment, email, OTP or approval was issued. Current production is marker 33 and migration 034 tables are absent.

At the audit start, Git status was 93 modified tracked paths and 287 untracked paths. Those are pre-existing current-tree changes, including Phase 2 implementation and user work; no destructive Git operation was performed. The report is the only intended new project file from this audit. Phase 2.1 report claims and filesystem timestamps are not sufficient to attribute changes to Codex vs OpenCode.
