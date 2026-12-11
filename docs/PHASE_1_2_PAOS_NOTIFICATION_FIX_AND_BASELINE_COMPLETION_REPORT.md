# Phase 1.2 — Final PAOS notification fix and baseline completion

Date: 2026-12-04, Asia/Manila. Test timestamps may appear as 2026-12-03 UTC.

## Outcome: PASS for the scoped existing-workflow baseline

The SQL alias collision is fixed with two changed application lines. Final PAOS inbox notifications now work for the eight-member regression group and are automatically created by the real browser approval path for its separate synthetic group. Idempotent retries, recipient exclusion, invalid-document guards, and existing document release controls passed actual execution.

**169 PASS, 0 FAIL, 0 BLOCKED, 0 PARTIAL, 0 NOT TESTED, 0 NOT IMPLEMENTED assertions in this run's scoped register.** These counts are assertions, not independent end-to-end scenarios or coverage percentages. Proposed future features were not included as implemented tests.

Phase 1.2 closes the tested baseline blocker. It does not authorize production distribution, resolve institutional financial policy, or implement Phase 2.

## Documentation-first analysis

Reused the [Phase 1.1 report](PHASE_1_1_REGRESSION_REPAIR_AND_FINAL_BASELINE_REPORT.md), [Phase 1 runtime report](PHASE_1_RUNTIME_VALIDATION_AND_E2E_BASELINE_REPORT.md), and [implementation roadmap](NEW_PAYMENT_WORKFLOW_IMPLEMENTATION_ROADMAP.md). Inspection was limited to the affected query, academic identity expansion, finalization/recovery callers, student notification renderer, and existing test infrastructure. No repeat architecture audit was performed.

## Root cause and exact application fix

[paos_notify_finalized_students()](../app/paos.php:387) invokes `academic_identity_sql('s','d','g')`. With standalone academic identities available, [academic_identity_sql()](../app/config.php:103) produces `LEFT JOIN program_subject_identities d ...`. The notification query also used `JOIN paos_documents d ...`, causing MariaDB 1066, `Not unique table/alias: 'd'`.

Only [app/paos.php](../app/paos.php:392) was changed in application code:

```diff
-            d.control_no,d.finalized_at
+            pd.control_no,pd.finalized_at
         FROM petition_groups g JOIN subjects s ON s.subject_id=g.subject_id {$identity['join']}
-        JOIN paos_documents d ON d.group_id=g.group_id WHERE g.group_id=?",[$groupId])->fetch();
+        JOIN paos_documents pd ON pd.group_id=g.group_id WHERE g.group_id=?",[$groupId])->fetch();
```

The helper retains alias `d`; the PAOS document now has alias `pd`. The selected field names are still `control_no` and `finalized_at`, so downstream message construction is unchanged. The prepared statement and group-ID binding are unchanged.

Unchanged: recipient membership/enrollment/active-user/student-role/not-deleted filters; approved petition/group checks; final V6/payment/hash requirements; distribution flag; notification title/body; `paos-v6-{paos_id}-{user_id}` event keys; unique-event upsert; shared academic helper; student authorization; financial formulas; approval chain; UI.

A private pre-edit copy of the current working-tree file was compared with the result. Its diff contains exactly the two lines above, preserving earlier user edits rather than comparing solely against HEAD.

## Test infrastructure reused and extended

Reused without changes: [environment helper](../tests/phase11_environment.php), [browser fixture](../tests/phase11_browser_fixture.php), [loopback servers](../tests/phase11_servers.py), [PDF/schema evidence suite](../tests/phase11_evidence.php), and [full workflow regression](../tests/test_paos_full_workflow_regression.php).

Test-only changes:

- [phase11_browser.cjs](../tests/phase11_browser.cjs): added six assertions covering automatic creation before a student recovery visit, correct recipient association, visible inbox item, notification link navigation, repeated-visit idempotency, and unrelated inbox exclusion.
- [phase11_paos_security.php](../tests/phase11_paos_security.php): removed the Phase 1.1 special-case error-1066 classification wrapper. Both delivery and retry assertions now execute normally; unexpected SQL exceptions fail the suite, not get hidden.
- [phase12_notification_acceptance.php](../tests/phase12_notification_acceptance.php): added exact eight-recipient/event-key checks, existing finalization retry/recovery tests, and transactional disabled/incomplete/invalid/hash-negative cases. All writes require test environment and exact connected test-database identity. Temporary negative fixtures are rolled back in `finally` blocks.

PHP syntax checks passed for the modified application file and both PHP test files. Node syntax checking passed for the modified browser script. Editor diagnostics found no errors in those four files.

## Fresh isolated environment and safety

| Item | Actual evidence |
|---|---|
| Source | Existing documented synthetic `evsu_prereq_browser_20261203`, not production personal records |
| Fresh database | `evsu_phase11_test_43f6b16bb2` |
| Private task root | `/tmp/evsu-phase11-z39Bfs`, private uploads/sessions/temp/evidence |
| Runtime SQL account | Session-created account restricted to SELECT/INSERT/UPDATE/DELETE on this test schema |
| Identity/denial gate | Connected database exactly matched manifest; attempted production table read was denied with SQLSTATE 42000 before workflow writes |
| HTTP | Loopback 8111 with explicitly authorized test distribution enabled; loopback 8112 with distribution disabled |
| Email | No-relay loopback SMTP sink 8113; external SMTP credentials blank; PHP sendmail disabled |
| Browser | Existing Playwright/Chromium, fresh isolated contexts, synthetic normal logins; requests restricted to test HTTP ports |
| Provisioning | Existing helper copied only the synthetic fixture, using a separate administrative socket connection |
| Production inspection | Read-only fingerprints and schema metadata only; no production authentication, mutation, migration, or distribution-setting change |

The full PHP regression ran with distribution disabled, retaining a clean eight-member group for explicit notification-delivery testing. A separate browser group ran with test-only distribution enabled to prove automatic notification delivery from actual manual final approval. No mock executive approvals were used.

## Actual executed assertion counts

| Suite / evidence | PASS | FAIL | BLOCKED | PARTIAL | NOT TESTED | NOT IMPLEMENTED |
|---|---:|---:|---:|---:|---:|---:|
| Full workflow, `regression.log` | 52 | 0 | 0 | 0 | 0 | 0 |
| Browser, `browser-results.json` | 40 | 0 | 0 | 0 | 0 | 0 |
| PAOS security, `security.log` | 24 | 0 | 0 | 0 | 0 | 0 |
| Notification acceptance, `notifications.log` | 22 | 0 | 0 | 0 | 0 | 0 |
| PDF/schema, `pdf-schema.log` | 31 | 0 | 0 | 0 | 0 | 0 |
| **Total** | **169** | **0** | **0** | **0** | **0** | **0** |

Counts are final-run PASS lines and browser JSON entries. Setup, lint, fingerprint checks, cleanup and log inspection are supporting evidence, not additional counted assertions. A negative action that was correctly denied is a PASS, not BLOCKED. All five suite executions completed successfully. The original Phase 1.1 139 PASS/1 FAIL/1 BLOCKED remains historical; this is a fresh execution, not a relabeling of old results.

## Notification acceptance evidence

Preconditions: synthetic group 45 contains eight approved, enrolled eligible members with complete verified manual payments and finalized hash-valid V6. Separate browser group 46 contains one synthetic member. Their controls are `EVSU-PAOS-2026-000004` and `EVSU-PAOS-2026-000005` respectively.

| Case | Execution / expected result | Actual result |
|---|---|---|
| P11-N01 | Enable distribution only in the test process; notify eight-member final group | PASS: returned 8 newly created notifications; exactly 8 distinct recipient IDs, each matching its group petitioner |
| P11-N02 | Repeat notification generation | PASS: returned 0 new rows; no duplicates |
| P12-N03 | Check all eight existing event identifiers | PASS: every event key retains `paos-v6-{document}-{user}` |
| P12-N04 | Compare complete notification recipient set against group membership | PASS: exact set equality; no nonmember recipients |
| P12-N05 | Check separate browser-group member against regression-group notifications | PASS: zero unrelated recipients |
| P12-N06 | Call existing `paos_after_stage(group,5)` finalization retry | PASS: recipient/petition/event-key set remains identical |
| P12-N07 | Transactionally remove one test notification and invoke existing finalization retry | PASS: missing item recovered, set restored to exactly eight; transaction rolled back afterward |
| P12-N08 | Transactionally remove test notifications, disable distribution, then invoke notification function | PASS: zero notifications and member final-document denial |
| P12-N09 | Transactionally make current document V5/stage4 | PASS: zero notifications and member final-document denial |
| P12-N10 | Transactionally set document status to in-progress | PASS: zero notifications and member final-document denial |
| P12-N11 | Transactionally replace stored V6 hash with invalid synthetic value | PASS: zero notifications and member final-document denial |
| P12-N12 | Restore all negative cases through rollback | PASS: original notifications and verified V6 preserved |
| P12-N13 | Complete President approval using browser, query database before returning to student pages | PASS: exactly one final notification already exists for the correct browser petitioner; proves automatic finalization, not student recovery or direct invocation |
| P12-N14 | Open authenticated account-menu inbox, click final notification | PASS: notification visible, correct subject/petition detail page opens |
| P12-N15 | Revisit/reload My Petitions, which invokes existing recovery behavior | PASS: one final notification remains, no duplicate |
| P12-N16 | Log in as unrelated student, inspect notification links | PASS: no link for the completed browser petition |

P12-N06/N07 use the existing finalization notification retry path. The separate `paos_retry()` API is for failed PDF generation and was not forced onto an already-valid final document. No application error suppression or direct SQL approval was introduced.

HTTP logs contained no `1066`, `Not unique table`, PAOS generation failure, post-approval processing failure, or notification-recovery-failure messages. Successful notification SELECT/INSERT execution additionally confirms that the original alias error no longer occurs for this schema.

## Browser and regression evidence

The existing browser suite executed synthetic student submission/evidence processing, Department Head review and instructor assignment, Accounting draft/publication/manual payment verification/approval, Campus Director, VPAA, and President manual approval, V6 preview and download. Additional notification assertions ran in that same workflow, not a simulated UI.

The student notification link remains the existing authenticated petition-detail link, not a public PDF URL. After following it, authorized V6 download succeeded with a PDF body and matching SHA-256 response header. Nonmember and cross-group document requests returned 404; Faculty and student Accounting access were denied; unauthenticated access redirected to login. Old/invalid student versions 1, 5, 7 and -1 were denied. Distribution-disabled access denied even the authorized member.

The 52-assertion PHP regression again verified all six revisions, manual stage ordering, duplicate-approval rejection, executive incomplete/inactive-actor denial, five authorized approvals, and stored PDF hashes. The 24-assertion security suite verified signatory sources, rate-change snapshot immutability, notification delivery/retry, file corruption rejection/restoration, malformed file-reference rejection and exactly six revisions after repeated generation.

Financial behavior is unchanged: synthetic lecture `200.44 × 3 × 6 × 1.15 = 4149.10800`, rounded to `4149.11`, allocated as seven `518.64` shares and one `518.63` share. No duration policy decision was made. Laboratory multiplier 1.20 and lecture multiplier 1.15 were not altered.

PDF evidence checks validated all six file hashes, extracted control/form/version text, instructor plus five signatory names, eight petitioners and exact allocation. The browser-downloaded PDF contained its own synthetic subject and final signatory. No schedule autofill, signatures or Ready for Signature feature was added.

## Evidence and reproduction

Durable private evidence: `/home/kean/Documents/EVSU_Knowledge/Phase_1_2_SYNTHETIC_TEST_EVIDENCE/`.

Key files:

- `regression.log`, `security.log`, `notifications.log`, `pdf-schema.log`, `browser-results.json` — actual results.
- `notification-recipients.json` — eight synthetic recipient/petition/event-key rows and expected/actual counts.
- `03-final-notification.png` — actual visible inbox screenshot, inspected; existing narrow notification layout preserved.
- `01-student-ready.png`, `02-member-final.png`, approval screenshots — actual browser workflow.
- `regression-V1.pdf` through `regression-V6.pdf`, `final-paos.pdf`, `snapshot-summary.json`, `regression-V6.png` — synthetic original-byte documents, hashes and render.
- `schema-markers.json` — observed live markers.
- `mail-sink.log` — locally captured synthetic test email; final PAOS notifications themselves are database inbox items, not email delivery.

Reuse the Phase 1.1 helper setup in a fresh private directory, source its protected test environment, run the existing full regression, create browser fixture, start loopback servers, run the browser suite, then security, Phase 1.2 notification acceptance and PDF/schema suites in that order. Security expects the eight regression members' first final-notification delivery; use a fresh database for a full rerun. No credentials are printed here or copied into evidence.

## Git and production safety verification

Initial status: **88 modified tracked files and 270 untracked paths**. Final status after this report: **88 modified tracked files and 272 untracked paths**. The two added paths are the new notification test and this report. The application/test files edited in place already existed with user work.

Before/after SHA-256 comparison of **all 315 tracked files** found only `app/paos.php` changed during this phase. The pre-edit working-tree copy proves its two-line change. The two pre-existing untracked test harness files were edited only as documented above. No reset, clean, revert, discard, unrelated application edit, dependency install, or commit was performed.

The environment helper recorded production full-row table fingerprints before provisioning. Comparisons after workflow execution and again after cleanup all matched. Required live/test schema-column capabilities matched across eleven relevant tables. Highest live marker remains 33 with documented gaps (`1,2,8,10,11,12,13,15,16,17,19,20,21,22,23,24,25,26,27,29,30,31,32,33`); no migration was replayed or applied. Row fingerprints demonstrate observed before/after equality, not a claim about all possible concurrent external activity.

Cleanup stopped the session-created loopback servers and SMTP sink; no listeners remained on 8111–8113. Only `evsu_phase11_test_43f6b16bb2` and its session-created restricted runtime account were dropped, after a final production fingerprint check. Private credential manifests were deleted. Synthetic source and production records were not changed by our writes. Private evidence/uploads remain for inspection; the disposable database can be reconstructed from the source fixture and test scripts, not recovered as the same live instance.

## Remaining limitations and Phase 2 readiness

The scoped existing PAOS/manual-payment baseline is now complete for these fixtures, including final notifications. There are no remaining failed or blocked assertions in this run. This is not exhaustive coverage of concurrency, every prerequisite configuration, every subject classification, historical migration replay, or production Apache topology. Browser testing uses isolated PHP HTTP servers and synthetic accounts. The cramped existing notification layout is retained; no UI redesign was authorized.

Phase 2 may be considered for separately authorized controlled implementation using the existing roadmap. Financial duration 6 versus 18, mixed lecture/laboratory policy, future Cashier governance, receipt authority and privacy decisions remain institutional prerequisites. Future Cashier, GPC, provider/mock payment, executive mock approval and new release-state capabilities remain unimplemented. Production deployment/distribution is **not authorized by this baseline result**.

Stopped after Phase 1.2. Phase 2 has not begun.
