# Payment Phase 4.1 — PayMongo and GCash Test Integration

Date: 2026-12-05 (Asia/Manila)  
Status: **Implemented in private staging; local acceptance passed; external PayMongo test transaction remains blocked pending merchant test credentials and an authorized HTTPS webhook endpoint. Not deployed.**

## Scope and safety

Work was performed in `/home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205` against the disposable database `evsu_phase4_test_8ed85dfe8e`, using the restricted staging runtime account. Synthetic users, petitions, assessment revisions, payment attempts, webhook events, and PDFs remained in that staging database and private storage. The browser server used loopback only and was stopped after testing.

No active application source, active database, production credentials, PAOS distribution setting, real payment, public tunnel, or production migration was used or changed. Migrations 036 and 037 remain restricted to disposable test databases. No Cashier, Group Payment Certification, PayMongo live mode, GCash live payment, or Phase 5 work was added.

The completed Phase 4 report's 101 passing checks were treated as historical evidence and were not repeated wholesale.

## Official PayMongo contract reviewed

The current official documentation recommends Hosted Checkout v2: create a session with `POST /v2/checkout_sessions`, then send the customer to the returned hosted `checkout_url`. The implementation uses that endpoint and the GCash-only method list. The provider-hosted success/cancel return is informational; payment state is not changed from browser parameters. The documented successful Hosted Checkout event is `checkout_session.payment.paid`, whose payload carries the Checkout Session and payment details. [Hosted Checkout](https://docs.paymongo.com/docs/payment-channels-hosted-checkout), [Checkout Session resource](https://docs.paymongo.com/reference/checkout-session-resource), [Key concepts and lifecycle](https://docs.paymongo.com/docs/payment-channels-key-concepts).

Webhook verification follows the documented `Paymongo-Signature` timestamp and test-signature (`te`) HMAC-SHA256 contract over `timestamp + "." + raw request body`. The application checks the test signature, timestamp age, raw body, test-mode event, and rejects duplicate signature fields. [Webhook setup and signature verification](https://docs.paymongo.com/docs/developer-tools-webhook-setup-management), [Webhook events](https://docs.paymongo.com/docs/developer-tools-webhooks-events).

The adapter sends a stable `Idempotency-Key` when creating a Checkout Session. On an ambiguous response it retries only the identical stored request body with the same key, internal payment row, and reference, and only within PayMongo's documented 24-hour key retention. It will not create a fresh attempt while the result is ambiguous. [Idempotent requests](https://docs.paymongo.com/reference/idempotent-requests).

PayMongo documents test-mode Hosted Checkout and e-wallet testing; the test page can simulate outcomes without using real GCash credentials or money. Actual GCash enablement is account-dependent and was not checked because no merchant account was configured for this task. [Payment acceptance testing](https://docs.paymongo.com/docs/payment-acceptance-testing), [Payment channel testing](https://docs.paymongo.com/docs/payment-channels-testing).

Checkout Sessions remain `active` until explicitly expired; there is no automatic expiry or expiry webhook. This staging implementation does not call an expiry endpoint. It permits a new attempt only after the provider's authenticated session retrieval confirms `expired`; an active or unknown session remains locked. A cancel redirect alone does not cancel an attempt. [Checkout Session lifecycle and expiry](https://docs.paymongo.com/docs/payment-channels-key-concepts).

## Implementation and schema

The PayMongo adapter is separate from the mock provider, while both use the existing provider-neutral `payments` ledger. PayMongo identifiers and provider state live in metadata tables; confirmations use the shared `payment_confirmations` model. Accounting manual payments remain supported, but the legacy Accounting verification function now refuses to record a second manual payment while the same assessment has an unresolved PayMongo attempt. The mock provider refuses to compete with an unresolved PayMongo transaction.

Checkout amounts are recalculated server-side as the exact remaining balance in PHP cents. The request is GCash-only, contains no student PII, disables provider email receipts, and sets `pass_on_fees=false`; the amount verified against the student assessment is the provider's gross amount, not its net settlement after provider fees. This fee treatment is a staging choice, not an institutional fee-policy approval.

Migration `037_paymongo_test_checkout.sql` adds `paymongo_checkout_sessions` and `paymongo_webhook_events`, both linked to the shared payment ledger, and records schema marker 37. The session metadata includes an exact JSON request snapshot for safe same-key retries. Migration 037 was applied/re-run only in `evsu_phase4_test_8ed85dfe8e`; repeat execution retained one schema marker and the request snapshot column. The schema dump was updated. Migration 036 remains test-only and neither migration was applied to the active database.

Staging files changed:

- `app/paymongo_payments.php` — provider guard, Checkout API transport, stable request/idempotency storage, owner-scoped checkout and confirmation, raw-body signature verification, webhook event idempotency, amount/currency/reference/GCash validation, reconciliation, and test-host allowlist.
- `app/mock_payments.php` — prevents a competing mock attempt while a PayMongo attempt is unresolved.
- `app/group_accounting.php` — blocks manual Accounting verification during unresolved provider reconciliation; otherwise the existing manual flow is unchanged.
- `student/student_payment.php`, `assets/css/student_payment.css` — existing payment page gains a test-gated GCash action and owned attempt/confirmation links without redesigning the page.
- `student/paymongo_payment_start.php`, `student/paymongo_checkout.php`, `student/paymongo_payment_return.php`, `student/paymongo_webhook.php`, `student/paymongo_payment_confirmation.php` — guarded staging routes.
- `assets/database/migrations/037_paymongo_test_checkout.sql`, `assets/database/schema/current_schema.sql` — test schema metadata.
- `tests/phase41_paymongo_contract_acceptance.php` and Phase 4 isolated test scripts — contract, isolation, and regression checks. The Phase 4 provisioner also no longer embeds the staging directory as an absolute path.

No PayMongo secret, webhook secret, or static API credential was added to source, patch, or report. The stage's `.env` has no PayMongo configuration. Generated test-only values used in contract tests were ephemeral process values.

## Executed acceptance evidence

| Test | Result | Evidence |
|---|---:|---|
| PayMongo contract and isolation suite | **54 PASS** | `/home/kean/.local/share/evsu/phase3_staging/phase4-private-storage-20261205/phase41_contract_acceptance.log`; SHA-256 `46e5a34ea1458d72c69abade12c322462e155ddfa94a31a1c4ae2b894d92ba0e` |
| Existing Accounting/Cashier/manual approval/PAOS workflow | **63 PASS** | `/home/kean/.local/share/evsu/phase3_staging/phase4-private-storage-20261205/phase41_paos_regression.log`; SHA-256 `87b3429e6123b755a46667ab1ac5b083902d362e8f3f5701c834c3d7a13c919a` |
| Authenticated Student Payment page in isolated browser | **PASS** | Login succeeded; GCash test action rendered with the feature enabled using synthetic process-only values; no checkout was started; zero browser console errors. Screenshot: `/home/kean/.local/share/evsu/phase3_staging/phase4-private-storage-20261205/phase41-payment-page.png`; SHA-256 `7c80e504b893994120e9071ceaf9b0c5ef393ac4c180ae9b1c381d26752027fd` |
| PHP syntax checks | **19 PASS** | Adapter, Accounting, Student routes/UI, and test harness files. |
| Migration 037 repeatability | **PASS** | Re-run in the disposable DB retained marker 37 once and the request-payload column. |
| Sanitized patch compatibility | **PASS** | `patch --dry-run -p1` succeeded against a scratch copy of the current active source baseline; no patch was applied to that baseline. |

The 54 contract assertions exercised: exact centavo/PHP checkout request; GCash-only contract; no receipt email or PII; v2 path and idempotency header; test-key/live-key gate; active-database denial; signature validity/tampering/stale timestamp/live-mode rejection; host restrictions; student ownership; redirect non-authority; mock-provider mutual exclusion; wrong amount, currency, method, and reference; duplicate/concurrent webhook delivery; provider-neutral confirmation; no official receipt; Cashier read visibility; definitive failure and provider-confirmed expiry; safe retry; ambiguous-response locking; identical same-key retry; and Accounting/manual-payment race protection.

The 63-check workflow regression exercised Accounting computation/forwarding and Cashier publication, the eight-member allocation and exact existing formula snapshot, manual and synthetic payment recording, Cashier read access, and all five manual approvals through PAOS V1–V6. It verified final PDF SHA-256 integrity, signatories, immutable historical assessment and PAOS snapshots, and that payment verification alone does not approve a petition. No official receipt was created for a simulated payment.

One rerun of the older `phase4_targeted_final_acceptance.php` was **BLOCKED by its consumed shared synthetic fixture**: its test assessment rows already had pending mock attempts from prior isolated runs. It passed its first two setup checks and then could not start a duplicate attempt. The focused Phase 4.1 suite and the full Accounting/Cashier/PAOS regression above passed. This harness-fixture limitation is not reported as an application pass or an application defect.

### Results classification

- **PASS:** 118 fresh behavior/browser assertions (54 + 63 + 1); 19 syntax checks; migration repeatability; patch dry-run.
- **FAIL:** 0 unresolved implementation assertions.
- **BLOCKED:** Actual PayMongo API/GCash test checkout and external HTTPS webhook delivery; the merchant test credentials/account and a dedicated HTTPS webhook host are unavailable. The older shared-fixture Phase 4 targeted rerun is separately blocked as described above.
- **NOT TESTED:** A real PayMongo test-mode create/retrieve response, provider-generated signature delivery, GCash authorization outcome, and end-to-end provider reconciliation over the network.
- **NOT IMPLEMENTED:** Live mode, automated expiry, refunds, Group Payment Certification, or production payment-provider activation.

## Credential and webhook setup required for actual provider testing

Use a PayMongo **test-mode** secret key and test webhook signing secret only. Store them in a local secret manager or owner-readable (`0600`) configuration outside the webroot. Do not put them in Git, screenshots, tickets, or chat. For private staging only, the setting names are:

```text
APP_ENV=test
DB_DATABASE=evsu_phase4_test_<10 lowercase hex characters>
EVSU_PAYMONGO_TEST_ENABLED=1
PAYMONGO_SECRET_KEY=sk_test_<value from PayMongo test mode>
PAYMONGO_WEBHOOK_SECRET=<test webhook signing secret>
PAYMONGO_TEST_WEBHOOK_HOST=<dedicated HTTPS webhook hostname, if configured>
```

Keep `APP_URL` pointed to loopback staging. If PayMongo must deliver webhooks, provision a dedicated HTTPS endpoint that routes **only** `/student/paymongo_webhook.php` to the isolated test server and does not expose the active project, database, or private files. Do not create a public tunnel without separate authorization. Configure the PayMongo test webhook to subscribe to `checkout_session.payment.paid`; then run checkout and webhook tests using PayMongo's test page. GCash must be enabled for the merchant test account. Never enter real GCash credentials, PINs, or OTPs.

## Patch, isolation, and limitations

Sanitized patch: `/home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/artifacts/PAYMENT_PHASE_4_1_PAYMONGO_GCASH_TEST_INTEGRATION.patch`  
SHA-256: `80173b8fbb00fe50ff5ac6fbca064feaaad0703905cac60d82bdc276d634a298`  
Compatibility: dry-run passed against a scratch copy of the current active source; patch headers are repository-relative and the credential-pattern scan found no literal API/webhook credentials. The patch was not applied.

No external PayMongo request or public webhook was made. Consequently the adapter is not provider-certified and is not ready for production deployment. Before any later deployment, independently verify PayMongo account/channel availability, test credentials, webhook endpoint/TLS/routing, institutional fee treatment, session expiry/reconciliation operations, and production migration and rollback procedures. The six-versus-eighteen duration-factor policy, financial formulas, approval hierarchy, PAOS lifecycle/design/watermarks, and prerequisite behavior were not changed.

## Active-system safety

All writes in this phase were made to the disposable Phase 4 database and private staging storage. The tests explicitly rejected the active database identity before connecting to it. No migration 036/037 was applied to the active database, and no active application source was edited. The only active-project deliverable from this task is this report; the private staging patch remains outside the repository. No real payment, email, or public webhook was sent.

**Phase 4.1 disposition:** local implementation and isolated acceptance are complete, but external PayMongo/GCash integration acceptance is **PARTIAL/BLOCKED**, not complete. Do not deploy or start Phase 5 until the manual test-account/webhook setup and actual provider tests pass under separate authorization.
