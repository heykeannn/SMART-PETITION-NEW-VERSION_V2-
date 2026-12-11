# Phase 9.3.2 — Final Maya Sandbox Payment Acceptance

**Result: local sandbox payment and downstream synthetic workflow completed.** One successful Maya Sandbox payment was completed and verified against Maya's Secret API Key. Executive approvals and final PAOS were generated only in a schema-040 isolated test database, and are explicitly marked test-only. No production payment or institutional approval was made.

## Status summary

| Result | Count | Scope |
|---|---:|---|
| PASS | 13 | Storage recovery, authenticated submission, workflow, actual Maya payment, reconciliation, ledger, Cashier, GPC, approvals, PAOS integrity, isolation and focused service tests |
| FAIL | 0 | No unresolved failure in the accepted local payment path |
| BLOCKED / NOT VERIFIED | 1 | External Maya webhook delivery |

The invalid redirect-host, replay, wrong-currency, mismatched-reference, mismatched-amount, and provider-decline protections were checked with focused integration tests. No separate live sandbox declined-card checkout was run.

## Reports and scope

Read and continued from [Phase 9.3 integration report](./PAYMENT_PHASE_9_3_LARAVEL_MAYA_SANDBOX_INTEGRATION_REPORT.md) and [Phase 9.3.1 acceptance report](./PAYMENT_PHASE_9_3_1_MAYA_SANDBOX_FINAL_DEMO_ACCEPTANCE_REPORT.md). The existing Laravel integration and its native PHP handoff were reused.

The demonstration used the private presentation app and a synthetic academic workflow. The configured Maya key pair was checked against Maya's officially published shared sandbox pair without printing either key. The isolated runtime was constrained to `https://pg-sandbox.paymaya.com`, `MAYA_MODE=sandbox`, `MAYA_LIVE_PAYMENTS_ENABLED=false`, loopback services, and private test storage. The keys are shared public-testing credentials, not an EVSU merchant account. The hosted checkout visibly used the shared merchant branding (PokemonShop / Maya Developers Portal); that identity was not overridden or represented as EVSU. The accepted scope was **Maya Sandbox — Academic Demonstration Only**.

The checkout returned a usable hosted form at the exact permitted HTTPS hostname `payments-web-sandbox.maya.ph`. The user completed the official shared sandbox card and 3-D Secure test flow. The hosted page logged a JavaScript error, but the payment form remained usable and the transaction completed; see limitations.

## Interrupted-state recovery: private uploads

The earlier submission failure was caused by a private demo `UPLOAD_DIR` configured below the app document root. The existing upload security guard correctly rejected that configuration. I moved the 17 existing uploaded files into the private sibling directory `/home/kean/.local/share/evsu/payment_phase_9_3/private-storage/uploads`; no file was discarded. A later multipart failure exposed a second environment issue: the global PHP `upload_tmp_dir` was `daemon:daemon` with mode `0700`, inaccessible to the demo process.

Corrective actions:

- Set the private demo `UPLOAD_DIR` to the sibling directory outside the document root and preserved the document-root rejection guard.
- Updated [start_maya_demo_app.py](../tools/start_maya_demo_app.py) to create and use a private PHP multipart temp directory beside the upload storage, owner-only and mode `0700`.
- Kept the original 17 files; the storage directory contained 25 files after the workflow and PAOS outputs were generated. Private storage directories are `kean:kean`, mode `0700`; stored evidence and PDFs are mode `0600`.
- Removed the temporary upload diagnostic line before retrying. The authenticated synthetic upload then succeeded; OCR read subject SYN 106 and failed target grade 5.00, and Department Head verification showed one of one evidence files verified.

At the end of acceptance, the pre-test private demo `.env` was restored from its owner-only backup. It points to the original private synthetic demo DB, not the Phase 11 test clone. Its `UPLOAD_DIR` still points to private sibling storage. The Maya credentials overlay remains owner-only (`0600`) and was not printed or replaced.

## Fresh synthetic workflow

- Student: synthetic account; group **56**, reference **PET-2026-0001**.
- Subject identity: **SYN 106 — Synthetic Sequence No Prerequisites**, subject ID 41; selected placement **AY 2023–2024, 2nd Semester**; one synthetic petitioner.
- Student submitted through the authenticated petition form with OCR grade evidence. Department Head verified the uploaded document, assigned Synthetic Faculty, and approved the group.
- Accounting saved and forwarded the existing assessment calculation. The test selected the synthetic Lecture classification and six weeks: **₱201 × 3 units × 6 weeks × 1.15 = ₱4,160.70**. Cashier published that unchanged assessment.
- The student’s published assessment showed Pay with Maya Sandbox and the same ₱4,160.70 due.

## Maya checkout and payment evidence

| Field | Verified value |
|---|---|
| Provider endpoint | `https://pg-sandbox.paymaya.com` |
| Checkout ID / provider transaction ID | `d4735018-8d23-4fce-b890-49e2ddf9f99c` |
| Maya request reference | `EVSUM-OPGQBYKC6MEEE6AGVHRUNUIG` |
| Hosted checkout origin | `https://payments-web-sandbox.maya.ph` |
| Amount and currency | **PHP 4,160.70** |
| Secret-key Payment Details result | HTTP 200; `PAYMENT_SUCCESS`, `isPaid=true`, matching checkout ID, request reference, amount `4160.7`, and currency `PHP` |

The first API reconciliation exposed an actual response-shape mismatch: Maya's Payment Details response used top-level `status`, `amount`, and `currency`, while the adapter only read `paymentStatus` and `totalAmount`. I corrected [MayaSandboxGateway.php](../laravel/app/Services/MayaSandboxGateway.php) to accept the actual documented/observed response fields as well as existing aliases, while continuing exact ID, reference, amount-in-cents and PHP checks. The student then checked status again; the server verified the provider payment and posted it to the existing ledger.

Ledger evidence in the private synthetic database: one paid `maya_sandbox` ledger row, payment ID 331, assessment ID 124, **₱4,160.70 PHP**, verified timestamp present, provider transaction ID equal to the checkout ID above. Repeating the student-side “Record Maya test payment” action did not add a second row. The student Payment Assessment then showed Paid, outstanding **₱0.00**; the group tracker showed one eligible / one paid / zero unpaid, **100%**, assessed and verified payments both **₱4,160.70**.

The payment confirmation action was available in the student payment history. Cashier Payment Monitoring visibly showed PET-2026-0001 as Fully Paid: assessment ₱4,160.70, verified ₱4,160.70, outstanding ₱0.00, 1/1 paid, 100.0%. The rendered Cashier Dashboard showed:

- Total Assessed: **₱105,122.52**
- Total Collected: **₱62,248.29**
- Outstanding Payments: **₱42,874.23**

The summary totals reconcile: ₱62,248.29 collected + ₱42,874.23 outstanding = ₱105,122.52 assessed. The synthetic group's ₱4,160.70 payment is included in those totals. I brought only the private presentation snapshot's dashboard markup/calculation and responsive card classes in line with the already existing project implementation so the acceptance could verify the actual six-card rendered view; the project implementation itself was not redesigned.

## GPC, approvals and PAOS

- Cashier created valid Group Payment Certification **EVSU-GPC-2026-000024**, certification ID 27, against group assessment ID 17. Its snapshot records one eligible member, total assessment **416070 cents**, verified payments **416070 cents**, and a matching snapshot SHA-256. Cashier UI reported Accounting review pending.
- Synthetic Accounting approved the certification; the certification event log records `accounting_approved`.
- The same group completed manual Campus Director approval in the private synthetic workflow.
- The test-only group state and its payment/GPC records were cloned into **`evsu_phase11_test_fce9b39fe1`**, using its existing schema-040 guarded mock workflow. The mock guard was not weakened. VPAA and University President approvals have `decision_source=mock_test`, no approver employee ID, and the actor label `TEST MOCK SYSTEM — NOT AN INSTITUTIONAL APPROVAL`. Both mock run records succeeded. The cloned test group ended approved. These are not institutional decisions and do not authorize institutional PAOS release.
- The isolated document registry finalized at **EVSU-PAOS-2026-000012, V6**. The six revisions retained subject SYN 106 and AY 2023–2024 / 2nd Semester in their snapshots. V5 and V6 carry the test-only mock classification. Every stored PDF began with `%PDF-` and its actual SHA-256 matched its version-row SHA-256. Final V6 passed `paos_final_v6_verified()`.

| PAOS revision | Stored PDF SHA-256 | File hash |
|---:|---|---|
| V1 | `4afc92f109cf004a5efe781f27480f73b4c7c18190154e4531f915f0d0d832f0` | Match |
| V2 | `06ea8edf636d9427ef79ff14194398a4e96c946acfb9072f3b24c3888de55847` | Match |
| V3 | `ff5611ba1b6c8152f997670d1b4815d34646a573ff1e239bcbf1a2332e75374f` | Match |
| V4 | `755fd527f14b89a52c73ad1984a6c00d6c5757ea107ad8038a769ab550cdfcf4` | Match |
| V5 | `f70a27b2288ba40fa9a066714483889e0f1aac6014675950a67d05a89fb9bb28` | Match |
| V6 | `578f9bed65c8c461069fbe8124c803f7461700cb8c40e997c649becdb2538b70` | Match |

## Security checks and test results

- Focused Laravel feature suite: **8 passed, 33 assertions** (`MayaSandboxIntegrationTest`). Coverage included signed internal service requests, nonce replay rejection, exact trusted checkout host validation, wrong currency rejection before a provider request, mismatched provider reference/amount remaining `reconciliation_required`, provider-decline mapping to `failed` with no paid timestamp or transaction credit, and reconciliation of the actual Maya Payment Details response shape. The exact-match response test verifies amount, currency, reference, provider transaction ID, and paid status.
- PHP syntax checks passed for the modified Laravel gateway, its feature test, and the private cashier dashboard. Python AST parsing passed for both start scripts.
- The actual UI duplicate-record action left the ledger at exactly one payment. Return handling retrieves the attempt through the authenticated internal service and always reconciles by Secret-key provider lookup; browser return query values alone do not post a ledger credit.
- Maya's signed external webhook delivery was **NOT VERIFIED**. No shared merchant webhook was registered, deleted, or changed. Internal native-to-Laravel HMAC authentication is separate from Maya's Secret-key authoritative payment lookup; neither is evidence of external webhook delivery.

## Files and environment changes

Project files changed for this resumed task:

- [tools/start_maya_demo_app.py](../tools/start_maya_demo_app.py) — private multipart temporary directory.
- [laravel/app/Services/MayaSandboxGateway.php](../laravel/app/Services/MayaSandboxGateway.php) — actual Payment Details JSON fields.
- [laravel/tests/Feature/MayaSandboxIntegrationTest.php](../laravel/tests/Feature/MayaSandboxIntegrationTest.php) — observed Maya response-shape acceptance.
- This report.

Private staging-only files changed:

- `/home/kean/.local/share/evsu/payment_phase_9_3/presentation-app-20261207/cashier/cashier_dashboard.php` and its `assets/css/cashier_ui.css` — brought the synthetic dashboard view into alignment with the six-card project implementation for rendered acceptance.
- The private demo `.env` was temporarily directed to the isolated schema-040 test clone, then restored to its saved private demo DB configuration. The separate test clone retains the synthetic workflow and test-only approvals for evidence.
- Private upload storage and PHP upload temp folders were set outside the document root, owner-only. No credentials or active configuration were changed.

The active institutional database, active project `.env`, Phase 9.2 deployment candidate and real financial records were not modified. Nothing was deployed.

## Limitations

- External Maya webhook delivery is not verified; the local demo used the secure server-side payment-detail verification fallback.
- A separate live sandbox declined-card checkout was not run; the provider-decline response path passed its isolated service integration test. Negative-path tests also covered wrong currency, mismatched provider details, nonce replay and untrusted redirect hosts.
- Shared sandbox checkout branding is not EVSU and is clearly presented as the shared demonstration merchant.
- The hosted checkout produced a JavaScript console error although payment was completed and verified.
- The private snapshot's student My Petitions route has an unrelated stale-schema `decision_source` error on some views; it did not prevent the tested student submission, payment status, group progress, Cashier flow, or approvals. It was not changed in this payment acceptance.
- No genuine executive approval or official PAOS release was attempted. The final PAOS V6 is test-only.

## Start and stop the isolated demonstration

Run these in two terminals. Both launchers verify the private overlay, loopback listener, sandbox-only mode and isolated storage/database before starting.

**Terminal 1 — Maya Laravel service**

```bash
cd /opt/lampp/htdocs/SMART-PETITION-BACKUP
EVSU_MAYA_CREDENTIALS_FILE=/home/kean/.local/share/evsu/payment_phase_9_3/maya-shared-sandbox.env \
EVSU_MAYA_DEMO_ENV=/home/kean/.local/share/evsu/payment_phase_9_3/presentation-app-20261207/.env \
python3 tools/start_maya_laravel_service.py
```

**Terminal 2 — private synthetic PHP app**

```bash
cd /opt/lampp/htdocs/SMART-PETITION-BACKUP
EVSU_MAYA_CREDENTIALS_FILE=/home/kean/.local/share/evsu/payment_phase_9_3/maya-shared-sandbox.env \
EVSU_MAYA_DEMO_ROOT=/home/kean/.local/share/evsu/payment_phase_9_3/presentation-app-20261207 \
python3 tools/start_maya_demo_app.py
```

Use `Ctrl+C` in each terminal to stop its service. Both services were stopped after acceptance. Do not set a public tunnel or production payment configuration.
