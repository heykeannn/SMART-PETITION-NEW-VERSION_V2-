# Smart Petition EVSU — PayMongo Phase 1 Adapter Integration Report

**Date:** 2026-12-09 (Asia/Manila)  
**Result:** **Phase 1 adapter foundation integrated; payment workflow activation deferred**  
**Provider mode:** Test only, disabled by default  
**Database boundary:** No database connection, query, migration, or data change was made.  
**Provider boundary:** No PayMongo request, credential use, checkout, or real payment was made.

## 1. Summary

The reusable provider layer from the private Phase 4.1 staging implementation is now available to the active native PHP application in `app/paymongo.php`. It provides disabled-by-default, test-only configuration; pinned PayMongo Hosted Checkout transport; a GCash-only PHP-centavo request; trusted checkout URL checks; issued-assessment ownership and outstanding-balance validation; raw-body webhook signature verification; and strict webhook fact validation.

The active project's provider-neutral `payments` ledger and current financial rules remain the authority. The new adapter does not write that ledger. A later isolated implementation must supply a transaction-safe repository that claims each webhook event once, rechecks the owned issued assessment and exact remaining balance, and atomically writes the verified provider payment and confirmation into the shared ledger. This keeps the adapter from depending on database tables that the latest readiness and cleanup reports say are absent from the institutional schema.

Phase 1 does **not** add student checkout or webhook routes, change the student payment page, or activate PayMongo. Maya's existing sandbox integration remains unchanged and disabled in the example configuration. This is an adapter integration milestone, not provider acceptance or payment-workflow completion.

## 2. Documentation reviewed

The requested latest relevant reports were read before implementation:

- [Payment System Comprehensive Audit](./PAYMENT_SYSTEM_COMPREHENSIVE_AUDIT_REPORT.md) — active native PHP payment architecture, missing active PayMongo adapter, prior staging evidence and current gaps.
- [PayMongo Phase 4.1 GCash Test Integration](./PAYMENT_PHASE_4_1_PAYMONGO_GCASH_TEST_INTEGRATION_REPORT.md) — staged adapter behavior, test coverage and limits of earlier acceptance.
- [Payment Sandbox Final Workflow Acceptance](./PAYMENT_SANDBOX_FINAL_WORKFLOW_ACCEPTANCE_REPORT.md) — current Maya workflow and the limit of its isolated synthetic acceptance.
- [PayMongo Phase 0 Database Environment Readiness Audit](./PAYMONGO_PHASE_0_DATABASE_ENVIRONMENT_READINESS_AUDIT.md) — live schema absences, migration lineage, and isolated database requirements.
- [PayMongo Database Cleanup Phase 0.6 Blocker Resolution](./PAYMONGO_DATABASE_CLEANUP_PHASE_0_6_BLOCKER_RESOLUTION.md) and [Controlled Database Clean Reset Preparation](./CONTROLLED_DATABASE_CLEAN_RESET_PREPARATION_REPORT.md) — no authorization for backup or data handling, current blockers, and no authority to alter the institutional database.

The Phase 0.6 report's private manifests and the active `.env` were not opened for this implementation. No values from local environment configuration were printed or copied.

## 3. Source inspection and claim checks

| Source | Inspection finding |
|---|---|
| Active `app/config.php` | The native app loads process environment before `.env`; no PayMongo configuration helper existed. |
| Active `app/group_accounting.php`, `app/petitions.php`, `app/group_payments.php` | Financial amounts use integer cents; issued assessments are student-scoped; verified paid ledger rows are what downstream balances consume. Existing query helpers also reference optional provider metadata tables. |
| Active `app/maya.php`, `student/maya_payment_action.php`, `student/maya_return.php`, `student/student_payment.php` | Maya uses a separate guarded sandbox path. The student page is Maya-oriented and the example switch is false. These files were not changed. |
| Active `app/hitpay.php`, student HitPay routes and `tests/test_hitpay_sandbox_contract.php` | HitPay is a separate sandbox implementation and was not reused as PayMongo behavior. |
| Staged `app/paymongo_payments.php` | Inspected the test guard, HTTP transport, checkout payload, assessment/ledger flow, status reconciliation, signature verification, webhook validation and confirmation query. The staged adapter directly queries session/event/confirmation objects. |
| Staged `student/paymongo_payment_start.php`, `paymongo_checkout.php`, `paymongo_payment_return.php`, `paymongo_webhook.php` | The start route is authenticated and CSRF-protected; checkout is owner-scoped; return calls server-side reconciliation; webhook uses the signature verifier. They depend on the staged DB adapter and are not drop-in routes for this schema. |
| Staged migration `037_paymongo_test_checkout.sql` | It defines PayMongo session and webhook-event metadata, and depends on the shared ledger and `payment_confirmations`. This SQL was read only and was not applied. |

The Phase 0 audit and Phase 0.6 cleanup report state that the institutional schema lacks `paymongo_checkout_sessions`, `paymongo_webhook_events`, and `payment_confirmations`. The isolated demo contains historical test attempts and is not a clean acceptance target. Therefore, the staged DB workflow and routes were not copied into the active app.

## 4. Files created or modified

| File | Change |
|---|---|
| [`app/paymongo.php`](../app/paymongo.php) | Added database-independent PayMongo test adapter primitives. |
| [`.env.example`](../.env.example) | Added empty PayMongo test settings, disabled by default. Existing Maya settings remain disabled. |
| [`tests/test_paymongo_adapter.php`](../tests/test_paymongo_adapter.php) | Added 31 synthetic configuration, mocked HTTP, amount, ownership, return, signature and webhook checks. |
| [`docs/PAYMONGO_PHASE_1_ADAPTER_INTEGRATION_REPORT.md`](./PAYMONGO_PHASE_1_ADAPTER_INTEGRATION_REPORT.md) | This report. |

No other application, student UI, Maya, HitPay, accounting, cashier, schema, migration, or database file was changed for this phase. The working tree already contained unrelated user changes; they were left as found.

## 5. Reused staging components and implementation

The active adapter reuses and reviews these Phase 4.1 patterns:

- PayMongo HTTPS API host pinning, cURL TLS verification, redirects disabled, Basic secret-key auth, constrained v2 checkout paths, and an injectable mock transport.
- PHP centavo checkout amount, PHP currency, GCash-only Hosted Checkout, stable idempotency-key header, no provider email receipt, and an allowlisted `checkout.paymongo.com` response URL.
- Assessment validation for the authenticated student, `issued` status, PHP currency, and a positive outstanding amount computed from verified payment totals.
- Timestamped HMAC validation over the exact raw webhook body with constant-time comparison and a five-minute age limit.
- Webhook validation of event type/id, test mode, checkout session/reference, payment intent, exact gross and intent amounts, PHP currency, GCash method, and provider payment ID.
- Event ID and payload hash returned as verified facts for an atomic idempotency repository.

`paymongo_browser_return_outcome()` deliberately returns `pending` for a matching browser return even when the supplied provider status says `paid`. A return URL cannot change ledger state. A future route may display status after a trusted server-side retrieval, but only a verified signed webhook processed by an idempotent transaction repository may credit a payment.

The new adapter does not select or change assessment formulas, provider-neutral payment states, Accounting manual-payment handling, Cashier certification, PAOS rules, or the Maya fallback. It contains no database code and cannot independently insert a paid row.

## 6. Configuration and security controls

The example file contains these empty settings:

```text
PAYMONGO_ENABLED=false
PAYMONGO_MODE=test
PAYMONGO_SECRET_KEY=
PAYMONGO_WEBHOOK_SECRET=
PAYMONGO_CURRENCY=PHP
PAYMONGO_LIVE_PAYMENTS_ENABLED=false
```

The runtime only enables the adapter when the explicit switch is true, `APP_ENV=test`, the mode is `test`, the API key begins `sk_test_`, a webhook secret is configured, and the live-payment switch is false. The API base is fixed to PayMongo HTTPS. No public key is consumed by this server-side Hosted Checkout contract, so none was added. No API/webhook secret value was added to source, examples, tests or this report.

Tests used only synthetic credentials and injected HTTP responses. No active route exposes a test transport or accepts a browser request as provider proof. Actual isolated-runtime activation still requires the later exact disposable database identity guard, private test-secret injection, HTTPS webhook host/routing checks, and verified grants.

## 7. Tests and results

Executed locally without a database connection or provider call:

| Check | Result |
|---|---|
| `php -l app/paymongo.php` | **PASS** |
| `php -l tests/test_paymongo_adapter.php` | **PASS** |
| `php tests/test_paymongo_adapter.php` | **PASS — 32 assertions** |

The synthetic suite covers disabled/default config, live-mode/key rejection, exact cents and precision, GCash/PHP payload, HTTPS return URLs, student ownership and issued assessment checks, mocked transport and idempotency header, trusted checkout URL, browser-return non-authority, HMAC validity/tampering/stale timestamps, test-mode event validation, duplicate result from the injected idempotency callback, wrong amount, and wrong payment channel.

**Not verified:** actual PayMongo API response compatibility, merchant GCash availability, test credential validity, provider-generated webhook delivery/signature, TLS endpoint acceptance, and end-to-end student/Cashier/Accounting workflow. No live or sandbox provider request was made.

## 8. Remaining database and workflow dependencies

Before persistence or UI routes are implemented, a separately authorized fresh isolated PayMongo environment must have a reviewed current-source schema and least-privilege credentials. Migration requirements should be designed for that environment, not inferred from the institutional database and not applied in Phase 1. At minimum, review:

1. A PayMongo checkout-attempt table linked by FK to the shared `payments` ledger, with unique local reference, checkout session ID, payment intent ID, provider payment ID, stored request fingerprint/payload, state, live-mode flag and timestamps.
2. A webhook-event table with unique provider event ID, payload SHA-256, processing/rejection state, timestamps and a restricted FK to the payment where known.
3. The confirmation/read model required by current student/Cashier queries, reconciled with the provider-neutral ledger and avoiding a required test-only mock-session table.
4. Database uniqueness and transaction rules for idempotency key, provider transaction ID, duplicate/concurrent webhook delivery, unresolved checkout attempts, and the race with Accounting's manual OR entry.
5. A repository transaction that locks and revalidates student ownership, issued assessment revision, current PHP outstanding balance, attempt/reference/session identity, exact provider amount, and event id before the single ledger credit.
6. The migration sequence and markers for the fresh isolated project schema. The Phase 0 report proposes reviewing an additive migration in the next available project slot; no marker or migration is created here.

The student payment page has not been wired to PayMongo. Authenticated start/status/confirmation routes, CSRF handling, browser return behavior, webhook route, provider-attempt display, student history, Cashier visibility, isolated database/browser tests, and UI review remain follow-up work. Do not reuse the contaminated demo database or expose PayMongo controls until those dependencies pass in a clean isolated environment.

## 9. Next implementation phase

**Phase 2 should prepare the fresh isolated schema and transactional repository**: reconcile current-source migrations, author and review additive attempt/event/confirmation structures, provision a dedicated database and restricted account, and prove the exact DB identity before any integration test. Then add authenticated student routes and signed webhook processing against that repository, preserving the existing payment ledger and manual Accounting rules. Use mocks first, then separately authorized synthetic acceptance in the new isolated environment. Provider acceptance remains a later, separately authorized test-mode step.

**Phase 1 stops here. PayMongo remains disabled, Maya remains a disabled fallback, and no institutional database or payment was changed.**
