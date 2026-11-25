# PayMongo Payment Gateway — Accounting Module Audit & Proposed Implementation Plan

**System:** Smart Petitioned Subject Management System (EVSU)
**Module:** Accounting (assessment issuance, payment verification, reconciliation)
**Mode:** Read-only audit. No PayMongo code has been implemented.
**Date:** 2026-11-25
**Status:** Awaiting explicit approval before implementation.

---

## 1. Current PayMongo Integration Status

**Status: Completely missing.** PayMongo is not integrated in any form.

Evidence from the codebase:

- No references to `PayMongo`, `paymongo`, `checkout_session`, `webhook`, or any payment provider SDK anywhere in `app/`, `accounting/`, `student/`, or root PHP files.
- No HTTP client calls to an external payment API. The only outbound network usage in application code is SMTP (PHPMailer) and local test HTTP requests.
- No PayMongo SDK in `vendor/` (only PHPMailer).
- No `.env` keys for payment gateway credentials.
- No webhook endpoint exists. `.htaccess` blocks `app/`, `tools/`, `tests/`, `vendor/`, `storage/`, `.runtime`, so any future webhook must live in a publicly reachable root-level path.
- The `payments` table already anticipates a provider model: `provider VARCHAR(60)`, `provider_transaction_id`, `idempotency_key UNIQUE`, `status ENUM('pending','processing','paid','failed','cancelled','refunded')`, and a unique key on `(provider, provider_transaction_id)`. This schema can be reused.
- Current payment flow is **manual cashier/OR only**: `accounting/accounting_payment.php` renders a form that POSTs to `accounting/process_payment.php`, which calls `record_assessment_payment()` in `app/group_accounting.php`. That function inserts a row with `provider='manual_or'`, `status='paid'`, and `verified_at=UTC_TIMESTAMP()`. It is a manual verification, not an online payment.
- `student/student_payment.php` is read-only: it displays issued assessments, paid amounts, balances, and a PDF slip link. There is **no "Pay online" button**, no redirect to a gateway, and no payment status polling.
- `accounting/accounting_dashboard.php` computes `TOTAL ASSESSED` and `TOTAL COLLECTED` from `payment_obligations()` (sum of `payments.amount` where `status='paid'` and `verified_at IS NOT NULL`). This aggregation is provider-agnostic and can include PayMongo rows once they are recorded as `paid` with `verified_at` set.

**Reusable components:**

- `payments` table and its constraints (idempotency, provider uniqueness, status lifecycle).
- `payment_obligations()` and `student_assessments()` balance queries (filter `status='paid' AND verified_at IS NOT NULL`).
- `record_assessment_payment()` validation pattern (amount vs. outstanding balance, duplicate receipt detection, transaction + audit).
- Accounting dashboard aggregation (assessed vs. collected, awaiting payment count).
- Audit logging (`audit()`).
- CSRF/session/auth guards in `app/bootstrap.php` and `app/page.php`.
- Amount helpers `money_cents()` / `cents_decimal()` (integer hundredths, avoids float drift).

---

## 2. Missing Payment Features

| Feature | Status |
|---|---|
| PayMongo Checkout Sessions | Missing |
| GCash / Maya / other methods | Missing (depends on merchant account activation) |
| Server-side session creation | Missing |
| Webhook signature verification | Missing |
| Automatic payment status updates | Missing (only manual `record_assessment_payment`) |
| Transaction reference tracking | Partial (manual OR number only; no PayMongo IDs) |
| Payment receipt / transaction history (student view) | Missing (student page shows balance only) |
| Failed / cancelled / pending / successful handling | Missing (enum exists but never written by gateway) |
| Duplicate payment prevention (gateway) | Missing |
| Webhook idempotency | Missing |
| Accounting reconciliation of gateway transactions | Missing |
| Secure key storage | N/A (no keys yet) |
| HTTPS webhook endpoint | Missing (APP_URL is `http://localhost/...`) |

---

## 3. Identified Security Risks

1. **No payment proof verification exists for online payments.** Any future "payment success" returned to the browser must not be trusted; only a verified PayMongo webhook (or a server-side retrieval of the Checkout Session) may mark a payment `paid`.
2. **Manual recording trusts the accounting user's input.** `record_assessment_payment()` validates amount vs. balance and duplicate OR, but there is no external proof. This is acceptable for the cashier flow only; gateway rows must never be inserted as `paid` without webhook verification.
3. **Secrets in `.env` on disk.** `.env` is gitignored per `.gitignore`, but it currently contains live SMTP credentials and DB password. PayMongo secret keys must be added only to `.env` (never committed) and read via `env()`. The `.env.example` should document new keys without values.
4. **Local HTTP.** `APP_URL` is `http://localhost/...`, `SESSION_SECURE=0`. PayMongo webhooks require a publicly reachable **HTTPS** endpoint; production must set `SESSION_SECURE=1` and an HTTPS `APP_URL`.
5. **No webhook idempotency store.** Without a processed-event log, PayMongo retries could double-apply payments.
6. **No amount re-validation against assessment.** Gateway payment must be compared to the published `fee_assessments.amount` outstanding balance before marking paid; over/under payments must be flagged, not silently accepted.
7. **No audit trail columns for gateway events.** `audit_logs` captures actor + entity, but raw webhook payloads and signature verification results are not persisted (recommended new table).
8. **`.htaccess` blocks `app/`.** Webhook must not be placed under `app/`; otherwise PayMongo cannot reach it (returns 404). Place under a root-level `webhooks/` or `api/` directory (root is served).

---

## 4. Recommended Payment Architecture

**Pattern: PayMongo Checkout Sessions + verified webhook.**

```
Student (browser)
  │  clicks "Pay online"
  ▼
POST /accounting/create_paymongo_checkout.php (or student endpoint)
  │  server: load issued assessment, compute outstanding balance cents,
  │          create Checkout Session via PayMongo API (secret key server-side),
  │          persist pending payment + checkout session row, return checkout_url
  ▼
Redirect student to PayMongo hosted checkout (GCash/Maya/etc.)
  │
  ▼
PayMongo sends webhook (HTTPS) → /paymongo_webhook.php
  │  server: verify Paymongo-Signature (HMAC) using webhook secret,
  │          parse event, idempotency check, retrieve session/payment,
  │          validate amount/currency vs. assessment, update payment row,
  │          audit log, mark assessment paid when balance <= 0
  ▼
Student returns to /student/student_payment.php?status=...
  │  page reads DB only (never trusts query param as proof)
```

**Key rules:**

- Secret key (`PAYMONGO_SECRET_KEY`) is used only server-side in PHP cURL calls. Never sent to the browser.
- Public key (`PAYMONGO_PUBLIC_KEY`) may be used only if client-side PayMongo.js is ever needed; Checkout Sessions do not require it.
- Client-side redirect return URLs are UX only; **DB state is the source of truth**, updated exclusively by the verified webhook (or a server-side re-fetch of the session).
- Manual OR flow remains available as a separate cashier channel (`provider='manual_or'`).

---

## 5. Proposed Database Changes

Keep existing `payments` rows and constraints. Add a **new table** for gateway checkout sessions and webhook events to preserve financial records and audit trails. Proposed (additive, backward-compatible):

```sql
CREATE TABLE payment_checkout_sessions (
  checkout_session_id BIGINT AUTO_INCREMENT PRIMARY KEY,
  assessment_id INT NOT NULL,
  payment_id BIGINT NULL,
  provider VARCHAR(60) NOT NULL DEFAULT 'paymongo',
  paymongo_checkout_session_id VARCHAR(191) NOT NULL UNIQUE,
  paymongo_payment_intent_id VARCHAR(191) NULL,
  checkout_url VARCHAR(500) NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'PHP',
  status ENUM('pending','processing','paid','failed','cancelled','expired') NOT NULL DEFAULT 'pending',
  payment_method VARCHAR(60) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NULL,
  paid_at DATETIME NULL,
  verified_at DATETIME NULL,
  FOREIGN KEY (assessment_id) REFERENCES fee_assessments(assessment_id),
  FOREIGN KEY (payment_id) REFERENCES payments(payment_id),
  INDEX idx_checkout_assessment (assessment_id, status)
) ENGINE=InnoDB;

CREATE TABLE payment_webhook_events (
  webhook_event_id BIGINT AUTO_INCREMENT PRIMARY KEY,
  provider VARCHAR(60) NOT NULL DEFAULT 'paymongo',
  event_id VARCHAR(191) NOT NULL UNIQUE,
  event_type VARCHAR(100) NOT NULL,
  signature_verified TINYINT(1) NOT NULL DEFAULT 0,
  processing_status ENUM('received','processed','ignored','failed') NOT NULL DEFAULT 'received',
  payload LONGTEXT NULL,
  received_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  processed_at DATETIME NULL,
  error_message VARCHAR(500) NULL
) ENGINE=InnoDB;
```

Optional additive columns on `payments` (if preferred over separate table): `provider_checkout_session_id VARCHAR(191)`, `payment_method VARCHAR(60)`, `checkout_url VARCHAR(500)`. Recommendation: keep a separate table to avoid altering the financial ledger schema and to support multiple attempts per assessment.

**No changes to existing `payments` CHECK constraints are required**; gateway rows use `status` lifecycle already defined, and `verified_at`/`paid_at`/`provider_transaction_id` become non-null only when marked `paid`.

---

## 6. Required Files and API Endpoints

New files (proposed):

- `app/paymongo.php` — PayMongo HTTP client (cURL), secret-key handling, signature verification helper. No keys in code.
- `app/payment_paymongo.php` — domain functions: `create_paymongo_checkout_session()`, `handle_paymongo_webhook()`, `find_payment_by_checkout_session()`, reconciliation helpers.
- `accounting/create_paymongo_checkout.php` — accounting-initiated (or student-initiated) endpoint to create a Checkout Session; returns `checkout_url`.
- `paymongo_webhook.php` (root-level, publicly reachable) — receives PayMongo webhooks, verifies signature, delegates to `handle_paymongo_webhook()`.
- `student/pay_assessment.php` (optional) — student-facing entry that calls create endpoint and redirects.
- `accounting/accounting_payments_paymongo.php` (or extend `accounting_payment.php`) — filter by provider/status, view transaction references, reconciliation UI.

Environment variables to add to `.env.example`:

```
PAYMONGO_MODE=test
PAYMONGO_PUBLIC_KEY=
PAYMONGO_SECRET_KEY=
PAYMONGO_WEBHOOK_SECRET=
PAYMONGO_SUCCESS_URL=
PAYMONGO_CANCEL_URL=
```

Existing files to modify (future, after approval): `student/student_payment.php` (add "Pay online" when balance > 0), `accounting/accounting_payment.php` / dashboard (show provider + transaction refs + statuses), `.env.example`.

---

## 7. Payment Workflow Diagram

```mermaid
sequenceDiagram
  participant S as Student
  participant A as Accounting/Student PHP
  participant P as PayMongo API
  participant W as Webhook endpoint
  participant DB as MariaDB

  S->>A: Request online payment (assessment_id)
  A->>DB: Load issued assessment, compute outstanding balance
  A->>P: POST /v1/checkout_sessions (secret key, amount, currency, success/cancel URLs)
  P-->>A: checkout_session_id, checkout_url
  A->>DB: Insert payment (status=pending) + checkout session row
  A-->>S: Redirect to checkout_url
  S->>P: Complete payment (GCash/Maya/etc.)
  P->>W: POST webhook (payment.paid / payment.failed)
  W->>W: Verify Paymongo-Signature (HMAC)
  W->>DB: Idempotency check (event_id)
  W->>DB: Validate amount/currency vs assessment
  W->>DB: Update payment status, set paid_at/verified_at, audit log
  W-->>P: 200 OK
  S->>A: Return to student_payment.php (status param ignored as proof)
  A->>DB: Read payment status (source of truth)
  A-->>S: Show paid/pending/failed status
```

---

## 8. Implementation Stages

1. **Configuration & scaffolding** — add env vars, PayMongo client (`app/paymongo.php`) with cURL, no UI changes. Test API connectivity in Test Mode.
2. **Database migration** — add `payment_checkout_sessions` and `payment_webhook_events` tables (additive only).
3. **Checkout session creation** — server-side endpoint, pending payment row, idempotency key generation.
4. **Webhook endpoint** — root-level HTTPS endpoint, signature verification, idempotency, amount validation, status updates, audit logging.
5. **Student UX** — "Pay online" button, redirect, return handling, status display, transaction reference.
6. **Accounting UX** — filter by provider/status, transaction reference column, reconciliation view, collected vs. pending vs. failed totals.
7. **Hardening** — duplicate prevention, expiry handling, refund/chargeback handling (manual review), rate limiting, logging.
8. **Testing & staging** — Test Mode end-to-end via secure tunnel, then production cutover.

---

## 9. Testing Strategy

- Unit tests for amount validation (`money_cents` vs. assessment amount), idempotency key uniqueness, signature verification (valid/invalid/expired).
- Integration tests: create checkout session in Test Mode, simulate webhook with valid signature, assert DB transitions `pending → paid`, `verified_at` set, audit log written.
- Negative tests: invalid signature → 401 and no DB change; duplicate event_id → ignored (idempotent); amount mismatch → no `paid` transition, flagged as discrepancy.
- Manual cashier/OR flow regression (existing tests in `tests/test_step2_schema.php`, `test_database_reconciliation.php`) must remain green.
- End-to-end via secure tunnel (ngrok/cloudflared) against PayMongo Test Mode: GCash/Maya test instruments.
- Concurrency test: simultaneous webhook deliveries do not double-apply.

---

## 10. Deployment Requirements

- **HTTPS** domain with valid certificate (PayMongo webhooks require HTTPS). `APP_URL` must be `https://...`; `SESSION_SECURE=1`.
- **Public webhook URL** registered in PayMongo dashboard pointing to `https://<domain>/paymongo_webhook.php`.
- **Webhook secret** copied from PayMongo dashboard into `PAYMONGO_WEBHOOK_SECRET`.
- **Merchant account KYB** completed and payment methods (GCash, Maya, etc.) activated for the account.
- **Environment variables** set on production server (not committed).
- **Database migration** applied via existing `run_migration.php` / `run_migration_web.php` pattern (migrate user with ALTER privilege).
- **Firewall / routing**: webhook endpoint must not be blocked by `.htaccess` or WAF; root-level path is served.
- **Logging/monitoring**: webhook events persisted in `payment_webhook_events`; failed deliveries retried by PayMongo (respond 2xx only after processing).
- **Backup** before migration (existing `MIGRATE_BACKUP_DIR` pattern).

---

## 11. Transaction Fees and Operational Limitations

- PayMongo charges per-transaction fees that vary by payment method and merchant agreement (typically a percentage plus a fixed fee per successful transaction). **Verify current rates in the official PayMongo pricing and the merchant dashboard before quoting to students.**
- GCash/Maya availability and settlement timelines depend on merchant account activation and PayMongo's supported methods; not all methods are available to every account.
- Webhooks are retried by PayMongo on non-2xx responses; endpoint must be idempotent and fast (persist then process).
- Test Mode uses separate keys and test payment instruments; never mix Test and Live keys.
- Refunds/chargebacks are not automated in this plan; recommend manual accounting review + a future refund workflow.
- Local XAMPP cannot receive public webhooks without a tunnel; production is required for real webhook testing.

---

## 12. Summary of Current State (Audit Result)

- **PayMongo integration:** Not implemented (0%).
- **Existing payment system:** Manual cashier/OR recording only (`provider='manual_or'`), accounting-initiated, no student online payment.
- **Reusable:** `payments` schema, balance aggregation, audit logging, auth/CSRF guards, amount helpers.
- **Primary gaps:** online checkout, webhook verification, status lifecycle for gateway payments, student payment initiation, reconciliation UI, gateway idempotency.
- **Security posture:** No secret keys yet; must avoid trusting client success; must add HTTPS + webhook signature verification before go-live.

**No implementation has been performed. Awaiting explicit approval to proceed.**
