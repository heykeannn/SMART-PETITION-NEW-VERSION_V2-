# Controlled Institutional Database Clean Reset — Preparation Report

**Prepared:** 2026-12-09 (Asia/Manila)  
**Institutional database:** `evsu_petition_system`  
**Verdict:** **BLOCKED for isolated rehearsal and institutional execution**  
**Boundary:** No institutional row, schema object, migration marker, account, payment, or uploaded file was changed. No database dump, restore, or deletion rehearsal was run.

## 1. Basis and provenance

This preparation follows the [deletion pre-audit](./INSTITUTIONAL_DATABASE_CLEAN_RESET_PREAUDIT.md), [PayMongo Phase 0 audit](./PAYMONGO_PHASE_0_DATABASE_ENVIRONMENT_READINESS_AUDIT.md), and the relevant recovery and migration reports. The user now confirms that the existing business transaction records, including five paid manual-OR payments, were created for capstone testing. **This is user-confirmed provenance, not independently verified institutional authorization** to copy, quarantine, restore, or delete institutional data. A current full backup and an approved isolated target are still required before rehearsal. Institutional deletion requires a separate final approval and appropriate institutional authorization.

The read-only snapshot was taken at **2026-12-09 00:24:07 Asia/Manila**. `SELECT DATABASE()` returned exactly `evsu_petition_system` before each inspection session. The database reads ran in `START TRANSACTION READ ONLY` and ended with `ROLLBACK`. The separate Maya database and SQLite attempt store were not accessed or changed. Existing Git changes were preserved.

## 2. Refreshed inventory and protected data

The live database still has **64 tables and 2,861 rows**. The 17 business/mixed tables contain **131 rows**. The other 47 protected tables contain **2,730 rows**. Account/profile counts remain **20 users, five students, 15 employees, and five faculty profiles**. The protected-table snapshot stores SHA-256 fingerprints for future comparison without disclosing account rows or password hashes. All 28 migration markers remain present, with maximum version 40. No new payment or workflow table appeared since the prior inventory; PayMongo session/event, payment-confirmation, mock-session, Maya, and GPC objects remain absent from this institutional schema.

The five current payments remain `manual_or` and `paid`. No payment, notification, or account was modified. Durable enrollment, student academic profiles, academic proofs, audit logs, authentication records, reference sequences, instructor-rate history, subject availability, prerequisites, and institutional configuration are **retained**.

## 3. Exact rehearsal candidate manifest

The private [exact-ID manifest](/home/kean/.local/share/evsu/cleanup_prep_20261209/evsu_cleanup_rehearsal_manifest.json) lists each primary key, source snapshot digest, protected-table fingerprints, and a child-first table order. Its SHA-256 is `26e34c3ffd2f27ef14fc77f6cfcaa9663b47e0d19b99d7eec2f321f97294202c`. The private directory has mode 0700; each manifest has mode 0600. These are **rehearsal candidates only**. Approved institutional deletion count is **zero** for every table.

| Child-first table order | Current rows | Scratch rehearsal candidates | Preserve | Approved institutional deletions |
|---|---:|---:|---:|---:|
| `group_assessment_workflow_events` | 6 | 6 | 0 | 0 |
| `hitpay_payment_audit_events` | 0 | 0 | 0 | 0 |
| `notifications` | 15 | 7 | 8 | 0 |
| `paos_document_versions` | 13 | 13 | 0 | 0 |
| `payments` | 5 | 5 | 0 | 0 |
| `petition_administrative_actions` | 3 | 3 | 0 | 0 |
| `petition_document_ocr_claims` | 4 | 4 | 0 | 0 |
| `petition_group_members` | 11 | 11 | 0 | 0 |
| `petition_prerequisite_evidence` | 2 | 2 | 0 | 0 |
| `hitpay_payment_attempts` | 0 | 0 | 0 | 0 |
| `paos_documents` | 5 | 5 | 0 | 0 |
| `petition_approvals` | 18 | 18 | 0 | 0 |
| `petition_documents` | 11 | 11 | 0 | 0 |
| `fee_assessments` | 7 | 7 | 0 | 0 |
| `group_assessments` | 6 | 6 | 0 | 0 |
| `petitions` | 11 | 11 | 0 | 0 |
| `petition_groups` | 14 | 14 | 0 | 0 |
| **Total** | **131** | **123** | **8** | **0** |

All seven candidate notifications have a `petition_*` type and both group and petition links. The eight retained notices have an `enrollment_*` type and neither link. Their exact IDs and classification are in the private manifest. Academic proof **links** are candidates; the two shared `academic_proofs` rows and their files stay protected.

The refreshed FK metadata has **136 constraints** with the same column mappings and delete rules as the prior audit: 131 `RESTRICT`, three `CASCADE`, and two `SET NULL`. No protected table has an FK to a candidate business parent. The six live triggers act on academic/reference tables, not the 17 business tables. The previous pre-audit found zero FK orphans; a fresh orphan scan and exact protected fingerprint comparison remain mandatory after any scratch restore and rehearsal. The manifest's order is a valid table-level child-first order for the current graph; row-level conditions must be checked again against the isolated restore immediately before any write there. `audit_logs.entity_id` is a logical reference without an FK, so historical audit rows must remain readable even if the referenced transaction is later removed.

## 4. Private file quarantine and integrity

The private [file manifest](/home/kean/.local/share/evsu/cleanup_prep_20261209/evsu_cleanup_prep_file_manifest.json) lists the **24 transaction-file quarantine candidates**: 11 petition documents and 13 PAOS PDFs. It records stored keys, expected and observed size/hash where readable, status, and proposed relative quarantine paths. It also records the two academic-proof files as protected. Its SHA-256 is `366b0e046feb5cd48ae902c834127c2d6761c47330f7961ac42515b121695a00`. No file was copied, moved, deleted, or changed.

| Referenced file class | Rows | Hash/size match | Unreadable to this audit account | Hash/size mismatch | Missing |
|---|---:|---:|---:|---:|---:|
| Academic proofs — retain | 2 | 2 | 0 | 0 | 0 |
| Petition documents — quarantine candidates | 11 | 10 | 0 | 1 | 0 |
| PAOS PDFs — quarantine candidates | 13 | 1 | 12 | 0 confirmed | 0 |

The 12 PAOS PDFs are present but owned by UID 65534 with mode 0600, so this audit account cannot verify their contents. This is an **access blocker**, not a finding that their bytes are corrupt. One 51-byte petition-document file disagrees with its database hash; its record and file require a documented owner decision. A complete verified file backup or restore rehearsal cannot be claimed until an authorized operator can read and verify all referenced files and resolve or explicitly document the mismatch. Do not change ownership, database hashes, or original files merely to make the check pass.

## 5. Backup and isolated rehearsal gate

**Current full backup: NOT VERIFIED.** No backup was created under this task. The previously documented November 29 backup covers an older 38-table/1,065-row schema, and the visible December 7 migration backups predate this snapshot; neither establishes a current complete recovery point. Authorization for a restricted institutional backup and scratch restore was requested and remains pending at report preparation. The unreadable PDFs and document mismatch independently block a complete verified file backup.

After institutional backup authorization, an operator should use a dedicated account and owner-only storage outside the web root to make a consistent full logical dump of `evsu_petition_system`, including data, schema, triggers, routines/events if present, and migration history. Back up the external petition evidence and PAOS PDFs with a separate integrity manifest. Check exit codes, nonempty output, table/row counts, triggers, file hashes, and SHA-256. **Before any import**, inspect the dump for `USE`, `CREATE DATABASE`, `DROP DATABASE`, schema-qualified writes, and routine/event/trigger bodies that could target the institutional schema. Do not use a dump that selects or writes to `evsu_petition_system` during a scratch restore; do not rely on a text-line removal shortcut to make a dangerous dump safe.

Restore only into a newly authorized scratch database whose name is allowlisted exactly. The restore/rehearsal account must have privileges on that scratch schema only and **no privileges on `evsu_petition_system`**. Check both `SELECT DATABASE()` and grants before import and before any rehearsal transaction. Reconcile all 64 table definitions, 2,861 source rows, 136 FK constraints, six triggers, 28 migration markers, protected-table fingerprints, account/profile counts, payment states, and external file hashes. If any value differs, abort. Quarantine copies of transaction files, once approved and verified, belong in restricted scratch storage; originals remain in place.

Only after every gate passes should the exact-ID manifest drive a **transactional, FK-enforced scratch-only rehearsal** in its child-first order. Abort on unexpected IDs or counts, protected fingerprint changes, unresolved payment or notice classification, FK orphans, or file-integrity failure. Verify the scratch result has 123 fewer business rows, retains the eight enrollment notices and all 2,730 protected rows, preserves all 20 accounts and their hashes/roles/status, and passes login, subject availability, prerequisite, and new petition acceptance tests in that isolated environment. These tests **were not run** because the backup/file/authorization gate failed.

## 6. PayMongo readiness and final decision

Cleanup does not add the absent PayMongo checkout/event, shared payment-confirmation, or GPC tables; it does not reconcile migration-marker drift. The reviewed migration lineage and mock executive approval work remain untouched. No PayMongo implementation, migration, provider request, or payment test was performed.

**Final readiness verdict: BLOCKED.** The exact ID-scoped candidate set and dependency plan are prepared, but a current complete backup, safe scratch restore, and scratch cleanup rehearsal are **not verified**. Resolve institutional backup/scratch authorization, PAOS file access, and the petition-file mismatch; then rerun the read-only preflight against a fresh snapshot and perform the isolated rehearsal. **The institutional database remains unchanged and no institutional deletion is authorized by this report.**
