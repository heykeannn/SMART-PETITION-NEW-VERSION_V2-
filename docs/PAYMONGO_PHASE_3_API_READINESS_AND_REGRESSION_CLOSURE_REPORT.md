# Smart Petition EVSU — PayMongo Phase 3 and 3.1 Completion Report

**Date:** 2026-12-09 (Asia/Manila)  
**Scope:** Official test API readiness and isolated regression closure  
**Result:** Mocked regression acceptance passed  
**Official PayMongo provider acceptance:** Not performed

## Outcome

Phase 3 reviewed the active adapter against PayMongo's current developer documentation and corrected its checkout-session retrieval path. Phase 3.1 verified the isolated MariaDB target and reran the adapter and database-backed suites using synthetic fixtures and mocked provider responses. Actual provider requests and live payments remained disabled. PayMongo was not contacted.

## Official API contract review

- Hosted Checkout creation uses the recommended `POST /v2/checkout_sessions` endpoint, server-side Basic authentication with a test secret key, integer PHP centavos, uppercase `PHP`, GCash as the allowed payment method, and the returned hosted checkout URL. The adapter sets `pass_on_fees` to false so the assessment amount remains the amount validated against the payment.
- The official API reference documents retrieval as `GET /v1/checkout_sessions/{id}`. The adapter previously attempted v2 retrieval; Phase 3 changed reconciliation to the documented v1 endpoint and added mocked regression coverage. Checkout retrieval is informational: browser returns and retrieved session status do not independently credit the ledger.
- The adapter sends a stable idempotency key on checkout creation. PayMongo documents `Idempotency-Key` support for write requests, with keys up to 255 characters.
- The handled payment event is `checkout_session.payment.paid`. The integration checks the event and payment mode, session/reference ownership, exactly one paid payment, exact integer amount, `PHP` currency, GCash method, and successful Payment Intent status before transactional ledger credit.

Official references: [Hosted Checkout](https://docs.paymongo.com/docs/payment-channels-hosted-checkout), [Get checkout session](https://docs.paymongo.com/reference/get_checkout_sessions), [Checkout Session resource](https://docs.paymongo.com/reference/checkout-session-resource), [Idempotent requests](https://docs.paymongo.com/reference/idempotent-requests).

## Webhook and test-mode controls

The endpoint accepts POST requests only, reads the raw body with a 1 MiB limit, and verifies `Paymongo-Signature` using the timestamp and raw payload with the test signature field (`te`). Timestamp freshness is enforced within five minutes, and signature comparison is constant-time. Processing rejects live-mode events and validates the signed event against the stored pending assessment and exact amount/currency. Event identifiers and payload hashes provide duplicate and conflicting-event detection; ledger credit and confirmation occur transactionally. A browser redirect cannot mark a payment paid.

PayMongo documents test-mode e-wallet authorization through its test page; no real GCash account is needed. [Webhook signature guidance](https://docs.paymongo.com/docs/developer-tools-webhook-setup-management), [test-mode payment acceptance](https://docs.paymongo.com/docs/payment-acceptance-testing).

## Private configuration readiness

- Private files are outside the web root under `/home/kean/.config/evsu/paymongo-phase3/`; directory mode is `0700` and files are mode `0600`.
- `database.env` holds the isolated test database connection configuration. Provider settings are represented by `provider-test.env.example`, whose API and webhook secret fields are blank. `connectivity-procedure.txt` contains the controlled test-only operator procedure.
- The repository example keeps `PAYMONGO_TEST_API_REQUESTS_ENABLED=false`; live payments are disabled. The synthetic test environment was verified against the exact isolated database with both provider request and live-payment switches false.
- No actual PayMongo credentials were used, copied, or requested. The persistent configuration checks establish storage readiness only; they do not establish merchant-account readiness or successful provider connectivity.

## Phase 3.1 database and regression results

**Target:** `evsu_paymongo_test_652dc5203f`  
**Schema marker:** 46  
**Runtime account:** target-scoped `SELECT`, `INSERT`, `UPDATE`, `DELETE`, and `EXECUTE`; global grant `USAGE` only.

An initial socket probe from the restricted execution context could not reach MariaDB. XAMPP's start command required root, and this execution context could not elevate. After the authorized administrator started MariaDB, an authorized local socket check returned `mysqld is alive`; the exact target, marker, runtime grants, and application database guard then passed. All test connections were pinned to the isolated target. Neither protected database was selected or changed.

The first database-suite attempt reached the target and passed its identity, guard, provider-switch, ownership, and balance checks, then stopped because the fixed synthetic webhook assessment was already paid from the earlier acceptance run. The suite therefore required restored fixtures. After confirming that target user/student rows were synthetic, a private one-off DML reset cleared rows from the isolated schema while preserving all schema objects and `schema_versions`; the existing synthetic fixture seeder then populated the target again. The temporary reset helper was removed after use.

**Adapter suite: PASS — 48/48 assertions.** PHP syntax checks also passed for the adapter and both PayMongo test suites.

**Database-backed repository suite: PASS — 33 individual assertion checks.** The suite also emitted its completion marker. The prior Phase 2.1 report stated 34 database assertions; the captured Phase 3.1 rerun produced 33 assertion-pass messages plus the separate completion marker. This report records the count from the actual rerun output.

The successful database run verified:

- v1 checkout retrieval through a mock, with a paid-looking response remaining unable to credit the ledger;
- retrieval of an expired checkout cancelling its pending ledger attempt without a paid credit;
- pending ledger reservation, mocked checkout response, duplicate reuse, exact amount and currency checks, and transactional rollback;
- concurrent delivery of the same signed webhook yielding one paid result and one duplicate, with exactly one ledger credit and confirmation;
- replay and event-conflict handling, plus student-owned confirmation and payment history;
- Cashier ledger/history totals and Accounting manual-receipt race protection, with no manual receipt recorded for the unresolved PayMongo attempt.

Actual provider HTTP remained disabled throughout both suites. All provider responses were injected mocks.

## Synthetic fixture repeatability limitation

The database-backed acceptance suite is stateful and is not directly repeatable against its post-acceptance fixture state. It consumes the webhook assessment by recording a paid ledger entry and cancels the pending expiry fixture. A later run can stop early when it encounters those prior outcomes. Repeating the suite requires restoring only synthetic rows in the exact isolated target and reseeding the existing fixtures while preserving the schema and marker. This Phase 3.1 run used a guarded temporary helper for that purpose; the helper is not part of the application. The suite should not be described as idempotent or automatically repeatable.

## Files changed or created

### Phase 3 source and regression changes

- `app/paymongo.php` — corrected checkout-session retrieval to the official v1 endpoint.
- `tests/test_paymongo_adapter.php` — added mocked retrieval-path regression checks.
- `tests/test_paymongo_repository_isolated.php` — added mocked v1 reconciliation and no-ledger-credit coverage.

### Phase 3 private configuration files

- `/home/kean/.config/evsu/paymongo-phase3/database.env`
- `/home/kean/.config/evsu/paymongo-phase3/provider-test.env.example`
- `/home/kean/.config/evsu/paymongo-phase3/connectivity-procedure.txt`

Phase 3.1 changed no application or test source files. Its temporary fixture reset helper was removed after execution. No Student Portal UI files were changed in Phases 3 or 3.1; the existing portal presentation remains as previously accepted.

## Protected databases and provider acceptance

The institutional database `evsu_petition_system` and historical demonstration database `evsu_phase9_3_demo_a73a36f127` were not selected, migrated, or modified. The isolated target alone was used for synthetic fixture restoration and database acceptance.

Mocked regression acceptance is not official PayMongo provider acceptance. An authorized adult or institutional merchant account operator must separately arrange:

1. Private test-mode API credentials and the matching test webhook secret, stored outside the web root.
2. Approved outbound HTTPS connectivity to `https://api.paymongo.com`, with the provider request switch enabled only for the isolated acceptance window.
3. A dedicated publicly reachable HTTPS webhook route for test-mode delivery; the entire local application must not be exposed.
4. An authorized hosted GCash test checkout and genuine signed test webhook delivery, followed by duplicate-delivery verification and exact amount/currency reconciliation.

Live credentials, live payments, and institutional collections remain out of scope. No official provider request or webhook delivery was performed in this phase.
