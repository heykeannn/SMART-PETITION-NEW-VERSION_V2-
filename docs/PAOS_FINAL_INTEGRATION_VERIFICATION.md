# PAOS Final Integration Verification

**Date:** 2026-11-30  
**Overall deployment readiness:** **NOT READY**

## Scope and isolation

The end-to-end application calls were run against the restored, disposable database `evsu_petition_system_paos_final_20261130_h9j2` with corrected Migration 025 installed (schema version 25). The active database was checked afterward and remains `evsu_petition_system` at schema version 24. Migration 025 was not applied to the active database.

PAOS output was directed to `/tmp/paos-final-storage-8gJgj0cJ`, separate from configured production storage. The production `.env`, active database records, and production PAOS files were not changed. Test petition and payment rows were created only in the isolated database. The workflow functions exercised do not send mail or notifications. The test environment used accounts and reference data from the restored copy; identifying details are intentionally omitted here.

## Results

| Requirement | Result | Evidence |
|---|---|---|
| Department Head approval, instructor assignment, initial PAOS, initial signatories and Accounting handoff | **IMPLEMENTED AND VERIFIED** | Service-level test generated V1 after the Department Head approval and instructor assignment. V1 contained the instructor, actual approving Department Head, and the approved petitioner list. A unique control number was assigned and retained through the run. |
| Accounting assessment publication and PAOS assessment revision | **IMPLEMENTED AND VERIFIED** | Existing assessment save/publish services generated V2, showing its formula and total; its student shares matched the published assessments. Accounting's signatory stayed blank before approval. |
| Payment gating and separate explicit Accounting approval | **IMPLEMENTED AND VERIFIED** | Unpaid and partially paid cases were blocked. Recording full payment alone created no approval and did not advance the stage. Explicit Accounting approval was required. |
| Accounting approval record, name population, new revision and Campus Director handoff | **IMPLEMENTED AND VERIFIED** | Explicit approval produced V3 with the actual approving employee and timestamp in approval history and populated the PAOS signatory. Campus Director became the next eligible role. |
| Campus Director, VPAA, President sequential approvals and forwarding | **IMPLEMENTED AND VERIFIED** | Each successful role action produced V4, V5, and V6 in sequence, populated that role's authenticated employee name, retained prior signatories, and made only the next role eligible. President approval finalized the test petition group. |
| Single control number and historical revisions | **IMPLEMENTED AND VERIFIED** | The successful run produced six logical revisions (V1–V6) with the same control number. Each PDF revision had its own recorded SHA-256 checksum and passed file integrity verification. |
| Super Admin excluded; skipped, duplicate, and unauthorized approvals blocked | **IMPLEMENTED AND VERIFIED** | Super Admin was not a workflow step. Skipped President approval, duplicate final approval, and an actor without the required role were denied. |
| PAOS viewing and downloading authorization | **IMPLEMENTED AND VERIFIED** for endpoint authorization and returned bytes; **NOT VERIFIED** for browser/HTTP session transport and complete pre-approval visibility coverage | The real `paos_documents.php` endpoint was included for view and download modes for all five approver roles; each returned the authorized latest checksum-verified PDF bytes. Student and Faculty access checks were denied. The service test confirmed Campus Director, VPAA, and President visibility once each became the next eligible role; visibility immediately before Department Head and Accounting approval was not explicitly asserted. This was a CLI endpoint invocation, so browser cookies, HTTP response headers, and end-user browser behavior were not exercised. |
| Corruption detection | **IMPLEMENTED AND VERIFIED** | A test PDF was altered in isolated storage; the version file integrity check rejected it. Restoring the original bytes restored checksum verification. |
| Generation failure and recovery without duplicate approval | **IMPLEMENTED AND VERIFIED** | A controlled isolated storage failure left the approval recorded once and document generation marked failed. After pointing the test runtime at valid isolated storage, `paos_retry` generated V1 without another approval. |
| Finalized-document protection | **IMPLEMENTED AND VERIFIED** | Re-running generation for the final stage did not create another revision or change the finalized state; duplicate President approval was rejected. |
| Official PAOS form content | **IMPLEMENTED AND VERIFIED** for text-extractable fields | Generated PDF text checks passed for the EVSU header/campus, form code and revision, agreement, subject/petitioner fields, signatory sections, Copy Furnished, tagline, published formula/amounts, and all five actual test approver names. A rendered page was also visually compared with the supplied reference. |

## PAOS template comparison

The supplied one-page `PAOS(1).pdf` was compared with the generated PAOS. The generated form retains the EVSU university heading and logo, Ormoc Campus, institutional control code `EVSU-ACA-F-012`, revision field, agreement conditions, subject and petitioner sections, financial area, instructor/employee signatory sections, Copy Furnished section, and university tagline. It also displays the system PAOS control number and document metadata. Names are printed from the captured workflow snapshot; no signature image or signature is fabricated. The generated text assertions passed. Exact pixel-level layout equivalence and printer rendering were not tested.

## Financial calculation findings

The existing calculation source is [`assessment_total()` in `app/group_accounting.php`](../app/group_accounting.php#L86), with assessment save/publication and payment handling in that file. In the hourly basis it computes cents from the Accounting-entered instructor hourly rate and teaching hours: rate in cents multiplied by hours in hundredths, rounded half-up to cents using `intdiv(rate_cents * hours_hundredths + 50, 100)`. The fixed basis uses the entered fixed total. Published total cents are divided across the issued student assessment rows; leftover cents are assigned one at a time to the first rows. The test confirmed the rendered total and per-student amounts equal the published assessments.

The sample on the supplied form (`LAB. 200.44 × 3 × 3 × 6 × 1.15`) is not implemented as a universal rule in the inspected Accounting calculation. No lecture/laboratory multipliers or additional charge rules were inferred or introduced. The half-up rounding policy was preserved. **Accounting should confirm in writing that the current hourly/fixed-basis calculation is the authorized calculation to display on this form, and clarify the sample's variables before any formula change.**

## Source references inspected

- [`app/group_accounting.php`](../app/group_accounting.php) — assessment calculation, publication, student assessment rows, payment recording and verification.
- [`app/petitions.php`](../app/petitions.php#L284) — role/stage approval handler and workflow transition.
- [`app/paos.php`](../app/paos.php) — snapshots, approval-backed revision generation, retry, view authorization, and integrity verification.
- [`app/paos_pdf.php`](../app/paos_pdf.php) — PAOS layout, formula and signatory rendering.
- [`paos_documents.php`](../paos_documents.php) — authorized PAOS view/download endpoint exercised in CLI mode.
- [`assets/database/migrations/025_paos_accounting_approval_revisions.sql`](../assets/database/migrations/025_paos_accounting_approval_revisions.sql) — corrected isolated migration; active database remains unchanged.
- [`assets/database/schema/current_schema.sql`](../assets/database/schema/current_schema.sql) — current schema reference.
- [`docs/PAOS_MIGRATION_025_READINESS_REPORT.md`](./PAOS_MIGRATION_025_READINESS_REPORT.md) — preceding migration readiness findings.
- Supplied reference: `/home/kean/Downloads/PAOS(1).pdf`.

## Files changed in this verification

Only this report was added: `docs/PAOS_FINAL_INTEGRATION_VERIFICATION.md`. No application source, migration, schema, `.env`, active database, or production document was changed in this final verification pass. Existing uncommitted workspace changes were left in place.

## Remaining blockers and next steps

1. Obtain Accounting confirmation of the authorized formula represented on the PAOS and the meaning of the sample formula before changing any calculation.
2. Explicitly test Department Head and Accounting document visibility immediately before their approval actions, then run a browser/HTTP-level smoke test in an authorized staging environment to verify session behavior, response headers, and actual browser viewing/downloads.
3. Apply Migration 025 to the active database only under a separately authorized deployment window, after backup/rollback planning. It remains unapplied by instruction; active schema version is 24.
4. After those items, repeat a staging end-to-end pass against the intended deployed schema and retain the deployment evidence.

The isolated application workflow and document checks passed as described, but the full production deployment gate is **NOT READY** while Accounting confirmation, HTTP/browser-level verification, and the separately authorized active-schema deployment remain outstanding.
