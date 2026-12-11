# Final Authenticated UI Acceptance Report

**Date:** 2026-12-06 (Asia/Manila)  
**Result:** All requested authenticated UI acceptance checks passed in an isolated synthetic environment. No product defects were found; no application source changes were made.

## Test environment and safety

- The current project files were served on loopback using the documented Phase 11 harness (ports 8111/8112). Browser sessions authenticated through the regular login pages using synthetic Student, Department Head, Super Admin, Accounting, and Cashier accounts.
- A disposable `evsu_phase11_test_*` database was copied from the project's synthetic source, then migrations 034 and 035 were applied only to that test database. Its restricted runtime account was verified unable to access `evsu_petition_system`.
- The test database contained four issued synthetic fee assessments and verified synthetic payments. One synthetic Cashier account was created there. Synthetic PDFs were generated in private test storage to exercise PAOS/document preview integrity checks.
- The acceptance harness compared full-row hashes for every table in the active database after testing; all hashes matched. The disposable database and its runtime account were removed afterward. Private test evidence remains under `/tmp/evsu-phase11-acceptanceui/evidence/`.
- No active financial records, active database schema, application source, Phase 9.2 candidate files, or production deployment were modified. Phase 10 was not started.

## Results

| Area | Authenticated rendered result | Outcome |
|---|---|---|
| Department Head PAOS Documents | Logged in as synthetic Department Head. The page rendered without **Back to Dashboard** and showed the History, View, and Download icon actions. Clicking History opened the selected registry record and version history. The View endpoint returned HTTP 200 with an inline PDF; Download returned HTTP 200 with an attachment PDF and `%PDF-` signature. | **PASS** |
| Super Admin PAOS Documents | Logged in as synthetic Super Admin. The page rendered without **Edit PAOS** or **Back to Dashboard** and showed the History, View, and Download icon actions. Clicking History opened the record and version history. Both View and Download endpoints returned HTTP 200 PDF responses with the expected inline/attachment disposition. | **PASS** |
| Student My Petitions and document preview | Logged in as synthetic student `SYNTH-002`. Clicking **Open** displayed the Petition Details dialog for the selected petition. Submitted Documents displayed the **View Document** eye action, not a Download link. The authorized preview returned HTTP 200, `application/pdf`, inline disposition, `nosniff`, sandbox CSP, private no-store caching, and a valid PDF signature. Logging in as `SYNTH-001` and requesting that document returned HTTP 404 `Document not found.` | **PASS** |
| Accounting Dashboard | Logged in as synthetic Accounting. The rendered overview showed **For Assessment** and **Awaiting Payment** only; **Total Assessed** and **Total Collected** were absent. | **PASS** |
| Cashier Dashboard cards and totals | Logged in as the isolated synthetic Cashier. All six cards rendered: Forwarded Assessments, Existing Issued Assessments, Fully Paid Groups, Outstanding Payments, Total Assessed, and Total Collected. Both totals displayed **₱8,298.22**. | **PASS** |
| Cashier total reconciliation | The rendered values matched both `payment_obligations()` and an independent read-only SQL aggregation over issued assessments and payments with `status='paid'` and a non-null verification timestamp: 4 issued obligations, assessed 829,822 cents, collected 829,822 cents. | **PASS** |
| Cashier responsive layout | Measured rendered card positions and computed grid at 1440px, 768px, and 390px. Layout was 3 columns × 2 rows, 2 columns × 3 rows, and 1 column × 6 rows respectively. Document width matched viewport at all three sizes; no horizontal overflow. | **PASS** |
| Phase 9.2 candidate compatibility | `git apply --check` for the accepted Phase 9.2 candidate patch completed with exit code 0 against the current source tree. This is a read-only integration check; the patch was not applied. | **PASS** |

## Notes

The first disposable database copy lacked the newer 034/035 schema markers and its private upload directory did not contain the referenced synthetic PDFs. The harness was brought to the documented schema-35 baseline within the disposable database, and test-only PDFs were generated with matching test-database hashes. These were test-fixture prerequisites, not application defects. No implementation fix was needed.

The Phase 9.2 result establishes that the accepted patch dry-runs cleanly against the current source, so its hunks do not conflict with these verified UI changes. This acceptance does not deploy the candidate or replace the production policy, backup/restore, maintenance-window, and authorization prerequisites recorded in `PAYMENT_PHASE_9_2_CLEAN_DEPLOYMENT_CANDIDATE_REPORT.md`.

## Final status

All requested authenticated UI acceptance items passed. Existing source changes and accepted implementations were preserved. No deployment or Phase 10 work was performed.
