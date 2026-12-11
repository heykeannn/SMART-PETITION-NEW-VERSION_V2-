# Payment and Cashier Workflow Readiness Audit

Date: 2026-12-04 (Asia/Manila)  
Status: audit complete; implementation intentionally not started.

## Executive conclusion

The current system can calculate and publish a group assessment, allocate exact centavo shares, display student assessment slips, record manual official-receipt payments, and gate the existing five-role approval chain on full payment. It cannot support the requested Cashier workflow as an independent module today. There is no Cashier role, assessment-forwarding state, student online checkout, provider abstraction, webhook/event ledger, mock provider, reconciliation workflow, or Group Payment Certification (GPC).

The present code treats Accounting as both rate manager and manual payment verifier. That is the primary separation-of-duties gap. The existing `payments` table is a useful historical/manual foundation, but it is not sufficient as a PayMongo-ready event model.

## Existing Accounting computation

The authoritative implementation is [assessment_total()](../app/group_accounting.php:185). It parses money into cents, units into tenths, validates positive whole-number weeks, selects `LEC=1.15` or `LAB=1.20`, multiplies with integer arithmetic, rounds half-up to cents, and stores unrounded and rounded values. `save_group_assessment()` stores rate, exact identity, units, weeks, type, multiplier, student count, preparer, and timestamp. `publish_group_assessment()` revalidates the snapshot, prevents publication if rate/identity/classification/member count changed, and creates issued `fee_assessments` with deterministic remainder-cent allocation.

Current formula: `total = rate × academic units × number of weeks × subject multiplier`; individual shares are allocated so their exact cent sum equals the rounded group total.

| Input | Six weeks | Eighteen weeks | Difference |
|---|---:|---:|---:|
| PHP 620 × 3 × LEC 1.15 | PHP 12,834.00 | PHP 38,502.00 | 3× / +PHP 25,668.00 |
| PHP 620 × 3 × LAB 1.20 | PHP 13,392.00 | PHP 40,176.00 | 3× / +PHP 26,784.00 |

The application source uses a positive whole-number `weeks` field; it does not silently choose 6 or 18. Existing focused documentation/tests use 6 weeks. Institutional policy must explicitly decide the duration basis; this audit does not change it.

## Instructor-rate authority audit

- Rates are stored in `faculty_profiles.hourly_rate` (`DECIMAL(12,2)`).
- [save_instructor_rate()](../app/instructor_rates.php:5) calls `workflow_actor('accounting')`, so Accounting currently updates rates.
- [accounting/accounting_dashboard.php](../accounting/accounting_dashboard.php:8) exposes the rate form to Accounting.
- Rate changes record old/new values in `audit_logs`.
- Published `group_assessments.rate_amount` snapshots the rate and publication refuses if the current rate differs.
- No rate-history table exists.

Deferred implementation approach: add a Super Admin-only rate service/page; make Accounting read-only during compatibility; add rate history/effective timestamps/reason; retain immutable assessment snapshots; reject or route future mutation through Super Admin; never rewrite issued assessments.

## Current payment behavior

Accounting’s [record_assessment_payment()](../app/group_accounting.php:323) accepts assessment ID, amount, and receipt string. It locks the assessment, checks outstanding balance, rejects duplicate `manual_or` receipts, inserts a `payments` row with `status='paid'`, timestamps, and receipt reference, then audits `payment_verified`.

This is not online provider integration: there is no student checkout, provider session, webhook, signature verification, provider event ID, provider-to-user binding, retry/expiry state machine, refund service, or reconciliation report. Existing `payments` columns/statuses are reusable only as a compatibility foundation; simulated/provider events must not be mislabeled as manual official receipts.

## Cashier feasibility

Reusable components:

- `accounting_groups()`, `payment_obligations()`, and `group_fully_paid()` for group/obligation reads;
- `money_cents()` and `assessment_allocate_shares()` for exact arithmetic;
- `audit()` for actor/action records;
- `notifications` and `user_notifications()` for an inbox foundation;
- PAOS stage/approval functions that keep financial snapshots separate from approval rows.

Missing components:

- `cashier` role enum value, dashboard map, account provisioning, guards, navigation, and audit events;
- assessment queue state such as forwarded/published-to-Cashier;
- Cashier read-only review/publication action;
- searchable payment monitor and discrepancy queue;
- provider-neutral payment event/reconciliation services;
- GPC table/service and Cashier notifications.

Cashier must not modify rates, formulas, assessment snapshots, petition approvals, or PAOS signatories. It must not be added to `petition_approvals.approval_role` or `PETITION_WORKFLOW`.

## Group Payment Certification (GPC)

No existing table/service supports GPC. A future additive design should include immutable `gpc_reference`, group/assessment version, eligible/paid counts, expected/verified totals, outstanding balance, cashier employee/user, UTC timestamp, status, and item/payment snapshots.

```mermaid
erDiagram
  PETITION_GROUPS ||--o{ GROUP_PAYMENT_CERTIFICATIONS : receives
  GROUP_ASSESSMENTS ||--o{ GROUP_PAYMENT_CERTIFICATIONS : snapshots
  GROUP_PAYMENT_CERTIFICATIONS ||--o{ PAYMENT_CERTIFICATION_ITEMS : summarizes
  FEE_ASSESSMENTS ||--o{ PAYMENT_CERTIFICATION_ITEMS : included
  PAYMENTS ||--o{ PAYMENT_CERTIFICATION_ITEMS : verified_by
  EMPLOYEES ||--o{ GROUP_PAYMENT_CERTIFICATIONS : certifies
```

Required invariants: lock the group/assessment/member/obligation set; require every eligible member’s current issued obligation to be fully verified; reject pending/failed/refunded/duplicate/mismatched events; capture an immutable snapshot; unique certification per version; make Accounting receive the certification ID automatically; keep Accounting approval separate; invalidate/supersede certification after membership, assessment, or refund change.

## Provider readiness

| Requirement | Current evidence | Readiness |
|---|---|---|
| Provider abstraction | only `provider` string in `payments` | Not ready |
| Hosted checkout / GCash | no checkout/provider code | Not implemented |
| Amount/currency matching | manual balance check only | Partial foundation |
| Authenticated webhook | no endpoint/signature verifier | Not implemented |
| Idempotency | unique key exists; no event ledger | Partial foundation |
| Failed/expired/refunded | enum values only; no state machine | Schema-only |
| Reconciliation | no table/report | Not implemented |
| Secure credentials | environment pattern exists | Foundation only |
| HTTPS webhook | local HTTP only | Not ready |
| Audit | generic audit table/function | Foundation only |

No live PayMongo/GCash connection, key, test transaction, or webhook was requested or used. Compatibility is not verified by provider traffic.

## Mock payment simulation

No safe simulation mechanism was found. The future test-only provider must be isolated, disabled by default, clearly simulated, synthetic-only, and incapable of creating official receipts or production approvals. It must model success, pending, failed, expired, duplicate, incorrect amount, refunded, and reconciliation outcomes through the same provider interface planned for PayMongo. These cases are **NOT IMPLEMENTED**, not PASS.

## Target gap matrix

| Feature | Current implementation | Gap | Risk | Priority |
|---|---|---|---|---|
| Super Admin rate authority | Accounting writes latest rate | authority/history conflict | high | P0 |
| Group reference | unique `reference_no` exists | standard PET generator/audit | medium | P1 |
| Accounting-to-Cashier handoff | Accounting publishes directly | queue/publication boundary absent | high | P0 |
| Cashier account/dashboard | absent | complete module missing | high | P0 |
| Cashier assessment publication | absent | new read-only action | high | P0 |
| Student online payment | assessment display/slip | checkout/status/confirmation absent | high | P0 |
| Provider integration | none | adapter/webhook/idempotency/reconciliation | high | P1 |
| Group progress | server predicate only | tracker/privacy rules absent | medium | P1 |
| Payment confirmation | manual OR/assessment slip | distinct system document absent | medium | P1 |
| GPC | absent | immutable certification missing | high | P0 |
| Accounting final financial approval | sequence exists; Accounting verifies OR | linked GPC boundary absent | high | P0 |

## Recommended migration foundation (not executed)

Additive migrations should introduce `instructor_rate_history`, Cashier role support, assessment publication state, provider sessions, provider events, reconciliation items, system payment confirmations, GPC/certification items, and an explicit PAOS release state. Preserve all current primary keys, manual OR rows, issued assessments, approval roles, PAOS control numbers, and files.

## Readiness assessment

- Financial computation: **READY FOR CONTROLLED IMPLEMENTATION**; exact arithmetic/snapshots exist, but duration policy and rate authority need decisions.
- Cashier workflow: **NOT READY**.
- Mock payment simulation: **NOT IMPLEMENTED**.
- PayMongo/GCash: **NOT READY** and not verified.
- Production financial deployment: **NOT READY** until provider, reconciliation, GPC, and policy tests pass.
