# Campus Director, VPAA, and President Mock Auto Approval — Blocked Assessment

**Date:** 8 December 2026 (Asia/Manila)  
**Result:** **BLOCKED before implementation or write-based acceptance.** The live port 8120 synthetic schema lacks the required mock-approval provenance and run-ledger objects. The request explicitly requires stopping on a missing schema and forbids an unapproved migration or repair. No mock approval was activated, no application source was edited, and no approval, payment, account, or PAOS record was written for this task.

## Evidence reviewed

Read the Phase 7 mock executive approval, Phase 8 PAOS finalization, Phase 9.3.2 Maya acceptance, latest payment sandbox workflow acceptance, Phase 6 GPC, Campus Director approval visibility, and Reset Transaction Data preimplementation integrity reports. The existing Git worktree contains thousands of preexisting changed or untracked paths; all were preserved. This report and its requested external copy are the only files created for this task.

Port 8120 is the guarded `tools/start_maya_demo_app.py` process serving the current project source with its own process environment. Its connected database, verified with `SELECT DATABASE()`, is `evsu_phase9_3_demo_a73a36f127`, through `maya_demo_a73a36f127@127.0.0.1`. That database account has privileges only on the demo schema; a read-only attempt to select from `evsu_petition_system.users` was denied. No active institutional database write was attempted.

## Existing architecture and exact blocking gap

The Phase 7 implementation is in the **private staging tree**, at `/home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/app/mock_executive_approvals.php`, not in the current project `app/`. Its `mock_exec_after_manual_director_approval()` requires an authenticated manual Campus Director approval and then calls `mock_exec_stage()` for VPAA sequence 4 and President sequence 5. It records `mock_test` provenance, a null employee approver, the explicit test actor label, run-ledger state, and PAOS stage output. Its `mock_exec_assert_isolated()` requires a schema-040 test database, a `p7_` restricted account, and exact environment/database checks. The requested trigger and sequence would require deliberate changes to that service and to the current project's `process_group_approval()` in `app/petitions.php`; simply setting a flag would not implement them.

The current project `app/petitions.php` implements manual five-stage approvals, including the GPC gate before Accounting sequence 2, and calls `paos_after_decision()` after a committed decision. It does not import or call the private mock service. The current `app/paos.php` and `student/student_myPetition.php` do not carry the private Phase 7/8 mock provenance and student test-only display/release behavior. The current project already has migrations named `040_subject_identity_deduplication.sql` and `040_subject_identity_guards.sql`; the private mock migration is also numbered 040. This migration-number collision requires a separately reviewed reconciliation before the private implementation can be brought into the current source.

Direct read-only inspection of the **port 8120 database** found:

| Required object or setting | Actual state |
|---|---|
| Four GPC tables | Present |
| `petition_approvals.decision_source` | **Missing** |
| `petition_approvals.actor_label` | **Missing** |
| `mock_executive_approval_runs` | **Missing** |
| `paos_document_versions.actor_user_id` nullable for mock actor | **No** |
| `schema_versions` marker 40 for mock approval | **Missing**; observed recent markers include 44, 43, 39, and 38 |
| `EVSU_MOCK_EXECUTIVE_APPROVAL_ENABLED` in the 8120 process | `1`, but the flag alone is insufficient and must not authorize any mock decision |
| `GPC_ACCOUNTING_APPROVAL_REQUIRED` in the 8120 process | `1` |

The 8120 database is also the ongoing presentation database, not a new disposable acceptance clone. Its restricted account cannot access the institutional database, but no schema-040 clone with the required `p7_` runtime identity was available through that account. Applying the private migration to the presentation database, changing its migration ledger, or importing a dump would violate the request.

## Accounts, trigger, tracker, and documents

Read-only queries found one active, verified, password-hash-bearing **synthetic** account for each role: `synthetic_campus_director@example.test`, `synthetic_vpaa@example.test`, and `synthetic_university_president@example.test`. Their credentials were neither read nor reset. Dashboard routes and role checks remain in the current source. Actual login, authorized record visibility, and history were **not browser-tested** in this task because write-based acceptance and implementation stopped at the schema blocker.

**Modified functions:** none. **Automatic trigger:** none installed in the current source. **Approval sequence/retry:** no new run; the private Phase 7 sequence remains manual Director → mock VPAA → mock President and is not compatible with the requested Accounting → mock Director → mock VPAA → mock President trigger without implementation changes. **Student tracker and PAOS V4–V6:** not changed or generated. No student release rule was weakened; no simulated decision authorizes an institutional PAOS.

## Acceptance classification

| Check | Result |
|---|---|
| Verify 8120 database identity and isolation from `evsu_petition_system` | **PASS** — named demo database; institutional read denied |
| Verify GPC schema and synthetic executive account rows | **PASS** — four GPC tables and three role accounts present |
| Verify mock schema/provenance and a disposable schema-040 runtime | **BLOCKED** — objects and accepted isolated runtime are absent |
| Accounting browser approval followed by three automatic stages in order | **NOT RUN** |
| Student tracker refresh and three mock labels | **NOT RUN** |
| Three executive browser logins, dashboards, records, and histories | **NOT RUN** |
| PAOS V4, V5, V6 generation and final SHA-256 integrity | **NOT RUN** |
| Duplicate/retry/concurrency, stage-failure stop, incomplete payment/GPC rejection | **NOT RUN** |
| Manual mode with mock disabled, unauthorized trigger, institutional mock rejection | **NOT RUN** |
| Student cross-ownership and employee-only route denial | **NOT RUN** |

**PASS:** 2 read-only verification groups. **FAIL:** 0 executed checks. **BLOCKED:** 1 prerequisite group. All other requested browser and mutation checks are **NOT RUN**, not claimed as successful.

## Activation and safe continuation

There is **no valid activation command for the requested extension in the current environment**. Starting ports 8120/8131 with the existing launchers only starts the Maya demo; the enabled mock flag does not add the missing service or schema. Do not use it as evidence of mock approval readiness.

Safe continuation requires a separately provisioned disposable synthetic clone with a DML-only runtime account denied access to `evsu_petition_system`; a reviewed migration-number/schema reconciliation covering the provenance columns, nullable mock actor and run ledger; then a guarded extension of the private Phase 7 service and an Accounting-success-only trigger in the current source. Recheck GPC, payment, and PAOS invariants before browser acceptance. Keep the manual workflow when the flag is off, and retain test-only document provenance and release denial. No migration, SQL import, or active-database repair was attempted here.

The matching report copy is stored in `/home/kean/Documents/EVSU_Knowledge/`; the two files were compared with SHA-256 after copying.
