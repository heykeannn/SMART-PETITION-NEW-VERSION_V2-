# BSIT Subject Units and Prerequisite Configuration Report

**Review date:** 2026-12-02  
**Outcome:** Partial implementation. The existing 2025–2026 curriculum identities and source-supported relationships were checked and prepared in the active database. The new standalone management schema and live global-subject writes remain pending because the active application database account has no DDL privileges.

## Scope and evidence

This work was limited to BSIT subject visibility, units, and prerequisite review in Super Admin Subject & Prerequisite Management. It did not change student eligibility, curriculum activation, subject offerings, PAOS, Accounting, financial calculations, or approval workflows.

The revised reference was the supplied [BSIT Curriculum Revision SY 2025–2026 document](../tests/fixtures/curriculum/BSIT-Curriculum-Revision-SY-2025-2026-Updated.docx), normalized in [BSIT_CURRICULUM_2025_2026.csv](../assets/database/curriculum/BSIT_CURRICULUM_2025_2026.csv) and checked against [its validation report](../assets/database/curriculum/BSIT_CURRICULUM_VALIDATION_REPORT.md). Historical code, title, and unit reference was [migration 006a](../assets/database/migrations/006a_academic_subject_catalog.sql) and the completed [historical catalog audit](./BSIT_HISTORICAL_SUBJECT_CATALOG_AND_CCNA_INTEGRATION_REPORT.md). Migration 006a was **not executed**.

The curriculum document was user-supplied and has not been independently authenticated by an academic authority. A blank requisite cell is treated as unknown, not as proof that no prerequisite exists.

## Confirmed active database findings

- Active database schema ledger remains at version 24. Migration 029 and its tables are absent from this database.
- The BSIT program has **80 distinct existing subject-program associations**: **52** have a curriculum identity anchor and **28** are existing global catalog identities without one. No curriculum activation is needed to enumerate them.
- The four CCNA records already exist and are associated with BSIT. No CCNA subject or offering was created:

| Existing subject ID | Subject | Units |
| ---: | --- | ---: |
| 33 | CCNA 213 — Introduction to Networks | 3 |
| 22 | CCNA 223 — Routing and Switching Essentials | 3 |
| 15 | CCNA 313 — Scaling Networks | 3 |
| 12 | CCNA 323 — Connecting Networks | 3 |

- All 52 rows from the revised 2025–2026 source have an exact active curriculum identity match on subject code, title, and academic units. Identity comparisons do not use code alone; a different title or unit remains a separate identity.
- The 47 in-scope source identities contain **27 prerequisite edges**. The source edge set exactly matches the active curriculum edge set after excluding the five out-of-scope targets. **26 edges were added** to the existing curriculum prerequisite table; one exact pre-existing edge was preserved. The existing `IT 323 — Project Management for IT` → `IT 313 — Advanced Database Systems` relationship was already verified and was not changed.
- The 2025 source references are now populated on 48 of 52 curriculum identities. This preparation filled previously null references on 46 of the 47 in-scope identities; existing references were preserved. Current verification statuses remain unchanged: 50 `UNVERIFIED`, one `VERIFIED_WITH_PREREQUISITES` (`IT 323`), and one `VERIFIED_NO_PREREQUISITES` (`IT 426 Practicum`, excluded from this task). No prerequisite edges target an excluded subject.

## Revised curriculum configuration prepared

This table records only code, title, units, and the prerequisite subject codes present in the supplied 2025–2026 source. “Blank — UNVERIFIED” means the document does not state a prerequisite decision. It does not mean that the subject has no prerequisites.

| Subject code | Subject title | Units | Source prerequisite(s) / current status |
| --- | --- | ---: | --- |
| IT 113 | Information Technology Fundamentals | 3 | Blank — UNVERIFIED |
| IT 133 | Computer Programming 1 | 3 | Blank — UNVERIFIED |
| IT 153 | Discrete Structures | 3 | Blank — UNVERIFIED |
| GEN ED 001 | Purposive Communication | 3 | Blank — UNVERIFIED |
| GEN ED 002 | Understanding the Self | 3 | Blank — UNVERIFIED |
| GEN ED 006 | Ethics | 3 | Blank — UNVERIFIED |
| GEN EL 001 | GE Elective 1 | 3 | Blank — UNVERIFIED |
| PE 112 | (PATHFIT) Movement Competency Training | 2 | Blank — UNVERIFIED |
| IT 123 | Human Computer Interaction | 3 | IT 133 — UNVERIFIED |
| IT 143 | Computer Programming 2 | 3 | IT 133 — UNVERIFIED |
| IT 163 | Statistics and Probability | 3 | Blank — UNVERIFIED |
| GEN ED 003 | Readings in Philippine History | 3 | Blank — UNVERIFIED |
| RIZAL 001 | Rizal, Life and Works | 3 | Blank — UNVERIFIED |
| GEN EL 002 | GE Elective 2 | 3 | Blank — UNVERIFIED |
| PE 122 | (PATHFIT) Fitness Training | 2 | Blank — UNVERIFIED |
| IT 213 | Data Structures and Algorithms | 3 | IT 133 — UNVERIFIED |
| IT 233 | Object Oriented Programming | 3 | IT 143 — UNVERIFIED |
| IT 253 | Platform Technologies | 3 | IT 143 — UNVERIFIED |
| NET 01 | Introduction to Networking and Network Protocols: Fundamental, Concepts, and Services | 3 | IT 113 — UNVERIFIED |
| GEN ED 004 | Mathematics in the Modern World | 3 | Blank — UNVERIFIED |
| GEN ED 007 | The Contemporary World | 3 | Blank — UNVERIFIED |
| GE EL 003 | GE Elective 3 | 3 | Blank — UNVERIFIED |
| PE 212 | (PATHFIT) Dance, Sport, Group Exercise, Outdoor and Adventure Activities -1 | 2 | Blank — UNVERIFIED |
| IT 223 | Fundamental of Information Management | 3 | IT 213 — UNVERIFIED |
| IT 243 | Quantitative Methods | 3 | IT 163 — UNVERIFIED |
| IT 263 | Event-Driven Programming | 3 | IT 143; IT 233 — UNVERIFIED |
| IT 283 | Fundamentals of Artificial Intelligence | 3 | IT 113; IT 153 — UNVERIFIED |
| NET 02 | Routing, Switching, and Wireless Networks: Concept Configuration and Management | 3 | NET 01 — UNVERIFIED |
| GEN ED 005 | Art Appreciation | 3 | Blank — UNVERIFIED |
| GEN ED 008 | Science, Technology and Society | 3 | Blank — UNVERIFIED |
| PE 222 | (PATHFIT) Dance, Sport, Group Exercise, Outdoor and Adventure Activities - 2 | 2 | Blank — UNVERIFIED |
| IT 313 | Advanced Database Systems | 3 | IT 223 — UNVERIFIED |
| IT 333 | Data Mining and Analytics | 3 | IT 243; IT 283 — UNVERIFIED |
| IT 353 | Systems Integration and Architecture | 3 | IT 263 — UNVERIFIED |
| IT 363 | Information Assurance and Security | 3 | IT 253 — UNVERIFIED |
| IT 373 | Web Systems and Technology | 3 | IT 263 — UNVERIFIED |
| IT 383 | Integrative Programming and Technologies | 3 | IT 233 — UNVERIFIED |
| NET 03 | Enterprise Networking Security and Automation | 3 | NET 02 — UNVERIFIED |
| IT 323 | Project Management for IT | 3 | IT 313 — existing verified relationship preserved |
| IT 343 | Multimedia Systems | 3 | Blank — UNVERIFIED |
| IT 353A | Virtualization and Cloud Platforms | 3 | IT 353 — UNVERIFIED |
| IT 363A | Information Technology Strategy | 3 | IT 363 — UNVERIFIED |
| IT 373A | Innovation and Technopreneurship | 3 | IT 373 — UNVERIFIED |
| IT 383A | Mobile Application Development and Emerging Technologies | 3 | IT 383 — UNVERIFIED |
| IT 393 | IT Electives | 3 | Blank — UNVERIFIED |
| IT 303 | Social and Professional Issues | 3 | Blank — UNVERIFIED |
| IT 413 | System Administration and Maintenance | 3 | NET 03 — UNVERIFIED |

The five excluded source rows are `NSTP 113`, `NSTP 123`, `IT 303A — Capstone Project and Research 1`, `IT 433 — Capstone Project and Research 2`, and `IT 426 — Practicum`. No configuration writes were made for those rows. Their existing catalog and curriculum records were preserved.

## CCNA prerequisite proposals

The proposed CCNA chain below comes from the user’s instruction, not from the supplied 2025–2026 curriculum document. It remains subject to authorized academic confirmation. These rows were created only in the isolated Playwright database used to validate the new management flow; the active database cannot persist them until migration 029 is applied.

| Existing active record | Proposed prerequisite | Isolated review state | Active database state |
| --- | --- | --- | --- |
| CCNA 213 — Introduction to Networks, 3 units | Pending confirmation; no edge recorded | `PENDING_CONFIRMATION` | Existing record only; no standalone review row yet |
| CCNA 223 — Routing and Switching Essentials, 3 units | CCNA 213 | `PROPOSED_WITH_PREREQUISITES` | Existing record only; no standalone review row yet |
| CCNA 313 — Scaling Networks, 3 units | CCNA 223 | `PROPOSED_WITH_PREREQUISITES` | Existing record only; no standalone review row yet |
| CCNA 323 — Connecting Networks, 3 units | CCNA 313 | `PROPOSED_WITH_PREREQUISITES` | Existing record only; no standalone review row yet |

## Application and database changes

Modified or added files:

- [Super Admin Subject & Prerequisite Management page](../superadmin/subject_prerequisite_management.php) now searches existing curriculum and global identities separately, shows units, and uses exact code/title/unit identity matching. Existing global records without curriculum anchors remain visible. Out-of-scope BSIT targets and prerequisites are not configurable from this flow.
- [Standalone prerequisite service](../app/standalone_subject_prerequisites.php) validates program association, existing subject IDs, duplicate and self edges, cycles, review mode, source reference, and the five exclusions. It records proposal and verification statuses separately. Global configuration is not consumed by student eligibility.
- [Management JavaScript](../assets/js/subject_prerequisite_management.js) supports the exact existing identity, proposal, and review controls.
- [Migration 029](../assets/database/migrations/029_program_subject_prerequisite_management.sql) proposes two additive tables: a per-program/target review row (including a status when there are no edges) and prerequisite edges referencing existing `subjects.subject_id` values. Foreign keys preserve the exact record identity; a curriculum year level, semester, offering, or new subject is not required.
- [Canonical schema](../assets/database/schema/current_schema.sql) and [migration history](../assets/database/documentation/MIGRATION_HISTORY.md) include migration 029 and its pending active-database status.

This additive schema is necessary because existing `subject_prerequisites` rows require curriculum IDs and curriculum subject IDs. The 28 global BSIT identities without a curriculum anchor cannot be managed through that table without inventing a placement. Migration 029 separates the management identity from curriculum eligibility while reusing existing program and subject rows. It does not activate a curriculum or create new academic identities.

The active application account has no `CREATE`/`ALTER` privileges. Migration 029 was applied only to an isolated test schema to validate its two tables, four foreign keys, and version 29 ledger entry. It was then removed from the test schema after UI validation. The active database has no version 29 row and neither new table. Consequently the active application can list the global identities, but saving standalone prerequisites for them is not yet available on the active database.

## Database impact and backup

Active database writes were limited to 26 new source-supported rows in the existing `subject_prerequisites` table and 46 newly populated source references on matching curriculum identities. The exact existing `IT 323` relationship was kept. No subject rows, program associations, curriculum identities, placements, offerings, student records, petition records, or verification statuses were created or changed. No financial or approval data was touched.

The four temporary CCNA fixture subjects, temporary Super Admin user, review rows, migration table structures, schema version row, and account-specific rate-limit record were removed from the isolated test database after verification. No test data remains in that schema from this run.

A verified pre-write database backup remains in the private directory outside the agent workspace:

- `/home/kean/.local/share/evsu_petition_backups/evsu_petition_system_subject_prerequisite_before_20261201_150716.sql`
- SHA-256: `d6f1b53453c7038fb39dc67a0086c6c5b83b3658d91a1b79350647a1c14cd68e`
- File mode: `0600`

## Actual validation results

- Active-database readback: 80 BSIT subject associations, 52 curriculum anchors, 28 global identities without anchors, all four existing CCNA records at 3 units each.
- Source comparison: 52/52 exact revised identity matches. The 27 active curriculum edges equal the 27 source-supported edges for the 47 in-scope identities; 26 were newly inserted and the existing IT 323 edge was retained. No excluded target has a prerequisite edge. Verification statuses were unchanged.
- PHP syntax checks passed for `app/standalone_subject_prerequisites.php` and `superadmin/subject_prerequisite_management.php`. VS Code Problems reported no errors for either PHP file. `node --check assets/js/subject_prerequisite_management.js` passed.
- Authenticated Playwright MCP used the application code with an isolated copy of the database and a temporary Super Admin. Searching `CCNA` displayed the four existing-identity tuples with 3 units each. The page displayed the proposed chain and the first course as pending confirmation. The edit modal opened; saving the CCNA 223 proposal succeeded. A database readback showed its pending review state and exact CCNA 213 edge, and confirmed the other two proposal edges. The test account and all test records were then removed.
- A fresh authenticated browser context reported **zero console errors and zero warnings** after the corrected page load. An initial request before the missing include was fixed returned HTTP 503; the corrected route returned successfully in the authenticated run.
- The screenshot below is the authenticated isolated-test result, not a screenshot of the active database. No pre-change authenticated screenshot was captured.

![Authenticated Super Admin CCNA subject and prerequisite results](./screenshots/bsit_subject_manager_ccna_results_wide.png)

## Unresolved requirements and implementation limits

1. Apply migration 029 to the active database with an authorized DDL-capable account. Until then, the active global CCNA prerequisite proposals cannot be persisted and the complete standalone configuration is not live.
2. Obtain academic confirmation for the proposed CCNA prerequisite chain. The proposal must remain unverified until an authorized reviewer confirms it against an official source.
3. Keep blank requisite cells in the 2025–2026 document unverified. Confirm whether they mean no prerequisite or whether the source is incomplete. Fourth-year standing and the `IT 303A` capstone condition are not converted into fabricated subject edges.
4. Run the authenticated Playwright flow against the active database after migration 029 is applied. This report does not claim active-database CCNA persistence or a live production authenticated test.

No schema migration 006a was executed, and no PAOS, Accounting, financial, or approval workflow was changed.
