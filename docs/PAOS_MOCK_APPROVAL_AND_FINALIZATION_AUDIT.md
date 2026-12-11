# PAOS, Mock Approval, and Finalization Audit

Date: 2026-12-04 (Asia/Manila)  
Scope: current source/schema inspection; no PAOS record or approval was changed.

## Executive conclusion

The existing PAOS implementation is a staged, file-backed version registry tied to the five approval roles and group assessment. It preserves a control number, stores JSON snapshots, renders PDFs with TCPDF, hashes stored files, and applies role/member access checks. It does not contain a mock VPAA/President automation service. VPAA and President remain authenticated manual approval roles.

The safest implementation is to preserve the manual chain and add an isolated, test-only orchestrator that invokes the same authorized approval service after Campus Director approval. It must never run in production, bypass account authorization, or fabricate genuine institutional authorization.

## Current approval functions

`PETITION_WORKFLOW` in [app/petitions.php](../app/petitions.php:313) contains exactly Department Head, Accounting, Campus Director, VPAA, and University President. [process_group_approval()](../app/petitions.php:462) validates role/sequence, employee identity, scope, prior approvals, document/evidence state, payment completeness, duplicate decisions, and transaction boundaries before inserting `petition_approvals`. It updates group/petition status and calls [paos_after_decision()](../app/paos.php:451) only after commit.

Cashier and Super Admin are not approval roles. Static demo markup in [superadmin/admin_workflow.php](../superadmin/admin_workflow.php:137) shows Cashier/Registrar, but the authoritative enum/service omit them.

## PAOS registry and revisions

The service is [app/paos.php](../app/paos.php:14):

| Function | Source | Behavior |
|---|---:|---|
| `paos_create_registry()` | [line 237](../app/paos.php:237) | one registry/control number per group |
| `paos_initial_snapshot()` | [line 127](../app/paos.php:127) | initial petition/group/signatory data |
| `paos_financial_snapshot()` | [line 163](../app/paos.php:163) | formula, total, and student allocations |
| `paos_generate_stage()` | [line 264](../app/paos.php:264) | lock, snapshot, render, store, hash, version, stage update |
| `paos_after_decision()` | [line 451](../app/paos.php:451) | next-stage trigger after committed approval |
| `paos_retry()` | [line 467](../app/paos.php:467) | retry failed generation without repeating approval |
| `paos_final_v6_verified()` | [line 375](../app/paos.php:375) | final status/stage/payment/approval/file/hash predicate |
| `paos_student_final_document()` | [line 422](../app/paos.php:422) | member/enrollment/distribution-gated student access |

The schema uses unique PAOS/group and PAOS/version relationships, unique approval/version links, JSON validity, file metadata, and SHA-256 hashes. This is reusable for finalization.

## PAOS automatic fields

The renderer [app/paos_pdf.php](../app/paos_pdf.php:6) populates the original form structure: subject code/title/units; semester/year; schedule/time/days/room where present; instructor and petitioner list; financial formula and allocations; Department Head, Accounting, Campus Director, VPAA, and President names; document date; system control number; fixed form code `EVSU-ACA-F-012`; and revision number.

Signature sections include Instructor/Professor, Head, School Accountant, Campus Director, VPAA, and University President. Cashier and Super Admin are not signatories. No handwritten or electronic signature is fabricated.

## Mock approval feasibility

Reusable: call `process_group_approval()` with isolated synthetic accounts; use `approved_workflow_prefix()` and role visibility; let `paos_after_decision()` generate revisions; rely on unique approval/version indexes; write explicit simulation audit events.

Required controls, not implemented here: `APP_ENV=test` plus production DB denylist; disabled-by-default feature flag; idempotency/orchestration record; transaction per approval; safe retry/failure state; no direct SQL status forcing; no production identities; “SIMULATED — NOT AN INSTITUTIONAL APPROVAL” labels; failure-injection tests for approval/render/storage/notification.

Current status: **NOT IMPLEMENTED**. Prior isolated workflow reports record manual five-stage/six-revision evidence, not current-run mock automation.

## Ready for Signature state

The current PAOS status enum is `in_progress`, `finalized`, `rejected`, `cancelled`, and `generation_failed`. Student access requires final V6 plus an environment-controlled distribution flag. A distinct `ready_for_signature` status and physical-signature tracking state are absent. Current final notification wording is fully approved/finalized, not Ready for Signature.

Future design should add explicit release status after final approval and hash verification, notify authorized student members through the inbox, and expose an authenticated download link. It must not email a full group document by default, mark the document fully signed, or implement electronic signatures.

## Access-control audit

[paos_can_view()](../app/paos.php:483) denies Faculty, scopes Department Head by department, allows Accounting after a generated version, delegates executive visibility to the approval predicate, and limits students through `paos_student_final_document()`. [paos_version_file()](../app/paos.php:562) checks file key format, path containment, existence, and hash.

These controls are source evidence. Current live HTTP/IDOR/cross-group tests were blocked by the stopped server/database. Prior isolated reports remain historical evidence.

## Required implementation changes

1. Preserve form template, fixed code, control number, snapshot structure, hashes, and five signatory roles.
2. Add isolated mock orchestration only around authenticated service calls; never add Cashier/Super Admin to approval roles.
3. Add `ready_for_signature` semantics and notification event keys.
4. Link release to the final verified assessment/payment/approval snapshot.
5. Test pre-release denial, authorized member download, cross-group denial, stale-version denial, hash failure, duplicate automation, and retry in a disposable environment.
6. Verify final PDF fields/content/hash before production deployment.

## Final readiness

- PAOS architecture: **READY FOR CONTROLLED EXTENSION**.
- PAOS live acceptance: **BLOCKED** in this run.
- Mock VPAA/President automation: **NOT IMPLEMENTED**.
- Ready for Signature release: **PARTIAL / NOT READY**.
- Production finalization deployment: **NOT READY**.
