# Smart Petition EVSU — Comprehensive Payment System Audit

**Audit date:** 2026-12-08 (Asia/Manila)  
**Scope:** Read-only review of the active native PHP project, its checked-in schema and migrations, the separate Phase 4.1 PayMongo staging implementation, and prior acceptance evidence. No provider request, checkout, webhook, migration, database write, or payment test was made.

## 1. Executive Summary

**Final verdict: BLOCKED for PayMongo integration and GCash acceptance in the active project.** The active source has no PayMongo adapter, student PayMongo routes, or PayMongo configuration. A GCash-only PayMongo test adapter exists in a separate private staging tree and passed local mocked contract checks, but the Phase 4.1 report explicitly says it was not deployed and no PayMongo API transaction or webhook delivery was performed. The active project's payment page currently renders Maya sandbox controls when its isolation guard succeeds; the active `.env` does not set the flags or local service settings needed for that guard. HitPay sandbox code is present but is not wired into the current student page.

The active database could not be connected to during this audit (`PDO` connection error code 2002). All schema statements below are **checked-in SQL design evidence**, not observations of live `evsu_petition_system`. Historical reports identify earlier schema markers and isolated test databases; they do not establish today's active schema. The working tree already contained extensive changes, which were preserved.

| Classification | Principal finding |
|---|---|
| **PASS** | The checked-in `payments` design has provider and idempotency uniqueness, PHP decimal amounts, and a paid/verified balance model. |
| **FAIL** | The active tree lacks the PayMongo implementation and its configuration; the current student page does not render the defined payment-history query. |
| **FAIL** | The checked-in payment-history and Cashier transaction queries join `mock_payment_sessions`, `paymongo_checkout_sessions`, and `payment_confirmations`, but the active tree has no migrations defining those objects and its schema dump does not contain them. This is a source/package consistency defect; live impact is blocked from verification. |
| **BLOCKED** | Live table/index/migration-marker inventory and actual PayMongo credential validity or provider acceptance. |
| **NOT VERIFIED** | Whether the user's keys exist in a separate local secret store; their presence was not established by the inspected configuration locations. |

## 2. Current Payment Architecture

**PASS — source design.** Accounting prepares group assessment totals in `save_group_assessment()`; Cashier publishes unchanged draft snapshots through `publish_group_assessment_cashier()`, creating one issued `fee_assessments` row per eligible petitioner. `student_assessments()` reads only issued (plus explicitly requested cancelled) assessments owned by the signed-in student. `payment_obligations()`, group balances, and student balances count only `payments.status='paid'` with `verified_at IS NOT NULL`. The manual Accounting OR entry is `record_assessment_payment()` and remains a distinct action from Accounting's stage-two approval. [Source: `app/group_accounting.php:212-340`, `app/petitions.php:300-314,548-565`, `app/group_payments.php:14-58`.]

**PASS — source separation.** The ledger is provider-neutral, but provider attempt storage is separate by design: Maya uses private Laravel `maya_sandbox_attempts` storage and subsequently inserts a `maya_sandbox` ledger row only after verified reconciliation; HitPay uses `hitpay_payment_attempts` and does not credit the official ledger; the private PayMongo staging adapter would use `paymongo_checkout_sessions` linked to `payments`. These are different code lines and should not be treated as one deployed provider stack.

## 3. Existing PayMongo Implementation

| Component | Active project | Separate Phase 4.1 private staging |
|---|---|---|
| Adapter, HTTP transport, Basic secret-key authentication | **FAIL — absent** | **PASS — code exists:** `paymongo_test_api_request()` pins `https://api.paymongo.com`, uses cURL with TLS verification, no redirects, and Basic auth. Actual network call **NOT VERIFIED**. |
| Checkout and GCash | **FAIL — absent** | **PASS — code contract:** `paymongo_checkout_request_payload()` uses `POST /v2/checkout_sessions`, PHP amount in centavos, `payment_method_types=['gcash']`, and hosted URL handling. Merchant GCash enablement **NOT VERIFIED**. |
| Reference, attempt persistence, idempotency, retry | **FAIL — absent** | **PASS — local contract evidence:** ledger reservation, local reference, stored request JSON, stable idempotency key, guarded same-key retry, and unknown-result lock. Provider behavior **NOT VERIFIED**. |
| Provider retrieval and status normalization | **FAIL — absent** | **PASS — code exists:** `paymongo_reconcile_checkout()` retrieves a session and recognizes provider-confirmed expiry. Real response shape **NOT VERIFIED**. |
| Exact amount, PHP currency, GCash, owner, duplicate checks | **FAIL — absent** | **PASS — code and mocked tests:** webhook compares session/reference/payment IDs, gross and intent amounts, currency, method, current balance, and paid state. Actual provider payload **NOT VERIFIED**. |
| Raw webhook signature, event handling, replay protection | **FAIL — absent** | **PASS — code and mocked tests:** timestamped HMAC over raw body, event ID uniqueness, and paid-event handling. External delivery **BLOCKED**. |
| Ledger and confirmation | **FAIL — absent** | **PASS — isolated code/test:** verified test event writes `paymongo_test` payment and `payment_confirmations`; no official receipt. Active integration **NOT VERIFIED**. |

The private source is `/home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/app/paymongo_payments.php`, with five `student/paymongo_*.php` routes, migration `037_paymongo_test_checkout.sql`, and `tests/phase41_paymongo_contract_acceptance.php`. None is in this active tree. The 2026-12-05 [Phase 4.1 report](./PAYMENT_PHASE_4_1_PAYMONGO_GCASH_TEST_INTEGRATION_REPORT.md) records 54 mocked/contract assertions, 63 isolated workflow assertions, one authenticated page rendering check, and no external PayMongo request. Its test-only DB guard requires a disposable `evsu_phase4_test_*` schema, so the staging adapter cannot simply be enabled on the institutional database.

## 4. PayMongo Credential Configuration Status

**FAIL — active runtime configuration missing.** The native PHP loader reads this project's `.env` into process environment through `app/config.php:4-21`; it does not load a separate staging file. The active `.env`, `laravel/.env`, active `.env.example`, and Laravel example contain no PayMongo Public API Key, Secret API Key, or webhook secret setting. No PayMongo adapter in active source calls `env()` for these values. Therefore keys held elsewhere locally are currently **INACCESSIBLE to an active native PayMongo adapter** because that adapter is absent. No value or fragment was printed.

**NOT VERIFIED — local possession, key prefixes, and validity.** Thirty `.env*` files in the private EVSU staging and knowledge-base paths were checked by name and presence only. The private presentation `.env` contains `EVSU_PAYMONGO_TEST_ENABLED` set to a disabled value, but no PayMongo key names were found in those inspected files or the process environment. The user's statement that both keys are available locally is preserved as a user claim; this audit does not contradict it or establish their location. Test/live prefixes cannot be classified without a located value, and no external API authentication check was made.

**PASS — staging configuration contract only.** Staging expects `PAYMONGO_SECRET_KEY` with an `sk_test_` prefix, `PAYMONGO_WEBHOOK_SECRET`, `EVSU_PAYMONGO_TEST_ENABLED`, `APP_ENV=test`, and the disposable DB identity. Its API base URL is hard-coded to `https://api.paymongo.com`; optional `PAYMONGO_TEST_WEBHOOK_HOST` controls webhook host checks. It does not use a Public API Key. A future active configuration should explicitly name `PAYMONGO_PUBLIC_KEY` if the UI or any provider flow actually needs it; the server-side Hosted Checkout contract does not currently consume it. Configuration is spread across the private staging adapter and environment file; the active project's Maya/HitPay settings are separate, not duplicate PayMongo settings.

## 5. GCash Readiness

**BLOCKED.** The staging payload requests GCash only, and current PayMongo documentation supports `gcash` in Hosted Checkout v2. Actual method availability depends on the user's merchant account and was not checked. No active GCash button, test checkout, hosted return, signed callback, settlement, or end-to-end confirmation exists here. A Public API Key alone does not establish GCash readiness. The Phase 4.1 `pass_on_fees=false` choice is a staging fee-policy assumption requiring institutional review before any real collection. Current provider references: [Hosted Checkout](https://docs.paymongo.com/docs/payment-channels-hosted-checkout), [payment method enablement](https://docs.paymongo.com/docs/payment-channels-best-practices).

## 6. Student Payment Workflow

**PASS — source checks.** `app/student_data.php:11-25` calls `student_assessments()` for the authenticated student, computes remaining balance with integer centavos, labels partial and full payment, and adds only positive balances to the total. `app/petitions.php:300-314` restricts rows by `p.student_id` and `a.status='issued'` (or cancelled for the page's explicit display mode); unpublished assessments are represented as pending petition rows, not payable fee rows. `student/student_payment.php:108-117` offers Pay Now/remaining-balance/retry only for unpaid states when Maya is enabled and does not offer another payment action for paid rows. `app/maya.php:117-157` rechecks ownership, issued status, PHP currency, balance, and prior sandbox payment before checkout; `maya_reconcile_assessment()` and `maya_record_verified_payment()` verify the provider result and exact remaining balance before ledger credit. `student/maya_return.php` maps paid, failed, cancelled, expired, and unverified outcomes; the browser redirect does not itself credit payment.

**FAIL — current presentation gap.** `student/student_payment.php` displays assessment-level paid/partial status and a receipt link, but does not call `student_payment_history()` or render a transaction-history list. The query exists only in `app/group_payments.php:78-92`. The current receipt route supports owned verified ledger payments and HitPay sandbox attempts (`student/payment_receipt.php`); it does not supply a PayMongo-specific student history view. Whether a separate authenticated page in another deployment does so is **NOT VERIFIED**.

**BLOCKED — active runtime.** The root `.env` points to the institutional database, and the required `MAYA_ENABLED`, `MAYA_MODE`, `MAYA_SERVICE_URL`, and shared-secret flags are absent. `maya_is_sandbox_enabled()` also requires a disposable `evsu_phase9_3_demo_*` database, so Pay Now is disabled in this active runtime by source design. The observed student assessment visibility regression in [the prior audit](./STUDENT_PAYMENT_ASSESSMENT_VISIBILITY_REGRESSION_AUDIT.md) needs an authenticated, isolated fixture to resolve; this audit did not run it.

## 7. Payment Ledger and Database Assessment

**PASS — checked-in schema design.** `assets/database/schema/current_schema.sql:449-470,630-649` defines `fee_assessments.amount` and `payments.amount` as `DECIMAL(12,2)` with PHP currency checks. `payments` has `status` values pending/processing/paid/failed/cancelled/refunded, `paid_at`, `verified_at`, `provider`, `provider_transaction_id`, and unique keys on `idempotency_key` and `(provider,provider_transaction_id)`, plus an assessment FK. `fee_assessments` has unique `(petition_id,revision_no)` and a generated unique current-issued petition key. The application converts decimal strings to integer centavos for comparisons.

**FAIL — packaged PayMongo schema absent.** This tree has no `paymongo_checkout_sessions` or `paymongo_webhook_events` definitions in its schema dump or migrations. It also lacks the `mock_payment_sessions` and `payment_confirmations` definitions required by `app/group_payments.php:78-88,124-137` and `cashier/payment_confirmation.php`. The separate Phase 4.1 migration 037 defines PayMongo session/event tables, unique local reference, session, intent, payment and event IDs, and FKs to `payments`; it was reported applied only to disposable staging. `assets/database/migrations/041_hitpay_online_payment_attempts.sql` separately defines HitPay attempts/audit events and unique provider IDs. Laravel migrations define Maya attempt and webhook-event storage in its own SQLite connection. `assets/database/migrations/043_group_payment_certification.sql` and `044_gpc_immutable_documents.sql` define the GPC objects, but the checked-in schema dump does not list them. These are source and schema-file observations, not live DB inventory.

**BLOCKED — actual database.** A read-only connection attempt to the configured database failed with code 2002 before any query ran. No live table, column, index, FK, schema marker, row count, or payment record was inspected. Historical reports mention active marker 35 as of 2026-12-06 and multiple disposable markers 37/40; those numbers must not be assumed current. The existing ledger alone is insufficient for the staged PayMongo implementation because provider session/event metadata and confirmation objects are missing from this package. Whether the live DB happens to have any of them is **NOT VERIFIED**. No migration was executed.

## 8. Webhook and Security Assessment

**PASS — staging design, not active acceptance.** The private adapter verifies `Paymongo-Signature` test HMAC, timestamp age, raw body, test mode, event type and unique event ID before exact amount/currency/reference/method and balance checks. It stores a payload hash and rejects duplicate events. Current PayMongo guidance identifies `checkout_session.payment.paid` as the Hosted Checkout success event, requires signature verification, and recommends a reachable HTTPS endpoint for delivery: [events](https://docs.paymongo.com/docs/developer-tools-webhooks-events), [webhook testing](https://docs.paymongo.com/docs/webhook-testing).

**FAIL — active route absent.** There is no `student/paymongo_webhook.php` in this tree, no configured webhook secret, no registered HTTPS callback evidence, and no active PayMongo event store. The local `127.0.0.1:8120` demo is loopback-only and cannot itself prove provider webhook delivery. **NOT VERIFIED:** webhook retries, ordering, expiry, refunds, reconciliation, real signature shape, and live-key controls with the user's account. Browser success/cancel parameters must remain informational.

## 9. Cashier and Accounting Integration

**PASS — ledger-based source design.** A correctly verified provider payment inserted as `paid` with `verified_at` in `payments` would be included by student assessment balance, `payment_obligations()`, `group_payment_members()`, Cashier group totals, and `gpc_current_evidence()`. GPC requires every issued PHP obligation to match verified collection exactly, rejects unresolved/refunded discrepancies, snapshots payment IDs/provider IDs, and requires a separate Cashier certification. Accounting's final approval is still an authenticated stage-two decision; when `GPC_ACCOUNTING_APPROVAL_REQUIRED=1`, `process_group_approval()` requires a valid unchanged GPC and records the approval event. Ledger credit alone does not approve a petition. [Source: `app/group_payments.php:14-58`, `app/group_payment_certification.php:31-72,137-200`, `app/petitions.php:548-615`.]

**PASS — role boundary in source.** `save_group_assessment()` requires Accounting; Cashier can return a draft or publish a forwarded, validated snapshot but cannot pass amount/rate fields through its queue route. `cashier/assessment_queue.php:12-17` explicitly rejects such POST fields. Instructor rates are controlled through Super Admin and read-only to Accounting/Cashier. [Source: `app/group_accounting.php:212-266`, `app/cashier_workflow.php:41-78`, `superadmin/instructor_rates.php`, `accounting/accounting_dashboard.php`.]

**BLOCKED — active completeness.** The active `.env` does not enable the GPC gate, so `cashier/payment_monitor.php` and GPC pages are unavailable by their route guards. Their queries also require missing-from-package metadata tables. Actual Cashier/Accounting processing of a PayMongo payment is unverified. The staging Phase 4.1 regression exercised downstream logic only with synthetic/manual and mocked provider data; it did not certify a real PayMongo event.

## 10. Maya Integration Status

**PASS — code present and separated.** The current student page uses `app/maya.php`, `student/maya_payment_action.php`, `student/maya_return.php`, and `assets/js/student_maya.js`. Laravel stores Maya attempts and webhook events separately (`laravel/database/migrations/2026_12_06_184013_create_maya_sandbox_attempts_table.php`, `2026_12_07_130000_create_maya_sandbox_webhook_events_table.php`). A verified Maya sandbox result enters the common ledger as provider `maya_sandbox`; PayMongo staging would use `paymongo_test`, and HitPay sandbox attempts remain outside that ledger. `app/maya.php` requires test/local mode, sandbox keys, a signed loopback service, and a disposable demo DB identity, making Maya disabled for the active institutional DB even if keys are present.

**PASS — historical official sandbox evidence, limited.** [Phase 9.3.2](./PAYMENT_PHASE_9_3_2_FINAL_MAYA_SANDBOX_ACCEPTANCE_REPORT.md) reports one actual Maya shared-sandbox checkout, Secret-key status retrieval, one synthetic ledger credit, and synthetic Cashier/GPC/approval flow. It explicitly identifies a shared demonstration merchant, not an EVSU merchant or live payment. **BLOCKED:** external Maya webhook delivery; the historical test used server-side retrieval. Maya can remain disabled without changing the manual ledger flow. PayMongo as primary visible provider would require a later deliberate UI/configuration change, which this audit did not make.

## 11. Existing Test Coverage

| Evidence class | Result and limit |
|---|---|
| Actual PayMongo provider test | **BLOCKED:** no API request, hosted GCash authorization, or signed callback reported or performed. |
| PayMongo mocked contract/unit checks | **PASS — historical only:** Phase 4.1 reports 54 passing checks with injected transport and synthetic events. |
| PayMongo isolated integration/DB checks | **PASS — historical only:** 63 workflow assertions and migration 037 repeatability in disposable DB; not active deployment acceptance. |
| PayMongo authenticated browser | **PASS — historical rendering only:** synthetic student saw test-gated GCash action; checkout was not started. |
| HitPay sandbox contract | **PASS — historical report:** 19 checks and isolated migration smoke test; no official HitPay checkout/webhook acceptance. Current source contains `tests/test_hitpay_sandbox_contract.php`; its report is [here](./HITPAY_SANDBOX_PAYMENT_INTEGRATION_REPORT.md). |
| Maya official sandbox | **PASS — historical isolated scope:** Phase 9.3.2 reports one provider checkout and Secret-key retrieval; external webhook **NOT VERIFIED**. Laravel feature tests cover mocked negative paths. |
| End-to-end financial/PAOS browser and DB | **PASS — historical synthetic scope:** [Phase 9](./PAYMENT_PHASE_9_FINAL_END_TO_END_ACCEPTANCE_REPORT.md) records mock/manual scenarios and authenticated roles, not PayMongo acceptance. |
| Fresh tests in this audit | **NOT VERIFIED:** no existing test was proven both read-only and safe against the institutional DB, and no test was run. Static source/schema review and one failed DB connection were the only runtime actions. |

## 12. Confirmed Technical Gaps

1. **FAIL:** Active PayMongo adapter, action/return/webhook routes, GCash UI, and active configuration are absent.
2. **FAIL:** Checked-in migrations/schema omit PayMongo session/event and shared confirmation tables required by existing read queries; `mock_payment_sessions` is also referenced without a definition in this tree.
3. **FAIL:** Current student payment page does not render per-transaction payment history even though a query helper exists.
4. **BLOCKED:** Live schema and markers are unknown because the database connection failed.
5. **BLOCKED:** User-held PayMongo credential location, type prefix, account ownership, validity, and GCash enablement are unverified in inspected runtime configuration.
6. **BLOCKED:** No official PayMongo API, GCash, HTTPS webhook, or downstream provider-payment acceptance exists.
7. **NOT VERIFIED:** Refund, chargeback, fee/settlement, expiry, operational reconciliation, and production receipt policy for PayMongo.
8. **NOT VERIFIED:** The impact of the missing metadata tables on the currently deployed Cashier/Student routes; live schema may differ from the checked-in dump.

## 13. Files and Functions Inspected

Active source: `app/config.php` (`env`, `db`); `app/bootstrap.php`; `app/page.php`; `app/student_data.php`; `app/petitions.php` (`student_assessments`, `process_group_approval`); `app/group_accounting.php` (`money_cents`, `save_group_assessment`, `publish_group_assessment_cashier`, `payment_obligations`, `record_assessment_payment`); `app/cashier_workflow.php`; `app/cashier_schema.php`; `app/group_payments.php` (`group_payment_members`, `group_payment_summary`, `student_payment_history`, `cashier_payment_transaction_history`); `app/group_payment_certification.php` (`gpc_current_evidence`, `gpc_certify`, `gpc_accounting_gate`); `app/maya.php` (`maya_is_sandbox_enabled`, `maya_start_assessment_checkout`, `maya_reconcile_assessment`, `maya_record_verified_payment`); `app/hitpay.php` (`hitpay_start_checkout`, `hitpay_reconcile_request`, `hitpay_verify_webhook`); `student/student_payment.php`; `student/maya_payment_action.php`; `student/maya_return.php`; `student/hitpay_payment_action.php`; `student/hitpay_webhook.php`; `student/payment_receipt.php`; `accounting/process_payment.php`; `accounting/accounting_dashboard.php`; `cashier/assessment_queue.php`; `cashier/payment_monitor.php`; `cashier/payment_confirmation.php`; `cashier/group_payment_certification.php`; `superadmin/instructor_rates.php`; `laravel/config/services.php`; `laravel/routes/api.php`; `laravel/app/Services/MayaSandboxGateway.php`; `laravel/app/Services/MayaWebhookVerifier.php`; `laravel/app/Http/Controllers/MayaSandboxWebhookController.php`; `laravel/app/Http/Controllers/Internal/MayaSandboxController.php`; `laravel/tests/Feature/MayaSandboxIntegrationTest.php`; `laravel/tests/Feature/MayaWebhookTest.php`; `tests/test_hitpay_sandbox_contract.php` (inventory and historical report only).

Private staging read-only source: `phase4-staging-20261205/app/paymongo_payments.php` (`paymongo_test_enabled`, `paymongo_test_api_request`, `paymongo_checkout_request_payload`, `paymongo_start_checkout`, `paymongo_reconcile_checkout`, `paymongo_test_verify_signature`, `paymongo_test_process_webhook`), its five `student/paymongo_*.php` routes (file inventory), `assets/database/migrations/037_paymongo_test_checkout.sql`, and `tests/phase41_paymongo_contract_acceptance.php` (file inventory and report).

Reports read: `PAYMENT_PHASE_4_1_PAYMONGO_GCASH_TEST_INTEGRATION_REPORT.md`, `PAYMONGO_ACCOUNTING_AUDIT.md`, `PAYMENT_SANDBOX_FINAL_WORKFLOW_ACCEPTANCE_REPORT.md`, `PAYMENT_PHASE_9_3_2_FINAL_MAYA_SANDBOX_ACCEPTANCE_REPORT.md`, `PAYMENT_PHASE_9_3_LARAVEL_MAYA_SANDBOX_INTEGRATION_REPORT.md`, `PAYMENT_PHASE_9_FINAL_END_TO_END_ACCEPTANCE_REPORT.md`, `STUDENT_PAYMENT_ASSESSMENT_VISIBILITY_REGRESSION_AUDIT.md`, and `HITPAY_SANDBOX_PAYMENT_INTEGRATION_REPORT.md`. The 2026-11-25 PayMongo Accounting audit predates Phase 4.1 and must not be read as current active-source proof.

Configuration inspected without displaying values: root `.env`, `laravel/.env`, both `.env.example` files, private presentation `.env`, private Phase 4.1 `.env`, and 30 `.env*` files in the named private EVSU staging/knowledge-base locations. No secret value was copied to this report.

## 14. Database Objects Inspected

**Checked-in definitions only:** `fee_assessments`, `group_assessments`, `payments`, `schema_versions`, `group_assessment_workflow_events`, `hitpay_payment_attempts`, `hitpay_payment_audit_events`, `group_payment_certification_sequences`, `group_payment_certifications`, `group_payment_certification_members`, and `group_payment_certification_events`; separate staging `paymongo_checkout_sessions` and `paymongo_webhook_events`; separate Laravel SQLite `maya_sandbox_attempts` and `maya_sandbox_webhook_events`. Sources: `assets/database/schema/current_schema.sql`, active migrations 041/043/044, private staging migration 037, and Laravel Maya migration files. **BLOCKED:** actual live objects and markers, FKs, and indexes.

## 15. Risks and Dependencies

**BLOCKED:** Institutional DB connectivity and a verified disposable DB clone are prerequisites to runtime acceptance. **FAIL:** Copying the staging patch without reconciling this tree's missing shared tables and current Maya-focused UI would produce an inconsistent package. **NOT VERIFIED:** PayMongo merchant identity and GCash method activation, fee treatment (`pass_on_fees`), settlement/official receipt policy, public HTTPS webhook routing, failed or delayed event operations, and refunds/chargebacks. The current PayMongo staging test guard is deliberately incompatible with the institutional DB. Historical Maya sandbox ledger entries are synthetic and must not be interpreted as institutional collection.

## 16. Recommended PayMongo Implementation Sequence

1. Inventory the actual active schema and migration markers through a read-only connection; reconcile missing metadata/confirmation objects and current source lineage. Establish a disposable DB and owner-scoped synthetic records before any write test.
2. In an isolated clone, review and adapt the Phase 4.1 PayMongo adapter rather than treating its staging patch as deployed. Design provider session/event tables, explicit reference/idempotency constraints, and transaction-safe payment posting for the current ledger.
3. Connect the native student page to owned GCash checkout and payment history; keep Maya and HitPay disabled unless separately selected. Preserve manual Accounting, Cashier publication, group totals, GPC, and separate Accounting approval.
4. Load the user's PayMongo test credentials into a protected configuration accessible to the isolated native runtime; verify key prefixes without exposing values. Confirm the merchant's GCash test-channel availability and fee/receipt policy. Do not use live keys in test acceptance.
5. Run mocked contract, isolated DB/integration, authenticated browser, and actual PayMongo **test-mode** checkout/retrieval and signed HTTPS webhook tests. Cover success, failure, cancellation, duplicate/delayed events, ambiguous responses, partial balance, cross-student denial, and ledger/GPC reconciliation. Record provider evidence separately from mocks.
6. Review deployment and rollback, reconcile existing attempts, and obtain institutional financial approval before any production migration, live credential, or real collection is considered.

## 17. Final Readiness Verdict

**BLOCKED — PayMongo is neither connected nor operational in the active system.** The next phase is **isolated PayMongo integration preparation and actual test-mode acceptance**, starting with live-schema inventory and review of the private Phase 4.1 patch against this source lineage. This audit made no functionality or database change.
