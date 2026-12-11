# New Payment Workflow Implementation Roadmap

Date: 2026-12-04 (Asia/Manila)  
Decision: audit complete; stop before implementation.

## Executive summary

The existing system has a reusable petition/approval/assessment/PAOS core, but the proposed Cashier/payment workflow is not present. The safest roadmap is additive and staged: resolve policy/environment blockers, separate rate authority and financial publication from payment verification, introduce a provider-neutral event model, implement Cashier and GPC in isolated staging, then add test-only mock approvals and the explicit Ready for Signature release state.

No production migration, application fix, account change, notification, payment, or approval was performed during the audit.

## Readiness assessments

| Area | Assessment | Basis |
|---|---|---|
| Current system stability | **PARTIAL / NOT FRESHLY VERIFIED** | PHP/JS syntax and pure formula/PDF checks pass; DB/HTTP/browser regression blocked |
| New Cashier workflow | **NOT READY** | no Cashier role, queue, dashboard, certification, or permissions |
| Financial computation | **READY FOR CONTROLLED IMPLEMENTATION** | integer arithmetic, multiplier, snapshots, allocation and publication controls exist; duration policy unresolved |
| Payment simulation | **NOT IMPLEMENTED** | no isolated mock provider found |
| Future PayMongo/GCash | **NOT READY** | no provider adapter, webhook, event ledger, reconciliation, or HTTPS endpoint |
| PAOS automation | **PARTIAL** | staged snapshot/PDF/hash architecture exists; mock approvals and Ready for Signature absent |
| Production deployment | **NOT READY** | target financial controls missing and current DB/server unavailable for fresh verification |

No readiness percentages are used because there is no approved scoring denominator.

## Complete gap analysis

| Feature | Current implementation | Target implementation | Gap | Required changes | Risk | Priority |
|---|---|---|---|---|---|---|
| Super Admin rate authority | Accounting writes latest rate | Super Admin-owned rates | authority conflict | role service/page, history, audit, read-only Accounting | high | P0 |
| Petition group references | unique `reference_no` and numeric ID | immutable searchable PET format | format/concurrency policy | generator/audit; retain numeric PK | medium | P1 |
| Accounting-to-Cashier handoff | Accounting publishes directly | forwards completed assessment | boundary absent | publication queue/state/audit | high | P0 |
| Cashier account/dashboard | absent | independent monitoring role | module missing | role, provisioning, middleware, pages, tests | high | P0 |
| Cashier assessment publication | absent | Cashier publishes immutable Accounting computation | action missing | read-only review/publish service | high | P0 |
| Student online payment | assessment display/slip | checkout/status/confirmation | payment missing | provider abstraction and student UI | high | P0 |
| Mock provider | absent | isolated outcome simulation | simulation missing | adapter, flags, sink, DB guard | high | P0 |
| PayMongo/GCash | absent | future provider integration | plumbing missing | credentials, checkout, webhooks, idempotency, reconciliation | high | P1 |
| Group progress | `group_fully_paid()` only | privacy-safe 0/5…5/5 tracker | read model/UI missing | group payment query and privacy policy | medium | P1 |
| Payment confirmation | manual OR/assessment slip | system confirmation | distinct document absent | confirmation table/renderer; not official receipt | medium | P1 |
| GPC | absent | Cashier certification by assessment version | entity/service missing | tables, locks, invariants, audit | high | P0 |
| Accounting final approval | sequence exists; Accounting verifies OR | verifies linked GPC | financial boundary absent | certification link/read model; retain sequence 2 | high | P0 |
| VPAA/President mock | manual roles | isolated sequential mock only | orchestrator missing | test-only idempotent service | high | P1 |
| Dynamic PAOS | staged snapshots/PDF | final populated unsigned document | release state/coverage gap | preserve template; add release state | medium | P1 |
| PAOS notification/download | gated final notification | Ready for Signature inbox/link | state/event mismatch | notification and release policy | medium | P1 |
| Physical signatures | no electronic fabrication | student prints unsigned document | wording/state gap | status/policy only | low | P2 |

## Recommended architecture

```mermaid
flowchart TD
  DH[Department Head approves + assigns instructor] --> A[Accounting computes immutable draft]
  A --> F[Accounting forwards assessment]
  F --> C[Cashier reviews/publishes]
  C --> S[Student hosted checkout]
  S --> P[Provider adapter]
  P --> W[Authenticated webhook/event ledger]
  W --> O[Verified payment obligations]
  O --> M[Group progress projection]
  M --> GPC[Cashier GPC certification]
  GPC --> AF[Accounting verifies + approves]
  AF --> CD[Campus Director manual approval]
  CD --> Mock[Isolated VPAA then President mock only]
  Mock --> PAOS[PAOS V1–V6 + Ready for Signature]
```

Rules: Cashier is outside `petition_approvals` and never a PAOS signatory; assessment/rate snapshots are not mutable by Cashier; provider events are append-only/idempotent; GPC is financial certification, not academic approval; Accounting approves separately; mock approvals require test DB/flag assertions.

## Proposed migrations (not executed)

1. `instructor_rate_history` with faculty, old/new rate, actor, reason, effective time, audit linkage.
2. Cashier role support plus account policy and explicit guards.
3. Assessment publication/forwarding state and audit.
4. `payment_provider_sessions` with assessment/student/group, provider, checkout ID, amount/currency, expiry, state.
5. `payment_provider_events` with unique provider event ID, payload hash, signature/result, processing state, error.
6. `payment_reconciliation_items` for expected/observed totals and discrepancy resolution.
7. `payment_confirmations` with system reference, payment snapshot, file/hash; not an institutional official receipt.
8. `group_payment_certifications` and immutable certification items.
9. PAOS release-state addition for `ready_for_signature` after final PDF/hash verification.

All changes must be additive, idempotent, restored/tested in a disposable clone, and preserve numeric IDs, manual OR rows, issued assessments, approval roles, PAOS controls, and files.

## Phased implementation plan

### Phase 0 — blockers and policy decisions

Review [app/group_accounting.php](../app/group_accounting.php:185), [app/instructor_rates.php](../app/instructor_rates.php:5), [app/petitions.php](../app/petitions.php:313), and deployment reports. Decide 6 vs 18 weeks, mixed LEC/LAB policy, payment privacy, official receipt authority, refund treatment, and Cashier governance. No code change; rollback is not applicable.

### Phase 1 — isolated staging foundation

Create sanitized clone, separate DB name, private storage, SMTP/test notification sink, and test-only environment guard. Acceptance: production DB cannot be selected; no real email/provider request; backup restore passes. Rollback: discard disposable DB/storage.

### Phase 2 — rate authority and references

Reuse [save_instructor_rate()](../app/instructor_rates.php:5) validation under Super Admin authorization; make Accounting read-only; add history; standardize PET generation without replacing `group_id`. Acceptance: authority, audit, concurrency, and historical snapshot tests pass. Rollback: disable new page; never rewrite issued snapshots.

### Phase 3 — Accounting/Cashier boundary

Add queue/publication state and Cashier pages using `accounting_groups()`, `payment_obligations()`, and immutable assessment logic. Acceptance: Accounting forwards; Cashier reviews/publishes only; rate/formula/approval/PAOS actions return 403.

### Phase 4 — provider-neutral student payment

Add session/event abstractions and test-only provider. Acceptance: synthetic success/pending/failed/expired/replay/incorrect/refund states are idempotent, amount-matched, audited, isolated, and only verified success affects progress.

### Phase 5 — progress and confirmations

Add privacy-safe group progress, student own-record view, Cashier monitor, system confirmation document, and notifications. Acceptance: 0/5, 1/5, 3/5, 5/5 are correct; other groups/member transaction identifiers remain inaccessible; confirmation is not an official receipt.

### Phase 6 — GPC and Accounting linkage

Implement locked snapshot-based GPC linked directly to group/assessment version. Acceptance: unavailable until all obligations verified; duplicate/stale/refund/concurrent cases fail; Accounting makes separate sequence-2 approval.

### Phase 7 — isolated mock executive approvals

Use the existing authenticated approval service only in test DB/test mode. Acceptance: Campus Director manual approval precedes mock VPAA; President follows only successful VPAA; failures/retries are idempotent; documents are marked simulated.

### Phase 8 — PAOS release and notifications

Preserve [paos_generate_stage()](../app/paos.php:264), snapshots, form code, hashes, and signatories. Add explicit Ready for Signature and member-scoped download. Acceptance: PDF fields/content/hash/control number pass; no Cashier/Super Admin signatory; notification follows final verified release; no electronic signature.

### Phase 9 — regression and deployment review

Run isolated browser/API/DB/security suites, restore verification, failure injection, and policy acceptance. Acceptance: all P0 cases pass, no discrepancy, schema/backups/restores verified, institutional receipt/payment/privacy policy signed. Rollback: tested restore or forward repair; never delete historical records.

## Security/financial acceptance criteria

- test mode denies the production DB name;
- secrets remain protected environment configuration;
- webhook signature/payload hash, event ID, idempotency, amount, currency, student, assessment, and group are verified;
- refunds invalidate/supersede GPC as policy requires;
- Cashier cannot change rate/formula/approval/PAOS signatory;
- Accounting cannot approve without linked valid GPC and no unresolved discrepancy;
- all transitions record actor/source/time/state/reason;
- student access is group-member scoped;
- simulated events cannot appear as genuine GCash/provider receipts;
- PAOS is authenticated/hash-verified/private and labeled Ready for Signature until physical signing occurs outside the system.

## Institutional decisions still required

1. Authorize 6 or 18 weeks and source/snapshot behavior.
2. Define mixed lecture/laboratory computation.
3. Define Cashier governance and member-level visibility.
4. Define receipt issuance, provider confirmation, refunds, reversals, and reconciliation ownership.
5. Approve provider/webhook/privacy/retention/incident policy.
6. Approve mock VPAA/President semantics and test-document labels.
7. Approve Ready for Signature wording and physical-signature responsibility.

## Final implementation readiness

Proceed only in isolated staging after Phase 0 decisions and Phase 1 environment gates. Do not deploy the Cashier/payment workflow to the current production database, and do not claim PayMongo, GCash, mock approvals, GPC, or Ready for Signature are complete.
