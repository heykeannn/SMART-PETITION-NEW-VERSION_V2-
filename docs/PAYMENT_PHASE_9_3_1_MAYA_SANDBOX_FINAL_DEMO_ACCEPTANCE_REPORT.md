# Payment Phase 9.3.1 — Maya Sandbox Final Demo Acceptance Report

**Date:** 2026-12-07 (Asia/Manila)  
**Result:** **BLOCKED — merchant identity not acceptable; no payment submitted.**

## Scope and safety

The existing Phase 9.3 implementation in [PAYMENT_PHASE_9_3_LARAVEL_MAYA_SANDBOX_INTEGRATION_REPORT.md](./PAYMENT_PHASE_9_3_LARAVEL_MAYA_SANDBOX_INTEGRATION_REPORT.md) was reused. This was an isolated academic demonstration using the private synthetic application and database `evsu_phase9_3_demo_a73a36f127`. No active institutional database or financial record was changed. The Phase 9.2 clean deployment candidate was not modified.

Maya's official [Sandbox Credentials and Cards](https://developers.maya.ph/reference/sandbox-credentials-and-cards) page was consulted. An alternative public shared sandbox key pair was placed in an owner-only private overlay, distinct from the previous private pair. The pair was not printed in the terminal, report, or browser. The prior credentials were not reused. A shared sandbox merchant is not represented as an authorized EVSU merchant.

## Merchant identity and checkout

A fresh checkout was created through the existing Laravel gateway using the student-facing payment page and synthetic assessment 14.

| Check | Result | Evidence |
|---|---|---|
| API endpoint | **PASS** | Existing gateway used `https://pg-sandbox.paymaya.com/checkout/v1/checkouts`. |
| Checkout created | **PASS** | Maya returned checkout ID `d29e0c6f-a947-4265-a57d-b638fbcdccde`. |
| Redirect hostname | **PASS** | Browser rendered the HTTPS checkout on `payments-web-sandbox.maya.ph`, an exact hostname permitted by the existing gateway allowlist. |
| Amount and currency | **PASS** | Student UI and hosted order summary both showed PHP 1,383.04, matching the issued assessment. |
| Merchant identity | **FAIL / BLOCKER** | Rendered hosted checkout page title was **“PokemonShop”**. It is a named organization unrelated to an acceptable demonstration merchant; the page footer also showed “Maya Developers Portal.” The generic/shared merchant approval does not authorize use of this unrelated named identity. |
| Payment submitted | **NOT ATTEMPTED** | Stopped before card entry or “Confirm and pay.” No card details were entered. |

No merchant identity was fabricated, overridden, or concealed. Because the rendered merchant identity is unacceptable, the requested card payment and downstream acceptance were not attempted.

## Payment, verification, and ledger results

- **Actual sandbox payment:** **BLOCKED**; none submitted.
- **Secret-key authoritative payment retrieval:** **NOT RUN**; there is no payment to retrieve.
- **Payment amount/reference/provider transaction ID/success status/assessment ownership match:** **NOT VERIFIED**; these require an actual successful sandbox payment.
- **Ledger reconciliation:** **PASS — no Maya payment was credited.** No `maya_sandbox` payment ledger row was inserted. The isolated Laravel attempt store records only the newly created pending checkout; older unrelated attempts were left untouched.
- **Duplicate processing and forged redirect acceptance:** **NOT EXERCISED** in this checkout because there was no payment. The existing implementation uses server-side Secret API verification before ledger insertion; a browser redirect alone does not confirm payment. No webhook was used.
- **Internal request HMAC:** Existing native-to-Laravel internal request/response HMAC authentication was used for checkout creation. This authenticates the local service exchange; it is distinct from Maya payment verification.
- **Maya API verification:** Not run because no payment was made. The existing server-side fallback retrieves payment details using the Secret API Key when a payment exists.
- **External Maya webhook delivery:** **NOT VERIFIED.** No merchant-wide webhook was registered, deleted, or modified. No public tunnel was opened.

## Downstream workflow acceptance

The fresh checkout belonged to a synthetic student in the synthetic CCNA 223 group, whose pre-existing state was already partially paid and had a finalized PAOS V6. Because merchant identity failed before payment, this run did **not** add or mutate any financial record and did not claim a fresh end-to-end workflow.

| Requirement | Result |
|---|---|
| Student payment status and outstanding balance | **PASS — UI rendered UNPAID and PHP 1,383.04 outstanding before checkout; no change afterward.** |
| Group payment progress | **PASS — UI showed 1 of 3 fully paid and PHP 2,766.07 group balance before checkout.** |
| Sandbox payment confirmation and Cashier Total Collected / Monitoring | **BLOCKED — no successful payment.** |
| Group Payment Certification and Accounting approval after full payment | **BLOCKED — not run.** |
| Campus Director, isolated VPAA and President approvals | **BLOCKED — not run in this acceptance.** |
| Test-only PAOS V1–V6 regeneration and integrity checks | **BLOCKED — no new approval run; no documents regenerated.** |
| Genuine institutional PAOS release | **NOT PERFORMED.** |

## Webhook and configuration findings

- The isolated presentation app `.env` has `MAYA_ENABLED=false`; the private credential overlay was also reset to `MAYA_ENABLED=false` after the identity check. The two service processes were stopped, and ports 8120 and 8131 were verified closed.
- The active project `.env` still contains a malformed `MAYA_BASE_URL` value (`hhttps://...`). It was only inspected and was **not changed**. The isolated Laravel gateway itself uses the fixed official endpoint `https://pg-sandbox.paymaya.com`.
- The official alternative shared-sandbox pair remains in `/home/kean/.local/share/evsu/payment_phase_9_3/maya-shared-sandbox.env`, with owner-only file permissions. Maya remains disabled in that file and the private demo `.env`.
- A synthetic student's password hash was reset only in the isolated demonstration database to authenticate the acceptance account. No institutional account was changed.

## Modified files and private state

Project source changes made for this run:

- [tools/start_maya_laravel_service.py](../tools/start_maya_laravel_service.py) — private owner-only credential overlay validation; requires sandbox-only settings and a pair distinct from the original private configuration.
- [tools/start_maya_demo_app.py](../tools/start_maya_demo_app.py) — same guarded overlay mechanism for the isolated native PHP demonstration app.

Private demo state changed:

- Added the fresh pending checkout attempt to the private Maya attempt store; no payment ledger row was added.
- Reset one synthetic student account password hash in the isolated database for authenticated browser access.
- Disabled Maya in the private overlay and private presentation `.env` after the merchant check.

No other project application source, Phase 9.2 candidate, active `.env`, active database, financial record, provider webhook, or deployment was changed.

## Startup and shutdown commands

The launchers require a private synthetic app and a valid owner-only overlay. The current overlay is disabled and the launchers will refuse to start; do not enable it again until an acceptable merchant identity is supplied and approved.

When that blocker is resolved, start the Laravel service in Terminal 1 from the project directory:

```bash
EVSU_MAYA_CREDENTIALS_FILE=/home/kean/.local/share/evsu/payment_phase_9_3/maya-shared-sandbox.env \
EVSU_MAYA_DEMO_ENV=/home/kean/.local/share/evsu/payment_phase_9_3/presentation-app-20261207/.env \
python3 tools/start_maya_laravel_service.py
```

Start the native PHP app in Terminal 2 from the project directory:

```bash
EVSU_MAYA_CREDENTIALS_FILE=/home/kean/.local/share/evsu/payment_phase_9_3/maya-shared-sandbox.env \
EVSU_MAYA_DEMO_ROOT=/home/kean/.local/share/evsu/payment_phase_9_3/presentation-app-20261207 \
python3 tools/start_maya_demo_app.py
```

To shut down, press **Ctrl+C** in both terminals. This run used those launchers and both services were stopped; ports 8120 and 8131 were confirmed closed.

## Remaining blocker and next required task

Obtain an official sandbox merchant configuration whose hosted checkout resolves to an acceptable generic demonstration identity (or a separately authorized demonstration merchant), securely configure it in the private overlay, and repeat the rendered identity check. Keep Maya disabled until that identity is accepted. Then use a fresh synthetic group and complete the real sandbox payment, Secret API verification, exactly-once ledger checks, and downstream Cashier/GPC/approval/test-only PAOS workflow. No production deployment, Phase 10 work, or active financial mutation is authorized by this report.
