# Student Payment Assessment — HitPay Sandbox Integration

**Project:** SMART-PETITION-BACKUP  
**Prepared:** 2026-12-07 (Asia/Manila)  
**Status:** Local sandbox integration implemented with credentials-off defaults. Isolated contract and migration checks passed. Actual HitPay checkout/webhook and authenticated browser acceptance remain unverified because sandbox credentials, a registered public HTTPS endpoint, a running local app, and a shareable authenticated synthetic account were unavailable. Nothing was deployed and no active financial records were changed.

## Scope and existing payment architecture

Reviewed the [Phase 9.2 candidate report](./PAYMENT_PHASE_9_2_CLEAN_DEPLOYMENT_CANDIDATE_REPORT.md), [Phase 4.1 provider report](./PAYMENT_PHASE_4_1_PAYMONGO_GCASH_TEST_INTEGRATION_REPORT.md), Phase 3 Cashier/Accounting implementation reports, the current Student Payment Assessment page, payment tables and workflow handlers.

The accepted Phase 9.2 candidate deliberately uses provider-neutral payment confirmations and has no online Pay Now route. Phase 4.1's PayMongo adapter is isolated in private staging and is not part of this source tree. This implementation adds a separate HitPay sandbox path and does not overwrite PayMongo references, historical payments, Cashier policy, GPC, approval logic, assessment computation, or PAOS. It is not merged into or represented as part of the private Phase 9.2 candidate.

The existing `payments` table is the authoritative ledger consumed by balances and financial certification. Sandbox attempts therefore use a separate table and never insert into `payments`. A sandbox success can produce only a prominently labeled test receipt and cannot be counted toward real balances, Cashier certification, GPC, or Accounting approval.

## Implementation

- The existing Payment Assessment page retains its design and table columns; “Documents” is now “Actions.” It displays Pay Now/Retry, Check Payment Status, View Receipt/View Test Receipt, and View Slip as appropriate. Cancelled assessments show only View Slip. A sandbox indicator and confirmation modal show the petition reference, subject, assessed share, current balance, HitPay-hosted checkout, and test-mode warning. Buttons show a loading state and disable on submission.
- [app/hitpay.php](../app/hitpay.php) provides environment gating, the HitPay API client, strict sandbox checkout URL validation, payment-attempt reservation, status reconciliation, raw-body HMAC verification, sanitized audit hashes, stale-assessment detection, and idempotent transition handling. Amounts and ownership are read server-side; a redirect query never marks payment paid.
- [hitpay_payment_action.php](../student/hitpay_payment_action.php), [hitpay_return.php](../student/hitpay_return.php), and [hitpay_webhook.php](../student/hitpay_webhook.php) provide authenticated CSRF-protected student start/status actions, a non-authoritative return route, and a separate provider-authenticated callback. A callback is accepted only with `Hitpay-Signature` HMAC-SHA256 over the exact raw request body, then the server fetches the payment request from HitPay before reconciling it.
- [payment_receipt.php](../student/payment_receipt.php) renders a sandbox test receipt marked **“SANDBOX — TEST PAYMENT — NOT AN OFFICIAL RECEIPT”** and provides print-to-PDF. Existing verified manual payments can view a system verification record, which explicitly does not replace the Cashier's official receipt.
- [041_hitpay_online_payment_attempts.sql](../assets/database/migrations/041_hitpay_online_payment_attempts.sql) creates the isolated attempt/audit tables with ownership, assessment/group FKs, provider ID uniqueness, assessment revision, currency, status, and test receipt fields. It is additive and re-runnable. The migration is **not applied**. Schema readiness checks keep the current application functional before migration 041 is installed.
- Placeholder environment settings are in [.env.example](../.env.example). `.env` remains ignored by Git, and the existing [Apache access rules](../.htaccess) deny dotfiles. Runtime defaults are disabled, sandbox-only, PHP currency, card method, and live-payments disabled. API key and webhook salt never enter browser code or logs.
- [MIGRATION_HISTORY.md](../assets/database/documentation/MIGRATION_HISTORY.md) and [current_schema.sql](../assets/database/schema/current_schema.sql) record migration 041 as a pending additive schema change for this 039/040 source lineage.

## HitPay API and configuration

The implementation follows the current [HitPay OpenAPI specification](https://docs.hitpayapp.com/openapi.json) and [online payments guide](https://docs.hitpayapp.com/apis/guide/online-payments): `POST /v1/payment-requests`, `GET /v1/payment-requests/{request_id}`, the `X-BUSINESS-API-KEY` and `X-Requested-With` headers, form-encoded request parameters, hosted `url`, and `reference_number`. The sandbox API base is fixed to `https://api.sandbox.hit-pay.com`; no setting can pair a production endpoint with the sandbox key. Checkout redirects are allowed only to the official `securecheckout.sandbox.hit-pay.com` HTTPS host. The guide documents dashboard webhook configuration, `Hitpay-Signature` HMAC-SHA256 over the raw JSON body, and the `completed` / `payment_request` webhook headers. The integration does not send the deprecated per-request webhook property; configure the event endpoint in HitPay Developers → Webhook Endpoints. The current [HitPay Philippines payment API page](https://hitpayapp.com/ph/paymentapis) documents that GCash/QR Ph are unavailable in sandbox. Sandbox requests are restricted to the configured card method and do not advertise GCash.

Set the following only in a protected local secret store or ignored configuration outside public access. Keep all values empty/disabled until an EVSU sandbox merchant account is authorized and provisioned:

```dotenv
PAYMENT_PROVIDER=hitpay
HITPAY_ENABLED=false
HITPAY_MODE=sandbox
HITPAY_API_KEY=
HITPAY_WEBHOOK_SALT=
HITPAY_REDIRECT_URL=https://<approved-host>/student/hitpay_return.php
HITPAY_WEBHOOK_URL=https://<approved-host>/student/hitpay_webhook.php
HITPAY_CURRENCY=PHP
HITPAY_SANDBOX_METHODS=card
HITPAY_LIVE_PAYMENTS_ENABLED=false
```

The sandbox callback URL must be publicly reachable over HTTPS and registered as a dashboard event webhook, with the endpoint-specific salt stored privately. The URL is not registered by this application. PHP is never silently converted to another currency; if the account cannot accept PHP, the feature stays unavailable until a separately authorized isolated test-currency design is approved. Missing configuration yields a visible unavailable message rather than simulated success.

## Data safety and workflow behavior

The attempt row stores only the internal reference, owner/student, petition/group/assessment IDs and revision, assessed amount/currency, provider IDs, checkout URL, status, and receipt control. Audit rows contain event type, outcome, and SHA-256 of the raw callback payload, not its PII-bearing body. Checkout network timeouts retain an unresolved attempt so a second click cannot create another checkout blindly. Definitive provider rejection is retryable; unresolved attempts require status reconciliation or Cashier assistance.

Reconciliation re-reads the request from HitPay and checks provider request ID, amount, currency, payment transaction ID, assessment status/revision, current verified balance, and ownership. Repeated webhooks are idempotent; once paid, later stale events cannot downgrade it. If the original assessment changed or no longer has the exact outstanding amount, the provider transaction remains recorded as `reconciliation_required`, with no assessment credit. A successful sandbox transaction stays outside the official ledger and is blocked from generating a second successful sandbox attempt for the same assessment revision.

The existing Cashier financial feature flag, manual receipt workflow, and GPC remain unchanged. Cashier dashboards will not count sandbox rows because they query the official payment ledger only. No automatic petition approval or PAOS stage follows from an online payment.

## Verification performed

| Check | Result |
|---|---:|
| HitPay service contract suite (`tests/test_hitpay_sandbox_contract.php`) | 19 PASS |
| Migration 041 applied twice in a newly created disposable MariaDB schema | PASS; marker 41 appeared once, tables remained usable |
| Synthetic attempt/audit insert and expected FK inventory in disposable schema | PASS; 1 attempt, 1 audit row, 5 expected foreign keys |
| PHP syntax for service, student page/actions, return/webhook, receipt, assessment query/data, and test | PASS |
| JavaScript syntax (`node --check assets/js/student_hitpay.js`) | PASS |
| Active application/database or financial record writes | None |
| External HitPay API, test checkout, actual event webhook, provider receipt, or real transaction | Not run; credentials and HTTPS endpoint were unavailable |
| Authenticated desktop/mobile browser acceptance | Not run; the supplied `127.0.0.1:8118` server was not listening and browser page open/read failed |
| Existing complete Accounting/Cashier/GPC/PAOS workflow regression | Not rerun; this change does not write the payment ledger and its sandbox table is excluded from certification |

The test-suite mocks are synthetic contract checks, not an external provider acceptance claim. The migration smoke test created and dropped only a randomly named disposable database; it did not connect to or change `evsu_petition_system`.

## Modified files

- `.env.example`
- `app/hitpay.php` (new)
- `app/petitions.php`
- `app/student_data.php`
- `student/student_payment.php`
- `student/hitpay_payment_action.php` (new)
- `student/hitpay_return.php` (new)
- `student/hitpay_webhook.php` (new)
- `student/payment_receipt.php` (new)
- `assets/css/student_payment.css`
- `assets/js/student_hitpay.js` (new)
- `assets/database/migrations/041_hitpay_online_payment_attempts.sql` (new)
- `assets/database/schema/current_schema.sql`
- `assets/database/documentation/MIGRATION_HISTORY.md`
- `tests/test_hitpay_sandbox_contract.php` (new)
- This report

## Remaining blockers and production checklist

Sandbox end-to-end acceptance remains blocked until EVSU supplies an authorized HitPay sandbox business/API key, supported PHP test-card configuration, endpoint-specific webhook salt, an approved reachable HTTPS callback, and synthetic test accounts/database. Then verify actual create/retrieve responses and event payloads, successful/failed/cancelled/expired checkout, provider timeout, delayed/duplicate/out-of-order events, ownership denial, balance/version changes during checkout, receipt rendering, Cashier exclusion, and responsive authenticated rendering.

The implemented server path is sandbox-only. Live payments, production keys/endpoints, official online receipt issuance, and live Cashier reconciliation are deliberately not enabled or claimed. Production activation additionally requires a verified merchant and settlement account, university financial authorization and fee policy, production key/salt in a protected secret store, a registered production HTTPS webhook, approved methods (including separately activated GCash if authorized), accounting/cashier acceptance, and an explicit new release authorization. `HITPAY_LIVE_PAYMENTS_ENABLED` must remain false.

## Rollback

Disable `HITPAY_ENABLED` and leave `HITPAY_LIVE_PAYMENTS_ENABLED=false` to stop new checkout. Revert only the files listed above using the team's reviewed source backup/patch; preserve unrelated work. No schema migration was applied in this task. If migration 041 is later applied, take a backup first. Do not drop attempt or audit tables automatically during rollback; export and reconcile in-flight provider transactions, retain sanitized audit evidence, and remove schema only through a separately authorized, backed-up migration after verifying no references. Never roll back by truncating the official payment ledger or by restoring over financial records.
