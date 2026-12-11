# Payment Phase 9.3 — Laravel / Maya Sandbox Integration Report

Date: 2026-12-07 (Asia/Manila)  
Outcome: **Integration code and sandbox checkout creation verified in private synthetic staging; EVSU payment acceptance is blocked by a sandbox merchant-account mismatch. No payment was submitted.**

## Scope and safety

Phase 9.3 adds a Laravel-backed Maya Checkout sandbox adapter to a separate private presentation copy derived from the Phase 9.2 demonstration app. The Laravel service stores provider attempts in an external private SQLite file; the native PHP app reaches it over loopback using signed requests and only credits the existing `payments` ledger after the authenticated service status lookup matches the assessment, amount, currency, reference, and transaction ID.

The private presentation app used the isolated synthetic database `evsu_phase9_3_demo_a73a36f127`, a separate runtime account, private upload/session paths, and loopback listeners on `127.0.0.1:8120` (PHP app) and `127.0.0.1:8131` (Laravel service). The live-payment flag was false. The existing active `.env` was read only to inspect the Maya base-URL setting; no credentials were included here, changed, or printed. The root `.env` contains a malformed `MAYA_BASE_URL` value beginning `hhttps://`; the integration deliberately uses Maya's fixed sandbox API host and does not read that value. The active database and active financial records were not connected to or changed.

No real payment method, card data, or live API endpoint was used. No payment was submitted, no native `payments` ledger row was created, and no deployment occurred. After the merchant mismatch was seen, Maya was disabled in the private presentation `.env`; the sandbox credentials were preserved. The unrelated active `.env` was not modified.

## Implementation

- `laravel/app/Services/MayaSandboxGateway.php` creates Maya sandbox checkouts with the configured Public API Key, retrieves payment status with the Secret API Key, enforces PHP and exact amount/reference matching, and maps provider statuses without trusting the browser redirect.
- `laravel/app/Http/Middleware/VerifyNativeMayaRequest.php` authenticates native PHP requests and service responses with timestamped HMAC signatures and nonce replay protection.
- `laravel/database/migrations/2026_12_06_184013_create_maya_sandbox_attempts_table.php` keeps provider attempts in a private SQLite store outside the Laravel app and public directory.
- `app/maya.php`, `student/maya_payment_action.php`, `student/maya_return.php`, and `assets/js/student_maya.js` add the guarded native-app adapter, assessment-owned checkout request, return/status path, and student interaction.
- `student/student_payment.php` shows the sandbox-only action in the private demo when enabled. `student/payment_receipt.php` labels any Maya transaction as a sandbox test confirmation, not an official receipt.
- `tools/start_maya_laravel_service.py` and `tools/start_maya_demo_app.py` start isolated loopback processes after validating the private environment and synthetic database identity.
- The exact sandbox redirect host allowlist accepts the prior documented `payments-web-sandbox.paymaya.com` and the host returned by the live sandbox response, `payments-web-sandbox.maya.ph`. It rejects suffix/lookalike hosts and non-HTTPS URLs. The allowlist fix is covered by automated tests.

The Phase 9.2 clean deployment candidate was not edited. The integration was exercised only in the separate private presentation copy.

## Verification performed

| Check | Result |
|---|---|
| Laravel feature suite | **PASS** — 5 tests, 20 assertions: signed checkout request/response, replay rejection, payment-detail mismatch rejection, wrong-currency denial, and exact sandbox-host validation. |
| Laravel full suite | **PASS** — 7 tests, 22 assertions. |
| Existing HitPay contract suite | **PASS** — all 20 reported contract checks passed; existing HitPay behavior was not removed from its service or configuration. |
| PHP syntax | **PASS** — Maya adapter, payment action, return endpoint, student payment page, and receipt page. |
| JavaScript syntax | **PASS** — `assets/js/student_maya.js`. |
| Private Laravel service health | **PASS** — loopback `/up` returned HTTP 200 after applying only the Maya-attempt SQLite migration. |
| Private native app health | **PASS** — student login and payment assessment pages returned HTTP 200. |
| Authenticated rendered payment page | **PASS** — a synthetic student saw the issued PHP 1,383.04 assessment, its unpaid state, and the Maya sandbox action. No historical assessment or financial record was edited. |
| Maya Checkout API | **PASS, sandbox only** — the configured sandbox API returned HTTP 200 with `checkoutId` and `redirectUrl`; the integrated native adapter then returned a pending attempt with a redirect on `payments-web-sandbox.maya.ph`. |
| Maya hosted checkout rendering | **PASS with blocker** — the returned URL rendered the exact assessment amount, PHP 1,383.04. The hosted page title identified the merchant as **“Saint Pio Animal Bite Center,”** not EVSU. |
| Payment outcome / native ledger reconciliation | **NOT RUN** — no test card was entered or submitted because the configured sandbox account identified a different merchant. No transaction was credited. |
| Maya webhook delivery/signature | **NOT VERIFIED** — no public callback endpoint was available; the demo is loopback-only. |
| Cashier/GPC/approval/PAOS workflow after Maya payment | **NOT VERIFIED** — no Maya payment reached the ledger, so downstream provider-payment compatibility cannot be claimed. Prior Phase 9.2 synthetic workflow acceptance remains separate evidence. |

The initial request was held by the app because the Maya response used `payments-web-sandbox.maya.ph`, which the first allowlist version did not accept. I confirmed the exact host in the actual HTTPS response, added it as an exact sandbox host, added lookalike-host tests, and created a new sandbox checkout successfully. The initial attempt was kept as a failed validation record in the isolated provider-attempt store; the fresh attempt remained pending. The only direct edit to that private SQLite store released that specific unredirected validation-failure attempt for retry. Neither action changed the native financial ledger.

## Merchant identity blocker

The provider API credentials currently available to the private test environment create a hosted checkout branded to another merchant. Although the amount and environment are sandbox-only, this is not acceptable evidence for EVSU acceptance. Do not submit the checkout or use these credentials for further EVSU payment tests. The private presentation environment now has `MAYA_ENABLED=false`.

To close Phase 9.3 acceptance, configure Maya-issued sandbox credentials belonging to the EVSU merchant account, then repeat the authenticated browser flow with a fresh synthetic assessment. Confirm the hosted page displays the EVSU merchant identity; complete one official sandbox test payment; verify the status by Maya's API; confirm exact one-time insertion into the existing synthetic payments ledger; then verify Cashier totals, GPC, approvals, and PAOS behavior. Public webhook delivery still requires a controlled reachable callback endpoint, allowlisting, and signature verification test. Do not switch on production/live payments during this follow-up.

## Deployment and rollback status

- **Active deployment:** unchanged; Phase 9.2 candidate remains separate and untouched.
- **Active database:** unchanged; no connection or mutation occurred.
- **Private presentation environment:** Maya disabled after the merchant mismatch. Its synthetic database and private logs remain isolated for evidence review.
- **Phase 10 / live payments:** not started / not enabled.
- **Rollback:** because no application files or migrations were applied to the active deployment, no production rollback is applicable. In the private presentation copy, disable Maya via `MAYA_ENABLED=false`; remove only the private Maya attempt SQLite file and synthetic test artifacts if the staging owner chooses to discard the rehearsal. Preserve the Phase 9.2 candidate and source snapshots.

## Maya references

- [Maya Create Checkout API](https://developers.maya.ph/reference/createv1checkout)
- [Maya One-time Payment Guide](https://developers.maya.ph/reference/accept-one-time-payment-using-maya-checkout)
- [Maya Checkout Sandbox Domains and Test Cards](https://developers.maya.ph/reference/about-maya-checkout)
- [Maya Payment Statuses](https://developers.maya.ph/reference/understanding-payment-statuses-in-maya-checkout)
- [Maya Webhook Security](https://developers.maya.ph/reference/webhook-security)
