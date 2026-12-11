# Migration 029 — Active Database Deployment and Verification Report

**Date:** 2026-12-02  
**Outcome:** Migration 029 deployed to the active database and CCNA proposals saved through the authenticated Super Admin page. **Verification is incomplete:** a duplicate-prerequisite submission returned HTTP 503 with a generic PDO `42S22` error. Do not treat this as a complete acceptance or claim duplicate rejection passed.

## Deployment target and migration review

The authorized host runtime responded on XAMPP MariaDB **10.11.19**. The selected database was explicitly confirmed as `evsu_petition_system`.

Before deployment, the ledger contained `1,2,8,10,11,12,13,15,16,17,19,20,21,22,23,24`. Migrations 025–028 were absent from the ledger, and their signature changes were absent from the live schema:

- 025: neither `approval_stage` nor `assessment_preview_id` existed on `paos_document_versions`.
- 026: none of its five computation columns existed on `group_assessments`.
- 027: `petitions.declared_grade` was still non-nullable.
- 028: its applicability columns and `curriculum_academic_note_subjects` table were absent.

Those migrations do not provide a dependency for 029. They were not run or recorded as installed. Migration 029's actual-schema dependencies (`programs`, `subjects`, and `schema_versions`) existed as InnoDB tables. Their signed integer identifiers matched the migration's FK column types. Active pre-deployment counts were 80 subjects, 80 distinct BSIT subject-program associations, and 27 rows in the existing curriculum prerequisite table; the two migration 029 tables were absent.

Migration file SHA-256: `90179c710b69361b5e1c2023a12b181a8efff70a742afb3859087af13087a5a9`.

The application compatibility check passed after deployment: its standalone service detected both new tables, and the existing application schema-version 24 check still succeeds because version 24 remains recorded. Global standalone prerequisite storage is used by the Super Admin service; the student code does not read these new tables to grant eligibility.

## Fresh backup and isolated restore

A new backup was created before migration execution:

- File: `/home/kean/secure_backups/migration029/evsu_petition_system_before_migration029_20261202_161937.sql`
- Directory mode: `0700`; backup mode: `0600`; file size: 187,493 bytes.
- SHA-256: `2296898ddc15be88e94c3b1e05ac135f5f02433be0c4bf7b00904b7abee92a19`.

The checksum was recomputed and matched before restore. The dump was restored to the isolated schema `evsu_m029_restore_20261202_161937`. Before applying 029 there, a canonical dump of `subjects`, `subject_programs`, and `subject_prerequisites` matched the active database byte-for-byte (SHA-256 `a8832be4187412d7b364a75860fc2ba106e65e8a3c1d0e09a01922cb49dd359e`). Migration 029 passed on the isolated restore: two tables, seven distinct indexes, four foreign keys, version 29 recorded, versions 25–28 still absent, and preserved counts 80/80/27.

The isolated restore schema was dropped after its checks passed; the protected SQL backup remains available for a future restore test.

## Active deployment and database results

After restoring the backup and testing the migration, a final pre-deployment assertion confirmed the active ledger and preservation-table hash still matched the verified backup. Migration 029 was applied to `evsu_petition_system` by the local MariaDB administrator. Post-deployment checks confirmed:

- Ledger: `1,2,8,10,11,12,13,15,16,17,19,20,21,22,23,24,29`.
- Both `program_subject_prerequisite_reviews` and `program_subject_prerequisite_edges` exist with the expected columns and InnoDB definitions.
- Seven distinct indexes exist across the tables, including their primary, unique, status, subject, and FK-support indexes.
- Four foreign keys target existing `programs`, `subjects`, and review rows.
- Migrations 025–028 remain absent from the ledger.
- The dump hash for `subjects`, `subject_programs`, and `subject_prerequisites` remains exactly `a8832be4187412d7b364a75860fc2ba106e65e8a3c1d0e09a01922cb49dd359e`; counts remain 80 subjects, 80 BSIT associations, and 27 existing prerequisite rows.

No subject, unit, program association, curriculum placement, or existing prerequisite row changed. Migration 006a was not run. No DDL or administrative privilege was granted to the application account. The app account has only SELECT/INSERT/UPDATE/DELETE on `evsu_petition_system`; pre-existing ALL PRIVILEGES grants observed by the audit are scoped to separate test schemas and were not changed.

## Authenticated Super Admin verification

Playwright MCP reached the live XAMPP application and authenticated as the active Demo Super Admin account. Searching `CCNA` returned all four existing records, each with **3.0 units**:

- CCNA 213 — Introduction to Networks (subject 33)
- CCNA 223 — Routing and Switching Essentials (subject 22)
- CCNA 313 — Scaling Networks (subject 15)
- CCNA 323 — Connecting Networks (subject 12)

The authenticated page identified them as existing global catalog records, with no new subject identity or offering created. A screenshot of this pre-proposal result is [migration029_active_superadmin_ccna_pre_proposal_20261202.png](./screenshots/migration029_active_superadmin_ccna_pre_proposal_20261202.png), SHA-256 `acb6660bdd14585816fcc3637b52728b91214f49cea322cf535ff3425e378af6`.

Using the page's standalone editor, the three proposed edges were saved to the active database. CCNA 213 was saved with no edge and status `PENDING_CONFIRMATION`. The other three remain proposals, not academic verifications:

| Target | Proposed prerequisite | Active state |
| --- | --- | --- |
| CCNA 213 | None recorded | `PENDING_CONFIRMATION` |
| CCNA 223 | CCNA 213 | `PROPOSED_WITH_PREREQUISITES` |
| CCNA 313 | CCNA 223 | `PROPOSED_WITH_PREREQUISITES` |
| CCNA 323 | CCNA 313 | `PROPOSED_WITH_PREREQUISITES` |

The screenshot of all four searchable rows and saved states is [migration029_active_superadmin_ccna_proposals_20261202.png](./screenshots/migration029_active_superadmin_ccna_proposals_20261202.png), SHA-256 `876c2a8b79a685125627a99eba4844e1f6e70b81247509ab639bf5b13737d0d6`.

### Test results and stopping point

| Check | Result |
| --- | --- |
| Active database identity and MariaDB version | Pass |
| Migrations 025–028 reconciled without being marked applied | Pass |
| Fresh protected backup and SHA-256 verification | Pass |
| Isolated restore and migration 029 test | Pass |
| Active migration 029 tables, indexes, FKs, and ledger | Pass |
| Existing subjects, academic units, associations, and 27 prerequisites preserved | Pass |
| All four CCNA records searchable with correct units | Pass |
| Three proposals saved; CCNA 213 remains pending and no CCNA status is verified | Pass |
| Persistence after page reload | Pass |
| Persistence after logout/login | Pass |
| Circular edge rejected with the expected validation message | Pass |
| Duplicate edge rejection | **Failed to verify:** authenticated submission returned HTTP 503 Service Unavailable. The local server log records a generic PDOException with SQLSTATE code `42S22`; the response did not show the expected duplicate validation message. |
| No mutation from failed duplicate request | Pass: readback still showed only the three intended edges and counts 80/80/27. |

Because the duplicate test failed, remaining authenticated application checks were stopped. In particular, this run does not claim a passing duplicate validation response or a complete live acceptance. The failed request did not add, remove, or verify a prerequisite edge. The active CCNA proposals remain as listed above.

The application-side exclusion helper still rejects NSTP, Practicum, and Capstone identities, and the active eligibility code does not read the new global proposal tables. No eligibility change was made. This does not replace the outstanding full authenticated negative eligibility checks.

### Resume audit — 2026-12-02

MariaDB remains reachable on the authorized XAMPP runtime. A fresh read-only check confirmed `evsu_petition_system`, schema ledger through version 29, 80 subjects, 80 distinct BSIT associations, 27 existing curriculum prerequisite rows, four standalone review rows, and the same three pending CCNA edges and statuses shown above. No database changes were made during this resume check.

The current workspace source for Subject & Prerequisite Management now loads global rows through `program_subject_identities` and the migration 030 prerequisite tables. Those identity tables are absent from the active database and migration 030 is not recorded. The 029 tables remain present, but the current source no longer visibly branches to the 029 global-subject service. Migration 030 was not applied because it is outside this deployment's authorization and includes a broader subject-identity/eligibility integration. This is a current application/schema compatibility limitation requiring a separately authorized resolution.

After reauthentication, Playwright loaded the active Subject & Prerequisite Management route with HTTP 200 and displayed all four CCNA associations at 3.0 units, including the saved proposal states. The previous screenshots remain the authenticated evidence; this resume pass did not capture another screenshot.

The duplicate-edge UI submission was not repeated. Automatic review rejected the attempt to resubmit a duplicate prerequisite after the prior HTTP 503, stating that the resume request authorized rechecks but not another active-data mutation. The rejection also directed that it not be bypassed through another execution path. The earlier HTTP 503 / PDO `42S22` result therefore remains unresolved, and duplicate rejection is not claimed as passed.

There is also a source/runtime discrepancy: the current workspace PHP file checks for migration 030 identity tables, which remain absent, while the authenticated Apache response still displayed the 029-era global subject associations. This suggests the running PHP code may be stale relative to the on-disk source; it was not reloaded. Migration 030 was not applied because it is outside this deployment authorization. Reconcile the served application version and schema scope before claiming the active application matches the current source.

## System protection and remaining limitations

- Historical and revised subject identities remain separate. Curriculum Management was not reactivated.
- NSTP, Practicum, and Capstone exclusions were preserved.
- PAOS, Accounting, financial calculations, payment processing, and stakeholder approval workflows were not modified.
- No academic source was supplied or treated as confirmation for the proposed CCNA chain. An authorized academic reviewer must confirm it before any verification action.
- Resolve the duplicate-submission HTTP 503 / PDO `42S22` failure, with authorization for any further active-data test attempt, then rerun duplicate rejection and remaining authenticated acceptance checks.
- Reconcile the Apache-served application version with the current workspace source without applying migration 030 unless separately authorized.
- Do not mark migrations 025–028 as applied unless they are separately executed and verified.

**Deployment status:** migration 029 and proposal persistence are active. **Overall task status:** incomplete because duplicate validation remains unverified after HTTP 503 and automatic review blocked a repeat attempt; the served application/source discrepancy also remains unresolved.

### Subsequent backend continuation — 2026-12-02

The earlier resume section above records the state before the separately authorized backend continuation. Its statements that migrations 025, 026, and 030 were absent and that migration 030 was outside authorization are superseded by the later work:

- Fresh private backups were created and restored to isolated schemas before structural changes. The detailed backup hashes and counts are in [`CURRICULUM_REMOVAL_BACKEND_COMPLETION_REPORT.md`](CURRICULUM_REMOVAL_BACKEND_COMPLETION_REPORT.md).
- Migrations 025, 026, 030, and 031 were applied to the active `evsu_petition_system`; the active ledger now reaches version 31. Migrations 027 and 028 remain absent.
- The 029 CCNA review row and three proposal edges remain unchanged and unverified. Historical curriculum rows remain intact.
- Accounting/PAOS passed the isolated six-stage regression using standalone subject identities. The active student path still exposes zero eligible subjects because all 80 exact identities and all 52 migrated subject requirements remain unverified/unresolved. No active academic records were fabricated.
- The local application returned HTTP 200. Authenticated browser acceptance and screenshots were not captured in this continuation.

Migration 029 itself remains deployed. Its earlier duplicate-edge HTTP 503 result remains unresolved and is not represented as a passing check. Overall curriculum-removal operational acceptance remains pending source-backed academic review and authenticated active-workflow verification.
