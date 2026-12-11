# Phase 1.1 — Regression repair and final PAOS baseline

Date: 2026-12-04, Asia/Manila. Database/PDF timestamps use UTC (2026-12-03 during execution).

## Outcome: PARTIAL — notification defect remains

The regression harness defect is repaired without changing application authorization. The existing manual approval workflow successfully generated PAOS V1–V6 in both PHP regression and authenticated Chromium testing. Final document content, hashes, financial allocation, signatories, and student release restrictions were verified. **Final PAOS inbox notification creation fails with MariaDB error 1066 (duplicate alias `d`).** Notification retry/idempotency is blocked by that defect. Application logic was deliberately not repaired in this test-only phase.

Do not treat this report as complete Phase 1.1 acceptance or production deployment approval. Do not automatically begin Phase 2.

## Documentation-first scope

Read and reused [Phase 1 runtime report](PHASE_1_RUNTIME_VALIDATION_AND_E2E_BASELINE_REPORT.md), [PAOS audit](PAOS_MOCK_APPROVAL_AND_FINALIZATION_AUDIT.md), and [implementation roadmap](NEW_PAYMENT_WORKFLOW_IMPLEMENTATION_ROADMAP.md). Source inspection was targeted to actor loading, PAOS, fixture construction, existing UI controls, and notification handling. This was not another architecture audit.

## Verified root cause and exact harness repair

The former regression supplied an executive actor containing only role and user ID. [executive_approval_scope](../app/campus_scope.php:24) requires an active actor. Rejecting missing `is_active` is correct authorization behavior, not an application failure.

In [test_paos_full_workflow_regression.php](../tests/test_paos_full_workflow_regression.php):

- `set_actor()` now returns canonical `current_user()` after setting the synthetic session. Failure to load an active authenticated actor throws.
- The executive visibility assertion uses that full canonical actor instead of a partial array. Activation is never hardcoded.
- For Campus Director, VPAA, and President, a copy missing `is_active` must be denied.
- Each executive is temporarily deactivated in the disposable database, reloaded, and rejected by both authentication and document visibility. A `finally` block restores the original database-derived activation value.
- The actual connected database must equal the explicitly supplied non-production test identity before fixture writes.
- `PAOS_KEEP_TEST_DB=1` permits controlled follow-up browser/security inspection. Existing default cleanup remains available.

The test's original fixture employee query still supplies identity/session information; authorization now comes from canonical loading, not that incomplete projection. No changes were made to [auth.php](../app/auth.php), [campus_scope.php](../app/campus_scope.php), or [paos.php](../app/paos.php).

Additional test-only files:

| File | Purpose |
|---|---|
| [phase11_environment.php](../tests/phase11_environment.php) | Synthetic clone, restricted runtime SQL user, identity/production-denial checks, full-row production fingerprints, validated cleanup |
| [phase11_browser_fixture.php](../tests/phase11_browser_fixture.php) | Synthetic reviewed standalone subject, offering, authorized petition batch, visibly synthetic academic evidence PDF |
| [phase11_servers.py](../tests/phase11_servers.py) | Loopback-only HTTP servers and no-relay SMTP sink; isolated sessions/uploads |
| [phase11_browser.cjs](../tests/phase11_browser.cjs) | Real Playwright Chromium UI actions, HTTP authorization checks, screenshots, downloaded PDF |
| [phase11_paos_security.php](../tests/phase11_paos_security.php) | Snapshot immutability, release predicates, corruption, notifications, retry checks; nonzero exit on notification failure |
| [phase11_evidence.php](../tests/phase11_evidence.php) | PDF text/hash verification and read-only comparison of required live/test schema columns |

## Runtime and isolation evidence

PHP CLI: XAMPP PHP 8.3.37. Database: MariaDB 10.11.19. Existing local database service and socket were available. No service installation, administrator escalation, or historical migration replay was needed. Compatible PHP CLI scripts and the already installed Playwright/Chromium were used; incompatible PHPUnit was not used or replaced.

| Component | Actual configuration/evidence |
|---|---|
| Source fixture | `evsu_prereq_browser_20261203`; existing documented synthetic fixture, not a production-record clone |
| Source-account validation | All source accounts matched synthetic usernames or `example.test` email addresses; synthetic fixture provenance checked against existing test documentation |
| Disposable database | `evsu_phase11_test_82bbe8ae73` |
| Runtime privilege | Unique session-created user granted only SELECT/INSERT/UPDATE/DELETE on this test schema |
| Production denial | Runtime connection selected the exact test database; attempted production table read failed with SQLSTATE 42000 |
| Provisioning privilege | Separate local administrative socket connection used only to copy the synthetic fixture, create/drop the test database/user, and read production fingerprints/metadata |
| Private root | `/tmp/evsu-phase11-s1d8Ln`, mode 0700; environment manifests mode 0600 |
| HTTP release-enabled | `127.0.0.1:8111`, unchanged application, existing dev router, test-only distribution=1 |
| HTTP release-disabled | `127.0.0.1:8112`, same isolated data, distribution=0 |
| Storage | Separate private uploads, session storage and upload temporary directory under the private root |
| Email | SMTP `127.0.0.1:8113`, no-relay sink, blank external credentials; PHP sendmail disabled |
| Browser network | Requests restricted to the two loopback HTTP ports; external asset requests aborted |
| Login | Only synthetic student/employee identities through normal login pages; no production authentication |
| Financial actions | Existing manual recording with synthetic references only; no provider connection, official real payment, or real revenue |

The original production browser tab was not used for testing. Apache was not required for the isolated acceptance path: PHP HTTP servers served the unchanged app on separate ports. No claim is made that this retested every Apache deployment rule.

### Cleanup and rollback

After evidence capture, the HTTP/SMTP supervisor was stopped. Socket inspection confirmed no listeners on 8111, 8112, or 8113. The exact session-created test database and its restricted SQL user were dropped using the validated manifest. The two private environment manifests containing test credentials were deleted. The source synthetic database and production database were retained unchanged by our write operations. Private synthetic uploads/evidence remain in the task directory for inspection; a durable evidence copy is in the vault. The removed database can be recreated from the source fixture using the harness; it is not recoverable as the same database without reconstruction.

## Actual schema capabilities

Live markers were read directly:

`1,2,8,10,11,12,13,15,16,17,19,20,21,22,23,24,25,26,27,29,30,31,32,33`.

Highest marker 33 is **not** proof that every migration through 33 was applied. Missing ledger numbers remain 3–7, 9, 14, 18, 28. No migrations were applied to production or replayed on the test clone.

Read-only information-schema checks confirmed identical live/test column names, types, nullability, column-key flags and generated-column metadata for: users, petition groups/members, group assessments, individual fee assessments, payments, approvals, PAOS documents/versions, notifications, and standalone subject identities. Actual execution also verified the required assessment/snapshot and six-revision capabilities. This comparison is not a full foreign-key or index-definition audit. No missing required column capability was encountered; the notification failure is a query alias collision, not an absent migration.

## Test register and counts

Counts below are **individual final-run assertions**, not independent end-to-end scenarios. Each PASS line in the retained logs and each browser JSON entry is one assertion; one regression completion assertion is included. Initial harness-development attempts are documented separately and not added to final-run counts. Infrastructure setup, lint, cleanup and visual inspection are supplementary evidence, not added assertions.

| Final suite | PASS | FAIL | BLOCKED | PARTIAL | NOT TESTED | NOT IMPLEMENTED |
|---|---:|---:|---:|---:|---:|---:|
| PHP full workflow (`regression.log`) | 52 | 0 | 0 | 0 | 0 | 0 |
| Authenticated browser (`browser-results.json`) | 34 | 0 | 0 | 0 | 0 | 0 |
| Release/snapshot/notification security (`security.log`) | 22 | 1 | 1 | 0 | 0 | 0 |
| PDF/schema evidence (`pdf-schema.log`) | 31 | 0 | 0 | 0 | 0 | 0 |
| **Total** | **139** | **1** | **1** | **0** | **0** | **0** |

Overall phase classification is PARTIAL despite the assertion table containing no individually PARTIAL assertion. The security suite exits 1 because its notification test fails. The zero NOT IMPLEMENTED count does not assert that proposed payment/Cashier features exist: those are outside this baseline's execution register and were not implemented.

### Preconditions, execution, expected and actual results

All rows below use the isolated environment and synthetic accounts described above. The detailed assertion labels are in the retained suite logs; these rows group related assertions without adding to their counts.

| ID | Execution and expected result | Actual result / evidence |
|---|---|---|
| P11-R01 | Canonical active executive actor can view its authorized stage | PASS for Campus Director, VPAA, President; regression |
| P11-R02 | Remove `is_active`, then separately deactivate/reload each executive; both must deny | PASS, six negative visibility cases; inactive authentication also rejected |
| P11-R03 | Review synthetic standalone identity/offering; enrolled student resolves eligibility; form group | PASS; no curriculum mapping required for this verified no-prerequisite fixture |
| P11-R04 | Assign instructor, DH approve, publish Accounting assessment | PASS: V1 then V2; eight obligations |
| P11-R05 | Attempt Accounting approval before all payments; pay partial/full then approve explicitly | PASS: incomplete/unverified payment blocked, all eight verified, payment alone does not approve; V3 only on Accounting decision |
| P11-R06 | Campus Director, VPAA, President use existing manual decision service sequentially | PASS: V4, V5, V6; five authorized approval records |
| P11-R07 | Repeat approvals and stage generation; no duplicate revisions | PASS: repeated approvals denied, six logical revisions retained |
| P11-B01 | Login via UI; upload synthetic evidence and submit petition | PASS: evidence processing and persisted petition in browser-results |
| P11-B02 | DH UI evidence review, instructor assignment, approval | PASS: persisted approval and V1 |
| P11-B03 | Accounting UI six-week draft, publication, manual receipt verification, explicit approval | PASS: issued assessment and verified manual payment; V3 |
| P11-B04 | Executive UI approvals, each authenticated separately | PASS: sequential persisted approvals and browser group V6 |
| P11-B05 | Preview link and download link; PDF header/body/hash must agree | PASS: popup opened, download saved, HTTP SHA-256 matched response hash |
| P11-S01 | Member requests download before finalization / with distribution disabled | PASS: HTTP 404 for both; disabled CLI notification call returns zero |
| P11-S02 | Final authorized member with test-only distribution enabled downloads | PASS: HTTP 200 PDF |
| P11-S03 | Outsider, cross-group, Faculty, student Accounting access, anonymous request | PASS: respective protected routes return 404/403/redirect; browser JSON has exact cases |
| P11-S04 | Student requests versions 1, 5, 7, -1 | PASS: all HTTP 404 |
| P11-S05 | Corrupt V6 bytes, verify hash/final predicate/member release, restore original | PASS: corrupted file rejected at application service layer; restored hash identical. HTTP route under corruption was not separately exercised |
| P11-S06 | Malformed file reference must reject path traversal | PASS: application file-resolution service rejects |
| P11-F01 | Change configured instructor rate after publication; historical records must remain unchanged | PASS: assessment row and all six snapshot JSON strings unchanged; original test rate restored |
| P11-F02 | Compare V2–V6 financial values, distinguish approval metadata | PASS: all money/allocation/publication fields unchanged; approval timestamp intentionally added after Accounting approval |
| P11-P01 | Extract all six PDFs, compare control/form/version and stored SHA-256 | PASS: all six hashes and extracted identifiers match |
| P11-P02 | Final PDF must contain six actor names, eight students, correct allocated amounts | PASS: extracted content and visual inspection; separate browser PDF contains its synthetic subject and final signatory |
| P11-N01 | Finalization should notify eight eligible regression members | **FAIL**: SQLSTATE 42000 / MariaDB 1066, duplicate alias `d` |
| P11-N02 | Repeating successful final notifications must create no duplicates | **BLOCKED** by P11-N01; do not infer idempotency from source alone |
| P11-N03 | Send synthetic test OTP message through existing mail function to loopback sink | PASS: captured locally for `synthetic-sink@example.test`; never relayed |
| P11-D01 | Compare required live/test schema metadata and read live markers | PASS: 11 tables match column capabilities; marker gaps explicitly retained |

### Intermediate harness corrections, not application fixes

The first browser submission correctly failed because its new subject lacked an authorized petition batch. Fixture setup now uses the existing `manage_petition_batch()` service as synthetic Super Admin. The initially assumed TCPDF include path was corrected to the project's existing TCPDF location. The first financial comparison incorrectly expected the V2 publication snapshot's `approved_at` to equal the later approval snapshot. The corrected assertion compares all financial values/publication metadata, verifies the expected timestamp transition, and separately proves byte-identical preservation of every stored historical snapshot after a rate change. These are harness defects, unlike P11-N01.

## PAOS evidence and financial preservation

Regression group 45 retained control `EVSU-PAOS-2026-000004`; browser group retained `EVSU-PAOS-2026-000005`. Institutional form code remains `EVSU-ACA-F-012`, distinct from document control and petition references.

| Revision | Trigger | Result |
|---|---|---|
| V1 | Department Head approval | Generated, hash verified |
| V2 | Accounting assessment publication | Generated with financial snapshot and obligations, hash verified |
| V3 | Accounting approval after full verified payment | Generated, Accounting signatory present, hash verified |
| V4 | Campus Director manual approval | Generated, signatory populated, hash verified |
| V5 | VPAA manual approval | Generated, signatory populated, hash verified |
| V6 | President manual approval | Finalized, signatory populated, hash verified |

Synthetic lecture computation: `200.44 × 3 × 6 × 1.15 = 4149.10800`, rounded group amount `4149.11`. Seven members owe `518.64`, one owes `518.63`; total exactly `4149.11`. The six-week fixture does not resolve institutional policy between factors 6 and 18. Neither lecture 1.15 nor laboratory 1.20 was changed; this targeted run did not add a fresh laboratory formula scenario.

V6 SHA-256: `4e5f77176cf9b116b5fbb2d2bfe4630a18e35389ff9e8ff5cfaf7e6dbb046e92`. All version hashes are in `snapshot-summary.json`. PDF extraction verifies instructor plus five approval signatory names against synthetic authorized records. The render is a readable single-page original-form layout, without fabricated signatures. Time, days and room remain blank in this fixture; no new schedule autofill or Ready for Signature state was introduced.

## Notification defect: evidence and required next authorization

[paos_notify_finalized_students](../app/paos.php:387) calls `academic_identity_sql('s','d','g')`. [academic_identity_sql](../app/config.php:103) expands this into a join of `program_subject_identities d`. The notification query then also joins `paos_documents d`, producing MariaDB 1066. The browser workflow can finalize and download despite this failure because post-approval PAOS handling catches processing errors; the passing browser assertions must not be interpreted as successful inbox delivery.

Required follow-up, **not performed**: authorize a narrowly scoped application fix using distinct SQL aliases, then rerun eight-member notification delivery, browser finalization notifications, retry/idempotency, and existing release-disabled checks. Do not turn on production distribution to work around the failure.

## Evidence locations

Durable evidence folder: `/home/kean/Documents/EVSU_Knowledge/Phase_1_1_SYNTHETIC_TEST_EVIDENCE/` (private, synthetic records only). Contents include:

- `regression.log`, `browser-results.json`, `security.log`, `pdf-schema.log` — final executed checks.
- `regression-V1.pdf` through `regression-V6.pdf`, `final-paos.pdf`, `snapshot-summary.json`, `schema-markers.json`.
- `regression-V6.png` — actual rendered PDF, visually inspected.
- `01-student-ready.png`, `02-member-final.png`, `approval-accounting.png`, `approval-campus_director.png`, `approval-vpaa.png`, `approval-university_president.png` — real browser captures.
- `failure.png` — initial fixture batch setup failure, not the final result.
- `mail-sink.log` — synthetic email capture only; not proof of successful PAOS inbox notifications.

These documents contain synthetic names and are test evidence, not institutional approval or official receipts. Preserve their original bytes for integrity checks; do not distribute them as university records. No production account details, hashes, credentials or API keys are included in the report/evidence copy.

## Reproduction and testing limitations

Use a fresh private directory with `mktemp -d /tmp/evsu-phase11-XXXXXX`; run the environment helper `setup`, source its protected environment file, run the regression with keep enabled, then create the browser fixture. Start the test servers and run the browser script with the already installed Playwright module path. Run security/evidence suites, verify production fingerprints, stop servers, and use the environment helper's `cleanup` action. The fixture assumes the documented source fixture's synthetic users/program/semester are available; validate those prerequisites before reuse. Do not point these tools at production or reuse a populated disposable directory for a fresh run.

The CLI workflow constructs its synthetic petition group directly for service regression; the separate browser test exercises real submission/evidence handling. This run validates a verified no-prerequisite identity, not every prerequisite configuration, laboratory case, concurrent request, deployment topology, or historical migration. Preview link behavior and downloaded PDF were tested; detailed PDF content was checked through extraction/rendering, not inferred from the preview popup. No future Cashier/payment-provider/mock-approval feature was implemented or tested as existing behavior.

## Git and production safety

Initial status for this phase: **88 modified tracked files, 263 untracked paths**, rather than relying on the older audit's 257 untracked paths. Before adding this report, status was 88 modified tracked files and 269 untracked paths, reflecting six new test infrastructure files. The pre-existing regression file was already untracked; its necessary targeted edits do not change that path count. **Final status: 88 modified tracked files, 270 untracked paths**, including this report. No commit was made.

No reset, clean, checkout/revert, application migration, production write, production login, production release-setting change, real payment, or external email was performed. Full-row production table fingerprints were recorded before provisioning and compared after test mutations and again after cleanup; **all matched**. The fingerprint method hashes each row locally, sorts hashes per table, then hashes the collection; no personal data is printed or copied. Metadata comparisons are read-only. Fingerprints establish observed before/after row equality, not a guarantee about unrelated concurrent actors or every filesystem byte.

Five PHP test/helper files passed PHP lint, the browser script passed Node syntax checking, and editor diagnostics reported no errors for the PHP files. No application business-logic edits were made. Existing tracked modifications remain user work.

## Readiness for Phase 2

Harness repair: ready. Existing V1–V6 manual lifecycle and document-access baseline: verified for the tested fixtures. Financial snapshots and final PDF integrity: verified. Final-notification baseline: **not ready**. Complete Phase 1.1 sign-off and production deployment: **not ready** until P11-N01 is fixed under separate authorization and P11-N02 is executed successfully. The factor-6-versus-18 policy remains unresolved. Phase 2 has not started.
